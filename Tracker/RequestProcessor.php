<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\PaidClickChannels\Tracker;

use Piwik\Common;
use Piwik\Plugins\PaidClickChannels\Model\Decision;
use Piwik\Plugins\PaidClickChannels\Model\ParameterNames;
use Piwik\Plugins\PaidClickChannels\Model\UrlRewriter;
use Piwik\Plugins\PaidClickChannels\PaidClickChannels;
use Piwik\Tracker\Cache;
use Piwik\Tracker\Request;

/**
 * Appends campaign parameters to the page URL of a request whose URL carries a click ID of the rules
 * but no campaign parameter. Runs in manipulateRequest(), before any dimension reads the URL, so Matomo
 * core and Marketing Campaigns Reporting detect the campaign as if the ad had sent the parameters, and
 * new visits, masking, consent and URL clean-up stay Matomo's own logic.
 *
 * Holds no state between requests. The click ID is only checked, never stored, removed or changed.
 */
class RequestProcessor extends \Piwik\Tracker\RequestProcessor
{
    private const MASKING_SETTING = 'Piwik\\Plugins\\PrivacyManager\\Settings\\CampaignParameterValuesMasked';

    public function manipulateRequest(Request $request)
    {
        // Raw value: getParam('url') would return an HTML-encoded copy.
        $params = $request->getParams();
        $url = isset($params['url']) ? $params['url'] : null;
        if (!is_string($url) || $url === '' || strlen($url) > UrlRewriter::MAX_URL_LENGTH) {
            return;
        }
        try {
            $idSite = (int) $request->getIdSiteIfExists();
            $attributes = $idSite > 0 ? Cache::getCacheWebsiteAttributes($idSite) : [];
        } catch (\Exception $e) {
            return;
        }
        $config = isset($attributes[PaidClickChannels::CACHE_KEY]) ? $attributes[PaidClickChannels::CACHE_KEY] : null;
        if (!is_array($config) || empty($config['enabled']) || empty($config['rules']) || !UrlRewriter::mentionsClickId($url, $config['rules'])) {
            return;
        }
        $masked = self::isMasked($idSite);
        // Request::hasConsent() exists from Matomo 6.1 on. Before, consent cannot unlock masked values.
        $consent = $masked && method_exists($request, 'hasConsent') ? (bool) $request->hasConsent() : null;

        $result = Decision::rewrite($url, $config, $request->getRawParams(), $masked, $consent, ParameterNames::fromMatomo());
        if ($result === null) {
            Common::printDebug('PaidClickChannels: page URL left unchanged.');
            return;
        }
        $request->setParam('url', $result['url']);
        Common::printDebug('PaidClickChannels: rule "' . $result['clickId'] . '" appended ' . implode(', ', $result['parameters']) . '.');
    }

    private static function isMasked(int $idSite): bool
    {
        if (!class_exists(self::MASKING_SETTING) || !method_exists(self::MASKING_SETTING, 'isEnabled')) {
            return false;
        }
        return (bool) call_user_func([self::MASKING_SETTING, 'isEnabled'], $idSite);
    }
}
