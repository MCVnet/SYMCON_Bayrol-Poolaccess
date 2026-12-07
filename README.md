# Bayrol PoolAccess – IP-Symcon

![Release](https://img.shields.io/badge/release-v1.2.5-167c9c) ![PHP lint](https://img.shields.io/badge/check-PHP%20syntax-2e9656)

**Direkte, lesende Cloud-Anbindung** einer BAYROL Automatic Cl-pH an IP-Symcon via MQTT over WebSocket. Keine externe MQTT-Bridge, kein Home Assistant und kein eigener MQTT-Broker erforderlich.

> Unabhängiges Community-Projekt, kein offizielles BAYROL-Produkt. **Keine Schreib- oder Dosiersteuerung.** Kommunikation mit dem BAYROL-Cloudserver erforderlich; dessen Schnittstelle ist nicht als stabile öffentliche API zugesichert.

## Installation über GitHub

Ab Version 1.0.2 wird **IP-Symcon 8.2 oder neuer** benötigt.

1. In IP-Symcon unter **Kerninstanzen → Module → Hinzufügen** die Repository-URL `https://github.com/MCVnet/SYMCON_Bayrol-Poolaccess.git` eintragen.
2. Nach dem Laden über **Instanz hinzufügen → Bayrol PoolAccess** die Instanz anlegen.
3. Im Erstellungsdialog den vorgeschlagenen **WS Client** auswählen oder von der Management-Konsole anlegen lassen.
4. Im WS Client die vom Modul geforderten Verbindungsdaten prüfen. **Aktiv** ist bei der Neuanlage vorausgewählt.

   | Feld | Erwarteter Wert |
   |---|---|
   | Aktiv | Ein |
   | URL | `wss://www.bayrol-poolaccess.de:8083` |
   | Typ | Binär (`1`) |
   | Zertifikate verifizieren | Ein |
   | Header Name | `Sec-WebSocket-Protocol` |
   | Header Wert | `mqtt` |

5. In der Bayrol-Instanz **Seriennummer** und **Gerätetoken** eintragen. **Dauerverbindung aktivieren** und gegebenenfalls **Messwerte aktiv anfordern** auswählen, dann **Übernehmen** klicken.
6. **Verbindung prüfen** und **Messwerte jetzt abrufen**. Die Variable **Visualisierung** öffnet die Visu. Die erste Messung kann vom Cloudserver abhängen.

Unten im Instanzformular steht der breitere Button **📖 GitHub-Dokumentation öffnen ↗** neben den drei Aktionsbuttons. Die Autorenangabe steht in einer eigenen Zeile darunter.

## Token und Seriennummer der eigenen Anlage

- **Seriennummer:** Typenschild des Geräts oder Bayrol-Menü **App & Webportal Verbindung**, ggf. im eigenen PoolAccess-Portal abgleichen.
- **Token:** Ein **32-stelliger Hexadezimalwert**, der als MQTT-Benutzername dient. Er ist **nicht** das Bayrol-Kontopasswort und nicht die sechsstellige Webportal-PIN.
- Falls ein Token bereits in der **eigenen, autorisierten** PoolAccess-MQTT-Integration vorliegt, kann dieser in der Symcon-Instanz verwendet werden. Bei der eigenen Anlage können unter Umständen Browser-Entwicklerwerkzeuge helfen, sofern das Portal den Token tatsächlich an den authentifizierten Browser ausliefert. Einen offiziell bestätigten, allgemeingültigen Menüpfad zur Token-Ausgabe gibt es nicht. Im Zweifel BAYROL Support kontaktieren.
- Token niemals in GitHub, Screenshots, Supporttickets oder Logs veröffentlichen. **Nicht** im Repository hinterlegen.

## Instanzkonfiguration

| Bereich | Einstellung | Standard / Zweck |
|---|---|---|
| 1. Gerätezugang | DeviceSerial | Seriennummer; daraus wird `d02/<Seriennummer>/v/#` gebildet |
| 1. Gerätezugang | DeviceToken | Geheimnis, 32 Hex-Zeichen |
| 2. Verbindung | Active | Deaktiviert bis die Zugangsdaten gesetzt sind |
| 2. Verbindung | ActiveReads | Aktiv; liest bekannte Bayrol-Werte |
| 2. Verbindung | ReadInterval | 300 Sekunden; Grenzen 60–3600 |
| 2. Verbindung | StaleAfter | 900 Sekunden; Status veralteter Messwerte |
| 3. Visu | VisualTheme | `light` = Light & Clean / `dark` = Dark & Premium |
| 3. Visu | VisualLayout | Standard oder Mini-Kachel |
| 3. Visu | ShowTileTitle | Blendet die Überschrift und ab Symcon 9.1 auch den äußeren Symcon-Kacheltitel ein oder aus. |
| 3. Visu | TileTitle | Eigener Titel für die Mini-Kachel. Leer verwendet „Bayrol PoolAccess“. |
| 4. Diagnose | ShowDiagnostics | Aus. Legt bei Bedarf 20 technische Diagnosevariablen an. |

Die Sichtbarkeit angelegter Diagnosevariablen lässt sich im Objektbaum einstellen. Beim Abschalten werden diese Variablen gelöscht. Beim erneuten Einschalten erhalten sie neue Objekt-IDs. Grundstatus, Messwerte, Zeitstempel und Visu sind unabhängig vom Diagnosemodus. Ab Version 1.0.2 bleibt die laufende MQTT-Verbindung beim Umschalten der Diagnose erhalten.

Die MQTT-Verbindung ist **MQTT 3.1.1 mit WebSocket-Subprotokoll `mqtt`**, Benutzername = Token, Passwort `*`, mit persistenter Session. Empfangsthema `d02/<Seriennummer>/v/#`, aktive Leseanfragen werden nur an bekannte `g/`-Topics gesendet.

## Sichtbare Variablen

| Kennung | Inhalt | Bayrol-Wertekennung |
|---|---|---|
| PH | pH / 10 | `4.78` |
| Redox | Redox (mV) | `4.82` |
| WaterTemperature | Temperatur °C / 10 | `4.98` |
| PHDoseRate / RedoxDoseRate | Dosierleistung in % | `4.89` / `4.90` |
| SystemStatus | Gerätestatus **Rohcode** | `1` |
| Alarms | Alarm-Rohdaten (JSON) | `10` |
| SystemMessageCode | Aktuelle Systemmeldung als Rohcode | `5.48` |
| MessageList | Aktuelle Meldungen als Klartext, eine pro Zeile | `5.45`, `5.171`, `5.48` und auswertbare Einträge aus `10` |
| FlowState | Durchfluss-Rohcode | `5.29` |
| PHEnabled / RedoxEnabled | Regelung-Rohcode | `5.42` / `5.154` |
| PHStatus / RedoxStatus | Betriebsmeldungen für pH- und Chlordosierung, z. B. „Gestoppt (pH-Fehler)“ | `5.45` / `5.171` |
| PHCanister / RedoxCanister | Kanister-Rohcode | `5.80` / `5.169` |
| Firmware | Firmware | `6.15` |
| Dashboard | HTMLBox **Visualisierung** mit aufklappbaren Details | – |

Alte Identifikatoren bleiben für bestehende Automationen und historische Daten erhalten. Ein initiales `0` ist nicht zwangsläufig ein gültiger Messwert; zur Validierung Empfangs-Flags und Zeitstempel prüfen. Rohcodes nicht ohne verlässliche Codeliste übersetzen.

Die Modulvariablen liegen direkt unter der Instanz. Beim Update werden bestehende Variablen aus den früheren Modulordnern mit ihren Objekt-IDs und Idents zur Instanz verschoben. Skripte mit einem festen Pfad über einen früheren Ordner müssen den direkten Pfad verwenden.

## Visu

In der Kachelvisualisierung die **Instanz Bayrol PoolAccess** als Kachel einfügen. Die Instanz stellt die Poolübersicht direkt bereit und aktualisiert sie bei neuen Messwerten. Die Variable **Visualisierung** behält ihre bisherige Objekt-ID für vorhandene HTMLBox-Kacheln.

Unter **3 · Visualisierung → Kachellayout** lässt sich die **Mini-Kachel** auswählen. Sie zeigt einen optionalen, frei einstellbaren Titel sowie pH, Redox und Wassertemperatur mit größerer Schrift auf bis zu 380 px Breite. Verbindungsstatus, Meldungen und Anlagendetails stehen in der Standardansicht. Bei bestehenden Instanzen bleibt zunächst das Standardlayout ausgewählt.

Die Standardansicht und die Mini-Kachel passen ihr Messwertraster an die verfügbare Breite an. Die Höhe der Kachel wird in Symcon eingestellt. [Historisches Layout-Testprotokoll zu Version 1.0.1](docs/RESPONSIVE-TESTS.md).


- Kompaktes Dashboard mit pH, Redox, Wassertemperatur und zwei Themes (Hell/Dunkel). Empfangene pH- und Redox-Statusmeldungen erscheinen direkt beim jeweiligen Messwert, in der Standardansicht.
- Die Poolübersicht zeigt bekannte Zustände im Klartext, etwa **Online** oder **Filtration ein**. Für unzugeordnete Zustände erscheint **Bedeutung unbekannt**. Die Symcon-Rohvariablen und die aufklappbaren Meldungs-Rohdaten enthalten die empfangenen Codes.
- Die Meldungsliste zeigt die aktuell vom Modul empfangenen pH-, Redox- und Systemmeldungen. Meldungs-Rohdaten bleiben aufklappbar. Die Liste enthält keinen historischen Geräteverlauf.
- Das Gerätebild wird von der BAYROL-Website geladen und kann bei fehlender Erreichbarkeit oder Änderung des Bildpfades entfallen. Bildrechte liegen beim jeweiligen Rechteinhaber.

## Häufige BAYROL-Codes

| Code | Bedeutung |
|---|---|
| `8.33` | Alles in Ordnung. Genießen Sie Ihren Pool! |
| `19.173` | Alles läuft reibungslos. |
| `17.4` | Gerät online |
| `19.96` | Filtration ein |
| `19.17` | Automatische pH- bzw. Redox-Regelung aktiviert |
| `19.257` | Kein Füllstandssensor am jeweiligen Kanister |

`8.33` ist eine Anlagenmeldung. `19.173` ist ein Statuscode. Beide können gleichzeitig eintreffen und erscheinen in der Standardansicht als Klartext unter **Meldungen**.

## Updates von vorhandenen Modulen

1. **Backup** der Symcon-Installation anlegen.
2. `git pull` / GitHub-Repository aktualisieren; anschließend Bibliothek unter **Module** aktualisieren.
3. Bestehende Bayrol MQTT-Instanz weiterverwenden. Falls Skripte, Links oder Archive auf technische Diagnosevariablen verweisen, `ShowDiagnostics` vor dem Update aktivieren und übernehmen, damit die Variablen erhalten bleiben. Bei ausgeschalteter Diagnose werden die 20 bisherigen Diagnosevariablen beim Anwenden der Modulkonfiguration gelöscht.
4. Instanz öffnen und **Übernehmen** wählen. Den vorhandenen WS Client prüfen. Bei fehlender oder abweichender Konfiguration unter **Gateway ändern** einen passenden Client auswählen oder anlegen.
5. Ab **1.2.5** werden vorhandene Modulvariablen aus den früheren Ordnern direkt unter die Instanz verschoben. Links und Archive behalten ihre Ziel-IDs. Skripte mit einem festen Ordnerpfad auf den direkten Pfad umstellen.
6. Das alte **HTML-Diagnose-Modul** ist **nicht** Bestandteil dieses Repositorys; ggf. alte Instanzen separat und kontrolliert entfernen.

## Fehlerbehebung

| Symptom | Ursache / Prüfung |
|---|---|
| WS Client fehlt oder ist leer | Unter **Gateway ändern** einen passenden WS Client auswählen oder über den Dialog anlegen. |
| WS Client nicht verbunden | URL, Typ Binär, Header und Zertifikate prüfen; Internetzugang. |
| MQTT-Anmeldung abgelehnt | Gerätetoken/Seriennummer prüfen, Token nicht in Logs kopieren. |
| SUBACK, keine Werte | Topic muss mit `/v/#` enden; danach manuell Messwerte abrufen. |
| Messwerte 0 | Empfangsflags `HasPH`, `HasRedox`, `HasTemperature` und Updatezeiten prüfen. |
| Visu-Bild fehlt | BAYROL Bildserver erreichbar? |

## Entwicklungsstand / Sicherheitsgrenzen

- PHP-Modul: `BayrolPoolAccess`, Typ 3 (Device), nativer WS Client als Parent; Module-SDK `IPSModule`.
- Verwendet öffentlich dokumentierte IP-Symcon-Struktur `library.json`, `module.json`, `module.php`, `form.json` und Datenfluss-GUIDs.
- Die MQTT-Integration ist nur **lesend**; bestehende Abfragen und Datenmodell wurden bewusst nicht grundlegend umgebaut.
- **Prüfungen für 1.2.5:** GitHub Actions prüft PHP, die JSON-Konfiguration und 19 simulierte Fälle. Dazu zählen die Migration mit unveränderten Objekt-IDs, MQTT-Wiederverbindung, Meldungen, beide Kachelansichten und das gebündelte Kachel-Update. Mit PHP und `mbstring` lassen sich die Tests lokal über `php tests/integration.php` ausführen. Die Prüfung in einer laufenden Symcon-Instanz mit BAYROL-Anlage steht aus.
- Vorlage für die MQTT-Cloud-Protokollintegration: [tdenolle/bayrol-poolaccess-mqtt](https://github.com/tdenolle/bayrol-poolaccess-mqtt).

Siehe [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md), [CHANGELOG.md](CHANGELOG.md) und [LICENSE-NOTICE.md](LICENSE-NOTICE.md).
