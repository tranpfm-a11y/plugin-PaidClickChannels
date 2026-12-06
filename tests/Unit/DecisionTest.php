<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\PaidClickChannels\Model\Decision;
use Piwik\Plugins\PaidClickChannels\Model\ParameterNames;
use Piwik\Plugins\PaidClickChannels\Model\Rules;

/**
 * Decision for one tracking request, without Matomo: everything the request processor decides.
 *
 * @group PaidClickChannels
 * @group Plugins
 */
class DecisionTest extends TestCase
{
    private const LP = 'https://www.example.test/landing';
    private const GOOGLE = '%28google-ads%20without%20campaign%20parameters%29';
    private const MICROSOFT = '%28microsoft-ads%20without%20campaign%20parameters%29';

    private static function names(bool $mcr = false): ParameterNames
    {
        return new ParameterNames(
            ParameterNames::CORE_DEFAULTS['name'],
            ParameterNames::CORE_DEFAULTS['keyword'],
            $mcr ? ParameterNames::MCR_DEFAULTS : null
        );
    }

    private static function decide($url, array $options = []): ?array
    {
        $config = array_key_exists('config', $options) ? $options['config'] : ['enabled' => true, 'rules' => Rules::defaults()];
        return Decision::rewrite(
            $url,
            $config,
            isset($options['tracking']) ? $options['tracking'] : [],
            !empty($options['masked']),
            array_key_exists('consent', $options) ? $options['consent'] : null,
            self::names(!empty($options['mcr'])),
            isset($options['context']) ? $options['context'] : []
        );
    }

    /**
     * Decision::complete() with a reader that reads URLs like Matomo 5.14 and 6.0 (see matomoReads())
     * and, with the option 'stored', a function for the page URL Matomo would store.
     */
    private static function complete(string $raw, array $options = []): ?array
    {
        $limit = isset($options['context']['maxLength']) ? $options['context']['maxLength'] : 1024;
        return Decision::complete(
            $raw,
            function (string $url) use ($limit): string {
                return self::matomoReads($url, $limit);
            },
            ['enabled' => true, 'rules' => Rules::defaults()],
            [],
            false,
            null,
            self::names(!empty($options['mcr'])),
            isset($options['context']) ? $options['context'] : [],
            isset($options['stored']) ? $options['stored'] : null
        );
    }

    /**
     * Test copy of PageUrl::excludeQueryParametersFromUrl() in Matomo 5.14.3 and 6.0.0 for the URLs of
     * these tests (absolute, no arrays, no characters that Matomo escapes): Matomo's reading of the URL,
     * the fragment dropped unless the website keeps URL fragments, then the excluded parameters removed
     * from the query or, if the query is empty in the sense of PHP's empty() ("" or "0"), from the
     * fragment. UrlHelper::getArrayFromQueryString() drops parameters named "" or "0" on the way. The
     * plugin itself calls Matomo's own function; the end-to-end tests check the real behaviour.
     *
     * @return string|false
     */
    private static function matomoStores(string $url, bool $keepFragments = true)
    {
        $parsed = @parse_url(self::matomoReads($url));
        if (!is_array($parsed) || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }
        $parsed['host'] = mb_strtolower($parsed['host']);
        if (!empty($parsed['fragment'])) {
            $parsed['fragment'] = $keepFragments ? preg_replace('/#$/', '', $parsed['fragment']) : '';
        }
        $excluded = array_merge(
            ['ignore_referrer', 'ignore_referer', 'gclid', 'fbclid', 'msclkid', 'wbraid', 'gbraid', 'jsessionid'],
            ParameterNames::CORE_DEFAULTS['name'],
            ParameterNames::CORE_DEFAULTS['keyword']
        );
        $part = empty($parsed['query']) ? 'fragment' : 'query';
        if (!empty($parsed[$part])) {
            $values = [];
            foreach (explode('&', $parsed[$part]) as $pair) {
                $equals = strpos($pair, '=');
                $name = $equals === false ? $pair : substr($pair, 0, $equals);
                if (!empty($name)) {
                    $values[$name] = $equals === false ? false : substr($pair, $equals + 1);
                }
            }
            $kept = [];
            foreach ($values as $name => $value) {
                if (!in_array(strtolower((string) $name), $excluded, true)) {
                    $kept[] = $value === false ? $name : $name . '=' . $value;
                }
            }
            $parsed[$part] = implode('&', $kept);
        }
        return $parsed['scheme'] . '://' . $parsed['host'] . (isset($parsed['path']) ? $parsed['path'] : '')
            . (!empty($parsed['query']) ? '?' . $parsed['query'] : '')
            . (!empty($parsed['fragment']) ? '#' . $parsed['fragment'] : '');
    }

