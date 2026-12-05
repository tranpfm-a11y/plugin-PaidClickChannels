# PaidClickChannels: Anleitung auf Deutsch

> **Beta.** In Docker auf Matomo 5.14.3 und 6.0.0 getestet, mit und ohne Marketing Campaigns Reporting (30 End-to-End-Prüfungen je Version, 102 PHPUnit-Tests). Noch nicht getestet: ein echter Anzeigenklick auf einer Live-Landingpage, die Einwilligungsfunktionen von Matomo 6.1 (Beta), MySQL, Matomo Cloud und Matomo für WordPress. Probleme bitte als [GitHub-Issue](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues) melden.

PaidClickChannels zählt Anzeigenklicks, die mit einer Klick-ID, aber ohne Kampagnenparameter ankommen, als Kampagne statt als Suchmaschine oder Direktzugriff. Ein Bericht zeigt, wie viele Besuche das betrifft. So siehst du, in welchen Werbekonten noch Kampagnenparameter fehlen.

## Das Problem

Google Ads hängt eine Klick-ID an die URL der Landingpage (`gclid`, `wbraid` oder `gbraid`), Microsoft Advertising (Bing Ads) die `msclkid`. Matomo entfernt diese Parameter aus gespeicherten Seiten-URLs (`url_query_parameter_to_exclude_from_url` in `config/global.ini.php`), erkennt an ihnen aber keinen bezahlten Klick. Laut Matomo-FAQ [How to Track Google Ads Campaigns with Matomo](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/) landen solche Klicks deshalb als organischer Traffic von Google im Bericht, solange die Anzeigen-URLs keine Kampagnenparameter tragen. Ein Klick mit `msclkid` ohne Referrer wird sogar zum Direktzugriff.

## Was das Plugin macht

Ist es für eine Website eingeschaltet, prüft das Plugin die Seiten-URL jedes Tracking-Requests, bevor Matomo ihn verarbeitet. Trägt die URL eine Klick-ID der Regeln, aber keinen Kampagnenparameter, hängt das Plugin Kampagnenparameter an. Beispiel ohne Marketing Campaigns Reporting:

```text
https://www.beispiel.de/angebot?gclid=TEST-ABC123#preise
https://www.beispiel.de/angebot?gclid=TEST-ABC123&mtm_campaign=%28google-ads%20without%20campaign%20parameters%29&mtm_kwd=gclid#preise
```

Matomo speichert den Besuch dann als Kampagne `(google-ads without campaign parameters)` mit dem Keyword `gclid`. Mit Marketing Campaigns Reporting hängt das Plugin zusätzlich `mtm_source=google&mtm_medium=cpc` an, und Matomo speichert Quelle `google` und Medium `cpc`. Die gespeicherte Seiten-URL ist `https://www.beispiel.de/angebot`: Matomo entfernt Klick-ID und angehängte Parameter wie gewohnt.

Ab da arbeitet Matomo wie bei echten Kampagnenparametern: Kampagnenbericht, Besucher-Log, neuer Besuch bei Kampagnenwechsel, Maskierung, Einwilligung und das Bereinigen gespeicherter URLs.

Das Plugin

- speichert keine Klick-IDs. Es prüft nur, ob eine da ist. Als Keyword speichert Matomo den Namen des Parameters (`gclid`), nie seinen Wert.
- überschreibt nie echte Kampagnenparameter. Steht irgendein Kampagnenparameter in der URL, den Matomo, sein JavaScript-Tracker oder Marketing Campaigns Reporting liest (zum Beispiel `utm_campaign`, `utm_source`, `utm_content`, `mtm_campaign`, `mtm_cid`, `pk_campaign`), in der Query oder im Fragment, in beliebiger Schreibweise, ändert das Plugin nichts. Ebenso bei `ignore_referrer=1` und bei einem Kampagnennamen als Tracking-Parameter.
- ändert nur Requests, deren URL eine Klick-ID trägt. Weitere Seitenaufrufe des Besuchs bleiben, wie sie sind. Lädt jemand die Landingpage neu, bekommt der Request genau dieselben Kampagnenwerte, es entsteht also kein zweiter Besuch.
- ändert keine vorhandenen Daten, legt keine Tabellen, Archive oder Log-Spalten an und baut keine Verbindungen nach außen auf.

## Voraussetzungen

