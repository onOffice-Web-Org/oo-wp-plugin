<?php

/**
 *
 *    Copyright (C) 2019 onOffice GmbH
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

declare (strict_types=1);

namespace onOffice\WPlugin\Form;

use onOffice\WPlugin\Vendor\DI\ContainerBuilder;
use onOffice\WPlugin\Vendor\DI\DependencyException;
use onOffice\WPlugin\Vendor\DI\NotFoundException;
use onOffice\SDK\onOfficeSDK;
use onOffice\WPlugin\API\APIClientActionGeneric;
use onOffice\WPlugin\API\ApiClientException;
use onOffice\WPlugin\Cache\CacheHandler;
use onOffice\WPlugin\DataFormConfiguration\DataFormConfiguration;
use onOffice\WPlugin\Field\Collection\FieldLoaderGeneric;
use onOffice\WPlugin\Field\Collection\FieldLoaderSupervisorValues;
use onOffice\WPlugin\Field\Collection\FieldsCollectionBuilder;
use onOffice\WPlugin\Field\Collection\FieldsCollectionBuilderShort;
use onOffice\WPlugin\Field\UnknownFieldException;
use onOffice\WPlugin\FormData;
use onOffice\WPlugin\Model\InputModel\InputModelDBFactoryConfigForm;
use onOffice\WPlugin\SDKWrapper;
use onOffice\WPlugin\Types\FieldsCollection;
use onOffice\WPlugin\Types\FieldTypes;
use onOffice\WPlugin\Language;

/**
 *
 */
class FormAddressCreator
{
	/** @var SDKWrapper */
	private $_pSDKWrapper;

	/** @var FieldsCollectionBuilderShort */
	private $_pFieldsCollectionBuilderShort;

	/**
	 * @param SDKWrapper $pSDKWrapper
	 * @param FieldsCollectionBuilderShort $pFieldsCollectionBuilderShort
	 */
	public function __construct(
		SDKWrapper $pSDKWrapper,
		FieldsCollectionBuilderShort $pFieldsCollectionBuilderShort)
	{
		$this->_pSDKWrapper = $pSDKWrapper;
		$this->_pFieldsCollectionBuilderShort = $pFieldsCollectionBuilderShort;
	}

	/**
	 * @param FormData $pFormData
	 * @param bool $mergeExisting
	 * @param array $contactType
	 * @param int|null $estateId
	 * @param array $supervisor supervisor to set, overriding the one derived from $estateId;
	 *        empty, or ['id' => string, 'username' => string] as returned by getUserByEmail()
	 * @return int the new (or updated) address ID
	 * @throws ApiClientException
	 * @throws UnknownFieldException
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	public function createOrCompleteAddress(
		FormData $pFormData, bool $mergeExisting = false, array $contactType = [], ?int $estateId = null,
		array $supervisor = []): int
	{
		$requestParams = $this->getAddressDataForApiCall($pFormData);
		$requestParams['checkDuplicate'] = $mergeExisting;
		if ($mergeExisting) {
			$requestParams['noOverrideByDuplicate'] = true;
		}

		$contactType = $this->filterAvailableContactTypes($contactType);
		if (!empty($contactType)) {
			$requestParams['ArtDaten'] = $contactType;
		}
		if (isset($requestParams['gdprcheckbox']) && $requestParams['gdprcheckbox']){
			$requestParams['DSGVOStatus'] = "speicherungzugestimmt";
		}
		unset($requestParams['gdprcheckbox']);
		if ( key_exists( 'newsletter', $requestParams ) ) {
			unset( $requestParams['newsletter'] );
		}
		if ($supervisor !== []) {
			// An explicitly resolved supervisor - the advisor whose detail page the form sits on -
			// takes precedence over the one inherited from the estate the form was embedded on.
			$requestParams['Benutzer'] = $supervisor['username'];
		} elseif (!empty($estateId)) {
			$userName = $this->getSupervisorUsernameByEstateId($estateId);
			if (!empty($userName)) {
				$requestParams['Benutzer'] = $userName;
			}
		}

		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_CREATE, 'address');
		$pApiClientAction->setParameters($requestParams);
		$pApiClientAction->addRequestToQueue()->sendRequests();
		$result = $pApiClientAction->getResultRecords();
		$addressId = (int)$result[0]['id'];

		if ($addressId > 0) {
			$this->assignAddressSupervisor($addressId, $supervisor['id'] ?? '');
			return $addressId;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- ApiClientException is for internal API error handling
		throw new ApiClientException($pApiClientAction);
	}


	/**
	 * Sets the advisor as supervisor ("Betreuer") of the address via relation.
	 *
	 * The 'Benutzer' field set above only ever reaches addresses that are really created: with the
	 * duplicate check on, the create request carries noOverrideByDuplicate, so an address matched
	 * as a duplicate keeps the supervisor it already has. The relation works on an existing record
	 * too, which is the whole point of the option.
	 *
	 * Non-fatal by design, like FormPostOwner::assignEstateContactBroker(): a supervisor that
	 * cannot be assigned must not stop the address, the estate or the email from being created.
	 *
	 * @param int $addressId
	 * @param string $supervisorUserId
	 */
	private function assignAddressSupervisor(int $addressId, string $supervisorUserId): void
	{
		if ($supervisorUserId === '') {
			return;
		}

		// address = parent record, user = child record - see the constant in onOfficeSDK
		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_CREATE, 'relation');
		$pApiClientAction->setParameters([
			'relationtype' => onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER,
			'parentid' => $addressId,
			'childid' => $supervisorUserId,
		]);