    /**
     * Test copy of how Matomo 5.14.3 and 6.0.0 read the page URL of a tracking request:
     * Request::getParam('url') (Common::sanitizeInputValues(): html_entity_decode, null bytes removed,
     * htmlspecialchars) and PageUrl::cleanupUrl() (htmlspecialchars_decode, cleanupString(): trim, line
     * breaks and null bytes removed, cut to page_maximum_length, then convertMatrixUrl()). The plugin
     * itself calls Matomo's own functions; the end-to-end tests check the real behaviour.
     */
    private static function matomoReads(string $url, int $limit = 1024): string
    {
        $url = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
        $url = str_replace("\0", '', $url);
        $url = htmlspecialchars_decode(htmlspecialchars($url, ENT_QUOTES, 'UTF-8'), ENT_QUOTES);
        $url = substr(str_replace(["\n", "\r", "\0"], '', trim($url)), 0, $limit);
        $semicolon = strpos($url, ';');
        if ($semicolon === false) {
            return $url;
        }
        $mark = strpos($url, '?');
        $replace = $mark === false;
        if ($mark !== false && $mark > $semicolon) {
            $url = substr_replace($url, ';', $mark, 1);
            $replace = true;
        }
        if ($replace) {
            $url = substr_replace($url, '?', (int) strpos($url, ';'), 1);
            $url = str_replace(';', '&', $url);
        }
        return $url;
    }

    /** A page URL of exactly $length characters with a gclid. */
    private static function urlOfLength(int $length): string
    {
        $start = self::LP . '?gclid=G1&pad=';
        return $start . str_repeat('x', $length - strlen($start));
    }

    public function testClickIdWithoutCampaignParametersBecomesCampaign()
    {
        $result = self::decide('https://www.beispiel.de/angebot?gclid=TEST-ABC123#preise');
        $this->assertSame(
            'https://www.beispiel.de/angebot?gclid=TEST-ABC123&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid#preise',
            $result['url']
        );
        $this->assertSame('gclid', $result['clickId']);
        $this->assertSame(['mtm_campaign', 'mtm_kwd'], $result['parameters']);
    }

    public function testMarketingCampaignsReportingAddsSourceAndMedium()
    {
        $result = self::decide(self::LP . '?gclid=A1', ['mcr' => true]);
        $this->assertSame(self::LP . '?gclid=A1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid&mtm_source=google&mtm_medium=cpc', $result['url']);
        $this->assertSame(['mtm_campaign', 'mtm_kwd', 'mtm_source', 'mtm_medium'], $result['parameters']);
    }

    public function testMicrosoftAdvertisingClick()
    {
        $result = self::decide(self::LP . '?msclkid=0123456789abcdef0123456789abcdef', ['mcr' => true]);
        $this->assertSame('msclkid', $result['clickId']);
        $this->assertStringEndsWith('&mtm_campaign=' . self::MICROSOFT . '&mtm_kwd=msclkid&mtm_source=bing&mtm_medium=cpc', $result['url']);
    }

