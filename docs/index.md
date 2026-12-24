# PaidClickChannels documentation

> **Beta.** Tested in Docker on Matomo 5.14.3 and 6.0.0 with PHP 8.4, with and without Marketing Campaigns Reporting (38 end-to-end checks without Marketing Campaigns Reporting, 39 with it, 156 PHPUnit tests). The tests send tracking requests directly to Matomo's HTTP Tracking API. Not yet tested: a real ad click on a live landing page, the JavaScript tracker in a browser, Matomo 6.1 (beta) consent-aware analytics, Matomo versions before 5.14, MySQL, Matomo Cloud and Matomo for WordPress. Please report problems as a [GitHub issue](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues).

On each website where you enable it, PaidClickChannels counts ad clicks that arrive with a click ID but without campaign parameters as campaigns instead of search engine or direct visits, with the exceptions under "Limitations". A report shows how many visits this concerns, so you can add the missing campaign parameters in the ad accounts.

## The problem

With auto-tagging switched on, Google Ads and Microsoft Advertising (Bing Ads) add a click ID to the landing page URL. For Google Ads this is usually `gclid` ([Google Ads API: Map ValueTrack parameters to report fields](https://developers.google.com/google-ads/api/docs/reporting/valuetrack-mapping)); Google also documents `wbraid` for clicks from an iOS app to a webpage and `gbraid` for clicks that lead to an iOS app ([Google Ads API: Manage offline conversions](https://developers.google.com/google-ads/api/docs/conversions/upload-offline)). Microsoft Advertising (Bing Ads) adds `msclkid` ([Microsoft Advertising (Bing Ads) API: AccountProperty, MSCLKIDAutoTaggingEnabled](https://learn.microsoft.com/en-us/advertising/campaign-management-service/accountproperty?view=bingads-13)). Without auto-tagging there is no click ID, and the plugin cannot help. Matomo removes these parameters from stored page URLs (`url_query_parameter_to_exclude_from_url` in `config/global.ini.php`), but it does not use them to detect a paid click. According to Matomo's FAQ [How to Track Google Ads Campaigns with Matomo](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/), such clicks end up as organic traffic from Google unless the ad URLs carry campaign parameters. A click with `msclkid` and no referrer even ends up as a direct visit.

## What the plugin does

For a website where it is enabled, the plugin looks at the page URL of every tracking request before Matomo processes it, the way Matomo itself reads it. If the URL carries a click ID of the rules but no campaign parameter, the plugin appends campaign parameters to the URL. Example without Marketing Campaigns Reporting:

```text
https://www.example.com/offer?gclid=TEST-ABC123#prices
https://www.example.com/offer?gclid=TEST-ABC123&mtm_campaign=%28google-ads%20without%20campaign%20parameters%29&mtm_kwd=gclid#prices
```

Matomo then records the visit as a campaign named `(google-ads without campaign parameters)` with the keyword `gclid`. With Marketing Campaigns Reporting the plugin also appends `mtm_source=google&mtm_medium=cpc`, and Marketing Campaigns Reporting stores source `google` and medium `cpc`. Matomo removes the click ID and the appended parameters from the stored page URL as usual, so the stored URL above is `https://www.example.com/offer`.

From there on everything is Matomo's own logic: the campaign report, the visits log, new visits when the campaign changes, masking, consent and the clean-up of stored URLs work as if the ad had sent the parameters itself.

The plugin

- stores no click IDs: it only checks whether one is present, and the keyword is the name of the parameter, never its value
- never overrides real campaign parameters: if the URL carries any campaign parameter that Matomo core, its JavaScript tracker or Marketing Campaigns Reporting reads (for example `utm_campaign`, `utm_source`, `utm_content`, `mtm_campaign`, `mtm_cid`, `pk_campaign`), in the query or in the fragment, in any case, the plugin changes nothing. It checks the URL as Matomo reads it: HTML entities such as `&amp;` decoded, line breaks and null bytes removed, matrix parameters (`;name=value` before the `?`) read as query parameters, the URL cut to `[Tracker] page_maximum_length`. The same applies to `ignore_referrer=1` when it reaches the server and to a campaign name sent as a tracking parameter
- changes only requests whose URL carries a click ID and whose referrer is not a page of the same website. A click ID that the website passes on through internal links (for example for form fields) changes nothing as long as the browser sends the referrer, so the visit keeps its campaign and its conversions (see "Internal page changes" under Limitations). A reload of the landing page and events on it get exactly the same campaign values, so no second visit starts
- keeps a change only if Matomo reads the completed URL as its former reading plus the appended parameters and would store the same page URL as without the plugin. If the parameters would not fit within `[Tracker] page_maximum_length` (1024 characters by default; for a `gclid` the default rules append 78 characters, with Marketing Campaigns Reporting 111), or if an HTML entity or a matrix parameter would change how Matomo reads the completed URL, the request stays as it was
- changes no existing data, adds no database tables, archives or log columns and makes no outbound requests

## Requirements

- Matomo On-Premise 5.x or 6.x. The plugin version for Matomo 6 needs PHP 8.1 or later, the version for Matomo 5 PHP 7.2.5 or later (as Matomo itself). Tested on Matomo 5.14.3 and 6.0.0 with PHP 8.4.
- Auto-tagging switched on in Google Ads and in Microsoft Advertising (Bing Ads), so that landing page URLs carry a click ID.
- Installing requires Super User access, enabling it for a website requires Admin access to that website.
- Optional: [Marketing Campaigns Reporting](https://plugins.matomo.org/MarketingCampaignsReporting) for source and medium. Without it Matomo has no fields for them; the plugin then appends only campaign name and keyword, because Matomo core would keep `mtm_source` and `mtm_medium` in stored page URLs.
- Matomo Cloud: Matomo describes uploading plugin ZIP files for On-Premise only. PaidClickChannels is not tested with Matomo Cloud or Matomo for WordPress.

## Step 1: Install the plugin

1. Install **Paid Click Channels** in Matomo under **Administration > Platform > Marketplace** ([Marketplace page](https://plugins.matomo.org/PaidClickChannels)). Or download the version for your Matomo from GitHub: Matomo 6 needs a tag that starts with `6.` (for example `6.0.0`), Matomo 5 a tag that starts with `5.` (for example `5.0.0`). Under the matching release, download the attached `PaidClickChannels-<version>.zip`. It contains the directory expected by Matomo. [GitHub releases](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/releases)
2. As a Super User, open **Administration > Plugins > Manage Plugins** and click **upload a plugin in .zip format** in the introduction. Choose the ZIP, confirm your password and click **Upload ZIP file**. Uploading works only if `enable_plugin_upload = 1` is set in the `[General]` section of `config/config.ini.php`. Matomo warns that anyone who gains Super User access can then run PHP code through a plugin, so set the value back to `0` after the installation. For a manual installation, unpack the ZIP and copy its folder to `plugins/PaidClickChannels` (the folder must be named `PaidClickChannels`).
3. Activate **PaidClickChannels**. Nothing changes yet: the plugin is off for every website until you enable it.

## Step 2: Enable it for a website

1. Open **Administration > Websites > Manage** and edit the website.
2. In the section of PaidClickChannels, tick **Count paid clicks without campaign parameters as campaigns**.
3. Keep or adapt the rules (step 3) and save. The change applies to every tracking request Matomo processes from then on; visits recorded before stay as they are. Server logs imported later and tracking requests sent later with a past time (`cdt`) are processed with the setting in effect at that moment, so reports for earlier periods can change as well.

Do not enable the plugin if the tracking code of the website calls `disableCampaignParameters()` (JavaScript tracker, available as of Matomo 5.1) or `setIgnoreCampaignsForReferrers()` (as of Matomo 5.4). The first removes campaign parameters in the browser, the second does so for visits from the referrers it lists. Click IDs stay in the URL in both cases, and the server cannot see these calls. The plugin would then count such clicks as campaigns, which the website wants to avoid. From Matomo 5.5 on, the tracker's own default list for `setIgnoreCampaignsForReferrers()` (ChatGPT) needs no attention: from that version Matomo counts AI assistants as referrers before any campaign.

Before you enable it, read "Consent, masking and privacy" below.

## Step 3: Rules

One rule per line, four fields separated by `|`:

```text
click ID | source | medium | campaign name
```

Defaults, in Google's order of precedence for its click IDs (`gclid`, then `wbraid`, then `gbraid`):

```text
gclid | google | cpc | (google-ads without campaign parameters)
wbraid | google | cpc | (google-ads without campaign parameters)
gbraid | google | cpc | (google-ads without campaign parameters)
msclkid | bing | cpc | (microsoft-ads without campaign parameters)
```

- The first rule whose click ID is in the page URL with a usable value applies. A usable value has 1 to 512 visible ASCII characters without spaces.
- The campaign keyword is always the name of the click ID (`gclid`), never its value.
- Source and medium are only stored with Marketing Campaigns Reporting.
- When you save, the plugin trims all fields and stores them in lower case (Matomo stores campaign names in lower case anyway). It checks: at most 20 rules, exactly four fields per rule, click IDs with 2 to 40 lower-case letters, digits or underscores starting with a letter, no click ID twice, no campaign parameter as click ID, source and medium with 1 to 50 lower-case letters, digits, `.`, `_` or `-`, campaign names that are not empty, have at most 200 characters once URL-encoded (a space or bracket counts 3, an umlaut 6; the default names have 50 and 53) and contain no control characters, `,` or `;`. Error messages name the line. The length limit keeps the appended parameters short, because Matomo cuts long page URLs.
- You can rename the collective campaigns, for example to `(google-ads ohne kampagnenparameter)` for German reports, or add rules for further click IDs that your ad platforms document. For a further click ID, make sure Matomo removes it from page URLs (see "Click IDs" below). The plugin does not preset `fbclid`: no source used for this plugin shows that a click with `fbclid` was paid.

## Step 4: Read the numbers

- **Acquisition > Campaigns** (Matomo core) or the reports of Marketing Campaigns Reporting (campaign names, source and medium such as `google - cpc`) list the collective campaigns like any other campaign. Their conversions appear under **Goals > Overview** in the section "Conversions overview by type of visit", in the campaign report.
- **Acquisition > Paid clicks without campaign parameters** (also available as dashboard widget) shows, for the selected period and segment, per collective campaign and per click ID: visits, share of all campaign visits, conversions and revenue. For ecommerce websites conversions and revenue are orders and order revenue, otherwise goal conversions and goal revenue. Above the table you find the status hints of the website, below it the number of all campaign visits and how to fix the cause.
- The numbers start when you enable the plugin. Older visits are not recalculated; for server logs imported later see step 2.

## Step 5: Fix the cause

The collective campaigns are a safety net. Better data comes from campaign parameters in the ads:

- Google Ads: enter a final URL suffix with campaign parameters, for example `mtm_campaign=...`, with Marketing Campaigns Reporting also `&mtm_source=google&mtm_medium=cpc` (without it, Matomo would keep `mtm_source` and `mtm_medium` in stored page URLs). Google's API reference describes the field as a "Suffix used to append query parameters to landing pages that are served with parallel tracking" ([campaign.final_url_suffix](https://developers.google.com/google-ads/api/fields/v26/campaign)).
- Microsoft Advertising (Bing Ads): enter a final URL suffix, which Microsoft describes as tracking parameters appended to the end of the landing page URL ([Campaign, FinalUrlSuffix](https://learn.microsoft.com/en-us/advertising/campaign-management-service/campaign?view=bingads-13)).
- Matomo's Campaign URL Builder (**Acquisition > Campaign URL Builder**, see [Matomo's FAQ](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/)) creates such URLs.
- Then check the campaign names with [Campaign Name Check](https://github.com/tranpfm-a11y/plugin-CampaignNameCheck). It reports the collective names of PaidClickChannels as well, and that is intended: these visits arrived without campaign parameters.
- To compare ad spend, ROAS and CPA per campaign, see [CampaignCosts](https://github.com/tranpfm-a11y/plugin-CampaignCosts). The collective campaigns have no cost records there and appear as Matomo campaigns without costs.
- Tagging Google Ads campaigns for Matomo is explained step by step in [this guide (in German)](https://nam-tran.de/artikel/matomo-google-ads/#wie-machst-du-google-ads-kampagnen-in-matomo-sichtbar).

## Consent, masking and privacy

- **Legal basis:** The plugin evaluates whether an ad click ID is present in the page URL and then records the visit as a campaign. Except in the two cases below, it does not look at consent: it also completes tracking requests that your tracking code sends before consent, for example with `requireCookieConsent()`. Whether you may measure ad campaigns this way, and whether you need consent for it, is for you to check as the website operator, for example with your data protection officer. This documentation is not legal advice.
- **Masking (CNIL policy):** if Matomo masks campaign values for a website (setting "Campaign Parameter Masking Enabled", required by the CNIL policy), the plugin adds campaign parameters only when Matomo accepts the visitor's consent for the request. Only Matomo 6.1, still in beta, can do this: consent-aware analytics must be switched on (it is off by default), and the tracking code must report consent (`setConsentGiven()` or `rememberConsentGiven()` together with `requireConsentForRestrictedData()` send `consent=1`). With forced cookieless tracking Matomo accepts no consent. This was not tested with the plugin yet. Matomo 5 and 6.0 cannot tell, so the plugin adds nothing there. Matomo's [CNIL FAQ](https://matomo.org/faq/how-to/how-do-i-configure-matomo-without-tracking-consent-for-french-visitors-cnil-exemption/) excludes the measurement of advertising campaign performance from the consent exemption; see "Legal basis" above.
- **Consent-aware analytics without masking (Matomo 6.1):** on a website that measures consent-aware analytics, the tracking code may withhold campaign parameters until consent (`disableCampaignParameters()` together with `requireConsentForRestrictedData()`). The server cannot see that, so the plugin waits for consent there as well and adds campaign parameters only to requests with consent that Matomo accepts. If the visitor consents on the landing page, Matomo completes the campaign of the visit itself. This was not tested with the plugin yet.
- **`disableCampaignParameters()` and `setIgnoreCampaignsForReferrers()`:** see step 2. Only enabling the plugin per website protects against them.
- **Click IDs:** the plugin reads only whether a click ID is present and stores nothing of it. Whether Matomo keeps click IDs in stored page URLs is governed by `url_query_parameter_to_exclude_from_url` and the excluded parameters of the website. The defaults remove `gclid`, `msclkid`, `wbraid` and `gbraid`. If a rule uses a click ID that is not excluded, the status hints warn about it.
- **No outbound requests, no cookies, no tracking code changes.**

## Limitations

- **Conversions in later visits** follow Matomo's attribution cookie, as without the plugin. On a landing page with only a click ID the JavaScript tracker stores the referrer (usually the search engine), not a campaign, so conversions in later visits go to that referrer. Only conversions in the same visit go to the collective campaign. Numbers can therefore differ from Google Ads and Microsoft Advertising (Bing Ads).
- **Fuzzy attribution:** links with a click ID that are shared and opened again count as ad clicks; `msclkid` from partner networks gets the source `bing`; display, video and Performance Max clicks get the medium `cpc`; the collective campaign combines all campaigns without parameters.
- **Raw URL:** goals with a URL condition and plugins that read the raw page URL see the appended parameters (a goal "URL contains mtm_campaign" is triggered, tested).
- Matomo keeps its native AdWords campaign when the ad referrer contains a publisher URL. A return from a referrer excluded globally or for the website keeps its attribution. Matomo matches the configured host and path.
- PHP intl lets the plugin match Unicode website aliases to the Punycode host sent by the browser. Without intl, enter the browser spelling as a website alias (for example `xn--bcher-kva.example.test` for `bücher.example.test`).
- **Internal page changes:** a request whose referrer is a page of the same website (the host of the page URL or of one of the website's URLs) stays unchanged, even with a click ID. This needs the referrer: if the website sends none for internal page changes (for example with `Referrer-Policy: no-referrer` or links with `rel="noreferrer"`) and passes the click ID on through links, the plugin treats the page view as a new ad click. After a landing with real campaign parameters Matomo then starts a second visit with the collective campaign. If a landing page forwards in the browser (JavaScript redirect) before the tracking code runs, the first tracked request already has the own website as referrer; Matomo then records a direct visit, as without the plugin.
- **Long URLs:** Matomo cuts page URLs to `[Tracker] page_maximum_length` (1024 characters by default) before it reads campaigns. Where the appended parameters would not fit, the plugin changes nothing: with the default rules for a `gclid` URL from 947 characters on, with Marketing Campaigns Reporting from 914 (tested), for an `msclkid` URL a few characters earlier.
- **URLs that Matomo reads differently than sent:** if a numeric HTML entity such as `&#038;` stands before the click ID, or a matrix parameter changes how Matomo splits the URL, appending the parameters could make Matomo read the URL differently. The plugin then changes nothing (tested).
- **`ignore_referrer=1`** only reaches the server through the HTTP Tracking API, image tracking and log import. The JavaScript tracker removes the parameter from the URL and leaves out the referrer before sending, so with the JavaScript tracker such a click with a click ID counts as a collective campaign (without the plugin as a direct visit).
- **Campaign parameters in a hash route or after a second `?`** such as `#/offer?utm_campaign=x`, `#!/offer?utm_campaign=x` or `?id=5?utm_campaign=x` stop the plugin, because the JavaScript tracker reads them. Marketing Campaigns Reporting reads them only in a hash route that starts with `/` and then records the campaign. Matomo core reads none of them, so otherwise the visit stays a search engine visit. Both are the same as without the plugin.
- **Websites that keep URL fragments:** a click ID inside a hash route (`#/landing?gclid=...`) is kept in the stored URL by Matomo itself, with or without the plugin, and so is a click ID in the fragment of a URL with query parameters: Matomo removes parameters from the fragment only while the query is empty. The plugin adds nothing there: for a URL without query parameters (also `?` or `?0`, which Matomo treats as empty) it appends the campaign parameters to the fragment, where Matomo removes them again, and it keeps a change only if Matomo stores the same page URL as without the plugin.
- **Matomo 6.1 is in beta.** Consent handling was not tested yet.
- **The AI assistant referrer** of Matomo (from Matomo 5.5 on) takes precedence over every campaign, also over the appended parameters.

## Status hints and troubleshooting

`PaidClickChannels.getStatus` and the report show these hints:

| Hint | Meaning |
| --- | --- |
| Not enabled | The website setting is off. |
| No rules | The rules are empty, the plugin changes nothing. |
| Masking | Matomo masks campaign values for the website. Without consent that Matomo accepts the plugin adds nothing (always so before Matomo 6.1, and on Matomo 6.1 while consent-aware analytics is off or cookieless tracking is forced). |
| Consent-aware analytics | The website measures consent-aware analytics (Matomo 6.1) without masking. The plugin adds campaign parameters only to requests with consent that Matomo accepts. |
| Click ID kept in URLs | A click ID of the rules is not in `url_query_parameter_to_exclude_from_url` or the excluded parameters of the website. Matomo would store it in page URLs. Add it there. |
| No Marketing Campaigns Reporting | Matomo stores campaign name and keyword, but no source and medium. |
| `disableCampaignParameters()` | Fixed reminder about `disableCampaignParameters()` and `setIgnoreCampaignsForReferrers()`, see step 2. |

No collective campaign appears although ads run without parameters? Check that the website setting is on, that auto-tagging is switched on in the ad account, that the landing page URL really carries the click ID (some redirects drop it), that no campaign parameter is present, and that the tracking code does not remove the click ID with `setExcludedQueryParams`. Very long landing page URLs and a first tracked request with the own website as referrer also leave the request unchanged (see "Limitations"). With tracker debugging on, Matomo's debug output shows a line from PaidClickChannels for each request with a click ID on an enabled website; it never contains the click ID value.

## API reference

| API method | Parameters | Access |
| --- | --- | --- |
| `PaidClickChannels.getSummary` | `idSite, period, date`, optional `segment` | View |
| `PaidClickChannels.getStatus` | `idSite` | View |

`getSummary` reads `Referrers.getCampaigns` (and the keywords of the collective campaigns only), also when Marketing Campaigns Reporting is active, and returns `enabled`, `campaignVisits` (all campaign visits of the period), `currency`, `rows` (per collective campaign: `campaignName`, `platform`, `visits`, `share`, `conversions`, `revenue` and `clickIds` with the same values per click ID) and `total`. Use `day`, `week`, `month` or `year` with one date, or `period=range` with two dates, `lastN` or `previousN`.

`getStatus` returns `enabled`, `rules`, `mcrActive`, `maskingActive`, `consentAware` (whether the website measures consent-aware analytics as Matomo 6.1 decides it: switched on and cookieless tracking not forced; `null` before Matomo 6.1), `clickIdsKeptInUrls` and `warnings` (`code` and `message`; codes `notEnabled`, `noRules`, `masking`, `consentAware`, `clickIdKeptInUrls`, `noMarketingCampaignsReporting`, `disableCampaignParameters`).

## Uninstall

Deactivate and uninstall the plugin under **Administration > Plugins > Manage Plugins**. Matomo removes the plugin files and its website settings. Visits recorded as collective campaigns stay as they are.
