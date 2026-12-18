<?php

/**
 *
 *    Copyright (C) 2018 onOffice GmbH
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
use onOffice\WPlugin\Vendor\DI\ContainerBuilder;
use onOffice\WPlugin\Vendor\DI\DependencyException;
use onOffice\WPlugin\Vendor\DI\NotFoundException;
use onOffice\SDK\onOfficeSDK;
use onOffice\WPlugin\Controller\InputVariableReaderConfig;
use onOffice\WPlugin\Controller\InputVariableReaderConfigTest;
use onOffice\WPlugin\AddressList;
use onOffice\WPlugin\DataFormConfiguration\DataFormConfigurationOwner;
use onOffice\WPlugin\DataView\DataAddressDetailView;
use onOffice\WPlugin\DataView\DataAddressDetailViewHandler;
use onOffice\WPlugin\Factory\AddressListFactory;
use onOffice\WPlugin\Field\Collection\FieldsCollectionBuilderShort;
use onOffice\WPlugin\Form;
use onOffice\WPlugin\Form\FormPostConfigurationTest;
use onOffice\WPlugin\Form\FormPostOwnerConfiguration;
use onOffice\WPlugin\Form\FormPostOwnerConfigurationTest;
use onOffice\WPlugin\FormData;
use onOffice\WPlugin\FormPost;
use onOffice\WPlugin\FormPostOwner;
use onOffice\WPlugin\SDKWrapper;
use onOffice\WPlugin\Types\Field;
use onOffice\WPlugin\Types\FieldsCollection;
use onOffice\WPlugin\Types\FieldTypes;
use onOffice\WPlugin\Utility\Logger;
use onOffice\WPlugin\Utility\ThemeSupport;
use onOffice\tests\Mocks\EstateSupervisorLookupMocker;
use WP_UnitTestCase;
use function onOffice\WPlugin\Vendor\DI\autowire;
use function json_decode;

/**
 *
 */

