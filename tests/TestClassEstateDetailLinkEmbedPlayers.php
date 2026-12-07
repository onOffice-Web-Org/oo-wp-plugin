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

use onOffice\WPlugin\DataView\DataDetailView;
use onOffice\WPlugin\EstateDetail;
use onOffice\WPlugin\EstateFiles;
use onOffice\WPlugin\Types\LinksTypes;
use WP_UnitTestCase;

/**
 * @covers \onOffice\WPlugin\EstateDetail::getLinkEmbedPlayers
 */
class TestClassEstateDetailLinkEmbedPlayers
	extends WP_UnitTestCase
{
	/**
	 * @return EstateDetail
	 */
	private function createEstateDetail(): EstateDetail
	{
		$pDataDetailView = new DataDetailView();
		$pDataDetailView->setOguloLinks(LinksTypes::LINKS_EMBEDDED);

		$pEstateFiles = $this->createMock(EstateFiles::class);
		$pEstateFiles->method('getEstateLinks')->willReturn([3 => ['url' => 'https://example.org/tour']]);

		$pEstateDetail = $this->getMockBuilder(EstateDetail::class)
			->setConstructorArgs([$pDataDetailView])
			->onlyMethods(['getEstateFiles', 'getCurrentEstateId'])
			->getMock();
		$pEstateDetail->method('getEstateFiles')->willReturn($pEstateFiles);
		$pEstateDetail->method('getCurrentEstateId')->willReturn(15);

		return $pEstateDetail;
	}

	public function testPlayerWithSize()
	{
		$players = $this->createEstateDetail()->getLinkEmbedPlayers('ogulo', ['width' => 560, 'height' => 315]);

		$this->assertStringStartsWith('<iframe width="560" title="ogulo" height="315" src="https://example.org/tour"',
			$players[3]['player']);
	}

	public function testPlayerWithoutSize()
	{
		$players = $this->createEstateDetail()->getLinkEmbedPlayers('ogulo');

		$this->assertStringStartsWith('<iframe title="ogulo" src="https://example.org/tour"', $players[3]['player']);
	}
}
