<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\PaidClickChannels\Model\Exclusions;
use Piwik\Plugins\PaidClickChannels\Model\ParameterNames;
use Piwik\Plugins\PaidClickChannels\Model\Rules;

/**
 * @group PaidClickChannels
 * @group Plugins
 */
class ParameterNamesTest extends TestCase
{
    private const RULE = ['clickId' => 'gclid', 'source' => 'google', 'medium' => 'cpc', 'campaign' => 'c'];

    private static function core(?array $mcr = null): ParameterNames
    {
        return new ParameterNames(ParameterNames::CORE_DEFAULTS['name'], ParameterNames::CORE_DEFAULTS['keyword'], $mcr);
    }

    public function testDefaultsWithoutMcr()
    {
        $this->assertSame([['mtm_campaign', 'c'], ['mtm_kwd', 'gclid']], self::core()->pairsFor(self::RULE));
        $this->assertFalse(self::core()->isMcrActive());
    }

    public function testDefaultsWithMcr()
    {
        $names = self::core(ParameterNames::MCR_DEFAULTS);
        $this->assertSame(
            [['mtm_campaign', 'c'], ['mtm_kwd', 'gclid'], ['mtm_source', 'google'], ['mtm_medium', 'cpc']],
            $names->pairsFor(self::RULE)
        );
        $this->assertTrue($names->isMcrActive());
    }

    public function testCustomCoreListWithoutMtmNames()
    {
        $names = new ParameterNames(['utm_campaign', 'pk_campaign'], ['utm_term']);
        $this->assertSame([['utm_campaign', 'c'], ['utm_term', 'gclid']], $names->pairsFor(self::RULE));
        // MCR reads mtm_campaign, core does not: both names, so core and MCR see the campaign.
        $names = new ParameterNames(['utm_campaign'], ['utm_term'], ParameterNames::MCR_DEFAULTS);
        $this->assertSame(['utm_campaign', 'mtm_campaign'], $names->namesFor('name'));
        $this->assertSame(['utm_term', 'mtm_keyword'], $names->namesFor('keyword'));
    }

    public function testCustomMcrLists()
    {
        $names = self::core(['name' => ['campaign'], 'source' => ['src', 'utm_source'], 'medium' => ['mtm_medium']]);
        $this->assertSame(['pk_cpn', 'campaign'], $names->namesFor('name'));
        $this->assertSame(['src'], $names->namesFor('source'));
        $this->assertSame(['mtm_medium'], $names->namesFor('medium'));
        // Missing MCR roles fall back to the MCR defaults.
        $this->assertSame(['mtm_kwd'], $names->namesFor('keyword'));
    }

    public function testEmptyNameListAddsNothing()
    {
        $this->assertSame([], (new ParameterNames([], ['mtm_kwd']))->pairsFor(self::RULE));
        $this->assertSame([['mtm_campaign', 'c']], (new ParameterNames(['mtm_campaign'], []))->pairsFor(self::RULE));
    }

    public function testKnownParametersCoverCoreTrackerAndMcr()
    {
        $known = (new ParameterNames(['My_Campaign'], ['kw'], ['source' => ['Quelle']]))->known();
        foreach (['my_campaign', 'kw', 'quelle', 'utm_content', 'mtm_cid', 'pk_placement', 'mtm_group'] as $name) {
            $this->assertContains($name, $known);
        }
        $this->assertNotContains('gclid', $known);
        $this->assertSame(array_values(array_unique($known)), $known);
    }

    public function testEveryAppendedNameIsExcludedFromStoredUrls()
    {
        $names = self::core(ParameterNames::MCR_DEFAULTS);
        // Matomo removes core name and keyword parameters, MCR removes its own lists.
        $excluded = array_merge(ParameterNames::CORE_DEFAULTS['name'], ParameterNames::CORE_DEFAULTS['keyword']);
        foreach (ParameterNames::MCR_DEFAULTS as $list) {
            $excluded = array_merge($excluded, $list);
        }
        foreach ($names->pairsFor(self::RULE) as $pair) {
            $this->assertTrue(Exclusions::covers($pair[0], $excluded), $pair[0]);
        }
    }

    public function testExclusionMatchingLikeMatomo()
    {
        $defaults = explode(',', 'gclid,fbclid,msclkid,twclid,wbraid,gbraid,yclid,fb_xd_fragment,fb_comment_id,phpsessid,'
            . 'jsessionid,sessionid,aspsessionid,doing_wp_cron,sid,pk_vid,li_fat_id,token_auth,token,gad_source,gad_campaignid,'
            . '/^hsa_(acc|ad|cam|grp|kw|la|mt|net|ol|src|tgt|ver)$/');
        $this->assertSame([], Exclusions::notCovered(Rules::defaults(), $defaults));
        $this->assertTrue(Exclusions::covers('GCLID', $defaults));
        $this->assertTrue(Exclusions::covers('hsa_kw', $defaults));
        $this->assertFalse(Exclusions::covers('hsa_x', $defaults));
        $this->assertSame(['gclid', 'msclkid'], Exclusions::notCovered(Rules::defaults(), ['wbraid', '/^gb/']));
    }
}
