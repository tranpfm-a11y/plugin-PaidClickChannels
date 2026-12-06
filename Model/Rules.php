<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\Model;

/**
 * Reads, checks and writes the click ID rules of a website, one rule per line:
 * "click ID | source | medium | campaign name". The first rule whose click ID is in the page URL
 * applies. Plain PHP without Matomo classes, so the unit tests can run it on its own.
 */
final class Rules
{
    public const MAX_RULES = 20;
    public const MAX_TEXT_LENGTH = 10000;
    /**
     * Longest campaign name, counted as it is appended to the page URL (rawurlencode): Matomo cuts page
     * URLs to [Tracker] page_maximum_length (1024 by default), so the appended part has to stay short.
     */
    public const MAX_ENCODED_CAMPAIGN_LENGTH = 200;

    /**
     * Default rules in Google's order of precedence (gclid, then wbraid, then gbraid), then Microsoft
     * Advertising (Bing Ads). Lower case, because Matomo stores campaign names and keywords in lower case.
     */
    public const DEFAULT_TEXT = "gclid | google | cpc | (google-ads without campaign parameters)\n"
        . "wbraid | google | cpc | (google-ads without campaign parameters)\n"
        . "gbraid | google | cpc | (google-ads without campaign parameters)\n"
        . "msclkid | bing | cpc | (microsoft-ads without campaign parameters)";

    private const CLICK_ID_PATTERN = '/^[a-z][a-z0-9_]{1,39}$/D';
    private const SOURCE_MEDIUM_PATTERN = '/^[a-z0-9][a-z0-9._-]{0,49}$/D';

    /**
     * Parses and validates the rules text and stops at the first invalid line.
     *
     * @param mixed $text
     * @param string[] $reservedNames parameter names that cannot be click IDs (campaign parameters)
     * @return array<int, array{clickId: string, source: string, medium: string, campaign: string}>
     * @throws RuleError
     */
    public static function parse($text, array $reservedNames = []): array
    {
        $reserved = array_flip(array_map('strtolower', $reservedNames));
        $rules = [];
        $seen = [];
        foreach (self::lines($text, true) as $number => $line) {
            $rules[] = self::parseLine($line, $number, $reserved, $seen);
        }
        return $rules;
    }

    /**
     * Like parse(), but skips invalid lines instead of failing and keeps at most MAX_RULES rules.
     * Used where an exception would stop tracking, for example for a value changed in the database.
     *
     * @param mixed $text
     * @return array<int, array{clickId: string, source: string, medium: string, campaign: string}>
     */
    public static function parseLenient($text): array
    {
        try {
            $lines = self::lines($text, false);
        } catch (RuleError $e) {
            return [];
        }
        $rules = [];
        $seen = [];
        foreach ($lines as $number => $line) {
            try {
                $rules[] = self::parseLine($line, $number, [], $seen);
            } catch (RuleError $e) {
                continue;
            }
            if (count($rules) >= self::MAX_RULES) {
                break;
            }
        }
        return $rules;
    }

    /**
     * Writes rules in the normalised form that is stored: "a | b | c | d", one per line.
     *
     * @param array<int, array{clickId: string, source: string, medium: string, campaign: string}> $rules
     */
    public static function format(array $rules): string
    {
        $lines = [];
        foreach ($rules as $rule) {
            $lines[] = implode(' | ', [$rule['clickId'], $rule['source'], $rule['medium'], $rule['campaign']]);
        }
        return implode("\n", $lines);
    }

    /**
     * @return array<int, array{clickId: string, source: string, medium: string, campaign: string}>
     */
    public static function defaults(): array
    {
        return self::parse(self::DEFAULT_TEXT);
    }

    /**
     * Non-empty lines keyed by their one-based line number.
     *
     * @param mixed $text
     * @return array<int, string>
     * @throws RuleError
     */
    private static function lines($text, bool $limitCount): array
    {
        if (!is_string($text) || preg_match('//u', $text) !== 1) {
            throw new RuleError(0, RuleError::NOT_TEXT);
        }
        if (strlen($text) > self::MAX_TEXT_LENGTH) {
            throw new RuleError(0, RuleError::TOO_LONG, [self::MAX_TEXT_LENGTH]);
        }
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            if ($limitCount && count($lines) >= self::MAX_RULES) {
                throw new RuleError($index + 1, RuleError::TOO_MANY, [self::MAX_RULES]);
            }
            $lines[$index + 1] = $line;
        }
        return $lines;
    }

    /**
     * @param array<string, int> $reserved lower-case reserved names as keys
     * @param array<string, int> $seen click IDs of earlier lines and their line numbers
     * @throws RuleError
     */
    private static function parseLine(string $line, int $number, array $reserved, array &$seen): array
    {
        $fields = explode('|', $line);
        if (count($fields) !== 4) {
            throw new RuleError($number, RuleError::FIELD_COUNT, [count($fields)]);
        }
        $fields = array_map('trim', $fields);
        $clickId = strtolower($fields[0]);
        $source = strtolower($fields[1]);
        $medium = strtolower($fields[2]);
        $campaign = mb_strtolower($fields[3], 'UTF-8');

        if (!preg_match(self::CLICK_ID_PATTERN, $clickId)) {
            throw new RuleError($number, RuleError::CLICK_ID_INVALID);
        }
        if (isset($reserved[$clickId])) {
            throw new RuleError($number, RuleError::CLICK_ID_RESERVED, [$clickId]);
        }
        if (isset($seen[$clickId])) {
            throw new RuleError($number, RuleError::CLICK_ID_DUPLICATE, [$clickId, $seen[$clickId]]);
        }
        if (!preg_match(self::SOURCE_MEDIUM_PATTERN, $source)) {
            throw new RuleError($number, RuleError::SOURCE_INVALID);
        }
        if (!preg_match(self::SOURCE_MEDIUM_PATTERN, $medium)) {
            throw new RuleError($number, RuleError::MEDIUM_INVALID);
        }
        if (
            $campaign === ''
            || strlen(rawurlencode($campaign)) > self::MAX_ENCODED_CAMPAIGN_LENGTH
            || preg_match('/[,;]|\p{Cc}/u', $campaign)
        ) {
            throw new RuleError($number, RuleError::CAMPAIGN_INVALID);
        }
        $seen[$clickId] = $number;
        return ['clickId' => $clickId, 'source' => $source, 'medium' => $medium, 'campaign' => $campaign];
    }
}
