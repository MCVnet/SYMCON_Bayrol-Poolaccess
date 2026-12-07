# Changelog

## 1.2.5 (2026-12-07)

- Für die Module-Store-Kompatibilität liegen Variablen direkt unter der Instanz. Beim Update behalten verschobene Variablen ihre Objekt-IDs.
- Die Poolübersicht wird bei mehreren MQTT-Nachrichten im selben Empfangsblock einmal aktualisiert.
- GitHub Actions prüft PHP, die JSON-Konfiguration und simulierte Abläufe für Migration, MQTT und Visualisierung.

## 1.2.0 (2026-11-29)

- Die Poolübersicht ist direkt als Instanzkachel verfügbar. Die vorhandene HTMLBox-Variable heißt **Visualisierung** und behält ihre Objekt-ID.
- Die größere Mini-Kachel zeigt pH, Redox und Wassertemperatur. Status, Meldungen und Anlagendetails stehen in der Standardansicht.
- Der Kacheltitel ist abschaltbar. Ab Symcon 9.1 lässt sich auch der äußere Symcon-Titel über dieselbe Einstellung ausblenden.
- Bestätigte Status- und Meldungscodes erscheinen als Klartext. Die Dokumentation enthält eine Übersicht häufiger BAYROL-Codes.
- Der Button zur GitHub-Dokumentation ist breiter.

## 1.1.1 (2026-11-29)

- Modul und Bibliothek heißen **Bayrol PoolAccess**.
- Vorhandene Variablen werden unter Beibehaltung ihrer Objekt-IDs in drei Unterordner verschoben. Die bisherigen Modulverknüpfungen werden durch die Originalvariablen ersetzt.

## 1.1.0 (2026-11-29)

- pH- und Redox-Status, aktuelle Meldungsliste und überarbeitete Mini-Kachel.
- Unterordner mit Links auf die Symcon-Variablen. Vorhandene Variablen-IDs bleiben erhalten.
- MQTT-Wiederverbindung ohne zweites CONNECT auf derselben WebSocket-Verbindung.
- Breiter GitHub-Doku-Button mit Buchsymbol neben den Aktionsbuttons. Die Autorenangabe steht darunter.

## 1.0.3 (2026-11-09)

- Optionale Mini-Kachel mit pH, Redox, Wassertemperatur und Verbindungsstatus in beiden Themes.
- Frei einstellbarer Kacheltitel mit Standard „Bayrol PoolAccess“. Dosierung, Alarme und Datenqualität sind aufklappbar.

## 1.0.2 (2026-11-09)

- Die Management-Konsole wählt oder erstellt den WS Client anhand von `GetCompatibleParents()`. Mindestversion ist IP-Symcon 8.2.
- Die 20 optionalen Diagnosevariablen werden mit `MaintainVariable()` angelegt und beim Abschalten der Diagnose gelöscht. Die Sichtbarkeit vorhandener Variablen lässt sich im Objektbaum einstellen.
- Regressionstest für die Parent-Anforderung, den Diagnosewechsel und den simulierten MQTT-Ablauf ergänzt.
- Beim Übernehmen von Diagnose- und Anzeigeeinstellungen bleibt die MQTT-Sitzung bei gleichem Gateway und gleichen Zugangsdaten erhalten. Das vermeidet ein zweites CONNECT auf der laufenden WebSocket-Verbindung.
- Die Schaltflächen für Verbindungsprüfung und Messwertabruf funktionieren auch bei deaktivierter Diagnose.
- Regressionstest prüft das Übernehmen während Anmeldung und Subscription, den Diagnosewechsel im laufenden Betrieb und den Verbindungsaufbau nach Ausfall des Gateways.

## 1.0.1 (2026-11-07)

- HTMLBox für schmale Symcon-Kacheln, Smartphones, Tablets und Desktop überarbeitet.
- Flexibles Messwertraster, fluide Größen und Abstände; umbrechende Kopfzeile und Statusanzeige.
- Details unter 361 px einspaltig; lange Rohcodes und Alarme umbrechen ohne Abschneiden.
- Light & Clean, Dark & Premium, Icons und native Details erhalten; MQTT unverändert.
- Testumfang und Grenzen: `docs/RESPONSIVE-TESTS.md`.

## 1.0.0 (GitHub Release, 2026-10-30)

- GitHub-taugliche SDK-Struktur, konsistente Dokumentation, Installationsanleitung und Architekturhinweise.
- MQTT-Funktionsumfang und Kompatibilitäts-IDs aus dem zuletzt erstellten 1.0.2-Entwicklungsstand übernommen.
- Bereinigte WS-Client-Konfiguration, Statusprüfung und diagnostische Fehlerbehandlung.
- Zwei Themes, aufklappbarer Detailbereich, HTML-Diagnosemodul entfernt.
- Versionsmetadaten gemäß angefragter **1.0**-Hauptversion auf **1.0.0** gesetzt.

**Hinweis:** Dies ist eine neue GitHub-Release-Linie aus dem Entwicklungsstand 1.0.2, keine Aussage, dass die ältere 1.0.2-Neuinstallation bereits real getestet wurde.