class TestClassFormPostOwner
	extends WP_UnitTestCase
{
	use EstateSupervisorLookupMocker;

	/** @var FormPostOwner */
	private $_pFormPostOwner = null;

	/** @var SDKWrapperMocker */
	private $_pSDKWrapperMocker = null;

	/** @var FieldsCollectionBuilderShort */
	private $_pFieldsCollectionBuilderShort = null;

	/** @var Container */
	private $_pContainer = null;

	/**
	 *
	 * @before
	 *
	 */

	public function prepare()
	{
		$this->_pSDKWrapperMocker = new SDKWrapperMocker();
		$this->prepareSDKWrapperForFieldsAddressEstate();

		$this->_pFieldsCollectionBuilderShort = $this->getMockBuilder(FieldsCollectionBuilderShort::class)
			->onlyMethods(['addFieldsAddressEstate', 'addFieldsSearchCriteria', 'addFieldsFormFrontend', 'addFieldsAddressEstateWithRegionValues'])
			->setConstructorArgs([new Container])
			->getMock();

		$this->_pFieldsCollectionBuilderShort->method('addFieldsSearchCriteria')
			->with($this->anything())
			->will($this->returnCallback(function(FieldsCollection $pFieldsCollection): FieldsCollectionBuilderShort {

				$pField1 = new Field('asd', onOfficeSDK::MODULE_SEARCHCRITERIA);
				$pField1->setType(FieldTypes::FIELD_TYPE_MULTISELECT);
				$pFieldsCollection->addField($pField1);

				return $this->_pFieldsCollectionBuilderShort;
			}));

		$this->_pFieldsCollectionBuilderShort->method('addFieldsAddressEstate')
			->with($this->anything())
			->will($this->returnCallback(function(FieldsCollection $pFieldsCollection): FieldsCollectionBuilderShort {
				$pFieldVorname = new Field('Vorname', onOfficeSDK::MODULE_ADDRESS);
				$pFieldVorname->setType(FieldTypes::FIELD_TYPE_VARCHAR);
				$pFieldsCollection->addField($pFieldVorname);

				$pFieldName = new Field('Name', onOfficeSDK::MODULE_ADDRESS);
				$pFieldName->setType(FieldTypes::FIELD_TYPE_VARCHAR);
				$pFieldsCollection->addField($pFieldName);

				$pFieldArtDaten = new Field('ArtDaten', onOfficeSDK::MODULE_ADDRESS);
				$pFieldArtDaten->setPermittedvalues(['Eigentümer' => 'Eigentümer', 'asd' => 'asd']);
				$pFieldArtDaten->setType(FieldTypes::FIELD_TYPE_MULTISELECT);
				$pFieldsCollection->addField($pFieldArtDaten);

				$pFieldTel1 = new Field('Telefon1', onOfficeSDK::MODULE_ADDRESS);
				$pFieldTel1->setType(FieldTypes::FIELD_TYPE_VARCHAR);
				$pFieldsCollection->addField($pFieldTel1);

				$FieldObjektart = new Field('objektart', onOfficeSDK::MODULE_ESTATE);
				$FieldObjektart->setPermittedvalues(['haus' => 'Haus', 'wohnung' => 'Wohnung']);
				$FieldObjektart->setType(FieldTypes::FIELD_TYPE_SINGLESELECT);
				$FieldObjektart->setLabel('Objektart');
				$pFieldsCollection->addField($FieldObjektart);

				$FieldObjekttyp = new Field('objekttyp', onOfficeSDK::MODULE_ESTATE);
				$FieldObjekttyp->setPermittedvalues(['stadthaus' => 'Stadthaus', 'reihenhaus' => 'Reihenhaus']);
				$FieldObjekttyp->setType(FieldTypes::FIELD_TYPE_SINGLESELECT);
				$FieldObjekttyp->setLabel('Objekttyp');
				$pFieldsCollection->addField($FieldObjekttyp);

				$pFieldEnergieausweistyp = new Field('energieausweistyp', onOfficeSDK::MODULE_ESTATE);
				$pFieldEnergieausweistyp->setType(FieldTypes::FIELD_TYPE_SINGLESELECT);
				$pFieldEnergieausweistyp->setLabel('Energieausweistyp');
				$pFieldEnergieausweistyp->setPermittedvalues(['Bedarfsausweis' => 'Bedarfsausweis']);
				$pFieldEnergieausweistyp->setLabel('Energieausweistyp');
				$pFieldsCollection->addField($pFieldEnergieausweistyp);

				$pFieldWohnfl = new Field('wohnflaeche', onOfficeSDK::MODULE_ESTATE);
				$pFieldWohnfl->setType(FieldTypes::FIELD_TYPE_FLOAT);
				$pFieldWohnfl->setLabel('Wohnflaeche');
				$pFieldsCollection->addField($pFieldWohnfl);

				$pFieldKabelSatTv = new Field('kabel_sat_tv', onOfficeSDK::MODULE_ESTATE);
				$pFieldKabelSatTv->setType(FieldTypes::FIELD_TYPE_BOOLEAN);
				$pFieldKabelSatTv->setLabel('Kabel_sat_tv');
				$pFieldsCollection->addField($pFieldKabelSatTv);

				$pFieldGDPRCheckBox = new Field('gdprcheckbox', onOfficeSDK::MODULE_ADDRESS);
				$pFieldGDPRCheckBox->setType(FieldTypes::FIELD_TYPE_BOOLEAN);
				$pFieldsCollection->addField($pFieldGDPRCheckBox);

				$pFieldBad = new Field('bad', onOfficeSDK::MODULE_ESTATE);
				$pFieldBad->setType(FieldTypes::FIELD_TYPE_MULTISELECT);
				$pFieldBad->setLabel('Bad');
				$pFieldsCollection->addField($pFieldBad);

				return $this->_pFieldsCollectionBuilderShort;
			}));

		$this->_pFieldsCollectionBuilderShort->method('addFieldsFormFrontend')
				->with($this->anything())
				->will($this->returnCallback(function(FieldsCollection $pFieldsCollection): FieldsCollectionBuilderShort {
			$pField1 = new Field('message', '');
			$pField1->setType(FieldTypes::FIELD_TYPE_VARCHAR);
			$pFieldsCollection->addField($pField1);

			return $this->_pFieldsCollectionBuilderShort;
		}));


		$pContainerBuilder = new ContainerBuilder();
		$pContainerBuilder->addDefinitions(ONOFFICE_DI_CONFIG_PATH);
		$this->_pContainer = $pContainerBuilder->build();
		$this->_pContainer->set(SDKWrapper::class, $this->_pSDKWrapperMocker);
		$this->_pContainer->set(FieldsCollectionBuilderShort::class, $this->_pFieldsCollectionBuilderShort);
		$this->_pContainer->set(Logger::class, $this->getMockBuilder(Logger::class)->getMock());
		$this->_pContainer->set(FormPostOwnerConfiguration::class, autowire(FormPostOwnerConfigurationTest::class));
		$this->_pContainer->set(InputVariableReaderConfig::class, autowire(InputVariableReaderConfigTest::class));
		$this->_pContainer->set(Form\FormPostConfiguration::class, autowire(FormPostConfigurationTest::class));

		$this->configureEstateListInputVariableReaderConfig();

		$this->_pFormPostOwner = $this->_pContainer->get(FormPostOwner::class);
	}

	/**
	 *
	 * @throws DependencyException
	 * @throws NotFoundException
	 */

	private function configureEstateListInputVariableReaderConfig()
	{
		$moduleEstate = onOfficeSDK::MODULE_ESTATE;

		/** @var InputVariableReaderConfigTest $pEstateListInputVariableReaderConfig */
		$pEstateListInputVariableReaderConfig =
			$this->_pContainer->get(InputVariableReaderConfigTest::class);
		$pEstateListInputVariableReaderConfig->setValue('objektart', 'haus');
		$pEstateListInputVariableReaderConfig->setValue('objekttyp', 'stadthaus');
		$pEstateListInputVariableReaderConfig->setValue('energieausweistyp', 'Bedarfsausweis');
		$pEstateListInputVariableReaderConfig->setValue('wohnflaeche', '800');
		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'y');
		$pEstateListInputVariableReaderConfig->setValueArray('bad', ['Bidet', 'Urinal', 'Bathtub']);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('objektart', $moduleEstate, FieldTypes::FIELD_TYPE_VARCHAR);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('objekttyp', $moduleEstate, FieldTypes::FIELD_TYPE_VARCHAR);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('energieausweistyp', $moduleEstate, FieldTypes::FIELD_TYPE_SINGLESELECT);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('wohnflaeche', $moduleEstate, FieldTypes::FIELD_TYPE_INTEGER);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kabel_sat_tv', $moduleEstate, FieldTypes::FIELD_TYPE_BOOLEAN);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('bad', $moduleEstate, FieldTypes::FIELD_TYPE_MULTISELECT);
	}


	/**
	 *
	 */

	public function testInitialCheckSuccess()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareMockerForAddressCreationSuccess();
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForFindAddressIdByEmailNoMatch('test@my-onoffice.com');
		$this->prepareMockerForContactSuccess();
		$pDataFormConfiguration = $this->getDataFormConfiguration();

		$this->_pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $this->_pFormPostOwner->getFormDataInstance('test', 5);
		$this->assertInstanceOf(FormData::class, $pFormData);
		$this->assertTrue($pFormData->getFormSent());

		$estateData = [
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => true,
		];

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
		$this->assertEquals($estateData, $this->_pFormPostOwner->getEstateData());
	}


	/**
	 *
	 */

	public function testInitialCheckMissingFields()
	{
		$_POST = [
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$this->_pFormPostOwner->initialCheck($pDataFormConfiguration, 3);

		$pFormData = $this->_pFormPostOwner->getFormDataInstance('test', 3);
		$this->assertInstanceOf(FormData::class, $pFormData);
		$this->assertTrue($pFormData->getFormSent());
		$this->assertEquals(FormPost::MESSAGE_REQUIRED_FIELDS_MISSING, $pFormData->getStatus());
	}


	/**
	 *
	 * No relation should be created if the address wasn't created but the estate was
	 *
	 */

	public function testInitialCheckUnsuccessfulAddressCreation()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareMockerForAddressCreationNoSuccess();
		$this->prepareMockerForEstateCreationSuccess();
		$this->_pContainer->get(Logger::class)->expects($this->once())->method('logError');

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$this->_pFormPostOwner->initialCheck($pDataFormConfiguration, 3);

		$pFormData = $this->_pFormPostOwner->getFormDataInstance('test', 3);
		$this->assertInstanceOf(FormData::class, $pFormData);
		$this->assertTrue($pFormData->getFormSent());
		$this->assertEquals(FormPost::MESSAGE_ERROR, $pFormData->getStatus());
	}


	/**
	 *
	 * No relation should be created if the address wasn't created but the estate was
	 *
	 */

	public function testInitialCheckUnsuccessfulEstateCreation()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareMockerForAddressCreationSuccess();
		$this->prepareMockerForEstateCreationNoSuccess();
		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$this->_pFormPostOwner->initialCheck($pDataFormConfiguration, 3);

		$pFormData = $this->_pFormPostOwner->getFormDataInstance('test', 3);
		$this->assertInstanceOf(FormData::class, $pFormData);
		$this->assertTrue($pFormData->getFormSent());
		$this->assertEquals(FormPost::MESSAGE_ERROR, $pFormData->getStatus());
	}

	/**
	 *
	 */
	public function testCreateTask()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];
		$this->prepareMockerForAddressCreationSuccess();
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForFindAddressIdByEmailNoMatch('test@my-onoffice.com');
		$this->prepareSDKWrapperForCreateTask();
		$this->prepareMockerForContactSuccess();
		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setCreateOwner(true);
		$pDataFormConfiguration->setEnableCreateTask(true);
		$pDataFormConfiguration->setTaskResponsibility('Tobias');
		$pDataFormConfiguration->setTaskProcessor('Tobias');
		$pDataFormConfiguration->setTaskPriority(3);
		$pDataFormConfiguration->setTaskType(1);
		$pDataFormConfiguration->setTaskSubject('Task subject');
		$pDataFormConfiguration->setTaskDescription('Task description');
		$pDataFormConfiguration->setTaskStatus(1);
		$this->_pFormPostOwner->initialCheck($pDataFormConfiguration, 2);

		$pFormData = $this->_pFormPostOwner->getFormDataInstance('test', 2);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
	}


	/**
	 *
	 */

	private function prepareSDKWrapperForFieldsAddressEstate()
	{
		$fieldParameters = [
			'labels' => true,
			'showContent' => true,
			'showTable' => true,
			'language' => 'ENG',
			'modules' => ['address', 'estate'],
		];

		$responseGetFields = json_decode
			(file_get_contents(__DIR__.'/resources/ApiResponseGetFields.json'), true);
		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_GET, 'fields', '',
			$fieldParameters, null, $responseGetFields);
	}


	/**
	 *
	 */

	private function prepareMockerForAddressCreationSuccess()
	{
		$parameters = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => ['Eigentümer'],
			'phone' => '0815 234567890',
			'checkDuplicate' => false,
			'DSGVOStatus' => "speicherungzugestimmt"
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => [
					'cntabsolute' => null,
				],
				'records' => [
					0 => [
						'id' => 281,
						'type' => 'address',
						'elements' => [],
					],
				],
			],
			'status' => [
				'errorcode' => 0,
				'message' => 'OK',
			],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'address',
			'', $parameters, null, $response);
	}


	/**
	 *
	 */

	private function prepareMockerForAddressCreationNoSuccess()
	{
		$parameters = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => ['Eigentümer'],
			'phone' => '0815 234567890',
			'checkDuplicate' => false,
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => [
					'cntabsolute' => null,
				],
				'records' => [],
			],
			'status' => [
				'errorcode' => 500,
				'message' => 'Error',
			],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'address',
			'', $parameters, null, $response);
	}


	/**
	 *
	 */

	private function prepareMockerForEstateCreationSuccess()
	{
		$parameters = [
			'data' => [
				'objektart' => 'haus',
				'objekttyp' => 'stadthaus',
				'energieausweistyp' => 'Bedarfsausweis',
				'wohnflaeche' => 800.0,
				'kabel_sat_tv' => true,
			],
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'estate',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => [
					'cntabsolute' => null,
				],
				'records' => [
					0 => [
						'id' => 5590,
						'type' => 'estate',
						'elements' => [],
					],
				],
			],
			'status' => [
				'errorcode' => 0,
				'message' => 'OK',
			],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'estate',
			'', $parameters, null, $response);
	}


	/**
	 *
	 */

	private function prepareMockerForEstateCreationNoSuccess()
	{
		$parameters = [
			'data' => [
				'objektart' => 'haus',
				'objekttyp' => 'stadthaus',
				'energieausweistyp' => 'Bedarfsausweis',
				'wohnflaeche' => 800.0,
				'kabel_sat_tv' => true,
			],
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'estate',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => [
					'cntabsolute' => null,
				],
				'records' => [],
			],
			'status' => [
				'errorcode' => 500,
				'message' => 'Error',
			],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'estate',
			'', $parameters, null, $response);
	}


	/**
	 *
	 */

	private function prepareMockerForRelationSuccess()
	{
		$parameters = [
			'relationtype' => 'urn:onoffice-de-ns:smart:2.5:relationTypes:estate:address:owner',
			'parentid' => 5590,
			'childid' => 281,
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'relation',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => [
					'cntabsolute' => null,
				],
				'records' => [],
			],
			'status' => [
				'errorcode' => 0,
				'message' => 'OK',
			],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'relation',
			'', $parameters, null, $response);
	}


	/**
	 * Mocks the address lookup FormPostOwner::assignEstateContactBroker() performs to find the
	 * address behind the resolved recipient email, returning no match - i.e. the recipient
	 * isn't tied to a known address, so no contact-broker relation gets created.
	 *
	 * @param string $email
	 */

	private function prepareMockerForFindAddressIdByEmailNoMatch(string $email)
	{
		$parameters = [
			'data' => ['Id'],
			'filter' => [
				'defaultemail' => [['op' => '=', 'val' => $email]],
			],
			'listlimit' => 1,
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:read',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => [
					'cntabsolute' => null,
				],
				'records' => [],
			],
			'status' => [
				'errorcode' => 0,
				'message' => 'OK',
			],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_READ,
			'address', '', $parameters, null, $response);
	}


	/**
	 *
	 */

	private function prepareMockerForContactSuccess(string $recipient = 'test@my-onoffice.com')
	{
		$parameters = [
			'addressdata' => [
				'Vorname' => 'John',
				'Name' => 'Doe',
				'ArtDaten' => ['Eigentümer'],
				'Telefon1' => '0815 234567890',
				'DSGVOStatus' => "speicherungzugestimmt"
			],
			'estateid' => 5590,
			'message' => 'Hello! I am interested in selling my property!',
			'subject' => 'Message from the owner form of your website'.' '.FormPostOwner::PORTALFILTER_IDENTIFIER,
			'referrer' => '/test/page/1',
			'formtype' => 'owner',
			'estatedata' => ['objektart','objekttyp','energieausweistyp','wohnflaeche','kabel_sat_tv'],
			'recipient' => $recipient
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:do',
			'resourceid' => '',
			'resourcetype' => 'contactaddress',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => [
					'cntabsolute' => null,
				],
				'records' => [
					0 => [
						'id' => 0,
						'type' => '',
						'elements' => [
							'success' => 'success',
						],
					],
				],
			],
			'status' => [
				'errorcode' => 0,
				'message' => 'OK',
			],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_DO,
			'contactaddress', '', $parameters, null, $response);
	}


	/**
	 *
	 * @return DataFormConfigurationOwner
	 *
	 */

	public function testInitialCheckAssignsBrokerAsSupervisor()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareOnOfficeTheme();
		$this->prepareBrokerDetailPage(4711, 'advisor@my-onoffice.com');
		$this->prepareMockerForLinkedUser(4711, 3, 'advisorUser');
		$this->prepareMockerForAddressCreationSuccessWithSupervisor('advisorUser');
		$this->prepareMockerForAddressSupervisorRelationSuccess(281, '3');
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForEstateSupervisorSuccess(5590, '3');
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForContactBrokerRelationSuccess(4711);
		$this->prepareMockerForContactBrokerAddressIds([4711]);
		$this->prepareMockerForContactSuccess('advisor@my-onoffice.com');

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setUseBrokerRecipient(true);
		$pDataFormConfiguration->setAssignBrokerAsSupervisor(true);

		// rebuilt so the AddressListFactory mock set above is injected
		$pFormPostOwner = $this->_pContainer->make(FormPostOwner::class);
		$pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());

		// both officer relations take the user id, the address field 'Benutzer' the user name
		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_USER_OFFICER, $requests,
			'the advisor must be set as supervisor of the created estate');
		$this->assertStringContainsString('"Benutzer":"advisorUser"', $requests,
			'the advisor must be set as supervisor of the created address');
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER, $requests,
			'the advisor must also be related to the address, which is what reaches an address '
				. 'that was matched as a duplicate');
		// the supervisor is related after the estate exists, never as part of its creation
		$estateCreateRequests = array_values(array_filter($this->_pSDKWrapperMocker->getRequestArray(),
			function (string $request): bool {
				return strpos($request, onOfficeSDK::ACTION_ID_CREATE) !== false &&
					strpos($request, '"estate"') !== false;
			}));
		$this->assertCount(1, $estateCreateRequests);
		$this->assertStringNotContainsString('benutzer', $estateCreateRequests[0],
			'the estate must be created without the supervisor field');
	}


	/**
	 * Accounts that don't maintain the linked address record fall back to matching the advisor's
	 * email - the address detail page's email against the onOffice user's.
	 */

	public function testInitialCheckFallsBackToEmailWhenNoUserIsLinked()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareOnOfficeTheme();
		$this->prepareBrokerDetailPage(4711, 'advisor@my-onoffice.com');
		$this->prepareMockerForUnlinkedAddress(4711);
		$this->prepareMockerForUserByEmail('advisor@my-onoffice.com', 'advisorUser', 3);
		$this->prepareMockerForAddressCreationSuccessWithSupervisor('advisorUser');
		$this->prepareMockerForAddressSupervisorRelationSuccess(281, '3');
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForEstateSupervisorSuccess(5590, '3');
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForContactBrokerRelationSuccess(4711);
		$this->prepareMockerForContactBrokerAddressIds([4711]);
		$this->prepareMockerForContactSuccess('advisor@my-onoffice.com');

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setUseBrokerRecipient(true);
		$pDataFormConfiguration->setAssignBrokerAsSupervisor(true);

		$pFormPostOwner = $this->_pContainer->make(FormPostOwner::class);
		$pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());

		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringContainsString('"adrId:adressen.ID"', $requests,
			'the linked address record must be asked for first');
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_USER_OFFICER, $requests,
			'the advisor found by email must still become supervisor of the estate');
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER, $requests,
			'the advisor found by email must still become supervisor of the address');
		$this->assertStringContainsString('"Benutzer":"advisorUser"', $requests,
			'the address supervisor field must be written as well');
	}


	/**
	 * The advisor's address does have an email here, so the fallback would be allowed to run -
	 * but the linked user already answered, so a user whose account email differs from the
	 * address' one is still the one that gets set. The user list is deliberately not mocked: if
	 * the email were consulted at all, the unmocked request would fail this test.
	 */

	public function testInitialCheckPrefersLinkedUserOverDivergingEmail()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareOnOfficeTheme();
		$this->prepareBrokerDetailPage(4711, 'office@my-onoffice.com');
		$this->prepareMockerForLinkedUser(4711, 3, 'advisorUser');
		$this->prepareMockerForAddressCreationSuccessWithSupervisor('advisorUser');
		$this->prepareMockerForAddressSupervisorRelationSuccess(281, '3');
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForEstateSupervisorSuccess(5590, '3');
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForContactBrokerRelationSuccess(4711);
		$this->prepareMockerForContactBrokerAddressIds([4711]);
		$this->prepareMockerForContactSuccess('office@my-onoffice.com');

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setUseBrokerRecipient(true);
		$pDataFormConfiguration->setAssignBrokerAsSupervisor(true);

		$pFormPostOwner = $this->_pContainer->make(FormPostOwner::class);
		$pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());

		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringNotContainsString('"email"', $requests,
			'the email must not be consulted once the linked user answered');
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_USER_OFFICER, $requests,
			'the linked user must become supervisor of the estate');
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER, $requests,
			'the linked user must become supervisor of the address');
	}


	/**
	 * The linked user record answers on its own, so the advisor's address doesn't need an email.
	 * The lead then goes to the recipient configured in the backend, but the supervisor is still
	 * the user linked to the address the form sits on.
	 */

	public function testInitialCheckAssignsLinkedSupervisorWithoutBrokerEmail()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareOnOfficeTheme();
		$this->prepareBrokerDetailPage(4711);
		$this->prepareMockerForLinkedUser(4711, 3, 'advisorUser');
		$this->prepareMockerForAddressCreationSuccessWithSupervisor('advisorUser');
		$this->prepareMockerForAddressSupervisorRelationSuccess(281, '3');
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForEstateSupervisorSuccess(5590, '3');
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForFindAddressIdByEmailNoMatch('test@my-onoffice.com');
		$this->prepareMockerForContactSuccess();

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setUseBrokerRecipient(true);
		$pDataFormConfiguration->setAssignBrokerAsSupervisor(true);

		$pFormPostOwner = $this->_pContainer->make(FormPostOwner::class);
		$pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());

		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_USER_OFFICER, $requests,
			'the linked user must become supervisor of the estate without any email');
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER, $requests,
			'the linked user must become supervisor of the address without any email');
		$this->assertStringNotContainsString('"email"', $requests,
			'the email fallback must not run once the linked user answered');
	}


	/**
	 * Without an email on the advisor's address, $recipient is the address configured in the
	 * backend - matching that against the users would pick a supervisor that has nothing to do
	 * with the page the form sits on, so the fallback has to stay out of it.
	 */

	public function testInitialCheckWithoutBrokerEmailDoesNotMatchTheBackendRecipient()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareOnOfficeTheme();
		$this->prepareBrokerDetailPage(4711);
		$this->prepareMockerForUnlinkedAddress(4711);
		$this->prepareMockerForAddressCreationSuccess();
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForFindAddressIdByEmailNoMatch('test@my-onoffice.com');
		$this->prepareMockerForContactSuccess();

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setUseBrokerRecipient(true);
		$pDataFormConfiguration->setAssignBrokerAsSupervisor(true);

		$pFormPostOwner = $this->_pContainer->make(FormPostOwner::class);
		$pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());

		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringContainsString('"adrId:adressen.ID"', $requests, 'the linked user must be asked for');
		$this->assertStringNotContainsString('"email"', $requests,
			'the backend recipient may not be matched against the onOffice users');
		$this->assertStringNotContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_USER_OFFICER,
			$requests, 'no estate supervisor may be set');
		$this->assertStringNotContainsString(onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER,
			$requests, 'no address supervisor may be set');
	}


	/**
	 * The third and last step of the resolution: neither a linked address record nor a matching
	 * email. Then no supervisor is written at all and onOffice assigns it itself - the form must
	 * go through unchanged.
	 */

	public function testInitialCheckWithoutAnyMatchAssignsNoSupervisor()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareOnOfficeTheme();
		$this->prepareBrokerDetailPage(4711, 'advisor@my-onoffice.com');
		$this->prepareMockerForUnlinkedAddress(4711);
		// no user carries the advisor's email either, so step two comes up empty as well
		$this->prepareMockerForUnknownEmail('advisor@my-onoffice.com');
		$this->prepareMockerForAddressCreationSuccess();
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForContactBrokerRelationSuccess(4711);
		$this->prepareMockerForContactBrokerAddressIds([4711]);
		$this->prepareMockerForContactSuccess('advisor@my-onoffice.com');

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setUseBrokerRecipient(true);
		$pDataFormConfiguration->setAssignBrokerAsSupervisor(true);

		$pFormPostOwner = $this->_pContainer->make(FormPostOwner::class);
		$pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());

		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringContainsString('"adrId:adressen.ID"', $requests, 'both steps must have been tried');
		$this->assertStringNotContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_USER_OFFICER,
			$requests, 'no estate supervisor may be set when nothing resolved');
		$this->assertStringNotContainsString(onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER,
			$requests, 'no address supervisor may be set when nothing resolved');
		$this->assertStringNotContainsString('Benutzer', $requests,
			'the address supervisor field may not be written either');
	}


	/**
	 * The switch-off condition of the whole feature: without an address detail page behind the
	 * recipient, $recipient is just the address configured in the backend and must not be turned
	 * into a supervisor. Nothing else about the form may change.
	 */

	public function testInitialCheckWithoutBrokerDetailPageAssignsNoSupervisor()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		// no prepareBrokerDetailPage() on purpose - the form is not on an advisor detail page
		$this->prepareOnOfficeTheme();
		$this->prepareMockerForAddressCreationSuccess();
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForFindAddressIdByEmailNoMatch('test@my-onoffice.com');
		$this->prepareMockerForContactSuccess();

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setUseBrokerRecipient(true);
		$pDataFormConfiguration->setAssignBrokerAsSupervisor(true);

		$pFormPostOwner = $this->_pContainer->make(FormPostOwner::class);
		$pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());

		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringNotContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_USER_OFFICER,
			$requests, 'no estate supervisor may be set when there is no advisor');
		$this->assertStringNotContainsString(onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER,
			$requests, 'no address supervisor may be set when there is no advisor');
		$this->assertStringNotContainsString('Benutzer', $requests,
			'the address supervisor field may not be written either');
	}


	/**
	 * The counterpart of TestClassFormAddressCreator::
	 * testCreateOrCompleteAddressSurvivesFailingSupervisorRelation for the estate side: a
	 * supervisor that cannot be assigned must not stop the estate, the address or the email.
	 */

	public function testInitialCheckSurvivesFailingEstateSupervisor()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareOnOfficeTheme();
		$this->prepareBrokerDetailPage(4711, 'advisor@my-onoffice.com');
		$this->prepareMockerForLinkedUser(4711, 3, 'advisorUser');
		$this->prepareMockerForAddressCreationSuccessWithSupervisor('advisorUser');
		$this->prepareMockerForAddressSupervisorRelationSuccess(281, '3');
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForEstateSupervisorFailure(5590, '3');
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForContactBrokerRelationSuccess(4711);
		$this->prepareMockerForContactBrokerAddressIds([4711]);
		$this->prepareMockerForContactSuccess('advisor@my-onoffice.com');

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setUseBrokerRecipient(true);
		$pDataFormConfiguration->setAssignBrokerAsSupervisor(true);

		$pFormPostOwner = $this->_pContainer->make(FormPostOwner::class);
		$pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
		$this->assertStringContainsString('contactaddress',
			implode("\n", $this->_pSDKWrapperMocker->getRequestArray()),
			'the email must still be sent when the supervisor could not be assigned');
	}


	/**
	 *
	 */

	public function testInitialCheckOnEstatePageWithoutUserReadRight()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$GLOBALS['wp_query']->query_vars['estate_id'] = 1337;
		$this->mockEstateSupervisorLookupWithoutUserReadRight($this->_pSDKWrapperMocker, 1337, 3, 'estateUser');
		$this->prepareMockerForAddressCreationSuccessWithSupervisor('estateUser');
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForFindAddressIdByEmailNoMatch('test@my-onoffice.com');
		$this->prepareMockerForContactSuccess();

		$this->_pFormPostOwner->initialCheck($this->getDataFormConfiguration(), 5);
		$pFormData = $this->_pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringContainsString('"Benutzer":"estateUser"', $requests);
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_ADDRESS_OWNER, $requests);
		$this->assertStringContainsString('contactaddress', $requests);
		$this->assertFalse($this->hasUserResourceRequest($this->_pSDKWrapperMocker));
	}


	/**
	 * Without the right to read the 'user' resource the advisor's email is matched in the 'users' list.
	 */

	public function testInitialCheckWithAdvisorOptionWithoutUserReadRight()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];

		$this->prepareOnOfficeTheme();
		$this->prepareBrokerDetailPage(4711, 'advisor@my-onoffice.com');
		$this->addReadUserByAddressIdResponseToMocker(4711, $this->getMissingUserReadRightResponse());
		$this->addReadUserResponseToMocker(['email' => [['op' => '=', 'val' => 'advisor@my-onoffice.com']]],
			$this->getMissingUserReadRightResponse());
		$this->mockUsersList($this->_pSDKWrapperMocker, 3, 'advisorUser', 'advisor@my-onoffice.com');
		$this->prepareMockerForAddressCreationSuccessWithSupervisor('advisorUser');
		$this->prepareMockerForAddressSupervisorRelationSuccess(281, '3');
		$this->prepareMockerForEstateCreationSuccess();
		$this->prepareMockerForEstateSupervisorSuccess(5590, '3');
		$this->prepareMockerForRelationSuccess();
		$this->prepareMockerForContactBrokerRelationSuccess(4711);
		$this->prepareMockerForContactBrokerAddressIds([4711]);
		$this->prepareMockerForContactSuccess('advisor@my-onoffice.com');

		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$pDataFormConfiguration->setUseBrokerRecipient(true);
		$pDataFormConfiguration->setAssignBrokerAsSupervisor(true);

		$pFormPostOwner = $this->_pContainer->make(FormPostOwner::class);
		$pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $pFormPostOwner->getFormDataInstance('test', 5);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_ADDRESS_OWNER, $requests,
			'address and estate must still be created and related');
		$this->assertStringContainsString('contactaddress', $requests,
			'the email must still be sent');
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ESTATE_USER_OFFICER, $requests,
			'the advisor must be set as supervisor of the created estate');
		$this->assertStringContainsString(onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER, $requests,
			'the advisor must be set as supervisor of the created address');
	}


	/**
	 * Pretends one of the onOffice parent themes is active. The theme isn't installed in the test
	 * environment, and WP_Theme falls back to the stylesheet as its template for a theme it
	 * cannot read - which is exactly what ThemeSupport compares against.
	 */

	private function prepareOnOfficeTheme()
	{
		$theme = function(): string {
			return ThemeSupport::SUPPORTED_THEMES[0];
		};
		add_filter('stylesheet', $theme);
		add_filter('template', $theme);
	}


	/**
	 * The advisor is only identifiable because the form sits on their address detail page, so
	 * that page has to exist (option) and be the one requested (query var).
	 *
	 * @param int $addressId
	 * @param string $email empty for an advisor address without an email
	 */

	private function prepareBrokerDetailPage(int $addressId, string $email = '')
	{
		$pDataAddressDetailView = new DataAddressDetailView();
		$pDataAddressDetailView->setPageId(13);
		update_option(DataAddressDetailViewHandler::DEFAULT_ADDRESS_VIEW_OPTION_KEY,
			$pDataAddressDetailView);

		$GLOBALS['wp_query']->query_vars['address_id'] = $addressId;

		$pAddressList = $this->getMockBuilder(AddressList::class)
			->disableOriginalConstructor()
			->onlyMethods(['loadAddressesById', 'getAddressById'])
			->getMock();
		// an empty email means the advisor's address carries none - the detail page is still the
		// one the form sits on, only the lead goes to the recipient configured in the backend
		$pAddressList->method('getAddressById')->willReturn($email === '' ? [] : ['Email' => $email]);

		$pAddressListFactory = $this->getMockBuilder(AddressListFactory::class)
			->disableOriginalConstructor()
			->onlyMethods(['createAddressDetail'])
			->getMock();
		$pAddressListFactory->method('createAddressDetail')->willReturn($pAddressList);

		$this->_pContainer->set(AddressListFactory::class, $pAddressListFactory);
	}


	/**
	 * The user whose account carries the address record - the primary supervisor lookup.
	 *
	 * @param int $addressId
	 * @param int $userId
	 * @param string $userName
	 */

	private function prepareMockerForLinkedUser(int $addressId, int $userId, string $userName)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:read',
			'resourceid' => '',
			'resourcetype' => 'user',
			'cacheable' => true,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [
					['id' => $userId, 'type' => 'user', 'elements' =>
						['Nr' => $userId, 'Name' => $userName]],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->addReadUserByAddressIdResponseToMocker($addressId, $response);
	}


	/**
	 * No user has this address record linked to their account.
	 *
	 * @param int $addressId
	 */

	private function prepareMockerForUnlinkedAddress(int $addressId)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:read',
			'resourceid' => '',
			'resourcetype' => 'user',
			'cacheable' => true,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->addReadUserByAddressIdResponseToMocker($addressId, $response);
	}


	/**
	 * @param int $addressId
	 * @param array $response
	 */

	private function addReadUserByAddressIdResponseToMocker(int $addressId, array $response)
	{
		$this->addReadUserResponseToMocker(
			['adrId:adressen.ID' => [['op' => '=', 'val' => $addressId]]], $response);
	}


	/**
	 * @param array $filter
	 * @param array $response
	 */

	private function addReadUserResponseToMocker(array $filter, array $response)
	{
		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_READ, 'user', '', [
			'data' => ['Nr', 'Name'],
			'filter' => $filter,
			'listlimit' => 1,
		], null, $response);
	}


	/**
	 * The user found by the email of the advisor's address - step two of the resolution.
	 *
	 * @param string $email
	 * @param string $userName
	 * @param int $userId
	 */

	private function prepareMockerForUserByEmail(string $email, string $userName, int $userId)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:read',
			'resourceid' => '',
			'resourcetype' => 'user',
			'cacheable' => true,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [
					['id' => $userId, 'type' => 'user', 'elements' =>
						['Nr' => $userId, 'Name' => $userName]],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->addReadUserResponseToMocker(['email' => [['op' => '=', 'val' => $email]]], $response);
	}


	/**
	 * No user carries this email either - step two comes up empty as well.
	 *
	 * @param string $email
	 */

	private function prepareMockerForUnknownEmail(string $email)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:read',
			'resourceid' => '',
			'resourcetype' => 'user',
			'cacheable' => true,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->addReadUserResponseToMocker(['email' => [['op' => '=', 'val' => $email]]], $response);
	}


	/**
	 * @param string $userName
	 */

	private function prepareMockerForAddressCreationSuccessWithSupervisor(string $userName)
	{
		$parameters = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => ['Eigentümer'],
			'phone' => '0815 234567890',
			'checkDuplicate' => false,
			'DSGVOStatus' => 'speicherungzugestimmt',
			'Benutzer' => $userName,
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [
					0 => ['id' => 281, 'type' => 'address', 'elements' => []],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'address',
			'', $parameters, null, $response);
	}


	/**
	 * The advisor as supervisor of the address, set by relation so that an address matched as a
	 * duplicate gets it too.
	 *
	 * @param int $addressId parent record
	 * @param string $userId child record
	 */

	private function prepareMockerForAddressSupervisorRelationSuccess(int $addressId, string $userId)
	{
		$parameters = [
			'relationtype' => onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER,
			'parentid' => $addressId,
			'childid' => $userId,
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'relation',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'relation',
			'', $parameters, null, $response);
	}


	/**
	 * The advisor as supervisor of the estate, set by relation just like on the address side.
	 *
	 * @param int $estateId parent record
	 * @param string $userId child record
	 */

	private function prepareMockerForEstateSupervisorSuccess(int $estateId, string $userId)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'relation',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->addEstateSupervisorRelationResponseToMocker($estateId, $userId, $response);
	}


	/**
	 * @param int $estateId parent record
	 * @param string $userId child record
	 */

	private function prepareMockerForEstateSupervisorFailure(int $estateId, string $userId)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'relation',
			'cacheable' => false,
			'identifier' => '',
			'data' => [],
			'status' => ['errorcode' => 500, 'message' => 'Internal Server Error'],
		];

		$this->addEstateSupervisorRelationResponseToMocker($estateId, $userId, $response);
	}


	/**
	 * @param int $estateId parent record
	 * @param string $userId child record
	 * @param array $response
	 */

	private function addEstateSupervisorRelationResponseToMocker(int $estateId, string $userId,
		array $response)
	{
		$parameters = [
			'relationtype' => onOfficeSDK::RELATION_TYPE_ESTATE_USER_OFFICER,
			'parentid' => $estateId,
			'childid' => $userId,
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'relation',
			'', $parameters, null, $response);
	}


	/**
	 * @param int $addressId
	 */

	private function prepareMockerForContactBrokerRelationSuccess(int $addressId)
	{
		$parameters = [
			'relationtype' => onOfficeSDK::RELATION_TYPE_CONTACT_BROKER,
			'parentid' => 5590,
			'childid' => $addressId,
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'relation',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'relation',
			'', $parameters, null, $response);
	}


	/**
	 * Returns exactly the advisor, so no other contact-broker relation has to be removed.
	 *
	 * @param array $addressIds
	 */

	private function prepareMockerForContactBrokerAddressIds(array $addressIds)
	{
		$parameters = [
			'parentids' => [5590],
			'relationtype' => onOfficeSDK::RELATION_TYPE_CONTACT_BROKER,
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:get',
			'resourceid' => '',
			'resourcetype' => 'idsfromrelation',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [
					0 => ['id' => 0, 'type' => '', 'elements' => [5590 => $addressIds]],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_GET,
			'idsfromrelation', '', $parameters, null, $response);
	}


	/**
	 *
	 */

	private function getDataFormConfiguration()
	{
		$pDataFormConfiguration = new DataFormConfigurationOwner();

		$pDataFormConfiguration->addInput('Vorname', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('Name', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('ArtDaten', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('Telefon1', onOfficeSDK::MODULE_ADDRESS);

		$pDataFormConfiguration->addInput('objektart', onOfficeSDK::MODULE_ESTATE);
		$pDataFormConfiguration->addInput('objekttyp', onOfficeSDK::MODULE_ESTATE);
		$pDataFormConfiguration->addInput('energieausweistyp', onOfficeSDK::MODULE_ESTATE);
		$pDataFormConfiguration->addInput('wohnflaeche', onOfficeSDK::MODULE_ESTATE);
		$pDataFormConfiguration->addInput('kabel_sat_tv', onOfficeSDK::MODULE_ESTATE);
		$pDataFormConfiguration->addInput('kabel_sat_tv', onOfficeSDK::MODULE_ESTATE);
		$pDataFormConfiguration->addInput('message', '');
		$pDataFormConfiguration->addInput('gdprcheckbox', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('bad', onOfficeSDK::MODULE_ESTATE);

		$pDataFormConfiguration->setRequiredFields(['Vorname', 'Name', 'objektart']);

		$pDataFormConfiguration->setFormType(Form::TYPE_OWNER);
		$pDataFormConfiguration->setRecipient('test@my-onoffice.com');
		$pDataFormConfiguration->setPages(2);
		$pDataFormConfiguration->setFormName('test');
		$pDataFormConfiguration->setCreateOwner(true);

		return $pDataFormConfiguration;
	}

	/**
	 *
	 */
	public function testSendContactSuccessUsingArrayInputEstate()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'ArtDaten' => 'Eigentümer',
			'Telefon1' => '0815 234567890',
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => 'y',
			'message' => 'Hello! I am interested in selling my property!',
			'gdprcheckbox' => 'y',
			'bad' => ['Bidet', 'Urinal', 'Bathtub'],
			'onoffice_nonce' => wp_create_nonce('onoffice_form_test'),
		];
		$pDataFormConfiguration = $this->getDataFormConfiguration();
		$this->prepareMockerForContactSuccessUsingArrayInputEstate();
		$pDataFormConfiguration->setCreateOwner(false);
		$pDataFormConfiguration->setSubject('Vorname: %%Vorname%%');

		$this->_pFormPostOwner->initialCheck($pDataFormConfiguration, 5);
		$pFormData = $this->_pFormPostOwner->getFormDataInstance('test', 5);
		$this->assertInstanceOf(FormData::class, $pFormData);
		$this->assertTrue($pFormData->getFormSent());

		$estateData = [
			'objektart' => 'haus',
			'objekttyp' => 'stadthaus',
			'energieausweistyp' => 'Bedarfsausweis',
			'wohnflaeche' => 800,
			'kabel_sat_tv' => true,
			'bad' => ['Bidet', 'Urinal', 'Bathtub']
		];

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
		$this->assertEquals($estateData, $this->_pFormPostOwner->getEstateData());
	}

	/**
	 *
	 */
	private function prepareMockerForContactSuccessUsingArrayInputEstate()
	{
		$parameters = [
			'addressdata' => [
				'Vorname' => 'John',
				'Name' => 'Doe',
				'ArtDaten' => ['Eigentümer'],
				'Telefon1' => '0815 234567890',
				'DSGVOStatus' => "speicherungzugestimmt"
			],
			'estateid' => 0,
			'message' => 'Hello! I am interested in selling my property!',
			'subject' => 'Vorname: John'.' '.FormPostOwner::PORTALFILTER_IDENTIFIER,
			'referrer' => '/test/page/1',
			'formtype' => 'owner' . "\n"
				. 'Objektart: Haus' . "\n"
				. 'Objekttyp: Stadthaus' . "\n"
				. 'Energieausweistyp: Bedarfsausweis' . "\n"
				. 'Wohnflaeche: 800' . "\n"
				. 'Kabel_sat_tv: Yes' . "\n"
				. 'Bad: Bidet, Urinal, Bathtub',
			'estatedata' => ['objektart', 'objekttyp', 'energieausweistyp', 'wohnflaeche', 'kabel_sat_tv', 'bad'],
			'recipient' => 'test@my-onoffice.com'
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:do',
			'resourceid' => '',
			'resourcetype' => 'contactaddress',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => [
					'cntabsolute' => null,
				],
				'records' => [
					0 => [
						'id' => 0,
						'type' => '',
						'elements' => [
							'success' => 'success',
						],
					],
				],
			],
			'status' => [
				'errorcode' => 0,
				'message' => 'OK',
			],
		];

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_DO,
				'contactaddress', '', $parameters, null, $response);
	}

	/**
	 *
	 */
	public function prepareSDKWrapperForCreateTask()
	{
		$parameters = [
			'data' => [
				'Prio' => 3,
				'Verantwortung' => 'Tobias',
				'Art' => 1,
				'Status' => 1,
				'Bearbeiter' => 'Tobias',
				'Betreff' => 'Task subject',
				'Aufgabe' => 'Task description'
			],
			'relatedAddressId' => 281,
			'relatedEstateId' => 5590
		];

		$responseJson = file_get_contents(__DIR__.'/resources/ApiResponseCreateTask.json');
		$response = json_decode($responseJson, true);

		$this->_pSDKWrapperMocker->addResponseByParameters
		(onOfficeSDK::ACTION_ID_CREATE, 'task', '', $parameters, null, $response);
		$this->addActivityAndTaskValuesResponses();
	}

	/**
	 * Values deleted in onOffice are not sent, so the configured ones have to exist.
	 */
	private function addActivityAndTaskValuesResponses()
	{
		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_GET, 'actionkindtypes', '',
			['lang' => \onOffice\WPlugin\Language::getDefault()], null, ['data' => ['meta' => ['cntabsolute' => null], 'records' => [
				['id' => 'ActionKind', 'type' => '', 'elements' => ['key' => 'ActionKind', 'label' => 'Action kind',
					'types' => ['ActionType' => 'Action type']]],
				['id' => 'Aufgabe', 'type' => '', 'elements' => ['key' => 'Aufgabe', 'label' => 'Task',
					'types' => ['To Do' => 'To Do'], 'typesByDatabaseId' => [1 => 'To Do']]],
			]], 'status' => ['errorcode' => 0, 'message' => 'OK']]);

		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_GET, 'fields', '', [
			'labels' => true,
			'showContent' => true,
			'showTable' => true,
			'fieldList' => ['benutzer'],
			'language' => \onOffice\WPlugin\Language::getDefault(),
			'modules' => [onOfficeSDK::MODULE_ESTATE],
			'realDataTypes' => true,
		], null, json_decode(file_get_contents(__DIR__.'/resources/ApiResponseSupervisorFields.json'), true));
		$this->_pSDKWrapperMocker->addResponseByParameters(onOfficeSDK::ACTION_ID_GET, 'users', '', [], null,
			['data' => ['meta' => ['cntabsolute' => null], 'records' => [
				['id' => 7, 'type' => 'user', 'elements' => ['id' => 7, 'username' => 'Tobias', 'firstname' => 'Tobias', 'lastname' => '']],
			]], 'status' => ['errorcode' => 0, 'message' => 'OK']]);
	}
}
