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

use onOffice\WPlugin\Vendor\DI\Container;
use Closure;
use onOffice\SDK\onOfficeSDK;
use onOffice\WPlugin\API\ApiClientException;
use onOffice\tests\SDKWrapperMocker;
use onOffice\WPlugin\AddressList;
use onOffice\WPlugin\ArrayContainer;
use onOffice\WPlugin\ArrayContainerEscape;
use onOffice\WPlugin\Controller\AddressListEnvironment;
use onOffice\WPlugin\DataView\DataListViewAddress;
use onOffice\WPlugin\DataView\DataViewFilterableFields;
use onOffice\WPlugin\Field\FieldModuleCollectionDecoratorReadAddress;
use onOffice\WPlugin\Field\FieldnamesEnvironment;
use onOffice\WPlugin\Field\OutputFields;
use onOffice\WPlugin\Fieldnames;
use onOffice\WPlugin\Language;
use onOffice\WPlugin\Types\Field;
use onOffice\WPlugin\Types\FieldsCollection;
use onOffice\WPlugin\Types\FieldTypes;
use onOffice\WPlugin\ViewFieldModifier\ViewFieldModifierHandler;
use onOffice\WPlugin\Field\Collection\FieldsCollectionBuilderShort;
use onOffice\WPlugin\Vendor\DI\ContainerBuilder;
use onOffice\WPlugin\Filter\FilterBuilderInputVariablesFactory;
use onOffice\WPlugin\Field\CompoundFieldsFilter;
use onOffice\WPlugin\Filter\DefaultFilterBuilderListViewAddressFactory;
use WP_UnitTestCase;
use function json_decode;
use onOffice\WPlugin\DataView\DataAddressDetailView;
use onOffice\WPlugin\DataView\DataAddressDetailViewHandler;
use onOffice\WPlugin\Controller\AddressListEnvironmentDefault;
use onOffice\WPlugin\ViewFieldModifier\AddressViewFieldModifierTypes;

/**
 *
 * @url http://www.onoffice.de
 * @copyright 2003-2018, onOffice(R) GmbH
 *
 * @covers onOffice\WPlugin\AddressList
 *
 */

