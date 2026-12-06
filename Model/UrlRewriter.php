<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\Model;

/**
 * Finds click IDs and campaign parameters in a page URL and appends parameters. Works on URL strings
 * byte for byte, so the click ID, all other parameters and the fragment stay as they were.
 * Plain PHP without Matomo classes.
 */
final class UrlRewriter
{
    /** Default of [Tracker] page_maximum_length: Matomo cuts page URLs to this length before reading them. */
    public const DEFAULT_MAX_URL_LENGTH = 1024;
    public const MAX_CLICK_ID_LENGTH = 512;

    /**
     * Cheap first test: does any click ID of the rules appear as "name=" in the URL (any case)?
     *
     * @param array<int, array{clickId: string}> $rules
     */
    public static function mentionsClickId(string $url, array $rules): bool
    {
        foreach ($rules as $rule) {
            if (isset($rule['clickId']) && stripos($url, $rule['clickId'] . '=') !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Splits a URL into the part before the query, the query and the fragment. Unlike parse_url() it
     * keeps every byte and also works for relative URLs. A missing query or fragment is null.
     *
     * @return array{0: string, 1: string|null, 2: string|null}
     */
    public static function split(string $url): array
    {
        $fragment = null;
        $hash = strpos($url, '#');
        if ($hash !== false) {
            $fragment = (string) substr($url, $hash + 1);
            $url = (string) substr($url, 0, $hash);
        }
        $query = null;
        $mark = strpos($url, '?');
        if ($mark !== false) {
            $query = (string) substr($url, $mark + 1);
            $url = (string) substr($url, 0, $mark);
        }
        return [$url, $query, $fragment];
    }

    /**
     * The query string inside a fragment. A fragment that starts with "/" counts from its "?", as in
     * Marketing Campaigns Reporting ("#/landing?gclid=..."), otherwise the whole fragment counts.
     */
    public static function fragmentQuery(string $fragment): string
    {
        if ($fragment !== '' && $fragment[0] === '/') {
            $mark = strpos($fragment, '?');
            return $mark === false ? $fragment : (string) substr($fragment, $mark + 1);
        }
        return $fragment;
    }

    /**
     * Reads a query string with the same splitting rules as Matomo's UrlHelper::getArrayFromQueryString():
     * pairs at "&", the name up to the first "=", "name[]" collects an array, a later value replaces an
     * earlier one. Names are lower-cased, values stay raw (URL-encoded). A name without "=" has the value false.
     *
     * @return array<string, string|false|array>
     */
    public static function parseQuery(string $query): array
    {
        if ($query !== '' && $query[0] === '?') {
            $query = (string) substr($query, 1);
        }
        $result = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $equals = strpos($pair, '=');
            if ($equals === false) {
                $name = $pair;
                $value = false;
            } else {
                $name = (string) substr($pair, 0, $equals);
                $value = (string) substr($pair, $equals + 1);
            }
            $name = strtolower($name);
            $count = 0;
            $base = preg_replace('/(\[|%5b)(\]|%5d)$/', '', $name, -1, $count);
            if ($count > 0 && $base !== '') {
                if (!isset($result[$base]) || !is_array($result[$base])) {
                    $result[$base] = [];
                }
                $result[$base][] = $value;
            } elseif ($name !== '') {
                $result[$name] = $value;
            }
        }
        return $result;
    }

    /**
     * Parameter maps of a URL in the order they are searched: the query, then the fragment read like
     * Marketing Campaigns Reporting reads it, then the whole fragment as Matomo core reads it.
     *
     * @return array<int, array<string, string|false|array>>
     */
    public static function parameterMaps(string $url): array
    {
        list(, $query, $fragment) = self::split($url);
        $maps = [];
        if ($query !== null) {
            $maps[] = self::parseQuery($query);
        }
        if ($fragment !== null) {
            $maps[] = self::parseQuery(self::fragmentQuery($fragment));
            $maps[] = self::parseQuery($fragment);
        }
        return $maps;
    }

    /**
     * A usable click ID value: a string of 1 to 512 characters that decodes to visible ASCII
     * characters without spaces. The value is only checked here, never stored or returned.
     *
     * @param mixed $value
     */
    public static function isValidClickIdValue($value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $value = trim($value);
        if ($value === '' || strlen($value) > self::MAX_CLICK_ID_LENGTH) {
            return false;
        }
        return preg_match('/^[\x21-\x7e]+$/D', urldecode($value)) === 1;
    }

    /**
     * The first rule, in list order, whose click ID carries a usable value in one of the maps.
     *
     * @param array<int, array{clickId: string}> $rules
     * @param array<int, array<string, mixed>> $maps
     */
    public static function matchRule(array $rules, array $maps): ?array
    {
        foreach ($rules as $rule) {
            foreach ($maps as $map) {
                if (array_key_exists($rule['clickId'], $map) && self::isValidClickIdValue($map[$rule['clickId']])) {
                    return $rule;
                }
            }
        }
        return null;
    }

    /**
     * True if one of the known campaign parameters carries a value (any case). Arrays such as
     * "utm_campaign[]=x" do not count, because Matomo ignores them as well.
     *
     * @param array<int, array<string, mixed>> $maps
     * @param string[] $known
     */
    public static function hasCampaignParameter(array $maps, array $known): bool
    {
        $known = array_flip(array_map('strtolower', $known));
        foreach ($maps as $map) {
            foreach ($map as $name => $value) {
                if (isset($known[$name]) && is_string($value) && trim(urldecode($value)) !== '') {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * True if one of the known campaign parameters carries a value anywhere in the URL, searched the way
     * the JavaScript tracker searches for campaign parameters (js/piwik.js, getUrlParameter(): "name=value"
     * after "?", "&" or "#" in the whole URL including the fragment, the value up to the next "&" or "#"),
     * in any case. Unlike Matomo core and Marketing Campaigns Reporting this also finds parameters in a
     * hashbang route ("#!/offer?utm_campaign=x"), in a hash route without a leading "/"
     * ("#offer?utm_campaign=x") and after a second "?" ("?id=5?utm_campaign=x"), where the tracker
     * stores them as the campaign of its attribution cookie.
     *
     * @param string[] $known
     */
    public static function mentionsCampaignParameter(string $url, array $known): bool
    {
        $names = [];
        foreach ($known as $name) {
            if (is_string($name) && $name !== '') {
                $names[] = preg_quote($name, '/');
            }
        }
        if (!$names || !preg_match_all('/[?&#](?:' . implode('|', $names) . ')=([^&#]*)/i', $url, $matches)) {
            return false;
        }
        foreach ($matches[1] as $value) {
            if (trim(urldecode($value)) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * True if the URL asks Matomo to ignore the referrer (ignore_referrer=1 or ignore_referer=1).
     *
     * @param array<int, array<string, mixed>> $maps
     */
    public static function ignoresReferrer(array $maps): bool
    {
        foreach ($maps as $map) {
            foreach (['ignore_referrer', 'ignore_referer'] as $name) {
                if (isset($map[$name]) && $map[$name] === '1') {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * True if the referrer is a page of the same website: its host is the host of the page URL or one of
     * the hosts of the website's URLs (main URL and aliases), compared like Matomo compares hosts (lower
     * case, without a leading "www."). A request reached from the own website is a page change within a
     * visit, not the arrival from an ad, even if the page URL still carries a click ID.
     *
     * @param string[] $siteHosts hosts of the website's URLs (tracker cache entry "hosts")
     */
    public static function isInternalReferrer(string $url, string $referrer, array $siteHosts): bool
    {
        $referrerHost = self::hostOf($referrer);
        if ($referrerHost === null) {
            return false;
        }
        if ($referrerHost === self::hostOf($url)) {
            return true;
        }
        foreach ($siteHosts as $host) {
            if (is_string($host) && $host !== '' && self::canonicalHost($host) === $referrerHost) {
                return true;
            }
        }
        return false;
    }

    /**
     * Appends name=value pairs (encoded with rawurlencode) to the query, before "#". A URL without
     * query parameters whose fragment carries the click ID gets them at the end of the fragment instead:
     * Matomo removes excluded parameters from a fragment only when the query is empty, so a new query
     * would keep a click ID in the fragment of the stored URL on websites that keep URL fragments.
     * "Empty" as in PageUrl::excludeQueryParametersFromUrl(), which tests the query with PHP's empty():
     * no query, "?" and also "?0".
     *
     * @param array<int, array{0: string, 1: string}> $pairs
     */
    public static function append(string $url, array $pairs): string
    {
        $encoded = [];
        foreach ($pairs as $pair) {
            $encoded[] = rawurlencode($pair[0]) . '=' . rawurlencode($pair[1]);
        }
        if (!$encoded) {
            return $url;
        }
        list($base, $query, $fragment) = self::split($url);
        if (($query === null || $query === '' || $query === '0') && $fragment !== null) {
            $fragment = self::join($fragment, $encoded);
        } else {
            $query = self::join((string) $query, $encoded);
        }
        return $base . ($query !== null ? '?' . $query : '') . ($fragment !== null ? '#' . $fragment : '');
    }

    private static function join(string $existing, array $encoded): string
    {
        $last = substr($existing, -1);
        if ($existing === '' || $last === '&' || $last === '?') {
            return $existing . implode('&', $encoded);
        }
        return $existing . '&' . implode('&', $encoded);
    }

    private static function hostOf(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        $host = @parse_url($url, PHP_URL_HOST);
        return is_string($host) && $host !== '' ? self::canonicalHost($host) : null;
    }

    private static function canonicalHost(string $host): string
    {
        $host = mb_strtolower($host, 'UTF-8');
        if (preg_match('/[^\x00-\x7F]/', $host) && function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
            if ($ascii !== false) {
                $host = $ascii;
            }
        }
        return strpos($host, 'www.') === 0 ? (string) substr($host, 4) : $host;
    }
}
