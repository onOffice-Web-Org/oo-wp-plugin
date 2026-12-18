<?php

/**
 *
 *    Copyright (C) 2017 onOffice GmbH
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

use Exception;
use onOffice\WPlugin\Gui\AdminPageAjax;
use onOffice\WPlugin\Model\FormModel;
use onOffice\WPlugin\Model\InputModelBase;
use onOffice\WPlugin\Model\InputModelDB;
use onOffice\WPlugin\Model\InputModelOption;
use onOffice\WPlugin\Utility\__String;
use function __;
use function add_settings_field;
use function add_settings_section;
use function esc_html;
use function esc_html__;
use function register_setting;

/**
 *
 */

class InputModelRenderer
{
	/**
	 * @param FormModel $pFormModel
	 * @throws Exception
	 */
	public function buildForm(FormModel $pFormModel)
	{
		add_settings_section($pFormModel->getGroupSlug(), $pFormModel->getLabel(),
			$pFormModel->getTextCallback(), $pFormModel->getPageSlug());

		foreach ($pFormModel->getInputModel() as $pInputModel) {
			$pInputField = $this->createInputField($pInputModel, $pFormModel);
			add_settings_field($pInputModel->getIdentifier(), $pInputModel->getLabel(),
				[$pInputField, 'render'], $pFormModel->getPageSlug(), $pFormModel->getGroupSlug());
		}
	}


	/**
	 * @param FormModel $pFormModel
	 * @return void
	 * @throws Exception
	 */

	public function buildForAjax(FormModel $pFormModel)
    {
        if ($pFormModel->getIsInvisibleForm()) {
            return;
        }

        foreach ($pFormModel->getInputModel() as $pInputModel) {
            $pInputField = $this->createInputField($pInputModel, $pFormModel);
            $italicText = $pInputModel->getItalicLabel() ? '<i>('.esc_html($pInputModel->getItalicLabel()).')</i>	' : '';
            if ($pInputModel->getHtmlType() !== InputModelBase::HTML_TYPE_LABEL && $pInputModel->getHtmlType() !== InputModelBase::HTML_TYPE_BUTTON && $pInputModel->getHtmlType() !== InputModelBase::HTML_TYPE_SORTABLE_TAGS && $pInputModel->getHtmlType() !== InputModelBase::HTML_VERTICAL_RADIO ) {
                echo '<p id="" class="wp-clearfix custom-input-field">';
                echo '<label class="howto custom-label" for="'. esc_html($pInputField->getGuiId()).'">';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $pInputModel->getLabel() returns safe label text
                echo $pInputModel->getLabel(). $italicText;
                echo '</label>';
                $pInputField->render();
                echo '</p>';
            } else {
                $pInputField->render();
            }
        }
    }


	/**
	 *
	 * @param FormModel $pFormModel
	 *
	 */

	public function registerFields(FormModel $pFormModel)
	{
		foreach ($pFormModel->getInputModel() as $pInputModel) {
			if ($pInputModel instanceof InputModelOption) {
				register_setting($pFormModel->getPageSlug(), $pInputModel->getIdentifier(), [
					'type' => $pInputModel->getType(),
					'description' => $pInputModel->getDescription(),
					'sanitize_callback' => $pInputModel->getSanitizeCallback(),
					'show_in_rest' => $pInputModel->getShowInRest(),
					'default' => $pInputModel->getDefault(),
				]);
			}
		}
	}


	/**
	 *
	 * @param InputModelBase $pInputModel
	 * @param FormModel $pFormModel
	 * @return InputFieldLabelRenderer
	 * @throws Exception
	 */

