<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\PaidClickChannels\Model\ParameterNames;
use Piwik\Plugins\PaidClickChannels\Model\RuleError;
use Piwik\Plugins\PaidClickChannels\Model\Rules;

/**
 * @group PaidClickChannels
 * @group Plugins
 */
class RulesTest extends TestCase
{
    private const CAMPAIGN_MESSAGE = 'Line 1: the campaign name must not be empty, may have at most 200 characters once URL-encoded'
        . ' (a space or bracket counts 3, an umlaut 6) and no control characters, "," or ";".';

    public function testDefaultsFollowGooglesOrderOfPrecedence()
    {
        $rules = Rules::defaults();
        $this->assertSame(['gclid', 'wbraid', 'gbraid', 'msclkid'], array_column($rules, 'clickId'));
        $this->assertSame(['google', 'google', 'google', 'bing'], array_column($rules, 'source'));
        $this->assertSame(['cpc', 'cpc', 'cpc', 'cpc'], array_column($rules, 'medium'));
        $this->assertSame('(google-ads without campaign parameters)', $rules[0]['campaign']);
        $this->assertSame('(microsoft-ads without campaign parameters)', $rules[3]['campaign']);
        $this->assertSame(Rules::DEFAULT_TEXT, Rules::format($rules));
    }

    public function testDefaultsPassTheCampaignParameterCheck()
    {
        $names = new ParameterNames(ParameterNames::CORE_DEFAULTS['name'], ParameterNames::CORE_DEFAULTS['keyword'], ParameterNames::MCR_DEFAULTS);
        $this->assertCount(4, Rules::parse(Rules::DEFAULT_TEXT, $names->known()));
    }

    public function testValuesAreTrimmedAndStoredInLowerCase()
    {
        $rules = Rules::parse("\r\n  GCLID |Google|CPC|  Ärger (Sammel) <b>  \r\n\r\nMsClkId|BING|Cpc|x\n");
        $this->assertSame([
            ['clickId' => 'gclid', 'source' => 'google', 'medium' => 'cpc', 'campaign' => 'ärger (sammel) <b>'],
            ['clickId' => 'msclkid', 'source' => 'bing', 'medium' => 'cpc', 'campaign' => 'x'],
        ], $rules);
        $this->assertSame("gclid | google | cpc | ärger (sammel) <b>\nmsclkid | bing | cpc | x", Rules::format($rules));
        $this->assertSame([], Rules::parse("\n \n"));
    }

    /**
     * @dataProvider invalidTexts
     */
    public function testErrorsNameTheLine($text, array $reserved, int $line, string $reason, string $message)
    {
        try {
            Rules::parse($text, $reserved);
            $this->fail('RuleError expected');
        } catch (RuleError $e) {
            $this->assertSame($line, $e->getLineNumber());
            $this->assertSame($reason, $e->getReason());
            $this->assertSame($message, $e->getMessage());
        }
    }

