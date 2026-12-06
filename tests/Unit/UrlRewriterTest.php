<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\PaidClickChannels\Model\Rules;
use Piwik\Plugins\PaidClickChannels\Model\UrlRewriter;

/**
 * @group PaidClickChannels
 * @group Plugins
 */
class UrlRewriterTest extends TestCase
{
    private const PAIRS = [['mtm_campaign', '(a b)'], ['mtm_kwd', 'gclid']];
    private const ADDED = 'mtm_campaign=%28a%20b%29&mtm_kwd=gclid';

    public function testSplitKeepsEveryByte()
    {
        $this->assertSame(['https://x.test/p', 'a=1&b=%20', 'f?x=1#y'], UrlRewriter::split('https://x.test/p?a=1&b=%20#f?x=1#y'));
        $this->assertSame(['https://x.test/p', null, null], UrlRewriter::split('https://x.test/p'));
        $this->assertSame(['https://x.test/p', '', null], UrlRewriter::split('https://x.test/p?'));
        $this->assertSame(['https://x.test/', null, '/lp?gclid=1'], UrlRewriter::split('https://x.test/#/lp?gclid=1'));
        $this->assertSame(['/relative', 'q=1', null], UrlRewriter::split('/relative?q=1'));
    }

    public function testParseQueryFollowsMatomoSplittingRules()
    {
        $this->assertSame(
            ['gclid' => 'A%2B1', 'flag' => false, 'empty' => '', 'list' => ['1', '2'], 'enc' => ['x']],
            UrlRewriter::parseQuery('?GCLID=A%2B1&flag&empty=&list[]=1&list[]=2&enc%5B%5D=x')
        );
        // A later value replaces an earlier one, also between cases.
        $this->assertSame(['gclid' => 'second'], UrlRewriter::parseQuery('gclid=first&GCLID=second'));
        $this->assertSame(['a' => 'b=c'], UrlRewriter::parseQuery('a=b=c&&'));
        $this->assertSame([], UrlRewriter::parseQuery(''));
    }

    public function testFragmentQuery()
    {
        $this->assertSame('gclid=1&x=2', UrlRewriter::fragmentQuery('/landing?gclid=1&x=2'));
        $this->assertSame('/landing', UrlRewriter::fragmentQuery('/landing'));
        $this->assertSame('gclid=1', UrlRewriter::fragmentQuery('gclid=1'));
        $this->assertSame('section', UrlRewriter::fragmentQuery('section'));
    }

    public function testParameterMapsCoverQueryAndBothFragmentViews()
    {
        $maps = UrlRewriter::parameterMaps('https://x.test/?a=1#/lp?gclid=G1');
        $this->assertSame([['a' => '1'], ['gclid' => 'G1'], ['/lp?gclid' => 'G1']], $maps);
        $this->assertSame([], UrlRewriter::parameterMaps('https://x.test/'));
    }

    public function testMentionsClickIdIgnoresCase()
    {
        $rules = Rules::defaults();
        $this->assertTrue(UrlRewriter::mentionsClickId('https://x.test/?GCLID=1', $rules));
        $this->assertTrue(UrlRewriter::mentionsClickId('https://x.test/?a=1&msclkid=1', $rules));
        $this->assertFalse(UrlRewriter::mentionsClickId('https://x.test/?gclid[]=1', $rules));
        $this->assertFalse(UrlRewriter::mentionsClickId('https://x.test/?utm_campaign=gclid', $rules));
    }

    public function testClickIdValues()
    {
        $this->assertTrue(UrlRewriter::isValidClickIdValue('Cj0KCQiA-abc_DEF123'));
        $this->assertTrue(UrlRewriter::isValidClickIdValue(' padded '));
        $this->assertTrue(UrlRewriter::isValidClickIdValue('a%2Bb'));
        $this->assertFalse(UrlRewriter::isValidClickIdValue(''));
        $this->assertFalse(UrlRewriter::isValidClickIdValue(false));
        $this->assertFalse(UrlRewriter::isValidClickIdValue(['x']));
        $this->assertFalse(UrlRewriter::isValidClickIdValue(str_repeat('x', 513)));
        $this->assertFalse(UrlRewriter::isValidClickIdValue('a%00b'));
        $this->assertFalse(UrlRewriter::isValidClickIdValue('ä'));
    }

