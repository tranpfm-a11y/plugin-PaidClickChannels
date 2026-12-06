<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\Model;

/**
 * Decides for one tracking request whether campaign parameters are appended to the page URL.
 * Tracker/RequestProcessor collects the inputs from Matomo; the decision itself is plain PHP, so the
 * unit tests cover it completely.
 */
final class Decision
{
    /**
     * Decides on Matomo's own reading of the page URL and appends the parameters to the URL as sent.
     *
     * Matomo core (Referrers) and Marketing Campaigns Reporting read campaigns from
     * PageUrl::cleanupUrl(Request::getParam('url')): HTML entities decoded, line breaks and null bytes
     * removed, the URL cut to [Tracker] page_maximum_length and matrix parameters (";" before "?")
     * turned into a query. The decision is made on that reading ($read of the URL as sent). The
     * completed URL is kept only if Matomo reads it as exactly its former reading plus the appended
     * parameters; otherwise (for example an entity or a matrix parameter around the insertion point,
     * or a URL that would become too long) the request stays unchanged.
     *
     * With $stored it is also kept only if Matomo stores the completed URL exactly as the URL as sent,
     * so the plugin never changes a stored page URL: Matomo removes the appended parameters again, and
     * no click ID can stay behind that Matomo would have removed without the plugin (for example in a
     * fragment, which Matomo cleans only while the query is empty).
     *
     * @param string $raw the "url" parameter of the tracking request as sent
     * @param callable $read function (string $url): string, Matomo's reading of a "url" parameter
     * @param mixed $config see rewrite()
     * @param array $trackingParams see rewrite()
     * @param bool $masked see rewrite()
     * @param bool|null $consent see rewrite()
     * @param ParameterNames $names see rewrite()
     * @param array $context see rewrite()
     * @param callable|null $stored function (string $url): string|false, the page URL Matomo would store
     *                              for a "url" parameter (PageUrl::excludeQueryParametersFromUrl())
     * @param string|null $view Matomo's reading of $raw, if already available from the click ID check
     * @return array|null null to leave the request unchanged, otherwise ['url' => URL to set,
     *                    'view' => Matomo's reading of it, 'clickId' => rule click ID, 'parameters' => appended names]
     */
    public static function complete(
        string $raw,
        callable $read,
        $config,
        array $trackingParams,
        bool $masked,
        ?bool $consent,
        ParameterNames $names,
        array $context = [],
        ?callable $stored = null,
        ?string $view = null
    ): ?array {
        if ($raw === '') {
            return null;
        }
        $view = $view ?? $read($raw);
        if (!is_string($view)) {
            return null;
        }
        $result = self::rewrite($view, $config, $trackingParams, $masked, $consent, $names, $context);
        if ($result === null) {
            return null;
        }
        $url = UrlRewriter::append($raw, $result['pairs']);
        if ($read($url) !== $result['url']) {
            return null;
        }
        if ($stored !== null) {
            $before = $stored($raw);
            if (!is_string($before) || $stored($url) !== $before) {
                return null;
            }
        }
        return ['url' => $url, 'view' => $result['url'], 'clickId' => $result['clickId'], 'parameters' => $result['parameters']];
    }

    /**
     * The decision on Matomo's reading of the page URL.
     *
     * @param mixed $url the page URL as Matomo reads it (see complete())
     * @param mixed $config entry of the website in the tracker cache: ['enabled' => bool, 'rules' => array]
     * @param array $trackingParams tracking parameters as sent (Request::getRawParams())
     * @param bool $masked Matomo masks campaign values for this website (for example CNIL policy)
     * @param bool|null $consent Matomo accepts consent for this request; null if this Matomo cannot tell (before 6.1)
     * @param ParameterNames $names campaign parameter lists in effect
     * @param array $context optional further inputs:
     *                       'consentAware' (bool) the website measures consent-aware analytics (Matomo 6.1),
     *                       'referrer' (string) the referrer URL of the request (urlref) as Matomo reads it,
     *                       'siteHosts' (string[]) hosts of the website's URLs,
     *                       'maxLength' (int) [Tracker] page_maximum_length, default 1024
     * @return array|null null to leave the request unchanged, otherwise ['url' => Matomo's reading plus the
     *                    appended parameters, 'pairs' => appended name/value pairs, 'clickId' => rule click ID,
     *                    'parameters' => appended names]
     */
    public static function rewrite($url, $config, array $trackingParams, bool $masked, ?bool $consent, ParameterNames $names, array $context = []): ?array
    {
        $maxLength = isset($context['maxLength']) && (int) $context['maxLength'] > 0 ? (int) $context['maxLength'] : UrlRewriter::DEFAULT_MAX_URL_LENGTH;
        if (!is_string($url) || $url === '' || strlen($url) > $maxLength) {
            return null;
        }
        if (!is_array($config) || empty($config['enabled']) || empty($config['rules']) || !is_array($config['rules'])) {
            return null;
        }
        $rules = $config['rules'];
        if (!UrlRewriter::mentionsClickId($url, $rules)) {
            return null;
        }
        // Where Matomo masks campaign values, only a request with consent Matomo accepts may carry a
        // campaign. The same applies where the website measures consent-aware analytics (Matomo 6.1): its
        // tracking code may withhold campaign parameters until consent, which the server cannot see.
        // Matomo 5 and 6.0 cannot tell (no Request::hasConsent()), so nothing is added there.
        if (($masked || !empty($context['consentAware'])) && $consent !== true) {
            return null;
        }
        // A page reached from the own website is a page change within the visit: a click ID passed on
        // through internal links must not replace the campaign of the visit or start a new visit.
        $referrer = isset($context['referrer']) && is_string($context['referrer']) ? $context['referrer'] : '';
        $siteHosts = isset($context['siteHosts']) && is_array($context['siteHosts']) ? $context['siteHosts'] : [];
        if (UrlRewriter::isInternalReferrer($url, $referrer, $siteHosts)) {
            return null;
        }
        $maps = UrlRewriter::parameterMaps($url);
        $known = $names->known();
        // Real campaign parameters always win, in the query or in the fragment, in any case, also where
        // only the JavaScript tracker reads them (a hashbang route, a second "?").
        if (UrlRewriter::hasCampaignParameter($maps, $known) || UrlRewriter::mentionsCampaignParameter($url, $known)
            || UrlRewriter::ignoresReferrer($maps)) {
            return null;
        }
        // A campaign name sent as tracking parameter: Matomo core takes any value that is not empty.
        foreach ($names->coreNameParameters() as $parameter) {
            if (!empty($trackingParams[$parameter])) {
                return null;
            }
        }
        $rule = UrlRewriter::matchRule($rules, $maps);
        if ($rule === null) {
            return null;
        }
        $pairs = $names->pairsFor($rule);
        if (!$pairs) {
            return null;
        }
        $completed = UrlRewriter::append($url, $pairs);
        // Matomo cuts longer URLs, which would cut the appended parameters as well.
        if (strlen($completed) > $maxLength) {
            return null;
        }
        $parameters = [];
        foreach ($pairs as $pair) {
            $parameters[] = $pair[0];
        }
        return ['url' => $completed, 'pairs' => $pairs, 'clickId' => $rule['clickId'], 'parameters' => $parameters];
    }
}
