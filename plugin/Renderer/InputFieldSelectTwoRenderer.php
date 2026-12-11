<?php

/**
 *
 *    Copyright (C) 2023 onOffice GmbH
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

namespace onOffice\WPlugin\Renderer;

class InputFieldSelectTwoRenderer extends InputFieldSelectRenderer
{
	/** @var boolean */
	private $_multiple = true;

	/** @var array */
	private $_valuesDeletedInOnOffice = [];

	/**
	 * @return void
	 */
	public function render()
	{

		if($this->getIsFieldInactive()){
			$this->renderInactive();
			return;
		}

		$name = $this->getMultiple() ? $this->getName() . '[]' : $this->getName();
		$output = '<select name="'.esc_html($name).'"'
					.$this->renderAdditionalAttributes()
					.' id="'.esc_html($this->getGuiId()).'"'
					. ($this->getMultiple() ? ' multiple' : '')
					. '>';
		$values = $this->getValue();
		if (array_key_exists('group', $values)) {
			foreach ($values['group'] as $k => $group) {
				$output .= '<optgroup label="' . esc_html($k) . '">';
				foreach ($group as $key => $label) {
					$selected = null;
					if ( is_array( $this->getSelectedValue() ) ) {
						if ( in_array( $key, $this->getSelectedValue(), true ) ) {
							$selected = 'selected="selected"';
						}
					} elseif ( $key == $this->getSelectedValue() ) {
						$selected = 'selected="selected"';
					}
					$output .= '<option value="'.esc_html($key).'" '.$selected.'>'.esc_html($label).'</option>';
				}
				$output .= '</optgroup>';
			}
		} else {
			$selectedValue = $this->getSelectedValue();
			foreach ($values as $key => $label) {
				$selected = null;
				if (
					(is_array($selectedValue) && in_array($key, $this->getSelectedValue()))
					|| $key === $selectedValue
				) {
					$selected = 'selected="selected"';
				}
				$deleted = in_array($key, $this->_valuesDeletedInOnOffice, true)
					? ' data-oo-deleted="1" style="color:red;"' : '';
				$output .= '<option value="'.esc_html($key).'" '.$selected.$deleted.'>'.esc_html($label).'</option>';
			}
		}

		$output .= '</select>';

		// select2 fields only get a hint for errors so far, e.g. contact types deleted in onOffice
		if ($this->getHint() !== '') {
			$output .= '<div class="notice notice-error inline"><p>'.esc_html($this->getHint()).'</p></div>';
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $output is built with escaped values above
        echo $output;
	}

	/**
	 * @return bool
	 */
	public function getMultiple()
	{ return $this->_multiple; }

	/**
	 * @param bool $multiple
	 */
	public function setMultiple($multiple)
	{ $this->_multiple = $multiple; }

	/**
	 * @param array $valuesDeletedInOnOffice
	 */
	public function setValuesDeletedInOnOffice(array $valuesDeletedInOnOffice)
	{ $this->_valuesDeletedInOnOffice = $valuesDeletedInOnOffice; }

}