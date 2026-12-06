<?php

/**
 * PaidClickChannels - Matomo plugin
 *
 * @link https://nam-tran.de/matomo-experte/
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */

namespace Piwik\Plugins\PaidClickChannels\Widgets;

use Piwik\Piwik;
use Piwik\Plugins\PaidClickChannels\API;
use Piwik\Request;
use Piwik\Widget\Widget;
use Piwik\Widget\WidgetConfig;

/**
 * Acquisition > Paid clicks without campaign parameters, also available as dashboard widget.
 */
class PaidClicksSummary extends Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setCategoryId('Referrers_Referrers');
        $config->setSubcategoryId('PaidClickChannels_Title');
        $config->setName('PaidClickChannels_Title');
        $config->setOrder(85);
    }

    public function render()
    {
        $request = Request::fromRequest();
        $idSite = $request->getIntegerParameter('idSite');
        Piwik::checkUserHasViewAccess($idSite);
        $api = API::getInstance();
        $summary = $api->getSummary(
            $idSite,
            $request->getStringParameter('period', 'day'),
            $request->getStringParameter('date', 'today'),
            $request->getStringParameter('segment', '')
        );
        return $this->renderTemplate('summary', [
            'summary' => $summary,
            'status' => $api->getStatus($idSite),
        ]);
    }
}
