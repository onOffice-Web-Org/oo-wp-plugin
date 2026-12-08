<?php

/**
 *
 *    Copyright (C) 2024 onOffice GmbH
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

declare(strict_types=1);

namespace onOffice\WPlugin\Field;

use onOffice\WPlugin\Vendor\DI\Container;
use onOffice\WPlugin\Vendor\DI\ContainerBuilder;
use onOffice\SDK\onOfficeSDK;
use onOffice\WPlugin\Language;
use onOffice\WPlugin\Types\Field;
use onOffice\WPlugin\Record\RecordManager;

use onOffice\WPlugin\Field\CustomLabel\CustomLabelRead;
use onOffice\WPlugin\Record\RecordManagerReadListViewAddress;

/**
 *
 * @url http://www.onoffice.de
 * @copyright 2003-2024, onOffice(R) GmbH
 *
 */
class FieldModuleCollectionDecoratorCustomLabelAddress
	extends FieldModuleCollectionDecoratorAbstract
{
	/** @var Container */
	private $_pContainer;

	/** @var array */
	private $_fieldCustomLabels = [];

	/**
	 * @param FieldModuleCollection $pFieldModuleCollection
	 * @param mixed $formName
	 * @param Container|null $pContainer
	 * @return void
	 */
	public function __construct(FieldModuleCollection $pFieldModuleCollection, string $formName, ?Container $pContainer = null)
	{
		parent::__construct($pFieldModuleCollection);
		$this->_pContainer = $pContainer ?? $this->buildContainer();
		$recordManagerReadAddress = $this->_pContainer->get(RecordManagerReadListViewAddress::class);

		try {
			$results = $recordManagerReadAddress->getRowByName($formName);
		} catch (\Exception $e) {
			return;
		}

		if (empty($results['listview_address_id'])) {
			return;
		}

		$fieldsByFormIds = $recordManagerReadAddress->getFieldconfigByListviewId(intval($results['listview_address_id']));
		$fieldNames = array_column($fieldsByFormIds, 'fieldname');
		$customLabelRead = $this->_pContainer->get(CustomLabelRead::class);
		$lang = $this->_pContainer->get(Language::class);
		$labelsByField = $customLabelRead->readCustomLabelsByFormIdAndFieldNames(
			intval($results['listview_address_id']),
			$fieldNames,
			$lang->getLocale(),
			RecordManager::TABLENAME_FIELDCONFIG_ADDRESS_CUSTOMS_LABELS,
			RecordManager::TABLENAME_FIELDCONFIG_ADDRESS_TRANSLATED_LABELS
		);
		foreach ($labelsByField as $fieldname => $value) {
			if(empty($value)){
				continue;
			}
			$this->_fieldCustomLabels[onOfficeSDK::MODULE_ADDRESS][$fieldname] = $value;
		}
	}

	/**
	 *
	 * @return Field[]
	 *
	 */

	public function getAllFields(): array
	{
		$fields = parent::getAllFields();
		$cloneFields = array();
		foreach ($fields as $key => $field) {
			$cloneFields[$key] = clone $field;
			$module = $cloneFields[$key]->getModule();
			$name = $cloneFields[$key]->getName();
			$label = $this->_fieldCustomLabels[$module][$name] ?? null;

			if ($label !== null) {
				$cloneFields[$key]->setLabel($label);
			}
		}
		return $cloneFields;
	}

	/**
	 * @return Container
	 * @throws \Exception
	 */
	private function buildContainer(): Container
	{
		$pContainerBuilder = new ContainerBuilder;
		$pContainerBuilder->addDefinitions(ONOFFICE_DI_CONFIG_PATH);
		return $pContainerBuilder->build();
	}

	/**
	 *
	 * @return array
	 *
	 */

	public function getFieldCustomLabels(): array
	{
		return $this->_fieldCustomLabels;
	}

}
