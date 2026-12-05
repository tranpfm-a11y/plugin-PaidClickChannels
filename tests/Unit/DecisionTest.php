<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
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
            self::names(!empty($options['mcr']))
        );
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
            'already completed URL' => [self::LP . '?gclid=A1&mtm_campaign=' . self::GOOGLE . '&mtm_kwd=gclid', false],
        ];
    }

    public function testEmptyCampaignParameterDoesNotCount()
    {
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1&utm_campaign='));
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1&utm_campaign=%20'));
        // Matomo ignores an array campaign value, so it does not count either.
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1&utm_campaign[]=x'));
    }

    public function testCampaignNameSentAsTrackingParameterWins()
    {
        $this->assertNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['pk_campaign' => 'image-tracking']]));
        $this->assertNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['utm_source' => 'newsletter']]));
        // Matomo core reads only campaign names from tracking parameters, a keyword alone sets no campaign.
        $this->assertNotNull(self::decide(self::LP . '?gclid=A1', ['tracking' => ['pk_kwd' => 'x', 'pk_campaign' => '']]));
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
}
