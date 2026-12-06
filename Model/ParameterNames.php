<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\Model;

/**
 * The campaign parameter lists in effect and the parameter names the plugin appends.
 *
 * Sources: Matomo core reads campaign_var_name and campaign_keyword_var_name (config/global.ini.php),
 * the JavaScript tracker knows the list configCampaignKnownParameters (js/piwik.js, identical in 5.x and
 * 6.x), and Marketing Campaigns Reporting (MCR) reads its own lists, which config.ini.php can change.
 * Only fromMatomo() touches Matomo classes; everything else is plain PHP for the unit tests.
 */
final class ParameterNames
{
    /** js/piwik.js, configCampaignKnownParameters (Matomo 5.x and 6.x). */
    public const JS_KNOWN = [
        'mtm_campaign', 'matomo_campaign', 'mtm_cpn', 'pk_campaign', 'piwik_campaign', 'pk_cpn', 'utm_campaign',
        'mtm_keyword', 'matomo_kwd', 'mtm_kwd', 'pk_keyword', 'piwik_kwd', 'pk_kwd', 'utm_term',
        'mtm_source', 'pk_source', 'utm_source', 'mtm_medium', 'pk_medium', 'utm_medium',
        'mtm_content', 'pk_content', 'utm_content',
        'mtm_cid', 'pk_cid', 'utm_id', 'mtm_clid',
        'mtm_group', 'pk_group',
        'mtm_placement', 'pk_placement',
    ];

    /** config/global.ini.php defaults of campaign_var_name and campaign_keyword_var_name. */
    public const CORE_DEFAULTS = [
        'name' => ['pk_cpn', 'pk_campaign', 'piwik_campaign', 'mtm_campaign', 'matomo_campaign', 'utm_campaign', 'utm_source', 'utm_medium'],
        'keyword' => ['pk_kwd', 'pk_keyword', 'piwik_kwd', 'mtm_kwd', 'mtm_keyword', 'matomo_kwd', 'utm_term'],
    ];

    /** MarketingCampaignsReporting.php defaults (MCR 5.x and 6.x), keyed by role. */
    public const MCR_DEFAULTS = [
        'name' => ['mtm_campaign', 'matomo_campaign', 'mtm_cpn', 'pk_campaign', 'piwik_campaign', 'pk_cpn', 'utm_campaign'],
        'keyword' => ['mtm_keyword', 'matomo_kwd', 'mtm_kwd', 'pk_keyword', 'piwik_kwd', 'pk_kwd', 'utm_term'],
        'source' => ['mtm_source', 'pk_source', 'utm_source'],
        'medium' => ['mtm_medium', 'pk_medium', 'utm_medium'],
        'content' => ['mtm_content', 'pk_content', 'utm_content'],
        'id' => ['mtm_cid', 'pk_cid', 'utm_id', 'mtm_clid'],
        'group' => ['mtm_group', 'pk_group'],
        'placement' => ['mtm_placement', 'pk_placement'],
    ];

    private const PREFERRED = [
        'name' => 'mtm_campaign',
        'keyword' => 'mtm_kwd',
        'source' => 'mtm_source',
        'medium' => 'mtm_medium',
    ];

    /** @var string[] */
    private $coreNames;

    /** @var string[] */
    private $coreKeywords;

    /** @var array<string, string[]>|null lists of MCR by role, null if MCR is not active */
    private $mcr;

    /**
     * @param string[] $coreNames campaign_var_name in effect
     * @param string[] $coreKeywords campaign_keyword_var_name in effect
     * @param array<string, string[]>|null $mcr MCR lists by role (missing roles use the MCR defaults), null without MCR
     */
    public function __construct(array $coreNames, array $coreKeywords, ?array $mcr = null)
    {
        $this->coreNames = self::clean($coreNames);
        $this->coreKeywords = self::clean($coreKeywords);
        if ($mcr === null) {
            $this->mcr = null;
            return;
        }
        $this->mcr = [];
        foreach (self::MCR_DEFAULTS as $role => $defaults) {
            $this->mcr[$role] = isset($mcr[$role]) && is_array($mcr[$role]) ? self::clean($mcr[$role]) : $defaults;
        }
    }