class TestClassAddressList
	extends WP_UnitTestCase
{
	/** @var array */
	private $_expectedRecords = [
		13 => array(
			'id' => 13,
			'Name' => 'Firestone',
			'KdNr' => 9,
			'Vorname' => 'Fred',
			'phone_business' => '01234567890',
			'phone_private' => '01122334455',
			'phone' => [
				'01234567890',
				'01122334455',
			],
			'id' => 13
		),
		37 => array(
			'id' => 37,
			'Name' => 'Fleißig',
			'KdNr' => 12,
			'Vorname' => 'Heinrich',
			'id' => 37
		),
	];


	/** @var AddressList */
	private $_pAddressList = null;


	/** @var AddressListEnvironment */
	private $_pEnvironment = null;

	/** @var SDKWrapperMocker */
	private $_pSDKWrapper = null;

	/** @var FieldsCollection fields active in onOffice */
	private $_pFieldsCollectionActive = null;

	/** @var string[] filterable fields handed to the search form */
	private $_searchedFields = [];

	/** @var array request parameters of the default list */
	private $_parametersDefault = [];

	/**
	 *
	 * @before
	 *
	 */

	public function prepare()
	{
		$pSDKWrapper = new SDKWrapperMocker();
		$this->_pSDKWrapper = $pSDKWrapper;
		$response = $this->getResponseGetRows();
		$parametersDefault = [
			'listname' => 'default',
			'data' => ['Name','KdNr','Vorname'],
			'listoffset' => 0,
			'listlimit' => 5,
			'sortby' => '',
			'sortorder' => '',
			'filter' => [],
			'filterid' => 0,
			'outputlanguage' => Language::getDefault(),
			'formatoutput' => true,
			'params_list_cache' => [
				'listname' => 'default',
				'data' => ['Name','KdNr','Vorname',''],
				'listlimit' => 500,
				'filter' => [],
				'filterid' => 0,
				'outputlanguage' => Language::getDefault(),
				'formatoutput' => true,
				'sortby' => '',
				'sortorder' => ''
			]
		];
		$parametersDefaultRaw = [
			'listname' => 'default',
			'data' => ['Name','KdNr','Vorname'],
			'listoffset' => 0,
			'listlimit' => 5,
			'sortby' => '',
			'sortorder' => '',
			'filter' => [],
			'filterid' => 0,
			'outputlanguage' => Language::getDefault(),
			'formatoutput' => false,
			'params_list_cache' => [
				'listname' => 'default',
				'data' => ['Name','KdNr','Vorname',''],
				'listlimit' => 500,
				'filter' => [],
				'filterid' => 0,
				'outputlanguage' => Language::getDefault(),
				'formatoutput' => false,
				'sortby' => '',
				'sortorder' => ''
			]
		];
		$parameters = [
			'listname' => 'testView',
			'data' => ['Name','KdNr','Vorname','imageUrl'],
			'listoffset' => 0,
			'listlimit' => 5,
			'sortby' => '',
			'sortorder' => '',
			'filter' => [],
			'filterid' => 0,
			'outputlanguage' => Language::getDefault(),
			'formatoutput' => true,
			'params_list_cache' => [
				'listname' => 'testView',
				'data' => ['Name','KdNr','Vorname',''],
				'listlimit' => 500,
				'filter' => [],
				'filterid' => 0,
				'outputlanguage' => Language::getDefault(),
				'formatoutput' => true,
				'sortby' => '',
				'sortorder' => ''
			]
		];
		$parametersRaw = [
			'listname' => 'testView',
			'data' => ['Name','KdNr','Vorname','imageUrl'],
			'listoffset' => 0,
			'listlimit' => 5,
			'sortby' => '',
			'sortorder' => '',
			'filter' => [],
			'filterid' => 0,
			'outputlanguage' => Language::getDefault(),
			'formatoutput' => false,
			'params_list_cache' => [
				'listname' => 'testView',
				'data' => ['Name','KdNr','Vorname',''],
				'listlimit' => 500,
				'filter' => [],
				'filterid' => 0,
				'outputlanguage' => Language::getDefault(),
				'formatoutput' => false,
				'sortby' => '',
				'sortorder' => ''
			]
		];
		$parametersLoadedById = [
		 	'recordids' => [13, 37],
			'data' => ['Name','KdNr','Vorname','phone'],
			'outputlanguage' => Language::getDefault(),
			'filter' => [],
			'formatoutput' => true,
		];
        // Raw-by-id now merges the view fields with the alt fields (array_unique keeps first occurrences)
        $parametersLoadedByIdRaw = [
            'recordids' => [13, 37],
            'data' => [
                'Name','KdNr','Vorname','phone',       // from $fields passed to loadAddressesById
                'contactCategory','Zusatz1','branch','communityOfHeirs','communityOfOwners',
                'umbrellaOrganization','association','institution','department', // alt deps
                'homepage_veroeffentlichen' // always fetched raw fields
            ],
            'outputlanguage' => Language::getDefault(),
            'filter' => [],
            'formatoutput' => false,
        ];
		$responseRelation = $this->getResponseRelation();
		$parametersRelation = [
			'childids' => [13, 37],
			'relationtype' => onOfficeSDK::RELATION_TYPE_CONTACT_BROKER
		];
		$responseEstatesOfAddress = $this->getResponseEstatesOfAddress();
		$parametersEstatesOfAddress = [
			"filter" => [
				"Id" => [["op" => "IN", "val" => [122,133]]],
				"verkauft" => [["op" => "=", "val" => "0"]],
				"veroeffentlichen" => [["op" => "=", "val" => "1"]],
				"status" => [["op" => "=", "val" => "1"]]
			],
			"listlimit" => 500
		];

		$addressParametersWithoutFormat = [
			'data' => ['Name', 'KdNr', 'Vorname'],
			'listoffset' => 0,
			'listlimit' => 5,
			'sortby' => "",
			'sortorder' => "",
			'filter' => [],
			'filterid' => 0,
			'outputlanguage' => "ENG",
			'formatoutput' => true,
		];

		$responseRaw = $this->getResponseGetRowsRaw();
		$addressParametersWithFormat = [
			'data' => ['contactCategory', 'Vorname', 'Name', 'Zusatz1', 'branch', 'communityOfHeirs', 'communityOfOwners', 'umbrellaOrganization', 'association', 'institution', 'department'],
			'listoffset' => 0,
			'listlimit' => 5,
			'sortby' => "",
			'sortorder' => "",
			'filter' => [],
			'filterid' => 0,
			'outputlanguage' => "ENG",
			'formatoutput' => false,
		];

        $addressParametersWithFormatDetail = [
            'recordids' => [13, 37],
            'data' => [
                'Name','KdNr','Vorname','phone',
                'contactCategory','Zusatz1','branch','communityOfHeirs','communityOfOwners',
                'umbrellaOrganization','association','institution','department',
                'homepage_veroeffentlichen'
            ],
            'outputlanguage' => "ENG",
            'formatoutput' => false,
        ];

		$this->_parametersDefault = $parametersDefault;
		$pSDKWrapper->addResponseByParameters
		(onOfficeSDK::ACTION_ID_READ, 'address', '', $parametersDefault, null, $response);
		$pSDKWrapper->addResponseByParameters
		(onOfficeSDK::ACTION_ID_READ, 'address', '', $parametersDefaultRaw, null, $response);
		$pSDKWrapper->addResponseByParameters
		(onOfficeSDK::ACTION_ID_READ, 'address', '', $parameters, null, $response);
		$parameters['data'][] = 'bildWebseite';
		$pSDKWrapper->addResponseByParameters
		(onOfficeSDK::ACTION_ID_READ, 'address', '', $parameters, null, $response);
		$pSDKWrapper->addResponseByParameters
		(onOfficeSDK::ACTION_ID_READ, 'address', '', $parametersRaw, null, $response);
		$parametersRaw['data'][] = 'bildWebseite';
		$pSDKWrapper->addResponseByParameters
		(onOfficeSDK::ACTION_ID_READ, 'address', '', $parametersRaw, null, $response);
		$pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'address', '', $parametersLoadedById, null, $response);
		$pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'address', '', $parametersLoadedByIdRaw, null, $response);
		$pSDKWrapper->addResponseByParameters
		(onOfficeSDK::ACTION_ID_READ, 'address', '', $addressParametersWithoutFormat, null, $response);
			$addressParametersWithoutFormat['data'][] = 'imageUrl';
			$addressParametersWithoutFormat['data'][] = 'bildWebseite';
		$pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'address', '', $addressParametersWithoutFormat, null, $response);
		$pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'address', '', $addressParametersWithFormat, null, $responseRaw);
		$addressParametersWithFormat['data'][] = 'imageUrl';
		$addressParametersWithFormat['data'][] = 'bildWebseite';
		$pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'address', '', $addressParametersWithFormat, null, $responseRaw);
		$pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'address', '', $addressParametersWithFormatDetail, null, $responseRaw);
		$pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_GET, 'idsfromrelation', '', $parametersRelation, null, $responseRelation);
		$pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'estate', '', $parametersEstatesOfAddress, null, $responseEstatesOfAddress);

		$pMockViewFieldModifierHandler = $this->getMockBuilder(ViewFieldModifierHandler::class)
			->onlyMethods(['processRecord', 'getAllAPIFields'])
			->disableOriginalConstructor()
			->getMock();
		$pMockViewFieldModifierHandler->method('processRecord')->will($this->returnArgument(0));
		$pMockViewFieldModifierHandler->method('getAllAPIFields')
			->will($this->returnValue(['Name', 'KdNr', 'Vorname']));

		$pMockFieldnames = $this->getMockBuilder(Fieldnames::class)
			->onlyMethods(['getFieldLabel', 'loadLanguage', 'getFieldInformation'])
			->setConstructorArgs([new FieldsCollection(), false,
				$this->getMockBuilder(FieldnamesEnvironment::class)->getMock()])
			->getMock();
		$module = onOfficeSDK::MODULE_ADDRESS;
		$pMockFieldnames->method('getFieldLabel')->will($this->returnValueMap([
			['KdNr', $module, 'Kundennummer'],
			['Telefon1', $module, '<Telefon>'],
		]));

		$pMockFieldnames->method('getFieldInformation')->will($this->returnValueMap([
			['KdNr', $module, ['type' => FieldTypes::FIELD_TYPE_VARCHAR]],
			['HerkunftKontakt', $module, ['type' => FieldTypes::FIELD_TYPE_MULTISELECT]],
			['Vorname', $module, ['type' => FieldTypes::FIELD_TYPE_TEXT]],
			['Name', $module, ['type' => FieldTypes::FIELD_TYPE_TEXT]],
		]));

		$pMockFieldnames->expects($this->once())->method('loadLanguage');

		$pMockOutputFields = $this->getMockBuilder(OutputFields::class)
			->disableOriginalConstructor()
			->onlyMethods(['getVisibleFilterableFields'])
			->getMock();
		$pMockOutputFields->method('getVisibleFilterableFields')
			->will($this->returnCallback(function(DataViewFilterableFields $pDataView): array {
				$this->_searchedFields = $pDataView->getFilterableFields();
				return ['KdNr' => 4, 'Vorname' => null, 'Name' => 'Stefansson'];
			}));

		$pContainerBuilder = new ContainerBuilder();
		$pContainerBuilder->addDefinitions(ONOFFICE_DI_CONFIG_PATH);
		$pContainer = $pContainerBuilder->build();
		$pFieldsCollectionBuilderShort = $pContainer->get(FieldsCollectionBuilderShort::class);
		$pFilterBuilderFactory = $pContainer->get(FilterBuilderInputVariablesFactory::class);
		$pCompoundFieldsFilter = $pContainer->get(CompoundFieldsFilter::class);
		$pFactory = $this->getMockBuilder(DefaultFilterBuilderListViewAddressFactory::class)
			 ->setConstructorArgs([$pFieldsCollectionBuilderShort, $pCompoundFieldsFilter, $pFilterBuilderFactory])
			 ->getMock();

		$pMockConfig = $this->getMockBuilder(AddressListEnvironmentDefault::class)->getMock();
		$pMockConfig->method('getSDKWrapper')->will($this->returnValue($pSDKWrapper));
		$pMockConfig->method('getViewFieldModifierHandler')
			->will($this->returnValue($pMockViewFieldModifierHandler));
		$pMockConfig->method('getFieldnames')->will($this->returnValue($pMockFieldnames));
		$pMockConfig->method('getOutputFields')->will($this->returnValue($pMockOutputFields));

		$pFieldsCollectionBuilderMock = $this->getMockBuilder(FieldsCollectionBuilderShort::class)
				->setConstructorArgs([new Container()])
				->getMock();

		$pFieldsCollectionNewFields = new FieldsCollection;
		$pFieldsCollectionNewFields->addField(new Field('KdNr', onOfficeSDK::MODULE_ADDRESS, 'Kundennummer'));
		$pFieldsCollectionNewFields->addField(new Field('Vorname', onOfficeSDK::MODULE_ADDRESS));
		$pFieldsCollectionNewFields->addField(new Field('Name', onOfficeSDK::MODULE_ADDRESS));

		$pFieldsCollectionBuilderMock->method('addFieldsAddressEstate')
			->will($this->returnCallback(function(FieldsCollection $pCollection)
			use ($pFieldsCollectionBuilderMock, $pFieldsCollectionNewFields): FieldsCollectionBuilderShort {
				$pCollection->merge($pFieldsCollectionNewFields);
				return $pFieldsCollectionBuilderMock;
			}));
		$pFieldsCollectionBuilderMock->method('addFieldsEstateDecoratorReadAddressBackend')
			->will($this->returnCallback(function(FieldsCollection $pCollection)
			use ($pFieldsCollectionBuilderMock): FieldsCollectionBuilderShort {
				foreach (FieldModuleCollectionDecoratorReadAddress::getNewAddressFields() as $name => $row) {
					$pCollection->addField(new Field($name, onOfficeSDK::MODULE_ADDRESS, $row['label']));
				}
				return $pFieldsCollectionBuilderMock;
			}));
		$this->_pFieldsCollectionActive = $pFieldsCollectionNewFields;

		$pMockConfig->method('getFieldsCollectionBuilderShort')->willReturn($pFieldsCollectionBuilderMock);
		$this->_pEnvironment = $pMockConfig;

		$this->_pAddressList = new AddressList(null, $this->_pEnvironment);
	}


	/**
	 *
	 * @param bool $raw
	 * @param string $containerClass
	 *
	 */

	private function runTestGetRows(bool $raw, string $containerClass)
	{
		$this->_pAddressList->loadAddressesById([13, 37], ['Name', 'KdNr', 'Vorname', 'phone']);
		$records = $this->_pAddressList->getRows(AddressViewFieldModifierTypes::MODIFIER_TYPE_DEFAULT, $raw);
		$expectationRecords = $this->_expectedRecords;

		foreach ($expectationRecords as $recordId => $values) {
			$this->assertArrayHasKey($recordId, $records);
			$pRecord = $records[$recordId];
			$this->assertInstanceOf($containerClass, $pRecord);

			foreach ($values as $key => $value) {
				$this->assertEquals($value, $pRecord[$key]);
			}
		}
	}


	/**
	 *
	 */

	public function testGetRowsUnescaped()
	{
		$this->runTestGetRows(true, ArrayContainer::class);
	}


	/**
	 *
	 */

	public function testGetRowsEscaped()
	{
		$this->runTestGetRows(false, ArrayContainerEscape::class);
	}


	/**
	 *
	 */

	public function testGetRecordsById()
	{
		$this->_pAddressList->loadAddressesById([13, 37], ['Name', 'KdNr', 'Vorname', 'phone']);
		$this->assertEquals($this->_expectedRecords[13], $this->_pAddressList->getAddressById(13));
		$this->assertEquals($this->_expectedRecords[37], $this->_pAddressList->getAddressById(37));
	}


	/**
	 *
	 */

	public function testLoadAddresses()
	{
		$pAddressView = new DataListViewAddress(3, 'testView');
		$pAddressView->setShowPhoto(true);
		$pAddressView->setBildWebseite(true);

		$pAddressList = $this->_pAddressList->withDataListViewAddress($pAddressView);
		$pAddressList->loadAddresses();
	}

	/**
	 *
	 */

	public function testLoadAddressesWithoutRecordsInResponse()
	{
		$response = $this->getResponseGetRows();
		unset($response['data']['records']);
		$this->_pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'address', '', $this->_parametersDefault, null, $response);

		$this->expectException(ApiClientException::class);
		$this->_pAddressList->loadAddresses();
	}

	/**
	 *
	 */
	public function testGetCountEstatesForAddress()
	{
		$this->_pAddressList->loadAddresses();
		$this->assertEquals(2, $this->_pAddressList->getCountEstates(13));
	}


	/**
	 *
	 */

	public function testGetFieldLabel()
	{
		$this->_pAddressList->loadAddresses();
		$this->assertEquals('Kundennummer', $this->_pAddressList->getFieldLabel('KdNr'));
		$this->assertEquals('&lt;Telefon&gt;', $this->_pAddressList->getFieldLabel('Telefon1'));
		$this->assertEquals('<Telefon>', $this->_pAddressList->getFieldLabel('Telefon1', true));
	}


	/**
	 *
	 */

	public function testGetFieldType()
	{
		$this->_pAddressList->loadAddresses();
		$this->assertEquals(FieldTypes::FIELD_TYPE_VARCHAR,
			$this->_pAddressList->getFieldType('KdNr'));
		$this->assertEquals(FieldTypes::FIELD_TYPE_MULTISELECT,
			$this->_pAddressList->getFieldType('HerkunftKontakt'));
	}

	/**
	 *
	 */

	public function testGetAddressLink()
	{
		add_option('onoffice-address-detail-view-showInfoUserUrl', true);
		global $wp_filter;
		$this->_pAddressList->loadAddresses();
		$this->_pAddressList->getRows();
		$pDataDetailView = new DataAddressDetailView();
		$pDataDetailViewHandler = $this->getMockBuilder(DataAddressDetailViewHandler::class)
			->disableOriginalConstructor()
			->onlyMethods(['getAddressDetailView'])
			->getMock();
		$pDataDetailViewHandler->method('getAddressDetailView')->willReturn($pDataDetailView);
		$this->_pEnvironment->method('getDataAddressDetailViewHandler')->willReturn($pDataDetailViewHandler);

		$this->set_permalink_structure('/%postname%/');
		$savePostBackup = $wp_filter['save_post'];

		$wp_filter['save_post'] = new \WP_Hook;
		$pWPPost = self::factory()->post->create_and_get([
			'post_author' => 1,
			'post_content' => '[oo_address view="detail"]',
			'post_title' => 'Details',
			'post_type' => 'page',
		]);
		$wp_filter['save_post'] = $savePostBackup;
		$pDataDetailView->setPageId($pWPPost->ID);

		$this->assertEquals('http://example.org/details/13-fred-firestone/', $this->_pAddressList->getAddressLink("13"));
	}

	/**
	 *
	 */

	public function testGetVisibleFilterableFields()
	{
		$this->_pAddressList->loadAddresses();
		$expectedResult = [
			'KdNr' => [
				'type' => 'varchar',
				'value' => 4,
				'label' => 'Kundennummer',
				'default' => null,
				'length' => null,
				'permittedvalues' => Array (),
				'content' => '',
				'module' => 'address',
				'rangefield' => false,
				'additionalTranslations' => Array (),
				'compoundFields' => Array (),
				'labelOnlyValues' => Array (),
				'name' => 'KdNr',
				'tablename' => '',
				'dependencies' => Array ()
			],
			'Vorname' => [
				'type' => 'varchar',
				'value' => null,
				'label' => '',
				'default' => null,
				'length' => null,
				'permittedvalues' => Array (),
				'content' => '',
				'module' => 'address',
				'rangefield' => false,
				'additionalTranslations' => Array (),
				'compoundFields' => Array (),
				'labelOnlyValues' => Array (),
				'name' => 'Vorname',
				'tablename' => '',
				'dependencies' => Array ()
			],
			'Name' => [
				'type' => 'varchar',
				'value' => 'Stefansson',
				'label' => '',
				'default' => null,
				'length' => null,
				'permittedvalues' => Array (),
				'content' => '',
				'module' => 'address',
				'rangefield' => false,
				'additionalTranslations' => Array (),
				'compoundFields' => Array (),
				'labelOnlyValues' => Array (),
				'name' => 'Name',
				'tablename' => '',
				'dependencies' => Array ()
			]
		];

		$this->assertEquals($expectedResult, $this->_pAddressList->getVisibleFilterableFields());
	}

	/**
	 * A field deactivated in onOffice stays configured, but is no longer output
	 */
	public function testGetRowsSkipsFieldInactiveInOnOffice()
	{
		$this->loadAddressesByIdWithField('Telefon1');

		$rows = $this->_pAddressList->getRows();
		$this->assertCount(2, $rows);
		foreach ($rows as $pRow) {
			$this->assertFalse(isset($pRow['Telefon1']));
			$this->assertTrue(isset($pRow['KdNr']));
		}
		$this->assertContains('Telefon1', $this->_pAddressList->getDataViewAddress()->getFields());
	}

	/**
	 * Address detail templates and estate contacts read these, onOffice still delivers the value
	 */
	public function testGetCurrentAddressSkipsFieldInactiveInOnOffice()
	{
		$this->loadAddressesByIdWithField('Telefon1');

		$addresses = $this->_pAddressList->getCurrentAddress();
		$this->assertCount(2, $addresses);
		foreach ($addresses as $address) {
			$this->assertArrayNotHasKey('Telefon1', $address);
			$this->assertArrayHasKey('KdNr', $address);
		}
		$this->assertArrayNotHasKey('Telefon1', $this->_pAddressList->getAddressById(13));
		$this->assertSame(9, $this->_pAddressList->getAddressById(13)['KdNr']);
	}

	/**
	 * Once reactivated in onOffice, the field is output again without new configuration
	 */
	public function testGetRowsOutputsFieldReactivatedInOnOffice()
	{
		$this->_pFieldsCollectionActive->addField(new Field('Telefon1', onOfficeSDK::MODULE_ADDRESS));
		$this->loadAddressesByIdWithField('Telefon1');

		$rows = $this->_pAddressList->getRows();
		$this->assertCount(2, $rows);
		foreach ($rows as $pRow) {
			$this->assertSame('0241 123', $pRow['Telefon1']);
		}
		$this->assertSame(['0241 123', '0241 123'],
			array_column($this->_pAddressList->getCurrentAddress(), 'Telefon1'));
	}

	/**
	 * A filterable field deactivated in onOffice is not offered in the search form
	 */
	public function testGetVisibleFilterableFieldsSkipsFieldInactiveInOnOffice()
	{
		$this->_pAddressList->getDataViewAddress()->setFilterableFields(['KdNr', 'Telefon1', 'Name']);
		$this->_pAddressList->loadAddresses();
		$this->_pAddressList->getVisibleFilterableFields();

		$this->assertSame(['KdNr', 'Name'], $this->_searchedFields);
		$this->assertSame(['KdNr', 'Telefon1', 'Name'],
			$this->_pAddressList->getDataViewAddress()->getFilterableFields());
	}

	/**
	 * @param string $field configured in addition to the default fields
	 */
	private function loadAddressesByIdWithField(string $field)
	{
		$fields = ['Name', 'KdNr', 'Vorname', 'phone', $field];
		$response = $this->getResponseGetRows();
		foreach ($response['data']['records'] as $index => $record) {
			$response['data']['records'][$index]['elements'][$field] = '0241 123';
		}

		$parameters = [
			'recordids' => [13, 37],
			'data' => $fields,
			'outputlanguage' => Language::getDefault(),
			'filter' => [],
			'formatoutput' => true,
		];
		$this->_pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'address', '', $parameters, null, $response);

		$parameters['data'] = array_merge($fields, [
			'contactCategory', 'Zusatz1', 'branch', 'communityOfHeirs', 'communityOfOwners',
			'umbrellaOrganization', 'association', 'institution', 'department', 'homepage_veroeffentlichen',
		]);
		$parameters['formatoutput'] = false;
		$this->_pSDKWrapper->addResponseByParameters
			(onOfficeSDK::ACTION_ID_READ, 'address', '', $parameters, null, $this->getResponseGetRowsRaw());

		$this->_pAddressList->loadAddressesById([13, 37], $fields);
	}


	/**
	 *
	 */
	public function testWithDataListViewAddress()
	{
		$pClosureGetListViewAddress = Closure::bind(function() {
			return $this->_pDataViewAddress;
		}, $this->_pAddressList, AddressList::class);
		$this->assertEquals(new DataListViewAddress(0, 'default'), $pClosureGetListViewAddress());

		$pNewDataListView = new DataListViewAddress(15, 'default');
		$pNewDataListView->setFields(['test1', 'test2', 'test3']);

		$pNewAddressList = $this->_pAddressList->withDataListViewAddress($pNewDataListView);
		$pClosureGetListViewAddressNew = $pClosureGetListViewAddress->bindTo($pNewAddressList, AddressList::class);
		$this->assertEquals($pNewDataListView, $pClosureGetListViewAddressNew());

		$pNewAddressList->loadAddresses();
	}


	/**
	 *
	 * @return string
	 *
	 */

	private function getResponseEstatesOfAddress()
	{
		$responseStr = '
		{
        "actionid": "urn:onoffice-de-ns:smart:2.5:smartml:action:get",
        "resourceid": "",
        "resourcetype": "estate",
        "cacheable": true,
        "identifier": "",
        "data": {
          "meta": {
            "cntabsolute": 2
          },
          "records": [
            {
              "type": "",
              "elements": {
              }
            }
          ]
        },
        "status": {
          "errorcode": 0,
          "message": "OK"
        }
      }';

		return json_decode($responseStr, true);
	}

	/**
	 *
	 * @return string
	 *
	 */

	private function getResponseRelation()
	{
		$responseStr = '
		{
        "actionid": "urn:onoffice-de-ns:smart:2.5:smartml:action:get",
        "resourceid": "",
        "resourcetype": "idsfromrelation",
        "cacheable": true,
        "identifier": "",
        "data": {
          "meta": {
            "cntabsolute": null
          },
          "records": [
            {
              "id": "relatedIds",
              "type": "",
              "elements": {
                "13": [122,133],
                "37": []
              }
            }
          ]
        },
        "status": {
          "errorcode": 0,
          "message": "OK"
        }
      }';

		return json_decode($responseStr, true);
	}

	/**
	 *
	 * @return string
	 *
	 */

	private function getResponseGetRows()
	{
		$responseStr = '
		{
			"actionid": "urn:onoffice-de-ns:smart:2.5:smartml:action:read",
			"resourceid": "",
			"resourcetype": "address",
			"cacheable": true,
			"identifier": "",
			"data": {
				"meta": {
					"cntabsolute": null
				},
				"records": [
					{
						"id": 13,
						"type": "address",
						"elements": {
							"id": 13,
							"Name": "Firestone",
							"KdNr": 9,
							"Vorname": "Fred",
							"phone_business": "01234567890",
							"phone_private": "01122334455"
						}
					},
					{
						"id": 37,
						"type": "address",
						"elements": {
							"id": 37,
							"Name": "Fleißig",
							"KdNr": 12,
							"Vorname": "Heinrich"
						}
					}
				]
			},
			"status": {
				"errorcode": 0,
				"message": "OK"
			}
		}';

		return json_decode($responseStr, true);
	}

	public function testGetAddressParametersEmptyGeoSearchUsesRegularPagination()
	{
		$originalGet = $_GET;
		$_GET['geo_search'] = '';

		try {
			$this->_pEnvironment->getFieldnames()->loadLanguage();
			$getAddressParameters = Closure::bind(function (int $currentPage, bool $formatOutput) {
				return $this->getAddressParameters($currentPage, $formatOutput);
			}, $this->_pAddressList, AddressList::class);

			$params = $getAddressParameters(2, true);

			$this->assertSame(5, $params['listlimit']);
			$this->assertSame(5, $params['listoffset']);
			$this->assertArrayNotHasKey('geo', $params['filter']);
		} finally {
			$_GET = $originalGet;
		}
	}

	public function testGetAddressParametersValidGeoSearchFetchesAllAndKeepsApiOffsetZero()
	{
		$originalGet = $_GET;
		$_GET['geo_search'] = '7.0,51.0';

		try {
			$this->_pEnvironment->getFieldnames()->loadLanguage();
			$getAddressParameters = Closure::bind(function (int $currentPage, bool $formatOutput) {
				return $this->getAddressParameters($currentPage, $formatOutput);
			}, $this->_pAddressList, AddressList::class);

			$params = $getAddressParameters(2, true);

			$this->assertSame(500, $params['listlimit']);
			$this->assertSame(0, $params['listoffset']);
			$this->assertSame('7.0,51.0', $params['filter']['geo'][0]['loc']);
		} finally {
			$_GET = $originalGet;
		}
	}

	private function getResponseGetRowsRaw()
	{
		$responseStr = '
		{
			"actionid": "urn:onoffice-de-ns:smart:2.5:smartml:action:read",
			"resourceid": "",
			"resourcetype": "address",
			"cacheable": true,
			"identifier": "",
			"data": {
				"meta": {
					"cntabsolute": null
				},
				"records": [
					{
						"id": 13,
						"type": "address",
						"elements": {
							"id": 13,
							"contactCategory": "branch",
							"Vorname": "David",
							"Name": "Joe",
							"Zusatz1": "AST Company",
							"branch": "AST1 Office",
							"communityOfHeirs": "AST Community",
							"communityOfOwners": "AST community",
							"umbrellaOrganization": "AST Organization",
							"association": "AST",
							"institution": "AST",
							"department": "Department"
						}
					},
					{
						"id": 37,
						"type": "address",
						"elements": {
							"id": 37,
							"contactCategory": "institution",
							"Vorname": "David",
							"Name": "Joe",
							"Zusatz1": "AST Company",
							"branch": "AST1 Office",
							"communityOfHeirs": "AST Community",
							"communityOfOwners": "AST community",
							"umbrellaOrganization": "AST Organization",
							"association": "AST",
							"institution": "AST",
							"department": "Department"
						}
					}
				]
			},
			"status": {
				"errorcode": 0,
				"message": "OK"
			}
		}';

		return json_decode($responseStr, true);
	}
}
