<?php

namespace onOffice\tests;

use onOffice\WPlugin\Controller\InputVariableReaderParser;
use onOffice\WPlugin\Types\FieldTypes;

class TestClassInputVariableReaderParser
	extends WP_UnitTest_Localized
{
	/** @var InputVariableReaderParser */
	private $_pInstance;

	/**
	 * @before
	 */
	public function prepare()
	{
		$this->_pInstance = new InputVariableReaderParser('Europe/Berlin');
	}

	/**
	 */
	public function testInstance()
	{
		$this->assertInstanceOf(InputVariableReaderParser::class, $this->_pInstance);
	}

	/**
	 * @covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseBool
	 * @covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseValue
	 */
	public function testParseBool()
	{
		$this->assertEquals(true, $this->_pInstance->parseBool('y'));
		$this->assertEquals(false, $this->_pInstance->parseBool('u'));
		$this->assertEquals(false, $this->_pInstance->parseValue('', FieldTypes::FIELD_TYPE_BOOLEAN));
	}

	/**
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseFloat
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseValue
	 */
	public function testParseFloat()
	{
		$this->assertEquals(399.99 , $this->_pInstance->parseFloat('399,99'));
		$this->assertEquals(399.99, $this->_pInstance->parseValue('399,99', FieldTypes::FIELD_TYPE_FLOAT));
		$this->assertEquals(null, $this->_pInstance->parseFloat(''));

	}

	/**
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseValue
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseDate
	 */
	public function testParseDate()
	{
		$this->assertEquals('2014-09-14 00:00:00', $this->_pInstance->parseValue('14.09.2014', FieldTypes::FIELD_TYPE_DATE));
		$this->assertEquals('2014-09-14 00:00:00', $this->_pInstance->parseDate('14.09.2014'));

		$this->assertEquals('2018-06-28 14:01:00', $this->_pInstance->parseValue('28.06.2018 14:01:00', FieldTypes::FIELD_TYPE_DATETIME));
		$this->assertEquals('2018-06-28 14:01:00', $this->_pInstance->parseDate('28.06.2018 14:01:00'));

		$this->assertEquals(null, $this->_pInstance->parseDate(''));
		$this->assertEquals(null, $this->_pInstance->parseDate('asd'));
	}

	/**
	 * @covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseValue
	 */
	public function testParseValueArray()
	{
		$this->assertEquals([399.99], $this->_pInstance->parseValue(['399,99'], FieldTypes::FIELD_TYPE_FLOAT));
		$this->assertEquals(null, $this->_pInstance->parseValue('', FieldTypes::FIELD_TYPE_FLOAT));
	}

	/**
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseFloat
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseValue
	 */
	public function testParseFloatWithThousandSeparatorComma()
	{
		update_option('onoffice-settings-thousand-separator-custom', ',');
		update_option('onoffice-settings-decimal-separator', '.');
		$this->assertEquals(399.99, $this->_pInstance->parseFloat('399.99'));
		$this->assertEquals(399.99, $this->_pInstance->parseValue('399.99', FieldTypes::FIELD_TYPE_FLOAT));
		$this->assertEquals(null, $this->_pInstance->parseFloat(''));
	}

	/**
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseFloat
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseValue
	 */
	public function testParseFloatWithThousandSeparatorDot()
	{
		update_option('onoffice-settings-thousand-separator-custom', '.');
		update_option('onoffice-settings-decimal-separator', ',');
		$this->assertEquals(399.99, $this->_pInstance->parseFloat('399,99'));
		$this->assertEquals(399.99, $this->_pInstance->parseValue('399,99', FieldTypes::FIELD_TYPE_FLOAT));
		$this->assertEquals(null, $this->_pInstance->parseFloat(''));
	}

	/**
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseFloat
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseValue
	 */
	public function testParseFloatWithApostropheThousandSeparator()
	{
		update_option('onoffice-settings-thousand-separator-custom', "'");
		update_option('onoffice-settings-decimal-separator', '.');
		$this->assertEquals(399999.99, $this->_pInstance->parseFloat("399'999.99"));
		$this->assertEquals(399999.99, $this->_pInstance->parseValue("399'999.99", FieldTypes::FIELD_TYPE_FLOAT));
	}

	/**
	 * Number inputs (e.g. anzahl_zimmer) always submit a dot as decimal point,
	 * so it must not be stripped as a thousand separator: 2.5 rooms must not become 25.
	 *
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseFloat
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseValue
	 */
	public function testParseFloatWithoutThousandSeparatorKeepsDecimalPoint()
	{
		update_option('onoffice-settings-thousand-separator-custom', '.');
		update_option('onoffice-settings-decimal-separator', ',');
		$this->assertEquals(2.5, $this->_pInstance->parseFloat('2.5', false));
		$this->assertEquals(2.5, $this->_pInstance->parseValue('2.5', FieldTypes::FIELD_TYPE_FLOAT, false));
		$this->assertEquals([2.5, 3.5], $this->_pInstance->parseValue(['2.5', '3.5'], FieldTypes::FIELD_TYPE_FLOAT, false));
		$this->assertEquals(2.5, $this->_pInstance->parseFloat('2,5', false));
		$this->assertEquals(1000000, $this->_pInstance->parseFloat('1.000.000', true));
	}

	/**
	 * The separators from the global website settings (ACF) take precedence over the legacy plugin options.
	 *
	 * covers \onOffice\WPlugin\Controller\InputVariableReaderParser::parseFloat
	 */
	public function testParseFloatUsesGlobalPriceFormatSettings()
	{
		update_option('onoffice-settings-thousand-separator-custom', '.');
		update_option('onoffice-settings-decimal-separator', ',');
		update_option('options_general_price_format_thousand_separator', "'");
		update_option('options_general_price_format_decimal_separator', '.');
		$this->assertEquals(1000000.5, $this->_pInstance->parseFloat("1'000'000.5", true));
	}
}