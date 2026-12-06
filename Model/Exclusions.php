<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\Model;

/**
 * Checks whether Matomo removes a parameter from stored page URLs. Same matching as
 * UrlHelper::inArrayMatchesRegex() in Matomo 5.14 and 6.0: an entry that is a valid regular expression
 * is matched as one, any other entry is compared without regard to case.
 */
final class Exclusions
{
    /**
     * @param string[] $excluded entries of PageUrl::getQueryParametersToExclude()
     */
    public static function covers(string $parameter, array $excluded): bool
    {
        $parameter = strtolower($parameter);
        foreach ($excluded as $entry) {
            $entry = (string) $entry;
            if (@preg_match($entry, '') === false) {
                if (strcasecmp($entry, $parameter) === 0) {
                    return true;
                }
            } elseif (preg_match($entry, $parameter) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Click IDs of the rules that Matomo would keep in stored page URLs.
     *
     * @param array<int, array{clickId: string}> $rules
     * @param string[] $excluded
     * @return string[]
     */
    public static function notCovered(array $rules, array $excluded): array
    {
        $missing = [];
        foreach ($rules as $rule) {
            if (!self::covers($rule['clickId'], $excluded)) {
                $missing[] = $rule['clickId'];
            }
        }
        return $missing;
    }
}
