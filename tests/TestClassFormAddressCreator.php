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
use onOffice\SDK\onOfficeSDK;
use onOffice\WPlugin\DataFormConfiguration\DataFormConfiguration;
use onOffice\WPlugin\DataFormConfiguration\DataFormConfigurationInterest;
use onOffice\WPlugin\Field\Collection\FieldsCollectionBuilderShort;
use onOffice\WPlugin\Form\FormAddressCreator;
use onOffice\WPlugin\FormData;
use onOffice\WPlugin\Language;
use onOffice\WPlugin\Types\Field;
use onOffice\WPlugin\Types\FieldsCollection;
use onOffice\WPlugin\Types\FieldTypes;
use onOffice\tests\Mocks\EstateSupervisorLookupMocker;
use WP_UnitTestCase;


/**
 *
 */

class TestClassFormAddressCreator
	extends WP_UnitTestCase
{
	use EstateSupervisorLookupMocker;

	/** @var FormAddressCreator */
	private $_pSubject = null;

	/** @var FieldsCollectionBuilderShort */
	private $_pFieldsCollectionBuilderShort = null;

	/** @var SDKWrapperMocker */
	private $_pSDKWrapper = null;

	/** @var array permitted values of ArtDaten as FieldLoaderGeneric delivers them */
	private $_contactTypesInOnOffice = ['Admin' => 'Admin', 'Customer' => 'Customer'];

	/** @var array */
	private $_postValues = [
		'testaddressfield1varchar' => 'testValue',
		'testaddressfield1multiselect' => ['hut', 'tut'],
		'testestatefield1multiselect' => 'test',
 	];


	/**
	 *
	 * @before
	 *
	 */

	public function prepare()
	{
		$this->_pFieldsCollectionBuilderShort = $this->getMockBuilder(FieldsCollectionBuilderShort::class)
			->onlyMethods(['addFieldsAddressEstate','addFieldsSearchCriteria','addFieldsFormFrontend'])
			->setConstructorArgs([new Container])
			->getMock();
		$this->_pSDKWrapper = new SDKWrapperMocker();

		$this->_pSubject = new FormAddressCreator($this->_pSDKWrapper, $this->_pFieldsCollectionBuilderShort);
		$this->_pFieldsCollectionBuilderShort->method('addFieldsAddressEstate')
			->with($this->anything())
			->will($this->returnCallback(function(FieldsCollection $pFieldsCollection): FieldsCollectionBuilderShort {
				$pField1 = new Field('testaddressfield1varchar', onOfficeSDK::MODULE_ADDRESS);
				$pField1->setLabel('Test Address Field1 Varchar');
				$pField1->setType(FieldTypes::FIELD_TYPE_VARCHAR);
				$pFieldsCollection->addField($pField1);

				$pField2 = new Field('testaddressfield1multiselect', onOfficeSDK::MODULE_ADDRESS);
				$pField2->setLabel('Test Address Field1 Multiselect');
				$pField2->setType(FieldTypes::FIELD_TYPE_MULTISELECT);
				$pField2->setPermittedvalues(['hut' => 'HUT', 'tut' => 'TUT']);
				$pFieldsCollection->addField($pField2);
				$pFieldsCollection->addField(new Field('testestatefield1multiselect', onOfficeSDK::MODULE_ESTATE));

				$pField3 = new Field('vorname', onOfficeSDK::MODULE_ADDRESS);
				$pField3->setType(FieldTypes::FIELD_TYPE_TEXT);
				$pField3->setLabel('First name');
				$pFieldsCollection->addField($pField3);

				$pField4 = new Field('name', onOfficeSDK::MODULE_ADDRESS);
				$pField4->setType(FieldTypes::FIELD_TYPE_TEXT);
				$pField4->setLabel('Name');
				$pFieldsCollection->addField($pField4);

				$pField5 = new Field('email', onOfficeSDK::MODULE_ADDRESS);
				$pField5->setType(FieldTypes::FIELD_TYPE_TEXT);
				$pField5->setLabel('Email');
				$pFieldsCollection->addField($pField5);

				$pField6 = new Field('gdprcheckbox', onOfficeSDK::MODULE_ADDRESS);
				$pField6->setType(FieldTypes::FIELD_TYPE_BOOLEAN);
				$pField6->setLabel('gdprcheckbox');
				$pFieldsCollection->addField($pField6);

				$pField7 = new Field('newsletter', onOfficeSDK::MODULE_ADDRESS);
				$pField7->setType(FieldTypes::FIELD_TYPE_BOOLEAN);
				$pField7->setLabel('newsletter');
				$pFieldsCollection->addField($pField7);

				$pFieldArtDaten = new Field('ArtDaten', onOfficeSDK::MODULE_ADDRESS);
				$pFieldArtDaten->setType(FieldTypes::FIELD_TYPE_MULTISELECT);
				$pFieldArtDaten->setPermittedvalues($this->_contactTypesInOnOffice);
				$pFieldsCollection->addField($pFieldArtDaten);

				return $this->_pFieldsCollectionBuilderShort;
			}));
	}


	/**
	 *
	 */

	public function testCreateOrCompleteAddressSuccess()
	{
		$this->configureSDKWrapperMockerForAddressCreation(3039);
		$pFormData = $this->createFormData();
		$this->assertEquals(3039, $this->_pSubject->createOrCompleteAddress($pFormData));
	}


	public function testCreateOrCompleteAddressFailure()
	{
		$this->expectException(\onOffice\WPlugin\API\ApiClientException::class);
		$this->configureSDKWrapperMockerForAddressCreation(0);
		$pFormData = $this->createFormData();
		$this->_pSubject->createOrCompleteAddress($pFormData);
	}

	/**
	 * @throws \onOffice\WPlugin\Vendor\DI\DependencyException
	 * @throws \onOffice\WPlugin\Vendor\DI\NotFoundException
	 * @throws \onOffice\WPlugin\Field\UnknownFieldException
	 * @covers \onOffice\WPlugin\Form\FormAddressCreator::getAddressDataForEmail
	 *
	 */

	public function testGetAddressDataForEmail()
	{
		$pFormData = $this->getMockBuilder(FormData::class)
			->onlyMethods(['getAddressData'])
			->disableOriginalConstructor()
			->getMock();

		$pFieldsCollection = new FieldsCollection();
		$this->_pFieldsCollectionBuilderShort->addFieldsAddressEstate($pFieldsCollection);

		$pFormData->method('getAddressData')
			->with($pFieldsCollection)
			->willReturn([
			'testaddressfield1varchar' => 'asd',
			'testaddressfield1multiselect' => ['hut', 'tut']
		]);

		$expectedValues = [
			'Test Address Field1 Varchar' => 'asd',
			'Test Address Field1 Multiselect' => 'HUT, TUT'
		];

		$this->assertEquals($expectedValues, $this->_pSubject->getAddressDataForEmail($pFormData));
	}

	public function testCreateOrCompleteAddressWithContactType()
	{
		$this->configureSDKWrapperMockerForAddressCreationWithContactType(1);
		$pFormData = $this->createFormData();
		$result = $this->_pSubject->createOrCompleteAddress($pFormData, false, ['Admin']);
		$this->assertEquals(1, $result);
	}

	public function testCreateOrCompleteAddressDropsContactTypeDeletedInOnOffice()
	{
		// the mock only answers a request with ArtDaten ['Admin']
		$this->configureSDKWrapperMockerForAddressCreationWithContactType(1);

		$result = $this->_pSubject->createOrCompleteAddress($this->createFormData(), false,
			['Admin', 'indMulti1974Select5944']);

		$this->assertEquals(1, $result);
	}

	public function testCreateOrCompleteAddressWithOnlyDeletedContactTypesSendsNoContactType()
	{
		// the mock only answers a request without ArtDaten
		$this->configureSDKWrapperMockerForAddressCreation(2);

		$result = $this->_pSubject->createOrCompleteAddress($this->createFormData(), false,
			['indMulti1974Select5944']);

		$this->assertEquals(2, $result);
	}

	public function testFilterAvailableContactTypesKeepsExistingOnes()
	{
		$this->assertSame(['Admin', 'Customer'],
			$this->_pSubject->filterAvailableContactTypes(['Admin', 'Customer']));
		$this->assertSame(['Admin'],
			$this->_pSubject->filterAvailableContactTypes(['Admin', 'indMulti1974Select5944']));
		$this->assertSame([], $this->_pSubject->filterAvailableContactTypes([]));
	}

	public function testCreateOrCompleteAddressSendsSystemUserHiddenFromSelection()
	{
		// FieldLoaderGeneric removes it from the permitted values, the mock only answers ArtDaten ['Systembenutzer']
		$this->configureSDKWrapperMockerForAddressCreationWithContactType(3, ['Systembenutzer']);

		$result = $this->_pSubject->createOrCompleteAddress($this->createFormData(), false, ['Systembenutzer']);

		$this->assertEquals(3, $result);
	}

	public function testFilterAvailableContactTypesWithoutPermittedValuesKeepsAll()
	{
		// e.g. missing rights of the API user: nothing can be told apart, so send as before
		$this->_contactTypesInOnOffice = [];

		$this->assertSame(['Interessent', 'Admin'],
			$this->_pSubject->filterAvailableContactTypes(['Interessent', 'Admin']));
	}


	/**
	 *
	 * @return FormData
	 *
	 */

	private function createFormData(): FormData
	{
		$pDataFormConfiguration = new DataFormConfiguration();
		$pDataFormConfiguration->addInput('testaddressfield1varchar', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('testaddressfield1multiselect', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('testestatefield1multiselect', onOfficeSDK::MODULE_ESTATE);
		$pFormData = new FormData($pDataFormConfiguration, 1);
		$pFormData->setValues($this->_postValues);
		return $pFormData;
	}

	/**
	 * Must work without the right to read the 'user' resource.
	 */

	public function testCreateOrCompleteAddressWithSupervisor()
	{
		$this->configureSDKWrapperMockerForAddressCreationWithSupervisor(1);
		$this->mockEstateSupervisorLookupWithoutUserReadRight($this->_pSDKWrapper, 1, 3, 'testUserName');

		$pFormData = $this->createFormData();
		$result = $this->_pSubject->createOrCompleteAddress($pFormData, false, ['Admin'], 1);
		$this->assertEquals(1, $result);
		$this->assertFalse($this->hasUserResourceRequest($this->_pSDKWrapper),
			'the estate supervisor must be resolved without the user resource');
	}


	/**
	 *
	 */

	public function testCreateOrCompleteAddressSurvivesFailingEstateSupervisorLookup()
	{
		$this->configureSDKWrapperMockerForAddressCreationWithContactType(1);
		$this->readEstateResponseToSKDWrapperWithEstateId([
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:read',
			'resourceid' => '',
			'resourcetype' => 'estate',
			'cacheable' => false,
			'identifier' => '',
			'data' => [],
			'status' => ['errorcode' => 500, 'message' => 'Error'],
		]);

		$pFormData = $this->createFormData();
		$result = $this->_pSubject->createOrCompleteAddress($pFormData, false, ['Admin'], 1);
		$this->assertEquals(1, $result);
	}


	/**
	 * An explicitly resolved supervisor - the advisor whose detail page the form sits on - is
	 * used as is. Neither the estate read nor the user lookup is mocked on purpose: if the
	 * estate's supervisor were still consulted, the unmocked request would fail the test.
	 */

	public function testCreateOrCompleteAddressWithExplicitSupervisor()
	{
		$this->configureSDKWrapperMockerForAddressCreationWithSupervisor(1);
		$this->configureSDKWrapperMockerForSupervisorRelation(1, '3');

		$pFormData = $this->createFormData();
		$result = $this->_pSubject->createOrCompleteAddress($pFormData, false, ['Admin'], 1,
			['id' => '3', 'username' => 'testUserName']);
		$this->assertEquals(1, $result);
	}


	/**
	 * The regression the supervisor relation exists for: with the duplicate check on, the create
	 * request carries noOverrideByDuplicate, so the 'Benutzer' field never reaches an address that
	 * was matched as a duplicate. The relation has to be created regardless - an unmocked request
	 * would fail the test.
	 */

	public function testCreateOrCompleteAddressAssignsSupervisorRelationOnDuplicate()
	{
		$this->configureSDKWrapperMockerForDuplicateAddressWithSupervisor(1);
		$this->configureSDKWrapperMockerForSupervisorRelation(1, '3');

		$pFormData = $this->createFormData();
		$result = $this->_pSubject->createOrCompleteAddress($pFormData, true, ['Admin'], 1,
			['id' => '3', 'username' => 'testUserName']);
		$this->assertEquals(1, $result);
	}


	/**
	 * A supervisor that cannot be assigned must not stop the address from being created, so the
	 * failing relation is swallowed - the address id is still returned.
	 */

	public function testCreateOrCompleteAddressSurvivesFailingSupervisorRelation()
	{
		$this->configureSDKWrapperMockerForAddressCreationWithSupervisor(1);
		$this->configureSDKWrapperMockerForFailingSupervisorRelation(1, '3');

		$pFormData = $this->createFormData();
		$result = $this->_pSubject->createOrCompleteAddress($pFormData, false, ['Admin'], 1,
			['id' => '3', 'username' => 'testUserName']);
		$this->assertEquals(1, $result);
	}


	/**
	 * The primary lookup: the user whose account has this address record linked to it.
	 */

	public function testCreateAgentsLogDropsValuesDeletedInOnOffice()
	{
		$this->addActivityFieldsResponseToSKDWrapper([
			['id' => 'agentsLog', 'type' => '', 'elements' => [
				'label' => 'Activities', 'merkmal' => ['permittedvalues' => ['secret_sale' => 'Secret Sale']]]],
			['id' => 'address', 'type' => '', 'elements' => [
				'label' => 'Address', 'HerkunftKontakt' => ['permittedvalues' => ['Bauschild' => 'Bauschild']]]],
		]);

		$this->addActionKindTypesResponseToSKDWrapper();

		// onOffice rejects the whole activity with 220/221 for unknown keys
		$this->expectAgentsLog(null, ['secret_sale']);

		$this->_pSubject->createAgentsLog($this->createActivityConfiguration(
			'indMulti9999Select9999', 'secret_sale,indMulti9998Select9998'), 320);

		$this->assertAgentsLogSent(null, ['secret_sale']);
	}

	public function testCreateAgentsLogKeepsExistingValues()
	{
		$this->addActivityFieldsResponseToSKDWrapper([
			['id' => 'agentsLog', 'type' => '', 'elements' => [
				'label' => 'Activities', 'merkmal' => ['permittedvalues' => ['secret_sale' => 'Secret Sale']]]],
			['id' => 'address', 'type' => '', 'elements' => [
				'label' => 'Address', 'HerkunftKontakt' => ['permittedvalues' => ['Bauschild' => 'Bauschild']]]],
		]);

		$this->addActionKindTypesResponseToSKDWrapper();
		$this->expectAgentsLog('Bauschild', ['secret_sale']);

		$this->_pSubject->createAgentsLog($this->createActivityConfiguration('Bauschild', 'secret_sale'), 320);

		$this->assertAgentsLogSent('Bauschild', ['secret_sale']);
	}

	public function testCreateAgentsLogWithOriginContactFieldDisabledInOnOffice()
	{
		// a field disabled in onOffice is missing in the response
		$this->addActivityFieldsResponseToSKDWrapper([
			['id' => 'agentsLog', 'type' => '', 'elements' => [
				'label' => 'Activities', 'merkmal' => ['permittedvalues' => ['secret_sale' => 'Secret Sale']]]],
		]);
		$this->addActionKindTypesResponseToSKDWrapper();

		$this->expectAgentsLog(null, ['secret_sale']);

		$this->_pSubject->createAgentsLog($this->createActivityConfiguration('Bauschild', 'secret_sale'), 320);

		$this->assertAgentsLogSent(null, ['secret_sale']);
	}

	public function testCreateAgentsLogWithoutFieldsFromOnOfficeSendsAsBefore()
	{
		// e.g. missing rights of the API user: nothing can be told apart
		$this->addActivityFieldsResponseToSKDWrapper([]);
		$this->addActionKindTypesResponseToSKDWrapper([]);
		$pDataFormConfiguration = $this->createActivityConfiguration('Bauschild', 'gone');
		$pDataFormConfiguration->setActionKind('GoneKind');
		$pDataFormConfiguration->setActionType('GoneType');

		$this->expectAgentsLog('Bauschild', ['gone'], 'GoneKind', 'GoneType');

		$this->_pSubject->createAgentsLog($pDataFormConfiguration, 320);

		$this->assertAgentsLogSent('Bauschild', ['gone'], 'GoneKind', 'GoneType');
	}

	public function testCreateAgentsLogDropsActionKindDeletedInOnOffice()
	{
		$this->addActivityFieldsResponseToSKDWrapper($this->getActivityFieldRecords());
		$this->addActionKindTypesResponseToSKDWrapper();
		$pDataFormConfiguration = $this->createActivityConfiguration('Bauschild', 'secret_sale');
		$pDataFormConfiguration->setActionKind('GoneKind');

		// onOffice rejects the whole activity with 100; the type belongs to the kind
		$this->expectAgentsLog('Bauschild', ['secret_sale'], null, null);

		$this->_pSubject->createAgentsLog($pDataFormConfiguration, 320);

		$this->assertAgentsLogSent('Bauschild', ['secret_sale'], null, null);
	}

	public function testCreateAgentsLogDropsActionTypeDeletedInOnOffice()
	{
		$this->addActivityFieldsResponseToSKDWrapper($this->getActivityFieldRecords());
		$this->addActionKindTypesResponseToSKDWrapper();
		$pDataFormConfiguration = $this->createActivityConfiguration('Bauschild', 'secret_sale');
		$pDataFormConfiguration->setActionType('GoneType');

		// onOffice rejects the whole activity with 101
		$this->expectAgentsLog('Bauschild', ['secret_sale'], 'Termin', null);

		$this->_pSubject->createAgentsLog($pDataFormConfiguration, 320);

		$this->assertAgentsLogSent('Bauschild', ['secret_sale'], 'Termin', null);
	}

	public function testCreateAgentsLogWithOnlyDeletedActionKindIsNotWritten()
	{
		$this->addActionKindTypesResponseToSKDWrapper();
		$pDataFormConfiguration = new DataFormConfiguration();
		$pDataFormConfiguration->setActionKind('GoneKind');

		$this->_pSubject->createAgentsLog($pDataFormConfiguration, 320);

		$this->assertNoAgentsLogSent();
	}

	public function testCreateAgentsLogWithOnlyDeletedOriginContactIsNotWritten()
	{
		$this->addActivityFieldsResponseToSKDWrapper($this->getActivityFieldRecords());
		$pDataFormConfiguration = new DataFormConfiguration();
		$pDataFormConfiguration->setOriginContact('GoneOrigin');

		$this->_pSubject->createAgentsLog($pDataFormConfiguration, 320);

		$this->assertNoAgentsLogSent();
	}

	private function assertNoAgentsLogSent()
	{
		$agentsLogRequestStart = substr(json_encode([onOfficeSDK::ACTION_ID_CREATE, 'agentslog']), 0, -1);
		foreach ($this->_pSDKWrapper->getRequestArray() as $request) {
			$this->assertStringStartsNotWith($agentsLogRequestStart, $request);
		}
		// the request list is not empty, so the loop asserted something
		$this->assertNotEmpty($this->_pSDKWrapper->getRequestArray());
	}

	public function testCreateAgentsLogWithOnlyOriginContact()
	{
		$this->addActivityFieldsResponseToSKDWrapper($this->getActivityFieldRecords());
		$pDataFormConfiguration = new DataFormConfiguration();
		$pDataFormConfiguration->setOriginContact('Bauschild');
		$this->expectAgentsLog('Bauschild', null, null, null, '');

		$this->_pSubject->createAgentsLog($pDataFormConfiguration, 320);

		$this->assertAgentsLogSent('Bauschild', null, null, null, '');
	}

	public function testCreateAgentsLogUsesLastModuleLikeFormSettings()
	{
		$this->addActivityFieldsResponseToSKDWrapper([
			['id' => 'agentsLog', 'type' => '', 'elements' => [
				'label' => 'Activities', 'merkmal' => ['permittedvalues' => ['secret_sale' => 'Secret Sale']]]],
			['id' => 'address', 'type' => '', 'elements' => [
				'label' => 'Address', 'merkmal' => ['permittedvalues' => ['other' => 'Other']],
				'HerkunftKontakt' => ['permittedvalues' => ['Bauschild' => 'Bauschild']]]],
		]);
		$this->addActionKindTypesResponseToSKDWrapper();
		$this->expectAgentsLog('Bauschild', ['other']);

		$this->_pSubject->createAgentsLog($this->createActivityConfiguration('Bauschild', 'secret_sale,other'), 320);

		$this->assertAgentsLogSent('Bauschild', ['other']);
	}

	public function testCreateTaskDropsUsersDeletedInOnOffice()
	{
		$this->addActionKindTypesResponseToSKDWrapper();
		$this->addSupervisorResponsesToSKDWrapper(true);
		$this->expectTask(217, 'tester1', '');

		$this->_pSubject->createTask($this->createTaskConfiguration(217, 'tester1', 'gone'), 320);

		$this->assertContains($this->getTaskRequest(217, 'tester1', ''), $this->_pSDKWrapper->getRequestArray());
	}

	public function testCreateTaskWithTaskTypeDeletedInOnOffice()
	{
		$this->addActionKindTypesResponseToSKDWrapper();

		// onOffice rejects the task with 252, and there is no task without a type
		$this->_pSubject->createTask($this->createTaskConfiguration(999, 'tester1', 'tester2'), 320);

		$taskRequestStart = substr(json_encode([onOfficeSDK::ACTION_ID_CREATE, 'task']), 0, -1);
		foreach ($this->_pSDKWrapper->getRequestArray() as $request) {
			$this->assertStringStartsNotWith($taskRequestStart, $request);
		}
	}

	public function testCreateTaskWithoutTaskTypesFromOnOfficeSendsAsBefore()
	{
		// e.g. missing rights: kinds of action arrive, but no task types
		$actionKindTypes = json_decode(file_get_contents(__DIR__.'/resources/ApiResponseActionKindTypes.json'), true);
		$this->addActionKindTypesResponseToSKDWrapper(array_values(array_filter($actionKindTypes['data']['records'],
			function (array $record): bool { return $record['elements']['key'] !== 'Aufgabe'; })));
		$this->addSupervisorResponsesToSKDWrapper(true);
		$this->expectTask(999, 'tester1', 'tester2');

		$this->_pSubject->createTask($this->createTaskConfiguration(999, 'tester1', 'tester2'), 320);

		$this->assertContains($this->getTaskRequest(999, 'tester1', 'tester2'), $this->_pSDKWrapper->getRequestArray());
	}

	public function testCreateTaskWithoutDataFromOnOfficeSendsAsBefore()
	{
		$this->addActionKindTypesResponseToSKDWrapper([]);
		$this->addSupervisorResponsesToSKDWrapper(false);
		$this->expectTask(999, 'gone', 'tester2');

		$this->_pSubject->createTask($this->createTaskConfiguration(999, 'gone', 'tester2'), 320);

		$this->assertContains($this->getTaskRequest(999, 'gone', 'tester2'), $this->_pSDKWrapper->getRequestArray());
	}

	/**
	 * @return array
	 */
	private function getActivityFieldRecords(): array
	{
		return [
			['id' => 'agentsLog', 'type' => '', 'elements' => [
				'label' => 'Activities', 'merkmal' => ['permittedvalues' => ['secret_sale' => 'Secret Sale']]]],
			['id' => 'address', 'type' => '', 'elements' => [
				'label' => 'Address', 'HerkunftKontakt' => ['permittedvalues' => ['Bauschild' => 'Bauschild']]]],
		];
	}

	/**
	 * @param array|null $records null for the kinds of action of the fixture
	 */
	private function addActionKindTypesResponseToSKDWrapper(?array $records = null)
	{
		$response = json_decode(file_get_contents(__DIR__.'/resources/ApiResponseActionKindTypes.json'), true);
		if ($records !== null) {
			$response['data']['records'] = $records;
		}
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_GET, 'actionkindtypes', '',
			['lang' => Language::getDefault()], null, $response);
	}

	/**
	 * @param bool $withUsers false for a response without users
	 */
	private function addSupervisorResponsesToSKDWrapper(bool $withUsers)
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_GET, 'fields', '', [
			'labels' => true,
			'showContent' => true,
			'showTable' => true,
			'fieldList' => ['benutzer'],
			'language' => Language::getDefault(),
			'modules' => [onOfficeSDK::MODULE_ESTATE],
			'realDataTypes' => true,
		], null, json_decode(file_get_contents(__DIR__.'/resources/ApiResponseSupervisorFields.json'), true));
		$users = json_decode(file_get_contents(__DIR__.'/resources/ApiResponseListSupervisors.json'), true);
		if (!$withUsers) {
			$users['data']['records'] = [];
		}
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_GET, 'users', '', [], null, $users);
	}

	/**
	 * @param int $taskType
	 * @param string $responsibility
	 * @param string $processor
	 * @return DataFormConfiguration
	 */
	private function createTaskConfiguration(int $taskType, string $responsibility, string $processor): DataFormConfiguration
	{
		$pDataFormConfiguration = new DataFormConfiguration();
		$pDataFormConfiguration->setTaskType($taskType);
		$pDataFormConfiguration->setTaskStatus(1);
		$pDataFormConfiguration->setTaskPriority(3);
		$pDataFormConfiguration->setTaskResponsibility($responsibility);
		$pDataFormConfiguration->setTaskProcessor($processor);
		$pDataFormConfiguration->setTaskSubject('Task subject');
		return $pDataFormConfiguration;
	}

	/**
	 * @param int $taskType
	 * @param string $responsibility
	 * @param string $processor
	 * @return array
	 */
	private function getTaskParameters(int $taskType, string $responsibility, string $processor): array
	{
		return [
			'data' => [
				'Prio' => 3,
				'Verantwortung' => $responsibility,
				'Art' => $taskType,
				'Status' => 1,
				'Bearbeiter' => $processor,
				'Betreff' => 'Task subject',
				'Aufgabe' => '',
			],
			'relatedAddressId' => 320,
		];
	}

	/**
	 * @param int $taskType
	 * @param string $responsibility
	 * @param string $processor
	 */
	private function expectTask(int $taskType, string $responsibility, string $processor)
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'task', '',
			$this->getTaskParameters($taskType, $responsibility, $processor), null,
			json_decode(file_get_contents(__DIR__.'/resources/ApiResponseCreateTask.json'), true));
	}

	/**
	 * @param int $taskType
	 * @param string $responsibility
	 * @param string $processor
	 * @return string
	 */
	private function getTaskRequest(int $taskType, string $responsibility, string $processor): string
	{
		return json_encode([onOfficeSDK::ACTION_ID_CREATE, 'task', '',
			$this->getTaskParameters($taskType, $responsibility, $processor), null]);
	}

	/**
	 * @param string $originContact
	 * @param string $characteristic
	 * @return DataFormConfiguration
	 */
	private function createActivityConfiguration(string $originContact, string $characteristic): DataFormConfiguration
	{
		$pDataFormConfiguration = new DataFormConfiguration();
		$pDataFormConfiguration->setActionKind('Termin');
		$pDataFormConfiguration->setActionType('Besichtigung');
		$pDataFormConfiguration->setOriginContact($originContact);
		$pDataFormConfiguration->setCharacteristic($characteristic);
		$pDataFormConfiguration->setRemark('comment');
		return $pDataFormConfiguration;
	}

	/**
	 * @param array $records
	 */
	private function addActivityFieldsResponseToSKDWrapper(array $records)
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_GET, 'fields', '', [
			'labels' => true,
			'language' => Language::getDefault(),
			'fieldList' => ['merkmal', 'HerkunftKontakt'],
			'modules' => ['agentsLog', 'address'],
		], null, [
			'data' => ['meta' => ['cntabsolute' => null], 'records' => $records],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		]);
	}

	/**
	 * @param string|null $originContact
	 * @param array|null $features
	 * @param string|null $actionKind
	 * @param string|null $actionType
	 * @param string $note
	 * @return array
	 */
	private function getAgentsLogParameters($originContact, $features, $actionKind, $actionType, string $note): array
	{
		return [
			'addressids' => [320],
			'actionkind' => $actionKind,
			'actiontype' => $actionType,
			'origincontact' => $originContact,
			'features' => $features,
			'note' => $note,
		];
	}

	/**
	 * @param string|null $originContact
	 * @param array|null $features
	 * @param string|null $actionKind
	 * @param string|null $actionType
	 * @param string $note
	 */
	private function expectAgentsLog($originContact, $features, $actionKind = 'Termin', $actionType = 'Besichtigung',
		string $note = 'comment')
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'agentslog', '',
			$this->getAgentsLogParameters($originContact, $features, $actionKind, $actionType, $note), null,
			json_decode(file_get_contents(__DIR__.'/resources/FormPostContact/ApiResponseCreateAgentLog.json'), true));
	}

	/**
	 * @param string|null $originContact
	 * @param array|null $features
	 * @param string|null $actionKind
	 * @param string|null $actionType
	 * @param string $note
	 */
	private function assertAgentsLogSent($originContact, $features, $actionKind = 'Termin', $actionType = 'Besichtigung',
		string $note = 'comment')
	{
		$expectedRequest = json_encode([onOfficeSDK::ACTION_ID_CREATE, 'agentslog', '',
			$this->getAgentsLogParameters($originContact, $features, $actionKind, $actionType, $note), null]);
		$this->assertContains($expectedRequest, $this->_pSDKWrapper->getRequestArray());
	}

	public function testGetUserByAddressId()
	{
		$this->configureSDKWrapperMockerForLinkedUser(4711, 3, 'testUserName');

		$expectation = ['id' => '3', 'username' => 'testUserName'];
		$this->assertEquals($expectation, $this->_pSubject->getUserByAddressId(4711));
	}


	/**
	 * No user carries this address - the caller falls back to the email match.
	 */

	public function testGetUserByAddressIdWithoutLinkedUserReturnsEmptyArray()
	{
		$this->configureSDKWrapperMockerForLinkedUser(4711, 3, 'testUserName');
		$this->configureSDKWrapperMockerForUnlinkedAddress(4712);

		$this->assertEquals([], $this->_pSubject->getUserByAddressId(4712));
	}


	/**
	 * No request is worth sending for an address that doesn't exist.
	 */

	public function testGetUserByAddressIdWithoutAddressIdReturnsEmptyArray()
	{
		$this->assertEquals([], $this->_pSubject->getUserByAddressId(0));
	}


	/**
	 * @param int $addressId
	 * @param int $userId
	 * @param string $userName
	 */

	private function configureSDKWrapperMockerForLinkedUser(int $addressId, int $userId, string $userName)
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

		$this->addReadUserByAddressIdResponseToSKDWrapper($addressId, $response);
	}


	/**
	 * @param int $addressId
	 */

	private function configureSDKWrapperMockerForUnlinkedAddress(int $addressId)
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

		$this->addReadUserByAddressIdResponseToSKDWrapper($addressId, $response);
	}


	/**
	 * @param int $addressId
	 * @param array $response
	 */

	private function addReadUserByAddressIdResponseToSKDWrapper(int $addressId, array $response)
	{
		$this->addReadUserResponseToSKDWrapper(
			['adrId:adressen.ID' => [['op' => '=', 'val' => $addressId]]], $response);
	}


	/**
	 *
	 */

	public function testGetUserByEmail()
	{
		$this->configureSDKWrapperMockerForUserByEmail('advisor@my-onoffice.com', 3, 'testUserName');

		$expectation = ['id' => '3', 'username' => 'testUserName'];
		$this->assertEquals($expectation, $this->_pSubject->getUserByEmail('advisor@my-onoffice.com'));
	}


	/**
	 *
	 */

	public function testGetUserByEmailUnknownEmailReturnsEmptyArray()
	{
		$this->configureSDKWrapperMockerForUnknownEmail('nobody@my-onoffice.com');

		$this->assertEquals([], $this->_pSubject->getUserByEmail('nobody@my-onoffice.com'));
	}


	/**
	 * Without the right to read the 'user' resource the email is matched in the 'users' list.
	 */

	public function testGetUserByEmailWithoutUserReadRight()
	{
		$this->addReadUserResponseToSKDWrapper(['email' => [['op' => '=', 'val' => 'Advisor@my-onoffice.com']]],
			$this->getMissingUserReadRightResponse());
		$this->mockUsersList($this->_pSDKWrapper, 3, 'testUserName', 'advisor@my-onoffice.com');

		$expectation = ['id' => '3', 'username' => 'testUserName'];
		$this->assertEquals($expectation, $this->_pSubject->getUserByEmail('Advisor@my-onoffice.com'));
	}


	/**
	 *
	 */

	private function configureSDKWrapperMockerForUserByEmail(string $email, int $userId, string $userName)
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

		$this->addReadUserResponseToSKDWrapper(['email' => [['op' => '=', 'val' => $email]]], $response);
	}

	/**
	 * @param string $email
	 */

	private function configureSDKWrapperMockerForUnknownEmail(string $email)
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

		$this->addReadUserResponseToSKDWrapper(['email' => [['op' => '=', 'val' => $email]]], $response);
	}

	/**
	 * @param array $filter
	 * @param array $response
	 */

	private function addReadUserResponseToSKDWrapper(array $filter, array $response)
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_READ, 'user', '', [
			'data' => ['Nr', 'Name'],
			'filter' => $filter,
			'listlimit' => 1,
		], null, $response);
	}

		/**
	 *
	 */

	private function configureSDKWrapperMockerForAddressCreationWithContactType(int $id, array $contactTypes = ['Admin'])
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [
					['id' => $id, 'type' => 'address', 'elements' => []],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->addCreateAddressResponseToSKDWrapperWithContactType($response, $contactTypes);
	}


	/**
	 *
	 */

	private function configureSDKWrapperMockerForAddressCreation(int $id)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [
					['id' => $id, 'type' => 'address', 'elements' => []],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->addCreateAddressResponseToSKDWrapper($response);
	}

	/**
	 *
	 */

	private function configureSDKWrapperMockerForAddressCreationWithSupervisor(int $id)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [
					['id' => $id, 'type' => 'address', 'elements' => []],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->addCreateAddressResponseToSKDWrapperWithSupervisor($response);
	}

	/**
	 * Same address creation, but with the duplicate check on - the parameters the mocker matches
	 * on then carry noOverrideByDuplicate.
	 *
	 * @param int $id
	 */

	private function configureSDKWrapperMockerForDuplicateAddressWithSupervisor(int $id)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [
					['id' => $id, 'type' => 'address', 'elements' => []],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'address', '', [
			'testaddressfield1varchar' => 'testValue',
			'testaddressfield1multiselect' => ['hut','tut'],
			'checkDuplicate' => true,
			'noOverrideByDuplicate' => true,
			'ArtDaten' => ['Admin'],
			'Benutzer' => 'testUserName',
		], null, $response);
	}

	/**
	 * @param int $addressId
	 * @param string $userId
	 */

	private function configureSDKWrapperMockerForSupervisorRelation(int $addressId, string $userId)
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

		$this->addSupervisorRelationResponseToSKDWrapper($addressId, $userId, $response);
	}

	/**
	 * @param int $addressId
	 * @param string $userId
	 */

	private function configureSDKWrapperMockerForFailingSupervisorRelation(int $addressId, string $userId)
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

		$this->addSupervisorRelationResponseToSKDWrapper($addressId, $userId, $response);
	}

	/**
	 * @param int $addressId parent record
	 * @param string $userId child record
	 * @param array $response
	 */

	private function addSupervisorRelationResponseToSKDWrapper(int $addressId, string $userId,
		array $response)
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'relation', '', [
			'relationtype' => onOfficeSDK::RELATION_TYPE_ADDRESS_USER_OFFICER,
			'parentid' => $addressId,
			'childid' => $userId,
		], null, $response);
	}

	/**
	 *
	 * @param array $response
	 *
	 */

	private function addCreateAddressResponseToSKDWrapper(array $response)
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'address', '', [
			'testaddressfield1varchar' => 'testValue',
			'testaddressfield1multiselect' => ['hut','tut'],
			'checkDuplicate' => false
		], null, $response);
	}

	private function addCreateAddressResponseToSKDWrapperWithContactType(array $response, array $contactTypes)
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'address', '', [
			'testaddressfield1varchar' => 'testValue',
			'testaddressfield1multiselect' => ['hut','tut'],
			'checkDuplicate' => false,
			'ArtDaten' => $contactTypes
		], null, $response);
	}

	private function addCreateAddressResponseToSKDWrapperWithSupervisor(array $response)
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'address', '', [
			'testaddressfield1varchar' => 'testValue',
			'testaddressfield1multiselect' => ['hut','tut'],
			'checkDuplicate' => false,
			'ArtDaten' => ['Admin'],
			"Benutzer" => "testUserName"
		], null, $response);
	}

	private function readEstateResponseToSKDWrapperWithEstateId(array $response)
	{
		$parameters = [
			'filter' => ['Id' => [['op' => '=', 'val' => 1]]],
			'data' => array('benutzer'),
		];

		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_READ, 'estate', '', $parameters, null, $response);
	}

	/**
	 *
	 */

	public function testGetMessageDuplicateAddressData()
	{
		$this->configureSDKWrapperMockerForAddressCreationCheckDuplicate(1);
		$this->configureSDKWrapperMockerForReadAddressById();
		$this->configureSDKWrapperMockerForReadLatestAddress();
		$pFormData = $this->createFormDataForAddress();
		$result = $this->_pSubject->getMessageDuplicateAddressData($pFormData, 1, 1);
		$expectResult = "\n\n\nAttention: Duplicate detected! This data is similar to existing data records. Please take a moment to check for duplicates and decide whether updates are required.\n";
        $expectResult .= "\nExisting data record:\n--------------------------------------------------\nFirst name: Test\nName: Data duplicate\nEmail: test@gmail.com\n";
        $expectResult .= "\nHow to search and update duplicates in onOffice enterprise:\nhttps://de.enterprisehilfe.onoffice.com/help_entries/dubletten/?lang=en\n";

		$this->assertEquals($expectResult, $result);
	}

	/**
	 *
	 */
	public function testGetLatestAddressIdInOnOfficeEnterprise()
	{
		$this->configureSDKWrapperMockerForReadLatestAddress();
		$result = $this->_pSubject->getLatestAddressIdInOnOfficeEnterprise();
		$this->assertEquals(1, $result);
	}

	/**
	 *
	 * @return FormData
	 *
	 */
	private function createFormDataForAddress(): FormData
	{
		$dataDuplicate = ['vorname' => 'Test', 'name' => 'Data duplicate', 'email' => 'test@gmail.com', 'gdprcheckbox' => 'y', 'newsletter' => 'y'];
		$pDataFormConfiguration = new DataFormConfiguration();
		$pDataFormConfiguration->addInput('vorname', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('name', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('email', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('gdprcheckbox', onOfficeSDK::MODULE_ADDRESS);
		$pDataFormConfiguration->addInput('newsletter', onOfficeSDK::MODULE_ADDRESS);
		$pFormData = new FormData($pDataFormConfiguration, 1);
		$pFormData->setValues($dataDuplicate);
		return $pFormData;
	}

	/**
	 *
	 * @param array $response
	 *
	 */
	private function addCreateAddressForCheckDuplicateResponseToSKDWrapper(array $response)
	{
		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_CREATE, 'address', '', [
			'checkDuplicate' => true,
			'noOverrideByDuplicate' => true,
			'ArtDaten' => 'Admin',
			"Benutzer" => "test User",
			"email" => "test@gmail.com",
			"gdprcheckbox" => 'y',
			"newsletter" => 'y'
		], null, $response);
	}

	/**
	 * @param int $id
	 */
	private function configureSDKWrapperMockerForAddressCreationCheckDuplicate(int $id)
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:create',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => false,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => null],
				'records' => [
					['id' => $id, 'type' => 'address', 'elements' => []],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->addCreateAddressForCheckDuplicateResponseToSKDWrapper($response);
	}

	/**
	 * @param array $response
	 */
	private function readAddressResponseToSKDWrapperWithAddressId(array $response)
	{
		$parameters = [
			'data' => array('vorname', 'name', 'email', 'DSGVOStatus'),
			'outputlanguage' => 'ENG',
			'formatoutput' => true,
		];

		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_READ, 'address', '1', $parameters, null, $response);
	}

	/**
	 *
	 */
	private function configureSDKWrapperMockerForReadAddressById()
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:read',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => true,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => 2],
				'records' => [
					[
						'id' => 1,
						'type' => 'address',
						'elements' => ['id' => 1, 'vorname' => 'Test', 'name' => 'Data duplicate', 'email' => 'test@gmail.com']
					],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->readAddressResponseToSKDWrapperWithAddressId($response);
	}

	/**
	 * @param array $response
	 */
	private function readLatestAddressResponseToSKDWrapperWithAddress(array $response)
	{
		$parameters = [
			'sortby' => 'KdNr',
			'sortorder' => 'DESC',
			'listlimit' => 1
		];

		$this->_pSDKWrapper->addResponseByParameters(onOfficeSDK::ACTION_ID_READ, 'address', '', $parameters, null, $response);
	}

	/**
	 *
	 */
	private function configureSDKWrapperMockerForReadLatestAddress()
	{
		$response = [
			'actionid' => 'urn:onoffice-de-ns:smart:2.5:smartml:action:read',
			'resourceid' => '',
			'resourcetype' => 'address',
			'cacheable' => true,
			'identifier' => '',
			'data' => [
				'meta' => ['cntabsolute' => 2],
				'records' => [
					[
						'id' => 1,
						'type' => 'address',
						'elements' => []
					],
				],
			],
			'status' => ['errorcode' => 0, 'message' => 'OK'],
		];

		$this->readLatestAddressResponseToSKDWrapperWithAddress($response);
	}
}