    /**
     * @dataProvider appendCases
     */
    public function testAppend(string $url, string $expected)
    {
        $this->assertSame($expected, UrlRewriter::append($url, self::PAIRS));
    }

    public static function appendCases(): array
    {
        return [
            'query' => ['https://x.test/p?gclid=1', 'https://x.test/p?gclid=1&' . self::ADDED],
            'query and fragment' => ['https://x.test/p?gclid=1#top', 'https://x.test/p?gclid=1&' . self::ADDED . '#top'],
            'trailing ampersand' => ['https://x.test/p?gclid=1&', 'https://x.test/p?gclid=1&' . self::ADDED],
            'empty query' => ['https://x.test/p?', 'https://x.test/p?' . self::ADDED],
            'no query, no fragment' => ['https://x.test/p', 'https://x.test/p?' . self::ADDED],
            'click ID only in fragment' => ['https://x.test/#gclid=1', 'https://x.test/#gclid=1&' . self::ADDED],
            'empty query, click ID in fragment' => ['https://x.test/p?#gclid=1', 'https://x.test/p?#gclid=1&' . self::ADDED],
            // Matomo tests the query with PHP's empty(), which is true for "0" as well.
            'query "0", click ID in fragment' => ['https://x.test/p?0#gclid=1', 'https://x.test/p?0#gclid=1&' . self::ADDED],
            'query "0" without fragment' => ['https://x.test/p?0', 'https://x.test/p?0&' . self::ADDED],
            'query "00" is not empty' => ['https://x.test/p?00#gclid=1', 'https://x.test/p?00&' . self::ADDED . '#gclid=1'],
            'fragment route' => ['https://x.test/#/lp?gclid=1', 'https://x.test/#/lp?gclid=1&' . self::ADDED],
            'fragment ending in ?' => ['https://x.test/#/lp?', 'https://x.test/#/lp?' . self::ADDED],
            'query plus fragment with click ID' => ['https://x.test/?a=1#/lp?gclid=1', 'https://x.test/?a=1&' . self::ADDED . '#/lp?gclid=1'],
            'encoded characters stay' => ['https://x.test/%C3%A4?q=%C3%A4&gclid=a%2Bb', 'https://x.test/%C3%A4?q=%C3%A4&gclid=a%2Bb&' . self::ADDED],
        ];
    }

    public function testAppendEncodesUnicodeAndReservedCharacters()
    {
        $this->assertSame(
            'https://x.test/?gclid=1&mtm_campaign=%C3%A4rger%20%26%20%3Cb%3E',
            UrlRewriter::append('https://x.test/?gclid=1', [['mtm_campaign', 'ärger & <b>']])
        );
        $this->assertSame('https://x.test/?gclid=1', UrlRewriter::append('https://x.test/?gclid=1', []));
    }

    public function testInternationalAlias()
    {
        $url = 'https://shop.test/';
        $unicode = 'bücher.example.test';
        $ascii = 'xn--bcher-kva.example.test';
        $this->assertTrue(UrlRewriter::isInternalReferrer($url, 'https://' . $ascii, [$ascii]));
        $this->assertTrue(UrlRewriter::isInternalReferrer($url, 'https://' . $unicode, [$unicode]));
        $this->assertSame(function_exists('idn_to_ascii'), UrlRewriter::isInternalReferrer($url, 'https://' . $ascii, [$unicode]));
        $this->assertSame(function_exists('idn_to_ascii'), UrlRewriter::isInternalReferrer($url, 'https://' . $unicode, [$ascii]));
        $this->assertFalse(UrlRewriter::isInternalReferrer($url, 'https://bucher.example.test', [$unicode]));
        $this->assertFalse(UrlRewriter::isInternalReferrer($url, 'https://fass.example.test', ['faß.example.test']));
    }

