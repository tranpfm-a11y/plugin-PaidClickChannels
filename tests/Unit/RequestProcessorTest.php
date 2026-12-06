<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Piwik\Common;
use Piwik\Plugins\PaidClickChannels\Model\Rules;
use Piwik\Plugins\PaidClickChannels\Tracker\RequestProcessor;
use Piwik\Plugins\PrivacyManager\Settings\CampaignParameterValuesMasked;
use Piwik\Tracker\Cache;
use Piwik\Tracker\ConsentAwareRequest;
use Piwik\Tracker\PageUrl;
use Piwik\Tracker\Request;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class RequestProcessorTest extends TestCase
{
    private const URL = 'https://shop.test/landing?gclid=private-value&x=1';
    private const COMPLETED = self::URL . '&mtm_campaign=%28google-ads%20without%20campaign%20parameters%29&mtm_kwd=gclid';

    protected function setUp(): void
    {
        require dirname(__DIR__) . '/Fixtures/Tracker.php';
        Cache::$attributes = ['PaidClickChannels' => ['enabled' => true, 'rules' => Rules::defaults()]];
    }

    private function checkUrl(Request $request, string $expected)
    {
        $raw = $request->getRawParams();
        (new RequestProcessor())->manipulateRequest($request);
        $this->assertSame(array_merge($raw, ['url' => $expected]), $request->getParams());
        $this->assertSame($raw, $request->getRawParams());
        $this->assertStringNotContainsString('private-value', implode(' ', Common::$debug));
    }

    public function testLegacyRequest()
    {
        $request = new Request(['url' => self::URL]);
        $this->checkUrl($request, self::COMPLETED);
        $this->assertSame(2, PageUrl::$reads);
        $this->assertSame(2, PageUrl::$storageChecks);

        CampaignParameterValuesMasked::$enabled = true;
        $this->checkUrl(new Request(['url' => self::URL]), self::URL);
    }

    public function testWithoutClickId()
    {
        $this->checkUrl(new Request(['url' => 'https://shop.test/']), 'https://shop.test/');
        $this->assertSame(1, PageUrl::$reads);
        $this->assertSame(0, PageUrl::$storageChecks);
    }

    /** @dataProvider consentCases */
    public function testConsent($aware, $masked, $accepted, $expected)
    {
        CampaignParameterValuesMasked::$enabled = $masked;
        $request = new ConsentAwareRequest(['url' => self::URL]);
        $request->aware = $aware;
        $request->consent = $accepted;
        $this->checkUrl($request, $expected);
    }

    public static function consentCases(): array
    {
        return [
            'aware without consent' => [true, false, false, self::URL],
            'aware with consent' => [true, false, true, self::COMPLETED],
            'ordinary site' => [false, false, false, self::COMPLETED],
            'masked without consent' => [false, true, false, self::URL],
            'masked with consent' => [false, true, true, self::COMPLETED],
        ];
    }

    /** @dataProvider failures */
    public function testFailureRestoresUrl($cache, $consent, $read, $storage)
    {
        Cache::$fail = $cache;
        PageUrl::$failRead = $read;
        PageUrl::$failStorage = $storage;
        $request = new ConsentAwareRequest(['url' => self::URL]);
        $request->consent = true;
        $request->failConsent = $consent;
        $this->checkUrl($request, self::URL);
        $this->assertSame(['PaidClickChannels: page URL left unchanged after an error.'], Common::$debug);
    }

    public static function failures(): array
    {
        return [
            'tracker cache' => [true, false, 0, 0],
            'consent method throws Error' => [false, true, 0, 0],
            'read original' => [false, false, 1, 0],
            'read completed' => [false, false, 2, 0],
            'store original' => [false, false, 0, 1],
            'store completed' => [false, false, 0, 2],
        ];
    }

    /** @dataProvider referrers */
    public function testReferrer($referrer, $expected)
    {
        Cache::$attributes['excluded_referrers'] = ['pay.test/checkout'];
        $this->checkUrl(new Request(['url' => self::URL, 'urlref' => $referrer]), $expected);
        $this->assertStringNotContainsString('after an error', implode(' ', Common::$debug));
    }

    public static function referrers(): array
    {
        return [
            'AdWords publisher' => ['https://googleads.test/ad?ad_type=text&url=https%3A%2F%2Fnews.test', self::URL],
            'DoubleClick publisher' => ['https://doubleclick.test/ad?url=%2F%2Fnews.test', self::URL],
            'no publisher' => ['https://doubleclick.test/ad?ad_type=text', self::COMPLETED],
            'relative publisher' => ['https://doubleclick.test/ad?url=%2Fnews', self::COMPLETED],
            'ordinary ad referrer' => ['https://other.test/ad?url=https://news.test', self::COMPLETED],
            'excluded return' => ['https://pay.test/checkout', self::URL],
            'other path' => ['https://pay.test/offer', self::COMPLETED],
        ];
    }
}
