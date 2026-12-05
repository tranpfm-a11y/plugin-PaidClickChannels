# FAQ

**Why does Matomo count Google Ads clicks as organic?**
Matomo detects campaigns by campaign parameters such as `mtm_campaign` or `utm_campaign`. The click IDs that Google Ads adds (`gclid`, `wbraid`, `gbraid`) are not among them; Matomo only removes them from stored page URLs. Matomo's FAQ [How to Track Google Ads Campaigns with Matomo](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/) therefore recommends campaign parameters in the ad URLs. Without them a click from Google search is a search engine visit. The same applies to `msclkid` from Microsoft Advertising (Bing Ads); without a referrer such a click is even a direct visit.

**Does the plugin store the gclid?**
No. It only checks whether a click ID with a usable value is present. The campaign keyword becomes the name of the parameter (`gclid`), never its value. The plugin writes no log line with the value and has no tables of its own. Whether Matomo keeps a click ID in stored page URLs depends on `url_query_parameter_to_exclude_from_url` and the excluded parameters of the website; by default Matomo removes `gclid`, `msclkid`, `wbraid` and `gbraid`. The status hints warn if a click ID of your rules is not removed.

**What applies with consent and the CNIL policy?**
If Matomo masks campaign values for the website (setting "Campaign Parameter Masking", required by the CNIL policy), the plugin adds campaign parameters only for requests with consent that Matomo accepts. Matomo offers this from version 6.1 (beta, consent-aware analytics). On Matomo 5 and 6.0 the plugin adds nothing on such websites. Do not enable the plugin if your tracking code calls `disableCampaignParameters()`: the server cannot see that call. Whether the presence of a click ID may be evaluated without consent is a legal question for your data protection officer.

**Why no source and medium without Marketing Campaigns Reporting?**
Matomo core has no fields for source and medium, and it does not remove `mtm_source` and `mtm_medium` from stored page URLs. Without Marketing Campaigns Reporting the plugin therefore appends only campaign name and keyword. With it, it also appends `mtm_source` and `mtm_medium`, and Marketing Campaigns Reporting stores them (for example `google - cpc`).

**Does it change old data?**
No. It works on new tracking requests from the moment you enable it for a website. Reports for earlier periods stay as they are. Uninstalling the plugin does not change recorded visits either.

**How does it fit with Advertising Conversion Export?**
Advertising Conversion Export (premium plugin by Matomo) reads click IDs itself. PaidClickChannels neither removes nor changes click IDs, so both can run side by side. This combination was not tested, because the premium plugin is not available for local tests.

**Why "bing" as the source for Microsoft Advertising (Bing Ads)?**
The default rule uses `bing`, after the Bing Ads name of the platform. Change it in the rules if your reports use another value, for example `microsoft`. The plugin cannot tell where within Microsoft Advertising (Bing Ads) a click happened; every `msclkid` gets the same source.

**Can I add further click IDs?**
Yes, up to 20 rules per website, in the form `exampleclid | example | cpc | (example-ads without campaign parameters)`. Only click IDs that the platform documents for paid clicks make sense. `fbclid` is not preset on purpose: no source used for this plugin shows that a click with `fbclid` was paid. Check with the status hints whether Matomo removes the new click ID from stored URLs.

**Why do conversions differ from Google Ads?**
Only conversions in the same visit go to the collective campaign. For later visits Matomo uses its attribution cookie, which holds the referrer and no campaign after a landing with only a click ID, so these conversions stay with the search engine.

**Why does Campaign Name Check report the collective names?**
That is intended. `(google-ads without campaign parameters)` follows no naming scheme because the ad URL lacks campaign parameters. Add a final URL suffix with campaign parameters in the ad account; the collective campaign then shrinks and real campaign names appear.

**Does it work with Matomo Cloud?**
PaidClickChannels is tested on Matomo On-Premise 5.14 and 6.0 only. Matomo describes uploading plugin ZIP files for On-Premise only.

**Is this an official Google, Microsoft or Matomo product?**
No. It is an independent open-source plugin (GPL v3+).