	private function createInputField(InputModelBase $pInputModel, FormModel $pFormModel)
	{
		$pInstance = null;
		$onOfficeInputFields = true;
		$elementName = $this->getHtmlElementName($pInputModel);

		switch ($pInputModel->getHtmlType())
		{
			case InputModelOption::HTML_TYPE_SELECT:
				$pInstance = new InputFieldSelectRenderer($elementName,
					$pInputModel->getValuesAvailable(), $pInputModel->getDescriptionTextHTML());
				$pInstance->setSelectedValue($pInputModel->getValue());
				$pInstance->setLabelOnlyValues($pInputModel->getLabelOnlyValues());
				if ( $pInputModel->getHintHtml() != null ) {
					$pInstance->setHint( $pInputModel->getHintHtml() );
				}
				$pInstance->setValuesDeletedInOnOffice($pInputModel->getValuesDeletedInOnOffice());
				break;

			case InputModelOption::HTML_TYPE_CHECKBOX:
				$pInstance = new InputFieldCheckboxRenderer($elementName,
					$pInputModel->getValuesAvailable(),  $pInputModel->getDescriptionTextHTML());
				$pInstance->setCheckedValues($pInputModel->getValue());
				if ($pInputModel->getHintHtml() != null) {
					$pInstance->setHint($pInputModel->getHintHtml());
				}
				break;

			case InputModelOption::HTML_TYPE_COMPLEX_SORTABLE_CHECKBOX_LIST:
				$pInstance = new InputFieldComplexSortableListRenderer($elementName,
				$pInputModel->getValuesAvailable());
				$pInstance->setCheckedValues($pInputModel->getValue());
				break;

			case InputModelOption::HTML_TYPE_COMPLEX_SORTABLE_DETAIL_LIST:
				$pContent = new InputFieldComplexSortableDetailListContentDefault();
				$pInstance = new InputFieldComplexSortableDetailListRenderer($elementName,
					[$pInputModel->getValue()]);
				$pInstance->setExtraInputModels($pInputModel->getReferencedInputModels());
				$pInstance->setContentRenderer($pContent);
				$pInstance->setAllFields($pInputModel->getValuesAvailable());
				$pInstance->setIsMultiPage($pInputModel->getIsMultiPage());
				$pInstance->setTemplate($pInputModel->getTemplate());
				$pInstance->setTitlesPerMultipage($pInputModel->getTitlePerMultipageForm());
				break;

			case InputModelOption::HTML_TYPE_CHECKBOX_BUTTON:
				$onOfficeInputFields = false;
				$pInstance = new InputFieldCheckboxButtonRenderer(AdminPageAjax::EXCLUDE_FIELD . $elementName,
					$pInputModel->getValuesAvailable());
				$pInstance->setCheckedValues($pInputModel->getValue());
				$pInstance->setId($pInputModel->getId());
				$pInstance->setLabel($pInputModel->getLabel());
				$pInstance->setOoModule($pFormModel->getOoModule());
				$pInstance->addAdditionalAttribute('class', 'onoffice-possible-input');
				if ($pInputModel->getSpecialDivId() != null) {
					$pInstance->addAdditionalAttribute('data-action-div', $pInputModel->getSpecialDivId());
				}
				break;

			case InputModelOption::HTML_TYPE_RADIO:
				$pInstance = new InputFieldRadioRenderer($elementName,
					$pInputModel->getValuesAvailable(),
					$pInputModel->getDescriptionRadioTextHTML());
				$pInstance->setCheckedValue($pInputModel->getValue());
				break;

			case InputModelOption::HTML_TYPE_TEMPLATE_LIST:
				$pInstance = new InputFieldTemplateListRenderer($elementName,
					$pInputModel->getValuesAvailable());
				$pInstance->setCheckedValue($pInputModel->getValue());
				break;

			case InputModelOption::HTML_TYPE_TEXT:
				$pInstance = new InputFieldTextRenderer('text', $elementName);
				$pInstance->addAdditionalAttribute('size', '50');
				if ($pInputModel->getIsPassword()) {
					$pInstance->addAdditionalAttribute('placeholder',
						__('(Remains unchanged)', 'onoffice-for-wp-websites'));
				} else {
					$placeholder = $pInputModel->getPlaceholder();
					if (!__String::getNew($placeholder)->isEmpty()) {
						$pInstance->addAdditionalAttribute('placeholder', $placeholder);
					}
					$pInstance->setValue($pInputModel->getValue());
				}
				if ($pInputModel->getHintHtml() != null) {
					$pInstance->setHint($pInputModel->getHintHtml());
				}
				if ( $pInputModel->isDeactivate() ) {
					$pInstance->addAdditionalAttribute( 'disabled', true );
				}
				if (!empty($pInputModel->getLanguage())) {
					$langCode = $pInputModel->getLanguage();
					$pInstance->addAdditionalAttribute('data-localized', $langCode);
					$pInstance->addAdditionalAttribute('lang', explode('_', $langCode)[0]); //e.g. "es_ES" → "es"
				}

				break;
			case InputModelOption::HTML_TYPE_HIDDEN:
				$pInstance = new InputFieldTextRenderer('hidden', $elementName);
				$pInstance->setValue($pInputModel->getValue());

				break;

			case InputModelBase::HTML_TYPE_LABEL:
				$pInstance = new InputFieldLabelRenderer
					(null, $elementName, $pInputModel->getValue());
				$pInstance->setLabel($pInputModel->getLabel());
				$pInstance->setValueEnclosure($pInputModel->getValueEnclosure());

				break;
			case InputModelBase::HTML_TYPE_BUTTON:
				$pInstance = new InputFieldButtonRenderer(null, '', $pInputModel->getValue());
				$pInstance->setLabel($pInputModel->getLabel());
				break;

			case InputModelBase::HTML_TYPE_SELECT_TWO:
			    $isMultiple = $pInputModel->getIsMulti();
			    $cssClasses = 'select2 oo-custom-select2';
				$pInstance = new InputFieldSelectTwoRenderer($pInputModel->getIdentifier(), $pInputModel->getValuesAvailable());
				if($isMultiple) {
                    $cssClasses .= ' oo-custom-select2--multiple';
                } else {
                    $cssClasses .= ' oo-custom-select2--single';
                }
                $pInstance->addAdditionalAttribute('class', $cssClasses);
                $pInstance->setMultiple($isMultiple);
				$pInstance->setIsFieldInactive($pInputModel->isFieldInactive());

				if(!$pInputModel->isFieldInactive()){
					$pInstance->setSelectedValue($pInputModel->getValue());
				}
				if ($pInputModel->getHintHtml() != null) {
					$pInstance->setHint($pInputModel->getHintHtml());
				}
				$pInstance->setValuesDeletedInOnOffice($pInputModel->getValuesDeletedInOnOffice());
				break;

			case InputModelOption::HTML_TYPE_NUMBER:
				$pInstance = new InputFieldNumberRenderer($elementName);
				$pInstance->setValue($pInputModel->getValue());
				if ( $pInputModel->getMaxValueHtml() != null ) {
					$pInstance->setMaxValue( $pInputModel->getMaxValueHtml() );
				}
				if ( $pInputModel->getMinValueHtml() !== null ) {
					$pInstance->setMinValue( $pInputModel->getMinValueHtml() );
				}
				if ( $pInputModel->getHintHtml() != null ) {
					$pInstance->setHint( $pInputModel->getHintHtml() );
				}
				break;

			case InputModelOption::HTML_TYPE_EMAIL:
				$pInstance = new InputFieldEmailRenderer('email', $elementName);
				$pInstance->addAdditionalAttribute('size', '50');
				$pInstance->setValue($pInputModel->getValue());
				break;

			case InputModelOption::HTML_TYPE_BUTTON_FIELD:
				$pInstance = new InputFieldButtonAddRemoveRenderer(AdminPageAjax::EXCLUDE_FIELD . $elementName,
				$pInputModel->getValuesAvailable());
				$pInstance->setCheckedValues($pInputModel->getValue());
				$pInstance->setLabel($pInputModel->getLabel());
				$pInstance->setOoModule($pFormModel->getOoModule());
				if ($pInputModel->getSpecialDivId() != null) {
					$pInstance->addAdditionalAttribute('data-action-div', $pInputModel->getSpecialDivId());
				}
				break;

			case InputModelOption::HTML_SEARCH_FIELD_FOR_FIELD_LISTS:
				$pInstance = new InputSearchFieldForFieldListsRenderer(AdminPageAjax::EXCLUDE_FIELD . $elementName, $pInputModel->getValuesAvailable());
				$pInstance->setCheckedValues($pInputModel->getValue());
				$pInstance->setOoModule($pFormModel->getOoModule());
				break;

			case InputModelOption::HTML_GOOGLE_RECAPTCHA_ACCOUNT:
				$pInstance = new InputFieldGoogleRecaptchaAccountRenderer('googleRecaptchaAccount', $elementName);
				$pInstance->addAdditionalAttribute('size', '50');
				$pInstance->setValue($pInputModel->getValue());
				break;

			case InputModelOption::HTML_TYPE_TOGGLE_SWITCH:
                $pInstance = new InputFieldToggleSwitchRenderer('checkbox', $elementName, $pInputModel->getValuesAvailable());

                if ( $pInputModel->isDeactivate() ) {
                    $pInstance->setIsDisabled(true);
                }
                if ( $pInputModel->getHintHtml() != null ) {
                    $pInstance->setHint( $pInputModel->getHintHtml() );
                }
				$pInstance->setCheckedValues($pInputModel->getValue());
			break;

			case InputModelOption::HTML_TYPE_SORTABLE_TAGS:
				$pInstance = new SortableTagsRenderer($elementName, $pInputModel->getValuesAvailable());
				$pInstance->setValue($pInputModel->getValue());
				$pInstance->setLabel($pInputModel->getLabel());
				break;

			case InputModelBase::HTML_TYPE_TEXTAREA:
				$pInstance = new InputFieldTextAreaRenderer('textarea', $elementName);
				$pInstance->setValue($pInputModel->getValue());
				break;
        
			case InputModelBase::HTML_TYPE_EMAIL_SUBJECT:
				$pInstance = new InputFieldSubjectForFormRenderer($elementName, $pInputModel->getValue());
				if ($pInputModel->getHintHtml() != null) {
					$pInstance->setHint($pInputModel->getHintHtml());
				}
			break;
        
			case InputModelOption::HTML_VERTICAL_RADIO:
				$pInstance = new InputFieldVerticalRadioRenderer($elementName, $pInputModel->getValuesAvailable());
				if ($pInputModel->getHintHtml() != null) {
					$pInstance->setHint($pInputModel->getHintHtml());
				}
				$pInstance->setCheckedValue($pInputModel->getValue());
				break;
		}
		if ($pInstance !== null) {
			if ($onOfficeInputFields) {
				$pInstance->addAdditionalAttribute('class', 'onoffice-input');
			}

			if ($pInputModel instanceof InputModelDB) {
				if (!__String::getNew($pInputModel->getModule())->isEmpty()) {
					$module = $pInputModel->getModule();
					$pInstance->addAdditionalAttribute('data-onoffice-module', $module);
				}

				if ($pInputModel->getIgnore()) {
					$pInstance->addAdditionalAttribute('data-onoffice-ignore', 'true');
				}
			}
		}

		return $pInstance;
	}


