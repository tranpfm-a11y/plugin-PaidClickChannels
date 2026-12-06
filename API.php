<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels;

use Piwik\API\Request;
use Piwik\Common;
use Piwik\DataTable;
use Piwik\DataTable\Row;
use Piwik\Metrics;
use Piwik\Piwik;
use Piwik\Plugin\Manager;
use Piwik\Plugins\PaidClickChannels\Model\Exclusions;
use Piwik\Plugins\PaidClickChannels\Model\Rules;
use Piwik\Site;
use Piwik\Tracker\PageUrl;

/**
 * Shows how many visits came from ad clicks without campaign parameters, and whether the plugin works
 * for a website. No own archive: the numbers come from Matomo's campaign report.
 *
 * @method static API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    private const MASKING_SETTING = 'Piwik\\Plugins\\PrivacyManager\\Settings\\CampaignParameterValuesMasked';
    private const CONSENT_SETTING = 'Piwik\\Plugins\\PrivacyManager\\Settings\\ConsentAwareAnalytics';
    private const PRIVACY_CONFIG = 'Piwik\\Plugins\\PrivacyManager\\Config';

    /**
     * Visits, share of all campaign visits, conversions and revenue of the collective campaigns named in
     * the rules, with one sub row per click ID (the campaign keyword). Reads Referrers.getCampaigns, also
     * when Marketing Campaigns Reporting is active, and the keywords of the collective campaigns only.
     * Counts exist for requests tracked while the plugin is enabled (log imports and requests with a past
     * time included); older data stays as it was. Requires View access.
     *
     * @param int $idSite
     * @param string $period day, week, month, year or range
     * @param string $date
     * @param bool|string $segment
     * @return array
     */
    public function getSummary($idSite, $period, $date, $segment = false)
    {
        $idSite = self::site($idSite);
        Piwik::checkUserHasViewAccess($idSite);
        self::checkPeriod($period, $date);

        $settings = new MeasurableSettings($idSite);
        $rules = Rules::parseLenient($settings->rules->getValue());
        $ecommerce = (bool) Site::isEcommerceEnabledFor($idSite);

        $groups = [];
        foreach ($rules as $rule) {
            $name = $rule['campaign'];
            if (!isset($groups[$name])) {
                $groups[$name] = ['campaignName' => $name, 'platforms' => [], 'clickIds' => []] + self::emptyMetrics();
            }
            $groups[$name]['platforms'][$rule['source']] = true;
            $groups[$name]['clickIds'][$rule['clickId']] = ['clickId' => $rule['clickId'], 'platform' => $rule['source']] + self::emptyMetrics();
        }

        // Without sub tables: only the rows of the collective names need their keywords (below).
        $query = [
            'idSite' => $idSite, 'period' => $period, 'date' => $date,
            'segment' => is_string($segment) ? $segment : '',
            'format' => 'original', 'filter_limit' => -1, 'format_metrics' => 0,
            'disable_generic_filters' => 1,
        ];
        $table = Request::processRequest('Referrers.getCampaigns', $query, []);
        if (!$table instanceof DataTable) {
            throw new \InvalidArgumentException('Expected a single period. Use period=range for a date range.');
        }

        $campaignVisits = 0;
        foreach ($table->getRows() as $rowId => $row) {
            $columns = self::columns($row);
            if (self::isTotalsRow($columns)) {
                continue;
            }
            $campaignVisits += (int) $columns['nb_visits'];
            // Matomo truncates long campaign reports into an "Others" row (label -1).
            if ($rowId === DataTable::ID_SUMMARY_ROW || $columns['label'] == DataTable::LABEL_SUMMARY_ROW) {
                continue;
            }
            // Archived labels are HTML-encoded and lower case. Decode once before comparing.
            $name = mb_strtolower(Common::unsanitizeInputValue((string) $columns['label']), 'UTF-8');
            if (!isset($groups[$name])) {
                continue;
            }
            $groups[$name] = self::addMetrics($groups[$name], $columns, $ecommerce);
            $idSubtable = (int) $row->getIdSubDataTable();
            if ($idSubtable <= 0) {
                continue;
            }
            $subtable = Request::processRequest('Referrers.getKeywordsFromCampaignId', $query + ['idSubtable' => $idSubtable], []);
            if (!$subtable instanceof DataTable) {
                continue;
            }
            foreach ($subtable->getRows() as $subRow) {
                $sub = self::columns($subRow);
                if (self::isTotalsRow($sub)) {
                    continue;
                }
                $keyword = mb_strtolower(Common::unsanitizeInputValue((string) $sub['label']), 'UTF-8');
                if (!isset($groups[$name]['clickIds'][$keyword])) {
                    $groups[$name]['clickIds'][$keyword] = ['clickId' => $keyword, 'platform' => ''] + self::emptyMetrics();
                }
                $groups[$name]['clickIds'][$keyword] = self::addMetrics($groups[$name]['clickIds'][$keyword], $sub, $ecommerce);
            }
        }

        $total = self::emptyMetrics();
        $rows = [];
        foreach ($groups as $group) {
            $group['platform'] = implode(', ', array_keys($group['platforms']));
            unset($group['platforms']);
            $group['share'] = self::share($group['visits'], $campaignVisits);
            $clickIds = [];
            foreach ($group['clickIds'] as $clickId) {
                $clickId['share'] = self::share($clickId['visits'], $campaignVisits);
                $clickIds[] = $clickId;
            }
            $group['clickIds'] = $clickIds;
            foreach (['visits', 'conversions', 'revenue'] as $metric) {
                $total[$metric] += $group[$metric];
            }
            $rows[] = $group;
        }
        $total['share'] = self::share($total['visits'], $campaignVisits);

        return [
            'enabled' => (bool) $settings->enabled->getValue(),
            'campaignVisits' => $campaignVisits,
            'currency' => Site::getCurrencyFor($idSite),
            'rows' => $rows,
            'total' => $total,
        ];
    }

    /**
     * Whether the plugin works for a website: settings, Marketing Campaigns Reporting, masking and
     * consent, click IDs Matomo would keep in stored page URLs, and warnings. Requires View access.
     *
     * @param int $idSite
     * @return array
     */
    public function getStatus($idSite)
    {
        $idSite = self::site($idSite);
        Piwik::checkUserHasViewAccess($idSite);

        $settings = new MeasurableSettings($idSite);
        $enabled = (bool) $settings->enabled->getValue();
        $rules = Rules::parseLenient($settings->rules->getValue());
        $mcrActive = Manager::getInstance()->isPluginActivated('MarketingCampaignsReporting');
        $masking = class_exists(self::MASKING_SETTING) && method_exists(self::MASKING_SETTING, 'isEnabled')
            && call_user_func([self::MASKING_SETTING, 'isEnabled'], $idSite);
        $consentAware = self::measuresConsentAwareAnalytics($idSite);
        $kept = Exclusions::notCovered($rules, PageUrl::getQueryParametersToExclude($idSite));

        $warnings = [];
        if (!$enabled) {
            $warnings[] = self::warning('notEnabled', 'WarningNotEnabled');
        }
        if (!$rules) {
            $warnings[] = self::warning('noRules', 'WarningNoRules');
        }
        if ($masking) {
            $warnings[] = self::warning('masking', $consentAware ? 'WarningMaskingConsent' : 'WarningMasking');
        } elseif ($consentAware) {
            $warnings[] = self::warning('consentAware', 'WarningConsentAware');
        }
        if ($kept) {
            $warnings[] = self::warning('clickIdKeptInUrls', 'WarningClickIdKept', [implode(', ', $kept)]);
        }
        if (!$mcrActive) {
            $warnings[] = self::warning('noMarketingCampaignsReporting', 'WarningNoMcr');
        }
        $warnings[] = self::warning('disableCampaignParameters', 'WarningDisableCampaignParameters');

        return [
            'enabled' => $enabled,
            'rules' => $rules,
            'mcrActive' => $mcrActive,
            'maskingActive' => (bool) $masking,
            'consentAware' => $consentAware,
            'clickIdsKeptInUrls' => $kept,
            'warnings' => $warnings,
        ];
    }

    /**
     * Whether the website measures consent-aware analytics, decided like
     * Tracker\Request::measuresConsentAwareAnalytics() in Matomo 6.1: switched on for the instance or the
     * website, and cookieless tracking not forced. Null before Matomo 6.1, which has no such setting.
     */
    private static function measuresConsentAwareAnalytics(int $idSite): ?bool
    {
        if (!class_exists(self::CONSENT_SETTING) || !method_exists(self::CONSENT_SETTING, 'isEnabled')) {
            return null;
        }
        if (!call_user_func([self::CONSENT_SETTING, 'isEnabled'], $idSite)) {
            return false;
        }
        if (!class_exists(self::PRIVACY_CONFIG)) {
            return true;
        }
        try {
            $class = self::PRIVACY_CONFIG;
            $config = new $class($idSite);
            return !$config->forceCookielessTracking;
        } catch (\Throwable $e) {
            // Switched on is what counts; without the cookieless setting assume it applies.
            return true;
        }
    }

    private static function site($value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new \InvalidArgumentException('Expected one positive idSite.');
        }
        return $id;
    }

    private static function checkPeriod($period, $date): void
    {
        if (!is_string($period) || !in_array($period, ['day', 'week', 'month', 'year', 'range'], true)
            || !is_string($date) || $date === '') {
            throw new \InvalidArgumentException('Expected period day, week, month, year or range and a date.');
        }
        if ($period !== 'range' && (strpos($date, ',') !== false || preg_match('/^(last|previous)\d+$/iD', $date))) {
            throw new \InvalidArgumentException('Expected a single date. Use period=range for a date range.');
        }
    }

    private static function warning(string $code, string $key, array $arguments = []): array
    {
        return ['code' => $code, 'message' => Piwik::translate('PaidClickChannels_' . $key, $arguments)];
    }

    private static function emptyMetrics(): array
    {
        return ['visits' => 0, 'conversions' => 0, 'revenue' => 0.0];
    }

    private static function share(int $visits, int $campaignVisits): ?float
    {
        return $campaignVisits > 0 ? round($visits / $campaignVisits, 4) : null;
    }

    private static function isTotalsRow(array $columns): bool
    {
        return defined(DataTable::class . '::LABEL_TOTALS_ROW') && isset($columns['label'])
            && $columns['label'] === DataTable::LABEL_TOTALS_ROW;
    }

    private static function addMetrics(array $target, array $columns, bool $ecommerce): array
    {
        list($conversions, $revenue) = self::goals($columns, $ecommerce);
        $target['visits'] += (int) $columns['nb_visits'];
        $target['conversions'] += $conversions;
        $target['revenue'] += $revenue;
        return $target;
    }

    /**
     * Row columns with metric names. Archives can expose numeric metric indexes before Matomo's queued
     * filters rename them (same handling as in CampaignCosts, tested on Matomo 5.14.3 and 6.0.0).
     */
    private static function columns(Row $row): array
    {
        $columns = self::namedMetrics($row->getColumns(), [
            'nb_visits' => 'INDEX_NB_VISITS', 'nb_conversions' => 'INDEX_NB_CONVERSIONS',
            'revenue' => 'INDEX_REVENUE', 'goals' => 'INDEX_GOALS',
        ]);
        if (!isset($columns['nb_visits'])) {
            $columns['nb_visits'] = 0;
        }
        if (!isset($columns['label'])) {
            $columns['label'] = '';
        }
        if (isset($columns['goals']) && is_array($columns['goals'])) {
            foreach ($columns['goals'] as $key => $goal) {
                $columns['goals'][$key] = self::namedMetrics((array) $goal, [
                    'nb_conversions' => 'INDEX_GOAL_NB_CONVERSIONS', 'revenue' => 'INDEX_GOAL_REVENUE',
                ]);
            }
        }
        return $columns;
    }

    private static function namedMetrics(array $columns, array $mapping): array
    {
        foreach ($mapping as $name => $index) {
            $constant = Metrics::class . '::' . $index;
            if (!isset($columns[$name]) && defined($constant) && array_key_exists(constant($constant), $columns)) {
                $columns[$name] = $columns[constant($constant)];
            }
        }
        return $columns;
    }

    /**
     * Conversions and revenue of a campaign row: orders and order revenue for an ecommerce website,
     * otherwise goal conversions and goal revenue, like the campaign report under Goals > Overview
     * ("Conversions overview by type of visit").
     *
     * @return array{0: int, 1: float}
     */
    private static function goals(array $columns, bool $ecommerce): array
    {
        $goals = isset($columns['goals']) && is_array($columns['goals']) ? $columns['goals'] : [];
        if ($ecommerce) {
            foreach (['idgoal=ecommerceOrder', 'idgoal=0', 'ecommerceOrder', 0] as $key) {
                if (isset($goals[$key])) {
                    return [(int) ($goals[$key]['nb_conversions'] ?? 0), (float) ($goals[$key]['revenue'] ?? 0)];
                }
            }
            return [(int) ($columns['goal_ecommerceOrder_nb_conversions'] ?? 0), (float) ($columns['goal_ecommerceOrder_revenue'] ?? 0)];
        }
        $count = 0;
        $amount = 0.0;
        foreach ($goals as $key => $goal) {
            if (preg_match('/^(?:idgoal=)?[1-9]\d*$/D', (string) $key)) {
                $count += (int) ($goal['nb_conversions'] ?? 0);
                $amount += (float) ($goal['revenue'] ?? 0);
            }
        }
        return [(int) ($columns['nb_conversions'] ?? $count), (float) ($columns['revenue'] ?? $amount)];
    }
}