		try {
			$pApiClientAction->addRequestToQueue();
			$this->_pSDKWrapper->sendRequests();

			if (!$pApiClientAction->getResultStatus()) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostics for a silently skipped optional step
				error_log('onOffice: could not assign the supervisor relation for address '
					. $addressId);
			}
		} catch (ApiClientException $pException) {
			// ApiClientException doesn't set a message via getMessage() (its constructor doesn't
			// pass one to the parent) - the actual API error details are only in __toString().
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostics for a silently skipped optional step
			error_log('onOffice: could not assign the supervisor relation for address '
				. $addressId . ': ' . $pException);
		}
	}


	/**
	 * @return array
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	private function getAddressFields(): array
	{
		$pFieldsCollection = new FieldsCollection();
		$this->_pFieldsCollectionBuilderShort->addFieldsAddressEstate($pFieldsCollection);
		return $pFieldsCollection->getFieldsByModule('address');
	}

	/**
	 * Drops contact types that onOffice no longer offers: the API rejects the whole address
	 * with "Invalid multiselect key" (76) and the lead would be lost. Not logged, like fields
	 * deactivated in onOffice; the form settings mark them instead.
	 *
	 * @param array $contactTypes keys of ArtDaten as saved in the form
	 * @return array the keys that still exist in onOffice
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	public function filterAvailableContactTypes(array $contactTypes): array
	{
		if ($contactTypes === []) {
			return [];
		}

		$addressFields = $this->getAddressFields();
		if (!isset($addressFields['ArtDaten'])) {
			// Field is not active
			return [];
		}

		$permittedValues = $addressFields['ArtDaten']->getPermittedvalues();
		if ($permittedValues === []) {
			// no values from onOffice: we can't tell what was deleted, so send as before
			return $contactTypes;
		}
		// FieldLoaderGeneric only hides it from the form settings
		$permittedValues[FieldLoaderGeneric::CONTACT_TYPE_SYSTEM_USER] = FieldLoaderGeneric::CONTACT_TYPE_SYSTEM_USER;
		return array_values(array_filter($contactTypes, function ($contactType) use ($permittedValues) {
			return array_key_exists($contactType, $permittedValues);
		}));
	}

	/**
	 * @param FormData $pFormData
	 * @return array
	 *
	 * @throws UnknownFieldException
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	private function getAddressDataForApiCall(FormData $pFormData): array
	{
		$fieldNameAliases = [
			'Telefon1' => 'phone',
			'Email' => 'email',
			'Telefax1' => 'fax',
		];

		$addressData = [];
		$pFieldsCollection = new FieldsCollection();
		$this->_pFieldsCollectionBuilderShort->addFieldsAddressEstate( $pFieldsCollection )
		                                     ->addFieldsSearchCriteria( $pFieldsCollection )
		                                     ->addFieldsFormFrontend( $pFieldsCollection );
		$addressFields = $pFormData->getAddressData($pFieldsCollection);

		foreach ($addressFields as $inputName => $value) {
			$pField = $pFieldsCollection->getFieldByModuleAndName(onOfficeSDK::MODULE_ADDRESS, $inputName);
			$fieldNameAliased = $fieldNameAliases[$inputName] ?? $inputName;
			$addressData[$fieldNameAliased] = $value;

			if ($pField->getType() === FieldTypes::FIELD_TYPE_MULTISELECT && !is_array($value)) {
				$addressData[$fieldNameAliased] = [$value];
			}
		}

		return $addressData;
	}

	/**
	 * @param FormData $pFormData
	 * @return array
	 * @throws UnknownFieldException
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	public function getAddressDataForEmail(FormData $pFormData): array
	{
		$pFieldsCollection = new FieldsCollection();
		$this->_pFieldsCollectionBuilderShort->addFieldsAddressEstate($pFieldsCollection);
		$addressData = [];
		$addressFields = $pFormData->getAddressData($pFieldsCollection);

		foreach ($addressFields as $inputName => $value) {
			$pField = $pFieldsCollection->getFieldByModuleAndName(onOfficeSDK::MODULE_ADDRESS, $inputName);

			switch ($pField->getType()) {
				case FieldTypes::FIELD_TYPE_SINGLESELECT:
					$addressData[$pField->getLabel()] = array_key_exists($value, $pField->getPermittedvalues()) ? $pField->getPermittedvalues()[$value] : $value;
					break;
				case FieldTypes::FIELD_TYPE_MULTISELECT:
					if (!is_array($value)) {
						$addressData[$pField->getLabel()] = array_keys($pField->getPermittedvalues(), $value)[0] ?? $value;
					} else {
						$tmpMsValues = [];
						foreach ($value as $val) {
							$tmpMsValues []= array_keys(array_flip($pField->getPermittedvalues()), $val)[0] ?? $val;
						}
						$addressData[$pField->getLabel()] = implode(', ', $tmpMsValues);
					}
					break;
				default:
					$addressData[$pField->getLabel()] = $value;
					break;
			}
		}
		return $addressData;
	}

	/**
	 * @param int $estateId
	 * @return string
	 */
	private function getSupervisorUsernameByEstateId(int $estateId): string
	{
		$requestParams = [
			'filter' => ['Id' => [['op' => '=', 'val' => $estateId]]],
			'data' => ['benutzer'],
		];

		try {
			$pApiClientAction = new APIClientActionGeneric
				($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_READ, 'estate');

			$pApiClientAction->setParameters($requestParams);
			$pApiClientAction->addRequestToQueue();
			$this->_pSDKWrapper->sendRequests();
			$result = $pApiClientAction->getResultRecords();

			if (!empty($result) && isset($result[0]["elements"]["benutzer"])) {
				$userId = $result[0]["elements"]["benutzer"];
				return $this->getUserNameById($userId);
			} else {
				return '';
			}
		} catch (ApiClientException $pException) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log('onOffice: could not read the supervisor of estate ' . $estateId . ': ' . $pException);
			return '';
		}
	}

	/**
	 * Reads the one user matching $filter.
	 *
	 * Deliberately the 'user' resource and not the 'users' list: 'users' returns only a subset of
	 * an account's users - in the reference account one of seven - so a supervisor that exists
	 * would silently not be found. 'user' also filters server-side instead of pulling the whole
	 * list per form submission.
	 *
	 * Needs the API right "Benutzerdaten über API auslesen", which is not set by default.
	 *
	 * @param array $filter as the API's 'filter' parameter: key field, value filter expressions
	 * @return array empty, or ['id' => string, 'username' => string]
	 * @throws ApiClientException
	 */
	private function readUser(array $filter): array
	{
		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_READ, 'user');
		$pApiClientAction->setParameters([
			// this resource names the two representations differently than 'users' does: 'Nr' is
			// the user id the officer relations want, 'Name' the user name the address field wants
			'data' => ['Nr', 'Name'],
			'filter' => $filter,
			'listlimit' => 1,
		]);
		$pApiClientAction->addRequestToQueue()->sendRequests();

		$records = $pApiClientAction->getResultRecords();

		if (empty($records[0]['elements']['Name'])) {
			return [];
		}

		return [
			'id' => (string)$records[0]['id'],
			'username' => (string)$records[0]['elements']['Name'],
		];
	}

	/**
	 * 'users' instead of readUser(): works without the API right "Benutzerdaten über API auslesen".
	 *
	 * @param string $userId
	 * @return string
	 * @throws ApiClientException
	 */
	private function getUserNameById(string $userId): string
	{
		return $this->findUserInList(function (array $record) use ($userId): bool {
			return (string)$record['id'] === $userId;
		})['username'] ?? '';
	}

	/**
	 * Looks the user up in the 'users' list, which works without the API right "Benutzerdaten
	 * über API auslesen" but may miss users (see readUser()).
	 *
	 * @param callable $matches receives a 'users' record, returns whether it is the user
	 * @return array empty, or ['id' => string, 'username' => string]
	 * @throws ApiClientException
	 */
	private function findUserInList(callable $matches): array
	{
		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_GET, 'users');
		$pApiClientAction->addRequestToQueue()->sendRequests();

		foreach ($pApiClientAction->getResultRecords() as $record) {
			if (!empty($record['elements']['username']) && $matches($record)) {
				return [
					'id' => (string)$record['id'],
					'username' => (string)$record['elements']['username'],
				];
			}
		}

		return [];
	}

	/**
	 * Resolves the onOffice user whose account carries this address record ("adrId", the linked
	 * user address under Settings > User).
	 *
	 * This is the link onOffice itself maintains between a user and the address that represents
	 * them, so it answers "which user is this address?" authoritatively - unlike getUserByEmail(),
	 * which only infers it. Callers treat [] as "no user has this address linked".
	 *
	 * @param int $addressId
	 * @return array empty, or ['id' => string, 'username' => string]
	 * @throws ApiClientException
	 */
	public function getUserByAddressId(int $addressId): array
	{
		if ($addressId <= 0) {
			return [];
		}

		// the field is really called 'adrId:adressen.ID' - the API rejects the plain 'adrId'
		// with "Unknown field", and in 'data' it is silently dropped instead
		return $this->readUser(['adrId:adressen.ID' => [['op' => '=', 'val' => $addressId]]]);
	}

	/**
	 * Resolves an onOffice user by the email of their address record.
	 *
	 * Only an inference - address and user record are maintained separately - so it is the
	 * fallback behind getUserByAddressId(). Callers treat [] as "leave the supervisor alone"
	 * rather than as an error.
	 *
	 * @param string $email
	 * @return array empty, or ['id' => string, 'username' => string]
	 * @throws ApiClientException
	 */
	public function getUserByEmail(string $email): array
	{
		if ($email === '') {
			return [];
		}

		try {
			return $this->readUser(['email' => [['op' => '=', 'val' => $email]]]);
		} catch (ApiClientException $pException) {
			return $this->findUserInList(function (array $record) use ($email): bool {
				return strcasecmp((string)($record['elements']['email'] ?? ''), $email) === 0;
			});
		}
	}

	/**
	 * @param FormData $pFormData
	 * @param int $addressId
	 * @return string
	 * @throws ApiClientException
	 * @throws UnknownFieldException
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	private function handleLogicMessageDuplicateAddressData(FormData $pFormData, int $addressId): string
	{
		$requestParams = $this->getAddressDataForReadAddressApiCall($pFormData);
		if (isset($requestParams['gdprcheckbox']) && $requestParams['gdprcheckbox']){
			$requestParams['DSGVOStatus'] = onOfficeSDK::MODULE_ADDRESS;
		}
		if (key_exists('newsletter', $requestParams) || key_exists('gdprcheckbox', $requestParams)) {
			unset($requestParams['newsletter']);
			unset($requestParams['gdprcheckbox']);
		}

		$oldAddressData = $this->getDataAddressById($addressId, $requestParams);
		unset($oldAddressData['id']);

		return $this->generateMessageDuplicateAddressData($oldAddressData);
	}

	/**
	 * @param FormData $pFormData
	 * @param int $addressId
	 * @param mixed $latestAddressIdOnEnterPrise
	 * @return string
	 * @throws ApiClientException
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @throws UnknownFieldException
	 */
	public function getMessageDuplicateAddressData(FormData $pFormData, int $addressId, $latestAddressIdOnEnterPrise): string
	{
		if ($addressId > $latestAddressIdOnEnterPrise || is_null($latestAddressIdOnEnterPrise)) {
			return '';
		}

		return $this->handleLogicMessageDuplicateAddressData($pFormData, $addressId);
	}


	/**
	 * @return mixed
	 * @throws ApiClientException
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	public function getLatestAddressIdInOnOfficeEnterprise()
	{
		$pContainerBuilder = new ContainerBuilder;
		$pContainerBuilder->addDefinitions(ONOFFICE_DI_CONFIG_PATH);
		$pContainer = $pContainerBuilder->build();
		$pContainer->get(CacheHandler::class)->clear();

		$requestParams = [
			'sortby' => 'KdNr',
			'sortorder' => 'DESC',
			'listlimit' => 1
		];
		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_READ, 'address');
		$pApiClientAction->setParameters($requestParams);
		$pApiClientAction->addRequestToQueue()->sendRequests();
		$result = $pApiClientAction->getResultRecords();

		if (empty($result)) {
			return null;
		}

		return $result[0]['id'];
	}

	/**
	 * @param int $addressId
	 * @param array $params
	 * @return array
	 * @throws ApiClientException
	 */
	private function getDataAddressById(int $addressId, array $params): array
	{
		$requestParams = [
			'data' => array_keys($params),
			'outputlanguage' => Language::getDefault(),
			'formatoutput' => true,
		];

		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_READ, 'address');
		$pApiClientAction->setParameters($requestParams);
		$pApiClientAction->setResourceId((string) $addressId);
		$pApiClientAction->addRequestToQueue()->sendRequests();
		$result = $pApiClientAction->getResultRecords();
		
		if (empty($result)) {
			return array();
		}

		return $result[0]['elements'];
	}

	/**
	 * @param array $oldData
	 * @return string
	 */
	private function generateMessageDuplicateAddressData(array $oldData): string
	{
		$pFieldsCollection = new FieldsCollection();
		$this->_pFieldsCollectionBuilderShort->addFieldsAddressEstate($pFieldsCollection);

		$messageDuplicateAddressData = '';
		$guidanceForHandlingSituation = '';
		$oldAddressData = '';

		if (!empty($oldData)) {
			$messageDuplicateAddressData .= "\n\n\n" . __( 'Attention: Duplicate detected! This data is similar to existing data records. Please take a moment to check for duplicates and decide whether updates are required.', 'onoffice-for-wp-websites') . "\n";
			$messageDuplicateAddressData .= "\n" . __( 'Existing data record:', 'onoffice-for-wp-websites' ) . "\n";
			$messageDuplicateAddressData .= "--------------------------------------------------\n";
			foreach ($oldData as $key => $value) {
				$label = $pFieldsCollection->getFieldByKeyUnsafe($key)->getLabel();
				if (is_array($value)) {
					$value = implode(", ", $value);
				}
				$oldAddressData .= $label . ': ' . $value . "\n";
			}
			$guidanceForHandlingSituation .= "\n" . __( 'How to search and update duplicates in onOffice enterprise:', 'onoffice-for-wp-websites') . "\n";
			$guidanceForHandlingSituation .=  __( 'https://de.enterprisehilfe.onoffice.com/help_entries/dubletten/?lang=en', 'onoffice-for-wp-websites') . "\n";
		}
		$messageDuplicateAddressData .= $oldAddressData . $guidanceForHandlingSituation;

		return $messageDuplicateAddressData;
	}

	/**
	 * @param FormData $pFormData
	 * @return array
	 *
	 * @throws UnknownFieldException
	 * @throws DependencyException
	 * @throws NotFoundException
	 */
	private function getAddressDataForReadAddressApiCall(FormData $pFormData): array
	{
		$addressData = [];
		$pFieldsCollection = new FieldsCollection();
		$this->_pFieldsCollectionBuilderShort->addFieldsAddressEstate( $pFieldsCollection )
		                                     ->addFieldsSearchCriteria( $pFieldsCollection )
		                                     ->addFieldsFormFrontend( $pFieldsCollection );
		$addressFields = $pFormData->getDataFormConfiguration()->getInputs();

		foreach ($addressFields as $fieldName => $module) {
			try {
				$pField = $pFieldsCollection->getFieldByModuleAndName($module, $fieldName);
				if ($pField->getModule() === onOfficeSDK::MODULE_ADDRESS) {
					$addressData[$fieldName] = $module;
				}
			} catch (UnknownFieldException $e) {
				continue; // Skip the field if is not found e.g., not active in enterprise
			}
		}

		return $addressData;
	}

	/**
	 * @param DataFormConfiguration $pFormConfig
	 * @param int $addressId
	 * @param int|null $estateId
	 *
	 * @return void
	 */
	public function createAgentsLog(DataFormConfiguration $pFormConfig, int $addressId, ?int $estateId = null)
	{
		if (empty($pFormConfig->getActionKind()) && empty($pFormConfig->getActionType()) && empty($pFormConfig->getCharacteristic())
			&& empty($pFormConfig->getRemark()) && empty($pFormConfig->getOriginContact())) {
			return;
		}
		$features = array_values(array_filter(explode(',', $pFormConfig->getCharacteristic()),
			function (string $feature): bool { return $feature !== ''; }));
		[$originContact, $features] = $this->filterAvailableActivityValues($pFormConfig->getOriginContact(), $features);
		[$actionKind, $actionType] = $this->filterAvailableActionKindAndType
			($pFormConfig->getActionKind(), $pFormConfig->getActionType());
		// only deleted values were set: an empty activity is of no use
		if ($actionKind === '' && $actionType === '' && $originContact === '' && $features === [] && $pFormConfig->getRemark() === '') {
			return;
		}
		$requestParams = [
			'addressids' => [$addressId],
			'actionkind' => $actionKind ?: null,
			'actiontype' => $actionType ?: null,
			'origincontact' => $originContact ?: null,
			'features' => $features ?: null,
			'note' => $pFormConfig->getRemark(),
		];

		if (!empty($estateId)) {
			$requestParams['estateid'] = $estateId;
			$requestParams['advisorylevel'] = $pFormConfig->getAdvisorylevel() ?: null;
		}

		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_CREATE, 'agentslog');
		$pApiClientAction->setParameters($requestParams);
		$pApiClientAction->addRequestToQueue()->sendRequests();
	}

	/**
	 * Drops activity values that onOffice no longer offers: the API rejects the whole activity
	 * with "unknown origincontact" (220) or "unknown feature" (221). Like in the form settings,
	 * a field disabled in onOffice is missing in the response, so none of its values is sent.
	 *
	 * @param string $originContact
	 * @param array $features
	 * @return array [origin contact, features] that still exist in onOffice
	 */
	private function filterAvailableActivityValues(string $originContact, array $features): array
	{
		if ($originContact === '' && $features === []) {
			return ['', []];
		}

		$activityFields = $this->getActivityFields();
		if ($activityFields === null) {
			// nothing from onOffice: we can't tell what was deleted, so send as before
			return [$originContact, $features];
		}

		$originContacts = $activityFields[InputModelDBFactoryConfigForm::ACTIVITY_FIELD_ORIGIN_CONTACT]['permittedvalues'] ?? [];
		if (!array_key_exists($originContact, $originContacts)) {
			$originContact = '';
		}
		$permittedFeatures = $activityFields[InputModelDBFactoryConfigForm::ACTIVITY_FIELD_CHARACTERISTIC]['permittedvalues'] ?? [];
		$features = array_values(array_filter($features, function (string $feature) use ($permittedFeatures): bool {
			return array_key_exists($feature, $permittedFeatures);
		}));

		return [$originContact, $features];
	}

	/**
	 * Drops a kind or type of action that onOffice no longer offers: the API rejects the whole
	 * activity with "Unknown kind of action" (100) or "Unknown type of action" (101).
	 *
	 * @param string $actionKind
	 * @param string $actionType
	 * @return array [kind, type of action] that still exist in onOffice
	 */
	private function filterAvailableActionKindAndType(string $actionKind, string $actionType): array
	{
		if ($actionKind === '' && $actionType === '') {
			return ['', ''];
		}

		$actionKindTypes = $this->getActionKindTypes();
		if ($actionKindTypes === null) {
			// nothing from onOffice: we can't tell what was deleted, so send as before
			return [$actionKind, $actionType];
		}
		if (!isset($actionKindTypes[$actionKind])) {
			// the types belong to the kind of action, so they go with it
			return ['', ''];
		}
		$actionTypes = $actionKindTypes[$actionKind]['types'] ?? [];
		if (!is_array($actionTypes) || !array_key_exists($actionType, $actionTypes)) {
			$actionType = '';
		}

		return [$actionKind, $actionType];
	}

	/**
	 * Same request as the form settings, so both share the cache and agree on what is deleted.
	 *
	 * @return array|null kinds of action by key, null if onOffice delivered nothing
	 */
	private function getActionKindTypes()
	{
		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_GET, 'actionkindtypes');
		$pApiClientAction->setParameters(['lang' => Language::getDefault()]);
		try {
			$pApiClientAction->addRequestToQueue()->sendRequests();
			$records = $pApiClientAction->getResultRecords();
		} catch (ApiClientException $pException) {
			return null;
		}
		if (empty($records)) {
			return null;
		}

		$actionKindTypes = [];
		foreach (array_column($records, 'elements') as $elements) {
			$actionKindTypes[$elements['key']] = $elements;
		}

		return $actionKindTypes;
	}

	/**
	 * Same rule as the task types in the form settings.
	 *
	 * @param array $actionKindTypes
	 * @return array database ids of the task types onOffice still offers, empty if it delivered none
	 */
	private function getAvailableTaskTypeIds(array $actionKindTypes): array
	{
		$task = $actionKindTypes[InputModelDBFactoryConfigForm::ACTION_KIND_TASK] ?? [];
		$taskTypeIds = [];
		foreach ($task['typesByDatabaseId'] ?? [] as $id => $type) {
			if (isset($task['types'][$type]) || $type === InputModelDBFactoryConfigForm::TASK_TYPE_CALLBACK) {
				$taskTypeIds[] = (string) $id;
			}
		}

		return $taskTypeIds;
	}

	/**
	 * onOffice accepts a deleted user, but the task then belongs to nobody.
	 *
	 * @param string $responsibility
	 * @param string $processor
	 * @return array [responsibility, processor] that still exist in onOffice
	 */
	private function filterAvailableUsers(string $responsibility, string $processor): array
	{
		if ($responsibility === '' && $processor === '') {
			return ['', ''];
		}

		// same users as the form settings offer
		$pFieldLoader = new FieldLoaderSupervisorValues($this->_pSDKWrapper, true);
		$userNames = [];
		try {
			foreach ($pFieldLoader->load() as $fieldProperties) {
				$userNames = $fieldProperties['permittedvalues'] ?? [];
			}
		} catch (ApiClientException $pException) {
			$userNames = [];
		}
		if ($userNames === []) {
			// nothing from onOffice: we can't tell what was deleted, so send as before
			return [$responsibility, $processor];
		}

		return [
			array_key_exists($responsibility, $userNames) ? $responsibility : '',
			array_key_exists($processor, $userNames) ? $processor : '',
		];
	}

	/**
	 * Same request as the form settings, so both share the cache and agree on what is deleted.
	 *
	 * @return array|null fields by name, null if onOffice delivered nothing
	 */
	private function getActivityFields()
	{
		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_GET, 'fields');
		$pApiClientAction->setParameters([
			'labels' => true,
			'language' => Language::getDefault(),
			'fieldList' => [InputModelDBFactoryConfigForm::ACTIVITY_FIELD_CHARACTERISTIC,
				InputModelDBFactoryConfigForm::ACTIVITY_FIELD_ORIGIN_CONTACT],
			'modules' => InputModelDBFactoryConfigForm::ACTIVITY_FIELD_MODULES,
		]);
		try {
			$pApiClientAction->addRequestToQueue()->sendRequests();
			$records = $pApiClientAction->getResultRecords();
		} catch (ApiClientException $pException) {
			return null;
		}
		if (empty($records)) {
			return null;
		}

		$fields = [];
		foreach (array_column($records, 'elements') as $elements) {
			// later modules win, like in the form settings
			$fields = array_merge($fields, $elements);
		}

		return $fields;
	}

	/**
	 * @param DataFormConfiguration $pFormConfig
	 * @param int $addressId
	 * @param int|null $estateId
	 *
	 * @return void
	 */
	public function createTask(DataFormConfiguration $pFormConfig, int $addressId, ?int $estateId = null)
	{
		if (empty($pFormConfig->getTaskType()) || empty($pFormConfig->getTaskStatus())) {
			return;
		}
		$actionKindTypes = $this->getActionKindTypes();
		$taskTypeIds = $actionKindTypes !== null ? $this->getAvailableTaskTypeIds($actionKindTypes) : [];
		// without task types from onOffice we can't tell what was deleted, so send as before
		if ($taskTypeIds !== [] && !in_array((string) $pFormConfig->getTaskType(), $taskTypeIds, true)) {
			// onOffice rejects a deleted task type (252), and there is no task without a type
			return;
		}
		[$responsibility, $processor] = $this->filterAvailableUsers
			($pFormConfig->getTaskResponsibility(), $pFormConfig->getTaskProcessor());

		$requestParams = [
			'data' => [
				'Prio' => $pFormConfig->getTaskPriority(),
				'Verantwortung' => $responsibility,
				'Art' => $pFormConfig->getTaskType(),
				'Status' => $pFormConfig->getTaskStatus(),
				'Bearbeiter' => $processor,
				'Betreff' => $pFormConfig->getTaskSubject(),
				'Aufgabe' => $pFormConfig->getTaskDescription()
			],
			'relatedAddressId' => $addressId,
		];

		if (!empty($estateId)) {
			$requestParams['relatedEstateId'] = $estateId;
		}

		$pApiClientAction = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_CREATE, 'task');
		$pApiClientAction->setParameters($requestParams);
		$pApiClientAction->addRequestToQueue()->sendRequests();
	}
}
