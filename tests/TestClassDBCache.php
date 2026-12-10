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

use onOffice\WPlugin\Cache\DBCache;
use onOffice\WPlugin\Installer\DatabaseChanges;
use onOffice\WPlugin\WP\WPOptionWrapperTest;
use ReflectionMethod;
use WP_UnitTestCase;


/**
 *
 * @covers onOffice\WPlugin\Cache\DBCache
 *
 */

class TestClassDBCache
	extends WP_UnitTestCase
{
	public function set_up()
	{
		parent::set_up();
		global $wpdb;
		$pDbChanges = new DatabaseChanges(new WPOptionWrapperTest(), $wpdb);
		$getCreateQueryCache = new ReflectionMethod(DatabaseChanges::class, 'getCreateQueryCache');
		$getCreateQueryCache->setAccessible(true);
		$createTable = str_replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', $getCreateQueryCache->invoke($pDbChanges));
		$wpdb->query($createTable);
	}

	/**
	 * clearAll() used to run cleanup() with a TTL of 0, which deletes
	 * "WHERE UNIX_TIMESTAMP(cache_created) < time()". Entries written in the same
	 * second as the click compare equal, not less, and therefore survived a manual
	 * "clear cache" - the exact complaint that started this investigation.
	 */
	public function testClearAllRemovesEntriesWrittenInTheSameSecond()
	{
		global $wpdb;
		$table = $wpdb->prefix . 'oo_plugin_cache';
		$pCache = new DBCache(['ttl' => 3600]);

		$pCache->write(['parameters' => ['a' => 1]], 'first');
		$pCache->write(['parameters' => ['b' => 2]], 'second');
		$this->assertSame('2', $wpdb->get_var("SELECT COUNT(*) FROM $table"));

		$pCache->clearAll();

		$this->assertSame('0', $wpdb->get_var("SELECT COUNT(*) FROM $table"));
	}


	public function testClearAllRemovesEntriesRegardlessOfCacheDurationSetting()
	{
		global $wpdb;
		$table = $wpdb->prefix . 'oo_plugin_cache';
		update_option('onoffice-settings-duration-cache', 'six_hours');
		$pCache = new DBCache(['ttl' => 3600]);

		$pCache->write(['parameters' => ['c' => 3]], 'third');
		$pCache->clearAll();

		$this->assertSame('0', $wpdb->get_var("SELECT COUNT(*) FROM $table"));
	}

	/** @dataProvider exactRequestVariations */
	public function testExactListRequestsHaveSeparateCacheKeys(array $variation)
	{
		$pCache = new DBCache(['ttl' => 3600]);
		$pMethod = new ReflectionMethod(DBCache::class, 'getParametersHashed');
		$pMethod->setAccessible(true);
		$base = [
			'listname' => 'test',
			'formatoutput' => true,
			'outputlanguage' => 'DEU',
			'listlimit' => 500,
		];
		$exact = $base + ['params_list_cache' => $base, 'listoffset' => 0, 'sortorder' => 'ASC'];

		$this->assertNotSame(
			$pMethod->invoke($pCache, ['parameters' => $exact]),
			$pMethod->invoke($pCache, ['parameters' => array_replace($exact, $variation)])
		);
		$this->assertNotSame(
			$pMethod->invoke($pCache, ['parameters' => $base]),
			$pMethod->invoke($pCache, ['parameters' => $exact])
		);
	}

	public function exactRequestVariations(): array
	{
		return [
			'offset' => [['listoffset' => 16]],
			'limit' => [['listlimit' => 16]],
			'sort' => [['sortorder' => 'DESC']],
			'fields' => [['data' => ['Id', 'objekttitel']]],
		];
	}

	public function testCacheMaxAgeWithUnknownScheduleUsesTtl()
	{
		update_option('onoffice-settings-duration-cache', 'unknown_schedule');
		$pCache = new DBCache(['ttl' => 3600]);
		$getCacheMaxAge = new ReflectionMethod(DBCache::class, 'getCacheMaxAge');
		$getCacheMaxAge->setAccessible(true);

		$this->assertEqualsWithDelta(time() - 3600, $getCacheMaxAge->invoke($pCache), 2);
	}


	/**
	 * Different filters should produce different cache keys.
	 * Before the fix, only the Id filter was included in the hash.
	 */
	public function testGetParametersHashed_differentFiltersDifferentKeys()
	{
		$pDBCache = new DBCache(['ttl' => 3600]);
		$method = new ReflectionMethod(DBCache::class, 'getParametersHashed');
		$method->setAccessible(true);

		$paramsA = [
			'parameters' => [
				'listname' => 'test',
				'formatoutput' => true,
				'outputlanguage' => 'ENG',
				'filter' => [
					'kaufpreis' => [['op' => '>=', 'val' => 100000]],
				],
			],
		];

		$paramsB = [
			'parameters' => [
				'listname' => 'test',
				'formatoutput' => true,
				'outputlanguage' => 'ENG',
				'filter' => [
					'kaufpreis' => [['op' => '>=', 'val' => 200000]],
				],
			],
		];

		$keyA = $method->invoke($pDBCache, $paramsA);
		$keyB = $method->invoke($pDBCache, $paramsB);

		$this->assertNotEquals($keyA, $keyB);
	}


	/**
	 * Same listname, formatoutput, language, and filter should produce the same cache key.
	 */
	public function testGetParametersHashed_sameParamsSameKey()
	{
		$pDBCache = new DBCache(['ttl' => 3600]);
		$method = new ReflectionMethod(DBCache::class, 'getParametersHashed');
		$method->setAccessible(true);

		$params = [
			'parameters' => [
				'listname' => 'test',
				'formatoutput' => true,
				'outputlanguage' => 'ENG',
				'filter' => [
					'kaufpreis' => [['op' => '>=', 'val' => 100000]],
				],
			],
		];

		$key1 = $method->invoke($pDBCache, $params);
		$key2 = $method->invoke($pDBCache, $params);

		$this->assertEquals($key1, $key2);
	}


	/**
	 * Adding a geo filter should change the cache key.
	 */
	public function testGetParametersHashed_geoFilterChangesKey()
	{
		$pDBCache = new DBCache(['ttl' => 3600]);
		$method = new ReflectionMethod(DBCache::class, 'getParametersHashed');
		$method->setAccessible(true);

		$paramsWithoutGeo = [
			'parameters' => [
				'listname' => 'test',
				'formatoutput' => true,
				'outputlanguage' => 'ENG',
				'filter' => [
					'kaufpreis' => [['op' => '>=', 'val' => 100000]],
				],
			],
		];

		$paramsWithGeo = [
			'parameters' => [
				'listname' => 'test',
				'formatoutput' => true,
				'outputlanguage' => 'ENG',
				'filter' => [
					'kaufpreis' => [['op' => '>=', 'val' => 100000]],
					'geo' => [['op' => 'geo', 'val' => 10, 'loc' => '7.0,51.0']],
				],
			],
		];

		$keyWithoutGeo = $method->invoke($pDBCache, $paramsWithoutGeo);
		$keyWithGeo = $method->invoke($pDBCache, $paramsWithGeo);

		$this->assertNotEquals($keyWithoutGeo, $keyWithGeo);
	}


	/**
	 * Empty filter array should produce a different key than a populated filter.
	 */
	public function testGetParametersHashed_emptyFilterDifferentFromPopulatedFilter()
	{
		$pDBCache = new DBCache(['ttl' => 3600]);
		$method = new ReflectionMethod(DBCache::class, 'getParametersHashed');
		$method->setAccessible(true);

		$paramsEmptyFilter = [
			'parameters' => [
				'listname' => 'test',
				'formatoutput' => true,
				'outputlanguage' => 'ENG',
				'filter' => [],
			],
		];

		$paramsPopulatedFilter = [
			'parameters' => [
				'listname' => 'test',
				'formatoutput' => true,
				'outputlanguage' => 'ENG',
				'filter' => [
					'kaufpreis' => [['op' => '>=', 'val' => 100000]],
				],
			],
		];

		$keyEmpty = $method->invoke($pDBCache, $paramsEmptyFilter);
		$keyPopulated = $method->invoke($pDBCache, $paramsPopulatedFilter);

		$this->assertNotEquals($keyEmpty, $keyPopulated);
	}


	/**
	 * Without listname, falls back to full serialization.
	 */
	public function testGetParametersHashed_withoutListnameUsesFullSerialization()
	{
		$pDBCache = new DBCache(['ttl' => 3600]);
		$method = new ReflectionMethod(DBCache::class, 'getParametersHashed');
		$method->setAccessible(true);

		$params = [
			'parameters' => [
				'formatoutput' => true,
				'outputlanguage' => 'ENG',
			],
		];

		$key = $method->invoke($pDBCache, $params);

		$this->assertNotEmpty($key);
		$this->assertIsString($key);
		$this->assertEquals(32, strlen($key));
	}
}