<?php

/**
 *
 *    Copyright (C) 2018 onOffice GmbH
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

namespace onOffice\tests;

use onOffice\SDK\onOfficeSDK;
use onOffice\tests\WP_UnitTest_Localized;
use onOffice\WPlugin\Controller\InputVariableReader;
use onOffice\WPlugin\Controller\InputVariableReaderConfigTest;
use onOffice\WPlugin\Field\PriceFormatService;
use onOffice\WPlugin\Types\FieldTypes;

/**
 *
 * @url http://www.onoffice.de
 * @copyright 2003-2018, onOffice(R) GmbH
 *
 */

class TestClassEstateListInputVariableReader
	extends WP_UnitTest_Localized
{
	/**
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValue
	 *
	 */

	public function testGetNumericSingle()
	{
		$this->switchLocale('de_DE');
		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$module = onOfficeSDK::MODULE_ESTATE;
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kaufpreis', $module, FieldTypes::FIELD_TYPE_FLOAT);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('etage', $module, FieldTypes::FIELD_TYPE_INTEGER);
		$pEstateListInputVariableReaderConfig->setValue('kaufpreis', '399,99');
		$pEstateListInputVariableReaderConfig->setValue('etage', '3');

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);

		$valueKaufpreis = $pEstateListInputVariableReader->getFieldValue('kaufpreis');
		$valueEtage = $pEstateListInputVariableReader->getFieldValue('etage');

		$this->assertEquals(399.99, $valueKaufpreis);
		$this->assertEquals(3, $valueEtage);
	}

	/**
	 * Only fields from APPLY_THOUSAND_SEPARATOR_FIELDS lose their thousand separator,
	 * so number inputs like anzahl_zimmer keep their decimal point.
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValue
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValueFormatted
	 */

	public function testThousandSeparatorOnlyForApplicableFields()
	{
		$this->switchLocale('de_DE');
		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$module = onOfficeSDK::MODULE_ESTATE;
		update_option(PriceFormatService::ACF_THOUSAND_SEPARATOR, '.');
		update_option(PriceFormatService::ACF_DECIMAL_SEPARATOR, ',');
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kaufpreis', $module, FieldTypes::FIELD_TYPE_FLOAT);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('anzahl_zimmer', $module, FieldTypes::FIELD_TYPE_FLOAT);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kaltmiete', $module, FieldTypes::FIELD_TYPE_FLOAT);
		$pEstateListInputVariableReaderConfig->setValue('kaufpreis', '1.000.000');
		$pEstateListInputVariableReaderConfig->setValue('anzahl_zimmer', '2.5');
		$pEstateListInputVariableReaderConfig->setValue('kaltmiete', '100,5');

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);

		$valueKaufpreis = $pEstateListInputVariableReader->getFieldValue('kaufpreis');
		$valueAnzahlZimmer = $pEstateListInputVariableReader->getFieldValue('anzahl_zimmer');
		$valueKaltmiete = $pEstateListInputVariableReader->getFieldValue('kaltmiete');

		$this->assertEquals(1000000, $valueKaufpreis);
		$this->assertEquals(2.5, $valueAnzahlZimmer);
		$this->assertEquals(100.5, $valueKaltmiete);

		$valueKaufpreisFormatted = $pEstateListInputVariableReader->getFieldValueFormatted('kaufpreis');
		$valueAnzahlZimmerFormatted = $pEstateListInputVariableReader->getFieldValueFormatted('anzahl_zimmer');
		$valueKaltmieteFormatted = $pEstateListInputVariableReader->getFieldValueFormatted('kaltmiete');

		$this->assertSame('1000000', $valueKaufpreisFormatted);
		$this->assertSame('2.50', $valueAnzahlZimmerFormatted);
		$this->assertSame('100,50', $valueKaltmieteFormatted);
	}

	/**
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValue
	 *
	 */

	public function testGetNumericMultiple()
	{
		$this->switchLocale('de_DE');

		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$module = onOfficeSDK::MODULE_ESTATE;
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kaufpreis', $module, FieldTypes::FIELD_TYPE_FLOAT);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('etage', $module, FieldTypes::FIELD_TYPE_INTEGER);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('warmmiete', $module, FieldTypes::FIELD_TYPE_FLOAT);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kaltmiete', $module, FieldTypes::FIELD_TYPE_FLOAT);
		$pEstateListInputVariableReaderConfig->setValue('kaufpreis__von', '10');
		$pEstateListInputVariableReaderConfig->setValue('kaufpreis__bis', '32.000');
		$pEstateListInputVariableReaderConfig->setValue('etage__von', '3');
		$pEstateListInputVariableReaderConfig->setValue('etage__bis', '9');
		$pEstateListInputVariableReaderConfig->setValue('warmmiete__von', '');
		$pEstateListInputVariableReaderConfig->setValue('warmmiete__bis', '900');
		$pEstateListInputVariableReaderConfig->setValue('kaltmiete__von', '1000');
		$pEstateListInputVariableReaderConfig->setValue('kaltmiete__bis', '');

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);

		$valueKaufpreis = $pEstateListInputVariableReader->getFieldValue('kaufpreis');
		$valueEtage = $pEstateListInputVariableReader->getFieldValue('etage');
		$valueWarmmiete = $pEstateListInputVariableReader->getFieldValue('warmmiete');
		$valueKaltmiete = $pEstateListInputVariableReader->getFieldValue('kaltmiete');

		$this->assertEquals([10, 32000], $valueKaufpreis);
		$this->assertEquals([3, 9], $valueEtage);
		$this->assertEquals([0, 900], $valueWarmmiete);
		$this->assertEquals([1000, 0], $valueKaltmiete);
	}


	/**
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValue
	 *
	 */

	public function testDate()
	{
		$this->switchLocale('de_DE');

		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$module = onOfficeSDK::MODULE_ESTATE;
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('testdate', $module, FieldTypes::FIELD_TYPE_DATE);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('testdatetime', $module, FieldTypes::FIELD_TYPE_DATETIME);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('otherdatetime', $module, FieldTypes::FIELD_TYPE_DATETIME);
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('datetimebroken', $module, FieldTypes::FIELD_TYPE_DATETIME);
		$pEstateListInputVariableReaderConfig->setValue('testdate', '14.09.2014');
		$pEstateListInputVariableReaderConfig->setValue('testdatetime', '28.06.2018 14:01:00');
		$pEstateListInputVariableReaderConfig->setValue('otherdatetime__von', '12.07.2018 16:00:00');
		$pEstateListInputVariableReaderConfig->setValue('otherdatetime__bis', '12.07.2018 22:00:00');
		$pEstateListInputVariableReaderConfig->setValue('datetimebroken', 'asdf');

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);

		$valueTestdate = $pEstateListInputVariableReader->getFieldValue('testdate');
		$valueDateTime = $pEstateListInputVariableReader->getFieldValue('testdatetime');
		$valueOtherDateTime = $pEstateListInputVariableReader->getFieldValue('otherdatetime');
		$valueDateTimeBroken = $pEstateListInputVariableReader->getFieldValue('datetimebroken');

		$this->assertEquals('2014-09-14 00:00:00', $valueTestdate);
		$this->assertEquals('2018-06-28 14:01:00', $valueDateTime);
		$this->assertEquals(['2018-07-12 16:00:00', '2018-07-12 22:00:00'], $valueOtherDateTime);
		$this->assertNull($valueDateTimeBroken);
	}


	/**
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValue
	 * @covers onOffice\WPlugin\Controller\InputVariableReaderConfigTest::getTimezoneString
	 *
	 */

	public function testTzSwitch()
	{
		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$pEstateListInputVariableReaderConfig->setTimezoneString('Europe/Berlin');

		$module = onOfficeSDK::MODULE_ESTATE;
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('testdate', $module, FieldTypes::FIELD_TYPE_DATETIME);
		$pEstateListInputVariableReaderConfig->setValue('testdate', '28.06.2018 14:01:00');

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);

		$valueTestdate = $pEstateListInputVariableReader->getFieldValue('testdate');

		$this->assertEquals('2018-06-28 14:01:00', $valueTestdate);

		$pEstateListInputVariableReaderConfig->setTimezoneString('America/New_York');
		$pEstateListInputVariableReaderConfig->setValue('testdate', '28.06.2018 14:01:00');
		$valueTestdateGa = $pEstateListInputVariableReader->getFieldValue('testdate');
		$this->assertEquals('2018-06-28 20:01:00', $valueTestdateGa);
	}


	/**
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValue
	 *
	 */

	public function testFloatGermanLocale()
	{
		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$module = onOfficeSDK::MODULE_ESTATE;
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kaufpreis', $module, FieldTypes::FIELD_TYPE_FLOAT);
		$pEstateListInputVariableReaderConfig->setValue('kaufpreis', '399,99');

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);

		$valueKaufpreis = $pEstateListInputVariableReader->getFieldValue('kaufpreis');
		$this->assertEquals(399.99, $valueKaufpreis);
	}


	/**
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValue
	 * @covers onOffice\WPlugin\Controller\InputVariableReaderConfigTest::setValueArray
	 *
	 */

	public function testArray()
	{
		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$module = onOfficeSDK::MODULE_ESTATE;
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('individualTexts', $module, FieldTypes::FIELD_TYPE_TEXT);

		$values = ['Text1', 'text2', 'text 3'];

		$pEstateListInputVariableReaderConfig->setValueArray('individualTexts', $values);

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);

		$valueTexts = $pEstateListInputVariableReader->getFieldValue('individualTexts');
		$this->assertEquals($values, $valueTexts);
	}


	/**
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValue
	 *
	 */

	public function testBool()
	{
		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$module = onOfficeSDK::MODULE_ESTATE;
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kabel_sat_tv', $module, FieldTypes::FIELD_TYPE_BOOLEAN);

		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'u');

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);

		$this->assertNull($pEstateListInputVariableReader->getFieldValue('kabel_sat_tv'));
		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'y');
		$this->assertTrue($pEstateListInputVariableReader->getFieldValue('kabel_sat_tv'));
		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'n');
		$this->assertFalse($pEstateListInputVariableReader->getFieldValue('kabel_sat_tv'));
	}


	/**
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValue
	 *
	 */

	public function testGetFieldValue()
	{
		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$module = onOfficeSDK::MODULE_ESTATE;
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kabel_sat_tv', $module, FieldTypes::FIELD_TYPE_BOOLEAN);

		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'u');

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);
		$this->assertEquals(null, $pEstateListInputVariableReader->getFieldValue('kabel_sat_tv'));

		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'n');
		$this->assertEquals(false, $pEstateListInputVariableReader->getFieldValue('kabel_sat_tv'));

		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'y');
		$this->assertEquals(true, $pEstateListInputVariableReader->getFieldValue('kabel_sat_tv'));
	}


	/**
	 *
	 * @covers onOffice\WPlugin\Controller\InputVariableReader::getFieldValueFormatted
	 *
	 */

	public function testGetFieldValueFormatted()
	{
		$pEstateListInputVariableReaderConfig = new InputVariableReaderConfigTest();
		$module = onOfficeSDK::MODULE_ESTATE;
		$pEstateListInputVariableReaderConfig->setFieldTypeByModule
			('kabel_sat_tv', $module, FieldTypes::FIELD_TYPE_BOOLEAN);

		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'u');

		$pEstateListInputVariableReader = new InputVariableReader
			(onOfficeSDK::MODULE_ESTATE, $pEstateListInputVariableReaderConfig);
		$this->assertEquals(null, $pEstateListInputVariableReader->getFieldValueFormatted('kabel_sat_tv'));

		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'n');
		$this->assertEquals(false, $pEstateListInputVariableReader->getFieldValueFormatted('kabel_sat_tv'));

		$pEstateListInputVariableReaderConfig->setValue('kabel_sat_tv', 'y');
		$this->assertEquals(true, $pEstateListInputVariableReader->getFieldValueFormatted('kabel_sat_tv'));
	}
}
