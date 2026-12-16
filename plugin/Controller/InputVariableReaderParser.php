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

namespace onOffice\WPlugin\Controller;

use DateTimeZone;
use DateTime;
use Exception;
use WP_Locale;
use onOffice\WPlugin\RequestVariablesSanitizer;
use onOffice\WPlugin\Field\PriceFormatService;
use onOffice\WPlugin\Types\FieldTypes;
use onOffice\WPlugin\Utility\__String;
use function number_format_i18n;

class InputVariableReaderParser
{
	/** @var string */
	private $_timezoneString;

	/** @var PriceFormatService */
	private $pPriceFormatService;

	/**
	 *
	 * @param string $timezoneString
	 * @param PriceFormatService|null $pPriceFormatService
	 */
	public function __construct(string $timezoneString = '', PriceFormatService $pPriceFormatService = null)
	{
		$this->setTimezoneString($timezoneString);
		$this->pPriceFormatService = $pPriceFormatService;
		if ($this->pPriceFormatService === null) {
			$this->pPriceFormatService = new PriceFormatService();
		}
	}

	/**
	 * @param string $timezoneString
	 */
	private function setTimezoneString(string $timezoneString)
	{
		$this->_timezoneString = $timezoneString;

		if ($this->_timezoneString == '') {
			$this->_timezoneString = get_option('timezone_string', '');
		}
	}

	/**
	 *
	 * @param mixed $value
	 * @param string $type
	 * @param bool $hasThousandSeparator
	 * @return string
	 *
	 */

	public function parseValue(mixed $value, string $type, bool $hasThousandSeparator = true)
	{
		if (is_array($value)) {
			return array_map(function($val) use ($type, $hasThousandSeparator) {
				return $this->parseValue($val, $type, $hasThousandSeparator);
			}, $value);
		} elseif ($value === null) {
			return null;
		}

		switch ($type) {
			case FieldTypes::FIELD_TYPE_VARCHAR:
				$value = $this->parseString($value);
				break;

			case FieldTypes::FIELD_TYPE_FLOAT:
				$value = $this->parseFloat($value, $hasThousandSeparator);
				break;

			case FieldTypes::FIELD_TYPE_BOOLEAN:
				$value = $this->parseBool($value);
				break;

			case FieldTypes::FIELD_TYPE_DATE:
			case FieldTypes::FIELD_TYPE_DATETIME:
				$value = $this->parseDate($value);
				break;
		}

		return $value;
	}


	/**
	 *
	 * @global WP_Locale $wp_locale
	 * @param string $floatString
	 * @param bool $hasThousandSeparator
	 * @return float
	 *
	 */

	public function parseFloat(string $floatString, bool $hasThousandSeparator = true)
	{
		if (__String::getNew($floatString)->isEmpty()) {
			return null;
		}

		$thousandSep = $this->pPriceFormatService->getThousandSeparator();
		$decimalSep = $this->pPriceFormatService->getDecimalSeparator();

		$stringDec = $floatString;
		if (!empty($thousandSep) && $hasThousandSeparator) {
			$stringDec = str_replace($thousandSep, '', $stringDec);
		}
		if ($decimalSep !== '.') {
			$stringDec = str_replace($decimalSep, '.', $stringDec);
		}

		return floatval($stringDec);
	}


	/**
	 *
	 * @param string $boolString
	 * @return bool
	 *
	 */

	public function parseBool(string $boolString)
	{
		if (__String::getNew($boolString)->isEmpty() || $boolString === 'u') {
			return null;
		}

		if ($boolString === '0' || $boolString === 'n') {
			return false;
		}

		return $boolString === '1' || $boolString === 'y';
	}


	/**
	 * Safely parse VARCHAR input:
	 * - Decode apostrophes and keep letters, numbers, umlauts, punctuation, hyphens, dashes, etc.
	 * - Preserve '0', backticks, and valid symbols.
	 * - Return null only if input is actually null, not empty string.
	 *
	 * @param string|null $parseString
	 * @return string|null
	 */
	public function parseString(?string $parseString): ?string
	{
		if ($parseString === null) {
			return null;
		}

		// Decode apostrophes and HTML entities
		$decoded = html_entity_decode($parseString, ENT_QUOTES | ENT_HTML5, 'UTF-8');

		// Normalize all line breaks and tabs to spaces
		$normalized = preg_replace('/[\r\n\t]+/u', ' ', $decoded);

		// Remove any control characters except normal printable unicode
		// Keep umlauts, dashes, quotes, and backticks
		$cleaned = preg_replace('/[^\P{C}]/u', '', $normalized);

		// Optional: collapse multiple spaces
		$cleaned = preg_replace('/\s{2,}/u', ' ', $cleaned);

		// re-strip after decoding, otherwise entities like &lt; turn back into forbidden characters
		$cleaned = RequestVariablesSanitizer::removeInvalidCharacters($cleaned);

		// Don't turn empty string into null — keep original semantics
		return $cleaned;
	}



	/**
	 *
	 * @param string $dateString
	 * @return int
	 *
	 */

	public function parseDate(string $dateString)
	{
		if (__String::getNew($dateString)->isEmpty()) {
			return null;
		}

		$pTimezoneBerlin = new DateTimeZone('Europe/Berlin');

		try {
			$pDateTime = new DateTime($dateString.' '.$this->_timezoneString);
			$pDateTime->setTimezone($pTimezoneBerlin);
			return $pDateTime->format('Y-m-d H:i:s');
		} catch (Exception $pE) {
			return null;
		}
	}
}