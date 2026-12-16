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

namespace onOffice\tests;

use Closure;
use onOffice\WPlugin\Vendor\DI\Container;
use onOffice\WPlugin\Vendor\DI\ContainerBuilder;
use onOffice\WPlugin\Vendor\DI\DependencyException;
use onOffice\WPlugin\Vendor\DI\NotFoundException;
use onOffice\SDK\Exception\HttpFetchNoResultException;
use onOffice\SDK\onOfficeSDK;
use onOffice\WPlugin\AddressList;
use onOffice\WPlugin\API\APIClientActionGeneric;
use onOffice\WPlugin\API\ApiClientException;
use onOffice\WPlugin\API\APIEmptyResultException;
use onOffice\WPlugin\ArrayContainerEscape;
use onOffice\WPlugin\Controller\DetailViewPostSaveController;
use onOffice\WPlugin\Controller\EstateListEnvironment;
use onOffice\WPlugin\Controller\EstateListEnvironmentDefault;
use onOffice\WPlugin\DataView\DataDetailView;
use onOffice\WPlugin\DataView\DataDetailViewHandler;
use onOffice\WPlugin\DataView\DataListView;
use onOffice\WPlugin\DataView\UnknownViewException;
use onOffice\WPlugin\EstateDetail;
use onOffice\WPlugin\EstateFiles;
use onOffice\WPlugin\EstateList;
use onOffice\WPlugin\EstateUnits;
use onOffice\WPlugin\Field\Collection\FieldsCollectionBuilderShort;
use onOffice\WPlugin\Field\OutputFields;
use onOffice\WPlugin\Fieldnames;
use onOffice\WPlugin\Filter\DefaultFilterBuilderListView;
use onOffice\WPlugin\Filter\DefaultFilterBuilderPresetEstateIds;
use onOffice\WPlugin\Filter\GeoSearchBuilderEmpty;
use onOffice\WPlugin\Filter\GeoSearchBuilderFromInputVars;
use onOffice\WPlugin\GeoPosition;
use onOffice\WPlugin\SDKWrapper;
use onOffice\WPlugin\Types\EstateStatusLabel;
use onOffice\WPlugin\Types\Field;
use onOffice\WPlugin\Types\FieldsCollection;
use onOffice\WPlugin\Types\FieldTypes;
use onOffice\WPlugin\ViewFieldModifier\EstateViewFieldModifierTypes;
use onOffice\WPlugin\Utility\Redirector;
use ReflectionMethod;
use ReflectionProperty;
use WP_Rewrite;
use WP_UnitTestCase;
use function json_decode;
use onOffice\WPlugin\WP\WPOptionWrapperDefault;
use onOffice\WPlugin\Field\UnknownFieldException;
/**
 *
 * @url http://www.onoffice.de
 * @copyright 2003-2019, onOffice(R) GmbH
 *
 * @covers onOffice\WPlugin\EstateDetail
 * @covers onOffice\WPlugin\EstateList
 *
 */

