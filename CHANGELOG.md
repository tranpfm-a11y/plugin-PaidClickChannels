# Changelog

## 6.0.0 / 5.0.0 (beta)

- First public beta. 6.0.0 is for Matomo 6, 5.0.0 for Matomo 5, same code.
- Counts clicks with a click ID but without campaign parameters as campaigns, per website and off by default: `gclid`, `wbraid` and `gbraid` (Google Ads) and `msclkid` (Microsoft Advertising (Bing Ads)), with editable rules (up to 20).
- Appends campaign parameters to the page URL before Matomo reads it; real campaign parameters always win. No click IDs stored, no own tables, archives or outbound requests.
- Source and medium with Marketing Campaigns Reporting.
- Respects Matomo's campaign value masking: adds nothing without consent that Matomo accepts (Matomo 6.1 or later).
- Report "Paid clicks without campaign parameters" under Acquisition and as dashboard widget; API methods `getSummary` and `getStatus` with status hints.
- English and German.