    public static function invalidTexts(): array
    {
        $twentyOne = implode("\n", array_map(function ($i) {
            return "id$i | google | cpc | name";
        }, range(1, 21)));
        return [
            'three fields' => ["gclid | google | cpc", [], 1, RuleError::FIELD_COUNT,
                'Line 1: expected 4 fields "click ID | source | medium | campaign name", found 3.'],
            'five fields' => ["\ngclid | google | cpc | a | b", [], 2, RuleError::FIELD_COUNT,
                'Line 2: expected 4 fields "click ID | source | medium | campaign name", found 5.'],
            'click ID with dash' => ["gc-lid | google | cpc | x", [], 1, RuleError::CLICK_ID_INVALID,
                'Line 1: the click ID must start with a letter and contain 2 to 40 lower-case letters, digits or underscores.'],
            'click ID too short' => ["g | google | cpc | x", [], 1, RuleError::CLICK_ID_INVALID,
                'Line 1: the click ID must start with a letter and contain 2 to 40 lower-case letters, digits or underscores.'],
            'click ID with digit first' => ["1gclid | google | cpc | x", [], 1, RuleError::CLICK_ID_INVALID,
                'Line 1: the click ID must start with a letter and contain 2 to 40 lower-case letters, digits or underscores.'],
            'campaign parameter as click ID' => ["UTM_Source | google | cpc | x", ['utm_source'], 1, RuleError::CLICK_ID_RESERVED,
                'Line 1: "utm_source" is a campaign parameter and cannot be used as a click ID.'],
            'duplicate click ID' => ["gclid | google | cpc | x\n\nGclid | google | cpc | y", [], 3, RuleError::CLICK_ID_DUPLICATE,
                'Line 3: the click ID "gclid" is already used in line 1.'],
            'source with space' => ["gclid | goo gle | cpc | x", [], 1, RuleError::SOURCE_INVALID,
                'Line 1: the source must have 1 to 50 lower-case letters, digits, ".", "_" or "-" and start with a letter or digit.'],
            'empty source' => ["gclid |  | cpc | x", [], 1, RuleError::SOURCE_INVALID,
                'Line 1: the source must have 1 to 50 lower-case letters, digits, ".", "_" or "-" and start with a letter or digit.'],
            'medium with umlaut' => ["gclid | google | bezahlt-ä | x", [], 1, RuleError::MEDIUM_INVALID,
                'Line 1: the medium must have 1 to 50 lower-case letters, digits, ".", "_" or "-" and start with a letter or digit.'],
            'campaign name with comma' => ["gclid | google | cpc | a,b", [], 1, RuleError::CAMPAIGN_INVALID,
                self::CAMPAIGN_MESSAGE],
            'campaign name with semicolon' => ["gclid | google | cpc | a;b", [], 1, RuleError::CAMPAIGN_INVALID,
                self::CAMPAIGN_MESSAGE],
            'campaign name with control character' => ["gclid | google | cpc | a\x07b", [], 1, RuleError::CAMPAIGN_INVALID,
                self::CAMPAIGN_MESSAGE],
            'campaign name too long' => ["gclid | google | cpc | " . str_repeat('ä', 201), [], 1, RuleError::CAMPAIGN_INVALID,
                self::CAMPAIGN_MESSAGE],
            'empty campaign name' => ["gclid | google | cpc |  ", [], 1, RuleError::CAMPAIGN_INVALID,
                self::CAMPAIGN_MESSAGE],
            'more than 20 rules' => [$twentyOne, [], 21, RuleError::TOO_MANY, 'Line 21: at most 20 rules are allowed.'],
            'too long' => [str_repeat("\n", 10001), [], 0, RuleError::TOO_LONG, 'The rules may contain at most 10000 characters.'],
            'not text' => [['gclid | google | cpc | x'], [], 0, RuleError::NOT_TEXT, 'The rules must be UTF-8 text.'],
            'invalid UTF-8' => ["gclid | google | cpc | \xff", [], 0, RuleError::NOT_TEXT, 'The rules must be UTF-8 text.'],
        ];
    }

    public function testCampaignNamesAreLimitedByTheirLengthInTheUrl()
    {
        // Counted as appended to the page URL (rawurlencode), because Matomo cuts long page URLs.
        $this->assertCount(1, Rules::parse('gclid | google | cpc | ' . str_repeat('a', 200)));
        $this->assertCount(1, Rules::parse('gclid | google | cpc | ' . str_repeat('ä', 33)));
        // brackets 3 + 3, each "a b" 5: 196 characters once encoded
        $this->assertCount(1, Rules::parse('gclid | google | cpc | (' . str_repeat('a b', 38) . ')'));
        // 201 letters, 34 umlauts (204 once encoded), 67 spaces between two letters (203 once encoded)
        foreach ([str_repeat('a', 201), str_repeat('ä', 34), 'a' . str_repeat(' ', 67) . 'b'] as $name) {
            try {
                Rules::parse('gclid | google | cpc | ' . $name);
                $this->fail('RuleError expected for ' . strlen(rawurlencode($name)) . ' encoded characters');
            } catch (RuleError $e) {
                $this->assertSame(RuleError::CAMPAIGN_INVALID, $e->getReason());
            }
        }
        $this->assertSame(200, Rules::MAX_ENCODED_CAMPAIGN_LENGTH);
    }

    public function testTwentyRulesAreAllowed()
    {
        $text = implode("\n", array_map(function ($i) {
            return "id$i | google | cpc | name";
        }, range(1, 20)));
        $this->assertCount(20, Rules::parse($text));
    }

    public function testTranslationArgumentsStartWithTheLine()
    {
        try {
            Rules::parse("gclid | a | b | c\ngclid | a | b | c");
            $this->fail('RuleError expected');
        } catch (RuleError $e) {
            $this->assertSame([2, 'gclid', 1], $e->getTranslationArguments());
        }
    }

    public function testLenientParsingSkipsInvalidLines()
    {
        $text = "gclid | google | cpc | a\nbroken\ngclid | google | cpc | duplicate\nmsclkid | bing | cpc | b";
        $this->assertSame(['gclid', 'msclkid'], array_column(Rules::parseLenient($text), 'clickId'));
        $this->assertSame([], Rules::parseLenient(null));
        $this->assertSame([], Rules::parseLenient("\xff"));
        $many = implode("\n", array_map(function ($i) {
            return "id$i | google | cpc | name";
        }, range(1, 30)));
        $this->assertCount(Rules::MAX_RULES, Rules::parseLenient($many));
    }
}