	/**
	 * @param InputModelBase $pInputModel
	 * @return string New name of HTML element, with brackets if multi == true
	 */

	private function getHtmlElementName(InputModelBase $pInputModel): string
	{
		$name = $pInputModel->getIdentifier();
		switch ($pInputModel->getHtmlType())
		{
			case InputModelOption::HTML_TYPE_SELECT:
			case InputModelOption::HTML_TYPE_CHECKBOX:
			case InputModelOption::HTML_TYPE_CHECKBOX_BUTTON:
			case InputModelOption::HTML_TYPE_TEXT:
			case InputModelOption::HTML_TYPE_HIDDEN:
			case InputModelOption::HTML_TYPE_NUMBER:
			case InputModelOption::HTML_TYPE_EMAIL:
			case InputModelOption::HTML_TYPE_BUTTON_FIELD:
			case InputModelOption::HTML_SEARCH_FIELD_FOR_FIELD_LISTS:
			case InputModelOption::HTML_TYPE_TOGGLE_SWITCH:
			case InputModelOption::HTML_TYPE_SELECT_TWO:
			case InputModelBase::HTML_TYPE_TEXTAREA:
				if ($pInputModel->getIsMulti()) {
					$name .= '[]';
				}
				break;
		}

		return $name;
	}
}