class TestClassEstateList
	extends WP_UnitTestCase
{
	/** @var EstateList */
	private $_pEstateList = null;

	/** @var Container */
	private $_pContainer;

	/** @var EstateListEnvironment */
	private $_pEnvironment = null;

	/** @var SDKWrapperMocker */
	private $_pSDKWrapperMocker = null;

	/** @var array */
	private $_estatePicturesByEstateId = [
		15 => [
			2 => [
				'id' => 2,
				'url' => 'https://test.url/image/2.jpg',
				'title' => 'Awesome image',
				'text' => 'An image for test',
				'type' => 'Titelbild',
			],
			3 => [
				'id' => 3,
				'url' => 'https://test.url/image/3.png',
				'title' => 'Another awesome image',
				'text' => 'Another image for test',
				'type' => 'Foto',
			],
			4 => [
				'id' => 4,
				'url' => 'https://test.url/image/4.png',
				'title' => 'Another awesome image',
				'text' => 'Another image for test',
				'type' => 'Foto_gross',
			],
		],
	];


	/**
	 *
	 */

	public function testConstruct()
	{
		$pDataView = new DataListView(1, 'test');
		$pEstateList = new EstateList($pDataView);
		$this->assertInstanceOf(EstateListEnvironmentDefault::class, $pEstateList->getEnvironment());
		$pWPOptionWrapper = new WPOptionWrapperDefault();
		$this->assertInstanceOf(WPOptionWrapperDefault::class, $pWPOptionWrapper);
	}


	/**
	 *
	 */

	public function testLoadEstates()
	{
		$this->_pEstateList->loadEstates();
		$pClosureGetEstateResult = Closure::bind(function() {
			return $this->_records;
		}, $this->_pEstateList, EstateList::class);
		$this->assertCount(5, $pClosureGetEstateResult());
	}


	/**
	 *
	 */

	public function testLoadRandomEstates()
	{
		$pDataViewRandom = $this->getDataViewRandom();
		$this->_pEstateList->loadEstates(1, $pDataViewRandom);
		$pClosureGetEstateResult = Closure::bind(function() {
			return $this->_records;
		}, $this->_pEstateList, EstateList::class);
		$this->assertCount(5, $pClosureGetEstateResult());
	}

	public function testLoadEstatesSortKaufpreis()
	{
		$this->_pEstateList->getDataView()->setSortby('kaufpreis');
		$this->_pEstateList->loadEstates(1);
		$pClosureGetEstateResult = Closure::bind(function() {
			return $this->_records;
		}, $this->_pEstateList, EstateList::class);
		// If the test didnt throw by now, he tried to get the response for a sortby of ['preisAufAnfrage' => 'ASC', 'kaufpreis' => 'ASC']
		// Which is correct if sortby was initialized with 'kaufpreis'
		$this->assertCount(5, $pClosureGetEstateResult());
	}


	/**
	 *
	 */

	public function testEstateIterator()
	{
		update_option('onoffice-settings-opengraph', 1);
		update_option('onoffice-settings-twittercards', 1);
		$this->_pEstateList->loadEstates();

		foreach (range(0, 4) as $iter) {
			$pEstate = $this->_pEstateList->estateIterator(EstateViewFieldModifierTypes::MODIFIER_TYPE_DEFAULT, true);
			$this->assertInstanceOf(ArrayContainerEscape::class, $pEstate);
		}

		$this->assertFalse($this->_pEstateList->estateIterator( ));
		$this->_pEstateList->resetEstateIterator();
		add_option('onoffice-settings-title-and-description', '0');
		$recordModified = [
			'objekttitel' => 'Name id 15'
		];
		$title = tests_add_filter( 'pre_get_document_title', [ $this->_pEstateList, 'estateIterator' ] );
		$this->assertTrue( $title );
		$title_parts_array = $this->_pEstateList->custom_pre_get_document_title('', $recordModified);
		$this->assertEquals($title_parts_array, 'Name id 15');
		$this->assertEquals(has_action('wp_head'), 1);
		$this->assertInstanceOf(ArrayContainerEscape::class, $this->_pEstateList->estateIterator());
	}


	/**
	 *
	 */

	public function testEstateIteratorBadState()
	{
		$this->assertFalse($this->_pEstateList->estateIterator());
	}


	/**
	 *
	 */

	public function testGetEstateOverallCount()
	{
		$this->_pEstateList->loadEstates();
		$this->assertEquals(9, $this->_pEstateList->getEstateOverallCount());
	}


	/**
	 *
	 */

	public function testGetRawValues()
	{
		$this->_pEstateList->loadEstates();
		$this->assertInstanceOf(ArrayContainerEscape::class, $this->_pEstateList->getRawValues());
	}

	public function testLoadEstatesLoadsRawValuesMissingFromRawPage()
	{
		$dataReadEstateRaw = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseReadEstatesPublishedENGRaw.json'), true);
		$parametersRaw = $dataReadEstateRaw['parameters'];
		$responseRaw = $dataReadEstateRaw['response'];
		$recordsRaw = $responseRaw['data']['records'];

		// The cached formatted page and the live raw page sorted equal values differently,
		// so the raw page lacks two estates of the formatted page.
		$responsePartial = $responseRaw;
		$responsePartial['data']['records'] = array_slice($recordsRaw, 0, 3);
		$responseMissing = $responseRaw;
		$responseMissing['data']['records'] = array_slice($recordsRaw, 3);

		$parametersRawWithoutGeo = $parametersRaw;
		unset($parametersRawWithoutGeo['georangesearch']);
		foreach ([$parametersRaw, $parametersRawWithoutGeo] as $parameters) {
			$this->_pSDKWrapperMocker->addResponseByParameters
				(onOfficeSDK::ACTION_ID_READ, 'estate', '', $parameters, null, $responsePartial);
		}
		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_READ, 'estate', '', [
			'data' => $parametersRaw['data'],
			'filter' => ['Id' => [['op' => 'IN', 'val' => [1193, 5448]]]],
			'estatelanguage' => 'ENG',
			'outputlanguage' => 'ENG',
			'listlimit' => 2,
			'formatoutput' => false,
			'addMainLangId' => true,
		], null, $responseMissing);

		$this->_pEstateList->loadEstates();

		$rawValues = $this->_pEstateList->getRawValues();
		foreach ([15, 1051, 1082, 1193, 5448] as $estateId) {
			$this->assertSame($estateId, $rawValues->getValueRaw($estateId)['id']);
		}
	}

	public function testLoadEstatesKeepsListWhenLoadingMissingRawValuesFails()
	{
		$dataReadEstateRaw = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseReadEstatesPublishedENGRaw.json'), true);
		$parametersRaw = $dataReadEstateRaw['parameters'];
		$responseRaw = $dataReadEstateRaw['response'];

		$responsePartial = $responseRaw;
		$responsePartial['data']['records'] = array_slice($responseRaw['data']['records'], 0, 3);

		$parametersRawWithoutGeo = $parametersRaw;
		unset($parametersRawWithoutGeo['georangesearch']);
		foreach ([$parametersRaw, $parametersRawWithoutGeo] as $parameters) {
			$this->_pSDKWrapperMocker->addResponseByParameters
				(onOfficeSDK::ACTION_ID_READ, 'estate', '', $parameters, null, $responsePartial);
		}
		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_READ, 'estate', '', [
			'data' => $parametersRaw['data'],
			'filter' => ['Id' => [['op' => 'IN', 'val' => [1193, 5448]]]],
			'estatelanguage' => 'ENG',
			'outputlanguage' => 'ENG',
			'listlimit' => 2,
			'formatoutput' => false,
			'addMainLangId' => true,
		], null, ['status' => ['errorcode' => 500, 'message' => 'Error']]);

		$this->_pEstateList->loadEstates();

		$this->assertSame(15, $this->_pEstateList->getRawValues()->getValueRaw(15)['id']);
	}


	/**
	 *
	 */

	public function testGetFieldLabel()
	{
		$this->_pEstateList->loadEstates();
		$pFieldsCollection = new FieldsCollection();
		$pFieldObjektArt = new Field('objektart', 'estate', 'testLabel');
		$pFieldObjektArt->setType(FieldTypes::FIELD_TYPE_SINGLESELECT);
		$pFieldsCollection->addField($pFieldObjektArt);

		$expectation = [
			'objektart' => [
				'name' => 'objektart',
				'type' => 'singleselect',
				'value' => 'haus',
				'label' => 'testLabel',
				'default' => null,
				'length' => null,
				'permittedvalues' => [],
				'content' => '',
				'module' => 'estate',
				'rangefield' => false,
				'additionalTranslations' => [],
				'compoundFields' => [],
				'labelOnlyValues' => [],
				'tablename' => ''
			],
		];

		$pFieldsCollectionBuilderMock = $this->getMockBuilder(FieldsCollectionBuilderShort::class)
				->disableOriginalConstructor()
				->getMock();
		$pFieldsCollectionBuilderMock->method('addFieldsAddressEstate')
			->willReturnCallback(function (FieldsCollection $pFieldsCollectionOut)
			use ($pFieldsCollection, $pFieldsCollectionBuilderMock): FieldsCollectionBuilderShort
			{
				$pFieldsCollectionOut->merge($pFieldsCollection);
				return $pFieldsCollectionBuilderMock;
			});
		$this->_pContainer->set(FieldsCollectionBuilderShort::class, $pFieldsCollectionBuilderMock);

		$this->assertEquals($expectation['objektart']['label'], $this->_pEstateList->getFieldLabel('objektart'));
	}


	/**
	 *
	 */

	public function testGetEstateLink()
	{
		global $wp_filter;
		$this->_pEstateList->loadEstates();
		$this->_pEstateList->estateIterator(); // jump to the first estate
		$pDataDetailView = new DataDetailView();
		$pDataDetailView->setPageId(0);
		$pDataDetailViewHandler = $this->getMockBuilder(DataDetailViewHandler::class)
			->disableOriginalConstructor()
			->onlyMethods(['getDetailView'])
			->getMock();
		$pDataDetailViewHandler->method('getDetailView')->willReturn($pDataDetailView);
		$this->_pEnvironment->method('getDataDetailViewHandler')->willReturn($pDataDetailViewHandler);

		$this->assertEquals('#', $this->_pEstateList->getEstateLink());

		$this->set_permalink_structure('/%postname%/');
		$savePostBackup = $wp_filter['save_post'];
		$wp_filter['save_post'] = new \WP_Hook;
		$pWPPost = self::factory()->post->create_and_get([
			'post_author' => 1,
			'post_content' => '[oo_estate view="detail"]',
			'post_title' => 'Details',
			'post_type' => 'page',
		]);
		$wp_filter['save_post'] = $savePostBackup;
		$pDataDetailView->setPageId($pWPPost->ID);

		// slash missing at the end, which WP inserts in production
		$this->assertEquals('http://example.org/details/15/', $this->_pEstateList->getEstateLink());
	}


	/**
	 *
	 */

	public function testGetEstateMovieLinks()
	{
		$this->assertEquals([], $this->_pEstateList->getEstateMovieLinks());
	}


	/**
	 *
	 */

	public function testGetMovieEmbedPlayers()
	{
		$this->assertEquals([], $this->_pEstateList->getMovieEmbedPlayers());
	}


	/**
	 *
	 */

	public function testGetEstatePictures()
	{
		$this->_pEstateList->loadEstates();
		$this->_pEstateList->estateIterator();

		$this->assertEqualSets([2, 3, 4], $this->_pEstateList->getEstatePictures());
		$this->assertEquals([2], $this->_pEstateList->getEstatePictures(['Titelbild']));
	}


	/**
	 *
	 */

	public function testGetEstatePictureUrl()
{
	$this->_pEstateList->loadEstates();
	$this->_pEstateList->estateIterator();
	$this->assertEquals($this->_estatePicturesByEstateId[15][2]['url'],
		$this->_pEstateList->getEstatePictureUrl(2));
	$this->assertEquals($this->_estatePicturesByEstateId[15][3]['url'].'@200x300',
		$this->_pEstateList->getEstatePictureUrl(3, ['width' => 200, 'height' => 300]));
}


	/**
	 *
	 */

	public function testGetEstatePictureTitle()
	{
		$expectation = [
			$this->_estatePicturesByEstateId[15][2]['title'],
			$this->_estatePicturesByEstateId[15][3]['title'],
		];
		$this->doTestGetEstatePictureMethodGeneric('getEstatePictureTitle', $expectation);
	}


	/**
	 *
	 */

	public function testGetEstatePictureText()
	{
		$expectation = [
			$this->_estatePicturesByEstateId[15][2]['text'],
			$this->_estatePicturesByEstateId[15][3]['text'],
		];
		$this->doTestGetEstatePictureMethodGeneric('getEstatePictureText', $expectation);
	}


	/**
	 *
	 */

	public function testGetEstatePictureValues()
	{
		$expectation = [
			$this->_estatePicturesByEstateId[15][2],
			$this->_estatePicturesByEstateId[15][3],
		];
		$this->doTestGetEstatePictureMethodGeneric('getEstatePictureValues', $expectation);
	}

	/**
	 * @param string $methodName
	 * @param array $expectedResults
	 * @throws APIEmptyResultException
	 * @throws UnknownViewException
	 * @throws DependencyException
	 * @throws NotFoundException
	 * @throws HttpFetchNoResultException
	 * @throws ApiClientException
	 */
	private function doTestGetEstatePictureMethodGeneric(string $methodName, array $expectedResults)
	{
		$this->_pEstateList->loadEstates();
		$this->_pEstateList->estateIterator();
		$this->assertEquals($expectedResults[0], $this->_pEstateList->$methodName(2));
		$this->assertEquals($expectedResults[1], $this->_pEstateList->$methodName(3));
	}

    /**
     *
     */
    public function testGetResponsiveImageSource()
    {
        $this->_pEstateList->loadEstates();
        $this->_pEstateList->estateIterator();
        $output = $this->_pEstateList->getResponsiveImageSource(2, 1600, 456, round((456* 2) / 3));
        $this->assertEquals(
            '<source media="(min-width:1600px)" srcset="https://test.url/image/2.jpg@456x304 1x,https://test.url/image/2.jpg@684x456 1.5x,https://test.url/image/2.jpg@912x608 2x,https://test.url/image/2.jpg@1368x912 3x">',
            $output
        );
    }

    public function testGetResponsiveImageSourceForMobile()
    {
        $this->_pEstateList->loadEstates();
        $this->_pEstateList->estateIterator();
        $output = $this->_pEstateList->getResponsiveImageSource(2, 575, 456, round((456* 2) / 3), true);
        $this->assertEquals(
            '<source media="(max-width:575px)" srcset="https://test.url/image/2.jpg@456x304 1x,https://test.url/image/2.jpg@684x456 1.5x,https://test.url/image/2.jpg@912x608 2x,https://test.url/image/2.jpg@1368x912 3x">',
            $output
        );
    }

    public function testGetResponsiveImageSourceWithoutWidth()
    {
        $this->_pEstateList->loadEstates();
        $this->_pEstateList->estateIterator();
        $output = $this->_pEstateList->getResponsiveImageSource(2, 1600, null, 400);
        $this->assertEquals(
            '<source media="(min-width:1600px)" srcset="https://test.url/image/2.jpg@x400 1x,https://test.url/image/2.jpg@x600 1.5x,https://test.url/image/2.jpg@x800 2x,https://test.url/image/2.jpg@x1200 3x">',
            $output
        );
    }

    public function testGetResponsiveImageSourceWithoutHeight()
    {
        $this->_pEstateList->loadEstates();
        $this->_pEstateList->estateIterator();
        $output = $this->_pEstateList->getResponsiveImageSource(2, 1600, 456);
        $this->assertEquals(
            '<source media="(min-width:1600px)" srcset="https://test.url/image/2.jpg@456x 1x,https://test.url/image/2.jpg@684x 1.5x,https://test.url/image/2.jpg@912x 2x,https://test.url/image/2.jpg@1368x 3x">',
            $output
        );
    }

    public function testGetResponsiveImageSourceWithoutWidthWithoutHeight()
    {
        $this->_pEstateList->loadEstates();
        $this->_pEstateList->estateIterator();
        $output = $this->_pEstateList->getResponsiveImageSource(2, 1600);
        $this->assertEquals(
            '<source media="(min-width:1600px)" srcset="https://test.url/image/2.jpg 1x,https://test.url/image/2.jpg 1.5x,https://test.url/image/2.jpg 2x,https://test.url/image/2.jpg 3x">',
            $output
        );
    }


	/**
	 *
	 */

	public function testHasDetailView()
	{
		$valueMap = true;
		$pDataDetailView = $this->getMockBuilder(DataDetailView::class)
		                         ->onlyMethods(['__construct', 'hasDetailView'])
		                         ->getMock();
		$pDataDetailView->expects($this->once())->method('hasDetailView')->willReturn($valueMap);

		$pDataDetailViewHandlerMock = $this->getMockBuilder(DataDetailViewHandler::class)
		                         ->onlyMethods(['__construct', 'getDetailView'])
		                         ->getMock();
		$pDataDetailViewHandlerMock->expects($this->once())->method('getDetailView')->willReturn($pDataDetailView);

		$this->_pEnvironment->method('getDataDetailViewHandler')->willReturn($pDataDetailViewHandlerMock);

		$this->assertEquals($valueMap, $this->_pEstateList->hasDetailView());
	}


	/**
	 *
	 */

	public function testGetEstateContactIds()
	{
		$this->_pEstateList->loadEstates();
		$this->_pEstateList->estateIterator();
		$this->assertEquals([], $this->_pEstateList->getEstateContactIds());

		$this->_pEstateList->estateIterator();
		$this->assertEquals([50], $this->_pEstateList->getEstateContactIds());

		$this->_pEstateList->estateIterator();
		$this->assertEquals([52], $this->_pEstateList->getEstateContactIds());
	}


	/**
	 *
	 */

	public function testGetEstateContacts()
	{
		$valueMap = [
			['50', ['Vorname' => 'John', 'Name' => 'Doe', 'defaultemail' => 'Email',]],
			['52', ['Vorname' => 'Max', 'Name' => 'Mustermann', 'defaultemail' => 'Email']],
		];
		$pAddressDataMock = $this->getMockBuilder(AddressList::class)
			->onlyMethods(['__construct', 'getAddressById', 'loadAddressesById'])
			->getMock();
		$pAddressDataMock->expects($this->once())->method('loadAddressesById')->with([50, 52], ['Name', 'Vorname', "imageUrl"]);
		$pAddressDataMock->method('getAddressById')->willReturnMap($valueMap);
		$this->_pEnvironment->method('getAddressList')->willReturn($pAddressDataMock);
		$this->_pEstateList->loadEstates();
		$this->_pEstateList->estateIterator();
		$this->assertEquals([], $this->_pEstateList->getEstateContacts());
		$this->_pEstateList->estateIterator();
		$this->assertEquals([new ArrayContainerEscape(['Vorname' => 'John', 'Name' => 'Doe', 'defaultemail' => 'Email', 'imageAlt' => ''])],
			$this->_pEstateList->getEstateContacts());
		$this->_pEstateList->estateIterator();
		$this->assertEquals([new ArrayContainerEscape(['Vorname' => 'Max', 'Name' => 'Mustermann', 'defaultemail' => 'Email', 'imageAlt' => ''])],
			$this->_pEstateList->getEstateContacts());
	}

	public function testLoadEstatesWithoutAddressModuleAccess()
	{
		$pAddressDataMock = $this->getMockBuilder(AddressList::class)
			->onlyMethods(['__construct', 'loadBrokerAddressesById'])
			->getMock();

		$pApiClientActionMock = $this->getMockBuilder(APIClientActionGeneric::class)
			->disableOriginalConstructor()
			->getMock();

		$pAddressDataMock->method('loadBrokerAddressesById')
			->willThrowException(new ApiClientException($pApiClientActionMock));

		$this->_pEnvironment->method('getAddressList')->willReturn($pAddressDataMock);

		$this->_pEstateList->loadEstates();

		$this->assertInstanceOf(ArrayContainerEscape::class, $this->_pEstateList->estateIterator());
	}


	/**
	 *
	 */

	public function testGetCurrentEstateId()
	{
		$expectedEstateIds = [15, 1051, 1082, 1193, 5448];
		$this->_pEstateList->loadEstates();

		foreach ($expectedEstateIds as $estateId) {
			$this->_pEstateList->estateIterator();
			$this->assertEquals($estateId, $this->_pEstateList->getCurrentEstateId());
		}
	}


	/**
	 *
	 */

	public function testGetCurrentMultiLangEstateMainId()
	{
		$expectedEstateIds = [15, 1051, 1082, 1193, 1071];
		$this->_pEstateList->loadEstates();

		foreach ($expectedEstateIds as $estateId) {
			$this->_pEstateList->estateIterator();
			$this->assertEquals($estateId, $this->_pEstateList->getCurrentMultiLangEstateMainId());
		}
	}


	/**
	 *
	 */

	public function testGetEstateUnits()
	{
		$pDataListView = new DataListView(1, 'defaultUnits');
		$pEstateUnitsMock = $this->getMockBuilder(EstateUnits::class)
			->onlyMethods([
				'loadByMainEstates',
				'getSubEstateCount',
				'generateHtmlOutput',
			])
			->addMethods(['getEstateUnitsByName'])
			->setConstructorArgs([$pDataListView])
			->getMock();
		$pEstateUnitsMock
			->expects($this->once())
			->method('loadByMainEstates')
			->with($this->equalTo($this->_pEstateList));
		$pEstateUnitsMock
			->expects($this->once())
			->method('getSubEstateCount')
			->with($this->equalTo(15))
			->willReturn(2);
		$pEstateUnitsMock
			->expects($this->once())
			->method('generateHtmlOutput')
			->with($this->equalTo(15))
			->willReturn('Entities output for estate 15');
		$this->_pEnvironment
			->method('getEstateUnitsByName')
			->with('defaultUnits')
			->willReturn($pEstateUnitsMock);

		$this->_pEstateList->loadEstates();
		$this->_pEstateList->estateIterator();

		$this->assertNull($this->_pEstateList->getUnitsViewName());
		$this->assertEquals('', $this->_pEstateList->getEstateUnits());

		$this->_pEstateList->setUnitsViewName('defaultUnits');
		$this->assertEquals('defaultUnits', $this->_pEstateList->getUnitsViewName());

		$this->assertEquals('Entities output for estate 15', $this->_pEstateList->getEstateUnits());
	}


	/**
	 *
	 */

	public function testGetDocument()
	{
		$this->_pEstateList->loadEstates();
		$this->_pEstateList->estateIterator();
		$this->assertEquals('http://example.org/document-pdf/test/15', $this->_pEstateList->getDocument());

		$this->_pEstateList->estateIterator();
		$this->assertEquals('http://example.org/document-pdf/test/1051', $this->_pEstateList->getDocument());
	}


	/**
	 *
	 */

	public function testGetDocumentEmpty()
	{
		$pEstateList = new EstateList(new DataListView(13, 'test'));
		$pEstateList->estateIterator();
		$this->assertEmpty($pEstateList->getDocument());

		$pEstateList->estateIterator();
		$this->assertEmpty($pEstateList->getDocument());
	}


	/**
	 *
	 */

	public function testGetVisibleFilterableFields()
	{
		$pMockOutputFields = $this->getMockBuilder(OutputFields::class)
			->onlyMethods(['getVisibleFilterableFields'])
			->disableOriginalConstructor()
			->getMock();
		$pMockOutputFields->expects($this->once())
			->method('getVisibleFilterableFields')
			->willReturn(['objektart' => 'haus', 'objekttyp' => 'reihenhaus']);
		$this->_pContainer->set(OutputFields::class, $pMockOutputFields);

		$pFieldsCollection = new FieldsCollection();
		$pFieldObjektArt = new Field('objektart', 'estate');
		$pFieldObjektArt->setType(FieldTypes::FIELD_TYPE_SINGLESELECT);
		$pFieldObjektTyp = new Field('objekttyp', 'estate');
		$pFieldObjektTyp->setType(FieldTypes::FIELD_TYPE_SINGLESELECT);
		$pFieldsCollection->addField($pFieldObjektArt);
		$pFieldsCollection->addField($pFieldObjektTyp);
		$this->_pEstateList->loadEstates();

		$expectation = [
			'objektart' => [
				'name' => 'objektart',
				'type' => 'singleselect',
				'value' => 'haus',
				'label' => 'testLabel',
				'default' => null,
				'length' => null,
				'permittedvalues' => [],
				'content' => '',
				'module' => 'estate',
				'rangefield' => false,
				'additionalTranslations' => [],
				'compoundFields' => [],
				'labelOnlyValues' => [],
				'tablename' => '',
				'dependencies' => Array (),
				'rangeFieldDisplayMode' => 'range'
			],
			'objekttyp' => [
				'name' => 'objekttyp',
				'type' => 'singleselect',
				'value' => 'reihenhaus',
				'label' => 'testLabel',
				'default' => null,
				'length' => null,
				'permittedvalues' => [],
				'content' => '',
				'module' => 'estate',
				'rangefield' => false,
				'additionalTranslations' => [],
				'compoundFields' => [],
				'labelOnlyValues' => [],
				'tablename' => '',
				'dependencies' => Array (),
				'rangeFieldDisplayMode' => 'range'
			],
		];

		$pFieldsCollectionBuilderMock = $this->getMockBuilder(FieldsCollectionBuilderShort::class)
				->disableOriginalConstructor()
				->getMock();
		$pFieldsCollectionBuilderMock->method('addFieldsAddressEstate')
			->willReturnCallback(function (FieldsCollection $pFieldsCollectionOut)
			use ($pFieldsCollection, $pFieldsCollectionBuilderMock): FieldsCollectionBuilderShort
			{
				$pFieldsCollectionOut->merge($pFieldsCollection);
				return $pFieldsCollectionBuilderMock;
			});
		$this->_pContainer->set(FieldsCollectionBuilderShort::class, $pFieldsCollectionBuilderMock);
		$this->assertEquals($expectation, $this->_pEstateList->getVisibleFilterableFields());
	}


	/**
	 *
	 */

	public function testGetEstateFiles()
	{
		$pClosureGetEstateFiles = Closure::bind(function() {
			return $this->getEstateFiles();
		}, $this->_pEstateList, EstateList::class);

		$this->_pEstateList->loadEstates();
		$this->_pEstateList->estateIterator();

		$this->assertInstanceOf(EstateFiles::class, $pClosureGetEstateFiles());
	}


	/**
	 *
	 */

	public function testDefaultFilterBuilder()
	{
		$this->assertInstanceOf(DefaultFilterBuilderListView::class, $this->_pEstateList->getDefaultFilterBuilder());
		$this->assertEquals($this->_pEnvironment->getDefaultFilterBuilder(), $this->_pEstateList->getDefaultFilterBuilder());

		$pNewDefaultFilterBuilder = new DefaultFilterBuilderPresetEstateIds([2]);
		$this->_pEnvironment->expects($this->once())->method('setDefaultFilterBuilder')->with($pNewDefaultFilterBuilder);
		$this->_pEstateList->setDefaultFilterBuilder($pNewDefaultFilterBuilder);
	}


	/**
	 *
	 */

	public function testGetEstateIds()
	{
		$this->_pEstateList->loadEstates();
		$this->assertEquals([15, 1051, 1082, 1193, 5448], $this->_pEstateList->getEstateIds());
	}


	/**
	 *
	 */

	public function testGetDataView()
	{
		$this->assertEquals($this->getDataView(), $this->_pEstateList->getDataView());
	}


	/**
	 *
	 */

	public function testFormatOutput()
	{
		$this->assertTrue($this->_pEstateList->getFormatOutput());
		$this->_pEstateList->setFormatOutput(false);
		$this->assertFalse($this->_pEstateList->getFormatOutput());
	}


	/**
	 *
	 */

	public function testGeoSearchBuilder()
	{
		$pNewGeoSearchBuilder = $this->getMockBuilder(GeoSearchBuilderFromInputVars::class)->getMock();
		$this->assertInstanceOf(GeoSearchBuilderEmpty::class, $this->_pEstateList->getGeoSearchBuilder());
		$this->_pEstateList->setGeoSearchBuilder($pNewGeoSearchBuilder);
		$this->assertInstanceOf(GeoSearchBuilderFromInputVars::class, $this->_pEstateList->getGeoSearchBuilder());
	}

	public function testRedirectIfOldUrl()
	{
		global $wp_filter;
		$this->set_permalink_structure('/%postname%/');
		$savePostBackup = $wp_filter['save_post'];
		$wp_filter['save_post'] = new \WP_Hook;
		$pWPPost = self::factory()->post->create_and_get([
			'post_author' => 1,
			'post_content' => '[oo_estate view="detail"]',
			'post_title' => 'Detail View',
			'post_type' => 'page',
		]);
		$wp_filter['save_post'] = $savePostBackup;

		$pDataDetailView = $this->getMockBuilder(DataDetailView::class)
			->setConstructorArgs([$this->_pContainer])
			->onlyMethods([
				'getFields',
				'getPictureTypes',
				'getAddressFields',
				'getPageId',
				'getViewRestrict',
				'getShowPriceOnRequest',
				'getListFieldsShowPriceOnRequest',
				'getContactPerson'
			])
			->addMethods([
				'getRecordsPerPage',
				'getSortby',
				'getSortorder',
				'getFilterId',
				'getFilterableFields',
			])
			->getMock();
		$pDataDetailView->method('getRecordsPerPage')->willReturn(5);
		$pDataDetailView->method('getSortby')->willReturn('Id');
		$pDataDetailView->method('getSortorder')->willReturn('ASC');
		$pDataDetailView->method('getFilterId')->willReturn(12);
		$pDataDetailView->method('getFields')->willReturn(['Id', 'objektart', 'objekttyp', 'objekttitel', 'objektbeschreibung', 'warmmiete', 'kaufpreis', 'erbpacht', 'nettokaltmiete', 'pacht', 'kaltmiete']);
		$pDataDetailView->method('getPictureTypes')->willReturn(['Titelbild', 'Foto']);
		$pDataDetailView->method('getAddressFields')->willReturn(['Vorname', 'Name']);
		$pDataDetailView->method('getFilterableFields')->willReturn([GeoPosition::FIELD_GEO_POSITION]);
		$pDataDetailView->method('getPageId')->willReturn($pWPPost->ID);
		$pDataDetailView->method('getViewRestrict')->willReturn(true);
		$pDataDetailView->method('getShowPriceOnRequest')->willReturn(true);
		$pDataDetailView->method('getListFieldsShowPriceOnRequest')->willReturn(['kaufpreis', 'erbpacht']);
		$pDataDetailView->method('getContactPerson')->willReturn('1');

		$pDataDetailViewHandler = $this->getMockBuilder(DataDetailViewHandler::class)
		                               ->disableOriginalConstructor()
		                               ->onlyMethods(['getDetailView'])
		                               ->getMock();
		$pDataDetailViewHandler->method('getDetailView')->willReturn($pDataDetailView);
		$this->_pEnvironment->method('getDataDetailViewHandler')->willReturn($pDataDetailViewHandler);

		$dataReadEstateRaw = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseReadEstatesPublishedENGRaw.json'), true);
		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'estate', '', [
				'data' => ['referenz', 'reserviert', 'verkauft', 'objekttitel', 'objektbeschreibung', 'exclusive',
					'neu', 'top_angebot', 'preisreduktion', 'courtage_frei', 'objekt_des_tages', 'vermarktungsart',
					'objektart', 'preisAufAnfrage', 'virtualAddress', 'provisionsfrei', 'nutzungsart', 'waehrung',
					'kaufpreis', 'erbpacht'],
				'filter' => [
					'veroeffentlichen' => [['op' => '=', 'val' => 1]],
					'referenz' => [['op' => '=', 'val' => 0]],
				],
				'estatelanguage' => 'ENG',
				'outputlanguage' => 'ENG',
				'listlimit' => 5,
				'formatoutput' => false,
				'addMainLangId' => true,
				'listoffset' => 0,
				'sortby' => 'Id',
				'sortorder' => 'ASC',
				'filterid' => 12,
			], null, $dataReadEstateRaw['response']);

		$this->_pEstateList = new EstateList($pDataDetailView, $this->_pEnvironment);
		$this->_pEstateList->loadEstates();
		update_option( 'home', 'http://example.com/detail' );
		$this->assertInstanceOf(ArrayContainerEscape::class, $this->_pEstateList->estateIterator());
	}


	/**
	 *
	 */
	public function testShowReferenceStatus()
	{
		$EstateListMock = $this->getMockBuilder(EstateList::class)
			->disableOriginalConstructor()
			->onlyMethods(['getShowReferenceStatus'])
			->getMock();
		$EstateListMock->method('getShowReferenceStatus')->willReturn(false);
		$this->_pEstateList->loadEstates();
		$result = $this->_pEstateList->estateIterator();
		$this->assertEquals('', $result['vermarktungsstatus']);
	}


	/**
	 *
	 */
	public function testDisplayTextPriceOnRequest()
	{
		$this->_pEstateList->loadEstates();
		$result = $this->_pEstateList->estateIterator();
		
		$rawRecords = $this->_pEstateList->getRawValues();
		$estateId = $this->_pEstateList->getCurrentEstateId();
		$marketingType = strtolower($rawRecords->getValueRaw($estateId)['elements']['vermarktungsart'] ?? '');

		if ($marketingType === 'kauf') {
			$this->assertEquals('Price on request', $result['kaufpreis']);
			$this->assertArrayNotHasKey('warmmiete', $result);
			$this->assertArrayNotHasKey('kaltmiete', $result);
			$this->assertArrayNotHasKey('nettokaltmiete', $result);
			$this->assertArrayNotHasKey('pacht', $result);
		} elseif ($marketingType === 'miete') {
			$this->assertEquals('Price on request', $result['warmmiete']);
			$this->assertEquals('Price on request', $result['kaltmiete']);
			$this->assertArrayNotHasKey('kaufpreis', $result);
		} else {
			// Fallback assertion if the mock data lacks vermarktungsart
			$this->assertEquals('Price on request', $result['warmmiete']);
			$this->assertEquals('Price on request', $result['kaufpreis']);
			$this->assertEquals('Price on request', $result['kaltmiete']);
		}
	}

	/**
	 *
	 */
	public function testGetShowMapConfig()
	{
		$this->_pEstateList->loadEstates();
		$result = $this->_pEstateList->estateIterator(EstateViewFieldModifierTypes::MODIFIER_TYPE_MAP);
		$this->assertEquals('1', $result['showGoogleMap']);
	}

	/**
	 * Regression test for P#165597 and its follow-up bugs: the map request used
	 * a hardcoded field list that didn't request every field the map-specific
	 * post-processing in estateIterator() depends on.
	 *
	 * - EstateViewFieldModifierTypeEstateGeoBase::reduceRecord() treats a missing
	 *   'objektadresse_freigeben_api' as falsy (0 == null) and zeroes out the
	 *   real breitengrad/laengengrad coordinates for every estate.
	 * - EstateList::estateIterator()'s MODIFIER_TYPE_MAP branch only overrides
	 *   $recordModified['showGoogleMap'] when the raw value is an explicit '0'/'1' —
	 *   if 'showGoogleMap' is never fetched, isset() is always false and the flag
	 *   silently stays at its default empty string for every estate.
	 *
	 * This asserts the map's API request actually includes every field those
	 * two code paths depend on.
	 *
	 */
	public function testGetEstateParametersForMapRequestsGeoReductionFields()
	{
		$pReflectionMethod = new ReflectionMethod(EstateList::class, 'getEstateParametersForMap');
		$pReflectionMethod->setAccessible(true);
		$result = $pReflectionMethod->invokeArgs($this->_pEstateList, [1, true]);

		$requiredFields = [
			'breitengrad',
			'laengengrad',
			'virtualAddress',
			'objektadresse_freigeben_api',
			'virtualLatitude',
			'virtualLongitude',
			'virtualStreet',
			'virtualHouseNumber',
			'showGoogleMap',
		];

		foreach ($requiredFields as $requiredField) {
			$this->assertContains($requiredField, $result['data'],
				"map request is missing '$requiredField', needed by estateIterator()'s "
				.'MODIFIER_TYPE_MAP post-processing (geo reduction and/or showGoogleMap)');
		}
	}

	/**
	 * The map has to query the same estates as the list. It may only differ in the field
	 * set, the cache key and the paging — every filter and the sorting must be identical,
	 * otherwise the map queries a wider set and its listlimit truncates it to the wrong
	 * records.
	 *
	 */
	public function testGetEstateParametersForMapMatchesTheListParameters()
	{
		$mayDiffer = ['data', 'listname', 'listlimit', 'listoffset', 'params_list_cache'];

		$pReflectionMethodMap = new ReflectionMethod(EstateList::class, 'getEstateParametersForMap');
		$pReflectionMethodMap->setAccessible(true);
		$mapParameters = $pReflectionMethodMap->invokeArgs($this->_pEstateList, [1, true]);

		$pReflectionMethodList = new ReflectionMethod(EstateList::class, 'getEstateParameters');
		$pReflectionMethodList->setAccessible(true);
		$listParameters = $pReflectionMethodList->invokeArgs($this->_pEstateList, [1, true]);

		foreach ($mayDiffer as $key) {
			unset($mapParameters[$key], $listParameters[$key]);
		}

		$this->assertEquals($listParameters, $mapParameters,
			'map and list must query the same estates: filter, sorting, filterid and '
			.'georangesearch have to be identical');
	}

	/**
	 * An estate list bound to a contact (shortcode attribute 'address') restricts the list
	 * to that contact's estates. The map has to carry the same restriction, or it shows
	 * pins of estates that are not in the list — and misses those that are.
	 *
	 */
	public function testGetEstateParametersForMapAppliesTheAddressFilter()
	{
		$pAddressDataMock = $this->getMockBuilder(AddressList::class)
			->onlyMethods(['__construct', 'fetchEstatesForAddressIds', 'getEstateIdsForContact'])
			->getMock();
		$pAddressDataMock->method('getEstateIdsForContact')->willReturn([15, 1051]);
		$this->_pEnvironment->method('getAddressList')->willReturn($pAddressDataMock);
		$this->_pEstateList->setFilterAddressId('50');

		$pReflectionMethod = new ReflectionMethod(EstateList::class, 'getEstateParametersForMap');
		$pReflectionMethod->setAccessible(true);
		$mapParameters = $pReflectionMethod->invokeArgs($this->_pEstateList, [1, true]);

		$this->assertSame([['op' => 'IN', 'val' => [15, 1051]]], $mapParameters['filter']['Id']);
	}

	/**
	 * The map pages in fixed batches instead of deriving its limit from the list's
	 * cntabsolute, which truncated it to the first N records.
	 *
	 */
	public function testGetEstateParametersForMapPagesInFixedBatches()
	{
		$pReflectionMethod = new ReflectionMethod(EstateList::class, 'getEstateParametersForMap');
		$pReflectionMethod->setAccessible(true);
		$mapParameters = $pReflectionMethod->invokeArgs($this->_pEstateList, [1, true, EstateList::MAP_BATCH_SIZE]);

		$this->assertSame(EstateList::MAP_BATCH_SIZE, $mapParameters['listlimit']);
		$this->assertSame(EstateList::MAP_BATCH_SIZE, $mapParameters['listoffset']);
	}

	/**
	 *
	 */
	public function testGetShowTotalCostsCalculator()
	{
		$totalCostsData = [
			'kaufpreis' => [
				'raw' => 123456.56,
				'default' => "123.456,56\xc2\xa0€"
			],
			'bundesland' => [
				'raw' => 4321,
				'default' => "4.321\xc2\xa0€"
			],
			'aussen_courtage' => [
				'raw' => 22222,
				'default' => "22.222\xc2\xa0€"
			],
			'notary_fees' => [
				'raw' => 1852,
				'default' => "1.852\xc2\xa0€"
			],
			'land_register_entry' => [
				'raw' => 617,
				'default' => "617\xc2\xa0€"
			],
			'total_costs' => [
				'raw' => 152468.56,
				'default' => "152.468,56\xc2\xa0€"
			]
		];

		$pDataDetailView = $this->getMockBuilder(DataDetailView::class)
			->setConstructorArgs([$this->_pContainer])
			->onlyMethods([
				'getFields',
				'getPictureTypes',
				'getAddressFields',
				'getPageId',
				'getViewRestrict',
				'getShowPriceOnRequest',
				'getListFieldsShowPriceOnRequest',
				'getShowTotalCostsCalculator'
			])
			->addMethods([
				'getRecordsPerPage',
				'getSortby',
				'getSortorder',
				'getFilterId',
				'getFilterableFields',
			])
			->getMock();
		$pDataDetailView->method('getRecordsPerPage')->willReturn(5);
		$pDataDetailView->method('getSortby')->willReturn('Id');
		$pDataDetailView->method('getSortorder')->willReturn('ASC');
		$pDataDetailView->method('getFilterId')->willReturn(12);
		$pDataDetailView->method('getFields')->willReturn(['Id', 'objektart', 'objekttyp', 'objekttitel', 'objektbeschreibung', 'warmmiete', 'kaufpreis', 'erbpacht', 'nettokaltmiete', 'pacht', 'kaltmiete']);
		$pDataDetailView->method('getPictureTypes')->willReturn(['Titelbild', 'Foto']);
		$pDataDetailView->method('getAddressFields')->willReturn(['Vorname', 'Name']);
		$pDataDetailView->method('getFilterableFields')->willReturn([GeoPosition::FIELD_GEO_POSITION]);
		$pDataDetailView->method('getPageId')->willReturn(5);
		$pDataDetailView->method('getViewRestrict')->willReturn(true);
		$pDataDetailView->method('getShowPriceOnRequest')->willReturn(true);
		$pDataDetailView->method('getListFieldsShowPriceOnRequest')->willReturn(['kaufpreis', 'erbpacht']);
		$pDataDetailView->method('getShowTotalCostsCalculator')->willReturn(true);

		$pDataDetailViewHandler = $this->getMockBuilder(DataDetailViewHandler::class)
		                               ->disableOriginalConstructor()
		                               ->onlyMethods(['getDetailView'])
		                               ->getMock();
		$pDataDetailViewHandler->method('getDetailView')->willReturn($pDataDetailView);
		$this->_pEnvironment->method('getDataDetailViewHandler')->willReturn($pDataDetailViewHandler);

		$this->_pEstateList = new EstateList($pDataDetailView, $this->_pEnvironment);
		$this->_pEstateList->loadEstates();
		$this->_pEstateList->estateIterator();
		$this->assertEquals($totalCostsData, $this->_pEstateList->getTotalCostsData());
	}

	/**
	 *
	 */
	public function testGetPermittedValues()
	{
		$this->_pEstateList->loadEstates();
		$this->assertEquals(['A', 'B', 'C'], $this->_pEstateList->getPermittedValues('energyClass'));
		$this->assertEquals(['A+', 'A', 'B'], $this->_pEstateList->getPermittedValues('energyClass2'));
	}
 
	/**
	 *
	 * @before
	 *
	 */

	public function prepareEstateList()
	{
		$this->_pSDKWrapperMocker = new SDKWrapperMocker();

		$dataReadEstateFormatted = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseReadEstatesPublishedENG.json'), true);
		$responseReadEstate = $dataReadEstateFormatted['response'];
		$parametersReadEstate = $dataReadEstateFormatted['parameters'];
		$dataReadEstateRaw = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseReadEstatesPublishedENGRaw.json'), true);
		$responseReadEstateRaw = $dataReadEstateRaw['response'];
		$parametersReadEstateRaw = $dataReadEstateRaw['parameters'];
		$responseGetIdsFromRelation = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseGetIdsFromRelation.json'), true);
		$responseGetEstatePictures = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseGetEstatePictures.json'), true);
		$dataReadEstatesPublishedENGCostsCalculatorRaw = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseReadEstatesCostsCalculatorRaw.json'), true);
		$responseReadEstatesCostsCalculatorRaw = $dataReadEstatesPublishedENGCostsCalculatorRaw['response'];
		$parametersReadEstatesCostsCalculatorRaw = $dataReadEstatesPublishedENGCostsCalculatorRaw['parameters'];
		$dataGetFieldCurrency = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseGetFieldsCurrency.json'), true);
		$responseGetFieldCurrency = $dataGetFieldCurrency['response'];
		$parametersGetFieldCurrency = $dataGetFieldCurrency['parameters'];

		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'estate', '', $parametersReadEstate, null, $responseReadEstate);
		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'estate', '', $parametersReadEstateRaw, null, $responseReadEstateRaw);
		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'estate', '', $parametersReadEstatesCostsCalculatorRaw, null, $responseReadEstatesCostsCalculatorRaw);
		$responseReadEstatesCostsCalculatorRawEmpty = $responseReadEstatesCostsCalculatorRaw;
		$responseReadEstatesCostsCalculatorRawEmpty['data']['records'] = [];
		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_READ, 'estate', '', [
			'data' => $parametersReadEstatesCostsCalculatorRaw['data'],
			'filter' => ['Id' => [['op' => 'IN', 'val' => [1051, 1082, 1193, 5448]]]],
			'estatelanguage' => 'ENG',
			'outputlanguage' => 'ENG',
			'listlimit' => 4,
			'formatoutput' => false,
			'addMainLangId' => true,
		], null, $responseReadEstatesCostsCalculatorRawEmpty);
		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_GET, 'fields', '', $parametersGetFieldCurrency, null, $responseGetFieldCurrency);
		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'estate', '', array_merge($parametersReadEstate, ['sortby' => ['preisAufAnfrage' => 'ASC', 'kaufpreis' => 'ASC']]), null, $responseReadEstate);
		$this->_pSDKWrapperMocker->addResponseByParameters
		(onOfficeSDK::ACTION_ID_READ, 'estate', '', array_merge($parametersReadEstateRaw, ['sortby' => ['preisAufAnfrage' => 'ASC', 'kaufpreis' => 'ASC']]), null, $responseReadEstate);


		unset($parametersReadEstate['georangesearch']);
		unset($parametersReadEstateRaw['georangesearch']);

		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'estate', '', $parametersReadEstate, null, $responseReadEstate);
		$this->_pSDKWrapperMocker->addResponseByParameters
		(onOfficeSDK::ACTION_ID_READ, 'estate', '', $parametersReadEstateRaw, null, $responseReadEstateRaw);

		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_GET, 'idsfromrelation', '', [
				'parentids' => [15, 1051, 1082, 1193, 1071],
				'relationtype' => 'urn:onoffice-de-ns:smart:2.5:relationTypes:estate:address:contactPerson'
			], null, $responseGetIdsFromRelation);

		$this->_pSDKWrapperMocker->addResponseByParameters
		(onOfficeSDK::ACTION_ID_GET, 'estatepictures', '', [
			'estateids' => [15,1051,1082,1193,5448],
			'categories' => ['Titelbild', "Foto"],
			'language' => 'ENG'
		], null, $responseGetEstatePictures);

		$dataGetEstateFiles = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseGetEstatesFiles.json'), true);
			
		$estateIds = [15,1051,1082,1193,1071];
		$parameters = [];
		foreach ($estateIds as $estateId) {
			$parameters['estateid'] = $estateId;
			$parameters['showispublishedonhomepage'] = true;
			$parameters['listlimit'] = 100;
			$responseGetEstateFiles = $dataGetEstateFiles['response'];
			$this->_pSDKWrapperMocker->addResponseByParameters
				(onOfficeSDK::ACTION_ID_GET, 'file', 'estate', $parameters, null, $responseGetEstateFiles);
		}

		$pContainerBuilder = new ContainerBuilder;
		$pContainerBuilder->addDefinitions(ONOFFICE_DI_CONFIG_PATH);
		$this->_pContainer = $pContainerBuilder->build();
		$this->_pContainer->set(SDKWrapper::class, $this->_pSDKWrapperMocker);
		$this->_pEnvironment = $this->getMockBuilder(EstateListEnvironmentDefault::class)
			->setConstructorArgs([$this->_pContainer])
			->onlyMethods([
				'getDefaultFilterBuilder',
				'getGeoSearchBuilder',
				'getEstateStatusLabel',
				'setDefaultFilterBuilder',
				'getEstateFiles',
				'getFieldnames',
				'getAddressList',
				'getEstateUnitsByName',
				'getDataDetailViewHandler',
			])
			->getMock();
		$pEstatePicturesMock = new EstateFiles;
		$this->_pEnvironment->method('getEstateFiles')
			->willReturn($pEstatePicturesMock);
		$pDataListView = $this->getDataView();
		$pFieldsCollectionBuilderShort = $this->getMockBuilder(FieldsCollectionBuilderShort::class)
			->setConstructorArgs([$this->_pContainer])
			->getMock();
		$pFieldsCollection = $this->getEstateFieldsData();

		$pFieldsCollectionBuilderShort->method('addFieldsAddressEstate')
			->willReturnCallback(function (FieldsCollection $pFieldsCollectionOut)
			use ($pFieldsCollection, $pFieldsCollectionBuilderShort): FieldsCollectionBuilderShort
			{
				$pFieldsCollectionOut->merge($pFieldsCollection);
				return $pFieldsCollectionBuilderShort;
			});

		$pFieldsCollectionBuilderShort->method('addFieldsAddressEstateWithRegionValues')
			->willReturnCallback(function (FieldsCollection $pFieldsCollectionOut)
			use ($pFieldsCollection, $pFieldsCollectionBuilderShort): FieldsCollectionBuilderShort
			{
				$pFieldsCollectionOut->merge($pFieldsCollection);
				return $pFieldsCollectionBuilderShort;
			});
		$this->_pContainer->set(FieldsCollectionBuilderShort::class, $pFieldsCollectionBuilderShort);

		$pDefaultFilterBuilder = new DefaultFilterBuilderListView($pDataListView, $pFieldsCollectionBuilderShort);
		$this->_pEnvironment->method('getDefaultFilterBuilder')->willReturn($pDefaultFilterBuilder);
		$this->_pEstateList = new EstateList($pDataListView, $this->_pEnvironment);

		$pGeoSearchBuilder = $this->getMockBuilder(GeoSearchBuilderEmpty::class)->onlyMethods(['buildParameters'])->getMock();
		$pGeoSearchBuilder->method('buildParameters')->willReturn(['radius' => 500, 'country' => 'DEU', 'zip' => '52068']);
		$this->_pEstateList->setGeoSearchBuilder($pGeoSearchBuilder);
		$this->_pEnvironment->method('getGeoSearchBuilder')->willReturn($pGeoSearchBuilder);
		$pEstateStatusLabel = $this->getMockBuilder(EstateStatusLabel::class)
			->onlyMethods(['getFieldsByPrio', 'getLabel'])
			->getMock();
		$pEstateStatusLabel->method('getFieldsByPrio')->willReturn([
			'referenz',
			'reserviert',
			'verkauft',
			"objekttitel",
			"objektbeschreibung",
			'exclusive',
			'neu',
			'top_angebot',
			'preisreduktion',
			'courtage_frei',
			'objekt_des_tages',
		]);
		$redirectIfOldUrl = $this->getMockBuilder(Redirector::class)
			->disableOriginalConstructor()
			->onlyMethods([])
			->getMock();

		$this->_pEnvironment->method('getEstateStatusLabel')->willReturn
			($pEstateStatusLabel);
	}


	/**
	 *
	 * @return DataListView
	 *
	 */

	private function getDataView(): DataListView
	{
		$pDataView = new DataListView(1, 'test');
		$pDataView->setFields(['Id', 'objektart', 'objekttyp', 'objekttitel', 'objektbeschreibung', 'warmmiete', 'kaufpreis', 'erbpacht', 'nettokaltmiete', 'pacht', 'kaltmiete', 'preisAufAnfrage']);
		$pDataView->setSortby('Id');
		$pDataView->setSortorder('ASC');
		$pDataView->setFilterId(12);
		$pDataView->setPictureTypes(['Titelbild', 'Foto']);
		$pDataView->setAddressFields(['Vorname', 'Name', 'defaultemail']);
		$pDataView->setShowStatus(true);
		$pDataView->setShowReferenceStatus(false);
		$pDataView->setShowReferenceEstate('0');
		$pDataView->setFilterableFields([GeoPosition::FIELD_GEO_POSITION]);
		$pDataView->setShowPriceOnRequest(true);
		$pDataView->setExpose('testExpose');
		$pDataView->setShowMap(true);
		return $pDataView;
	}


	/**
	 *
	 * @return DataListView
	 *
	 */

	private function getDataViewRandom(): DataListView
	{
		$pDataView = $this->getDataView();
		$pDataView->setRandom(true);
		return $pDataView;
	}

	public function testGetEstateListParametersForCacheIncludesRegionalerZusatz()
	{
		$this->_pEstateList->getDataView()->setFields(['Id', 'objektart', 'regionaler_zusatz']);
		$params = $this->_pEstateList->getEstateListParametersForCache(true);
		
		$this->assertContains('regionaler_zusatz', $params['data']);
	}

	public function testAddExtraParamsWithoutSortby()
	{
		$this->_pEstateList->getDataView()->setRandom(true);
		$addExtraParams = Closure::bind(function () {
			return $this->addExtraParams();
		}, $this->_pEstateList, EstateList::class);

		$this->assertArrayNotHasKey('sortby', $addExtraParams());
	}

	public function testGetEstateParametersUsesPageDependentListoffset()
	{
		$getEstateParameters = Closure::bind(function (int $currentPage, bool $formatOutput) {
			return $this->getEstateParameters($currentPage, $formatOutput);
		}, $this->_pEstateList, EstateList::class);

		$pageOneParams = $getEstateParameters(1, true);
		$pageTwoParams = $getEstateParameters(2, true);

		$this->assertArrayHasKey('listoffset', $pageOneParams);
		$this->assertArrayHasKey('listoffset', $pageTwoParams);
		$this->assertIsInt($pageOneParams['listoffset']);
		$this->assertIsInt($pageTwoParams['listoffset']);
		$this->assertSame(0, $pageOneParams['listoffset']);
		$this->assertSame(5, $pageTwoParams['listoffset']);
		$this->assertNotSame($pageOneParams['listoffset'], $pageTwoParams['listoffset']);
	}

	/**
	 * Regression test for customers with > 500 estates: when recordsPerPage was
	 * configured larger than the default, every page incorrectly returned the
	 * data of the first page because listoffset was not scaled by the
	 * configured page size.
	 */
	public function testGetEstateParametersScalesListoffsetByRecordsPerPage()
	{
		$this->_pEstateList->getDataView()->setRecordsPerPage(500);

		$getEstateParameters = Closure::bind(function (int $currentPage, bool $formatOutput) {
			return $this->getEstateParameters($currentPage, $formatOutput);
		}, $this->_pEstateList, EstateList::class);

		$pageOne = $getEstateParameters(1, true);
		$pageTwo = $getEstateParameters(2, true);
		$pageThree = $getEstateParameters(3, true);

		$this->assertSame(500, $pageOne['listlimit']);
		$this->assertSame(500, $pageTwo['listlimit']);
		$this->assertSame(500, $pageThree['listlimit']);
		$this->assertSame(0, $pageOne['listoffset']);
		$this->assertSame(500, $pageTwo['listoffset']);
		$this->assertSame(1000, $pageThree['listoffset']);
	}

	/**
	 * Regression test: listoffset and listlimit must always be scalar ints.
	 * Customers reported critical errors where these fields were arrays
	 * instead of the expected primitive type, breaking the API request.
	 */
	public function testGetEstateParametersListoffsetAndListlimitAreScalarInts()
	{
		$getEstateParameters = Closure::bind(function (int $currentPage, bool $formatOutput) {
			return $this->getEstateParameters($currentPage, $formatOutput);
		}, $this->_pEstateList, EstateList::class);

		foreach ([1, 2, 3, 10, 100] as $page) {
			$params = $getEstateParameters($page, true);
			$this->assertArrayHasKey('listoffset', $params);
			$this->assertArrayHasKey('listlimit', $params);
			$this->assertIsInt($params['listoffset'], "listoffset must be int for page {$page}");
			$this->assertIsInt($params['listlimit'], "listlimit must be int for page {$page}");
			$this->assertGreaterThanOrEqual(0, $params['listoffset']);
			$this->assertGreaterThan(0, $params['listlimit']);
		}
	}

	/**
	 * Ensure listoffset progresses monotonically across many pages with the
	 * formula (currentPage - 1) * recordsPerPage and never collapses to 0.
	 */
	public function testGetEstateParametersListoffsetIsMonotonicAcrossPages()
	{
		$this->_pEstateList->getDataView()->setRecordsPerPage(25);

		$getEstateParameters = Closure::bind(function (int $currentPage, bool $formatOutput) {
			return $this->getEstateParameters($currentPage, $formatOutput);
		}, $this->_pEstateList, EstateList::class);

		$previousOffset = -1;
		for ($page = 1; $page <= 20; $page++) {
			$params = $getEstateParameters($page, true);
			$expected = ($page - 1) * 25;
			$this->assertSame($expected, $params['listoffset'], "Wrong listoffset for page {$page}");
			$this->assertGreaterThan($previousOffset, $params['listoffset']);
			$previousOffset = $params['listoffset'];
		}
	}

	public function testGetEstateParametersEmptyGeoSearchUsesRegularPagination()
	{
		$originalGet = $_GET;
		$_GET['geo_search'] = '';

		try {
			$getEstateParameters = Closure::bind(function (int $currentPage, bool $formatOutput) {
				return $this->getEstateParameters($currentPage, $formatOutput);
			}, $this->_pEstateList, EstateList::class);

			$params = $getEstateParameters(2, true);

			$this->assertSame(5, $params['listlimit']);
			$this->assertSame(5, $params['listoffset']);
			$this->assertArrayNotHasKey('geo', $params['filter']);
		} finally {
			$_GET = $originalGet;
		}
	}

	public function testGetEstateParametersValidGeoSearchFetchesAllAndKeepsApiOffsetZero()
	{
		$originalGet = $_GET;
		$_GET['geo_search'] = '7.0,51.0';

		try {
			$getEstateParameters = Closure::bind(function (int $currentPage, bool $formatOutput) {
				return $this->getEstateParameters($currentPage, $formatOutput);
			}, $this->_pEstateList, EstateList::class);

			$params = $getEstateParameters(2, true);

			$this->assertSame(500, $params['listlimit']);
			$this->assertSame(0, $params['listoffset']);
			$this->assertSame('7.0,51.0', $params['filter']['geo'][0]['loc']);
		} finally {
			$_GET = $originalGet;
		}
	}

	/**
	 * Verify that fetchDataForOrderEstatesByTags routes the FORMATTED request through the list
	 * cache when SHOW_MARKED_PROPERTIES_SORT is active: it must carry 'listname' (so
	 * DBCache::getParametersHashed builds the listname-based key). The raw request must not —
	 * see testFetchDataForOrderEstatesByTagsNeverServesRawValuesFromListCache.
	 */
	public function testFetchDataForOrderEstatesByTagsUsesListCacheRouting()
	{
		$pDataView = $this->getDataView();
		$pDataView->setSortBySetting(DataListView::SHOW_MARKED_PROPERTIES_SORT);

		$pEstateList = new EstateList($pDataView, $this->_pEnvironment);
		// no active geo range search in this scenario (the environment mock simulates one)
		$pEstateList->setGeoSearchBuilder(new GeoSearchBuilderEmpty());

		$capturedParamSets = [];
		$pMockAction = $this->getMockBuilder(APIClientActionGeneric::class)
			->disableOriginalConstructor()
			->onlyMethods(['setParameters', 'addRequestToQueue', 'sendRequests', 'getResultRecords'])
			->getMock();
		$pMockAction->method('setParameters')
			->willReturnCallback(function (array $params) use (&$capturedParamSets, $pMockAction) {
				$capturedParamSets[] = $params;
			});
		$pMockAction->method('addRequestToQueue')->willReturnSelf();
		$pMockAction->method('getResultRecords')->willReturn([]);

		$refProp = new \ReflectionProperty(EstateList::class, '_pApiClientAction');
		$refProp->setAccessible(true);
		$refProp->setValue($pEstateList, $pMockAction);

		$fetchData = Closure::bind(function (int $page, bool $fmt) {
			return $this->fetchDataForOrderEstatesByTags($page, $fmt);
		}, $pEstateList, EstateList::class);

		$fetchData(1, true);

		$this->assertNotEmpty($capturedParamSets, 'setParameters was never called');
		$formattedParams = $capturedParamSets[0];

		$this->assertArrayHasKey('listname', $formattedParams,
			'fetchDataForOrderEstatesByTags must include listname so the DB cache key matches the pre-warmed entry');
		$this->assertSame($pDataView->getName(), $formattedParams['listname']);
		$this->assertArrayHasKey('params_list_cache', $formattedParams);
	}

	/**
	 * Regression (price on request with the marketing-status sequence sort): the raw record set
	 * carries preisAufAnfrage, which estateIterator() evaluates to replace price values with the
	 * "Price on request" text. DBCache::getParametersHashed() keys list entries on
	 * listname/formatoutput/language/filter only — the requested field set is NOT part of the
	 * key, so a cached entry created without preisAufAnfrage would be handed back for a request
	 * that explicitly asks for it, silently disabling the price-on-request output. The raw
	 * request must therefore bypass the list cache, exactly like loadRecords() does.
	 */
	public function testFetchDataForOrderEstatesByTagsNeverServesRawValuesFromListCache()
	{
		$pDataView = $this->getDataView();
		$pDataView->setSortBySetting(DataListView::SHOW_MARKED_PROPERTIES_SORT);

		$pEstateList = new EstateList($pDataView, $this->_pEnvironment);
		// no active geo range search in this scenario (the environment mock simulates one)
		$pEstateList->setGeoSearchBuilder(new GeoSearchBuilderEmpty());

		$capturedParamSets = [];
		$pMockAction = $this->getMockBuilder(APIClientActionGeneric::class)
			->disableOriginalConstructor()
			->onlyMethods(['setParameters', 'addRequestToQueue', 'sendRequests', 'getResultRecords'])
			->getMock();
		$pMockAction->method('setParameters')
			->willReturnCallback(function (array $params) use (&$capturedParamSets) {
				$capturedParamSets[] = $params;
			});
		$pMockAction->method('addRequestToQueue')->willReturnSelf();
		$pMockAction->method('getResultRecords')->willReturn([]);

		$refProp = new \ReflectionProperty(EstateList::class, '_pApiClientAction');
		$refProp->setAccessible(true);
		$refProp->setValue($pEstateList, $pMockAction);

		$fetchData = Closure::bind(function (int $page, bool $fmt) {
			return $this->fetchDataForOrderEstatesByTags($page, $fmt);
		}, $pEstateList, EstateList::class);

		$fetchData(1, false);

		$this->assertNotEmpty($capturedParamSets, 'setParameters was never called');
		$rawParams = $capturedParamSets[0];

		$this->assertArrayNotHasKey('listname', $rawParams,
			'the raw values must not be served from the list cache: its key ignores the requested fields');
		$this->assertArrayNotHasKey('params_list_cache', $rawParams);
		$this->assertContains('preisAufAnfrage', $rawParams['data'],
			'preisAufAnfrage must be requested so estateIterator can hide prices that are on request');
		$this->assertContains('vermarktungsart', $rawParams['data'],
			'vermarktungsart must be fetched so getInfoTagOfProperty can determine kauf/miete for sold/rented estates');
	}

	/**
	 * Lists larger than one 500-record page must route EVERY formatted page through the listname
	 * cache key. A pre-warmed entry holds the full record set, so each 500-block is served
	 * from that single entry; partial live pages are never persisted under the listname key
	 * (ApiCall::writeCacheForResponses skips them), so follow-up offsets can safely reuse it.
	 */
	public function testFetchDataForOrderEstatesByTagsRoutesAllPagesThroughListCache()
	{
		$pDataView = $this->getDataView();
		$pDataView->setSortBySetting(DataListView::SHOW_MARKED_PROPERTIES_SORT);
		$pDataView->setMarkedPropertiesSort('neu,top_angebot,no_marker');

		$pEstateList = new EstateList($pDataView, $this->_pEnvironment);
		// no active geo range search in this scenario (the environment mock simulates one)
		$pEstateList->setGeoSearchBuilder(new GeoSearchBuilderEmpty());

		$makeRecords = function (int $startId, int $count): array {
			$records = [];
			for ($i = 0; $i < $count; $i++) {
				$records[] = [
					'id' => $startId + $i,
					'elements' => [
						'vermarktungsart' => 'kauf',
						'verkauft' => '0',
						'neu' => '1',
						'top_angebot' => '0',
					],
				];
			}
			return $records;
		};

		$capturedParamSets = [];
		$pMockAction = $this->getMockBuilder(APIClientActionGeneric::class)
			->disableOriginalConstructor()
			->onlyMethods(['setParameters', 'addRequestToQueue', 'sendRequests', 'getResultRecords'])
			->getMock();
		$pMockAction->method('setParameters')
			->willReturnCallback(function (array $params) use (&$capturedParamSets) {
				$capturedParamSets[] = $params;
			});
		$pMockAction->method('addRequestToQueue')->willReturnSelf();
		$pMockAction->method('getResultRecords')->willReturnOnConsecutiveCalls(
			$makeRecords(1, 500), $makeRecords(501, 10));

		$refProp = new \ReflectionProperty(EstateList::class, '_pApiClientAction');
		$refProp->setAccessible(true);
		$refProp->setValue($pEstateList, $pMockAction);

		$fetchData = Closure::bind(function (int $page, bool $fmt) {
			return $this->fetchDataForOrderEstatesByTags($page, $fmt);
		}, $pEstateList, EstateList::class);

		$records = $fetchData(1, true);

		// All 510 records across both pages are aggregated (no truncation, no duplicates).
		$this->assertCount(510, $records);
		$this->assertCount(2, $capturedParamSets);

		// First page: listname cache key, offset 0.
		$this->assertArrayHasKey('listname', $capturedParamSets[0]);
		$this->assertArrayHasKey('params_list_cache', $capturedParamSets[0]);
		$this->assertSame(0, $capturedParamSets[0]['listoffset']);

		// Follow-up page: also routed through the listname cache key, offset 500.
		$this->assertArrayHasKey('listname', $capturedParamSets[1],
			'every page must route through the listname cache key after the guard removal');
		$this->assertArrayHasKey('params_list_cache', $capturedParamSets[1]);
		$this->assertSame($pDataView->getName(), $capturedParamSets[1]['listname']);
		$this->assertSame(500, $capturedParamSets[1]['listoffset']);
	}

	/**
	 * An active geo range search must bypass the list cache: geo parameters are not part
	 * of the listname cache key, so a cache hit would ignore the geo restriction.
	 */
	public function testFetchDataForOrderEstatesByTagsBypassesListCacheForGeoRangeSearch()
	{
		$pDataView = $this->getDataView();
		$pDataView->setSortBySetting(DataListView::SHOW_MARKED_PROPERTIES_SORT);

		$pEstateList = new EstateList($pDataView, $this->_pEnvironment);
		$pGeoSearchBuilder = $this->getMockBuilder(GeoSearchBuilderEmpty::class)
			->onlyMethods(['buildParameters'])->getMock();
		$pGeoSearchBuilder->method('buildParameters')
			->willReturn(['radius' => 10, 'country' => 'DEU', 'zip' => '52068']);
		$pEstateList->setGeoSearchBuilder($pGeoSearchBuilder);

		$capturedParamSets = [];
		$pMockAction = $this->getMockBuilder(APIClientActionGeneric::class)
			->disableOriginalConstructor()
			->onlyMethods(['setParameters', 'addRequestToQueue', 'sendRequests', 'getResultRecords'])
			->getMock();
		$pMockAction->method('setParameters')
			->willReturnCallback(function (array $params) use (&$capturedParamSets) {
				$capturedParamSets[] = $params;
			});
		$pMockAction->method('addRequestToQueue')->willReturnSelf();
		$pMockAction->method('getResultRecords')->willReturn([]);

		$refProp = new \ReflectionProperty(EstateList::class, '_pApiClientAction');
		$refProp->setAccessible(true);
		$refProp->setValue($pEstateList, $pMockAction);

		$fetchData = Closure::bind(function (int $page, bool $fmt) {
			return $this->fetchDataForOrderEstatesByTags($page, $fmt);
		}, $pEstateList, EstateList::class);

		// The formatted request is the one that normally uses the list cache, so it is the one
		// that has to prove the geo bypass (the raw request never uses the cache at all).
		$fetchData(1, true);

		$this->assertNotEmpty($capturedParamSets, 'setParameters was never called');
		$formattedParams = $capturedParamSets[0];

		$this->assertArrayHasKey('georangesearch', $formattedParams);
		$this->assertArrayNotHasKey('listname', $formattedParams,
			'listname must be removed when a geo range search is active');
		$this->assertArrayNotHasKey('params_list_cache', $formattedParams);
	}

	/**
	 * Regression (P#150089 map/list cache-key collision): the map request only fetches a
	 * reduced field set (coordinates + address), while DBCache::getParametersHashed() keys the
	 * list cache on listname + formatoutput + language only — the requested fields are not part
	 * of the key. If the map reused the plain view name, its write would overwrite the list
	 * cache entry with map-only fields and the list would render estates without values. The
	 * map listname therefore carries a collision-proof marker so it uses a distinct cache key.
	 */
	public function testMapRequestUsesDistinctListnameCacheKey()
	{
		// No active geo range search: geo would strip listname from the list request.
		$this->_pEstateList->setGeoSearchBuilder(new GeoSearchBuilderEmpty());

		$getMapParams = Closure::bind(function (int $page, bool $fmt) {
			return $this->getEstateParametersForMap($page, $fmt);
		}, $this->_pEstateList, EstateList::class);
		$getListParams = Closure::bind(function (int $page, bool $fmt) {
			return $this->getEstateParameters($page, $fmt);
		}, $this->_pEstateList, EstateList::class);

		$viewName = $this->_pEstateList->getDataView()->getName();
		$mapParams = $getMapParams(1, true);
		$listParams = $getListParams(1, true);

		$this->assertSame($viewName . EstateList::MAP_CACHE_LISTNAME_MARKER, $mapParams['listname'],
			'map request must use the map-marker listname so it does not share the list cache key');
		$this->assertSame($viewName, $listParams['listname'],
			'list request must use the plain view name as listname');
		$this->assertNotSame($listParams['listname'], $mapParams['listname'],
			'map and list must not collide on the same listname cache key');
		$this->assertArrayHasKey('params_list_cache', $listParams);
		$this->assertArrayNotHasKey('params_list_cache', $mapParams,
			'the cron warms the list under its own field set; the map must not be looked up there');

		// The marker must contain a character that sanitizeShortcodeName() strips, so no saved
		// view name can ever equal a map cache key (collision-proof).
		$sanitized = preg_replace('/[^a-zA-Z0-9äÄöÖüÜß:_ \-]/u', '', EstateList::MAP_CACHE_LISTNAME_MARKER);
		$this->assertNotSame(EstateList::MAP_CACHE_LISTNAME_MARKER, $sanitized,
			'the map marker must include a character disallowed in view names, so it cannot collide');
	}

	/**
	 *
	 * @return FieldsCollection
	 *
	 */
	public function getEstateFieldsData() {
		$fieldsCollection = new FieldsCollection();
		$fieldNames = [
			'Id',
			'objektart',
			'objekttyp',
			'objekttitel',
			'objektbeschreibung',
			'warmmiete',
			'kaufpreis',
			'erbpacht',
			'nettokaltmiete',
			'pacht',
			'kaltmiete',
			'virtualAddress',
			'objektadresse_freigeben_api',
			'reserviert',
			'verkauft',
			'vermarktungsart',
			'virtualStreet',
			'virtualHouseNumber',
			'laengengrad',
			'breitengrad',
			'virtualLatitude',
			'virtualLongitude',
			'strasse',
			'showGoogleMap',
			'hausnummer',
			'ort',
			'objektnr_extern',
			'plz',
			'land',
			'energyClass',
			'energyClass2',
			'regionaler_zusatz',
		];
		foreach ($fieldNames as $fieldName) {
			$field = new Field($fieldName, 'estate', 'testLabel');
			if ($fieldName === 'energyClass') {
				$field->setPermittedvalues(['A', 'B', 'C']);
			} elseif ($fieldName === 'energyClass2') {
				$field->setPermittedvalues(['B', 'A+', 'A']);
			}
			$fieldsCollection->addField($field);
		}
		return $fieldsCollection;
	}

	/**
	 * Regression: a client whose enterprise does not know the fields of the second
	 * energy certificate must not get them requested, or the API fails with error 141.
	 */
	public function testFilterExistingEstateFieldsSkipsUnknownFields()
	{
		$pFieldnames = $this->getMockBuilder(Fieldnames::class)
			->disableOriginalConstructor()
			->onlyMethods(['getFieldInformation'])
			->getMock();
		$pFieldnames->method('getFieldInformation')
			->willReturnCallback(function (string $field): array {
				if (in_array($field, ['energieausweistyp2', 'energyClass2'], true)) {
					throw new UnknownFieldException();
				}
				return [];
			});
		$this->_pEnvironment->method('getFieldnames')->willReturn($pFieldnames);

		$filter = Closure::bind(function (array $fields): array {
			return $this->filterExistingEstateFields($fields);
		}, $this->_pEstateList, EstateList::class);

		$this->assertSame(
			['energieausweistyp', 'energyClass'],
			$filter(['energieausweistyp', 'energyClass', 'energieausweistyp2', 'energyClass2'])
		);
	}
}
