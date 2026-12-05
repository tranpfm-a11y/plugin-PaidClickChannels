# PaidClickChannels

## Description

> **Beta.** Tested in Docker on Matomo 5.14.3 and 6.0.0, with and without Marketing Campaigns Reporting (30 end-to-end checks per version, 102 PHPUnit tests). Not yet tested with a real ad click on a live landing page, with Matomo 6.1 (beta) consent-aware analytics, with MySQL, Matomo Cloud or Matomo for WordPress. Please report problems as a [GitHub issue](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues).

Matomo's own FAQ puts it plainly: "Clicks on your Google Ads will be recorded as organic traffic from Google" ([How to Track Google Ads Campaigns with Matomo](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/)). It happens whenever the landing page URL carries only the click ID of the ad platform, such as `gclid`, `wbraid` or `gbraid` from Google Ads or `msclkid` from Microsoft Advertising (Bing Ads), and no campaign parameters. Matomo removes these click IDs from stored page URLs, but it does not read them as a sign of a paid click.

PaidClickChannels closes this gap per website. If a page URL carries a click ID but no campaign parameter, the plugin appends campaign parameters to the URL before Matomo processes the request. Matomo then records the visit as a campaign with a collective name such as `(google-ads without campaign parameters)` and the keyword `gclid`. With [Marketing Campaigns Reporting](https://plugins.matomo.org/MarketingCampaignsReporting) it also stores the source `google` and the medium `cpc`. The report **Acquisition > Paid clicks without campaign parameters** shows how many visits arrived this way, so you see which ad accounts still need campaign parameters.

What the plugin does not do:

- It stores no click IDs. It only checks whether one is present. The campaign keyword is the name of the parameter (`gclid`), never its value. Matomo keeps removing click IDs from stored page URLs as before.
- It never overrides real campaign parameters (`utm_*`, `mtm_*`, `pk_*` and the parameter lists of Marketing Campaigns Reporting).
- It changes no existing data, adds no database tables or archives and makes no outbound requests.
- Where Matomo masks campaign values (for example under the CNIL policy), it adds nothing unless Matomo accepts the visitor's consent for the request, which Matomo supports from version 6.1.

Once your ads carry campaign parameters, check their names with [Campaign Name Check](https://github.com/tranpfm-a11y/plugin-CampaignNameCheck). To see ad spend and ROAS next to the campaigns, use [CampaignCosts](https://github.com/tranpfm-a11y/plugin-CampaignCosts).

## Setup

1. Install the ZIP in Matomo and activate **PaidClickChannels**. Use a tag or branch that starts with `6.` for Matomo 6 and one that starts with `5.` for Matomo 5. Uploading a ZIP requires Super User access and `enable_plugin_upload = 1` in `config/config.ini.php`; set it back to `0` afterwards.
2. Open **Administration > Websites > Manage**, edit the website and tick **Count paid clicks without campaign parameters as campaigns**. Users with Admin access to the website can change this setting. It is off by default.
3. Keep the default rules or adapt them (one rule per line: `click ID | source | medium | campaign name`):

   ```text
   gclid | google | cpc | (google-ads without campaign parameters)
   wbraid | google | cpc | (google-ads without campaign parameters)
   gbraid | google | cpc | (google-ads without campaign parameters)
   msclkid | bing | cpc | (microsoft-ads without campaign parameters)
   ```

   The first rule whose click ID is in the page URL applies. Up to 20 rules; values are stored in lower case.
4. Open **Acquisition > Paid clicks without campaign parameters** or add the widget to a dashboard. The collective campaigns also appear in Matomo's campaign reports.

Do not enable the plugin for a website whose tracking code calls `disableCampaignParameters()`: the server cannot see that call and would still count such clicks as campaigns.

### API

| API method | Parameters | Access |
| --- | --- | --- |
| `PaidClickChannels.getSummary` | `idSite, period, date`, optional `segment` | View |
| `PaidClickChannels.getStatus` | `idSite` | View |

`getSummary` returns visits, share of all campaign visits, conversions and revenue per collective campaign and per click ID, read from `Referrers.getCampaigns`. `getStatus` returns the settings, whether Marketing Campaigns Reporting, masking and consent-aware analytics are active, click IDs that Matomo would keep in stored URLs, and warnings.

Full documentation: [docs/index.md](docs/index.md). FAQ: [docs/faq.md](docs/faq.md). German guide: [docs/anleitung-de.md](docs/anleitung-de.md).

## Development

`Model/` holds the URL and rule logic without Matomo dependencies; `Tracker/RequestProcessor.php` only collects the inputs from Matomo. Unit tests are in `tests/Unit/` and run with PHPUnit 10 (PHP 8.1 or later): `phpunit -c phpunit.xml.dist`.

## Author and support

Nam Tran, Google Ads and tracking, Munich: [nam-tran.de](https://nam-tran.de/). Help with Matomo setup and campaign tracking (in German): [Matomo consulting](https://nam-tran.de/matomo-experte/). Bugs and questions about the plugin: [GitHub issues](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues).

## License

GPL v3 or later, see [LICENSE](LICENSE).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).