    /**
     * Reads the lists in effect from Matomo: core configuration and, if MCR is active, its DI entries.
     */
    public static function fromMatomo(): self
    {
        list($names, $keywords) = \Piwik\Common::getCampaignParameters();
        $mcr = null;
        if (\Piwik\Plugin\Manager::getInstance()->isPluginActivated('MarketingCampaignsReporting')) {
            $mcr = [];
            foreach (array_keys(self::MCR_DEFAULTS) as $role) {
                $mcr[$role] = self::mcrList($role);
            }
        }
        return new self((array) $names, (array) $keywords, $mcr);
    }

    public function isMcrActive(): bool
    {
        return $this->mcr !== null;
    }

    /**
     * Lower-case names of all campaign parameters Matomo, its JavaScript tracker or MCR would read.
     * A URL that carries one of them with a value is never changed, and none can be a click ID.
     *
     * @return string[]
     */
    public function known(): array
    {
        $all = array_merge($this->coreNames, $this->coreKeywords, self::JS_KNOWN);
        if ($this->mcr !== null) {
            foreach ($this->mcr as $list) {
                $all = array_merge($all, $list);
            }
        }
        return array_values(array_unique(array_map('strtolower', $all)));
    }

    /**
     * Core campaign name parameters. Matomo also reads them as tracking parameters (eg image tracking).
     *
     * @return string[]
     */
    public function coreNameParameters(): array
    {
        return $this->coreNames;
    }

    /**
     * Parameters to append for a rule: campaign name and keyword (the click ID name) always, source and
     * medium only with MCR. Without MCR they would stay in the stored page URL, because core does not
     * exclude mtm_source and mtm_medium.
     *
     * @param array{clickId: string, source: string, medium: string, campaign: string} $rule
     * @return array<int, array{0: string, 1: string}>
     */
    public function pairsFor(array $rule): array
    {
        $names = $this->namesFor('name');
        if (!$names) {
            return [];
        }
        $pairs = [];
        foreach ($names as $name) {
            $pairs[] = [$name, $rule['campaign']];
        }
        foreach ($this->namesFor('keyword') as $name) {
            $pairs[] = [$name, $rule['clickId']];
        }
        foreach ($this->namesFor('source') as $name) {
            $pairs[] = [$name, $rule['source']];
        }
        foreach ($this->namesFor('medium') as $name) {
            $pairs[] = [$name, $rule['medium']];
        }
        return $pairs;
    }

    /**
     * Parameter names for one role. Name and keyword: the preferred mtm_* name if core (and MCR, when
     * active) read it, otherwise the first core name plus the first MCR name if that differs. Source and
     * medium: only with MCR, the preferred name if MCR reads it, otherwise MCR's first name.
     * Every name returned is in a list Matomo or MCR excludes from stored page URLs.
     *
     * @return string[]
     */
    public function namesFor(string $role): array
    {
        $preferred = self::PREFERRED[$role];
        $mcrList = $this->mcr !== null ? $this->mcr[$role] : null;
        if ($role === 'source' || $role === 'medium') {
            if (!$mcrList) {
                return [];
            }
            return [in_array($preferred, $mcrList, true) ? $preferred : $mcrList[0]];
        }
        $coreList = $role === 'name' ? $this->coreNames : $this->coreKeywords;
        if (in_array($preferred, $coreList, true) && ($mcrList === null || in_array($preferred, $mcrList, true))) {
            return [$preferred];
        }
        $names = $coreList ? [$coreList[0]] : [];
        if ($mcrList && (!$names || $mcrList[0] !== $names[0])) {
            $names[] = $mcrList[0];
        }
        return $names;
    }

    /**
     * @return string[]
     */
    private static function clean(array $list): array
    {
        $clean = [];
        foreach ($list as $name) {
            $name = trim((string) $name);
            if ($name !== '' && !in_array($name, $clean, true)) {
                $clean[] = $name;
            }
        }
        return $clean;
    }

    /**
     * One list of MCR from its DI entry ("advanced_campaign_reporting.uri_parameters.campaign_<role>",
     * MCR config/config.php), which maps the MCR column to the parameter names. Falls back to the MCR
     * defaults if an MCR version lacks the entry.
     *
     * @return string[]
     */
    private static function mcrList(string $role): array
    {
        try {
            $entry = \Piwik\Container\StaticContainer::get('advanced_campaign_reporting.uri_parameters.campaign_' . $role);
        } catch (\Throwable $e) {
            return self::MCR_DEFAULTS[$role];
        }
        if (is_array($entry)) {
            $list = reset($entry);
            if (is_array($list)) {
                return $list;
            }
        }
        return self::MCR_DEFAULTS[$role];
    }
}
