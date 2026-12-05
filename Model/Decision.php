<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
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
     * @param mixed $url raw "url" parameter of the tracking request
     * @param mixed $config entry of the website in the tracker cache: ['enabled' => bool, 'rules' => array]
     * @param array $trackingParams tracking parameters as sent (Request::getRawParams())
     * @param bool $masked Matomo masks campaign values for this website (for example CNIL policy)
     * @param bool|null $consent Matomo accepts consent for this request; null if this Matomo cannot tell (before 6.1)
     * @param ParameterNames $names campaign parameter lists in effect
     * @return array|null null to leave the request unchanged, otherwise
     *                    ['url' => new URL, 'clickId' => rule click ID, 'parameters' => appended names]
     */
    public static function rewrite($url, $config, array $trackingParams, bool $masked, ?bool $consent, ParameterNames $names): ?array
    {
        if (!is_string($url) || $url === '' || strlen($url) > UrlRewriter::MAX_URL_LENGTH) {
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
        // campaign. Matomo 5 and 6.0 cannot tell (no Request::hasConsent()), so nothing is added there.
        if ($masked && $consent !== true) {
            return null;
        }
        $maps = UrlRewriter::parameterMaps($url);
        // Real campaign parameters always win, in the query or in the fragment, in any case.
        if (UrlRewriter::hasCampaignParameter($maps, $names->known()) || UrlRewriter::ignoresReferrer($maps)) {
            return null;
        }
        foreach ($names->coreNameParameters() as $parameter) {
            if (isset($trackingParams[$parameter]) && is_string($trackingParams[$parameter]) && trim($trackingParams[$parameter]) !== '') {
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
        $parameters = [];
        foreach ($pairs as $pair) {
            $parameters[] = $pair[0];
        }
        return ['url' => UrlRewriter::append($url, $pairs), 'clickId' => $rule['clickId'], 'parameters' => $parameters];
    }
}
