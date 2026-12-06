<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

// Loaded only inside the isolated RequestProcessor tests. E2E uses the real Matomo classes.
namespace Piwik;

class Plugin
{
}

class Common
{
    public static $debug = [];

    public static function printDebug($message)
    {
        self::$debug[] = $message;
    }

    public static function unsanitizeInputValue($value)
    {
        return htmlspecialchars_decode($value, ENT_QUOTES);
    }

    public static function getCampaignParameters()
    {
        return [['mtm_campaign'], ['mtm_kwd']];
    }
}

class Config
{
    public $Tracker = ['page_maximum_length' => 1024];

    public static function getInstance()
    {
        return new self();
    }
}

class UrlHelper
{
    public static function isLookLikeUrl($url)
    {
        return strpos($url, 'https://') === 0;
    }

    public static function getParameterFromQueryString($query, $name)
    {
        foreach (explode('&', $query) as $pair) {
            $parts = explode('=', $pair, 2);
            if ($parts[0] === $name) {
                return $parts[1] ?? null;
            }
        }
        return null;
    }
}

namespace Piwik\Plugin;

class Manager
{
    public static function getInstance()
    {
        return new self();
    }

    public function isPluginActivated($plugin)
    {
        return false;
    }
}

namespace Piwik\Plugins\PrivacyManager\Settings;

class CampaignParameterValuesMasked
{
    public static $enabled = false;

    public static function isEnabled($idSite)
    {
        return self::$enabled;
    }
}

namespace Piwik\Plugins\SitesManager;

class SiteUrls
{
    // Exact fixture URLs only. Paths and wildcards are checked against real Matomo in E2E.
    public function addUrlByHost(&$byHost, $idSite, $url)
    {
        $byHost[$url] = [$idSite];
    }

    public function getIdSitesMatchingUrl($parts, $byHost)
    {
        return $byHost['https://' . $parts['host'] . $parts['path']] ?? null;
    }
}

namespace Piwik\Tracker;

class RequestProcessor
{
}

class Cache
{
    public static $attributes;
    public static $fail = false;

    public static function getCacheWebsiteAttributes($idSite)
    {
        if (self::$fail) {
            throw new \RuntimeException('cache unavailable');
        }
        return self::$attributes;
    }
}

class PageUrl
{
    public static $reads = 0;
    public static $storageChecks = 0;
    public static $failRead = 0;
    public static $failStorage = 0;

    public static function cleanupUrl($url)
    {
        if (++self::$reads === self::$failRead) {
            throw new \RuntimeException($url);
        }
        return htmlspecialchars_decode($url, ENT_QUOTES);
    }

    public static function excludeQueryParametersFromUrl($url, $idSite)
    {
        if (++self::$storageChecks === self::$failStorage) {
            throw new \RuntimeException($url);
        }
        return explode('?', $url, 2)[0];
    }
}

class Request
{
    private $raw;
    private $params;

    public function __construct(array $params)
    {
        $this->params = $this->raw = $params;
    }

    public function getIdSiteIfExists()
    {
        return 1;
    }

    public function getParams()
    {
        return $this->params;
    }

    public function getRawParams()
    {
        return $this->raw;
    }

    public function getParam($name)
    {
        return htmlspecialchars($this->params[$name] ?? '', ENT_QUOTES, 'UTF-8');
    }

    public function setParam($name, $value)
    {
        $this->params[$name] = $value;
    }
}

class ConsentAwareRequest extends Request
{
    public $aware = true;
    public $consent = false;
    public $failConsent = false;

    public function measuresConsentAwareAnalytics()
    {
        return $this->aware;
    }

    public function hasConsent()
    {
        if ($this->failConsent) {
            throw new \Error('consent unavailable');
        }
        return $this->consent;
    }
}
