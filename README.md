# PaidClickChannels

## Description

> **Beta.** Tested in Docker on Matomo 5.14.3 and 6.0.0 with PHP 8.4, with and without Marketing Campaigns Reporting (38 end-to-end checks without Marketing Campaigns Reporting, 39 with it, 156 PHPUnit tests). The tests send tracking requests directly to Matomo's HTTP Tracking API. Not yet tested: a real ad click on a live landing page, the JavaScript tracker in a browser, Matomo 6.1 (beta) consent-aware analytics, Matomo versions before 5.14, MySQL, Matomo Cloud and Matomo for WordPress. Please report problems as a [GitHub issue](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues).

Matomo's own FAQ puts it plainly: "Clicks on your Google Ads will be recorded as organic traffic from Google" ([How to Track Google Ads Campaigns with Matomo](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/)). It happens when the landing page URL carries only the click ID that the ad platform adds with auto-tagging, such as `gclid`, `wbraid` or `gbraid` from Google Ads or `msclkid` from Microsoft Advertising (Bing Ads), and no campaign parameters. Matomo core removes these click IDs from stored page URLs by default, but does not use them to detect a paid click.

PaidClickChannels narrows this gap for clicks whose click ID reaches Matomo. It is off for every website until a user with Admin access to that website enables it under Administration > Websites > Manage. If a page URL carries a click ID but no campaign parameter, the plugin appends campaign parameters to the URL before Matomo processes the request. Matomo then records the visit as a campaign with a collective name such as `(google-ads without campaign parameters)` and the keyword `gclid`. With [Marketing Campaigns Reporting](https://plugins.matomo.org/MarketingCampaignsReporting) it also stores the source `google` and the medium `cpc`. The report **Acquisition > Paid clicks without campaign parameters** shows how many visits arrived this way, per platform and click ID, so you see where campaign parameters are still missing.

What the plugin does not do:

- It stores no click IDs. It only checks whether one is present. The campaign keyword is the name of the parameter (`gclid`), never its value. If the website keeps URL fragments, Matomo itself can retain a click ID in a hash route or in the fragment after a nonempty query, with or without the plugin.
- It never overrides real campaign parameters (`utm_*`, `mtm_*`, `pk_*` and the parameter lists of Marketing Campaigns Reporting). It checks the URL the way Matomo and its JavaScript tracker read it, and it keeps a change only if Matomo reads the completed URL exactly as intended and stores the same page URL as without the plugin.
- Matomo keeps its native AdWords campaign when the ad referrer identifies the publisher. A return from a referrer excluded in Matomo also keeps its attribution. For international website aliases, enable PHP intl or enter the Punycode spelling sent by the browser.
- It does not change page views whose referrer is a page of the same website, even if they still carry the click ID, so visits keep their campaign and their conversions. If your website sends no referrer for internal page changes (for example `Referrer-Policy: no-referrer`) and passes the click ID on, such a page view counts as a new ad click and can start a new visit.
- It changes no existing data, adds no database tables or archives and makes no outbound requests.
- Where Matomo masks campaign values (for example under the CNIL policy), it adds nothing on Matomo 5 and 6.0. On Matomo 6.1 (beta, not tested with this plugin yet) it adds campaign parameters only to requests with consent that Matomo accepts: consent-aware analytics must be switched on (it is off by default), cookieless tracking must not be forced, and the tracking code must report consent (`consent=1`). The same applies to websites that measure consent-aware analytics without masking.

**Privacy and legal basis:** On each website where you enable it, the plugin evaluates whether an ad click ID is present in the page URL and then records the visit as a campaign. Except on websites where Matomo masks campaign values or (Matomo 6.1) measures consent-aware analytics, it does not look at consent: it also completes tracking requests that your tracking code sends before consent, for example with `requireCookieConsent()`. Whether you may measure ad campaigns this way, and whether you need consent for it, is for you to check as the website operator, for example with your data protection officer. This documentation is not legal advice.

Once your ads carry campaign parameters, check their names with [Campaign Name Check](https://github.com/tranpfm-a11y/plugin-CampaignNameCheck). To see ad spend and ROAS next to the campaigns, use [CampaignCosts](https://github.com/tranpfm-a11y/plugin-CampaignCosts).

## Setup

1. Install the ZIP in Matomo and activate **PaidClickChannels**. Use a tag that starts with `6.` for Matomo 6 and one that starts with `5.` for Matomo 5 ([Tags](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/tags)), or the branch `6.x-dev` or `5.x-dev`. Uploading a ZIP requires Super User access and `enable_plugin_upload = 1` in `config/config.ini.php`. Matomo warns that anyone who gains Super User access can then run PHP code through a plugin, so set it back to `0` afterwards.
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

Do not enable the plugin for a website whose tracking code calls `disableCampaignParameters()` or `setIgnoreCampaignsForReferrers()`: the server cannot see these calls and would still count such clicks as campaigns.

### API

| API method | Parameters | Access |
| --- | --- | --- |
| `PaidClickChannels.getSummary` | `idSite, period, date`, optional `segment` | View |
| `PaidClickChannels.getStatus` | `idSite` | View |

`getSummary` returns visits, share of all campaign visits, conversions and revenue per collective campaign and per click ID, read from `Referrers.getCampaigns`. `getStatus` returns the settings, whether Marketing Campaigns Reporting, masking and consent-aware analytics are active, click IDs that Matomo would keep in stored URLs, and warnings.

Full documentation: [docs/index.md](docs/index.md). FAQ: [docs/faq.md](docs/faq.md). German guide: [docs/anleitung-de.md](docs/anleitung-de.md).

## Development

`Model/` holds the URL and rule logic without Matomo dependencies; `Tracker/RequestProcessor.php` only collects the inputs from Matomo and reads page URLs through Matomo's own functions. Unit tests are in `tests/Unit/` and run with PHPUnit 10 (PHP 8.1 or later): `phpunit -c phpunit.xml.dist`.

## Author and support

Nam Tran, Google Ads and tracking, Munich: [nam-tran.de](https://nam-tran.de/). Help with Matomo setup and campaign tracking (in German): [Matomo consulting](https://nam-tran.de/matomo-experte/). Bugs and questions about the plugin: [GitHub issues](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues).

## License

GPL v3 or later, see [LICENSE](LICENSE).

## Changelog

See [CHANGELOG.md](CHANGELOG.md).
