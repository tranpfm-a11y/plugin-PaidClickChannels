<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\Tracker;

use Piwik\Common;
use Piwik\Config;
use Piwik\Plugins\PaidClickChannels\Model\Decision;
use Piwik\Plugins\PaidClickChannels\Model\ParameterNames;
use Piwik\Plugins\PaidClickChannels\Model\UrlRewriter;
use Piwik\Plugins\PaidClickChannels\PaidClickChannels;
use Piwik\Plugins\SitesManager\SiteUrls;
use Piwik\Tracker\Cache;
use Piwik\Tracker\PageUrl;
use Piwik\Tracker\Request;
use Piwik\UrlHelper;

/**
 * Appends campaign parameters to the page URL of a request whose URL carries a click ID of the rules
 * but no campaign parameter. Runs in manipulateRequest(), before any dimension reads the URL, so Matomo
 * core and Marketing Campaigns Reporting detect the campaign as if the ad had sent the parameters, and
 * new visits, masking, consent and URL clean-up stay Matomo's own logic.
 *
 * Decides on Matomo's own reading of the URL (Model/Decision::complete()) and keeps the change only if
 * Matomo reads the completed URL as its former reading plus the appended parameters and stores it as
 * the same page URL as the URL as sent (PageUrl::excludeQueryParametersFromUrl()).
 *
 * Holds no state between requests. The click ID is only checked, never stored, removed or changed.
 * Besides getParams(), getParam() and setParam() it uses Request::getRawParams() and getIdSiteIfExists(),
 * which Matomo core uses itself but does not mark as API: check them after Matomo updates.
 */
class RequestProcessor extends \Piwik\Tracker\RequestProcessor
{
    private const MASKING_SETTING = 'Piwik\\Plugins\\PrivacyManager\\Settings\\CampaignParameterValuesMasked';

    public function manipulateRequest(Request $request)
    {
        // The URL as sent (core may have filled it from the Referer header). getParam('url') returns an
        // HTML-encoded copy, so it is only used to read the URL the way Matomo reads it.
        $params = $request->getParams();
        $raw = isset($params['url']) ? $params['url'] : null;
        if (!is_string($raw) || $raw === '') {
            return;
        }
        $url = $raw;
        try {
            $completed = $this->completedUrl($request, $raw);
            if ($completed !== null) {
                $url = $completed;
            }
        } catch (\Throwable $e) {
            // Tracking never fails because of this plugin. The message is left out, it could quote the URL.
            Common::printDebug('PaidClickChannels: page URL left unchanged after an error.');
        }
        // Reading a URL the way Matomo does goes through the request, so the parameter is set at the end.
        $params = $request->getParams();
        if (!isset($params['url']) || $params['url'] !== $url) {
            $request->setParam('url', $url);
        }
    }

    private function completedUrl(Request $request, string $raw): ?string
    {
        $idSite = (int) $request->getIdSiteIfExists();
        if ($idSite <= 0) {
            return null;
        }
        $attributes = Cache::getCacheWebsiteAttributes($idSite);
        $config = isset($attributes[PaidClickChannels::CACHE_KEY]) ? $attributes[PaidClickChannels::CACHE_KEY] : null;
        if (!is_array($config) || empty($config['enabled']) || empty($config['rules']) || !is_array($config['rules'])) {
            return null;
        }
        // Matomo's reading of a page URL, as Referrers and Marketing Campaigns Reporting read it.
        $read = function (string $url) use ($request): string {
            $request->setParam('url', $url);
            return PageUrl::cleanupUrl($request->getParam('url'));
        };
        // The page URL Matomo stores for a "url" parameter (log_action, also log_conversion.url).
        $stored = function (string $url) use ($request, $idSite) {
            $request->setParam('url', $url);
            return PageUrl::excludeQueryParametersFromUrl($request->getParam('url'), $idSite);
        };
        // Cheap test first: a request without a click ID costs one reading of its URL.
        $view = $read($raw);
        if (!UrlRewriter::mentionsClickId($view, $config['rules'])) {
            return null;
        }

        $referrer = Common::unsanitizeInputValue($request->getParam('urlref'));
        if ($referrer && self::preservesReferrer($referrer, $idSite, $attributes['excluded_referrers'] ?? [])) {
            return null;
        }
        $masked = self::isMasked($idSite);
        // Request::measuresConsentAwareAnalytics() and hasConsent() exist from Matomo 6.1 on.
        $consentAware = method_exists($request, 'measuresConsentAwareAnalytics') && (bool) $request->measuresConsentAwareAnalytics();
        $consent = ($masked || $consentAware) && method_exists($request, 'hasConsent') ? (bool) $request->hasConsent() : null;

        $result = Decision::complete($raw, $read, $config, $request->getRawParams(), $masked, $consent, ParameterNames::fromMatomo(), [
            'consentAware' => $consentAware,
            'referrer' => $referrer,
            'siteHosts' => isset($attributes['hosts']) && is_array($attributes['hosts']) ? $attributes['hosts'] : [],
            'maxLength' => self::pageMaximumLength(),
        ], $stored, $view);
        if ($result === null) {
            Common::printDebug('PaidClickChannels: page URL left unchanged.');
            return null;
        }
        Common::printDebug('PaidClickChannels: rule "' . $result['clickId'] . '" appended ' . implode(', ', $result['parameters']) . '.');
        return $result['url'];
    }

    private static function preservesReferrer(string $referrer, int $idSite, array $exclusions): bool
    {
        $parts = parse_url($referrer);
        if (empty($parts['host']) || !UrlHelper::isLookLikeUrl($referrer)) {
            return false;
        }
        // SitesManager includes both global and website exclusions in this website's tracker cache.
        // Match paths and wildcard subdomains with the same helper as Referrers/Columns/Base.
        if ($exclusions) {
            $sites = new SiteUrls();
            $byHost = [];
            foreach ($exclusions as $entry) {
                $sites->addUrlByHost($byHost, $idSite, 'https://' . preg_replace('~^https?://~', '', $entry));
            }
            if (in_array($idSite, $sites->getIdSitesMatchingUrl($parts, $byHost) ?? [], true)) {
                return true;
            }
        }
        // Matomo can derive an AdWords campaign from the publisher URL in an ad referrer.
        $host = $parts['host'];
        if (empty($parts['query']) || (strpos($host, 'googleads') === false && strpos($host, 'doubleclick') === false)) {
            return false;
        }
        $publisher = UrlHelper::getParameterFromQueryString($parts['query'], 'url');
        return is_string($publisher) && !empty(parse_url(trim(urldecode($publisher)), PHP_URL_HOST));
    }

    private static function isMasked(int $idSite): bool
    {
        if (!class_exists(self::MASKING_SETTING) || !method_exists(self::MASKING_SETTING, 'isEnabled')) {
            return false;
        }
        return (bool) call_user_func([self::MASKING_SETTING, 'isEnabled'], $idSite);
    }

    /**
     * [Tracker] page_maximum_length: PageUrl::cleanupString() cuts page URLs to this length.
     */
    private static function pageMaximumLength(): int
    {
        $tracker = Config::getInstance()->Tracker;
        $length = isset($tracker['page_maximum_length']) ? (int) $tracker['page_maximum_length'] : 0;
        return $length > 0 ? $length : UrlRewriter::DEFAULT_MAX_URL_LENGTH;
    }
}
