# Changelog

## 5.0.2 (beta)

- Documentation: installation through the Marketplace, link to further reading. No functional changes.

## 5.0.1 (beta)

- Added a contact e-mail address to the plugin metadata.

## 6.0.0 / 5.0.0 (beta)

- First public beta. 6.0.0 is for Matomo 6, 5.0.0 for Matomo 5, same code.
- Counts clicks with a click ID but without campaign parameters as campaigns, per website and off by default: `gclid`, `wbraid` and `gbraid` from Google Ads and `msclkid` from Microsoft Advertising (Bing Ads), with editable rules (up to 20).
- Appends campaign parameters to the page URL before Matomo reads it; real campaign parameters always win, also where only the JavaScript tracker reads them (a hashbang route, a second `?`). Decides on the URL as Matomo reads it (HTML entities, matrix parameters, `page_maximum_length`) and keeps a change only if Matomo reads the completed URL exactly as intended and stores the same page URL as without the plugin. The plugin stores no click IDs and creates no tables, archives or outbound requests.
- Leaves page views whose referrer is a page of the same website unchanged, so a click ID passed on through internal links does not split the visit.
- Source and medium with Marketing Campaigns Reporting.
- Respects Matomo's campaign value masking: on Matomo 5 and 6.0 it adds nothing on masked websites, on Matomo 6.1 (beta, not tested yet) only to requests with consent that Matomo accepts, also on websites that measure consent-aware analytics.
- Report "Paid clicks without campaign parameters" under Acquisition and as dashboard widget; API methods `getSummary` and `getStatus` with status hints.
- English and German.
