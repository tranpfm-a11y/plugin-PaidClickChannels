# PaidClickChannels documentation

> **Beta.** Tested in Docker on Matomo 5.14.3 and 6.0.0, with and without Marketing Campaigns Reporting (30 end-to-end checks per version, 102 PHPUnit tests). Not yet tested with a real ad click on a live landing page, with Matomo 6.1 (beta) consent-aware analytics, with MySQL, Matomo Cloud or Matomo for WordPress. Please report problems as a [GitHub issue](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues).

PaidClickChannels counts ad clicks that arrive with a click ID but without campaign parameters as campaigns instead of search engine or direct visits. A report shows how many visits this concerns, so you can add the missing campaign parameters in the ad accounts.

## The problem

Google Ads and Microsoft Advertising (Bing Ads) add a click ID to the landing page URL: `gclid`, `wbraid` or `gbraid` for Google Ads, `msclkid` for Microsoft Advertising (Bing Ads). Matomo removes these parameters from stored page URLs (`url_query_parameter_to_exclude_from_url` in `config/global.ini.php`), but it does not use them to detect a paid click. According to Matomo's FAQ [How to Track Google Ads Campaigns with Matomo](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/), such clicks end up as organic traffic from Google unless the ad URLs carry campaign parameters. A click with `msclkid` and no referrer even ends up as a direct visit.

## What the plugin does

For a website where it is enabled, the plugin looks at the page URL of every tracking request before Matomo processes it. If the URL carries a click ID of the rules but no campaign parameter, the plugin appends campaign parameters to the URL. Example without Marketing Campaigns Reporting:

```text
https://www.example.com/offer?gclid=TEST-ABC123#prices
https://www.example.com/offer?gclid=TEST-ABC123&mtm_campaign=%28google-ads%20without%20campaign%20parameters%29&mtm_kwd=gclid#prices
```

Matomo then records the visit as a campaign named `(google-ads without campaign parameters)` with the keyword `gclid`. With Marketing Campaigns Reporting the plugin also appends `mtm_source=google&mtm_medium=cpc`, and Marketing Campaigns Reporting stores source `google` and medium `cpc`. Matomo removes the click ID and the appended parameters from the stored page URL as usual, so the stored URL above is `https://www.example.com/offer`.

From there on everything is Matomo's own logic: the campaign report, the visits log, new visits when the campaign changes, masking, consent and the clean-up of stored URLs work as if the ad had sent the parameters itself.

The plugin

- stores no click IDs: it only checks whether one is present, and the keyword is the name of the parameter, never its value
- never overrides real campaign parameters: if the URL carries any campaign parameter that Matomo core, its JavaScript tracker or Marketing Campaigns Reporting reads (for example `utm_campaign`, `utm_source`, `utm_content`, `mtm_campaign`, `mtm_cid`, `pk_campaign`), in the query or in the fragment, in any case, the plugin changes nothing. The same applies to `ignore_referrer=1` and to a campaign name sent as a tracking parameter
- changes only requests whose URL carries a click ID: further page views of the visit stay as they are, and a reload of the landing page gets exactly the same campaign values, so no second visit starts
- changes no existing data, adds no database tables, archives or log columns and makes no outbound requests

## Requirements

