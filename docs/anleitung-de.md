# PaidClickChannels: Anleitung auf Deutsch

> **Beta.** In Docker auf Matomo 5.14.3 und 6.0.0 mit PHP 8.4 getestet, mit und ohne Marketing Campaigns Reporting (38 End-to-End-Prüfungen ohne Marketing Campaigns Reporting, 39 mit dieser Erweiterung, 156 PHPUnit-Tests). Die Tests senden Tracking-Aufrufe direkt an die HTTP-Tracking-API von Matomo. Noch nicht getestet: ein echter Anzeigenklick auf einer Live-Landingpage, der JavaScript-Tracker im Browser, die Einwilligungsfunktionen von Matomo 6.1 (Beta), Matomo-Versionen vor 5.14, MySQL, Matomo Cloud und Matomo für WordPress. Probleme bitte als [GitHub-Issue](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/issues) melden.

Auf jeder Website, für die du es einschaltest, zählt PaidClickChannels Anzeigenklicks, die mit einer Klick-ID, aber ohne Kampagnenparameter ankommen, als Kampagne statt als Suchmaschine oder Direktzugriff, mit den Ausnahmen unter "Grenzen". Ein Bericht zeigt, wie viele Besuche das betrifft. So siehst du, bei welcher Werbeplattform noch Kampagnenparameter fehlen.

## Das Problem