- Matomo On-Premise 5.x oder 6.x. Die Plugin-Version für Matomo 6 braucht PHP 8.1 oder neuer, die für Matomo 5 PHP 7.2.5 oder neuer (wie Matomo selbst). Getestet auf Matomo 5.14.3 und 6.0.0 mit PHP 8.4.
- Für die Installation brauchst du die Rolle Hauptadministrator (Super User), zum Einschalten für eine Website Admin-Rechte auf diese Website.
- Optional: [Marketing Campaigns Reporting](https://plugins.matomo.org/MarketingCampaignsReporting) für Quelle und Medium. Ohne dieses Plugin hat Matomo keine Felder dafür. Das Plugin hängt dann nur Kampagnenname und Keyword an, denn `mtm_source` und `mtm_medium` würden sonst in gespeicherten Seiten-URLs stehen bleiben.
- Matomo Cloud: Das Hochladen einer Plugin-ZIP beschreibt Matomo nur für On-Premise. Nicht getestet mit Matomo Cloud und Matomo für WordPress.

## Schritt 1: Plugin installieren

1. Lade die Version für dein Matomo: Matomo 6 braucht einen Tag oder Zweig, der mit `6.` beginnt (Zweig `6.x-dev`), Matomo 5 einen, der mit `5.` beginnt (Zweig `5.x-dev`). Sobald Matomo PaidClickChannels im Marketplace freigeschaltet hat, geht es auch über **Administration > Plattform > Marketplace**.
2. Öffne als Hauptadministrator **Administration > Plugins > Plugins verwalten** und klicke auf **ein Plugin im .zip-Format hochladen**. Wähle die ZIP, bestätige dein Passwort und lade sie hoch. Das klappt nur mit `enable_plugin_upload = 1` im Abschnitt `[General]` von `config/config.ini.php`. Stell den Wert danach wieder auf `0`. Installierst du von Hand, kopiere den Ordner nach `plugins/PaidClickChannels` (der Ordner muss `PaidClickChannels` heißen).
3. Aktiviere **PaidClickChannels**. Noch ändert sich nichts: Das Plugin ist für jede Website aus, bis du es einschaltest.

## Schritt 2: Für eine Website einschalten

1. Öffne **Administration > Websites > Verwalten** und bearbeite die Website.
2. Setze im Abschnitt von PaidClickChannels den Haken bei **Bezahlte Klicks ohne Kampagnenparameter als Kampagne zählen**.
3. Übernimm die Regeln oder passe sie an (Schritt 3) und speichere. Die Änderung wirkt sofort auf neue Tracking-Requests. Berichte für frühere Zeiträume bleiben unverändert.

Schalte das Plugin nicht ein, wenn der Tracking-Code der Website `disableCampaignParameters()` aufruft (JavaScript-Tracker, laut Matomo ab Version 5.1). Dieser Aufruf entfernt Kampagnenparameter im Browser, Klick-IDs bleiben aber in der URL, und der Server sieht den Aufruf nicht. Das Plugin würde solche Klicks dann als Kampagne zählen, obwohl die Website das verhindern will.

## Schritt 3: Regeln

Eine Regel je Zeile, vier Felder, getrennt durch `|`:

```text
Klick-ID | Quelle | Medium | Kampagnenname
```

Vorgabe, bei Google in dessen Vorrang-Reihenfolge der Klick-IDs (`gclid`, dann `wbraid`, dann `gbraid`):

```text
gclid | google | cpc | (google-ads without campaign parameters)
wbraid | google | cpc | (google-ads without campaign parameters)
gbraid | google | cpc | (google-ads without campaign parameters)
msclkid | bing | cpc | (microsoft-ads without campaign parameters)
```

- Es gilt die erste Regel, deren Klick-ID mit einem brauchbaren Wert in der Seiten-URL steht. Brauchbar heißt: 1 bis 512 sichtbare ASCII-Zeichen ohne Leerzeichen.
- Als Keyword speichert Matomo immer den Namen der Klick-ID (`gclid`), nie ihren Wert.
- Quelle und Medium speichert nur Marketing Campaigns Reporting.
- Beim Speichern kürzt das Plugin Leerzeichen am Rand und schreibt alles klein (Matomo speichert Kampagnennamen ohnehin klein). Es prüft: höchstens 20 Regeln, genau vier Felder je Regel, Klick-IDs mit 2 bis 40 Kleinbuchstaben, Ziffern oder Unterstrichen und einem Buchstaben am Anfang, keine Klick-ID doppelt, kein Kampagnenparameter als Klick-ID, Quelle und Medium mit 1 bis 50 Kleinbuchstaben, Ziffern, `.`, `_` oder `-`, Kampagnennamen mit 1 bis 200 Zeichen ohne Steuerzeichen, `,` und `;`. Fehlermeldungen nennen die Zeile.
- Für deutsche Berichte kannst du die Sammelnamen umbenennen, zum Beispiel:

  ```text
  gclid | google | cpc | (google-ads ohne kampagnenparameter)
  wbraid | google | cpc | (google-ads ohne kampagnenparameter)
  gbraid | google | cpc | (google-ads ohne kampagnenparameter)
  msclkid | bing | cpc | (microsoft-ads ohne kampagnenparameter)
  ```

- Weitere Klick-IDs kannst du als eigene Regeln anlegen, wenn die Werbeplattform sie für bezahlte Klicks dokumentiert. `fbclid` ist bewusst nicht vorbelegt: Keine der für dieses Plugin genutzten Quellen belegt, dass ein Klick mit `fbclid` bezahlt war.

## Schritt 4: Zahlen lesen

- **Akquisition > Kampagnen** (Matomo) bzw. die Berichte von Marketing Campaigns Reporting (Kampagnennamen, Quelle und Medium wie `google - cpc`) führen die Sammelkampagnen wie jede andere Kampagne. **Ziele > Kampagnen** zeigt ihre Conversions.
- **Akquisition > Bezahlte Klicks ohne Kampagnenparameter** (auch als Dashboard-Widget) zeigt für Zeitraum und Segment je Sammelkampagne und je Klick-ID: Besuche, Anteil an allen Kampagnenbesuchen, Conversions und Umsatz. Bei E-Commerce-Websites sind das Bestellungen und Bestellumsatz, sonst Zielerreichungen und Zielumsatz. Unter der Tabelle stehen die Statushinweise der Website.
- Gezählt wird ab dem Einschalten. Ältere Besuche rechnet das Plugin nicht um.

## Schritt 5: Ursache beheben

Die Sammelkampagnen sind ein Auffangnetz. Bessere Daten bringen Kampagnenparameter in den Anzeigen:

- Google Ads: einen finalen URL-Suffix mit Kampagnenparametern eintragen (zum Beispiel `mtm_campaign=...&mtm_source=google&mtm_medium=cpc`). Google beschreibt das Feld als Suffix, mit dem Parameter an Landingpages angehängt werden ([campaign.final_url_suffix](https://developers.google.com/google-ads/api/fields/v26/campaign)).
- Microsoft Advertising (Bing Ads): ebenfalls einen finalen URL-Suffix eintragen. Laut Microsoft werden die Tracking-Parameter darin ans Ende der Landingpage-URL gehängt ([Campaign, FinalUrlSuffix](https://learn.microsoft.com/en-us/advertising/campaign-management-service/campaign?view=bingads-13)).
- Matomos Kampagnen-URL-Builder (**Akquisition > Campaign URL Builder**, siehe [Matomo-FAQ](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/)) baut solche URLs.
- Danach die Kampagnennamen mit [Campaign Name Check](https://github.com/tranpfm-a11y/plugin-CampaignNameCheck) prüfen. Die Sammelnamen von PaidClickChannels meldet es ebenfalls, und das ist gewollt: Dort fehlen die Parameter.
- Kosten, ROAS und CPA je Kampagne zeigt [CampaignCosts](https://github.com/tranpfm-a11y/plugin-CampaignCosts). Für die Sammelkampagnen gibt es dort keine Kosten, sie erscheinen als Matomo-Kampagne ohne Kosten.

## Einwilligung, Maskierung, Datenschutz

- **Maskierung (CNIL-Richtlinie):** Maskiert Matomo für eine Website Kampagnenwerte (Einstellung "Campaign Parameter Masking", Pflicht unter der CNIL-Richtlinie), ergänzt das Plugin nur bei Requests mit einer Einwilligung, die Matomo anerkennt. Das bietet Matomo ab 6.1 (Beta) mit Consent-Aware Analytics. Matomo 5 und 6.0 können das nicht, dort ergänzt das Plugin auf solchen Websites nichts. Laut Matomos CNIL-FAQ ist die Messung der Leistung von Werbekampagnen nicht von der Einwilligungsausnahme gedeckt. Ob schon die bloße Anwesenheit einer Klick-ID ohne Einwilligung ausgewertet werden darf, beantwortet diese Anleitung nicht. Das klärst du mit deinem Datenschutzbeauftragten.
- **`disableCampaignParameters()`:** siehe Schritt 2. Dagegen hilft nur, das Plugin für solche Websites ausgeschaltet zu lassen.
- **Klick-IDs:** Das Plugin liest nur, ob eine Klick-ID da ist, und speichert nichts davon. Ob Matomo Klick-IDs in Seiten-URLs speichert, regeln `url_query_parameter_to_exclude_from_url` und die ausgeschlossenen Parameter der Website. Die Vorgabe entfernt `gclid`, `msclkid`, `wbraid` und `gbraid`. Steht eine Klick-ID deiner Regeln dort nicht, warnt der Statushinweis.
- **Keine Verbindungen nach außen, keine Cookies, keine Änderung am Tracking-Code.**

## Grenzen

- **Conversions in späteren Besuchen** folgen Matomos Attributions-Cookie. Nach einer Landung nur mit Klick-ID merkt sich der JavaScript-Tracker den Referrer, keine Kampagne. Spätere Conversions bleiben deshalb bei der Suchmaschine, nur Conversions im selben Besuch gehen an die Sammelkampagne. Die Zahlen können deshalb von Google Ads und Microsoft Advertising (Bing Ads) abweichen.
- **Unscharfe Zuordnung:** Geteilte Links mit Klick-ID zählen ebenfalls als Anzeigenklick. Jede `msclkid` bekommt dieselbe Quelle. Display-, Video- und Performance-Max-Klicks bekommen das Medium `cpc`. Die Sammelkampagne fasst alle Kampagnen ohne Parameter zusammen.
- **Roh-URL:** Ziele mit URL-Bedingung und Plugins, die die rohe Seiten-URL lesen, sehen die angehängten Parameter (ein Ziel "URL enthält mtm_campaign" löst aus, getestet).
- **Kampagnenparameter in einer Hash-Route** wie `#/angebot?utm_campaign=x` halten das Plugin an, obwohl Matomo an dieser Stelle keine Kampagne liest. Der Besuch bleibt dann wie ohne Plugin ein Suchmaschinenbesuch.
- **Websites, die URL-Fragmente speichern:** Eine Klick-ID in einer Hash-Route (`#/landing?gclid=...`) behält Matomo selbst in der gespeicherten URL, mit und ohne Plugin. Das Plugin fügt dort nichts hinzu: Bei einer URL ohne Query-Parameter hängt es die Kampagnenparameter ans Fragment, wo Matomo sie wieder entfernt.
- **Matomo 6.1 ist Beta.** Die Einwilligungsfunktionen sind noch nicht getestet.
- **KI-Assistenten als Referrer** haben in Matomo Vorrang vor jeder Kampagne, auch vor den angehängten Parametern.

## Statushinweise und Fehlersuche

| Hinweis | Bedeutung |
| --- | --- |
| Nicht eingeschaltet | Die Einstellung der Website ist aus. |
| Keine Regeln | Die Regeln sind leer, das Plugin ändert nichts. |
| Maskierung | Matomo maskiert Kampagnenwerte. Ohne Einwilligung, die Matomo anerkennt, ergänzt das Plugin nichts (vor Matomo 6.1 immer). |
| Klick-ID bleibt in URLs | Eine Klick-ID der Regeln fehlt in `url_query_parameter_to_exclude_from_url` und bei den ausgeschlossenen Parametern der Website. Matomo würde sie in Seiten-URLs speichern. Dort eintragen. |
| Kein Marketing Campaigns Reporting | Matomo speichert Kampagnenname und Keyword, aber keine Quelle und kein Medium. |
| `disableCampaignParameters()` | Fester Hinweis, siehe Schritt 2. |

Keine Sammelkampagne, obwohl Anzeigen ohne Parameter laufen? Prüfe, ob die Einstellung der Website an ist, ob die Landingpage-URL die Klick-ID wirklich trägt (manche Weiterleitungen verlieren sie), ob kein Kampagnenparameter in der URL steht und ob der Tracking-Code die Klick-ID mit `setExcludedQueryParams` entfernt.

## API

| API-Methode | Parameter | Recht |
| --- | --- | --- |
| `PaidClickChannels.getSummary` | `idSite, period, date`, optional `segment` | Lesen |
| `PaidClickChannels.getStatus` | `idSite` | Lesen |

Details in der englischen Dokumentation: [docs/index.md](index.md).

## Deinstallieren

Unter **Administration > Plugins > Plugins verwalten** deaktivieren und deinstallieren. Matomo entfernt die Plugin-Dateien und die Website-Einstellungen. Bereits als Sammelkampagne gespeicherte Besuche bleiben, wie sie sind.

## Hilfe

Nam Tran, Google Ads und Tracking, München: [Matomo-Beratung](https://nam-tran.de/matomo-experte/).
