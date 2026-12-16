<?php

/**
 *
 *    Copyright (C) 2016-2020 onOffice GmbH
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU Affero General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU Affero General Public License for more details.
 *
 *    You should have received a copy of the GNU Affero General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 */

namespace onOffice\WPlugin;

if ( ! defined( 'ABSPATH' ) ) exit;

use onOffice\WPlugin\Vendor\DI\Container;
use onOffice\WPlugin\Vendor\DI\ContainerBuilder;
use onOffice\WPlugin\Vendor\DI\DependencyException;
use onOffice\WPlugin\Vendor\DI\NotFoundException;
use onOffice\SDK\Exception\HttpFetchNoResultException;
use onOffice\SDK\onOfficeSDK;
use onOffice\WPlugin\API\APIClientActionGeneric;
use onOffice\WPlugin\API\ApiClientException;
use onOffice\WPlugin\Controller\EstateDetailUrl;
use onOffice\WPlugin\Controller\EstateListBase;
use onOffice\WPlugin\Controller\EstateListEnvironment;
use onOffice\WPlugin\Controller\EstateListEnvironmentDefault;
use onOffice\WPlugin\Controller\GeoPositionFieldHandler;
use onOffice\WPlugin\Controller\InputVariableReaderFormatter;
use onOffice\WPlugin\DataView\DataDetailView;
use onOffice\WPlugin\DataView\DataListView;
use onOffice\WPlugin\DataView\DataView;
use onOffice\WPlugin\DataView\DataViewFilterableFields;
use onOffice\WPlugin\DataView\DataViewSimilarEstates;
use onOffice\WPlugin\DataView\UnknownViewException;
use onOffice\WPlugin\Field\Collection\FieldsCollectionFieldDuplicatorForGeoEstate;
use onOffice\WPlugin\Field\DistinctFieldsHandler;
use onOffice\WPlugin\Field\FieldModuleCollectionDecoratorGeoPositionFrontend;
use onOffice\WPlugin\Field\OutputFields;
use onOffice\WPlugin\Field\UnknownFieldException;
use onOffice\WPlugin\Field\PriceFormatService;
use onOffice\WPlugin\Filter\DefaultFilterBuilder;
use onOffice\WPlugin\Filter\GeoSearchBuilder;
use onOffice\WPlugin\Types\FieldsCollection;
use onOffice\WPlugin\Types\ImageTypes;
use onOffice\WPlugin\Utility\Redirector;
use onOffice\WPlugin\ViewFieldModifier\EstateViewFieldModifierTypes;
use onOffice\WPlugin\ViewFieldModifier\ViewFieldModifierHandler;
use function esc_url;
use function get_page_link;
use function home_url;
use function esc_attr;
use onOffice\WPlugin\WP\WPOptionWrapperDefault;
use onOffice\WPlugin\WP\WPPluginChecker;
use onOffice\WPlugin\Field\Collection\FieldsCollectionBuilderShort;
use onOffice\WPlugin\Field\FieldParkingLot;
use onOffice\WPlugin\Field\CostsCalculator;
use onOffice\WPlugin\Filter\DefaultFilterBuilderDetailViewAddress;