    public function testInternalReferrer()
    {
        $url = 'https://www.shop.test/next?gclid=1';
        $this->assertTrue(UrlRewriter::isInternalReferrer($url, 'https://www.shop.test/landing?gclid=1', []));
        $this->assertTrue(UrlRewriter::isInternalReferrer($url, 'http://SHOP.test', []));
        $this->assertTrue(UrlRewriter::isInternalReferrer('/next?gclid=1', 'https://shop.test/', ['www.shop.test']));
        $this->assertTrue(UrlRewriter::isInternalReferrer($url, 'https://pay.shop.test/', ['www.shop.test', 'pay.shop.test']));
        $this->assertFalse(UrlRewriter::isInternalReferrer($url, 'https://www.google.com/', ['www.shop.test']));
        $this->assertFalse(UrlRewriter::isInternalReferrer($url, '', ['www.shop.test']));
        $this->assertFalse(UrlRewriter::isInternalReferrer($url, '/relative', ['www.shop.test']));
        $this->assertFalse(UrlRewriter::isInternalReferrer($url, 'https://sub.shop.test/', ['www.shop.test']));
        $this->assertFalse(UrlRewriter::isInternalReferrer('/next?gclid=1', 'https://shop.test/', []));
        $this->assertFalse(UrlRewriter::isInternalReferrer($url, 'https://shop.test.example/', ['', null, 'shop.test']));
    }

    public function testCampaignParameterDetection()
    {
        $known = ['utm_campaign', 'mtm_kwd'];
        $this->assertTrue(UrlRewriter::hasCampaignParameter([['utm_campaign' => 'x']], $known));
        $this->assertTrue(UrlRewriter::hasCampaignParameter([[], ['mtm_kwd' => '0']], $known));
        $this->assertFalse(UrlRewriter::hasCampaignParameter([['utm_campaign' => '']], $known));
        $this->assertFalse(UrlRewriter::hasCampaignParameter([['utm_campaign' => false]], $known));
        $this->assertFalse(UrlRewriter::hasCampaignParameter([['utm_campaign' => ['x']]], $known));
        $this->assertFalse(UrlRewriter::hasCampaignParameter([['gclid' => 'x']], $known));
    }

    /**
     * The JavaScript tracker searches "[?&#]name=value" in the whole URL (js/piwik.js, getUrlParameter()),
     * so it also reads campaign parameters in a hashbang route and after a second "?".
     */
    public function testMentionsCampaignParameterSearchesLikeTheJavaScriptTracker()
    {
        $known = ['utm_campaign', 'mtm_kwd'];
        foreach ([
            'https://x.test/?gclid=1#!/offer?utm_campaign=hashbang',
            'https://x.test/#!/offer?utm_campaign=hashbang&gclid=1',
            'https://x.test/?gclid=1#offer?utm_campaign=x',
            'https://x.test/?gclid=1#/offer?utm_campaign=x',
            'https://x.test/p?x=1?utm_campaign=second&gclid=1',
            'https://x.test/p??utm_campaign=x&gclid=1',
            'https://x.test/p?gclid=1&UTM_CAMPAIGN=x',
            'https://x.test/p#a=1#utm_campaign=x',
            'https://x.test/p?utm_campaign=&mtm_kwd=0',
            'https://x.test/p?gclid=1&utm_campaign=%20x',
        ] as $url) {
            $this->assertTrue(UrlRewriter::mentionsCampaignParameter($url, $known), $url);
        }
        foreach ([
            'https://x.test/p?gclid=1',
            'https://x.test/p?gclid=1&utm_campaign=',
            'https://x.test/p?gclid=1#!/offer?utm_campaign=%20',
            'https://x.test/p?gclid=1&utm_campaign=+',
            'https://x.test/p?gclid=1&xutm_campaign=x',
            'https://x.test/p?gclid=1&utm_campaign[]=x',
            'https://x.test/p?x=1?utm%5Fcampaign=x',
            'https://x.test/utm_campaign=x/p?gclid=1',
            'utm_campaign=x',
        ] as $url) {
            $this->assertFalse(UrlRewriter::mentionsCampaignParameter($url, $known), $url);
        }
        $this->assertFalse(UrlRewriter::mentionsCampaignParameter('https://x.test/?utm_campaign=x', []));
        // Names are literal text, not patterns.
        $this->assertFalse(UrlRewriter::mentionsCampaignParameter('https://x.test/?utmXcampaign=x', ['utm.campaign']));
        $this->assertTrue(UrlRewriter::mentionsCampaignParameter('https://x.test/?utm.campaign=x', ['utm.campaign']));
    }
}