- Matomo On-Premise 5.x or 6.x. The plugin version for Matomo 6 needs PHP 8.1 or later, the version for Matomo 5 PHP 7.2.5 or later (as Matomo itself). Tested on Matomo 5.14.3 and 6.0.0 with PHP 8.4.
- Installing requires Super User access, enabling it for a website requires Admin access to that website.
- Optional: [Marketing Campaigns Reporting](https://plugins.matomo.org/MarketingCampaignsReporting) for source and medium. Without it Matomo has no fields for them; the plugin then appends only campaign name and keyword, because Matomo core would keep `mtm_source` and `mtm_medium` in stored page URLs.
- Matomo Cloud: Matomo describes uploading plugin ZIP files for On-Premise only. PaidClickChannels is not tested with Matomo Cloud or Matomo for WordPress.

## Step 1: Install the plugin

1. Download the version for your Matomo: Matomo 6 needs a tag or branch that starts with `6.` (branch `6.x-dev`), Matomo 5 one that starts with `5.` (branch `5.x-dev`). Once Matomo has approved PaidClickChannels for the Marketplace, you can also install it under **Administration > Platform > Marketplace**.
2. As a Super User, open **Administration > Plugins > Manage Plugins** and click **upload a plugin in .zip format**. Choose the ZIP, confirm your password and click **Upload ZIP file**. Uploading works only if `enable_plugin_upload = 1` is set in the `[General]` section of `config/config.ini.php`; set the value back to `0` after the installation. For a manual installation, copy the folder to `plugins/PaidClickChannels` (the folder must be named `PaidClickChannels`).
3. Activate **PaidClickChannels**. Nothing changes yet: the plugin is off for every website until you enable it.

## Step 2: Enable it for a website

1. Open **Administration > Websites > Manage** and edit the website.
2. In the section of PaidClickChannels, tick **Count paid clicks without campaign parameters as campaigns**.
3. Keep or adapt the rules (step 3) and save. The change applies to new tracking requests right away; reports for periods before that stay as they are.

Do not enable the plugin if the tracking code of the website calls `disableCampaignParameters()` (JavaScript tracker, available as of Matomo 5.1). That call removes campaign parameters in the browser, but click IDs stay in the URL, and the server cannot see the call. The plugin would then count such clicks as campaigns, which the website wants to avoid.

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
- When you save, the plugin trims all fields and stores them in lower case (Matomo stores campaign names in lower case anyway). It checks: at most 20 rules, exactly four fields per rule, click IDs with 2 to 40 lower-case letters, digits or underscores starting with a letter, no click ID twice, no campaign parameter as click ID, source and medium with 1 to 50 lower-case letters, digits, `.`, `_` or `-`, campaign names with 1 to 200 characters without control characters, `,` or `;`. Error messages name the line.
- You can rename the collective campaigns, for example to `(google-ads ohne kampagnenparameter)` for German reports, or add rules for further click IDs that your ad platforms document. The plugin does not preset `fbclid`: no source used for this plugin shows that a click with `fbclid` was paid.

## Step 4: Read the numbers

- **Acquisition > Campaigns** (Matomo core) or the reports of Marketing Campaigns Reporting (campaign names, source and medium such as `google - cpc`) list the collective campaigns like any other campaign. **Goals > Campaigns** shows their conversions.
- **Acquisition > Paid clicks without campaign parameters** (also available as dashboard widget) shows, for the selected period and segment, per collective campaign and per click ID: visits, share of all campaign visits, conversions and revenue. For ecommerce websites conversions and revenue are orders and order revenue, otherwise goal conversions and goal revenue. Below the table you find the status hints of the website.
- The numbers start when you enable the plugin. Older visits are not recalculated.

## Step 5: Fix the cause

The collective campaigns are a safety net. Better data comes from campaign parameters in the ads:

- Google Ads: enter a final URL suffix with campaign parameters (for example `mtm_campaign=...&mtm_source=google&mtm_medium=cpc`). Google's API reference describes the field as a suffix used to append query parameters to landing pages ([campaign.final_url_suffix](https://developers.google.com/google-ads/api/fields/v26/campaign)).
- Microsoft Advertising (Bing Ads): enter a final URL suffix, which Microsoft describes as tracking parameters appended to the end of the landing page URL ([Campaign, FinalUrlSuffix](https://learn.microsoft.com/en-us/advertising/campaign-management-service/campaign?view=bingads-13)).
- Matomo's Campaign URL Builder (**Acquisition > Campaign URL Builder**, see [Matomo's FAQ](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/)) creates such URLs.
- Then check the campaign names with [Campaign Name Check](https://github.com/tranpfm-a11y/plugin-CampaignNameCheck). It reports the collective names of PaidClickChannels as well: there the parameters are missing on purpose.
- To compare ad spend, ROAS and CPA per campaign, see [CampaignCosts](https://github.com/tranpfm-a11y/plugin-CampaignCosts). The collective campaigns have no cost records there and appear as Matomo campaigns without costs.

## Consent, masking and privacy

- **Masking (CNIL policy):** if Matomo masks campaign values for a website (setting "Campaign Parameter Masking", required by the CNIL policy), the plugin adds campaign parameters only when Matomo accepts the visitor's consent for the request. Matomo 6.1 (beta) offers this with consent-aware analytics (`Request::hasConsent()`). Matomo 5 and 6.0 cannot tell, so the plugin adds nothing there. Matomo's CNIL FAQ excludes the measurement of advertising campaign performance from the consent exemption; whether the mere presence of an ad click ID may be evaluated without consent is a legal question that this documentation does not answer.
- **`disableCampaignParameters()`:** see step 2. Only enabling the plugin per website protects against it.
- **Click IDs:** the plugin reads only whether a click ID is present and stores nothing of it. Whether Matomo keeps click IDs in stored page URLs is governed by `url_query_parameter_to_exclude_from_url` and the excluded parameters of the website. The defaults remove `gclid`, `msclkid`, `wbraid` and `gbraid`. If a rule uses a click ID that is not excluded, the status hints warn about it.
- **No outbound requests, no cookies, no tracking code changes.**

## Limitations

- **Conversions in later visits** follow Matomo's attribution cookie. On a landing page with only a click ID the JavaScript tracker remembers the referrer, not a campaign, so conversions in later visits stay with the search engine. Only conversions in the same visit go to the collective campaign. Numbers can therefore differ from Google Ads and Microsoft Advertising (Bing Ads).
- **Fuzzy attribution:** links with a click ID that are shared and opened again count as ad clicks; `msclkid` from partner networks gets the source `bing`; display, video and Performance Max clicks get the medium `cpc`; the collective campaign combines all campaigns without parameters.
- **Raw URL:** goals with a URL condition and plugins that read the raw page URL see the appended parameters (a goal "URL contains mtm_campaign" is triggered, tested).
- **Campaign parameters in a hash route** such as `#/offer?utm_campaign=x` stop the plugin, although Matomo core does not read campaign parameters at that position. The visit then stays a search engine visit, as without the plugin.
- **Websites that keep URL fragments:** a click ID inside a hash route (`#/landing?gclid=...`) is kept in the stored URL by Matomo itself, with or without the plugin. The plugin adds nothing there: for a URL without query parameters it appends the campaign parameters to the fragment, where Matomo removes them again.
- **Matomo 6.1 is in beta.** Consent handling was not tested yet.
- **The AI assistant referrer** of Matomo takes precedence over every campaign, also over the appended parameters.

## Status hints and troubleshooting

`PaidClickChannels.getStatus` and the report show these hints:

| Hint | Meaning |
| --- | --- |
| Not enabled | The website setting is off. |
| No rules | The rules are empty, the plugin changes nothing. |
| Masking | Matomo masks campaign values for the website. Without consent that Matomo accepts the plugin adds nothing (always so before Matomo 6.1). |
| Click ID kept in URLs | A click ID of the rules is not in `url_query_parameter_to_exclude_from_url` or the excluded parameters of the website. Matomo would store it in page URLs. Add it there. |
| No Marketing Campaigns Reporting | Matomo stores campaign name and keyword, but no source and medium. |
| `disableCampaignParameters()` | Fixed reminder, see step 2. |

No collective campaign appears although ads run without parameters? Check that the website setting is on, that the landing page URL really carries the click ID (some redirects drop it), that no campaign parameter is present, and that the tracking code does not remove the click ID with `setExcludedQueryParams`. With tracker debugging on, Matomo's debug output shows a line from PaidClickChannels for each request with a click ID on an enabled website; it never contains the click ID value.

## API reference

| API method | Parameters | Access |
| --- | --- | --- |
| `PaidClickChannels.getSummary` | `idSite, period, date`, optional `segment` | View |
| `PaidClickChannels.getStatus` | `idSite` | View |

`getSummary` reads `Referrers.getCampaigns`, also when Marketing Campaigns Reporting is active, and returns `enabled`, `campaignVisits` (all campaign visits of the period), `currency`, `rows` (per collective campaign: `campaignName`, `platform`, `visits`, `share`, `conversions`, `revenue` and `clickIds` with the same values per click ID) and `total`. Use `day`, `week`, `month` or `year` with one date, or `period=range` with two dates, `lastN` or `previousN`.

`getStatus` returns `enabled`, `rules`, `mcrActive`, `maskingActive`, `consentAware` (`null` before Matomo 6.1), `clickIdsKeptInUrls` and `warnings` (`code` and `message`).

## Uninstall

Deactivate and uninstall the plugin under **Administration > Plugins > Manage Plugins**. Matomo removes the plugin files and its website settings. Visits recorded as collective campaigns stay as they are.