class EstateList
	implements EstateListBase
{
	const DEFAULT_LIMIT_CHARACTER_DESCRIPTION = 150;

	/**
	 * Appended to the view name so the map request (reduced field set) gets its own list-cache
	 * key. '#' can never occur in a sanitized view name, so it cannot collide with a real one.
	 */
	const MAP_CACHE_LISTNAME_MARKER = '#map';

	/** Records the map fetches per request; it pages until a response holds fewer. */
	const MAP_BATCH_SIZE = 500;

	/** @var array */
	private $_records = [];

	/** @var array */
	private $_recordsRaw = [];

	/** @var EstateFiles */
	private $_pEstateFiles = null;

	/** @var array */
	private $_currentEstate = [];

	/** @var array */
	private $_estateContacts = [];

	/** @var int */
	private $_currentEstatePage = 1;

	/** @var int */
	private $_numEstatePages = null;

	/** @var DataView */
	private $_pDataView = null;

	/** @var string */
	private $_unitsViewName = null;

	/** @var bool */
	private $_formatOutput = true;

	/** @var EstateListEnvironment */
	private $_pEnvironment =  null;

	/** @var APIClientActionGeneric */
	private $_pApiClientAction = null;

	/** @var GeoSearchBuilder */
	private $_pGeoSearchBuilder = null;

	/** @var EstateDetailUrl */
	private $_pLanguageSwitcher;

	private $_pWPOptionWrapper;

	/** @var int */
	private $_filterAddressId;

	/** @var Redirector */
	private $_redirectIfOldUrl;

	/** @var array */
	private $_totalCostsData = [];

	/** @var FieldsCollection */
	private $_pFieldsCollection;

	/** @var string */
	private $_energyCertificate = '';

	/** @var bool|null */
	private $_hasPriceOnRequestField = null;

	private $_geoFilter = null;


	/**
	 * @param DataView $pDataView
	 * @param EstateListEnvironment $pEnvironment
	 * @param Container|null $pContainer If null, a new container will be built (legacy).
	 *        Pass the global DI container from plugin.php for better performance.
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	public function __construct(DataView $pDataView, ?EstateListEnvironment $pEnvironment = null, ?Container $pContainer = null)
	{
		if ($pContainer === null) {
			$pContainer = self::getGlobalContainer();
		}
		$this->_pEnvironment = $pEnvironment ?? new EstateListEnvironmentDefault($pContainer);
		$this->_pDataView = $pDataView;
		$pSDKWrapper = $this->_pEnvironment->getSDKWrapper();
		$this->_pApiClientAction = new APIClientActionGeneric($pSDKWrapper, onOfficeSDK::ACTION_ID_READ, 'estate');
		$this->_pGeoSearchBuilder = $this->_pEnvironment->getGeoSearchBuilder();
		$this->_pLanguageSwitcher = $pContainer->get(EstateDetailUrl::class);
		$this->_pWPOptionWrapper = $pContainer->get(WPOptionWrapperDefault::class);
		$this->_redirectIfOldUrl = $pContainer->get(Redirector::class);
	}

	/**
	 * Returns a shared global DI container instance.
	 * Avoids rebuilding the container multiple times per request.
	 *
	 * @return Container
	 */
	private static function getGlobalContainer(): Container
	{
		static $pGlobalContainer = null;
		if ($pGlobalContainer === null) {
			$pContainerBuilder = new ContainerBuilder;
			$pContainerBuilder->addDefinitions(ONOFFICE_DI_CONFIG_PATH);
			$pGlobalContainer = $pContainerBuilder->build();
		}
		return $pGlobalContainer;
	}

	/**
	 * @return int
	 * @throws API\ApiClientException
	 */
	protected function getNumEstatePages()
	{
		$recordNumOverAll = $this->getEstateOverallCount();
		$recordsPerPageView = $this->_pDataView->getRecordsPerPage();
		// 20 is the default of API in case recordsPerPage <= 0
		$recordsPerPage = $recordsPerPageView <= 0 ? 20 : $recordsPerPageView;
		$numEstatePages = (int)ceil($recordNumOverAll / $recordsPerPage);

		return $numEstatePages;
	}


	/**
	 * @return int
	 */
	protected function getRecordsPerPage()
	{
		return $this->_pDataView->getRecordsPerPage();
	}

	/**
	 * @return array
	 */
	protected function getPreloadEstateFileCategories()
	{
		return $this->_pDataView->getPictureTypes();
	}

	/**
	 * @param int $currentPage
	 * @param DataView $pDataListView
	 * @throws API\APIEmptyResultException
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @throws UnknownViewException
	 * @throws HttpFetchNoResultException
	 * @throws API\ApiClientException
	 */
	public function loadEstates(int $currentPage = 1, ?DataView $pDataListView = null)
	{
		if ($pDataListView === null) {
			$pDataListView = $this->_pDataView;
		}
		$this->_pEnvironment->getFieldnames()->loadLanguage();
		if ($this->_pDataView instanceof DataListView && $this->_pDataView->getSortBySetting() === DataListView::SHOW_MARKED_PROPERTIES_SORT) {
			$this->loadRecordsOrderEstatesByTags($currentPage);
		} else {
			$this->loadRecords($currentPage);
		}

		$fileCategories = $this->getPreloadEstateFileCategories();

		$estateIds = $this->getEstateIdToForeignMapping($this->_records);

		if ($estateIds !== []) {
			// --- BATCHED Phase 2: Queue idsfromrelation + estatepictures, send together ---
			$pSDKWrapper = $this->_pEnvironment->getSDKWrapper();

			// Queue idsfromrelation (contact persons)
			$pRelationAction = new APIClientActionGeneric($pSDKWrapper, onOfficeSDK::ACTION_ID_GET, 'idsfromrelation');
			$pRelationAction->setParameters([
				'parentids' => array_keys($estateIds),
				'relationtype' => onOfficeSDK::RELATION_TYPE_CONTACT_BROKER,
			]);
			$pRelationAction->addRequestToQueue();

			// Queue estatepictures
			$this->_pEstateFiles = $this->_pEnvironment->getEstateFiles();
			$pPicturesAction = null;
			if (count($fileCategories) > 0) {
				$pPicturesAction = new APIClientActionGeneric($pSDKWrapper, onOfficeSDK::ACTION_ID_GET, 'estatepictures');
				$pPicturesAction->setParameters([
					'estateids' => array_values($estateIds),
					'categories' => $fileCategories,
					'language' => Language::getDefault(),
				]);
				$pPicturesAction->addRequestToQueue();
			}

			// Send idsfromrelation + estatepictures in ONE HTTP request
			$pSDKWrapper->sendRequests();

			// Process idsfromrelation results
			$this->collectEstateContactPerson($pRelationAction->getResultRecords(), $estateIds);

			// Process estatepictures results
			if ($pPicturesAction !== null && $pPicturesAction->getResultStatus()) {
				$this->_pEstateFiles->collectEstateFilesFromRecords($pPicturesAction->getResultRecords());
			}

			// --- BATCHED Phase 3: file GETs (already batched internally) ---
			try {
				$this->_pEstateFiles->getFilesByEstateIds($estateIds, $pSDKWrapper);
			} catch (\onOffice\SDK\Exception\HttpFetchNoResultException $e) {
				// Estate files could not be fetched — continue without images
			}
		}

		if ($pDataListView->getRandom()) {
			$this->_pEnvironment->shuffle($this->_records);
		}

		$this->_numEstatePages = $this->getNumEstatePages();
		$this->resetEstateIterator();
		$this->buildFieldsCollectionForEstate();
	}

	/**
	 * @return EstateList
	 * @throws API\APIEmptyResultException
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @throws UnknownViewException
	 * @throws HttpFetchNoResultException
	 * @throws API\ApiClientException
	 */
	public function getEstateListForMap(): EstateList
	{
		$pEstateListForMap = clone $this;
		$pEstateListForMap->_pDataView = clone $this->_pDataView;
		// No record limit is derived from getEstateOverallCount() here: that count belongs to
		// the list query and using it as the map's listlimit truncated the map to the first N
		// records of whatever the map query returned.
		$pEstateListForMap->loadEstatesForMap(1);
		$pEstateListForMap->resetEstateIterator();

		return $pEstateListForMap;
	}

	/**
	 *
	 */
	private function buildFieldsCollectionForEstate()
	{
		$this->_pFieldsCollection = new FieldsCollection();
		$pFieldBuilderShort = $this->_pEnvironment->getContainer()->get(FieldsCollectionBuilderShort::class);
		$listType = method_exists($this->_pDataView, 'getListType') ? $this->_pDataView->getListType() : null;
		$pFieldBuilderShort
			->addFieldsAddressEstate($this->_pFieldsCollection)
			->addFieldsEstateGeoPositionFrontend($this->_pFieldsCollection)
			->addCustomLabelFieldsEstateFrontend($this->_pFieldsCollection, $this->_pDataView->getName(), $listType);
	}

	/**
	 * @param int $currentPage
	 * @throws UnknownViewException
	 * @throws API\ApiClientException
	 */
	private function loadRecords(int $currentPage)
	{
		// Same ordering constraint as loadRecordsForMap(): getEstateParameters() flushes the
		// request queue for a contact-bound list, so both parameter sets are built first.
		$estateParameters = $this->getEstateParameters($currentPage, $this->_formatOutput);
		$estateParametersRaw = $this->getEstateParameters($currentPage, false);

		$this->_pApiClientAction->setParameters($estateParameters);
		$this->_pApiClientAction->addRequestToQueue();

		$estateParametersRaw['data'] = $this->_pEnvironment->getEstateStatusLabel()->getFieldsByPrio();
		$estateParametersRaw['data'][] = 'vermarktungsart';
		$estateParametersRaw['data'][] = 'objektart';
		if ($this->hasPriceOnRequestField()) {
			$estateParametersRaw['data'][] = 'preisAufAnfrage';
		}
		$estateParametersRaw['data'][] = 'virtualAddress';
		$estateParametersRaw['data'][] = 'provisionsfrei';
		$estateParametersRaw['data'][] = 'nutzungsart';
		$estateParametersRaw['data'][] = 'waehrung';
		$estateParametersRaw['data'] = array_merge(
			$estateParametersRaw['data'],
			$this->_pDataView->getListFieldsShowPriceOnRequest()
		);

		if ($this->getShowTotalCostsCalculator()) {
			$fields = ['kaufpreis', 'aussen_courtage', 'bundesland', 'waehrung'];
			$estateParametersRaw['data'] = array_merge($estateParametersRaw['data'], $fields);
		}

		if ($this->getShowEnergyCertificate()) {
			$energyCertificateFields = $this->filterExistingEstateFields(
				['energieausweistyp', 'energyClass', 'energieausweistyp2', 'energyClass2']
			);
			$estateParametersRaw['data'] = array_merge($estateParametersRaw['data'], $energyCertificateFields);
		}

		$estateParametersRaw['data'] = array_values(array_unique($estateParametersRaw['data']));

		unset($estateParametersRaw['listname']);
		unset($estateParametersRaw['params_list_cache']);

		$pApiClientActionRawValues = clone $this->_pApiClientAction;
		$pApiClientActionRawValues->setParameters($estateParametersRaw);
		$pApiClientActionRawValues->addRequestToQueue()->sendRequests();

		$this->_records = $this->_pApiClientAction->getResultRecords();
		$recordsRaw = $pApiClientActionRawValues->getResultRecords();
		$this->_recordsRaw = array_combine(array_column($recordsRaw, 'id'), $recordsRaw);

		if (isset($estateParameters['filter']['geo'][0]['loc'])) {
			$perPage = $this->getRecordsPerPage();
			$offset = ($currentPage - 1) * $perPage;
			$this->_records = array_slice($this->_records, $offset, $perPage);
		}

		$this->loadMissingRawRecords($estateParametersRaw);
	}

	/**
	 * The formatted page can come from the list cache (sorted in PHP by the SDK), the raw page
	 * from the API. With equal sort values both pages can hold different estates, and an estate
	 * without raw values loses its reference flag and marketing status.
	 *
	 * @param array $estateParametersRaw
	 */
	private function loadMissingRawRecords(array $estateParametersRaw)
	{
		$missingIds = array_values(array_diff(
			array_column($this->_records, 'id'),
			array_keys($this->_recordsRaw)
		));

		if ($missingIds === []) {
			return;
		}

		$pApiClientActionMissingRaw = clone $this->_pApiClientAction;
		$pApiClientActionMissingRaw->setParameters([
			'data' => $estateParametersRaw['data'],
			'filter' => ['Id' => [['op' => 'IN', 'val' => $missingIds]]],
			'estatelanguage' => $estateParametersRaw['estatelanguage'],
			'outputlanguage' => $estateParametersRaw['outputlanguage'],
			'listlimit' => count($missingIds),
			'formatoutput' => false,
			'addMainLangId' => true,
		]);
		// Best effort: without the extra raw values the list still renders, only without labels.
		try {
			$pApiClientActionMissingRaw->addRequestToQueue()->sendRequests();
			$recordsMissingRaw = $pApiClientActionMissingRaw->getResultRecords();
		} catch (ApiClientException | HttpFetchNoResultException $pException) {
			error_log('onOffice: Missing raw estate values unavailable: ' . $pException->getMessage());
			return;
		}

		foreach ($recordsMissingRaw as $recordRaw) {
			$this->_recordsRaw[$recordRaw['id']] = $recordRaw;
		}
	}

	/**
	 * @param int $currentPage
	 * @throws UnknownViewException
	 * @throws API\ApiClientException
	 */
	private function loadRecordsOrderEstatesByTags(int $currentPage)
	{
		// The raw records carry the marketing-status fields that drive the tag-priority sort.
		$formattedRecordsRaw = $this->fetchDataForOrderEstatesByTags($currentPage, false);

		$this->_records = $this->_formatOutput
			? $this->fetchDataForOrderEstatesByTags($currentPage, true)
			: $formattedRecordsRaw;

		$numRecordsPerPage = $this->getRecordsPerPage();
		$startPosition = ($currentPage - 1) * $numRecordsPerPage;

		$combinedRawRecords = array_combine(array_column($formattedRecordsRaw, 'id'), $formattedRecordsRaw);
		$result = [];
		$this->processRecordsRawForOrderEsates($combinedRawRecords, $result);
		$pagedRecords = array_slice($result, $startPosition, $numRecordsPerPage, true);
		$this->_records = $pagedRecords;
	}

	/**
	 * @param int $currentPage
	 * @throws UnknownViewException
	 * @throws API\ApiClientException
	 */
	private function loadEstatesForMap(int $currentPage = 1)
	{
		$this->_pEnvironment->getFieldnames()->loadLanguage();

		$this->loadRecordsForMap($currentPage);

		$this->resetEstateIterator();
	}

	/**
	 * @param int $currentPage
	 * @throws ApiClientException
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @throws UnknownViewException
	 */
	private function loadRecordsForMap(int $currentPage)
	{
		$allRecords = [];
		$allRecordsRaw = [];
		$offset = 0;

		do {
			// Both parameter sets are built before anything is queued. getEstateParameters()
			// sends requests of its own when the list is bound to a contact (shortcode
			// attribute 'address'): fetchEstatesForAddressIds() and collectCountEstates()
			// both call sendRequests(), which flushes whatever is already queued. Building
			// the raw parameters after the formatted request was queued therefore split the
			// two into separate send cycles, so _records and _recordsRaw could come from
			// different cache generations. estateIterator() then found no raw record for an
			// estate, left showGoogleMap unset and the theme dropped that estate's pin -
			// while the list, which is loaded separately, still showed the estate.
			$estateParameters = $this->getEstateParametersForMap($currentPage, $this->_formatOutput, $offset);
			$estateParametersRaw = $this->getEstateParametersForMap($currentPage, false, $offset);

			$this->_pApiClientAction->setParameters($estateParameters);
			$this->_pApiClientAction->addRequestToQueue();

			$pApiClientActionRawValues = clone $this->_pApiClientAction;
			$pApiClientActionRawValues->setParameters($estateParametersRaw);
			$pApiClientActionRawValues->addRequestToQueue();

			$this->_pEnvironment->getSDKWrapper()->sendRequests();

			$records = $this->_pApiClientAction->getResultRecords();
			$recordsRaw = $pApiClientActionRawValues->getResultRecords();

			// += keeps the estate id as key (array_merge() would renumber the numeric ids, after
			// which estateIterator() and getRawValues() can no longer look a record up) and it
			// deduplicates: a cache hit answers every listoffset with the full record set.
			$countBefore = count($allRecords);
			if (!empty($records)) {
				$allRecords += array_combine(array_column($records, 'id'), $records);
			}
			if (!empty($recordsRaw)) {
				$allRecordsRaw += array_combine(array_column($recordsRaw, 'id'), $recordsRaw);
			}

			$offset += count($records);
			// A random list has no listoffset, so its result cannot be paged through.
		} while (!$this->_pDataView->getRandom()
			&& count($records) === self::MAP_BATCH_SIZE
			&& count($allRecords) > $countBefore);

		$this->_records = $allRecords;
		$this->_recordsRaw = $allRecordsRaw;
	}

	/**
	 * The map has to query exactly the same estates as the list, so its parameters are the
	 * list's parameters with only the field set, the cache key and the paging replaced.
	 * Building the filters a second time here let them drift apart from the list: the
	 * address binding, filterid, georangesearch, geo_search and the sorting were missing,
	 * so the map queried a wider set and then truncated it to the wrong records.
	 *
	 * @param int $currentPage
	 * @param bool $formatOutput
	 * @param int $offset
	 * @return array
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @throws UnknownViewException
	 */
	private function getEstateParametersForMap(int $currentPage, bool $formatOutput, int $offset = 0)
	{
		$requestParams = $this->getEstateParameters($currentPage, $formatOutput);

		$requestParams['data'] = [
			'breitengrad',
			'laengengrad',
			'objekttitel',
			'strasse',
			'hausnummer',
			'plz',
			'ort',
			'land',
			'virtualAddress',
            'referenz',
			// Needed by EstateViewFieldModifierTypeEstateGeoBase::reduceRecord() to decide
			// whether breitengrad/laengengrad should be zeroed out or replaced with the
			// virtual-address coordinates. Without these, the missing keys are treated as
			// falsy and the real coordinates get zeroed for every estate (P#165597 regression).
			'objektadresse_freigeben_api',
			'virtualLatitude',
			'virtualLongitude',
			'virtualStreet',
			'virtualHouseNumber',
			// Needed so estateIterator()'s MODIFIER_TYPE_MAP branch can read
			// $recordRaw['showGoogleMap'] — without it isset() never passes and
			// $recordModified['showGoogleMap'] is left unset for every estate.
			'showGoogleMap',
		];

		$requestParams['listlimit'] = self::MAP_BATCH_SIZE;
		// getEstateParameters() omits listoffset for a random list; keep it omitted there.
		if (array_key_exists('listoffset', $requestParams)) {
			$requestParams['listoffset'] = $offset;
		}

		if (isset($requestParams['listname'])) {
			// Own cache key for the map: it fetches only map fields, but the list cache key
			// ignores the field set — sharing it would overwrite the list's values (P#150089).
			$requestParams['listname'] = $this->_pDataView->getName() . self::MAP_CACHE_LISTNAME_MARKER;
		}
		// The cron warms the list under the list's own field set. Looking the map up under
		// those parameters would answer a map request with list records.
		unset($requestParams['params_list_cache']);

		return $requestParams;
	}

	/**
	 * @param array $recordsRaw
	 * @param array $result
	 */
	private function processRecordsRawForOrderEsates(&$recordsRaw, &$result)
	{
		foreach ($recordsRaw as $recordRaw) {
			$labelTag = $this->getInfoTagOfProperty($recordRaw["elements"]);
			$this->_recordsRaw[$recordRaw['id']] = $recordRaw;
			$this->_recordsRaw[$recordRaw['id']]["elements"]["tagNameOfEstate"] = $labelTag[1] ?? '';

			$records = array_filter($this->_records, function ($record) use ($recordRaw) {
				return $recordRaw['id'] === $record['id'];
			});

			$result = array_merge($result, $records);
		}
	}

	/**
	 * @param array $infoTagOfProperty
	 * @return array
	 */
	private function getInfoTagOfProperty(array $infoTagOfProperty): array
	{
		$sortByTags = preg_split("/,/", $this->_pDataView->getMarkedPropertiesSort());

		foreach ($sortByTags as $index => $key) {
			if (($infoTagOfProperty["vermarktungsart"] === $key && $infoTagOfProperty["verkauft"] === "1") ||
				(isset($infoTagOfProperty[$key]) && $infoTagOfProperty[$key] === "1")
			) {
				return [$index, $key];
			}
		}

		return [array_search("no_marker", $sortByTags), ''];
	}

	/**
	 * @param int $currentPage
	 * @param bool $formatOutput
	 * @return array
	 */
	private function fetchDataForOrderEstatesByTags(int $currentPage, bool $formatOutput): array
	{
		$language = Language::getDefault();
		$pListView = $this->filterActiveInputFields($this->_pDataView);
		$filter = $this->_pEnvironment->getDefaultFilterBuilder()->buildFilter();

        if (!empty($this->_filterAddressId)) {
            $addressList = $this->_pEnvironment->getAddressList();
            $addressList->fetchEstatesForAddressIds([$this->_filterAddressId]);
            $estateIds = $addressList->getEstateIdsForContact($this->_filterAddressId);
            $filter['Id'] = [["op" => "IN", "val" => $estateIds]];
        }

		$numRecordsPerPage = 500;

		$pFieldModifierHandler = new ViewFieldModifierHandler(
			$pListView->getFields(),
			onOfficeSDK::MODULE_ESTATE
		);

		$aggregatedData = [];
		$seenIds = [];
		$totalFetched = 0;
		$this->_currentEstatePage = $currentPage;

		// Route the marketing-status sequence sort through the list cache, exactly like the
		// standard list path (getEstateParameters). When the list has been pre-warmed, the SDK
		// serves the full record set from cache instead of hitting the API page by page.
		$useListCache = $pListView instanceof DataListView
			&& empty($this->_filterAddressId)
			&& $formatOutput === true;
		$paramsListCache = $useListCache
			? $this->getEstateListParametersForCache($formatOutput, $language)
			: null;

		do {
			$offset = $totalFetched;
			$requestParams = [
				'data' => $pFieldModifierHandler->getAllAPIFields(),
				'filter' => $filter,
				'listlimit' => $numRecordsPerPage,
				'estatelanguage' => $language,
				'outputlanguage' => $language,
				'listoffset' => $offset,
				'formatoutput' => $formatOutput,
				'addMainLangId' => true,
			];
			// Route every page through the listname cache key: a pre-warmed entry holds the full
			// set and is sliced per page; partial live pages are not persisted (see ApiCall).
			if ($useListCache) {
				$requestParams = ['listname' => $this->_pDataView->getName()] + $requestParams;
				$requestParams['params_list_cache'] = $paramsListCache;
			}
			if ($formatOutput !== true) {
				$requestParams['data'] = $this->_pEnvironment->getEstateStatusLabel()->getFieldsByPrio();
				$requestParams['data'][] = 'vermarktungsart';
				if ($this->hasPriceOnRequestField()) {
					$requestParams['data'][] = 'preisAufAnfrage';
				}
				$requestParams['data'][] = 'waehrung';
			}
			if ($this->enableShowPriceOnRequestText() && $this->hasPriceOnRequestField() && !in_array('preisAufAnfrage', $requestParams['data'], true)) {
				$requestParams['data'][] = 'preisAufAnfrage';
			}
			if ($pListView->getName() === 'detail') {
				if ($this->getViewRestrict()) {
					$requestParams['filter']['referenz'][] = ['op' => '=', 'val' => 0];
				}
			} elseif ($this->getShowReferenceEstate() === DataListView::HIDE_REFERENCE_ESTATE) {
				$requestParams['filter']['referenz'][] = ['op' => '=', 'val' => 0];
			} elseif ($this->getShowReferenceEstate() === DataListView::SHOW_ONLY_REFERENCE_ESTATE) {
				$requestParams['filter']['referenz'][] = ['op' => '=', 'val' => 1];
			}

			$requestParams += $this->addExtraParams();
			// Geo range search parameters are not part of the listname cache key; bypass the
			// list cache so the geo restriction is applied by the API (same guard as in
			// getEstateParameters).
			if (isset($requestParams['georangesearch'])) {
				unset($requestParams['listname']);
				unset($requestParams['params_list_cache']);
			}

			$this->_pApiClientAction->setParameters($requestParams);
			$this->_pApiClientAction->addRequestToQueue()->sendRequests();
			$result = $this->_pApiClientAction->getResultRecords();

			// Deduplicate by estate id: a cache hit returns the full record set on every
			// iteration (the cache ignores listoffset for the raw response), so without this
			// the loop would both duplicate records and never terminate for lists whose size
			// is an exact multiple of the page size.
			$newRecords = [];
			foreach ($result as $record) {
				$id = $record['id'] ?? null;
				if ($id !== null && isset($seenIds[$id])) {
					continue;
				}
				if ($id !== null) {
					$seenIds[$id] = true;
				}
				$newRecords[] = $record;
			}

			$aggregatedData = array_merge($aggregatedData, $newRecords);
			$totalFetched += count($newRecords);
		} while (count($result) == $numRecordsPerPage && count($newRecords) > 0);

		if ($formatOutput !== true) {
			usort($aggregatedData, [$this, 'sortMarkedProperties']);
		}

		return $aggregatedData;
	}

	/**
	 * @param array $recordA
	 * @param array $recordB
	 */
	private function sortMarkedProperties($recordA, $recordB)
	{
		$aPriority = $this->getInfoTagOfProperty($recordA['elements'])[0];
		$bPriority = $this->getInfoTagOfProperty($recordB['elements'])[0];

		return $aPriority - $bPriority;
	}

	/**
	 * @param $inputs
	 * @return DataView
	 */

	private function filterActiveInputFields($inputs): DataView
	{
		$activeInputs = [];
		$recordType = onOfficeSDK::MODULE_ESTATE;
		$pFieldsCollection = new FieldsCollection();
		$pFieldBuilderShort = $this->_pEnvironment->getContainer()->get(FieldsCollectionBuilderShort::class);
		$pFieldBuilderShort
			->addFieldsAddressEstate($pFieldsCollection)
			->addFieldsEstateGeoPosisionBackend($pFieldsCollection);

		if (in_array('regionaler_zusatz', $inputs->getFields(), true)) {
			$pFieldBuilderShort->addFieldsAddressEstateWithRegionValues($pFieldsCollection);
		}

		foreach ($inputs->getFields() as $name) {
			if ($pFieldsCollection->containsFieldByModule($recordType, $name)) {
				$activeInputs[] = $name;
			}
		}
		$inputs->setFields($activeInputs);
		return $inputs;
	}

	/**
	 * @param $inputs
	 * @return DataView
	 *
	 */

	private function filterActiveInputFilterableFields($inputs): DataView
	{
		$activeInputs = [];
		$recordType = onOfficeSDK::MODULE_ESTATE;
		$pFieldsCollection = new FieldsCollection();
		$pFieldBuilderShort = $this->_pEnvironment->getContainer()->get(FieldsCollectionBuilderShort::class);
		$pFieldBuilderShort
			->addFieldsAddressEstate($pFieldsCollection)
			->addFieldsEstateGeoPosisionBackend($pFieldsCollection);

		if (in_array('regionaler_zusatz', $inputs->getFilterableFields(), true)) {
			$pFieldBuilderShort->addFieldsAddressEstateWithRegionValues($pFieldsCollection);
		}

		foreach ($inputs->getFilterableFields() as $name) {
			if ($pFieldsCollection->containsFieldByModule($recordType, $name)) {
				$activeInputs[] = $name;
			}
		}
		$inputs->setFilterableFields($activeInputs);

		return $inputs;
	}

	/**
	 * @param string $lang
	 * @param bool $formatOutput
	 * @return array
	 * @throws UnknownViewException
	 */
	public function getEstateListParametersForCache (bool $formatOutput, ?string $lang = null)
	{
		$pListView = $this->filterActiveInputFields($this->_pDataView);
		$pFieldModifierHandler = new ViewFieldModifierHandler($pListView->getFields(), onOfficeSDK::MODULE_ESTATE);

		$lang = $lang ?? Language::getDefault();

		$filter = $this->getDefaultFilterBuilder()->getDefaultFilter();
		$fields = $pFieldModifierHandler->getAllAPIFields();

		if($formatOutput === false) {
			$fields = array_merge(
				$fields,
				$this->_pEnvironment->getEstateStatusLabel()->getFieldsByPrio(),
				// Needed so the marketing-status sequence sort (SHOW_MARKED_PROPERTIES_SORT)
				// can compute the marketing tag of each estate directly from the cache.
				['vermarktungsart']
			);
		}

		$requestParams = [
			'listname' => $this->_pDataView->getName(),
			'data' => $fields,
			'filter' => $filter,
			'estatelanguage' => $lang,
			'outputlanguage' => $lang,
			'listlimit' => 500,
			'formatoutput' => $formatOutput,
			'addMainLangId' => true
		];

		$requestParams['data'][] = $pListView->getSortby();
		$requestParams['data'] = array_merge($requestParams['data'], $pListView->getSortByUserValues());
		if ($this->hasPriceOnRequestField()) {
			$requestParams['data'][] = 'preisAufAnfrage';
		}
		$requestParams['data'][] = 'provisionsfrei';
		$requestParams['data'][] = 'referenz';
		$requestParams['sortby'] = $pListView->getSortby();
		$requestParams['sortorder'] = $pListView->getSortorder();


		if ($this->getShowReferenceEstate() === DataListView::HIDE_REFERENCE_ESTATE) {
			$requestParams['filter']['referenz'][] = ['op' => '=', 'val' => 0];
		} elseif ($this->getShowReferenceEstate() === DataListView::SHOW_ONLY_REFERENCE_ESTATE) {
			$requestParams['filter']['referenz'][] = ['op' => '=', 'val' => 1];
		}

		if ($pListView instanceof DataListView && $pListView->getFilterId() !== 0) {
			$requestParams['filterid'] = $pListView->getFilterId();
		}

		return $requestParams;
	}
	/**
	 * @param int $currentPage
	 * @param bool $formatOutput
	 * @return array
	 * @throws UnknownViewException
	 */
	private function getEstateParameters(int $currentPage, bool $formatOutput)
	{
		$language = Language::getDefault();
		$pListView = $this->filterActiveInputFields($this->_pDataView);
		$filter = $this->getDefaultFilterBuilder()->buildFilter();

		if ($this->_filterAddressId != 0) {
			$addressList = $this->_pEnvironment->getAddressList();
			$addressList->fetchEstatesForAddressIds([$this->_filterAddressId]);
			$estateIds = $addressList->getEstateIdsForContact($this->_filterAddressId);
			$filter['Id'] = [["op" => "IN", "val" => $estateIds]];
		}

		$numRecordsPerPage = $this->getRecordsPerPage();

		$pFieldModifierHandler = new ViewFieldModifierHandler(
			$pListView->getFields(),
			onOfficeSDK::MODULE_ESTATE
		);
		
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Geo search is a public filter, no nonce needed
		$hasGeoSearch = false;
		if ( isset( $_GET['geo_search'] ) ) {
			$geoSearch = sanitize_text_field( wp_unslash( $_GET['geo_search'] ) );
			$geoCoords = explode( ',', $geoSearch );
			if ( count( $geoCoords ) === 2 ) {
				$filter['geo'][0]['loc'] = $geoSearch;
				$hasGeoSearch = true;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if (!$hasGeoSearch) {
			unset($filter['geo']);
		}

		if ($hasGeoSearch) {
			$numRecordsPerPage = 500;
		}

		$requestParams = [
			'data' => $pFieldModifierHandler->getAllAPIFields(),
			'filter' => $filter,
			'estatelanguage' => $language,
			'outputlanguage' => $language,
			'listlimit' => $numRecordsPerPage,
			'formatoutput' => $formatOutput,
			'addMainLangId' => true,
		];

		if ($pListView instanceof DataListView) {
			$requestParams['params_list_cache'] = $this->getEstateListParametersForCache($formatOutput, $language);
			$requestParams = array('listname' => $this->_pDataView->getName()) + $requestParams;
		}

		if (!$pListView->getRandom()) {
			$offset = $hasGeoSearch ? 0 : ($currentPage - 1) * $numRecordsPerPage;
			$this->_currentEstatePage = $currentPage;
			$requestParams += [
				'listoffset' => $offset
			];
		}

		if ($this->enableShowPriceOnRequestText() && $this->hasPriceOnRequestField() && !in_array('preisAufAnfrage', $requestParams['data'], true)) {
			$requestParams['data'][] = 'preisAufAnfrage';
		}
		if ($pListView->getName() === 'detail') {
			if ($this->getViewRestrict()) {
				$requestParams['filter']['referenz'][] = ['op' => '=', 'val' => 0];
			}
		} elseif ($this->getShowReferenceEstate() === DataListView::HIDE_REFERENCE_ESTATE) {
			$requestParams['filter']['referenz'][] = ['op' => '=', 'val' => 0];
		} elseif ($this->getShowReferenceEstate() === DataListView::SHOW_ONLY_REFERENCE_ESTATE) {
			$requestParams['filter']['referenz'][] = ['op' => '=', 'val' => 1];
		}

		$requestParams += $this->addExtraParams();
		if (isset($requestParams['georangesearch'])) {
			unset($requestParams['listname']);
			unset($requestParams['params_list_cache']);
		}
		return $requestParams;
	}
	/**
	 * @param string $addressId
	 * @return string
	 */
	public function getAddressLink(string $addressId): string
	{
		$addressList = $this->_pEnvironment->getAddressList();
		return $addressList->getAddressLink(($addressId));
	}

	/**
	 * @return array
	 */
	protected function addExtraParams(): array
	{
		$pListView = $this->_pDataView;
		$requestParams = [];
		$filter = $this->getDefaultFilterBuilder()->buildFilter();

		if ($pListView->getSortby() !== '' && !$this->_pDataView->getRandom()) {
			$requestParams['sortby'] =  $pListView->getSortBy();
		}

		if ($pListView->getSortorder() !== '') {
			$requestParams['sortorder'] = $pListView->getSortorder();
		}

		if ($pListView instanceof DataListView && $pListView->getSortByTags() !== '' && $this->_pDataView->getSortBySetting() === DataListView::SHOW_MARKED_PROPERTIES_SORT) {
			$requestParams['sortby'] = $pListView->getSortByTags();
		}

		if ($pListView instanceof DataListView && $pListView->getSortByTagsDirection() !== '' && $this->_pDataView->getSortBySetting() === DataListView::SHOW_MARKED_PROPERTIES_SORT) {
			$requestParams['sortorder'] = $pListView->getSortByTagsDirection();
		}

		if ($pListView->getFilterId() !== 0) {
			$requestParams['filterid'] = $pListView->getFilterId();
		}

		// only do georange search if requested in listview configuration
		if (($pListView instanceof DataViewFilterableFields &&
			in_array(GeoPosition::FIELD_GEO_POSITION, $pListView->getFilterableFields(), true))) {
			$geoRangeSearchParameters = $this->getGeoSearchBuilder()->buildParameters();
			if ($geoRangeSearchParameters !== []) {
				$requestParams['georangesearch'] = $geoRangeSearchParameters;
			}
		}

		// only do georange search if requested in similar estate configuration
		if ($pListView instanceof DataViewSimilarEstates) {
			$geoRangeSearchParameters = $this->getGeoSearchBuilder()->buildParameters();

			if ($geoRangeSearchParameters !== []) {
				$requestParams['georangesearch'] = $geoRangeSearchParameters;
			}
		}

		if (
			isset($requestParams['sortby']) &&
			in_array($requestParams['sortby'], $pListView->getListFieldsShowPriceOnRequest()) &&
			$this->hasPriceOnRequestField()
		) {
			$sortKey = $requestParams['sortby'];
			$sortOrder = $requestParams['sortorder'] ?? null;

			$requestParams['sortby'] = ['preisAufAnfrage' => 'ASC', $sortKey => $sortOrder];
		}

		return $requestParams;
	}

	/**
	 * @param array $estateResponseArray
	 * @return array Mapping: mainEstateId => multiLangId
	 */
	private function getEstateIdToForeignMapping($estateResponseArray): array
	{
		$estateIds = [];

		foreach ($estateResponseArray as $estate) {
			$elements = $estate['elements'];
			$estateMainId = $elements['mainLangId'] ?? $estate['id'];
			$estateIds[$estateMainId] = $estate['id'];
		}

		return $estateIds;
	}

	/**
	 * @param array $responseArrayContacts
	 * @param array $estateIds
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	private function collectEstateContactPerson($responseArrayContacts, array $estateIds)
	{
		$records = $responseArrayContacts[0]['elements'] ?? [];
		$allAddressIds = [];

		foreach ($records as $estateId => $addressIds) {
			$subjectEstateId = $estateIds[$estateId];
			$this->_estateContacts[$subjectEstateId] = $addressIds;
			$allAddressIds = array_unique(array_merge($allAddressIds, $addressIds));
		}

		$fields = $this->_pDataView->getAddressFields();

		if ($this->_pDataView instanceof DataListView) {
			$fields = ['Name', 'Vorname', 'imageUrl'];
		}

		if ($this->_pDataView instanceof DataDetailView && !empty($this->_pDataView->getContactImageTypes())) {
			if (in_array(ImageTypes::PASSPORTPHOTO, $this->_pDataView->getContactImageTypes()) && !in_array('imageUrl', $fields)) {
				$fields[] = 'imageUrl';
			}
			if (in_array(ImageTypes::BILDWEBSEITE, $this->_pDataView->getContactImageTypes())) {
				$fields[] = ImageTypes::BILDWEBSEITE;
			}
		}

		$defaultFields = ['defaultemail' => 'Email', 'defaultphone' => 'Telefon1', 'defaultfax' => 'Telefax1'];
		foreach ($defaultFields as $defaultField => $newField) {
			if (in_array($defaultField, $fields)) {
				$key = array_search($defaultField, $fields);
				unset($fields[$key]);
				if (!in_array($newField, $fields)) {
					$fields[$key] = $newField;
				}
			}
		}
		ksort($fields);

		if ($fields !== [] && $allAddressIds !== []) {
			if ($this->_pDataView instanceof DataDetailView && $this->_pDataView->getContactPerson() === DataDetailView::SHOW_MAIN_CONTACT_PERSON) {
				$allAddressIds = [$allAddressIds[0]];
			}

			try {
				$addressList = $this->_pEnvironment->getAddressList();

				$pDefaultFilterBuilder = new DefaultFilterBuilderDetailViewAddress();
				$addressList->setDefaultFilterBuilder($pDefaultFilterBuilder);
				$addressList->loadBrokerAddressesById($allAddressIds, $fields, false);
			} catch (API\ApiClientException $exception) {
				error_log('onOffice: Address list data unavailable: ' . $exception->getMessage());
			}
		}
	}

	/**
	 * @param string $modifier
	 * @param bool $checkEstateIdRequestGuard
	 * @return ArrayContainerEscape
	 * @throws UnknownFieldException
	 */
	public function estateIterator($modifier = EstateViewFieldModifierTypes::MODIFIER_TYPE_DEFAULT, $checkEstateIdRequestGuard  = false)
	{
		global $numpages, $multipage, $more, $paged;

		if (
			null !== $this->_numEstatePages &&
			!$this->_pDataView->getRandom()
		) {
			$multipage = true;

			$paged = $this->_currentEstatePage;
			$more = true;
			$numpages = $this->_numEstatePages;
		}

		$pEstateFieldModifierHandler = $this->_pEnvironment->getViewFieldModifierHandler($this->_pDataView->getFields(), $modifier);

		$currentRecord = current($this->_records);
		next($this->_records);

		if (false === $currentRecord) {
			return false;
		}
		$this->_currentEstate['id'] = $currentRecord['id'];
		$recordElements = $currentRecord['elements'];
		$this->_currentEstate['mainId'] = $recordElements['mainLangId'] ??
			$this->_currentEstate['id'];
		$this->_currentEstate['title'] = $currentRecord['elements']['objekttitel'] ?? '';

		$recordModified = $pEstateFieldModifierHandler->processRecord($currentRecord['elements']);
		$recordRaw = $this->_recordsRaw[$this->_currentEstate['id']]['elements'] ?? [];

		if ($this->getShowEstateMarketingStatus()) {
			$pEstateStatusLabel = $this->_pEnvironment->getEstateStatusLabel();
			$recordModified['vermarktungsstatus'] = $pEstateStatusLabel->getLabel($recordRaw);
		}

		if ($this->getShowTotalCostsCalculator()) {
			$externalCommission = $this->getExternalCommission($recordRaw['aussen_courtage'] ?? '');
			$propertyTransferTax = $this->_pDataView->getPropertyTransferTax();
		
			if (!empty((float) $recordRaw['kaufpreis']) && !empty($recordRaw['bundesland'])) {
				$costsCalculator = $this->_pEnvironment->getContainer()->get(CostsCalculator::class);
		
				
				$this->_totalCostsData = $costsCalculator->getTotalCosts($recordRaw, $propertyTransferTax, $externalCommission);
				
			}
		}

		if ($modifier === EstateViewFieldModifierTypes::MODIFIER_TYPE_MAP && $this->_pDataView instanceof DataListView) {
			// The formatted record carries showGoogleMap too (getEstateParametersForMap()
			// requests it for both the formatted and the raw map query). Fall back to it when
			// the raw record is missing, so the decision is still made on a value the API
			// returned instead of leaving showGoogleMap unset - which the map templates read
			// as "do not show" and which silently drops the estate's pin.
			$recordRawMap = $recordRaw !== [] ? $recordRaw : $recordElements;

			if (isset($recordRawMap['showGoogleMap']) && ($recordRawMap['showGoogleMap'] === '0' || $recordRawMap['showGoogleMap'] === 0 || $recordRawMap['showGoogleMap'] === false)) {
				$recordModified['showGoogleMap'] = false;
			}
			elseif (isset($recordRawMap['showGoogleMap']) && ($recordRawMap['showGoogleMap'] === '1' || $recordRawMap['showGoogleMap'] === 1 || $recordRawMap['showGoogleMap'] === true)) {
				$recordModified['showGoogleMap'] = true;
			}
		}

		if ($checkEstateIdRequestGuard && $this->_pWPOptionWrapper->getOption('onoffice-settings-title-and-description') == 0) {
			add_action('wp_head', function () use ($recordModified) {
				echo '<meta name="description" content="' . esc_attr(isset($recordModified["objektbeschreibung"])
					? $this->limit_characters($recordModified["objektbeschreibung"]) : null) . '" />';
			});
		}

		$WPPluginChecker = new WPPluginChecker;
		$isSEOPluginActive = $WPPluginChecker->isSEOPluginActive();
		$openGraphStatus = $this->_pWPOptionWrapper->getOption('onoffice-settings-opengraph');
		$twitterCardsStatus = $this->_pWPOptionWrapper->getOption('onoffice-settings-twittercards');
		if ($checkEstateIdRequestGuard && $openGraphStatus && !$isSEOPluginActive) {
			$this->addMetaTags(GenerateMetaDataSocial::OPEN_GRAPH_KEY, $recordModified);
		}
		if ($checkEstateIdRequestGuard && $twitterCardsStatus && !$isSEOPluginActive) {
			$this->addMetaTags(GenerateMetaDataSocial::TWITTER_KEY, $recordModified);
		}

		if (!empty($recordModified['multiParkingLot'])) {
			$parking = $this->_pEnvironment->getContainer()->get(FieldParkingLot::class);
			$recordModified['multiParkingLot'] = $parking->renderParkingLot($recordModified, $recordRaw['waehrung'] ?? '');
		}

		if (isset($recordModified['regionaler_zusatz']) && is_array($recordModified['regionaler_zusatz'])) {
			$recordModified['regionaler_zusatz'] = $recordModified['regionaler_zusatz'][0] ?? '';
		}

		$recordModified = new ArrayContainerEscape($recordModified);

		$isPriceOnRequest = (int) ($recordRaw['preisAufAnfrage'] ?? 0) === (int) DataListView::SHOW_PRICE_ON_REQUEST;
		if ($this->hasPriceOnRequestField() && $isPriceOnRequest) {
			if ($this->enableShowPriceOnRequestText()) {
				$priceFields = $this->_pDataView->getListFieldsShowPriceOnRequest();
				
				// Ensure the fallback computed price is also masked if utilized by the template
				if (!in_array('calculatedPrice', $priceFields, true)) {
					$priceFields[] = 'calculatedPrice';
				}

				foreach ($priceFields as $priceField) {
					$this->displayTextPriceOnRequest($recordModified, $priceField, $recordRaw);
				}
				$this->_totalCostsData = [];
			}
		}
		// do not show priceOnRequest as single Field
		unset($recordModified['preisAufAnfrage']);

		return $recordModified;
	}

	/**
	 * @param string $externalCommission
	 * @return mixed
	 */
	private function getExternalCommission(string $externalCommission)
	{
		if (preg_match('/(\d+[,]?\d*)/', $externalCommission, $matches)) {
			return floatval(str_replace(',', '.', $matches[1]));
		}

		return null;
	}

	/**
	 * @return array
	 */
	public function getTotalCostsData(): array
	{
		return $this->_totalCostsData;
	}

	/**
	 * @param ArrayContainerEscape|array $recordModified
	 * @param string $field
	 * @param array $recordRaw
	*/
	private function displayTextPriceOnRequest(&$recordModified, $field, array $recordRaw = [])
	{
		if (empty($recordModified[$field])) {
			return;
		}

		$marketingType = strtolower($recordRaw['vermarktungsart'] ?? '');

		$isRentField = in_array($field, ['kaltmiete', 'warmmiete', 'nettokaltmiete', 'pacht'], true);
		$isSaleField = in_array($field, ['kaufpreis'], true);

		// CRITICAL: Unset irrelevant fields so the theme's foreach loop skips them entirely
		if ($marketingType === 'kauf' && $isRentField) {
			unset($recordModified[$field]);
			return;
		}
		if ($marketingType === 'miete' && $isSaleField) {
			unset($recordModified[$field]);
			return;
		}

		$recordModified[$field] = esc_html__('Price on request', 'onoffice-for-wp-websites');
	}

	/**
	 * @return bool
	 */
	private function hasPriceOnRequestField(): bool
	{
		if ($this->_hasPriceOnRequestField !== null) {
			return $this->_hasPriceOnRequestField;
		}

		try {
			$this->_pEnvironment->getFieldnames()->getFieldInformation('preisAufAnfrage', onOfficeSDK::MODULE_ESTATE);
			$this->_hasPriceOnRequestField = true;
		} catch (UnknownFieldException $pE) {
			$this->_hasPriceOnRequestField = false;
		}

		return $this->_hasPriceOnRequestField;
	}

	/**
	 * Removes the fields the client's enterprise does not know. Requesting an unknown
	 * field makes the API fail with error 141, which breaks the whole page.
	 *
	 * @param string[] $fields
	 * @return string[]
	 */
	private function filterExistingEstateFields(array $fields): array
	{
		$pFieldnames = $this->_pEnvironment->getFieldnames();

		return array_values(array_filter($fields, function (string $field) use ($pFieldnames): bool {
			try {
				$pFieldnames->getFieldInformation($field, onOfficeSDK::MODULE_ESTATE);
				return true;
			} catch (UnknownFieldException $pE) {
				return false;
			}
		}));
	}

	public function custom_pre_get_document_title($title_parts_array, $recordModified)
	{
		if (isset($recordModified["objekttitel"])) {
			$title_parts_array = $recordModified["objekttitel"];
		}

		return $title_parts_array;
	}

	/**
	 * Set limit character for SEO meta description
	 * @param string $text
	 * @return string
	 */
	private function limit_characters(string $text): string
	{
		if (strlen($text) > self::DEFAULT_LIMIT_CHARACTER_DESCRIPTION) {
			$shortenedText = substr($text, 0, self::DEFAULT_LIMIT_CHARACTER_DESCRIPTION);
			if (substr($text, self::DEFAULT_LIMIT_CHARACTER_DESCRIPTION, 1) != ' ') {
				$shortenedText = substr($shortenedText, 0, strrpos($shortenedText, ' '));
			}
			$text = $shortenedText;
		}

		return $text;
	}

	public function getRawValues(): ArrayContainerEscape
	{
		return new ArrayContainerEscape($this->_recordsRaw);
	}

	/**
	 * @return int
	 * @throws API\ApiClientException
	 */
	public function getEstateOverallCount()
	{
		return $this->_pApiClientAction->getResultMeta()['cntabsolute'];
	}

	/**
	 * Resolve the total number of estates for this list through the regular list cache
	 * lifecycle, without loading estate pictures, contacts or raw values.
	 *
	 * The request is built with the exact same parameters as loadRecords()'s main
	 * request, so it produces the identical DBCache key. On a cache hit no additional
	 * API call is made; on a miss the regular data-creation process runs and warms the
	 * list cache before the count is returned. This lets the estate search preview reuse
	 * the estate list's cache entry instead of issuing its own isolated API request.
	 *
	 * @return int
	 * @throws API\ApiClientException
	 * @throws UnknownViewException
	 */
	public function getEstateOverallCountFromCache(): int
	{
		$estateParameters = $this->getEstateParameters(1, $this->_formatOutput);
		$this->_pApiClientAction->setParameters($estateParameters);
		$this->_pApiClientAction->addRequestToQueue()->sendRequests();

		return (int) $this->getEstateOverallCount();
	}

	/**
	 * @param string $field
	 * @return string
	 */
	public function getFieldLabel($field): string
	{
		$recordType = onOfficeSDK::MODULE_ESTATE;
		$pLanguage = $this->_pEnvironment->getContainer()->get( Language::class )->getLocale();

		try {
			$label = $this->_pFieldsCollection->getFieldByModuleAndName($recordType, $field)->getLabel();
		} catch (UnknownFieldException $pE) {
			$label = $this->getEnvironment()->getFieldnames()->getFieldLabel($field, $recordType);
		}

		if ($this->_pDataView instanceof DataDetailView || $this->_pDataView instanceof DataViewSimilarEstates) {
			$dataView = $this->_pDataView->getCustomLabels();
			if (!empty($dataView[$field][$pLanguage])) {
				$label = $dataView[$field][$pLanguage];
			}
		}

		$fieldNewName = esc_html($label);
		return $fieldNewName;
	}

	/**
	 * @param string $field
	 * @return array
	 */
	public function getPermittedValues(string $field): array
	{
		$recordType = onOfficeSDK::MODULE_ESTATE;
		if (!$this->_pFieldsCollection->containsFieldByModule($recordType, $field)) {
			return [];
		}

		$values = $this->_pFieldsCollection->getFieldByModuleAndName($recordType, $field)->getPermittedvalues();

		if (in_array($field, ['energyClass', 'energyClass2'], true)) {
			$preferredOrder = ['A+', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
			usort($values, function ($a, $b) use ($preferredOrder) {
				$posA = array_search($a, $preferredOrder);
				$posB = array_search($b, $preferredOrder);
				return $posA - $posB;
			});
		}

		return $values;
	}

	/**
	 * @return string
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	public function getEstateLink(): string
	{
		$pageId = $this->_pEnvironment->getDataDetailViewHandler()
			->getDetailView()->getPageId();

		$fullLink = '#';
		if ($pageId !== 0) {
			$estate   = $this->_currentEstate['mainId'];
			$title    = $this->_currentEstate['title'] ?? '';
			$url      = get_page_link($pageId);
			$fullLink = $this->_pLanguageSwitcher->createEstateDetailLink($url, $estate, $title);

			$fullLinkElements = wp_parse_url($fullLink);
			if (empty($fullLinkElements['query'])) {
				$fullLink .= '/';
			}
		}

		return $fullLink;
	}

	/**
	 * @param array $types
	 * @return array
	 */
	public function	getEstatePictures(?array $types = null)
	{
		$estateId = $this->_currentEstate['id'];
		$estateFiles = [];
		$estateImages = $this->_pEstateFiles->getEstatePictures($estateId);

		foreach ($estateImages as $image) {
			if (null !== $types && !in_array($image['type'], $types, true)) {
				continue;
			}
			$estateFiles[] = $image['id'];
		}

		return $estateFiles;
	}

	/**
	 * Not supported in list view
	 * @return array Returns an array if Movie Links are active and displayed as Link
	 */
	public function getEstateMovieLinks(): array
	{
		return [];
	}

	/**
	 * Not supported in list view
	 * @param array $options
	 * @return array
	 */
	public function getMovieEmbedPlayers(array $options = []): array
	{
		return [];
	}

	/**
	 * @param int $imageId
	 * @param array $options
	 * @return string
	 */
	public function getEstatePictureUrl($imageId, ?array $options = null)
	{
		$currentEstate = $this->_currentEstate['id'];
		return $this->_pEstateFiles->getEstateFileUrl($imageId, $currentEstate, $options);
	}

	/**
	 * @return array
	 */
	public function getEstateFilesInfo(): array
	{
		$currentEstate = $this->_currentEstate['mainId'];
		return $this->_pEstateFiles->getEstateAllFilesById($currentEstate);
	}

	/**
	 * @return int
	 */
	public function getEstateFilesCount(): int
	{
		$currentEstate = $this->_currentEstate['mainId'];
		return count($this->_pEstateFiles->getEstateAllFilesById($currentEstate));
	}

	/**
	 * @param int $imageId
	 * @return string
	 */
	public function getEstatePictureTitle($imageId)
	{
		$currentEstate = $this->_currentEstate['id'];
		return $this->_pEstateFiles->getEstatePictureTitle($imageId, $currentEstate);
	}

	/**
	 * @param int $imageId
	 * @param int $breakpoint
	 * @param float|null $width
	 * @param float|null $height
	 * @param bool $maxWidth
	 * @return string
	 */
	public function getResponsiveImageSource(int $imageId, int $breakpoint, ?float $width = null, ?float $height = null, bool $maxWidth = false)
	{
		$sourceTag = '<source media="(' . ($maxWidth ? 'max-width:' : 'min-width:') . $breakpoint . 'px)" srcset="';
		$pictureOptions1 = null;
		$pictureOptions15 = null;
		$pictureOptions2 = null;
		$pictureOptions3 = null;

		if (isset($width) || isset($height)) {
			$pictureOptions1 = ['width' => isset($width) ? $width : null, 'height' => isset($height) ? $height : null];
			$pictureOptions15 = ['width' => isset($width) ? round($width * 1.5) : null, 'height' => isset($height) ? round($height * 1.5) : null];
			$pictureOptions2 = ['width' => isset($width) ? round($width * 2) : null, 'height' => isset($height) ? round($height * 2) : null];
			$pictureOptions3 = ['width' => isset($width) ?  round($width * 3) : null, 'height' => isset($height) ? round($height * 3) : null];
		}

		return  $sourceTag .
			$this->getEstatePictureUrl($imageId, $pictureOptions1) . ' 1x,' .
			$this->getEstatePictureUrl($imageId, $pictureOptions15) . ' 1.5x,' .
			$this->getEstatePictureUrl($imageId, $pictureOptions2) . ' 2x,' .
			$this->getEstatePictureUrl($imageId, $pictureOptions3) . ' 3x">';
	}

	/**
	 * @param int $imageId
	 * @return string
	 */
	public function getEstatePictureText($imageId)
	{
		$currentEstate = $this->_currentEstate['id'];
		return $this->_pEstateFiles->getEstatePictureText($imageId, $currentEstate);
	}

	/**
	 * @param int $imageId
	 * @return array
	 */
	public function getEstatePictureValues($imageId)
	{
		$currentEstate = $this->_currentEstate['id'];
		return $this->_pEstateFiles->getEstatePictureValues($imageId, $currentEstate);
	}

	/**
	 *
	 * @return bool
	 * @throws DependencyException
	 * @throws NotFoundException
	 */

	public function hasDetailView(): bool
	{
		return $this->_pEnvironment->getDataDetailViewHandler()->getDetailView()->hasDetailView();
	}

	/**
	 *
	 * @return bool
	 * @throws DependencyException
	 * @throws NotFoundException
	 */

	public function getViewRestrict(): bool
	{
		return $this->_pEnvironment->getDataDetailViewHandler()->getDetailView()->getViewRestrict();
	}

	/**
	 * @return array
	 */
	public function getEstateContactIds(): array
	{
		$recordId = $this->_currentEstate['id'];
		return $this->_estateContacts[$recordId] ?? [];
	}

	/**
	 * @return array
	 */
	public function getEstateContacts()
	{
		$addressIds = $this->getEstateContactIds();
		$pAddressList = $this->_pEnvironment->getAddressList();
		$result = [];

		foreach ($addressIds as $addressId) {
			$currentAddressData = $pAddressList->getAddressById($addressId);
			$pArrayContainerCurrentAddress = new ArrayContainerEscape($currentAddressData);
			$pArrayContainerCurrentAddress['imageAlt'] = $pAddressList->generateImageAlt($addressId);

			if (!empty($pArrayContainerCurrentAddress['bildWebseite'])) {
				$pArrayContainerCurrentAddress['imageUrl'] = $pArrayContainerCurrentAddress['bildWebseite'];
				unset($pArrayContainerCurrentAddress['bildWebseite']);
			}

			$result[] = $pArrayContainerCurrentAddress;
		}

		return $result;
	}

	/**
     * Retrieves the unformatted API raw data of a contact person directly by their ID.
     * * @param int|string $addressId
     * @return array
     */
    public function getContactRawById($addressId): array
    {
        if (empty($addressId)) {
            return [];
        }

        return $this->getEnvironment()->getAddressList()->getRawById((int)$addressId);
    }

	/**
	 * @return int
	 */
	public function getCurrentEstateId(): int
	{
		return $this->_currentEstate['id'];
	}

	/**
	 * @return int
	 */
	public function getCurrentMultiLangEstateMainId()
	{
		return (int) ($this->_currentEstate['mainId'] ?? 0);
	}

	/**
	 * @return string
	 * @throws API\APIEmptyResultException
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @throws HttpFetchNoResultException
	 * @throws UnknownViewException
	 */
	public function getEstateUnits()
	{
		$estateId = $this->getCurrentMultiLangEstateMainId();
		$htmlOutput = '';

		if ($this->_unitsViewName != null) {
			$pEstateUnits = $this->_pEnvironment->getEstateUnitsByName($this->_unitsViewName);
			$pEstateUnits->loadByMainEstates($this);
			$unitCount = $pEstateUnits->getSubEstateCount($estateId);

			if ($unitCount > 0) {
				$htmlOutput = $pEstateUnits->generateHtmlOutput($estateId);
			}
		}

		return $htmlOutput;
	}

	/**
	 * @return string
	 */
	public function getDocument()
	{
		$document = '';
		if ($this->_pDataView->getExpose() !== '') {
			$documentlink = home_url('document-pdf/' . $this->_pDataView->getName()
				. '/' . $this->getCurrentMultiLangEstateMainId());
			$document = esc_url($documentlink);
		}
		return $document;
	}

	/**
	 * @return string[] An array of visible fields
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @throws UnknownFieldException
	 */
	public function getVisibleFilterableFields(): array
	{
		$pContainer = $this->_pEnvironment->getContainer();
		$pFieldsCollection = new FieldsCollection();
		$pFieldsCollectionBuilderShort = $this->_pEnvironment->getFieldsCollectionBuilderShort();
		$pFieldsCollectionBuilderShort->addFieldsAddressEstate($pFieldsCollection);
		$filterableFields = $this->_pDataView->getFilterableFields();
		if (in_array('regionaler_zusatz', $filterableFields, true)) {
			$pFieldsCollectionBuilderShort->addFieldsAddressEstateWithRegionValues($pFieldsCollection);
		}
		if (!empty($this->_pDataView->getConvertTextToSelectForCityField())) {
			$pFieldsCollectionBuilderShort->addFieldEstateCityValues($pFieldsCollection, $this->getShowReferenceEstate());
		}
		$pFieldsCollection->merge(new FieldModuleCollectionDecoratorGeoPositionFrontend(new FieldsCollection));
		$pFieldsCollectionFieldDuplicatorForGeoEstate =
			$pContainer->get(FieldsCollectionFieldDuplicatorForGeoEstate::class);
		$pFieldsCollectionFieldDuplicatorForGeoEstate->duplicateFields($pFieldsCollection);
		$pDataView = $this->filterActiveInputFilterableFields($this->_pDataView);
		/** @var DistinctFieldsHandler $pDistinctFieldsHandler */
		$pDistinctFieldsHandler = $pContainer->get(DistinctFieldsHandler::class);
		$pFieldsCollection = $pDistinctFieldsHandler->modifyFieldsCollectionForEstate($pDataView, $pFieldsCollection);

		$fieldsValues = $pContainer->get(OutputFields::class)
			->getVisibleFilterableFields(
				$pDataView,
				$pFieldsCollection,
				new GeoPositionFieldHandler
			);
		if (array_key_exists("radius", $fieldsValues)) {
			$geoFields = $pDataView->getGeoFields();
			$fieldsValues["radius"] = !empty($geoFields['radius']) ? $geoFields['radius'] : NULL;
		}
		$allDisplayModes = method_exists($pDataView, 'getRangeFieldDisplayModes')
			? $pDataView->getRangeFieldDisplayModes()
			: [];
		$result = [];
		$hasThousandSeparator = !empty($pContainer->get(PriceFormatService::class)->getThousandSeparator());
		foreach ($fieldsValues as $field => $value) {
			$result[$field] = $pFieldsCollection->getFieldByKeyUnsafe($field)
				->getAsRow();
			$result[$field]['name'] = $field;
			$result[$field]['value'] = $value;
			$result[$field]['label'] = $this->getFieldLabel($field);
			$result[$field]['rangeFieldDisplayMode'] = $allDisplayModes[$field] ?? 'range';
			if (
				in_array($field, InputVariableReaderFormatter::APPLY_THOUSAND_SEPARATOR_FIELDS) &&
				$hasThousandSeparator
			) {
				$result[$field]['is-apply-thousand-separator'] = true;
			}
		}
		return $result;
	}

	/**
	 * @return bool
	 */
	public function getShowMapConfig(): bool
	{
		if ($this->_pDataView instanceof DataListView) {
			return $this->_pDataView->getShowMap();
		}

		return false;
	}


	/**
	 * @param string $keySocial
	 * @param array $recordModified
	 */
	private function addMetaTags(string $keySocial, array $recordModified)
	{
		$pGenerateMetaDataSocial = $this->_pEnvironment->getContainer()->get(GenerateMetaDataSocial::class);
		$estateInformationForMetaData = $this->getEstateInformationForMetaData($recordModified);
		$metaData = [];

		if ($keySocial === GenerateMetaDataSocial::OPEN_GRAPH_KEY) {
			$metaData = $pGenerateMetaDataSocial->generateMetaDataSocial($estateInformationForMetaData, [GenerateMetaDataSocial::OPEN_GRAPH_KEY]);
		}

		if ($keySocial === GenerateMetaDataSocial::TWITTER_KEY) {
			$metaData = $pGenerateMetaDataSocial->generateMetaDataSocial($estateInformationForMetaData, [GenerateMetaDataSocial::TWITTER_KEY]);
		}

		if (!empty($metaData)) {
			$this->addMetaTagsToWpHead($metaData, $keySocial);
		}
	}

	/**
	 * @param array $metaData
	 * @param string $keySocial
	 * @return void
	 */
	private function addMetaTagsToWpHead(array $metaData, string $keySocial)
	{
		add_action('wp_head', function () use ($metaData, $keySocial) {
			foreach ($metaData as $metaKey => $metaValue) {
				if ($keySocial === GenerateMetaDataSocial::TWITTER_KEY) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- TWITTER_KEY is a safe class constant
					echo '<meta name="' . GenerateMetaDataSocial::TWITTER_KEY . ':' . esc_html($metaKey) . '" content="' . esc_attr($metaValue) . '">';
				} elseif ($keySocial === GenerateMetaDataSocial::OPEN_GRAPH_KEY) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- OPEN_GRAPH_KEY is a safe class constant
					echo '<meta property="' . GenerateMetaDataSocial::OPEN_GRAPH_KEY . ':' . esc_html($metaKey) . '" content="' . esc_attr($metaValue) . '">';
				}
			}
		}, 1);
	}

	/**
	 * @param array $recordModified
	 * @return array
	 */
	private function getEstateInformationForMetaData(array $recordModified): array
	{
		$image = $this->getImageForMetaData();
		$title = $recordModified['objekttitel'] ?? '';
		$url = $this->getEstateLink() ?? '';
		$description = $recordModified['objektbeschreibung'] ?? '';

		return [
			'title' => $title,
			'url' => $url,
			'description' => $description,
			'image' => $image
		];
	}

	/**
	 * @return string
	 */
	private function getImageForMetaData(): string
	{
		$estatePicturesByEstateId = $this->_pEstateFiles->getEstatePictures($this->_currentEstate['id']);

		if (empty($estatePicturesByEstateId)) {
			return '';
		}

		$estatePictureUrl = '';
		foreach ($estatePicturesByEstateId as $key => $estatePicture) {
			if ($estatePicture['type'] === ImageTypes::TITLE) {
				$estatePictureUrl = $estatePicture['url'];
				break;
			} elseif ($key === reset($estatePicturesByEstateId)) {
				$estatePictureUrl = $estatePicture['url'];
			}
		}

		return $estatePictureUrl;
	}

	/**
	 *
	 * @param $field
	 * @return string
	 */

	 public function getFieldInformation(string $field): array
	 {
		 return $this->getEnvironment()->getFieldnames()->getFieldInformation($field, onOfficeSDK::MODULE_ESTATE);
	 }

	/**
	 *
	 */
	public function resetEstateIterator()
	{
		reset($this->_records);
	}

	/**
	 * @return bool
	 */
	public function getShowEstateMarketingStatus(): bool
	{
		return $this->_pDataView instanceof DataListView &&
			$this->_pDataView->getShowStatus();
	}

	/**
	 * @return bool
	 */
	public function getShowReferenceStatus(): bool
	{
		if ($this->_pDataView instanceof DataListView) {
			return $this->_pDataView->getShowReferenceStatus();
		} else {
			return true;
		}
	}

	/**
	 * @return bool
	 */
	public function getShowReferenceEstate(): string
	{
		if ( $this->_pDataView instanceof DataListView || $this->_pDataView instanceof DataViewSimilarEstates) {
			return $this->_pDataView->getShowReferenceEstate();
		}

		return DataListView::HIDE_REFERENCE_ESTATE;
	}

	/**
	 * @return array
	 */
	public function getEstateIds(): array
	{
		return array_column($this->_records, 'id');
	}

	/** @return array */
	public function getAddressFields(): array
	{
		return $this->_pDataView->getAddressFields();
	}

	/** @return bool */
	private function enableShowPriceOnRequestText()
	{
		if ($this->_pDataView instanceof DataListView || $this->_pDataView instanceof DataDetailView || $this->_pDataView instanceof DataViewSimilarEstates) {
			return $this->_pDataView->getShowPriceOnRequest();
		} else {
			return false;
		}
	}

	/** @return bool */
	public function getShowEnergyCertificate(): bool
	{
		return $this->_pDataView instanceof DataDetailView && $this->_pDataView->getShowEnergyCertificate();
	}

	/** @return EstateFiles */
	protected function getEstateFiles()
	{
		return $this->_pEstateFiles;
	}

	/** @return DataView */
	public function getDataView(): DataView
	{
		return $this->_pDataView;
	}

	/**
	 * @return DefaultFilterBuilder
	 * @throws UnknownViewException
	 */
	public function getDefaultFilterBuilder(): DefaultFilterBuilder
	{
		return $this->_pEnvironment->getDefaultFilterBuilder();
	}

	/** @param DefaultFilterBuilder $pDefaultFilterBuilder */
	public function setDefaultFilterBuilder(DefaultFilterBuilder $pDefaultFilterBuilder)
	{
		$this->_pEnvironment->setDefaultFilterBuilder($pDefaultFilterBuilder);
	}

	/** @return string */
	public function getUnitsViewName()
	{
		return $this->_unitsViewName;
	}

	/** @param string $unitsViewName */
	public function setUnitsViewName($unitsViewName)
	{
		$this->_unitsViewName = $unitsViewName;
	}

	/** @param string $filterAddressId */
	public function setFilterAddressId($filterAddressId)
	{
		$this->_filterAddressId = $filterAddressId;
	}

	/** @return GeoSearchBuilder */
	public function getGeoSearchBuilder(): GeoSearchBuilder
	{
		return $this->_pGeoSearchBuilder;
	}

	/** @param GeoSearchBuilder $pGeoSearchBuilder */
	public function setGeoSearchBuilder(GeoSearchBuilder $pGeoSearchBuilder)
	{
		$this->_pGeoSearchBuilder = $pGeoSearchBuilder;
	}

	/** @return bool */
	public function getFormatOutput(): bool
	{
		return $this->_formatOutput;
	}

	/** @param bool $formatOutput */
	public function setFormatOutput(bool $formatOutput)
	{
		$this->_formatOutput = $formatOutput;
	}

	/** @return EstateListEnvironment */
	public function getEnvironment(): EstateListEnvironment
	{
		return $this->_pEnvironment;
	}

	/**
	 * @return mixed
	 */
	public function getListViewId()
	{
		if ($this->getDataView() instanceof DataListView) {
			return $this->getDataView()->getId();
		}

		return 'estate_detail';
	}

	/**
	 * @return bool
	 */
	public function getShowTotalCostsCalculator(): bool
	{
		if ($this->_pDataView instanceof DataDetailView) {
			return $this->_pDataView->getShowTotalCostsCalculator();
		}

		return false;
	}

	/** @param array $geoFilter */
	public function setGeoFilter($geoFilter)
	{
		$this->_geoFilter = $geoFilter;
	}

	/**
	 * @return bool
	 */
	public function hasGeoFilter(): bool
	{
		return ($this->_geoFilter != null);
	}

	/**
	 * @return object
	 */
	public function getGeoFilter(): object
	{
		return $this->_geoFilter;
	}

	/**
	 * checks whether or not a given value is highlighted
	 * @param string $value
	 * @return bool
	 */
	public function isHighlightedField(string $value) : bool
	{
		return in_array($value, $this->getDataView()->getHighlightedFields());
	}

	/**
	 * checks whether or not a given value is highlighted
	 * @param string $value
	 * @return bool
	 */
	public function getHighlightedFields() : array
	{
		return $this->getDataView()->getHighlightedFields();
	}
}
