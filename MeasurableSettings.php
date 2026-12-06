<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels;

use Piwik\Piwik;
use Piwik\Plugins\PaidClickChannels\Model\ParameterNames;
use Piwik\Plugins\PaidClickChannels\Model\RuleError;
use Piwik\Plugins\PaidClickChannels\Model\Rules;
use Piwik\Settings\FieldConfig;
use Piwik\Settings\Setting;

/**
 * Settings per website, shown in "Administration > Websites > Manage" when editing a website.
 * Users with Admin access to the website can change them.
 */
class MeasurableSettings extends \Piwik\Settings\Measurable\MeasurableSettings
{
    /** @var Setting */
    public $enabled;

    /** @var Setting */
    public $rules;

    protected function init()
    {
        $this->enabled = $this->makeSetting('enabled', false, FieldConfig::TYPE_BOOL, function (FieldConfig $field) {
            $field->title = Piwik::translate('PaidClickChannels_SettingEnabled');
            $field->inlineHelp = Piwik::translate('PaidClickChannels_SettingEnabledHelp');
            $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
        });

        $this->rules = $this->makeSetting('rules', Rules::DEFAULT_TEXT, FieldConfig::TYPE_STRING, function (FieldConfig $field) {
            $field->title = Piwik::translate('PaidClickChannels_SettingRules');
            $field->inlineHelp = Piwik::translate('PaidClickChannels_SettingRulesHelp');
            $field->uiControl = FieldConfig::UI_CONTROL_TEXTAREA;
            $field->validate = function ($value) {
                MeasurableSettings::checkRules($value);
            };
            $field->transform = function ($value) {
                return Rules::format(MeasurableSettings::checkRules($value));
            };
        });
    }

    /**
     * Parses the rules text and turns a rule error into a translated message with the line number.
     *
     * @param mixed $value
     * @return array the parsed rules
     * @throws \Exception
     */
    public static function checkRules($value): array
    {
        try {
            return Rules::parse($value, ParameterNames::fromMatomo()->known());
        } catch (RuleError $e) {
            throw new \Exception(Piwik::translate('PaidClickChannels_Error' . $e->getReason(), $e->getTranslationArguments()));
        }
    }
}
