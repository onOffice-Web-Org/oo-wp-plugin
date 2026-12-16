<?php

/**
 *
 *    Copyright (C) 2026 onOffice GmbH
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

use onOffice\SDK\internal\ApiCall;
use onOffice\SDK\internal\HttpFetch;
use onOffice\SDK\Cache\onOfficeSDKCache;
use onOffice\WPlugin\Cache\DBCache;
use onOffice\WPlugin\Installer\DatabaseChanges;
use onOffice\WPlugin\WP\WPOptionWrapperTest;
use ReflectionMethod;
use ReflectionProperty;
use WP_UnitTestCase;

/**
 * Cache-key handling in ApiCall::collectOrGatherRequests().
 *
 * A list request carries the parameters the cron warmed the cache with in
 * params_list_cache. The cache is looked up under those, so every page and every
 * search of one list shares the warmed entry and gets its own slice from
 * applyListCacheFiltering(). Duplicate detection must not share that key.
 *
 * Note: SDK/tests/ApiCallTest.php is not part of the phpunit.xml.dist test suite
 * (it neither lives in ./tests/ nor uses the Test prefix), so these live here to
 * actually run in CI.
 *
 * @covers onOffice\SDK\internal\ApiCall
 */
class TestClassApiCall
	extends WP_UnitTestCase
{
	/**
	 * ApiCall::$_inMemoryCache is static, so responses cached by one test would leak
	 * into the next and turn an intended HTTP call into a silent cache hit.
	 *
	 * @before
	 */
	public function resetInMemoryCache()
	{
		$pInMemoryCache = new ReflectionProperty(ApiCall::class, '_inMemoryCache');
		$pInMemoryCache->setAccessible(true);
		$pInMemoryCache->setValue(null, []);
	}


	/**
	 * Two searches on the same list share one cache entry on purpose - the entry the
	 * cron warmed with the list's default filter. Duplicate detection must NOT share
	 * that key: with a single key the second search is mistaken for a duplicate of the
	 * first and served the first search's records, i.e. the wrong estates.
	 */
	public function testDifferentSearchesOnTheSameListAreNotTreatedAsDuplicates()
	{
		$pApiCall = new ApiCall();
		$listCacheParameters = $this->buildListCacheParameters();

		$buy = $this->queueSearch($pApiCall, $listCacheParameters, ['vermarktungsart' => [['op' => 'in', 'val' => ['kauf']]]]);
		$rent = $this->queueSearch($pApiCall, $listCacheParameters, ['vermarktungsart' => [['op' => 'in', 'val' => ['miete']]]]);
		$this->assertNotSame($buy, $rent);

		$pApiCall->sendRequests('someToken', 'someSecret', $this->buildHttpFetch([
			$this->buildRecordsResult([11, 12]),
			$this->buildRecordsResult([21, 22]),
		]), false);

		$this->assertSame([11, 12], $this->recordIds($pApiCall->getResponse($buy)));
		$this->assertSame([21, 22], $this->recordIds($pApiCall->getResponse($rent)));
	}


	/**
	 * Same search queued twice is a real duplicate and must still collapse into one
	 * HTTP action.
	 */
	public function testTheSameSearchQueuedTwiceStillDeduplicates()
	{
		$pApiCall = new ApiCall();
		$listCacheParameters = $this->buildListCacheParameters();
		$search = ['vermarktungsart' => [['op' => 'in', 'val' => ['kauf']]]];

		$first = $this->queueSearch($pApiCall, $listCacheParameters, $search);
		$second = $this->queueSearch($pApiCall, $listCacheParameters, $search);

		$pHttpFetch = $this->buildHttpFetch([$this->buildRecordsResult([11, 12])], $this->once());
		$pApiCall->sendRequests('someToken', 'someSecret', $pHttpFetch, false);

		$this->assertSame([11, 12], $this->recordIds($pApiCall->getResponse($first)));
		$this->assertSame([11, 12], $this->recordIds($pApiCall->getResponse($second)));
	}


	/**
	 * Requests without params_list_cache must behave exactly as before the key split:
	 * both keys are identical, so identical parameters collapse into one HTTP action.
	 */
	public function testIdenticalRequestsWithoutListCacheStillDeduplicate()
	{
		$pApiCall = new ApiCall();
		$parameters = ['data' => ['Id'], 'listlimit' => 10];

		$first = $pApiCall->callByRawData('read', '', null, 'estate', $parameters);
		$second = $pApiCall->callByRawData('read', '', null, 'estate', $parameters);

		$pHttpFetch = $this->buildHttpFetch([$this->buildRecordsResult([7])], $this->once());
		$pApiCall->sendRequests('someToken', 'someSecret', $pHttpFetch, false);

		$this->assertSame([7], $this->recordIds($pApiCall->getResponse($first)));
		$this->assertSame([7], $this->recordIds($pApiCall->getResponse($second)));
	}


	/**
	 * Different requests without params_list_cache stay separate, too.
	 */
	public function testDifferentRequestsWithoutListCacheStaySeparate()
	{
		$pApiCall = new ApiCall();

		$first = $pApiCall->callByRawData('read', '', null, 'estate', ['data' => ['Id'], 'listlimit' => 10]);
		$second = $pApiCall->callByRawData('read', '', null, 'estate', ['data' => ['Id'], 'listlimit' => 20]);

		$pApiCall->sendRequests('someToken', 'someSecret', $this->buildHttpFetch([
			$this->buildRecordsResult([1]),
			$this->buildRecordsResult([2]),
		]), false);

		$this->assertSame([1], $this->recordIds($pApiCall->getResponse($first)));
		$this->assertSame([2], $this->recordIds($pApiCall->getResponse($second)));
	}

	public function testSearchCacheIsReusedAcrossPageLoadsWithoutAWarmedList()
	{
		$pCache = $this->createDatabaseCache();
		$result = $this->buildRecordsResult([11, 12]);
		$result['cacheable'] = true;
		$pHttpFetch = $this->buildHttpFetch([$result], $this->once());

		for ($pageLoad = 0; $pageLoad < 3; $pageLoad++) {
			$this->resetInMemoryCache();
			$pApiCall = new ApiCall();
			$pApiCall->addCache($pCache);
			$id = $this->queueSearch($pApiCall, $this->buildListCacheParameters(),
				['vermarktungsart' => [['op' => 'in', 'val' => ['kauf']]]]);
			$pApiCall->sendRequests('someToken', 'someSecret', $pHttpFetch);

			$this->assertSame([11, 12], $this->recordIds($pApiCall->getResponse($id)));
		}
	}

	public function testPartialSearchResponsesAreNotPersisted()
	{
		global $wpdb;
		$pCache = $this->createDatabaseCache();
		$results = [];
		foreach ([[11, 12], [21, 22]] as $ids) {
			$result = $this->buildRecordsResult($ids);
			$result['cacheable'] = true;
			$result['data']['meta']['cntabsolute'] = 4;
			$results[] = $result;
		}

		foreach ([0, 2, 0, 2] as $offset) {
			$this->resetInMemoryCache();
			$pApiCall = new ApiCall();
			$pApiCall->addCache($pCache);
			$base = $this->buildListCacheParameters();
			$params = $base;
			$params['filter']['vermarktungsart'] = [['op' => 'in', 'val' => ['kauf']]];
			$params['listlimit'] = 2;
			$params['listoffset'] = $offset;
			$params['params_list_cache'] = $base;
			$id = $pApiCall->callByRawData('read', '', null, 'estate', $params);
			$pHttpFetch = $this->buildHttpFetch([$results[$offset / 2]], $this->once());
			$pApiCall->sendRequests('someToken', 'someSecret', $pHttpFetch);

			$this->assertSame($offset === 0 ? [11, 12] : [21, 22],
				$this->recordIds($pApiCall->getResponse($id)));
		}
		$this->assertSame('0', $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}oo_plugin_cache"));
	}

	public function testWarmedListTakesPrecedenceOverAnExactCachedSearch()
	{
		$pCache = $this->createDatabaseCache();
		$base = $this->buildListCacheParameters();
		$pApiCall = new ApiCall();
		$pApiCall->addCache($pCache);
		$this->queueSearch($pApiCall, $base, []);
		$result = $this->buildRecordsResult([11]);
		$result['cacheable'] = true;
		$pApiCall->sendRequests('someToken', 'someSecret', $this->buildHttpFetch([$result], $this->once()));
		$pCache->write(['parameters' => $base], serialize($this->buildRecordsResult([22])));

		$this->resetInMemoryCache();
		$pApiCall = new ApiCall();
		$pApiCall->addCache($pCache);
		$id = $this->queueSearch($pApiCall, $base, []);
		$pApiCall->sendRequests('someToken', 'someSecret', $this->buildHttpFetch([], $this->never()));

		$this->assertSame([22], $this->recordIds($pApiCall->getResponse($id)));
	}

	public function testExpiredExactSearchIsFetchedAgain()
	{
		global $wpdb;
		$pCache = $this->createDatabaseCache();

		foreach ([[11], [22]] as $expectedIds) {
			$this->resetInMemoryCache();
			$pApiCall = new ApiCall();
			$pApiCall->addCache($pCache);
			$id = $this->queueSearch($pApiCall, $this->buildListCacheParameters(), []);
			$result = $this->buildRecordsResult($expectedIds);
			$result['cacheable'] = true;
			$pApiCall->sendRequests('someToken', 'someSecret', $this->buildHttpFetch([$result], $this->once()));
			$this->assertSame($expectedIds, $this->recordIds($pApiCall->getResponse($id)));
			$wpdb->query("UPDATE {$wpdb->prefix}oo_plugin_cache SET cache_created = '2020-01-01 00:00:00'");
		}
	}

	public function testExactGeoSearchIsFilteredOnDatabaseAndMemoryHits()
	{
		$pCache = $this->createDatabaseCache();
		$result = $this->buildRecordsResult([11, 22]);
		$result['cacheable'] = true;
		$result['data']['records'][0]['elements'] += ['laengengrad' => 7.01, 'breitengrad' => 51.01];
		$result['data']['records'][1]['elements'] += ['laengengrad' => 11.0, 'breitengrad' => 53.0];
		$pHttpFetch = $this->buildHttpFetch([$result], $this->once());

		foreach ([true, true, false] as $newPageLoad) {
			if ($newPageLoad) {
				$this->resetInMemoryCache();
			}
			$pApiCall = new ApiCall();
			$pApiCall->addCache($pCache);
			$id = $this->queueSearch($pApiCall, $this->buildListCacheParameters(),
				['geo' => [['op' => 'geo', 'val' => 10, 'loc' => '7.0,51.0']]]);
			$pApiCall->sendRequests('someToken', 'someSecret', $pHttpFetch);

			$this->assertSame([11], $this->recordIds($pApiCall->getResponse($id)));
		}
	}

	private function createDatabaseCache(): DBCache
	{
		global $wpdb;
		$pChanges = new DatabaseChanges(new WPOptionWrapperTest(), $wpdb);
		$pMethod = new ReflectionMethod(DatabaseChanges::class, 'getCreateQueryCache');
		$pMethod->setAccessible(true);
		$wpdb->query(str_replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', $pMethod->invoke($pChanges)));

		return new DBCache(['ttl' => 3600], $wpdb);
	}


	/**
	 * The parameters SDKWrapper::renewCache() writes the formatted list entry under.
	 *
	 * @return array
	 */
	private function buildListCacheParameters(): array
	{
		return [
			'listname' => 'Alle Immobilien',
			'data' => ['Id'],
			'filter' => ['veroeffentlichen' => [['op' => '=', 'val' => 1]]],
			'outputlanguage' => 'DEU',
			'formatoutput' => true,
			'listlimit' => 500,
		];
	}


	/**
	 * Queue one paginated frontend list request with an active search, shaped like
	 * EstateList::getEstateParameters() builds it.
	 *
	 * @param ApiCall $pApiCall
	 * @param array $listCacheParameters
	 * @param array $searchFilter
	 * @return int request handle
	 */
	private function queueSearch(ApiCall $pApiCall, array $listCacheParameters, array $searchFilter): int
	{
		return $pApiCall->callByRawData('read', '', null, 'estate', [
			'listname' => $listCacheParameters['listname'],
			'data' => $listCacheParameters['data'],
			'filter' => array_merge($listCacheParameters['filter'], $searchFilter),
			'outputlanguage' => $listCacheParameters['outputlanguage'],
			'formatoutput' => true,
			'listlimit' => 16,
			'listoffset' => 0,
			'params_list_cache' => $listCacheParameters,
		]);
	}


	/**
	 * @param array $results One entry per expected API action, in queue order.
	 * @param mixed $sendExpectation Optional PHPUnit invocation rule for send().
	 * @return HttpFetch
	 */
	private function buildHttpFetch(array $results, $sendExpectation = null): HttpFetch
	{
		$pHttpFetch = $this->getMockBuilder(HttpFetch::class)
			->disableOriginalConstructor()
			->onlyMethods(['send'])
			->getMock();

		$pInvocation = $sendExpectation === null
			? $pHttpFetch->method('send')
			: $pHttpFetch->expects($sendExpectation)->method('send');
		$pInvocation->willReturn(json_encode(['response' => ['results' => $results]]));

		return $pHttpFetch;
	}


	/**
	 * A list bound to a contact (shortcode attribute 'address') and a favourites list both
	 * restrict the records with an Id filter. The estate id is not part of a record's
	 * "elements" - it only appears there when "Id" is requested as a data field, which no
	 * list does. The cache-side filter therefore has to fall back to the record id itself;
	 * without that fallback the filter matches nothing and the whole list renders empty as
	 * soon as it is served from the cache.
	 */
	public function testIdFilterMatchesTheRecordIdWhenItIsNotARequestedDataField()
	{
		$pApiCall = new ApiCall();
		$pMethod = new ReflectionMethod(ApiCall::class, 'applyListCacheFiltering');
		$pMethod->setAccessible(true);

		$records = [
			['id' => 101, 'elements' => ['objekttitel' => 'Haus Helmenzen']],
			['id' => 102, 'elements' => ['objekttitel' => 'Haus Altenkirchen']],
			['id' => 999, 'elements' => ['objekttitel' => 'Nicht verknuepft']],
		];

		$cachedResponse = [
			'data' => ['records' => $records, 'meta' => ['cntabsolute' => 3]],
			'raw' => ['data' => ['records' => $records]],
			'types' => ['objekttitel' => 'varchar'],
		];

		$filtered = $pMethod->invoke($pApiCall, $cachedResponse, [
			'listname' => 'immobilien',
			'formatoutput' => true,
			'outputlanguage' => 'DEU',
			'listlimit' => 500,
			'listoffset' => 0,
			'filter' => ['Id' => [['op' => 'IN', 'val' => [101, 102]]]],
		]);

		$this->assertSame([101, 102], $this->recordIds($filtered),
			'an Id filter must keep the estates it names and drop only the others');
	}


	/**
	 * The same lookup with "Id" present in the records must keep working, so a list that
	 * does request the field is not filtered differently.
	 */
	public function testIdFilterStillUsesTheElementValueWhenTheFieldWasRequested()
	{
		$pApiCall = new ApiCall();
		$pMethod = new ReflectionMethod(ApiCall::class, 'applyListCacheFiltering');
		$pMethod->setAccessible(true);

		$records = [
			['id' => 101, 'elements' => ['Id' => '101', 'objekttitel' => 'Haus Helmenzen']],
			['id' => 999, 'elements' => ['Id' => '999', 'objekttitel' => 'Nicht verknuepft']],
		];

		$cachedResponse = [
			'data' => ['records' => $records, 'meta' => ['cntabsolute' => 2]],
			'raw' => ['data' => ['records' => $records]],
			'types' => ['objekttitel' => 'varchar'],
		];

		$filtered = $pMethod->invoke($pApiCall, $cachedResponse, [
			'listname' => 'immobilien',
			'formatoutput' => true,
			'outputlanguage' => 'DEU',
			'listlimit' => 500,
			'listoffset' => 0,
			'filter' => ['Id' => [['op' => 'IN', 'val' => [101]]]],
		]);

		$this->assertSame([101], $this->recordIds($filtered));
	}


	/**
	 * Marketing type is read from the raw records, an empty one falls back to the price.
	 */
	public function testPriceSearchFiltersCachedListByMarketingType()
	{
		$pApiCall = new ApiCall();
		$pMethod = new ReflectionMethod(ApiCall::class, 'applyListCacheFiltering');
		$pMethod->setAccessible(true);

		$estates = [
			101 => ['kauf', '600000.00'],
			102 => ['miete', '0.00'],
			103 => ['miete', '700000.00'],
			104 => ['', '800000.00'],
			105 => ['kauf', '0.00'],
			106 => ['', '0.00'],
		];
		$records = [];
		$recordsRaw = [];
		foreach ($estates as $id => [$marketingType, $price]) {
			$records[] = ['id' => $id, 'elements' => ['kaufpreis' => $price === '0.00' ? '' : $price . ' €']];
			$recordsRaw[] = ['id' => $id, 'elements' => ['kaufpreis' => $price, 'vermarktungsart' => $marketingType]];
		}

		$cachedResponse = [
			'data' => ['records' => $records, 'meta' => ['cntabsolute' => count($records)]],
			'raw' => ['data' => ['records' => $recordsRaw]],
			'types' => ['kaufpreis' => 'float', 'vermarktungsart' => 'singleselect'],
		];

		$filtered = $pMethod->invoke($pApiCall, $cachedResponse, [
			'listname' => 'immobilien',
			'formatoutput' => true,
			'outputlanguage' => 'DEU',
			'listlimit' => 500,
			'listoffset' => 0,
			'filter' => [
				'kaufpreis' => [
					['op' => '<=', 'val' => 1000000.0],
					['op' => '!=', 'val' => '0.00'],
				],
				'vermarktungsart' => [['op' => 'in', 'val' => ['kauf', '']]],
			],
		]);

		$this->assertSame([101, 104], $this->recordIds($filtered));
	}


	/**
	 * A price search adds "preisAufAnfrage != 1", but the field has no type in the cache and
	 * is missing in the formatted records. The filter must not warn about it.
	 */
	public function testFilterWithUntypedMissingFieldKeepsRecords()
	{
		$pApiCall = new ApiCall();
		$pMethod = new ReflectionMethod(ApiCall::class, 'applyListCacheFiltering');
		$pMethod->setAccessible(true);

		$records = [['id' => 101, 'elements' => ['kaufpreis' => '600000.00']]];

		$cachedResponse = [
			'data' => ['records' => $records, 'meta' => ['cntabsolute' => 1]],
			'raw' => ['data' => ['records' => $records]],
			'types' => ['kaufpreis' => 'float'],
		];

		$filtered = $pMethod->invoke($pApiCall, $cachedResponse, [
			'listname' => 'immobilien',
			'formatoutput' => true,
			'outputlanguage' => 'DEU',
			'listlimit' => 500,
			'listoffset' => 0,
			'filter' => [
				'preisAufAnfrage' => [['op' => '!=', 'val' => 1]],
				'objektart' => [['min' => 1]],
			],
		]);

		$this->assertSame([101], $this->recordIds($filtered));
	}


	/**
	 * @param int[] $ids
	 * @return array
	 */
	private function buildRecordsResult(array $ids): array
	{
		$records = [];
		foreach ($ids as $id) {
			$records[] = ['id' => $id, 'type' => 'estate', 'elements' => ['Id' => $id]];
		}

		return [
			'actionid' => 'read',
			'resourcetype' => 'estate',
			'status' => ['errorcode' => 0],
			'data' => ['meta' => ['cntabsolute' => count($ids)], 'records' => $records],
		];
	}


	/**
	 * @param array|null $response
	 * @return int[]
	 */
	private function recordIds($response): array
	{
		return array_map('intval', array_column($response['data']['records'] ?? [], 'id'));
	}
}