Ist im Werbekonto Auto-Tagging eingeschaltet, hängen Google Ads und Microsoft Advertising (Bing Ads) eine Klick-ID an die URL der Landingpage. Bei Google Ads ist das meist die `gclid` ([Google Ads API: Map ValueTrack parameters to report fields](https://developers.google.com/google-ads/api/docs/reporting/valuetrack-mapping)); Google dokumentiert außerdem `wbraid` für Klicks aus einer iOS-App auf eine Webseite und `gbraid` für Klicks, die in eine iOS-App führen ([Google Ads API: Manage offline conversions](https://developers.google.com/google-ads/api/docs/conversions/upload-offline)). Microsoft Advertising (Bing Ads) hängt die `msclkid` an ([Microsoft Advertising (Bing Ads) API: AccountProperty, MSCLKIDAutoTaggingEnabled](https://learn.microsoft.com/en-us/advertising/campaign-management-service/accountproperty?view=bingads-13)). Ohne Auto-Tagging gibt es keine Klick-ID, dann kann das Plugin nichts tun. Matomo entfernt diese Parameter aus gespeicherten Seiten-URLs (`url_query_parameter_to_exclude_from_url` in `config/global.ini.php`), erkennt an ihnen aber keinen bezahlten Klick. Laut Matomo-FAQ [How to Track Google Ads Campaigns with Matomo](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/) landen solche Klicks deshalb als organischer Traffic von Google im Bericht, solange die Anzeigen-URLs keine Kampagnenparameter tragen. Ein Klick mit `msclkid` ohne Referrer wird sogar zum Direktzugriff.

## Was das Plugin macht

Ist es für eine Website eingeschaltet, prüft das Plugin die Seiten-URL jedes Tracking-Aufrufs, bevor Matomo ihn verarbeitet, und zwar so, wie Matomo selbst sie liest. Trägt die URL eine Klick-ID der Regeln, aber keinen Kampagnenparameter, hängt das Plugin Kampagnenparameter an. Beispiel ohne Marketing Campaigns Reporting:

```text
https://www.beispiel.de/angebot?gclid=TEST-ABC123#preise
https://www.beispiel.de/angebot?gclid=TEST-ABC123&mtm_campaign=%28google-ads%20without%20campaign%20parameters%29&mtm_kwd=gclid#preise
```

Matomo speichert den Besuch dann als Kampagne `(google-ads without campaign parameters)` mit dem Keyword `gclid`. Mit Marketing Campaigns Reporting hängt das Plugin zusätzlich `mtm_source=google&mtm_medium=cpc` an, und Matomo speichert Quelle `google` und Medium `cpc`. Die gespeicherte Seiten-URL ist `https://www.beispiel.de/angebot`: Matomo entfernt Klick-ID und angehängte Parameter wie gewohnt.

Ab da arbeitet Matomo wie bei echten Kampagnenparametern: Kampagnenbericht, Besucher-Log, neuer Besuch bei Kampagnenwechsel, Maskierung, Einwilligung und das Bereinigen gespeicherter URLs.

Das Plugin

- speichert keine Klick-IDs. Es prüft nur, ob eine da ist. Als Keyword speichert Matomo den Namen des Parameters (`gclid`), nie seinen Wert.
- überschreibt nie echte Kampagnenparameter. Steht irgendein Kampagnenparameter in der URL, den Matomo, sein JavaScript-Tracker oder Marketing Campaigns Reporting liest (zum Beispiel `utm_campaign`, `utm_source`, `utm_content`, `mtm_campaign`, `mtm_cid`, `pk_campaign`), in der Query oder im Fragment, in beliebiger Schreibweise, ändert das Plugin nichts. Es prüft die URL so, wie Matomo sie liest: HTML-Entities wie `&amp;` dekodiert, Zeilenumbrüche und Nullbytes entfernt, Matrix-Parameter (`;name=wert` vor dem `?`) als Query-Parameter gelesen, die URL auf `[Tracker] page_maximum_length` gekürzt. Ebenso bei `ignore_referrer=1`, wenn es beim Server ankommt, und bei einem Kampagnennamen als Tracking-Parameter.
- ändert nur Aufrufe, deren URL eine Klick-ID trägt und deren Referrer keine Seite derselben Website ist. Reicht die Website die Klick-ID über interne Links weiter (etwa für Formularfelder), ändert das Plugin nichts, solange der Browser den Referrer sendet. Der Besuch behält also seine Kampagne und seine Conversions (siehe "Interne Seitenwechsel" unter "Grenzen"). Lädt jemand die Landingpage neu oder löst dort ein Event aus, bekommt der Aufruf genau dieselben Kampagnenwerte, es entsteht also kein zweiter Besuch.
- behält eine Änderung nur, wenn Matomo die ergänzte URL genau als die bisherige Lesart plus die angehängten Parameter liest und dieselbe Seiten-URL speichern würde wie ohne Plugin. Passen die Parameter nicht mehr in `[Tracker] page_maximum_length` (Vorgabe 1024 Zeichen; bei einer `gclid` hängen die Vorgaberegeln 78 Zeichen an, mit Marketing Campaigns Reporting 111) oder würde eine HTML-Entity oder ein Matrix-Parameter die Lesart der ergänzten URL ändern, bleibt der Aufruf, wie er ist.
- ändert keine vorhandenen Daten, legt keine Tabellen, Archive oder Log-Spalten an und baut keine Verbindungen nach außen auf.

## Voraussetzungen

- Matomo On-Premise 5.x oder 6.x. Die Plugin-Version für Matomo 6 braucht PHP 8.1 oder neuer, die für Matomo 5 PHP 7.2.5 oder neuer (wie Matomo selbst). Getestet auf Matomo 5.14.3 und 6.0.0 mit PHP 8.4.
- Auto-Tagging in Google Ads und in Microsoft Advertising (Bing Ads) eingeschaltet, damit die Landingpage-URLs eine Klick-ID tragen.
- Für die Installation brauchst du die Rolle Hauptadministrator (Super User), zum Einschalten für eine Website Admin-Rechte auf diese Website.
- Optional: [Marketing Campaigns Reporting](https://plugins.matomo.org/MarketingCampaignsReporting) für Quelle und Medium. Ohne dieses Plugin hat Matomo keine Felder dafür. Das Plugin hängt dann nur Kampagnenname und Keyword an, denn `mtm_source` und `mtm_medium` würden sonst in gespeicherten Seiten-URLs stehen bleiben.
- Matomo Cloud: Das Hochladen einer Plugin-ZIP beschreibt Matomo nur für On-Premise. Nicht getestet mit Matomo Cloud und Matomo für WordPress.

## Schritt 1: Plugin installieren

1. Installiere **Paid Click Channels** in Matomo unter **Administration > Plattform > Marketplace** ([Seite im Marketplace](https://plugins.matomo.org/PaidClickChannels)). Oder lade die Version für dein Matomo von GitHub herunter: Matomo 6 braucht einen Tag, der mit `6.` beginnt (zum Beispiel `6.0.0`), Matomo 5 einen Tag, der mit `5.` beginnt (zum Beispiel `5.0.0`). Lade beim passenden Release die angehängte Datei `PaidClickChannels-<version>.zip` herunter. Sie enthält den von Matomo erwarteten Ordner. [GitHub-Releases](https://github.com/tranpfm-a11y/plugin-PaidClickChannels/releases)
2. Öffne als Hauptadministrator (Super User) **Administration > Plugins > Plugins verwalten** und klicke in der Einleitung auf **ein Plugin im .zip-Format hochladen**. Wähle die ZIP, bestätige dein Passwort und klicke auf **ZIP-Datei hochladen**. Das Hochladen klappt nur, wenn in `config/config.ini.php` im Abschnitt `[General]` `enable_plugin_upload = 1` steht. Laut Matomo kann dann jeder, der Hauptadministrator-Zugang erlangt, über ein Plugin eigenen PHP-Code ausführen. Stell den Wert nach der Installation wieder auf `0`. Installierst du von Hand, entpacke die ZIP und kopiere den Ordner nach `plugins/PaidClickChannels` (der Ordner muss `PaidClickChannels` heißen).
3. Aktiviere **PaidClickChannels**. Noch ändert sich nichts: Das Plugin ist für jede Website aus, bis du es einschaltest.

## Schritt 2: Für eine Website einschalten

1. Öffne **Administration > Webseiten > Verwalten** und bearbeite die Website. Misst deine Matomo-Instanz außer Websites noch andere Typen, heißt der Menüpunkt **Messgrößen > Verwalten**.
2. Setze im Abschnitt von PaidClickChannels den Haken bei **Bezahlte Klicks ohne Kampagnenparameter als Kampagne zählen**.
3. Übernimm die Regeln oder passe sie an (Schritt 3) und speichere. Die Änderung wirkt auf jeden Tracking-Aufruf, den Matomo danach verarbeitet. Bereits erfasste Besuche bleiben unverändert. Server-Logs, die du später importierst, und Tracking-Aufrufe, die später mit einer vergangenen Zeit (`cdt`) gesendet werden, bewertet Matomo mit der Einstellung zum Zeitpunkt der Verarbeitung. Dadurch können sich auch Berichte früherer Zeiträume ändern.

Schalte das Plugin nicht ein, wenn der Tracking-Code der Website `disableCampaignParameters()` (JavaScript-Tracker, laut Matomo ab Version 5.1) oder `setIgnoreCampaignsForReferrers()` (ab Version 5.4) aufruft. Der erste Aufruf entfernt Kampagnenparameter im Browser, der zweite tut das für Besuche von den dort genannten Referrern. Klick-IDs bleiben in beiden Fällen in der URL, und der Server sieht diese Aufrufe nicht. Das Plugin würde solche Klicks dann als Kampagne zählen, obwohl die Website das verhindern will. Die Vorgabeliste des Trackers für `setIgnoreCampaignsForReferrers()` (ChatGPT) ist ab Matomo 5.5 unkritisch: Ab dieser Version haben KI-Assistenten als Referrer Vorrang vor jeder Kampagne.

Lies vor dem Einschalten den Abschnitt "Einwilligung, Maskierung, Datenschutz".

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
- Beim Speichern kürzt das Plugin Leerzeichen am Rand und schreibt alles klein (Matomo speichert Kampagnennamen ohnehin klein). Es prüft: höchstens 20 Regeln, genau vier Felder je Regel, Klick-IDs mit 2 bis 40 Kleinbuchstaben, Ziffern oder Unterstrichen und einem Buchstaben am Anfang, keine Klick-ID doppelt, kein Kampagnenparameter als Klick-ID, Quelle und Medium mit 1 bis 50 Kleinbuchstaben, Ziffern, `.`, `_` oder `-`, Kampagnennamen nicht leer, URL-kodiert höchstens 200 Zeichen lang (Leerzeichen und Klammern zählen dreifach, Umlaute sechsfach; die Vorgabenamen haben 50 und 53) und ohne Steuerzeichen, `,` und `;`. Fehlermeldungen nennen die Zeile. Die Längengrenze hält den Anhang kurz, weil Matomo lange Seiten-URLs kürzt.
- Für deutsche Berichte kannst du die Sammelnamen umbenennen, zum Beispiel:

  ```text
  gclid | google | cpc | (google-ads ohne kampagnenparameter)
  wbraid | google | cpc | (google-ads ohne kampagnenparameter)
  gbraid | google | cpc | (google-ads ohne kampagnenparameter)
  msclkid | bing | cpc | (microsoft-ads ohne kampagnenparameter)
  ```

- Weitere Klick-IDs kannst du als eigene Regeln anlegen, wenn die Werbeplattform sie für bezahlte Klicks dokumentiert. Achte dann darauf, dass Matomo sie aus Seiten-URLs entfernt (siehe "Klick-IDs" unten). `fbclid` ist bewusst nicht vorbelegt: Keine der für dieses Plugin genutzten Quellen belegt, dass ein Klick mit `fbclid` bezahlt war.

## Schritt 4: Zahlen lesen

- **Akquisition > Kampagnen** (Matomo) bzw. die Berichte von Marketing Campaigns Reporting (Kampagnennamen, Quelle und Medium wie `google - cpc`) führen die Sammelkampagnen wie jede andere Kampagne. Ihre Conversions stehen unter **Ziele > Übersicht** im Abschnitt "Überblick über Konversionen nach Besuchstyp" beim Kampagnenbericht.
- **Akquisition > Bezahlte Klicks ohne Kampagnenparameter** (auch als Dashboard-Widget) zeigt für Zeitraum und Segment je Sammelkampagne und je Klick-ID: Besuche, Anteil an allen Kampagnenbesuchen, Conversions und Umsatz. Bei E-Commerce-Websites sind das Bestellungen und Bestellumsatz, sonst Zielerreichungen und Zielumsatz. Über der Tabelle stehen die Statushinweise der Website, darunter die Zahl aller Kampagnenbesuche und wie du die Ursache behebst.
- Gezählt wird ab dem Einschalten. Ältere Besuche rechnet das Plugin nicht um. Für später importierte Server-Logs siehe Schritt 2.

## Schritt 5: Ursache beheben

Die Sammelkampagnen sind ein Auffangnetz. Bessere Daten bringen Kampagnenparameter in den Anzeigen:

- Google Ads: einen finalen URL-Suffix mit Kampagnenparametern eintragen, zum Beispiel `mtm_campaign=...`, mit Marketing Campaigns Reporting zusätzlich `&mtm_source=google&mtm_medium=cpc` (ohne Marketing Campaigns Reporting blieben `mtm_source` und `mtm_medium` in den gespeicherten Seiten-URLs stehen). Google beschreibt das Feld als Suffix, das Parameter an Landingpages anhängt, die mit Parallel Tracking ausgeliefert werden ([campaign.final_url_suffix](https://developers.google.com/google-ads/api/fields/v26/campaign)).
- Microsoft Advertising (Bing Ads): ebenfalls einen finalen URL-Suffix eintragen. Laut Microsoft werden die Tracking-Parameter darin ans Ende der Landingpage-URL gehängt ([Campaign, FinalUrlSuffix](https://learn.microsoft.com/en-us/advertising/campaign-management-service/campaign?view=bingads-13)).
- Matomos Kampagnen-URL-Erzeuger (**Akquisition > Kampagnen-URL-Erzeuger**, siehe [Matomo-FAQ](https://matomo.org/faq/general/how-to-track-google-ads-campaigns-with-matomo/)) baut solche URLs.
- Danach die Kampagnennamen mit [Campaign Name Check](https://github.com/tranpfm-a11y/plugin-CampaignNameCheck) prüfen. Die Sammelnamen von PaidClickChannels meldet es ebenfalls, und das ist gewollt: Dort fehlen die Parameter.
- Kosten, ROAS und CPA je Kampagne zeigt [CampaignCosts](https://github.com/tranpfm-a11y/plugin-CampaignCosts). Für die Sammelkampagnen gibt es dort keine Kosten, sie erscheinen als Matomo-Kampagne ohne Kosten.

## Einwilligung, Maskierung, Datenschutz

- **Rechtsgrundlage:** Das Plugin wertet aus, ob eine Werbe-Klick-ID in der Seiten-URL steht, und erfasst den Besuch dann als Kampagne. Außer in den beiden Fällen unten achtet es nicht auf eine Einwilligung: Es ergänzt auch Tracking-Aufrufe, die dein Tracking-Code vor der Einwilligung sendet, zum Beispiel mit `requireCookieConsent()`. Ob du Werbekampagnen so messen darfst und ob du dafür eine Einwilligung brauchst, prüfst du als Betreiber der Website selbst, zum Beispiel mit deinem Datenschutzbeauftragten. Diese Anleitung ist keine Rechtsberatung.
- **Maskierung (CNIL-Richtlinie):** Maskiert Matomo für eine Website Kampagnenwerte (Einstellung "Kampagnenparameter-Maskierung aktiviert", in Matomo 5 nur englisch "Campaign Parameter Masking Enabled", Pflicht unter der CNIL-Richtlinie), ergänzt das Plugin nur bei Aufrufen mit einer Einwilligung, die Matomo anerkennt. Das kann erst Matomo 6.1, das noch Beta ist: Dort muss Consent-Aware Analytics eingeschaltet sein (standardmäßig aus), und der Tracking-Code muss die Einwilligung melden (`consent=1`, zum Beispiel über `requireConsentForRestrictedData()` und `setConsentGiven()`). Bei erzwungenem Cookieless-Tracking erkennt Matomo keine Einwilligung an. Mit dem Plugin ist das noch nicht getestet. Matomo 5 und 6.0 können das nicht, dort ergänzt das Plugin auf solchen Websites nichts. Laut Matomos [CNIL-FAQ](https://matomo.org/faq/how-to/how-do-i-configure-matomo-without-tracking-consent-for-french-visitors-cnil-exemption/) ist die Messung der Leistung von Werbekampagnen nicht von der Einwilligungsausnahme gedeckt, siehe "Rechtsgrundlage" oben.
- **Consent-Aware Analytics ohne Maskierung (Matomo 6.1):** Misst eine Website Consent-Aware Analytics, kann ihr Tracking-Code Kampagnenparameter bis zur Einwilligung zurückhalten (`disableCampaignParameters()` zusammen mit `requireConsentForRestrictedData()`). Der Server sieht das nicht. Deshalb wartet das Plugin dort ebenfalls auf die Einwilligung und ergänzt nur bei Aufrufen mit einer Einwilligung, die Matomo anerkennt. Willigt der Besucher noch auf der Landingpage ein, ergänzt Matomo die Kampagne des Besuchs selbst. Mit dem Plugin ist das noch nicht getestet.
- **`disableCampaignParameters()` und `setIgnoreCampaignsForReferrers()`:** siehe Schritt 2. Dagegen hilft nur, das Plugin für solche Websites ausgeschaltet zu lassen.
- **Klick-IDs:** Das Plugin liest nur, ob eine Klick-ID da ist, und speichert nichts davon. Ob Matomo Klick-IDs in Seiten-URLs speichert, regeln `url_query_parameter_to_exclude_from_url` und die ausgeschlossenen Parameter der Website. Die Vorgabe entfernt `gclid`, `msclkid`, `wbraid` und `gbraid`. Steht eine Klick-ID deiner Regeln dort nicht, warnt der Statushinweis.
- **Keine Verbindungen nach außen, keine Cookies, keine Änderung am Tracking-Code.**

## Grenzen

- **Conversions in späteren Besuchen** folgen wie ohne Plugin Matomos Attributions-Cookie. Nach einer Landung nur mit Klick-ID merkt sich der JavaScript-Tracker den Referrer (meist die Suchmaschine), keine Kampagne. Spätere Conversions gehen deshalb an diesen Referrer, nur Conversions im selben Besuch an die Sammelkampagne. Die Zahlen können deshalb von Google Ads und Microsoft Advertising (Bing Ads) abweichen.
- **Unscharfe Zuordnung:** Geteilte Links mit Klick-ID zählen ebenfalls als Anzeigenklick. Jede `msclkid` bekommt dieselbe Quelle. Display-, Video- und Performance-Max-Klicks bekommen das Medium `cpc`. Die Sammelkampagne fasst alle Kampagnen ohne Parameter zusammen.
- **Roh-URL:** Ziele mit URL-Bedingung und Plugins, die die rohe Seiten-URL lesen, sehen die angehängten Parameter (ein Ziel "URL enthält mtm_campaign" löst aus, getestet).
- Erkennt Matomo am Referrer eine AdWords-Kampagne mit Publisher-URL, bleiben deren Name und Keyword erhalten. Auch bei einer Rückkehr von einem global oder für die Website ausgeschlossenen Referrer bleibt die Zuordnung erhalten. Für den Ausschluss gelten die in Matomo eingestellten Hosts und Pfade.
- Bei internationalen Website-Aliasen gleicht PHP intl den Unicode-Namen mit der Punycode-Schreibweise des Browsers ab. Ohne intl den Alias in der Schreibweise des Browsers eintragen, etwa `xn--bcher-kva.example.test` für `bücher.example.test`. Sonst kann eine weitergereichte Klick-ID einen neuen Besuch auslösen.
- **Interne Seitenwechsel:** Ein Aufruf, dessen Referrer eine Seite derselben Website ist (Host der Seiten-URL oder einer der URLs der Website), bleibt unverändert, auch mit Klick-ID. Das setzt den Referrer voraus: Sendet die Website bei internen Seitenwechseln keinen (zum Beispiel mit `Referrer-Policy: no-referrer` oder Links mit `rel="noreferrer"`) und reicht sie die Klick-ID über Links weiter, behandelt das Plugin den Aufruf als neuen Anzeigenklick. Nach einer Landung mit echten Kampagnenparametern startet Matomo dann einen zweiten Besuch mit der Sammelkampagne. Leitet eine Landingpage im Browser weiter (JavaScript-Weiterleitung), bevor der Tracking-Code läuft, hat schon der erste erfasste Aufruf die eigene Website als Referrer. Matomo zählt dann wie ohne Plugin einen Direktzugriff.
- **Lange URLs:** Matomo kürzt Seiten-URLs auf `[Tracker] page_maximum_length` (Vorgabe 1024 Zeichen), bevor es Kampagnen liest. Passen die angehängten Parameter nicht mehr hinein, ändert das Plugin nichts: mit den Vorgaberegeln bei einer `gclid`-URL ab 947 Zeichen, mit Marketing Campaigns Reporting ab 914 (getestet), bei einer `msclkid`-URL einige Zeichen früher.
- **URLs, die Matomo anders liest, als sie gesendet wurden:** Steht eine numerische HTML-Entity wie `&#038;` vor der Klick-ID oder ändert ein Matrix-Parameter, wie Matomo die URL zerlegt, könnte das Anhängen die Lesart der URL ändern. Dann ändert das Plugin nichts (getestet).
- **`ignore_referrer=1`** kommt nur über die HTTP-Tracking-API, Bild-Tracking und Log-Import beim Server an. Der JavaScript-Tracker entfernt den Parameter vor dem Senden aus der URL und lässt den Referrer weg. Mit dem JavaScript-Tracker zählt ein solcher Klick mit Klick-ID deshalb als Sammelkampagne (ohne Plugin als Direktzugriff).
- **Kampagnenparameter in einer Hash-Route oder nach einem zweiten `?`** wie `#/angebot?utm_campaign=x`, `#!/angebot?utm_campaign=x` oder `?id=5?utm_campaign=x` halten das Plugin an, weil der JavaScript-Tracker sie liest. Marketing Campaigns Reporting liest sie nur in einer Hash-Route, die mit `/` beginnt, und erfasst dann die Kampagne. Matomo selbst liest keine davon, sonst bleibt der Besuch also ein Suchmaschinenbesuch. Beides ist wie ohne Plugin.
- **Websites, die URL-Fragmente speichern:** Eine Klick-ID in einer Hash-Route (`#/landing?gclid=...`) behält Matomo selbst in der gespeicherten URL, mit und ohne Plugin, ebenso eine Klick-ID im Fragment einer URL mit Query-Parametern: Matomo entfernt Parameter aus dem Fragment nur, solange die Query leer ist. Das Plugin fügt dort nichts hinzu: Bei einer URL ohne Query-Parameter (auch `?` oder `?0`, die Matomo als leer behandelt) hängt es die Kampagnenparameter ans Fragment, wo Matomo sie wieder entfernt, und es behält eine Änderung nur, wenn Matomo dieselbe Seiten-URL speichert wie ohne Plugin.
- **Matomo 6.1 ist Beta.** Die Einwilligungsfunktionen sind noch nicht getestet.
- **KI-Assistenten als Referrer** haben in Matomo ab Version 5.5 Vorrang vor jeder Kampagne, auch vor den angehängten Parametern.

## Statushinweise und Fehlersuche

| Hinweis | Bedeutung |
| --- | --- |
| Nicht eingeschaltet | Die Einstellung der Website ist aus. |
| Keine Regeln | Die Regeln sind leer, das Plugin ändert nichts. |
| Maskierung | Matomo maskiert Kampagnenwerte. Ohne Einwilligung, die Matomo anerkennt, ergänzt das Plugin nichts (vor Matomo 6.1 immer, unter 6.1 solange Consent-Aware Analytics aus oder Cookieless-Tracking erzwungen ist). |
| Consent-Aware Analytics | Die Website misst Consent-Aware Analytics (Matomo 6.1) ohne Maskierung. Das Plugin ergänzt nur bei Aufrufen mit einer Einwilligung, die Matomo anerkennt. |
| Klick-ID bleibt in URLs | Eine Klick-ID der Regeln fehlt in `url_query_parameter_to_exclude_from_url` und bei den ausgeschlossenen Parametern der Website. Matomo würde sie in Seiten-URLs speichern. Dort eintragen. |
| Kein Marketing Campaigns Reporting | Matomo speichert Kampagnenname und Keyword, aber keine Quelle und kein Medium. |
| `disableCampaignParameters()` | Fester Hinweis zu `disableCampaignParameters()` und `setIgnoreCampaignsForReferrers()`, siehe Schritt 2. |

Keine Sammelkampagne, obwohl Anzeigen ohne Parameter laufen? Prüfe, ob die Einstellung der Website an ist, ob im Werbekonto Auto-Tagging eingeschaltet ist, ob die Landingpage-URL die Klick-ID wirklich trägt (manche Weiterleitungen verlieren sie), ob kein Kampagnenparameter in der URL steht und ob der Tracking-Code die Klick-ID mit `setExcludedQueryParams` entfernt. Sehr lange Landingpage-URLs und ein erster erfasster Aufruf mit der eigenen Website als Referrer bleiben ebenfalls unverändert (siehe "Grenzen").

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
