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
use onOffice\SDK\onOfficeSDK;
use onOffice\WPlugin\DataFormConfiguration\DataFormConfigurationInterest;
use onOffice\WPlugin\Field\Collection\FieldsCollectionBuilderShort;
use onOffice\WPlugin\Field\SearchcriteriaFields;
use onOffice\WPlugin\Form;
use onOffice\WPlugin\Form\FormPostConfigurationTest;
use onOffice\WPlugin\Form\FormPostInterestConfigurationTest;
use onOffice\WPlugin\FormPost;
use onOffice\WPlugin\FormPostInterest;
use onOffice\WPlugin\SDKWrapper;
use onOffice\WPlugin\Types\Field;
use onOffice\WPlugin\Types\FieldsCollection;
use onOffice\WPlugin\Types\FieldTypes;
use onOffice\WPlugin\Utility\Logger;
use onOffice\WPlugin\WP\WPQueryWrapper;
use onOffice\tests\Mocks\EstateSupervisorLookupMocker;
use WP_UnitTestCase;
use function onOffice\WPlugin\Vendor\DI\autowire;
use function json_decode;

/**
 *
 * @url http://www.onoffice.de
 * @copyright 2003-2018, onOffice(R) GmbH
 *
 */

class TestClassFormPostInterest
	extends WP_UnitTestCase
{
	use EstateSupervisorLookupMocker;

	/** @var FormPostInterest */
	private $_pFormPostInterest = null;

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
		$pContainerBuilder = new ContainerBuilder;
		$pContainerBuilder->addDefinitions(ONOFFICE_DI_CONFIG_PATH);
		$this->_pContainer = $pContainerBuilder->build();

		$fieldsResponse = file_get_contents
			(__DIR__.'/resources/ApiResponseGetFields.json');
		$responseArrayFields = json_decode($fieldsResponse, true);
		$this->_pSDKWrapperMocker = new SDKWrapperMocker();
		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_GET, 'fields', '', [
			'labels' => true,
					'showContent' => true,
					'showTable' => true,
					'language' => 'ENG',
					'modules' => ['address', 'estate'],
			], null, $responseArrayFields);

		$this->_pContainer->set(SDKWrapper::class, $this->_pSDKWrapperMocker);
		$this->_pContainer->set(Logger::class, $this->getMockBuilder(Logger::class)->getMock());

		$pSearchcriteriaFields = $this->getMockBuilder(SearchcriteriaFields::class)
			->onlyMethods(['getFormFieldsWithRangeFields'])
			->setConstructorArgs([new FieldsCollectionBuilderShort(new Container())])
			->getMock();
		$pSearchcriteriaFields->method('getFormFieldsWithRangeFields')->will($this->returnValue([
			'Vorname' => onOfficeSDK::MODULE_ADDRESS,
			'Name' => onOfficeSDK::MODULE_ADDRESS,
			'Email' => onOfficeSDK::MODULE_ADDRESS,
			'vermarktungsart' => onOfficeSDK::MODULE_SEARCHCRITERIA,
			'kaufpreis__von' => onOfficeSDK::MODULE_SEARCHCRITERIA,
			'kaufpreis__bis' => onOfficeSDK::MODULE_SEARCHCRITERIA,
			'krit_bemerkung_oeffentlich' => onOfficeSDK::MODULE_SEARCHCRITERIA,
			'stp_anzahl__von' => onOfficeSDK::MODULE_SEARCHCRITERIA,
			'stp_anzahl__bis' => onOfficeSDK::MODULE_SEARCHCRITERIA,
		]));

		$this->_pFieldsCollectionBuilderShort = $this->getMockBuilder(FieldsCollectionBuilderShort::class)
			->onlyMethods(['addFieldsAddressEstate', 'addFieldsSearchCriteria', 'addFieldsFormFrontend', 'addFieldSupervisorForSearchCriteria'])
			->setConstructorArgs([new Container])
			->getMock();

		$this->_pFieldsCollectionBuilderShort->method('addFieldsSearchCriteria')
			->with($this->anything())
			->will($this->returnCallback(function(FieldsCollection $pFieldsCollection): FieldsCollectionBuilderShort {

				$pField1 = new Field('vermarktungsart', onOfficeSDK::MODULE_SEARCHCRITERIA);
				$pField1->setPermittedvalues(['kauf' => 'Kauf', 'miete' => 'Miete']);
				$pField1->setType(FieldTypes::FIELD_TYPE_MULTISELECT);
				$pFieldsCollection->addField($pField1);

				$pField2 = new Field('kaufpreis', onOfficeSDK::MODULE_SEARCHCRITERIA);
				$pField2->setType(FieldTypes::FIELD_TYPE_FLOAT);
				$pFieldsCollection->addField($pField2);

				$pField3 = new Field('objekttyp', onOfficeSDK::MODULE_SEARCHCRITERIA);
				$pField3->setPermittedvalues(['reihenendhaus' => 'Reihenendhaus', 'reihenhaus' => 'Reihenhaus']);
				$pField3->setType(FieldTypes::FIELD_TYPE_SINGLESELECT);
				$pFieldsCollection->addField($pField3);

				$pField4 = new Field('krit_bemerkung_oeffentlich', onOfficeSDK::MODULE_SEARCHCRITERIA);
				$pField4->setType(FieldTypes::FIELD_TYPE_TEXT);
				$pField4->setLabel('Comment');
				$pFieldsCollection->addField($pField4);

				$pField5 = new Field('stp_anzahl', onOfficeSDK::MODULE_SEARCHCRITERIA);
				$pField5->setType(FieldTypes::FIELD_TYPE_FLOAT);
				$pField5->setIsRangeField(true);
				$pFieldsCollection->addField($pField5);

				return $this->_pFieldsCollectionBuilderShort;
			}));

			$this->_pFieldsCollectionBuilderShort->method('addFieldsAddressEstate')
			->with($this->anything())
			->will($this->returnCallback(function(FieldsCollection $pFieldsCollection): FieldsCollectionBuilderShort {
				$pFieldVorname = new Field('Vorname', onOfficeSDK::MODULE_ADDRESS);
				$pFieldVorname->setType(FieldTypes::FIELD_TYPE_VARCHAR);
				$pFieldVorname->setLabel('Vorname');
				$pFieldsCollection->addField($pFieldVorname);

				$pFieldName = new Field('Name', onOfficeSDK::MODULE_ADDRESS);
				$pFieldName->setType(FieldTypes::FIELD_TYPE_VARCHAR);
				$pFieldName->setLabel('Name');
				$pFieldsCollection->addField($pFieldName);

				$pFieldEmail = new Field('Email', onOfficeSDK::MODULE_ADDRESS);
				$pFieldEmail->setType(FieldTypes::FIELD_TYPE_VARCHAR);
				$pFieldEmail->setLabel('E-Mail');
				$pFieldsCollection->addField($pFieldEmail);

				$pFieldDate = new Field('Datum', onOfficeSDK::MODULE_ADDRESS);
				$pFieldDate->setType(FieldTypes::FIELD_TYPE_DATE);
				$pFieldDate->setLabel('Datum');
				$pFieldsCollection->addField($pFieldDate);

				$pField3 = new Field('objekttyp', onOfficeSDK::MODULE_ESTATE);
				$pField3->setPermittedvalues(['reihenendhaus' => 'Reihenendhaus', 'reihenhaus' => 'Reihenhaus']);
				$pField3->setType(FieldTypes::FIELD_TYPE_SINGLESELECT);
				$pField3->setLabel('Objekttyp');
				$pFieldsCollection->addField($pField3);

				$pField1 = new Field('vermarktungsart', onOfficeSDK::MODULE_ESTATE);
				$pField1->setPermittedvalues(['kauf' => 'Kauf', 'miete' => 'Miete']);
				$pField1->setType(FieldTypes::FIELD_TYPE_MULTISELECT);
				$pField1->setLabel('Vermarktungsart');
				$pFieldsCollection->addField($pField1);

				$pField2 = new Field('kaufpreis', onOfficeSDK::MODULE_ESTATE);
				$pField2->setType(FieldTypes::FIELD_TYPE_FLOAT);
				$pField2->setLabel('Kaufpreis');
				$pFieldsCollection->addField($pField2);

				$pFieldStpAnzahl = new Field('stp_anzahl', onOfficeSDK::MODULE_ESTATE);
				$pFieldStpAnzahl->setType(FieldTypes::FIELD_TYPE_FLOAT);
				$pFieldStpAnzahl->setLabel('Stp_anzahl');
				$pFieldsCollection->addField($pFieldStpAnzahl);

				$pFieldGDPRCheckBox = new Field('gdprcheckbox', onOfficeSDK::MODULE_ADDRESS);
				$pFieldGDPRCheckBox->setType(FieldTypes::FIELD_TYPE_BOOLEAN);
				$pFieldsCollection->addField($pFieldGDPRCheckBox);

				return $this->_pFieldsCollectionBuilderShort;
			}));

			$this->_pFieldsCollectionBuilderShort->method('addFieldsFormFrontend')
					->with($this->anything())
					->will($this->returnCallback(function(FieldsCollection $pFieldsCollection): FieldsCollectionBuilderShort {
				$pField1 = new Field('region_plz', onOfficeSDK::MODULE_SEARCHCRITERIA);
				$pField1->setType(FieldTypes::FIELD_TYPE_VARCHAR);
				$pFieldsCollection->addField($pField1);

				$pField2 = new Field('message', '');
				$pField2->setType(FieldTypes::FIELD_TYPE_VARCHAR);
				$pFieldsCollection->addField($pField2);

				return $this->_pFieldsCollectionBuilderShort;
			}));

			$pFormAddressCreator = new Form\FormAddressCreator($this->_pSDKWrapperMocker, $this->_pFieldsCollectionBuilderShort);
			$pSearchcriteriaFields = new SearchcriteriaFields($this->_pFieldsCollectionBuilderShort);
			$pWPQueryWrapper = new WPQueryWrapper();
			$pFormPostInterestConfiguration = new FormPostInterestConfigurationTest($this->_pSDKWrapperMocker, $pFormAddressCreator, $pSearchcriteriaFields, $pWPQueryWrapper);

		$this->_pContainer->set(FieldsCollectionBuilderShort::class, $this->_pFieldsCollectionBuilderShort);
		$this->_pContainer->set(Form\FormPostConfiguration::class, autowire(FormPostConfigurationTest::class));
		$this->_pContainer->set(Form\FormPostInterestConfiguration::class, $pFormPostInterestConfiguration);
		$this->_pFormPostInterest = $this->_pContainer->get(FormPostInterest::class);
	}


	/**
	 *
	 */

	public function testInitialCheck()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'Email' => 'john@doemail.com',
			'vermarktungsart' => 'kauf',
			'kaufpreis__von' => '200000,00',
			'kaufpreis__bis' => '800000,00',
			'objekttyp' => ['reihenendhaus', 'reihenhaus'],
			'krit_bemerkung_oeffentlich' => 'comment3',
			'stp_anzahl__von' => '20,00',
			'stp_anzahl__bis' => '40,00',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_interestform'),
		];

		$pConfig = $this->getNewDataFormConfigurationInterest();

		$this->addApiResponseCreateAddress(true);
		$this->addApiResponseCreateSearchCriteria(true);
		$this->addApiResponseSendMail(true);
		$this->_pFormPostInterest->initialCheck($pConfig, 2);
		$pFormData = $this->_pFormPostInterest->getFormDataInstance('interestform', 2);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
	}

	public function testDateFormat()
	{
		update_option('date_format', 'd.m.Y');
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'Email' => 'john@doemail.com',
			'Datum' => '2002-08-06',
			'vermarktungsart' => 'kauf',
			'kaufpreis__von' => '200000,00',
			'kaufpreis__bis' => '800000,00',
			'objekttyp' => ['reihenendhaus', 'reihenhaus'],
			'krit_bemerkung_oeffentlich' => 'comment3',
			'stp_anzahl__von' => '20,00',
			'stp_anzahl__bis' => '40,00',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_interestform'),
		];

		$pConfig = $this->getNewDataFormConfigurationInterest();
		$pConfig->addInput('Datum', onOfficeSDK::MODULE_ADDRESS);

		$this->addApiResponseCreateAddress(true, '', '2002-08-06');
		$this->addApiResponseCreateSearchCriteria(true);
		$this->addApiResponseSendMail(true, '06.08.2002');
		$this->_pFormPostInterest->initialCheck($pConfig, 2);
		$pFormData = $this->_pFormPostInterest->getFormDataInstance('interestform', 2);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
	}


	/**
	 *
	 */

	public function testInitialCheckOnEstatePageWithoutUserReadRight()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'Email' => 'john@doemail.com',
			'vermarktungsart' => 'kauf',
			'kaufpreis__von' => '200000,00',
			'kaufpreis__bis' => '800000,00',
			'objekttyp' => ['reihenendhaus', 'reihenhaus'],
			'krit_bemerkung_oeffentlich' => 'comment3',
			'stp_anzahl__von' => '20,00',
			'stp_anzahl__bis' => '40,00',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_interestform'),
		];

		$GLOBALS['wp_query']->query_vars['estate_id'] = 1337;
		$this->mockEstateSupervisorLookupWithoutUserReadRight($this->_pSDKWrapperMocker, 1337, 3, 'testUserName');
		$this->addApiResponseCreateAddress(true, 'testUserName');
		$this->addApiResponseCreateSearchCriteria(true);
		$this->addApiResponseSendMail(true);

		$this->_pFormPostInterest->initialCheck($this->getNewDataFormConfigurationInterest(), 2);
		$pFormData = $this->_pFormPostInterest->getFormDataInstance('interestform', 2);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
		$requests = implode("\n", $this->_pSDKWrapperMocker->getRequestArray());
		$this->assertStringContainsString('"Benutzer":"testUserName"', $requests);
		$this->assertStringContainsString('searchcriteria', $requests);
		$this->assertStringContainsString('contactaddress', $requests);
		$this->assertFalse($this->hasUserResourceRequest($this->_pSDKWrapperMocker));
	}


	/**
	 *
	 */

	public function testUnsuccessful()
	{
		$pConfig = $this->getNewDataFormConfigurationInterest();
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'Email' => 'john@doemail.com',
			'vermarktungsart' => 'kauf',
			'kaufpreis__von' => '200000,00',
			'kaufpreis__bis' => '800000,00',
			'stp_anzahl__von' => '20,00',
			'stp_anzahl__bis' => '40,00',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_interestform'),
		];

		$unsuccessfulCombinations = [
			[false, false, false],
			[false, false, true],
			[false, true, false],
			[false, true, true],
			[true, false, false],
			[true, false, true],
			[true, true, false],
		];

		$this->_pContainer->get(Logger::class)
			->expects($this->exactly(count($unsuccessfulCombinations)))->method('logError');

		foreach ($unsuccessfulCombinations as $values) {
			$this->addApiResponseCreateAddress($values[0]);
			$this->addApiResponseCreateSearchCriteria($values[1]);
			$this->addApiResponseSendMail($values[2]);
			$this->_pFormPostInterest->initialCheck($pConfig, 2);
			$pFormData = $this->_pFormPostInterest->getFormDataInstance('interestform', 2);

			$this->assertEquals(FormPost::MESSAGE_ERROR, $pFormData->getStatus());
		}
	}


	/**
	 *
	 */

	public function testMissingFields()
	{
		$pConfig = $this->getNewDataFormConfigurationInterest();
		$_POST = [
			'Vorname' => 'John',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_interestform'),
		];

		$this->_pFormPostInterest->initialCheck($pConfig, 3);
		$pFormData = $this->_pFormPostInterest->getFormDataInstance('interestform', 3);

		$this->assertEquals(FormPost::MESSAGE_REQUIRED_FIELDS_MISSING, $pFormData->getStatus());
		$this->assertEquals(['Name', 'vermarktungsart', 'stp_anzahl__von' , 'stp_anzahl__bis'], $pFormData->getMissingFields());
	}

	/**
	 *
	 */
	public function testCreateTask()
	{
		$_POST = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'Email' => 'john@doemail.com',
			'vermarktungsart' => 'kauf',
			'kaufpreis__von' => '200000,00',
			'kaufpreis__bis' => '800000,00',
			'objekttyp' => ['reihenendhaus', 'reihenhaus'],
			'krit_bemerkung_oeffentlich' => 'comment3',
			'stp_anzahl__von' => '20,00',
			'stp_anzahl__bis' => '40,00',
			'gdprcheckbox' => 'y',
			'onoffice_nonce' => wp_create_nonce('onoffice_form_interestform'),
		];
		$pConfig = $this->getNewDataFormConfigurationInterest();
		$this->addApiResponseCreateAddress(true);
		$this->addApiResponseCreateSearchCriteria(true);
		$this->addApiResponseSendMail(true);
		$this->addApiResponseCreateTask();
		$this->_pFormPostInterest->initialCheck($pConfig, 2);
		$pFormData = $this->_pFormPostInterest->getFormDataInstance('interestform', 2);

		$this->assertEquals(FormPost::MESSAGE_SUCCESS, $pFormData->getStatus());
	}


	/**
	 *
	 * @return DataFormConfigurationInterest
	 *
	 */

	private function getNewDataFormConfigurationInterest(): DataFormConfigurationInterest
	{
		$pConfig = new DataFormConfigurationInterest();
		$pConfig->addInput('Vorname', onOfficeSDK::MODULE_ADDRESS);
		$pConfig->addInput('Name', onOfficeSDK::MODULE_ADDRESS);
		$pConfig->addInput('Email', onOfficeSDK::MODULE_ADDRESS);
		$pConfig->addInput('vermarktungsart', onOfficeSDK::MODULE_SEARCHCRITERIA);
		$pConfig->addInput('kaufpreis', onOfficeSDK::MODULE_SEARCHCRITERIA);
		$pConfig->addInput('stp_anzahl', onOfficeSDK::MODULE_SEARCHCRITERIA);
		$pConfig->addInput('message', '');
		$pConfig->addInput('krit_bemerkung_oeffentlich', onOfficeSDK::MODULE_SEARCHCRITERIA);
		$pConfig->addInput('gdprcheckbox', onOfficeSDK::MODULE_ADDRESS);
		$pConfig->setFormName('interestform');
		$pConfig->setRecipient('test@my-onoffice.com');
		$pConfig->setRequiredFields(['Vorname', 'Name', 'vermarktungsart', 'stp_anzahl']);
		$pConfig->setSubject('Interest');
		$pConfig->setTemplate('testtemplate.php');
		$pConfig->setFormType(Form::TYPE_INTEREST);
		$pConfig->setCreateInterest(true);

		return $pConfig;
	}


	/**
	 *
	 * @param bool $success
	 * @param string $supervisorUserName
	 * @param string $fieldDate
	 *
	 */

	private function addApiResponseCreateAddress(bool $success, string $supervisorUserName = '', string $fieldDate = '')
	{
		$parameters = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'email' => 'john@doemail.com',
		];
		if ($fieldDate !== '') {
			$parameters['Datum'] = $fieldDate;
		}
		$parameters['checkDuplicate'] = false;
		$parameters['DSGVOStatus'] = "speicherungzugestimmt";

		if ($supervisorUserName !== '') {
			$parameters['Benutzer'] = $supervisorUserName;
		}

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
						'id' => 294,
						'type' => 'address',
						'elements' => []
					],
				],
			],
			'status' => [
				'errorcode' => 0,
				'message' => 'OK',
			],
		];

		if (!$success) {
			$response = $this->getUnsuccessfulResponse(onOfficeSDK::ACTION_ID_CREATE, 'address');
		}

		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_CREATE, 'address', '', $parameters, null, $response);
	}


	/**
	 *
	 * @param bool $success
	 *
	 */

	private function addApiResponseCreateSearchCriteria(bool $success)
	{
		$parameters = [
			'data' => [
				'vermarktungsart' => ['kauf'],
				'krit_bemerkung_oeffentlich' => 'comment3',
				'kaufpreis__von' => 200000.00,
				'kaufpreis__bis' => 800000.00,
				'stp_anzahl__von' => 20.00,
				'stp_anzahl__bis' => 40.00,
			],
			'addressid' => 294,
		];

		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'searchcriteria',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => [
					'cntabsolute' => null,
				],
				'records' => [
					0 => [
						'id' => 274,
						'type' => 'searchCriteria',
						'elements' => [],
					],
				],
			],
			'status' => [
				'errorcode' => 0,
				'message' => 'OK',
			],
		];

		if (!$success) {
			$response = $this->getUnsuccessfulResponse
				(onOfficeSDK::ACTION_ID_CREATE, 'searchcriteria');
		}

		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_CREATE, 'searchcriteria', '', $parameters, null, $response);
	}


	/**
	 *
	 * @param bool $success
	 * @param string $fieldDate
	 *
	 */

	private function addApiResponseSendMail(bool $success, string $fieldDate = '')
	{
		$addressData = [
			'Vorname' => 'John',
			'Name' => 'Doe',
			'Email' => 'john@doemail.com',
		];
		if ($fieldDate !== '') {
			$addressData['Datum'] = $fieldDate;
		}
		$addressData['DSGVOStatus'] = "speicherungzugestimmt";

		$parameters = [
			'addressdata' => $addressData,
			'message' => "\nSuchkriterien des Interessenten:\nVermarktungsart: Kauf\nComment: comment3\nKaufpreis (min): 200000\nKaufpreis (max): 800000\nStp_anzahl (min): 20\nStp_anzahl (max): 40",
			'subject' => 'Interest'.' '.FormPostInterest::PORTALFILTER_IDENTIFIER,
			'formtype' => Form::TYPE_INTEREST,
			"referrer" => "",
			'recipient' => 'test@my-onoffice.com',
		];
		
	    $responseJson = file_get_contents(__DIR__.'/resources/ApiResponseDoContactaddress.json');
	    $response = json_decode($responseJson, true);
		if (!$success) {
			$response = $this->getUnsuccessfulResponse(onOfficeSDK::ACTION_ID_DO, 'contactaddress');
		}

		$this->_pSDKWrapperMocker->addResponseByParameters
			(onOfficeSDK::ACTION_ID_DO, 'contactaddress', '', $parameters, null, $response);
	}


	/**
	 *
	 * @param string $actionId
	 * @param string $resourceType
	 * @return array
	 *
	 */

	private function getUnsuccessfulResponse(string $actionId, string $resourceType)
	{
		return [
			'actionid' => $actionId,
			'resourceid' => '',
			'resourcetype' => $resourceType,
			'cacheable' => false,
			'identifier' => '',
			'data' => [],
			'status' => [
				'errorcode' => 2093,
				'message' => 'Unknown error',
			],
		];
	}

	/**
	 *
	 */
	public function addApiResponseCreateTask()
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
			'relatedAddressId' => 320,
		];

		$responseJson = file_get_contents(__DIR__.'/resources/ApiResponseCreateTask.json');
		$response = json_decode($responseJson, true);

		$this->_pSDKWrapperMocker->addResponseByParameters
		(onOfficeSDK::ACTION_ID_CREATE, 'task', '', $parameters, null, $response);
	}
}
