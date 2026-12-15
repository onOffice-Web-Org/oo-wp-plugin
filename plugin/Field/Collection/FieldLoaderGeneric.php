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

namespace onOffice\WPlugin\Field\Collection;

use Generator;
use onOffice\SDK\onOfficeSDK;
use onOffice\WPlugin\API\APIClientActionGeneric;
use onOffice\WPlugin\API\APIEmptyResultException;
use onOffice\WPlugin\Language;
use onOffice\WPlugin\Region\Region;
use onOffice\WPlugin\Region\RegionController;
use onOffice\WPlugin\Region\RegionFilter;
use onOffice\WPlugin\SDKWrapper;
use onOffice\WPlugin\Types\FieldTypes;

/**
 *
 */

class FieldLoaderGeneric
	implements FieldLoader
{
	/** contact type hidden from the form settings, it still exists in onOffice */
	const CONTACT_TYPE_SYSTEM_USER = 'Systembenutzer';

	/** @var SDKWrapper */
	private $_pSDKWrapper;

	/** @var RegionController */
	private $_pRegionController;

	/** @var RegionFilter */
	private $_pRegionFilter;

	/** @var bool */
    private $_loadFieldDependencies = false;


	/**
	 * @param SDKWrapper $pSDKWrapper
	 * @param RegionController $pRegionController
	 * @param RegionFilter $pRegionFilter
	 */
	public function __construct(
		SDKWrapper $pSDKWrapper,
		RegionController $pRegionController,
		RegionFilter $pRegionFilter)
	{
		$this->_pSDKWrapper = $pSDKWrapper;
		$this->_pRegionController = $pRegionController;
		$this->_pRegionFilter = $pRegionFilter;
	}

	 /**
     * Enable or disable loading of field dependencies
     * 
     * @param bool $loadDependencies
     * @return self
     */
    public function setLoadFieldDependencies(bool $loadDependencies): self
    {
        $this->_loadFieldDependencies = $loadDependencies;
        return $this;
    }

	/**
	 * @return Generator
	 * @throws APIEmptyResultException
	 */
	public function load(): Generator
	{
		$result = $this->sendRequest();

		foreach ($result as $moduleProperties) {
			$module = $moduleProperties['id'];
			$fieldArray = $moduleProperties['elements'];

			if (isset($fieldArray['label'])) {
				unset($fieldArray['label']);
			}
			$listTypeUnSupported = ['user', 'datei', 'redhint', 'blackhint', 'dividingline'];
			foreach ($fieldArray as $fieldName => $fieldProperties) {
				if (
					($module === onOfficeSDK::MODULE_ADDRESS && $fieldProperties['tablename'] === 'addressFaktura')
					|| in_array($fieldProperties['type'], $listTypeUnSupported)
				) {
					continue;
				}

				if ($module === onOfficeSDK::MODULE_ADDRESS && $fieldName == 'ArtDaten') {
					$permittedValues = $fieldProperties['permittedvalues'];
					unset($permittedValues[self::CONTACT_TYPE_SYSTEM_USER]);
					$fieldProperties['permittedvalues'] = $permittedValues;
				}

				if ( empty( $fieldProperties['content'] ) ) {
					$fieldProperties['content'] = __( 'Special Fields', 'onoffice-for-wp-websites' );
				}

				$fieldProperties['module'] = $module;
				yield $fieldName => $fieldProperties;
			}
		}
	}

	/**
	 * @return array
	 * @throws APIEmptyResultException
	 */
	public function sendRequest(): array
	{
		$parametersGetFieldList = [
			'labels' => true,
			'showContent' => true,
			'showTable' => true,
			'language' => Language::getDefault(),
			'modules' => [onOfficeSDK::MODULE_ADDRESS, onOfficeSDK::MODULE_ESTATE],
			'showfielddependencies' => $this->_loadFieldDependencies,
			'realDataTypes' => true
		];

		$pApiClientActionFields = new APIClientActionGeneric
			($this->_pSDKWrapper, onOfficeSDK::ACTION_ID_GET, 'fields');
		$pApiClientActionFields->setParameters($parametersGetFieldList);
		$pApiClientActionFields->addRequestToQueue()->sendRequests();

		return $pApiClientActionFields->getResultRecords();
	}
}