    /**
     * @dataProvider urlsWithCampaignParameters
     */
    public function testRealCampaignParametersAreNeverOverwritten(string $url, bool $mcr)
    {
        $this->assertNull(self::decide($url, ['mcr' => $mcr]));
    }

    public static function urlsWithCampaignParameters(): array
    {
        return [
            'utm_campaign' => [self::LP . '?gclid=A1&utm_campaign=winter', false],
            'utm_campaign before the click ID' => [self::LP . '?utm_campaign=winter&gclid=A1', false],
            'utm_source only' => [self::LP . '?gclid=A1&utm_source=google', false],
            'utm_medium only' => [self::LP . '?gclid=A1&utm_medium=cpc', false],
            'utm_term only' => [self::LP . '?gclid=A1&utm_term=shoes', false],
            'utm_content only (tracker list)' => [self::LP . '?gclid=A1&utm_content=banner', false],
            'utm_content only with MCR' => [self::LP . '?gclid=A1&utm_content=banner', true],
            'utm_id only' => [self::LP . '?gclid=A1&utm_id=123', false],
            'mtm_campaign' => [self::LP . '?gclid=A1&mtm_campaign=winter', false],
            'mtm_cid' => [self::LP . '?gclid=A1&mtm_cid=42', false],
            'mtm_kwd only' => [self::LP . '?gclid=A1&mtm_kwd=shoes', false],
            'pk_campaign' => [self::LP . '?gclid=A1&pk_campaign=winter', false],
            'pk_kwd only' => [self::LP . '?gclid=A1&pk_kwd=shoes', false],
            'pk_source with MCR' => [self::LP . '?gclid=A1&pk_source=google', true],
            'matomo_campaign' => [self::LP . '?msclkid=A1&matomo_campaign=winter', false],
            'piwik_campaign' => [self::LP . '?wbraid=A1&piwik_campaign=winter', false],
            'upper-case parameter name' => [self::LP . '?gclid=A1&UTM_CAMPAIGN=winter', false],
            'campaign parameter in the fragment' => [self::LP . '?gclid=A1#/offer?utm_campaign=winter', false],
            'both in the fragment' => [self::LP . '#gclid=A1&mtm_campaign=winter', false],
            // Only the JavaScript tracker reads these (review 05.12.2026, S2).
            'hashbang route' => [self::LP . '?gclid=A1#!/offer?utm_campaign=hashbang', false],
            'click ID and campaign in a hashbang route' => [self::LP . '#!/offer?utm_campaign=hashbang&gclid=A1', false],
            'hash route without leading slash' => [self::LP . '?gclid=A1#offer?utm_campaign=x', false],
            'second question mark' => [self::LP . '?x=1?utm_campaign=second&gclid=A1', false],
            'second question mark, utm_source only' => [self::LP . '?id=5?utm_source=google&gclid=A1', false],
            'second question mark, utm_content with MCR' => [self::LP . '?id=5?utm_content=banner&gclid=A1', true],
            'second hash' => [self::LP . '?gclid=A1#top#utm_campaign=x', false],
            'already completed URL' => [self::LP . '?gclid=A1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid', false],
        ];
    }

    public function testEmptyCampaignParameterDoesNotCount()
    {
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1&utm_campaign='));
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1&utm_campaign=%20'));
        // Matomo ignores an array campaign value, so it does not count either.
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1&utm_campaign[]=x'));
        // Also in a hashbang route.
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1#!/offer?utm_campaign='));
    }

    public function testHashbangRouteOrSecondQuestionMarkWithoutCampaignParametersIsCompleted()
    {
        $this->assertSame(
            self::LP . '?gclid=A1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid#!/offer?x=1',
            self::decide(self::LP . '?gclid=A1#!/offer?x=1')['url']
        );
        $this->assertSame(
            self::LP . '?x=1?y=2&gclid=A1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid',
            self::decide(self::LP . '?x=1?y=2&gclid=A1')['url']
        );
        // An encoded parameter name is no campaign parameter for Matomo or its JavaScript tracker.
        $this->assertNotNull(self::decide(self::LP . '?x=1?utm%5Fcampaign=y&gclid=A1'));
    }

