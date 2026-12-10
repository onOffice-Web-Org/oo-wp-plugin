<?php
/**
 *
 *    Copyright (C) 2016 onOffice Software AG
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

/**
 *
 * @url http://www.onoffice.de
 * @copyright 2003-2015, onOffice(R) Software AG
 *
 */

namespace onOffice\WPlugin\Cache;

use onOffice\SDK\Cache\onOfficeSDKCache;
use onOffice\WPlugin\WP\WpdbReadCacheProxy;
use wpdb;

/**
 *
 */

class DBCache
	implements onOfficeSDKCache
{
	/** @var wpdb */
	private $_pWpdb = null;

	/** @var array */
	private $_options = array();


	/**
	 *
	 * @param array $options
	 * @global wpdb $wpdb
	 *
	 */

	public function __construct(array $options, $pWpdb = null)
	{
		$this->_pWpdb = $pWpdb ?? WpdbReadCacheProxy::getWpdb();
		$this->_options = $options;
	}


	/**
	 *
	 * @return int UNIX Timestamp
	 *
	 */

	private function getCacheMaxAge()
	{
		$onofficeSettingsCache = get_option('onoffice-settings-duration-cache');
		$interval = $this->_options['ttl'];
		if (!empty($onofficeSettingsCache)) {
			$interval = wp_get_schedules()[$onofficeSettingsCache]["interval"] ?? $interval;
		}

		return time() - $interval;
	}


	/**
	 *
	 * @param array $parameters
	 * @return string
	 *
	 */

	private function getParametersHashed( array $parameters )
	{
		$parametersSerialized = $this->getParametersSerialized( $parameters );
		// Exact frontend responses must also distinguish pagination, sorting and requested fields.
		if(isset($parameters['parameters']['listname']) && !isset($parameters['parameters']['params_list_cache']))
		{
			$hashParts = [
				$parameters['parameters']['listname'],
				intval($parameters['parameters']['formatoutput']),
				$parameters['parameters']['outputlanguage'],
			];

			$filter = $parameters['parameters']['filter'] ?? [];
			if (is_array($filter) && count($filter) > 0) {
				$hashParts[] = serialize($filter);
			}

			$parametersSerialized = implode('|', $hashParts);
		}
		return md5( $parametersSerialized );
	}


	/**
	 *
	 * @param array $parameters
	 * @return string
	 *
	 */

	private function getParametersSerialized( array $parameters )
	{
		ksort( $parameters );
		$parametersSerialized = serialize( $parameters );
		return $parametersSerialized;
	}


	/**
	 *
	 * @param array $parameters
	 * @return string
	 *
	 */

	public function getHttpResponseByParameterArray( array $parameters )
	{
		$parametersHashed = $this->getParametersHashed( $parameters );
		$cacheMaxAge = $this->getCacheMaxAge();

		$record = $this->_pWpdb->get_var( $this->_pWpdb->prepare( "
				SELECT cache_response
				FROM {$this->_pWpdb->prefix}oo_plugin_cache
				WHERE cache_parameters_hashed = %s AND UNIX_TIMESTAMP(cache_created) > %d
				", $parametersHashed, $cacheMaxAge )
		);

		return $record;
	}

	/**
	 *
	 * @param array $parameters
	 * @param string $value
	 * @return bool
	 */
	public function write( array $parameters, $value )
	{
		$parametersHashed = $this->getParametersHashed( $parameters );
		$parametersSerialized = $this->getParametersSerialized( $parameters );

		return $this->_pWpdb->replace(
			"{$this->_pWpdb->prefix}oo_plugin_cache", [
				'cache_parameters' => $parametersSerialized,
				'cache_parameters_hashed' => $parametersHashed,
				'cache_response' => $value,
			], ['%s', '%s', '%s']) > 0;
	}


	/**
	 *
	 */

	public function cleanup()
	{
		$cacheMaxAge = $this->getCacheMaxAge();
		$this->_pWpdb->query( $this->_pWpdb->prepare( "
				DELETE
				FROM {$this->_pWpdb->prefix}oo_plugin_cache
				WHERE UNIX_TIMESTAMP(cache_created) < %d
				", $cacheMaxAge )
		);
	}


	/**
	 * Deletes every entry, unconditionally.
	 *
	 * This used to delegate to cleanup() with a TTL of 0, which deletes
	 * "WHERE UNIX_TIMESTAMP(cache_created) < time()". Entries written in the same
	 * second compare equal rather than less and therefore survived - so a manual
	 * "clear cache" left behind whatever the site had just cached.
	 */
	public function clearAll()
	{
		$this->_pWpdb->query( "DELETE FROM {$this->_pWpdb->prefix}oo_plugin_cache" );
	}
}
