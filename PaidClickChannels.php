<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels;

use Piwik\Plugins\PaidClickChannels\Model\Rules;
use Piwik\Tracker\Cache;

/**
 * Counts ad clicks that carry a click ID (gclid, wbraid, gbraid, msclkid) but no campaign parameters as
 * campaigns: Tracker/RequestProcessor appends campaign parameters to the page URL before Matomo reads it.
 * The plugin stores nothing besides its website settings, keeps no click ID and makes no external requests.
 */
class PaidClickChannels extends \Piwik\Plugin
{
    /** Key of the website settings in the tracker cache. */
    public const CACHE_KEY = 'PaidClickChannels';

    public function registerEvents()
    {
        return [
            'Tracker.Cache.getSiteAttributes' => 'addSiteAttributes',
            'MeasurableSettings.updated' => 'onMeasurableSettingsUpdated',
        ];
    }

    public function isTrackerPlugin()
    {
        return true;
    }

    /**
     * Puts "enabled" and the checked rules of a website into the tracker cache, so the tracker reads
     * them without a database query.
     *
     * @param array $content
     * @param int $idSite
     */
    public function addSiteAttributes(&$content, $idSite)
    {
        try {
            $settings = new MeasurableSettings((int) $idSite);
            $enabled = (bool) $settings->enabled->getValue();
            $rules = Rules::parseLenient($settings->rules->getValue());
        } catch (\Exception $e) {
            // An unknown website is reported by Matomo itself. Without settings the plugin stays off.
            return;
        }
        $content[self::CACHE_KEY] = ['enabled' => $enabled, 'rules' => $rules];
    }

    /**
     * Matomo rebuilds the cache of the website after saving it in the website form, and saving settings
     * clears the tracker cache (Settings\Storage\Storage::save() in Matomo 5.14 and 6.0). Deleting the
     * cache of the website here as well also covers other ways of saving.
     *
     * @param \Piwik\Settings\Measurable\MeasurableSettings $settings
     * @param int $idSite
     */
    public function onMeasurableSettingsUpdated($settings, $idSite)
    {
        if (!$settings instanceof MeasurableSettings) {
            return;
        }
        Cache::deleteCacheWebsiteAttributes((int) $idSite);
    }
}
