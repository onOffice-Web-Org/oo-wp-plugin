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

namespace onOffice\WPlugin\Field\DefaultValue;

use onOffice\WPlugin\Field\DefaultValue\Exception\DefaultValueDeleteException;
use onOffice\WPlugin\WP\WpdbReadCacheProxy;
use wpdb;


/**
 *
 */

class DefaultValueDelete
{
	/** @var wpdb|WpdbReadCacheProxy */
	private $_pWPDB;

	/**
	 * @param wpdb|WpdbReadCacheProxy $pWPDB
	 */
	public function __construct(wpdb|WpdbReadCacheProxy $pWPDB)
	{
		$this->_pWPDB = $pWPDB;
	}

	/**
	 * @param int $formId
	 * @param array $fieldNames
	 * @throws DefaultValueDeleteException
	 */
	public function deleteByFormIdAndFieldNames(int $formId, array $fieldNames)
	{
		if ($fieldNames === []) {
			return;
		}

		$query = $this->getBaseDeleteQuery()." WHERE "
			."{$this->_pWPDB->prefix}oo_plugin_fieldconfig_form_defaults.form_id = '".esc_sql($formId)."' AND "
			."{$this->_pWPDB->prefix}oo_plugin_fieldconfig_form_defaults.fieldname IN('"
			.implode("', '", esc_sql($fieldNames))
			."')";

		if (false === $this->_pWPDB->query($query)) {
			throw new DefaultValueDeleteException();
		}
	}

	/**
	 * @param int $defaultId
	 * @throws DefaultValueDeleteException
	 */
	public function deleteSingleDefaultValueById(int $defaultId)
	{
		$query = $this->getBaseDeleteQuery()." WHERE "
			."{$this->_pWPDB->prefix}oo_plugin_fieldconfig_form_defaults.defaults_id = %d";

		if (!$this->_pWPDB->query($this->_pWPDB->prepare($query, $defaultId))) {
			throw new DefaultValueDeleteException();
		}
	}

	/**
	 * @param int $formId
	 * @param string $fieldname
	 * @throws DefaultValueDeleteException
	 */
	public function deleteSingleDefaultValueByFieldname(int $formId, string $fieldname, ?string $locale = null)
	{
		$query = $this->getBaseDeleteQuery()." WHERE "
			."{$this->_pWPDB->prefix}oo_plugin_fieldconfig_form_defaults.form_id = %d AND "
			."{$this->_pWPDB->prefix}oo_plugin_fieldconfig_form_defaults.fieldname = %s AND "
			."{$this->_pWPDB->prefix}oo_plugin_fieldconfig_form_defaults.locale = %s";

		if (false === $this->_pWPDB->query($this->_pWPDB->prepare($query, $formId, $fieldname, $locale))) {
			throw new DefaultValueDeleteException();
		}
	}

	/**
	 * @return string
	 */
	private function getBaseDeleteQuery(): string
	{
		$prefix = $this->_pWPDB->prefix;
		return "DELETE {$prefix}oo_plugin_fieldconfig_form_defaults, {$prefix}oo_plugin_fieldconfig_form_defaults_values "
			."FROM {$prefix}oo_plugin_fieldconfig_form_defaults "
			."INNER JOIN {$prefix}oo_plugin_fieldconfig_form_defaults_values "
			."ON {$prefix}oo_plugin_fieldconfig_form_defaults.defaults_id = {$prefix}oo_plugin_fieldconfig_form_defaults_values.defaults_id";
	}
}
