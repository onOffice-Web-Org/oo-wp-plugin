<?php

/**
 *
 *    Copyright (C) 2020 onOffice GmbH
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

namespace onOffice\WPlugin\Controller;

use onOffice\WPlugin\Utility\UrlHelper;


class EstateDetailUrl
{
	const MAXIMUM_WORD_TITLE = 5;


	/**
	 * @param string $url
	 * @param int $estateId
	 * @param string|null $title
	 * @param string|null $oldUrl
	 * @param bool $flag
	 * @param string $switchLocale
	 *
	 * @return string
	 */

	public function createEstateDetailLink(
		string $url,
		int $estateId,
		?string $title = null,
		?string $oldUrl = null,
		bool $flag = false,
		string $switchLocale = ''): string
	{
		$urlLsSwitcher = $url;
		$slashChar     = '';

		if ( $estateId !== 0 ) {
			$urlElements   = wp_parse_url( $url );
			$baseUrl       = UrlHelper::buildBaseUrl( $urlElements );
			$path          = UrlHelper::getPath( $urlElements );
			if ($baseUrl === '' || $path === '') {
				return $urlLsSwitcher;
			}
			$getParameters = [];

			if ( ! empty( $urlElements['query'] ) ) {
				parse_str( $urlElements['query'], $getParameters );
			}

			if ( ! is_null( $oldUrl ) ) {
				$oldUrlElements = wp_parse_url( $oldUrl );
				$oldUrlPath = UrlHelper::getPath($oldUrlElements);
				if ($oldUrlPath !== '') {
					$oldUrlPathArr  = explode( '/', $oldUrlPath );
					if ( empty( end( $oldUrlPathArr ) ) || $flag ) {
						$slashChar = '/';
					}
				}
			}

			$urlTemp = $estateId;

			if ( ! empty( $title ) && $this->isOptionShowTitleUrl() ) {
				$urlTemp .= $this->getSanitizeTitle( $title, $flag , $switchLocale);
			}

			$urlLsSwitcher = $baseUrl . $path . $urlTemp . $slashChar;

			if ( ! empty( $getParameters ) ) {
				$urlLsSwitcher .= '?' . http_build_query( $getParameters );
			}
		}

		return $urlLsSwitcher;
	}


	/**
	 *
	 * @return bool
	 *
	 */

	public function isOptionShowTitleUrl()
	{
		return get_option('onoffice-detail-view-showTitleUrl',  false);
	}


	/**
	 * @param string|null $title
	 * @param bool $flag
	 * @param string $switchLocale
	 * @return string
	 */

	public function getSanitizeTitle(?string $title, bool $flag = false, $switchLocale = ''): string
	{
		if ($title === null) {
			return '';
		}

		$sanitizeTitle = $flag
			? UrlHelper::sanitizeTitleToSlug($title, $switchLocale)
			: UrlHelper::sanitizeTitleToSlug($title);
		$arrSanitizeTitle = explode('-', $sanitizeTitle);
		if (count($arrSanitizeTitle) > self::MAXIMUM_WORD_TITLE) {
			$sanitizeTitle = implode('-', array_splice($arrSanitizeTitle, 0, self::MAXIMUM_WORD_TITLE));
		}

		return $sanitizeTitle === '' ? '' : '-' . $sanitizeTitle;
	}

	/**
	 * @param int $estateId
	 * @param string|null $title
	 * @param string|null $oldUrl
	 * @param bool $isUrlHaveTitle
	 * @param bool $pEstateRedirection
	 * @return string
	 */
	public function getUrlWithEstateTitle(int $estateId, ?string $title = null, ?string $oldUrl = null, bool $isUrlHaveTitle = false, bool $pEstateRedirection = false): string
	{
		$getParameters = [];
		$urlElements   = wp_parse_url( $oldUrl );
		$baseUrl       = UrlHelper::buildBaseUrl( $urlElements );
		$path          = UrlHelper::getPath( $urlElements );
		if ($baseUrl === '' || $path === '') {
			return (string)$oldUrl;
		}
		$urlTemp       = $estateId;
		$tickerUrlHasTitleFlag = false;

		if (!empty($title) && $this->isOptionShowTitleUrl()) {
			if ($pEstateRedirection === false && !empty($urlElements['query']) && !$isUrlHaveTitle) {
				$urlTemp .= '';
			} else {
				$tickerUrlHasTitleFlag = true;
				$urlTemp .= $this->getSanitizeTitle($title);
			}
		}

		if ( ! empty( $urlElements['query'] ) ) {
			parse_str( $urlElements['query'], $getParameters );
		}

		$oldUrlPathArr = explode( '/', $path );
		if ( empty( end( $oldUrlPathArr ) ) ) {
			array_pop( $oldUrlPathArr );
		}
		array_pop( $oldUrlPathArr );
		$newPath = implode( '/', $oldUrlPathArr );

		$urlLsSwitcher = $baseUrl . $newPath . '/' . $urlTemp;

		if (!empty($getParameters)) {
			$urlLsSwitcher = add_query_arg($getParameters,$urlLsSwitcher);
		}

		return $urlLsSwitcher;
	}
}