    public function testCampaignNameSentAsTrackingParameterWins()
    {
        $this->assertNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['pk_campaign' => 'image-tracking']]));
        $this->assertNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['utm_source' => 'newsletter']]));
        // Matomo core takes any value that is not empty, also spaces (review 05.12.2026, K2). An array is
        // no campaign name for Matomo, the plugin still leaves the request alone.
        $this->assertNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['pk_campaign' => ' ']]));
        $this->assertNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['mtm_campaign' => "\t"]]));
        $this->assertNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['pk_campaign' => ['x']]]));
        // Matomo core reads only campaign names from tracking parameters, a keyword alone sets no campaign,
        // and neither does an empty value or "0" (PHP empty()).
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['pk_kwd' => 'x', 'pk_campaign' => '']]));
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['pk_campaign' => '0']]));
    }

    public function testIgnoreReferrerLeavesTheVisitDirect()
    {
        $this->assertNull(self::decide(self::LP . '?gclid=A1&ignore_referrer=1'));
        $this->assertNull(self::decide(self::LP . '?ignore_referer=1&gclid=A1'));
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1&ignore_referrer=0'));
    }

    /**
     * @dataProvider unusableClickIds
     */
    public function testUnusableClickIdChangesNothing(string $url)
    {
        $this->assertNull(self::decide($url));
    }

    public static function unusableClickIds(): array
    {
        return [
            'empty value' => [self::LP . '?gclid='],
            'no equals sign' => [self::LP . '?gclid'],
            'only spaces' => [self::LP . '?gclid=%20%20'],
            'array' => [self::LP . '?gclid[]=A1'],
            'encoded array' => [self::LP . '?gclid%5B%5D=A1'],
            'longer than 512 characters' => [self::LP . '?gclid=' . str_repeat('a', 513)],
            'control character' => [self::LP . '?gclid=A%0A1'],
            'raw control character' => [self::LP . "?gclid=A\x011"],
            'space inside' => [self::LP . '?gclid=A%201'],
            'plus decodes to a space' => [self::LP . '?gclid=A+1'],
            'other parameter with the same ending' => [self::LP . '?xgclid=A1'],
            'not a parameter' => ['https://www.example.test/gclid=A1/page'],
        ];
    }

    public function testExactly512CharactersAreAccepted()
    {
        $this->assertNotNull(self::decide(self::LP . '?gclid=' . str_repeat('a', 512)));
    }

    public function testMultipleClickIdsFollowTheRuleOrder()
    {
        $this->assertSame('gclid', self::decide(self::LP . '?msclkid=M1&gclid=G1')['clickId']);
        $this->assertSame('gclid', self::decide(self::LP . '?wbraid=W1&gclid=G1')['clickId']);
        $this->assertSame('wbraid', self::decide(self::LP . '?gbraid=B1&wbraid=W1')['clickId']);
        // An unusable value does not block the next rule.
        $this->assertSame('wbraid', self::decide(self::LP . '?gclid=&wbraid=W1')['clickId']);
        $result = self::decide(self::LP . '?gclid=G1&wbraid=W1');
        $this->assertStringEndsWith('&mtm_kwd=gclid', $result['url']);
        $this->assertSame(1, substr_count($result['url'], 'mtm_campaign='));
    }

    public function testUpperCaseClickIdIsRecognisedAndKeptAsItIs()
    {
        $result = self::decide(self::LP . '?GCLID=AbC-123');
        $this->assertSame('gclid', $result['clickId']);
        $this->assertSame(self::LP . '?GCLID=AbC-123&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid', $result['url']);
        $this->assertSame('msclkid', self::decide(self::LP . '?MsClkId=X1')['clickId']);
    }

    public function testOnlyRequestsWithClickIdAreChanged()
    {
        // The landing page carries the click ID, the next page of the visit does not: it stays as it is,
        // so Matomo keeps the visit's campaign from the first page view.
        $landing = self::decide(self::LP . '?gclid=G1');
        $this->assertNotNull($landing);
        $this->assertNull(self::decide('https://www.example.test/next-page'));
        $this->assertNull(self::decide('https://www.example.test/next-page?page=2'));
        // A reload or an event on the landing page gets exactly the same campaign values, which Matomo
        // does not treat as a campaign change, so no second visit starts.
        $this->assertSame($landing, self::decide(self::LP . '?gclid=G1'));
        $this->assertSame($landing['parameters'], self::decide(self::LP . '?gclid=OTHER')['parameters']);
        $this->assertStringEndsWith('&mtm_kwd=gclid', self::decide(self::LP . '?gclid=OTHER')['url']);
    }

    public function testSettingOffOrMissingChangesNothing()
    {
        $url = self::LP . '?gclid=G1';
        $this->assertNull(self::decide($url, ['config' => ['enabled' => false, 'rules' => Rules::defaults()]]));
        $this->assertNull(self::decide($url, ['config' => null]));
        $this->assertNull(self::decide($url, ['config' => []]));
        $this->assertNull(self::decide($url, ['config' => ['enabled' => true, 'rules' => []]]));
        $this->assertNull(self::decide($url, ['config' => ['enabled' => true, 'rules' => Rules::parse('msclkid | bing | cpc | x')]]));
    }

    public function testMaskingWithoutConsentSupportChangesNothing()
    {
        // Matomo 5 and 6.0: campaign values masked, Request::hasConsent() does not exist.
        $this->assertNull(self::decide(self::LP . '?gclid=G1', ['masked' => true, 'consent' => null]));
    }

    public function testMaskingWithoutConsentChangesNothing()
    {
        $this->assertNull(self::decide(self::LP . '?gclid=G1', ['masked' => true, 'consent' => false]));
    }

    public function testMaskingWithAcceptedConsentAddsTheCampaign()
    {
        $this->assertNotNull(self::decide(self::LP . '?gclid=G1', ['masked' => true, 'consent' => true]));
    }

    public function testConsentDoesNotMatterWithoutMasking()
    {
        $this->assertNotNull(self::decide(self::LP . '?gclid=G1', ['masked' => false, 'consent' => false]));
        $this->assertNotNull(self::decide(self::LP . '?gclid=G1', ['masked' => false, 'consent' => null]));
    }

    public function testClickIdOnlyInTheFragment()
    {
        $this->assertSame(
            'https://www.example.test/#/lp?gclid=G1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid',
            self::decide('https://www.example.test/#/lp?gclid=G1')['url']
        );
        $this->assertSame(
            'https://www.example.test/?#gclid=G1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid',
            self::decide('https://www.example.test/?#gclid=G1')['url']
        );
        // Matomo treats the query "0" as empty (PHP empty()) and then cleans the fragment.
        $this->assertSame(
            'https://www.example.test/?0#gclid=G1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid',
            self::decide('https://www.example.test/?0#gclid=G1')['url']
        );
        // With query parameters the campaign goes into the query, the fragment stays unchanged.
        $this->assertSame(
            'https://www.example.test/?ref=1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid#/lp?gclid=G1',
            self::decide('https://www.example.test/?ref=1#/lp?gclid=G1')['url']
        );
    }

    public function testInvalidUrlsChangeNothing()
    {
        $this->assertNull(self::decide(''));
        $this->assertNull(self::decide(null));
        $this->assertNull(self::decide(['https://www.example.test/?gclid=G1']));
        $this->assertNull(self::decide(self::LP . '?gclid=G1&x=' . str_repeat('a', 8192)));
    }

    public function testCustomRulesAndCampaignNames()
    {
        $rules = Rules::parse("li_fat_id | linkedin | paid_social | (linkedin ads)\ngclid | google | cpc | Google Sammel");
        $result = self::decide(self::LP . '?li_fat_id=abc', ['config' => ['enabled' => true, 'rules' => $rules], 'mcr' => true]);
        $this->assertSame(self::LP . '?li_fat_id=abc&mtm_campaign=%28linkedin%20ads%29&mtm_kwd=li_fat_id&mtm_source=linkedin&mtm_medium=paid_social', $result['url']);
        $result = self::decide(self::LP . '?gclid=G1', ['config' => ['enabled' => true, 'rules' => $rules]]);
        $this->assertStringEndsWith('&mtm_campaign=google%20sammel&mtm_kwd=gclid', $result['url']);
    }

    public function testRelativeUrlAndTrailingSeparators()
    {
        $this->assertSame('/landing?gclid=G1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid', self::decide('/landing?gclid=G1&')['url']);
    }

    /**
     * Matomo reads these URLs with a real campaign parameter (Referrers\Columns\Base and MCR use
     * PageUrl::cleanupUrl()), so the plugin must not add one that Matomo would read first.
     *
     * @dataProvider urlsWhereMatomoReadsACampaign
     */
    public function testMatomosReadingOfTheUrlDecides(string $raw)
    {
        $this->assertStringContainsString('utm_campaign=winter', self::matomoReads($raw));
        $this->assertNull(self::complete($raw));
    }

    public static function urlsWhereMatomoReadsACampaign(): array
    {
        return [
            'HTML entity &amp;' => [self::LP . '?id=5&amp;utm_campaign=winter&gclid=G1'],
            'numeric entity &#038; (WordPress esc_url)' => [self::LP . '?page_id=5&#038;utm_campaign=winter&gclid=G1'],
            'matrix parameter before the query' => [self::LP . ';utm_campaign=winter?gclid=G1'],
            'matrix parameters without query' => [self::LP . ';utm_campaign=winter;gclid=G1'],
            'line break in the parameter name' => [self::LP . "?utm_camp\naign=winter&gclid=G1"],
            'carriage return in the parameter name' => [self::LP . "?utm_camp\raign=winter&gclid=G1"],
            'null byte in the parameter name' => [self::LP . "?utm_camp\0aign=winter&gclid=G1"],
            'entity for "="' => [self::LP . '?utm_campaign&#61;winter&gclid=G1'],
        ];
    }

    public function testCompletedUrlKeepsTheUrlAsSentAndMatomoReadsTheAddedParameters()
    {
        $result = self::complete(self::LP . '?id=5&amp;gclid=G1');
        $this->assertSame(self::LP . '?id=5&amp;gclid=G1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid', $result['url']);
        $this->assertSame(self::LP . '?id=5&gclid=G1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid', $result['view']);
        $this->assertSame($result['view'], self::matomoReads($result['url']));

        $result = self::complete(self::LP . ';jsessionid=abc?gclid=G1');
        $this->assertSame(self::LP . ';jsessionid=abc?gclid=G1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid', $result['url']);
        $this->assertSame(self::LP . '?jsessionid=abc&gclid=G1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid', $result['view']);

        // A click ID only Matomo's reading reveals (the URL as sent has a parameter "amp;gclid").
        $this->assertSame('gclid', self::complete(self::LP . '?x=1&amp;gclid=G1')['clickId']);
        // Plain URLs: Matomo reads them as sent.
        $result = self::complete('https://www.beispiel.de/angebot?gclid=TEST-ABC123#preise');
        $this->assertSame($result['view'], $result['url']);
        $this->assertSame(self::decide('https://www.beispiel.de/angebot?gclid=TEST-ABC123#preise')['url'], $result['url']);
    }

    /**
     * Matomo would read the completed URL differently than its former reading plus the parameters,
     * so the request stays unchanged.
     *
     * @dataProvider urlsMatomoWouldReadDifferently
     */
    public function testUnchangedWhereMatomoWouldReadTheCompletedUrlDifferently(string $raw)
    {
        $this->assertNotNull(self::decide(self::matomoReads($raw)), 'Matomo reads a click ID without campaign');
        $this->assertNull(self::complete($raw));
    }

    public static function urlsMatomoWouldReadDifferently(): array
    {
        return [
            // The "#" of the entity would end up behind the insertion point: the click ID would stay in
            // the fragment of the stored URL on websites that keep URL fragments.
            'numeric entity &#038; before the click ID' => [self::LP . '?page_id=5&#038;gclid=G1'],
            'numeric entity for "=" of the click ID' => [self::LP . '?gclid&#61;G1'],
            'matrix parameter, click ID in the fragment' => [self::LP . ';x=1#gclid=G1'],
            'space at the end' => [self::LP . '?gclid=G1 '],
        ];
    }

    /**
     * Matomo cuts page URLs to [Tracker] page_maximum_length (1024 by default) before reading them.
     * Without Marketing Campaigns Reporting the plugin appends 78 characters, with it 111.
     */
    public function testParametersAreOnlyAddedIfMatomoKeepsThemCompletely()
    {
        $this->assertSame(78, strlen('&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid'));
        foreach ([900 => true, 946 => true, 947 => false, 950 => false, 1000 => false, 1024 => false, 1100 => false] as $length => $changed) {
            $url = self::urlOfLength($length);
            $this->assertSame($changed, self::decide($url) !== null, "decide, $length characters");
            $this->assertSame($changed, self::complete($url) !== null, "complete, $length characters");
        }
        $this->assertNotNull(self::decide(self::urlOfLength(913), ['mcr' => true]));
        $this->assertNull(self::decide(self::urlOfLength(914), ['mcr' => true]));
        $this->assertNull(self::complete(self::urlOfLength(914), ['mcr' => true]));
        // A larger page_maximum_length allows longer URLs.
        $this->assertNotNull(self::decide(self::urlOfLength(1100), ['context' => ['maxLength' => 2048]]));
        $this->assertNotNull(self::complete(self::urlOfLength(1100), ['context' => ['maxLength' => 2048]]));
        $this->assertNull(self::decide(self::urlOfLength(1100), ['context' => ['maxLength' => 1100]]));
    }

    public function testInternalPageChangeKeepsTheCampaignOfTheVisit()
    {
        // The website passes the click ID on through internal links: the next page is no ad click.
        $next = 'https://www.example.test/next?gclid=G1';
        $this->assertNull(self::decide($next, ['context' => ['referrer' => self::LP . '?utm_campaign=brand&gclid=G1']]));
        $this->assertNull(self::decide($next, ['context' => ['referrer' => 'https://WWW.example.test/']]));
        $this->assertNull(self::decide($next, ['context' => ['referrer' => 'http://example.test/page']]));
        // Another host of the website (main URL or alias).
        $this->assertNull(self::decide($next, ['context' => ['referrer' => 'https://checkout.example.test/cart', 'siteHosts' => ['www.example.test', 'Checkout.Example.Test']]]));
        // The landing page itself, a reload and its events carry the external referrer or none.
        $this->assertNotNull(self::decide($next, ['context' => ['referrer' => 'https://www.google.com/']]));
        $this->assertNotNull(self::decide($next, ['context' => ['referrer' => '']]));
        $this->assertNotNull(self::decide($next, ['context' => ['referrer' => 'not a url']]));
        $this->assertNotNull(self::decide($next, ['context' => ['referrer' => 'https://example.test.evil.test/', 'siteHosts' => ['example.test']]]));
    }

    public function testConsentAwareAnalyticsWithoutMaskingWaitsForConsent()
    {
        // Matomo 6.1: the website measures consent-aware analytics, its tracking code may withhold
        // campaign parameters until consent, which the server cannot see.
        $url = self::LP . '?gclid=G1';
        $this->assertNull(self::decide($url, ['context' => ['consentAware' => true], 'consent' => false]));
        $this->assertNull(self::decide($url, ['context' => ['consentAware' => true], 'consent' => null]));
        $this->assertNotNull(self::decide($url, ['context' => ['consentAware' => true], 'consent' => true]));
        $this->assertNotNull(self::decide($url, ['context' => ['consentAware' => false], 'consent' => false]));
        $this->assertNotNull(self::decide($url, ['masked' => true, 'context' => ['consentAware' => true], 'consent' => true]));
    }

    /**
     * Query "0" with the click ID in the fragment on a website that keeps URL fragments (review
     * 05.12.2026, S1): Matomo cleans the fragment only while the query is empty in the sense of PHP's
     * empty(), and "0" is empty. The plugin appends to the fragment there, so Matomo stores the same
     * page URL as without the plugin, without the click ID.
     */
    public function testQueryZeroWithClickIdInTheFragmentKeepsTheStoredUrl()
    {
        $added = '&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid';
        $raw = self::LP . '?0#gclid=G1';
        $result = self::complete($raw, ['stored' => function (string $url) {
            return self::matomoStores($url);
        }]);
        $this->assertSame($raw . $added, $result['url']);
        $this->assertSame(self::LP, self::matomoStores($raw));
        $this->assertSame(self::LP, self::matomoStores($result['url']));
        // Appended to the query instead, Matomo would clean only the query and store the click ID.
        $this->assertSame(self::LP . '#gclid=G1', self::matomoStores(self::LP . '?0' . $added . '#gclid=G1'));
        // Without kept fragments Matomo drops the fragment anyway.
        $this->assertSame(self::LP, self::matomoStores($result['url'], false));
        // "?00" is no empty query: Matomo itself keeps the click ID in the fragment, with and without the
        // plugin, and the plugin changes nothing about that.
        $raw = self::LP . '?00#gclid=G1';
        $result = self::complete($raw, ['stored' => function (string $url) {
            return self::matomoStores($url);
        }]);
        $this->assertSame(self::LP . '?00' . $added . '#gclid=G1', $result['url']);
        $this->assertSame(self::LP . '?00#gclid=G1', self::matomoStores($raw));
        $this->assertSame(self::matomoStores($raw), self::matomoStores($result['url']));
    }

    /**
     * The general safety net behind S1: whatever the reason, a change that would make Matomo store
     * another page URL than without the plugin is dropped.
     */
    public function testChangeIsDroppedIfMatomoWouldStoreAnotherPageUrl()
    {
        $raw = self::LP . '?gclid=G1';
        $seen = [];
        $result = self::complete($raw, ['stored' => function (string $url) use (&$seen) {
            $seen[] = $url;
            return self::matomoStores($url);
        }]);
        $this->assertNotNull($result);
        $this->assertSame([$raw, $result['url']], $seen);
        foreach ([self::LP . '?gclid=G1&x=1#/lp', self::LP . '#gclid=G1', self::LP . '?ref=1#/lp?gclid=G1', self::LP . ';jsessionid=abc?gclid=G1'] as $url) {
            $this->assertNotNull(self::complete($url, ['stored' => function (string $url) {
                return self::matomoStores($url);
            }]), $url);
        }
        // A function that stores every URL differently stands for any deviation Matomo might have.
        $this->assertNull(self::complete($raw, ['stored' => function (string $url) {
            return $url;
        }]));
        // A URL Matomo cannot store is not changed either.
        $this->assertNull(self::complete($raw, ['stored' => function (string $url) {
            return false;
        }]));
        // Without the function (as in the other tests) only Matomo's reading is checked.
        $this->assertNotNull(self::complete($raw));
    }
}
