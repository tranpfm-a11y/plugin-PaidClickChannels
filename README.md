# PaidClickChannels

## Description

When an ad landing page carries only a click ID, Matomo can count a paid click from Google or Microsoft as a search engine visit or a direct visit. PaidClickChannels groups these clicks under a campaign such as `(google-ads without campaign parameters)` and uses the parameter name, such as `gclid`, as the keyword. Open **Acquisition > Paid clicks without campaign parameters** to see which platforms still need campaign tags.

**The plugin stores no click IDs.** Existing campaign tags take precedence. Matomo stores the same page URL as it would without the plugin. On websites that keep URL fragments, Matomo itself can retain a click ID in a hash route (such as `#/landing?gclid=…`) or in the fragment after a nonempty query (such as `?page=1#gclid=…`).

**Beta.** The plugin is off by default for each website. Tested through the HTTP Tracking API on Matomo On-Premise 5.14.3 and 6.0.0, with and without Marketing Campaigns Reporting. Browser tracking, real ad clicks, Matomo versions before 5.14, Matomo 6.1 consent handling, MySQL, Matomo Cloud and Matomo for WordPress have yet to be tested.

**Privacy and legal basis:** On each website where you enable it, the plugin evaluates whether an ad click ID is present in the page URL and then records the visit as a campaign. Except on websites where Matomo masks campaign values or (Matomo 6.1) measures consent-aware analytics, it does not look at consent: it also completes tracking requests that your tracking code sends before consent, for example with `requireCookieConsent()`. Whether you may measure ad campaigns this way, and whether you need consent for it, is for you to check as the website operator, for example with your data protection officer. This documentation is not legal advice.

## Installation

1. As a Super User, install the plugin from **Administration > Platform > Marketplace** ([Marketplace page](https://plugins.matomo.org/PaidClickChannels)). For a manual installation, choose the newest version that starts with **5.** for Matomo 5 or **6.** for Matomo 6.
2. For a manual installation, extract the matching `PaidClickChannels-<version>.zip` from the matching [GitHub release](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/releases) into Matomo's `plugins/` directory. The manifest should be at `plugins/PaidClickChannels/plugin.json`.
3. Activate **PaidClickChannels** under **Administration > Plugins > Manage Plugins**. The installation guide also covers uploading the ZIP through Matomo. [Installation guide](docs/index.md)

## Settings

A user with Admin access to the website can open **Administration > Websites > Manage**, edit the website and enable **Count paid clicks without campaign parameters as campaigns**. Leave it off on sites that call `disableCampaignParameters()` or `setIgnoreCampaignsForReferrers()`. The server cannot see these JavaScript settings.

Keep the defaults or enter up to 20 rules, one per line, in the order you want them checked. Each line gives the click ID parameter, source, medium and campaign name. The first matching rule with a usable value wins.

```text
gclid | google | cpc | (google-ads without campaign parameters)
wbraid | google | cpc | (google-ads without campaign parameters)
gbraid | google | cpc | (google-ads without campaign parameters)
msclkid | bing | cpc | (microsoft-ads without campaign parameters)
```

The Acquisition report and dashboard widget show visits, conversions and revenue for each group. Marketing Campaigns Reporting also records the source and medium, for example `google` and `cpc`.

## Limitations

- A shared link that still carries a click ID can count as another ad click. If an internal link passes the ID on and the browser sends no referrer, Matomo can start a second visit. For international website aliases, enable PHP intl or enter the Punycode spelling sent by the browser.
- Conversions during the visit can credit the collective campaign. Conversions in later visits follow Matomo's attribution cookie, which can still point to the original search engine.
- Goals and plugins that inspect the raw URL can see the added parameters. The plugin skips URLs where those parameters would exceed Matomo's length limit or change the stored page URL.
- On Matomo 5 and 6.0 the plugin skips websites that mask campaign values. On Matomo 6.1, sites with masking or consent-aware analytics require consent that Matomo accepts. This path has only been tested with test doubles.

The guide covers redirects, excluded referrers, native AdWords campaigns and campaign parameters in hash routes. [Full limitations](docs/index.md#limitations)

## FAQ

**Will my existing campaigns change?** Visits already recorded keep their attribution. On incoming tracking requests the plugin preserves existing campaign tags, including `utm_*`, `mtm_*` and `pk_*`.

**Why is my click missing from the report?** Check that the website setting is on, auto-tagging is enabled and the click ID survives redirects to the tracked page. The status hints also show whether Matomo's URL exclusions cover your configured IDs. [More questions and answers](docs/faq.md)

## API

| API method | Parameters | Access |
| --- | --- | --- |
| `PaidClickChannels.getSummary` | `idSite, period, date`, optional `segment` | View |
| `PaidClickChannels.getStatus` | `idSite` | View |

`getSummary` returns visits, share of all campaign visits, conversions and revenue per collective campaign and per click ID, read from `Referrers.getCampaigns`. `getStatus` returns the settings, whether Marketing Campaigns Reporting, masking and consent-aware analytics are active, click IDs that Matomo would keep in stored URLs, and warnings.

[English guide](docs/index.md) · [Deutsche Anleitung](docs/anleitung-de.md)

## Development

The URL and rule logic lives in `Model/`. The tracker integration lives in `Tracker/RequestProcessor.php`. Run the unit suite with PHPUnit 10 on PHP 8.1 or later using `phpunit -c phpunit.xml.dist`.

## Changelog

**6.0.0 / 5.0.0 (beta)** introduces per-website rules, the Acquisition report and the dashboard widget for paid clicks missing campaign parameters. [Full changelog](CHANGELOG.md)

## Support

Report bugs or ask questions in [GitHub Issues](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues).

Developed by Nam Tran, https://nam-tran.de/matomo-experte/

## License

GPL-3.0-or-later. [Full license text](LICENSE)

## Author

Nam Tran, freelance Google Ads and tracking consultant in Munich, Germany.

- Website: [nam-tran.de](https://nam-tran.de/)
- LinkedIn: [Nam Tran](https://www.linkedin.com/in/namtranmuenchen/)
- Matomo setup, campaign tracking and audits (in German): [Matomo consulting](https://nam-tran.de/matomo-experte/)
- Questions about the plugin: [GitHub issues](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues)
