# Changelog

## 1.51.0 — 2026-12-29

- Neu: Schaltfläche **„Basistopic suchen“** oben im Formular (`HEISHA_FindBaseTopic`). Sie sucht in den gespeicherten Nachrichten des MQTT-Servers von Symcon nach einer HeishaMon und trägt ihr Basistopic ins Feld ein; gespeichert wird erst mit „Änderungen übernehmen“. Bei mehreren Platinen mit aktuellen Daten wird nichts eingetragen. Mit einem MQTT-Client statt MQTT-Server geht die Suche nicht.
- Neu: Statuszeile darunter: ob unter dem eingetragenen Basistopic Daten ankommen (Stand beim Öffnen des Formulars).

## 1.50.2 — 2026-12-27

- Fix (Empfang): Bei einem MQTT-Basistopic mit Unterordner (z. B. `Verbindungen/wp`) kam gar nichts an, ohne Fehlermeldung. Ursache: Der Empfangsfilter verlangte den Schrägstrich in maskierter Schreibweise (`\/`); jetzt gelten beide Schreibweisen. Gemeldet im Forum

## 1.50.1 — 2026-12-23

- Fix (Firmware aufspielen): In 1.50.0 fror die Platine beim Aufspielen ein. Ihr Webserver, MQTT und damit alle Werte fielen aus, nur eine Stromtrennung half; die alte Firmware blieb erhalten. Ursache: Das Modul schickte erst die Prüfsumme und dann die Datei. Mit dieser Reihenfolge gerät der Webserver der Firmware v4.4.1 beim Einlesen in eine Endlosschleife. Jetzt gilt die Reihenfolge der Firmware-Seite der Platine: erst die Datei, dann die Prüfsumme.
- Belegt durch einen Nachbau mit dem Original-Webserver aus v4.4.1 (alte Reihenfolge: Hänger; neue Reihenfolge: alle geprüften Paketaufteilungen laufen durch, Daten bitgleich). **Am echten Gerät noch nicht erprobt** – beim ersten Aufspielen ein USB-C-Kabel bereithalten.

## 1.50.0 — 2026-12-23

Adresse und Firmware der Platine (Dietmar am 23.12.2026 freigegeben). Anlass: Im Modul stand noch die alte IP-Adresse der Platine, der Neustart-Wächter war dadurch unbemerkt wirkungslos.

- Neu: Das Modul übernimmt die Adresse, die die Platine selbst per MQTT meldet (`<Basistopic>/ip`, nur private IPv4-Adressen). Neustart-Wächter, Regelwerk-Upload und Firmware-Update nutzen sie; eine eingetragene IP-Adresse bleibt der zweite Versuch, ein eingetragener Hostname hat Vorrang. Das Formular warnt, wenn der Eintrag von der gemeldeten Adresse abweicht.
- Neu: Bereich **„Firmware der HeishaMon-Platine“**: installierte Version, neueste Veröffentlichung von GitHub (per Schaltfläche, wahlweise einmal täglich mit Variable `FirmwareUpdate`, ab Werk aus) und Aufspielen nach Bestätigung (`HEISHA_CheckFirmware`, `HEISHA_InstallFirmware`). Aufgespielt wird nur bei sicherem Platinentyp, passender MD5- und SHA-256-Prüfsumme und passendem Dateikopf, nie eine ältere Version; danach prüft das Modul die laufende Version. Der Neustart-Wächter ruht währenddessen.

## 1.49.1 — 2026-12-08

- Fix (Raumführung nach Thermostaten): Je Raum wird nur noch die **Unterschreitung** über 24 Stunden gemittelt, Wärme über dem Ziel zählt als 0. Vorher hob ein Überschuss die Unterschreitung auf: Bei Wochenplänen mit Absenkung hätte die Nacht (Raum wärmer als der abgesenkte Sollwert) einen am Tag zu kalten Raum als zufrieden erscheinen lassen, und der Versatz wäre gesenkt statt angehoben worden. Aufgefallen vor dem ersten Einsatz.

## 1.49.0 — 2026-12-08

Raumführung nach Thermostaten (Dietmar am 08.12.2026 freigegeben). Anlass: Die Raumführung verglich den Median aller Räume mit einem Ziel. Räume, die bewusst kühler gestellt sind, zogen den Versatz bis zum Anschlag hoch, obwohl ihre Thermostate zudrehten.

- Neu: Option **„Jeden Raum an seinem Thermostat messen“** (Eigenschaft `RoomShiftThermostats`, ab Werk aus). Ziel je Raum = höchster Sollwert seiner erreichbaren Thermostate, höchstens die Ziel-Raumtemperatur (bzw. das Ziel dieses Raums aus dem Raumvorschlag); ohne Thermostat gilt das Ziel. Räume, Zuordnung und Ausblendung wie beim Raumvorschlag.
- Regel: Aus dem 24-Stunden-Mittel des Abstands je Raum zählt der Anteil der Wohnfläche (`areaM2` der Raumstruktur), der um mehr als die Toleranz unter seinem Ziel liegt: ab 15 % wird der Versatz um 1 K angehoben, bis 5 % um 1 K gesenkt, dazwischen bleibt er. Haltezeit und Höchstversatz wie bisher; nach einem Anheben wartet das nächste Senken die dreifache Haltezeit.
- Ohne gefundenes Thermostat arbeitet die Raumführung wie bisher, die Statuszeile weist darauf hin. Der Heizkurven-Vorschlag ruht, solange die Option wirkt. In Thermostate wird nichts geschrieben.
- `HEISHA_GetSchedule()['roomShift']` zusätzlich: `basis` (`mean`|`thermostats`), `shortShare`, `shortRooms`; `meanC` ist bei `thermostats` leer.

## 1.48.0 — 2026-12-05

Raumlogik und Raumvorschlag (Dietmar am 05.12.2026 freigegeben).

- Neu: Optionaler **Raumvorschlag** (Eigenschaft `RoomAdvisorEnabled`, ab Werk aus, eigenes Panel): je beheiztem Raum der Raumstruktur 24-h-Mittel der Raumtemperatur gegen ein Ziel je Raum (0 = allgemeine Ziel-Raumtemperatur der Raumführung, Toleranz von dort). Vorschläge: Thermostate höher/niedriger stellen (höchster Sollwert des letzten Tages zählt, damit ein Wochenprogramm nicht stört), Heizkörper und Ventil prüfen, Ventil/Fremdwärme; sofort gemeldet: nicht erreichbare Thermostate, schwache Batterie, verschieden gestellte Thermostate. Zwei oder mehr trotz offener Thermostate zu kalte Räume ergeben den Hinweis auf die Heizkurve. Anzeige im Formular und in der Variable `RoomAdvice`; `HEISHA_GetRoomAdvice()` (Vertrag `roomAdvice` 1.0). **Es wird nichts in Thermostate oder Wärmepumpe geschrieben.**
- Neu: Thermostate werden unter den Geräten eines Raums erkannt (Comet WiFi, Matter, Z-Wave, Zigbee2MQTT); eigene Zuordnung im Formular möglich. `thermostatInstanceIDs` und `temperatureIDs` der Raumstruktur werden genutzt, sobald sie geliefert werden.
- Änderung: Die automatisch gefundenen Raumtemperaturen (Heizungs-Automatik, Raumführung, Heizkurven-Vorschlag, Sonnenwärme-Schutz) zählen jetzt **mehrere Fühler je Raum** (Median je Raum, dann Median über die Räume). Ausgenommen sind nach den Angaben der Raumstruktur (ab Vertrag 1.4) Außenbereiche, Räume ohne Heizfläche und unbeheizte Räume; der vom Nutzer eingetragene führende Fühler hat Vorrang; Fühler in Thermostaten zählen nur, wenn ein Raum keine anderen hat. Ohne diese Angaben gelten wie bisher die Ausschlusswörter.

## 1.47.1 — 2026-11-28

- Fix: Der Heizkurven-Vorschlag beginnt seine 24-Stunden-Messreihe nach jeder Änderung neu, die die Vorlauftemperatur führt: Versatz der Raumführung, Zeitplan des Kanals Zone 1 Heizen oder die vier Punkte der Heizkurve (Fingerabdruck der drei Größen). Vorher zählte der Vorschlag eine schon umgesetzte Änderung doppelt (Befund 28.11.: Die Raumführung hob um 09:57 Uhr um 1 K an, der Vorschlag nannte noch einmal +1 K, weil die Messreihe die 20 Stunden davor enthielt). Folge: Nach einer Änderung dauert es wieder etwa 20 Stunden bis zum nächsten Vorschlag.
- Fix: Die Variable `CurveAdvice` ist beim Anlegen nicht mehr leer, sondern zeigt gleich den Zustand („Raum- und Außentemperaturen werden gesammelt“).

## 1.47.0 — 2026-11-27

Heizkurven-Vorschlag, Stufe 1 des Heizkurven-Reglers (Dietmar am 27.11.2026 freigegeben; Konzept `HeishaMon-Heizkurvenregler-Konzept.md`).

- Neu: Optionaler Heizkurven-Vorschlag (Eigenschaft `CurveAdvisorEnabled`, ab Werk aus, im Panel Zeitplan unter der Raumführung). Das Modul notiert alle 10 Minuten Raum-Mittel (dieselben Räume wie die Heizungs-Automatik, Median) und Außentemperatur, solange geheizt wird (Zeiten mit Sonnenabsenkung zählen nicht), und vergleicht nach mindestens 20 Stunden das 24-Stunden-Mittel mit der Ziel-Raumtemperatur und Toleranz der Raumführung. Abweichung außerhalb der Toleranz ergibt einen Vorschlag: Kalt-Punkt und Mild-Punkt der Heizkurve von Zone 1, verteilt nach der mittleren Außentemperatur (an kalten Tagen vor allem der Kalt-Punkt), oder gleichwertig die Verschiebung „Normal“ im Zeitplan. Annahme 2,5 K Vorlauf je 1 K Raumtemperatur (grobe Schätzung), höchstens 4 K je Vorschlag, Vorlauf 20–55 °C.
- Neu: Der Vorschlag erscheint im Formular und in der Variable `CurveAdvice` („Heizkurven-Vorschlag“); `HEISHA_GetCurveAdvice()` liefert ihn rein lesend (`ready`, `roomMeanC`, `targetC`, `errorK`, `outsideMeanC`, `deltaK`, `curve`, `suggested`, `shiftK`, `reason`).
- Wichtig: Das Modul schreibt die Kurve **nie**. Die Schreibgrenze des Speichers der Wärmepumpe ist unbekannt (HeishaMon-README „EEPROM warning“); später folgt gegebenenfalls ein Schreibpfad mit höchstens einer Änderung je Kurvenpunkt und Tag, nur auf ausdrücklichen Wunsch. Zone 2 und Direktbetrieb werden nicht ausgewertet.

## 1.46.0 — 2026-11-25

Schnittstelle für den Verschattungs-Assistenten: Die Sonnenwärme-Nutzung wird mit einer Schaltvariable geschaltet (Dietmar am 25.11.2026 freigegeben).

- Änderung: Die Sonnenwärme-Nutzung (1.45.0) wird nicht mehr mit dem Häkchen im Formular, sondern mit der Variable `RoomShift_SolarAssist` („Sonnenwärme der Verschattung nutzen“, Schalter mit Aktion, neben dem Zeitplan) geschaltet. Der Zustand liegt in einem Attribut, nie in einer Eigenschaft, die ein anderes Modul setzen müsste (Store-Review: Eigenschaften gehören dem Nutzer). Ein in 1.45.0 gesetztes Häkchen wird einmal übernommen; die Eigenschaft `RoomShiftSolarEnabled` bleibt nur dafür registriert.
- Neu: `HEISHA_GetSolarAssist()` (rein lesend): `available` (Zeitplan eingeschaltet), `enabled`, `active`, `offsetK`, `inertia` (`auto`|`short`|`long`), `thresholdW`, `switchIdent`, `switchID`, `reason`. Die Verschattung schaltet nach dem Klick des Nutzers mit `RequestAction` auf die Variable.
- Änderung: Die Sonnenwärme braucht nur den eingeschalteten Zeitplan, nicht mehr die Raumführung; Einschalten prüft sofort.

## 1.45.0 — 2026-11-25

Sonnenwärme der Verschattung als Eingangsgröße der Raumführung (Vertrag `shading` 1.1, Verschattung 0.11, Dietmar am 25.11.2026 freigegeben).

- Neu: Optionale Absenkung der Verschiebung der Heiz-Kanäle um 1 bis 2 K, solange die Sonne das Haus kräftig heizt (Eigenschaft `RoomShiftSolarEnabled`, ab Werk aus). Das Modul liest `VSCH_GetState` einmal pro Minute und schreibt nie in die Verschattung; die Absenkung setzt der Zeitplan um (Kontrolle, Flatter-Schutz).
- Neu: Schnelle Heizung (Heizkörper) nutzt den Momentwert `gainNowW` mit Schwelle (Standard 1500 W) und Hysterese (zurück unter 60 %); träge Heizung (Fußboden) nutzt die Erwartung `gainNextHoursWh` (Mittel der nächsten 1–6 h, Standard 3) und nur bei `basis: "forecast"`. „Automatisch“ folgt der Einstellung `heating` der Verschattung.
- Neu: Schutz gegen Takten und Auskühlen: höchstens eine Änderung je halbe Stunde, nie absenken bei Räumen unter dem Zielband der Raumführung; bei fehlender, veralteter (über 30 min) oder nicht auf Heizen stehender Verschattung und bei stehender Heizung gilt der Plan sofort unverändert.
- Neu: `HEISHA_GetSchedule` meldet `roomShift.solar` (additiv); Statuszeile im Formular.

## 1.44.0 — 2026-11-24

Unterstützung der HeishaMon-Firmware 4.3/4.4 (Dietmars Platine, v4.4.1, am 24.11.2026 geprüft).

- Neu: Datenpunkte der Firmware 4.4 (TOP144–TOP198) in der Datenpunkt-Liste. Neu angelegt werden standardmäßig nur zehn: tatsächlicher Flüster- und Powerful-Modus (`Quiet_Mode_Actual_State`, `Powerful_Mode_Actual_State`), Aktivität von Zone 1 und 2 (`Z1_Active`, `Z2_Active`), Heizwasser-Ziel inklusive Pufferdifferenz (`Heat_Request_Temp_With_Buffer`), Nennleistung und Typ (`Heat_Pump_Capacity`, `Heat_Pump_Type`), Abtausignal (`Defrost_Signal`) sowie die Höchstzeiten `Room_Operation_Max_Time` und `DHW_Heatup_Max_Time`. Die übrigen 45 (Rückmeldungen der Installateurmenüs, SG-Ready-Werte, Fühlerabgleiche, Bivalenz u. a.) sind in der Liste ab Werk abgewählt: ein Firmware-Update soll nicht Dutzende Variablen erzeugen. Neues Datenpunkt-Merkmal `default => false` in `HeishaMonTopics`
- Neu: Befehle für neu angelegte Variablen: `SetQuietModeSchedule` (Flüsterzeitplan der Platine), `SetSterilizationTemp` (55–75 °C), `SetSterilizationMaxTime` (5–60 min), `SetHeatToCoolTemp`/`SetCoolToHeatTemp`, `SetRoomOperationMaxTime`, `SetDHWHeatupMaxTime`. Bestehende Variablen behalten ihre Darstellung (Regel 28)
- Neu: Zustand der Relais der großen Platine wird von der Platine zurückgelesen (`gpio/relay/one|two/state`, retained, Firmware 4.3+). Vorher zeigte die Variable nur den zuletzt gesendeten Befehl; schaltet eine Platinen-Regel oder ein Modbus-Client ein Relais, blieb sie falsch
- Neu: optional der Zustand der fünf Zusatz-GPIOs (`GpioExtra1`–`GpioExtra5`, nur Anzeige, im Panel „Extra-Befehle“, ab Werk aus)
- Neu: Schaltfläche und Funktion `HEISHA_ResetFault()` (Befehl `SetReset`, wie die Taste „Reset“ an der Fernbedienung), nur mit aktivierten Extra-Befehlen
- Änderung: Der Zeitplan nennt beim Zustand „von Hand geändert“ jetzt die naheliegende Ursache, wenn Regeln auf der Platine laufen (Befund 24.11.: eine Taktschutz-Regel setzt die Verschiebung nach jedem Verdichterstopp für 45 Minuten auf −5 K und stellt sie danach zurück; der Zeitplan kehrt dann von selbst auf „ok“ zurück)
- Änderung: Typ-Spalte im Objektbaum lesbar („NRG-Stack HeishaMon“, SUITE.md „Typ-Spalte“); `name` in `module.json` bleibt unverändert
- Neu: Hinweis im Formular, wenn bei Firmware ab 4.4.0 die Topic-Gruppe „Installer settings“ ausgeschaltet ist (zwölf Installateur-Variablen seit über zwei Stunden unverändert, Außentemperatur dagegen frisch), mit Schaltfläche zur Firmware-Seite `https://github.com/heishamon/HeishaMon/releases/latest`. Dieselbe Adresse steht im Doku-Panel, im README (Voraussetzungen) und in der Store-Beschreibung
- Doku: Anleitung `EIGENES_WAERMEPUMPEN_MODUL.md`/`.en.md`: WPEEBUSHub ist seit 0.6.0 Store-Beta
- Hinweis zur Platine: Ab Firmware 4.4.0 ist die Topic-Gruppe „Installer settings“ ab Werk aus (Einstellungen > Topic groups). Zwölf unserer Variablen (u. a. `Max_Pump_Duty`, `Anti_Freeze_Mode`, `Buffer_Installed`) bleiben dann auf dem letzten Wert stehen, bis die Gruppe eingeschaltet wird

## 1.43.1 — 2026-11-20

- Neu (Fremdanbindung, Dietmar 20.11.2026; `heatpump`-Vertrag 1.19, mit EMS und WPHub abgestimmt): `HEISHA_GetFunctions()` meldet zusätzlich `contractType` ('heatpump'), `failsafeSec` (Höchstdauer in Sekunden, nach der das Modul einen selbst gestarteten Zusatzlauf beendet; nur mit Freigabe größer als 0, sonst 0), `failsafeMode` ('maxDuration': ein Ein-Wunsch, das Modul beendet selbst, der Konsument schreibt NICHT nach; kein Totmann) und `lastSeenAt` (Unix-Zeit der letzten Nachricht der Anlage, aus dem jüngsten Aktualisierungszeitpunkt der Datenpunkte, die die Platine in jedem Zyklus sendet; bleibt bei einem Ausfall stehen, 0 = nie). `contractVersion` '1.19'. Der Unterschied `deadman`/`maxDuration` stammt aus diesem Vorhaben und ist in der SUITE-Regel 5a „Fremdanbindung“ festgehalten
- Neu: Anleitung `EIGENES_WAERMEPUMPEN_MODUL.md` + `.en.md` in der Repo-Wurzel (nicht in `docs/`: die Store-Prüfung behandelt jeden Ordner ohne module.json als Modul-Kandidaten, SUITE.md 5g): was ein Wärmepumpen-Modul für den NRG-Stack liefern muss (Pflicht- und Optionalfelder, Frische, Energie nie aus Tageswerten, Steuern nur mit Freigabe, Rückfall, Minimalbeispiel, Prüfliste), Vorbild ChargerHub `EIGENES_WALLBOX_MODUL.md`
- Korrektur: Das Feld `date` in `library.json` stand auf 0, der Store zeigte deshalb kein Veröffentlichungsdatum. Es trägt jetzt die Unixzeit des Releases; `build` zählt wie bei den anderen Modulen die Commits, die `library.json` ändern (87)

## 1.43.0 — 2026-11-15

- Neu: **Raumführung der Verschiebung** (optional, ab Werk aus; Wunsch Dietmar 15.11.2026: eine Automatik, die die Heizkurve der Wärmepumpe an die Räume anpasst; erste Stufe ist die Verschiebung, die Kurve selbst folgt erst nach Auswertung). Ein langsamer Regler legt einen **Versatz** auf den geplanten Wert der Heiz-Kanäle (Zone 1 und Zone 2) des Zeitplans: Liegt die Raumtemperatur im 24-Stunden-Mittel über dem Zielband (Ziel Standard 22,0 °C, Toleranz 0,5 K), wird der Versatz um 1 K gesenkt, liegt sie darunter, um 1 K angehoben; höchstens einmal je Haltezeit (Standard 24 Stunden, 6–72) und höchstens ±3 K (1–5 einstellbar). Der wirksame Sollwert bleibt im Bereich −5 bis +5 K. Das Modul schreibt nicht selbst in die Anlage: Der Zeitplan ist weiter der einzige Schreiber der Verschiebung und setzt „geplanter Wert + Versatz“ mit Kontrolle, Wiederholung und Flatter-Schutz um; es kommen höchstens ein bis zwei zusätzliche Änderungen am Tag bei der Anlage an. Datenbasis: Alle 10 Minuten wird die Raumtemperatur der Heizungs-Automatik-Räume (eigene Auswahl oder automatisch über die Raumstruktur, Median) notiert, nur während des Heizbetriebs (mit Heizungs-Automatik gilt deren Zustand „Heizen“, sonst eine Heiz-Betriebsart); entschieden wird erst nach mindestens 20 Stunden Daten, nach jeder Änderung beginnt die Messreihe neu, eine Lücke über 3 Stunden verwirft sie. Ohne eingeschalteten Heiz-Kanal im Zeitplan entscheidet die Raumführung nichts. Neu: Eigenschaften `RoomShiftEnabled`, `RoomShiftTargetC`, `RoomShiftBandK`, `RoomShiftHoldHours`, `RoomShiftMaxOffset`, Variable `RoomShift_Offset` (nur mit Freigabe), Attribute `RoomShift…`, Statuszeile im Bereich „Zeitplan“; `HEISHA_GetSchedule()` liefert additiv `roomShift` (`enabled`, `offset`, `targetC`, `bandK`, `meanC`, `changedAt`, `reason`) und `plannedNow` enthält den Versatz. Hinweis: Wie bei jeder Änderung der Verschiebung ist nicht dokumentiert, ob die Anlage den Wert im EEPROM ablegt; deshalb die lange Haltezeit

## 1.42.0 — 2026-11-15

- Neu: **Tageswerte nach Heizen, Warmwasser und Bereitschaft aufgeschlüsselt** (Wunsch Dietmar 15.11.2026: zu sehen, wohin die Energie geht und wie gut jede Betriebsart arbeitet; bisher gab es nur die Summe `COP_Today`). Nur mit Energiezähler (wie die Arbeitszahl heute). Neue Variablen: `Space_Heat_Today` / `DHW_Heat_Today` (Wärmemenge Heizen bzw. Warmwasser, aus den Erzeugungswerten der Anlage getrennt integriert), `Space_Power_Today` / `DHW_Power_Today` / `Standby_Power_Today` (Stromverbrauch, aus dem Zuwachs des Energiezählers je 60-s-Takt zugeordnet), `COP_Space_Today` / `COP_DHW_Today` (Arbeitszahl Heizen bzw. Warmwasser, ab 0,05 kWh Verbrauch). Zuordnung des Stroms: Verdichter läuft (Frequenz > 0 oder Erzeugung > 0) und 3-Wege-Ventil auf Warmwasser = Warmwasser; Verdichter läuft sonst = Heizen (Kühlen zählt dazu); Verdichter steht = Bereitschaft (Steuerung, Pumpen, Kurbelwannenheizung). Die Zuordnung gilt für das ganze Minutenintervall und ist an den Umschaltpunkten ungenau, im Tagesmittel aber belastbar; ein Zuwachs über 5 kWh auf einmal (Zählerwechsel, Lücke) wird nicht zugeordnet. Die Werte stehen in der Linkgruppe „Leistung & COP“ und in der Monitoring-Archivierung (nur wenn der Nutzer sie eingeschaltet hat; die bestehende Einmal-Aktivierung greift bei den neuen Variablen beim nächsten Übernehmen). `COP_Today` und alle bisherigen Werte bleiben unverändert

## 1.41.1 — 2026-11-10

- Fehlerbehebung (Rückmeldung EMS 0.99.0 vor `main`): Das EMS schreibt `true` auf `Optional_Run` nur EINMAL beim Wunschwechsel und danach nie wieder (Semantik 1.18). Lehnte HeishaMon die Anfrage ab, weil eine Bedingung nicht erfüllt war (zum Beispiel Warmwasser erst 2 K unter dem Sollwert), startete deshalb nie ein Lauf. Jetzt bleibt der Ein-Wunsch im Modul gespeichert (Attribut `EmsRunWish`, Eigenschaft `EmsRunWishMinutes`, Standard 120 Minuten, einstellbar 15–720) und der Minuten-Timer versucht den Start, bis die Bedingungen erfüllt sind, innerhalb von Mindestabstand und Tagesgrenze. Ein Start verbraucht den Wunsch (ein Wunsch = höchstens ein Lauf); `false`, Ablauf der Zeit, ein ohnehin laufendes Warmwasser (zum Beispiel von Hand gestartet) und das Zurücknehmen der Freigabe löschen ihn. Die Statuszeile zeigt „Anfrage des EMS gespeichert seit …, verfällt um …, wartet auf …“, das Protokoll nennt den ersten Ablehnungsgrund und jede Änderung davon. `managedBy`: HeishaMon liefert das Feld nicht (leer), das EMS schaltet laut Muster auch leere Einträge, es ist nichts zu ändern

## 1.41.0 — 2026-11-10

- Neu: **Warmwasser-Zusatzlauf für das EMS** (WP-Steuermuster, `heatpump`-Vertrag 1.18, Dietmar 09.11.2026; Konzept mit EMS abgestimmt, `docs`: HeishaMon-Vorschlag-WP-Steuermuster). Das EMS darf bei PV-Überschuss einen Warmwasser-Lauf anfordern. Der Hebel ist der Bedienbefehl `SetForceDHW` (entspricht der Warmwasser-Taste); Sollwerte, Heizkurven und Verschiebung werden dafür nie angefasst, weil nicht dokumentiert ist, ob die Anlage sie im EEPROM ablegt. **Ab Werk aus:** Das neue Fachpanel „EMS-Warmwasser-Zusatzlauf“ (Schalter `EmsRunEnabled`) legt erst dann die schaltbare Variable `Optional_Run` („Warmwasser-Zusatzlauf (EMS)“) an. Schreiben `true` = Ein-Wunsch: Das Modul startet nur, wenn die Betriebsart Warmwasser enthält (3, 4, 5, 6, 8), keine Abtauung, kein Legionellenschutz und kein erzwungener Heizstab aktiv sind, das Warmwasser mindestens 3 K unter dem Sollwert liegt (einstellbar), mindestens 60 Minuten seit dem letzten Start vergangen sind und höchstens 4 Starts in 24 Stunden anstehen (beides einstellbar); sonst wird nichts gesendet und der Grund steht in Statuszeile und Protokoll. Der Befehl wird nach ca. 45 s über `Force_DHW_State` kontrolliert und bis zu dreimal wiederholt. Schreiben `false` bricht nur einen vom Modul gestarteten Lauf ab, ein von Hand gestarteter bleibt unberührt; ein eigener Lauf wird nach 2 Stunden (einstellbar) abgebrochen. Der gelesene Wert von `Optional_Run` ist der Ist-Zustand der Anlage (`Force_DHW_State`), nicht der Wunsch. `HEISHA_GetFunctions()` liefert `optionalRunID` (die Variable, sonst 0) und `controllable` (nur mit Freigabe); `optionalRunPowerID`, `optionalRunPowerMaxID`, `powerLimitID` und `powerLimitActiveID` sind 0 (die Anlage kennt keine Leistungsgrenze); `contractVersion` '1.18'. Neu: Timer `EmsRunTick`, Eigenschaften `EmsRunEnabled`, `EmsRunMinGapMinutes`, `EmsRunMaxPerDay`, `EmsRunMaxMinutes`, `EmsRunMinDeltaK`, Attribute `EmsRun…`. Offen und noch nicht an der Anlage beobachtet: ob `Force_DHW_State` bei erreichter Solltemperatur von selbst auf 0 fällt (das Modul erkennt das Ende ohnehin am Zustand und bricht nach der Höchstdauer ab)

## 1.40.1 — 2026-11-09

- Fehlerbehebung (Store-Checkliste 28, Review Messwertrechner; Symcon-Reviewregel „Eigenschaften des Benutzers dürfen initial vorbelegt, danach aber nicht ohne Bestätigung verändert werden“): Das Modul schrieb beim Übernehmen die Darstellung bestehender Variablen zurück, sobald sie von der Standarddarstellung abwich. Wer in der Konsole Nachkommastellen, Einheit, Symbol, Farben oder Beschriftungen änderte, verlor das beim nächsten Übernehmen. Jetzt bekommt nur eine NEUE Variable die Standarddarstellung; bestehende Variablen bleiben bei Darstellung, Namen und Position unangetastet. Die einzige Ausnahme ist eine einmalige Reparatur ungültiger Altstände (neues Attribut `PresentationSchema`, Stand 2): keine Darstellung, Wertanzeige auf einer Variable mit Aktion, Aufzählung auf einer Variable ohne Aktion, OPTIONS-Schlüssel, die nicht zur Darstellung gehören (`Color` in der Wertanzeige, `ColorActive`/`ColorValue` in der Aufzählung, `Icon`), Wertanzeige mit OPTIONS bei Integer/Float (statt Intervalle) und Schieberegler mit Grenzen vom falschen Typ. Auch dabei bleiben Name und Position der Variable. Danach schreibt das Modul nie wieder in die Darstellung bestehender Variablen. Gilt für alle Datenpunkte, die berechneten Variablen, die Diagnose-Variablen, 1-Wire, SmartGrid-Modus, Relais, Heizungs-Automatik und Zeitplan
- Änderung (Store-Checkliste 25, Review WPModbusHub 0.8.0: „Das Formular zu übersetzen ist nicht erforderlich, das macht die Konsole selbst“): Die festen Formulartexte (Zweck-Panel, Neu-Panel, Forum-Hinweis, „Über dieses Modul“, Formular: Aufbau, Prüftext der Energiespar-Prüfung) übersetzt das Modul nicht mehr selbst; sie stehen englisch im Code und deutsch in `locale.json`, die Konsole übersetzt. Selbst übersetzt werden weiter Texte mit eingesetzten Werten (Überschrift mit Version, Statuszeilen, Hinweise mit Zahlen), Variablennamen, Meldungen und die Panelnamen in der Liste „Formular: Aufbau“. Neuer Prüfstand: im erzeugten Formular darf keine feste Beschriftung schon übersetzt sein
- Zweisprachigkeit Deutsch/Englisch (SUITE.md Konventionen Punkt 9): Neu ist die englische README (`README.en.md`). Die englischen Quelltexte wurden durchgesehen, die Verdampfer-Austrittstemperatur heißt jetzt „Evaporator outlet temperature“ (vorher „Eva outlet temperature“, die deutsche Bezeichnung bleibt; die alte englische Standardbezeichnung wird von „Variablennamen aktualisieren“ mit umbenannt). „IP-Symcon“ heißt in allen Texten jetzt „Symcon“ (Symcon-Empfehlung für Bestandsmodule), auch in README und Formular

## 1.40.0 — 2026-10-30

- Neu: **Formular: Aufbau** (SUITE.md „Einheitliche Formular-Optik“ Punkt 3a, Auftrag Dietmar 29.10.2026, Referenz Batteriewächter). Das neue Panel „🪟 Formular: Aufbau“ steht nach den Fachpanels und vor dem Forum-Hinweis, eingeklappt. Je Fachpanel (1-Wire, Linkstruktur, Externer Energiezähler, Heizungs-Automatik, Zeitplan, Energiespar-Prüfung, Energiespar-Regelsätze, Neustart-Wächter, Archivierung, Zusatzbefehle) wählt der Nutzer „Aufgeklappt“, „Zugeklappt“ oder „🙈 Ausgeblendet“ und eine Position 1–99; kein Haken heißt Standard, bei Widerspruch gilt ausgeblendet vor zugeklappt vor aufgeklappt, bei gleicher Position die Standardreihenfolge. Ausgeblendet heißt `visible: false`, nie weglassen: Die Felder bleiben im Formular, ihre Werte bleiben beim Übernehmen erhalten und die Bereiche arbeiten weiter; die Überschrift zeigt die Zahl der ausgeblendeten Bereiche. Gespeichert wird in der neuen Eigenschaft `FormLayout` (Liste `{Key, Panel, Opened, Closed, Hidden, Pos}`, stabiler unsichtbarer `Key` je Panel, unbekannte oder neue Schlüssel fallen auf Standard zurück). Die neue öffentliche Funktion `HEISHA_ResetFormLayout()` setzt die Liste im offenen Formular auf den Standard zurück (keine Selbstpersistenz, Speichern erst über „Übernehmen“). Fest bleiben die Panels oben (Zweck, Neu, Dokumentation) und unten (Forum, Über dieses Modul), die Verbindungsfelder und die Datenpunkt-Liste. Ohne eine Auswahl ändert sich nichts. Technisch bekommen die zehn Fachpanels in `form.json` stabile Namen (`OneWirePanel`, `LinkTreePanel`, `MeterPanel`, `HeatAutoPanel`, `SchedulePanel`, `EnergyCheckPanel`, `RulesetsPanel`, `WatchdogPanel`, `ArchivePanel`, `ExtraCommandsPanel`), und `GetConfigurationForm()` ordnet sie nach der Einstellung
- Fehlerbehebung: 19 Einträge im „Neu in Version“-Panel der Versionen 1.34.0 bis 1.39.6 hatten keine deutsche Übersetzung und erschienen in deutschen Formularen auf Englisch (Sprachregel). Sie sind jetzt in `locale.json` übersetzt

## 1.39.6 — 2026-10-26

- Fehlerbehebung (Korrektur des Verbund-Befunds, SUITE.md Stolperstein 9, Nachtrag 26.10.2026, bei RoboHub live auf Symcon 9.0 geprüft): Die OPTIONS der Wertanzeige (`VARIABLE_PRESENTATION_VALUE_PRESENTATION`) wirken nur bei Boolean und String. Bei Integer und Float speichert Symcon sie, ignoriert sie aber still, und Konsole und `GetValueFormatted` zeigen die nackte Zahl. Das traf die zwölf in 1.39.5 umgestellten ganzzahligen Nur-Anzeige-Variablen (`Operating_Mode_Norm`, `HeatAuto_State` und die zehn nur lesbaren Aufzählungs-Topics): sie zeigten seit 1.39.5 „2“ statt „Kühlen“. Sie nutzen jetzt `INTERVALS_ACTIVE` mit `INTERVALS`, je Wert ein Intervall (`IntervalMinValue` = `IntervalMaxValue`) mit `ConstantActive` und der Klartext-Konstanten; die Texte sind dieselben wie vor 1.39.5. Eine Aufzählung ohne Variablenaktion bleibt verboten. Bestehende Variablen werden beim Übernehmen der Instanz umgestellt (Stand 1.39.5 getestet). Neuer Prüfstand: keine Wertanzeige mit OPTIONS bei Integer oder Float

## 1.39.5 — 2026-10-25

- Fehlerbehebung (Verbund-Befund, SUITE.md Stolperstein 9, Nachtrag 25.10.2026, bei RoboHub unter Symcon 9.0 gefunden): `VARIABLE_PRESENTATION_ENUMERATION` ist nur für Variablen mit Variablenaktion zulässig. Ohne `EnableAction` lässt sich die Variable in der Konsole nicht mehr speichern („nicht mit der Konfiguration der Variablen kompatibel") und das Archiv nicht einschalten. Betroffen waren die zwölf nur lesbaren Variablen: `Operating_Mode_Norm`, `HeatAuto_State` und die zehn nur lesbaren Aufzählungs-Topics (zum Beispiel `Heating_Mode`, `Cooling_Mode`, `ThreeWay_Valve_State`, `Liquid_Type`, `Z1_Mixing_Valve`). Sie sind jetzt `VARIABLE_PRESENTATION_VALUE_PRESENTATION` mit OPTIONS (`Value`, `Caption`, `IconActive`, `IconValue`, `ColorActive`, `ColorValue`); die Klartexte bleiben gleich. Bestehende Variablen werden beim Übernehmen der Instanz umgestellt. Aufzählungen bleiben bei den Variablen mit Aktion (zum Beispiel Betriebsart, SmartGrid-Modus). Neuer Prüfstand: jede Aufzählung gehört zu einer Variable mit Aktion

## 1.39.4 — 2026-10-23

- Fehlerbehebung (Befund aus Tessies Symcon-Review, über EMS gemeldet, SUITE.md Store-Review-Punkt 18): Bei `VARIABLE_PRESENTATION_SLIDER` müssen `MIN`, `MAX` und `STEP_SIZE` zum Typ der Variable passen. `main/DHW_Target_Temp` ist ein Float, trug aber ganzzahlige Grenzen (40 / 75 / 1), was beim Anlegen „Der Parameter MAX hat einen falschen Typ" ergeben kann. `buildPresentation()` wandelt die Grenzen jetzt nach `kind` um (`float` → Float, sonst Integer); die Themen-Tabelle bleibt unverändert. Neuer Prüfstand: für jede Schieberegler-Variable wird der Typ der Grenzen gegen den Variablentyp geprüft

## 1.39.3 — 2026-10-20

- `GetSchedule()` und `GetHeatingAutomation()` liefern zusätzlich `lastErrorAt` (Unix-Zeit der letzten abgelehnten Änderung, 0 = keine) neben `lastError` (Hinweis EMS, 20.10.2026: Dietmars Zeitplan stand im Dashboard-Editor wegen eines abgelehnten Speicherversuchs mit ungültigen Abschnitten auf einem Fehler, ohne dass erkennbar war, wie alt er ist). Ein Fehlversuch ist damit kein Dauerzustand: Zeitpunkt und Text gehören zusammen, und die nächste gültige Änderung löscht beides. Geändert wird bei einer Ablehnung weiterhin nichts. Zusätzlich mit Tests abgesichert, dass `SetSchedule` eine reine Teilnutzlast (nur `channels.z1Heat.enabled`, auch zusammen mit `revision` und dem Plan-Schalter `enabled`) sauber annimmt und die vorhandenen Abschnitte erhält

## 1.39.2 — 2026-10-19

- Zeitplan, Nachvollziehbarkeit (Befund an Dietmars Anlage, 19.10.2026: der Flüster-Kanal stand um 07:43 auf „von Hand geändert", obwohl der Plan um 07:00 auf Aus schalten sollte - die Anlage hatte Aus übernommen, und gegen 07:16 hat etwas die Stufe 3 erneut gesetzt; der Plan hielt sich korrekt an „Nutzer vor Plan", ließ aber nicht erkennen, seit wann und durch wen): Je Kanal liefert `GetSchedule()` jetzt `stateSince` (Unix-Zeit, seit wann der aktuelle Status gilt), und beim Wechsel auf `manual` oder `fault` schreibt das Modul eine Zeile ins Protokoll (`Time schedule: channel quiet is now "manual" (planned 0, heat pump reports 3)`). So lässt sich beim nächsten Mal sagen, wann der Wert überschrieben wurde
- Zeitplan, neue Aktion `applyNow`: `HEISHA_SetSchedule($id, '{"applyNow": true}')` beendet Handänderungen und Störungen sofort und wendet den Sollwert für jetzt neu an (setzt die Laufzeitzustände zurück, der Plan selbst und `revision` bleiben unverändert) - für eine Schaltfläche „Plan jetzt wieder anwenden" im WP-Monitor
- Zeitplan, Fehlerbehebung: War der Istwert beim Senden noch unbekannt (z. B. `Quiet_Mode_Level` -1), galt der Befehl bisher als erledigt; ein später bekannter, abweichender Wert wurde dann als Handänderung gewertet, obwohl der Befehl nie angekommen sein konnte. Jetzt bleibt der Kanal `pending`, und der Befehl wird erneut gesendet, sobald der Istwert bekannt und abweichend ist

## 1.39.1 — 2026-10-19

- Live-Fund beim Einspielen eines Updates (System-Log 18.10.2026, 22:42): Während die Instanz neu lädt, ist das Modulobjekt kurz nicht an den Kernel gebunden ("InstanceInterface is not available"). `Translate()` liefert dann `false`, und `maintainStatsVariable(string $caption)` brach beim Empfang einer `stats`-Nachricht mit einem `TypeError` ab - ein Fehler im Protokoll, die Nachricht ging verloren. `ReceiveData()` prüft das jetzt gleich am Anfang und verwirft Nachrichten in diesem Fenster still (die Platine veröffentlicht regelmäßig neu); danach läuft alles normal weiter. Gleiche Klasse wie die bekannten Reload-Fenster-Fälle bei `ReadProperty…` (CLAUDE.md), hier über `Translate()`

## 1.39.0 — 2026-10-18

- Neu: **Wochen-Zeitplan** für ECO / Normal / Komfort (Verschiebung der Heiz- und Kühlanforderung −5 / 0 / +5 K, Zone 1 und 2, Heizen und Kühlen) und die Stufe des Flüsterbetriebs (0…3), optional und ab Werk aus (Panel "Zeitplan für ECO / Komfort und Flüsterbetrieb", Schalter `Sched_Active`, Status `Sched_Status`). Anlass: Dietmars Wunsch nach einem grafischen Zeitplan; die Wärmepumpe selbst kann keinen solchen Plan aufnehmen (HeishaMon schreibt nur Werte, die eigenen Zeitprogramme der Anlage lassen sich nicht setzen), also führt das Modul ihn aus. Der Plan besteht je Kanal (`z1Heat`, `z1Cool`, `z2Heat`, `z2Cool`, `quiet`) aus Abschnitten (ISO-Wochentag 1…7, Beginn/Ende in Minuten, 15er-Raster, Wert) und einem Vorgabewert für die Lücken; Zeiten sind die lokale Zeit des Symcon-Servers. Jede Minute wird der Sollwert bestimmt; ein Befehl geht nur raus, wenn sich der Sollwert gegenüber dem letzten ändert (Schonung der Anlage), danach wird er nach ca. 45 s über den gemeldeten Wert kontrolliert und höchstens dreimal wiederholt (dann Zustand `fault` bis zur nächsten Schaltzeit, kein Dauerfeuer). Ändert jemand den Wert von Hand, bleibt das bis zur nächsten Schaltzeit stehen (`manual`, Rangfolge Nutzer > Plan). Ein Kanal nimmt nur teil, wenn er im Plan eingeschaltet ist - so schreibt nie ein zweiter Regler denselben Wert; Verschiebe-Kanäle sind nur verfügbar, solange die Anlage eine Verschiebung meldet (nicht im Direktmodus) und die Zone aktiv ist. Einschalten wendet den Sollwert für jetzt sofort an, Ausschalten lässt die Anlage unverändert. Anwendung nur der Befehle `SetZ1/Z2Heat/CoolRequestTemperature` und `SetQuietMode`; das Taktschutz-Regelwerk der Platine kann die Verschiebung überschreiben (`boardRulesActive`), und die anlageneigene Flüster-Zeitschaltung kann kollidieren (`unitQuietScheduleActive`)
- Zeitplan, Sommerzeit: Die Abschnitte sind Wanduhr-Zeit. Wird die Uhr im Herbst zurückgestellt (die Stunde 02-03 kommt zweimal), hält das Modul den Sollwert, bis die Wanduhr die zuletzt erreichte Zeit wieder erreicht - ein Schaltpunkt in dieser Stunde löst nicht zweimal aus. Fällt im Frühjahr die Stunde 02-03 aus, ergibt sich der Sollwert für die neue Uhrzeit von selbst, die übersprungene Schaltzeit ist damit nachgeholt. Beides mit Zeitstempeln der echten Umstellungstage (29.03. und 25.10.2026, Europe/Berlin) getestet
- Zeitplan, Flatter-Schutz: ein NEUER Wert wird frühestens 5 Minuten nach dem letzten neuen Wert desselben Kanals gesendet (Schonung der Anlage bei schnellen Änderungen, z. B. beim Bearbeiten des Plans); Wiederholungen eines noch unbestätigten Werts laufen davon unabhängig im 30-Sekunden-Abstand, höchstens dreimal
- Zeitplan, Rangfolge: Nutzer > Plan. Heizungs-Automatik und Zeitplan schreiben nie dieselbe Stellgröße (die Automatik sendet nur `SetOperationMode`, der Zeitplan nur Verschiebung und Flüsterstufe), sie laufen unabhängig; eine Preis-Sperre ändert den Zeitplanstatus nicht. Ausschalten des Zeitplans oder eines Kanals lässt den zuletzt gesetzten Wert in der Anlage stehen
- Zeitplan, Fehlerpfade: `errors[].field` zeigt den Pfad mit dem Index aus der Eingabe, z. B. `channels.z1Heat.segments[3].to` (Beginn/Ende/Wert/Tag je Feld, Überlappung am später beginnenden Abschnitt); höchstens 8 Abschnitte je Kanal und Wochentag (`maxSegmentsPerDay` im Get). Je Kanal liefert Get außerdem `reason` (deutscher Erklärtext zum `state`: `ok`, `pending`, `manual`, `fault`, `unavailable`, `off`). `HEISHA_GetFunctions()` meldet `contractVersion` 1.16
- Neu: Funktionspaar `HEISHA_GetSchedule()` / `HEISHA_SetSchedule()` (heatpump-Vertrag 1.16) für den grafischen Wochen-Editor im NRGDashboard-WP-Monitor: Get liefert je Kanal Verfügbarkeit, Grenzen, Voreinstellungen/Beschriftungen, Plan, Sollwert und Istwert jetzt, nächste Schaltzeit und Status sowie `revision`, `lastError`; Set ist ein Teil-Update je Kanal (`segments` ersetzt die ganze Liste des Kanals) mit optimistischer Sperre über `revision`, Rückgabe `ok`, `errors` (je Feld), `schedule`, `revision`; bei jedem Fehler wird nichts geändert. Die Logik der Prüfung liegt als reine Klasse in `libs/Schedule.php`

## 1.38.0 — 2026-10-18

- `HEISHA_GetHeatingCurve()`: In `zones.zX.shift.heat|cool` kommen additiv `minC` (-5), `maxC` (+5) und `presets` (`eco` = -5, `normal` = 0, `comfort` = +5) dazu - für die grafische Einstellung von ECO und Komfort im NRGDashboard-WP-Monitor (Regler und Schnellwahl), ohne dass das Dashboard eigene Zahlen kennen muss. Die Voreinstellungen gelten für die Verschiebung der Heiz- bzw. Kühlanforderung im Verschiebe-Modus (`mode = 'shift'`); im Direktmodus (absolute Vorlauf-Solltemperatur) bleibt `HEISHA_SetHeatingCurveShift()` bei `false`
- `HEISHA_GetFunctions()` meldet jetzt `contractVersion` **1.15** (im Register seit der Heizungs-Automatik eingetragen, war im Modul bisher 1.14 geblieben): 1.15 umfasst `HEISHA_GetHeatingAutomation()`/`HEISHA_SetHeatingAutomation()` und die Verschiebe-Grenzen

## 1.37.0 — 2026-10-18

- Neu: Die Batterie-/Netzbezug-Prüfung der Preis-Sperre fragt EMS, wenn es installiert ist: `EMS_GetGridImportOutlook($id, $fromTs, $toTs, $loadDeltaW, $conservative)` (EMS 0.75.0, Vertrag 1.0, reiner Berater - EMS schaltet nichts; alle fünf Argumente sind Pflicht). Fenster = jetzt bis jetzt + Sperrdauer (höchstens 12 h), `loadDeltaW` = minus aktuelle Wärmepumpen-Leistung (mindestens die angenommene Last), `conservative = true` (PV p10: ein Fehlgriff führt nur zu einer unnötigen Sperre, nicht zu Komfortverlust). Ausgewertet wird das **baseline**-Szenario (Plan inklusive Wärmepumpe), nicht die obersten Felder, die den Fall ohne WP-Last beschreiben: keine Sperre, wenn `ok` und `baseline.batteryCoversLoad` und `baseline.reserveRespected`. `avoidedImportKwh` und der Preis erscheinen im Begründungstext einer Sperre. Ist EMS nicht installiert, wirft eine Ausnahme oder liefert `ok = false`, gilt wie bisher die einfache Ersatzregel (Ladestand, eingetragene Kapazität). Das Ergebnis wird für Formular und `GetHeatingAutomation()` bis zu 5 Minuten zwischengespeichert, damit eine oft abfragende Oberfläche EMS nicht belastet; die 15-Minuten-Prüfung fragt immer frisch und nur in teuren Stunden
- `GetHeatingAutomation()['price']` zusätzlich `batterySource` (`ems`, `simple`, `none`), `avoidedImportKwh`, `importPriceCt`; `batteryCoversLoad` gilt jetzt für beide Quellen

## 1.36.0 — 2026-10-18

- Neu: **Preis-Sperre für dynamische Stromtarife** (optional, im Panel "Heizungs-Automatik", ab Werk aus). In den teuersten Stunden pausiert die Automatik den Heizbetrieb der Räume (Betriebsart "nur Warmwasser", das Warmwasser bleibt unberührt), damit die Wärmepumpe nicht ausgerechnet dann läuft. Der Zustand heißt `blocked` (Variable `HeatAuto_State` = 3 "Heizung gesperrt (hoher Preis)"). Die Preiskurve wird automatisch gefunden (`TIBBERGR_GetPriceCurve`, danach `SPOT_GetPriceCurve`; Slots mit start/end/price in ct/kWh), alternativ eine eigene Preisvariable mit dem aktuellen Preis in ct/kWh: dann beurteilt das Modul die Lage aus dem selbst mitgeschriebenen Verlauf der letzten 7 Tage und braucht mindestens einen Tag Daten. "Teuer" heißt: mindestens so hoch wie die größere von zwei Grenzen, dem 85. Perzentil der nächsten 24 Stunden und dem Median plus Mindest-Spreizung (Standard 5 ct/kWh, beide nach Dauer gewichtet) - bei flachem Preisverlauf wird nie gesperrt, bei zu kurzer Kurve (unter 12 h) oder unbekanntem aktuellem Slot auch nicht
- Eine Sperre beginnt nur aus laufendem Heizbetrieb, wenn die Räume mindestens die Reserve (Standard 1 K) über ihrem Mindestwert haben (ohne Raumfühler: das Außenmittel mindestens 5 K über der Frostschwelle), die Tageszahl (Standard 2, höchstens 3) nicht erreicht ist und eine Batterie die Last nicht ohnehin trüge. Sie endet, sobald der Preis nicht mehr hoch ist, nach der Höchstdauer (Standard 2 h, höchstens 4 h), wenn die Räume unter den Mindestwert fallen, die Batterie übernimmt oder der Frostschutz greift. Die 12-h-Sperrzeit der Automatik läuft danach dort weiter, wo sie vor der Sperre stand. Jede Sperre ändert die Betriebsart zweimal (Schonung der Anlage), daher die Tagesgrenze
- Neu: **Batterie-Prüfung** für die Preis-Sperre. Trägt eine Batterie die Wärmepumpe durch die teuren Stunden ohnehin, wird nicht gesperrt: nutzbare Energie `(Ladestand − Reserve) × Kapazität × 0,95` gegen die erwartete Wärmepumpen-Energie (größerer Wert aus angenommener Last und aktueller `Power_Total`, mal Sperrdauer, mal 1,3 Sicherheit). Ladestand automatisch aus `IHUB_GetFunctions()` (`socID`) oder eigene Variable; die Kapazität gibt der Wechselrichter-Vertrag nur bei einem Hersteller her, deshalb ist sie eine Einstellung (0 = keine Prüfung). Sie ist als einfache Ersatzregel gedacht, EMS kennt Batterieplan und PV-Prognose besser (Anfrage läuft)
- Die Preis-Sperren werden 14 Tage lang als Fenster protokolliert und in `GetHeatingAutomation()['price']['blockWindows']` geliefert (`from`, `to`; `to = 0` = läuft noch). EMS führt sie als Sondereffekt (`affects=load`), damit die Lastprognose die gesperrte Wärmepumpen-Last nicht als Normalfall lernt - `EMS_GetSpecialEvents` ist eine reine Lese-Funktion, EMS liest die Fenster hier ab
- `GetHeatingAutomation()` liefert zusätzlich `price` (`enabled`, `source`, `nowCtKwh`, `thresholdCtKwh`, `medianCtKwh`, `expensive`, `blocksToday`, `blockedSince`, `batteryCoversLoad`) und den neuen `state`-Wert `blocked`; neue Config-Felder `priceBlockEnabled`, `priceBlockMaxHours`, `priceBlocksPerDay`, `priceMinSpreadCt`, `priceRoomReserveK`, `priceVariableID`, `batteryCapacityKwh`, `batteryReservePct`, `batterySocVariableID`, `batteryLoadKw`

## 1.35.1 — 2026-10-18

Reaktion auf ein abgelehntes Symcon-Store-Review, zwei Funde:

- Falsche Farb-Schlüssel in Wertanzeigen mit Optionen: `reachablePresentation()` und der bool-Zweig von `buildPresentation()` schrieben `Color` in die OPTIONS-Einträge. Das gilt nur für die Darstellung *Aufzählung*; die *Wertanzeige* (auch für bool) kennt `ColorActive` und `ColorValue` (gegen die Symcon-Doku geprüft). Unter Symcon 9.1 scheiterte damit das Anlegen der Instanz. Die Aufzählungen (Betriebsart, SmartGrid-Modus, Heizungs-Automatik-Zustand u. a.) bleiben bei `Color`. Bestehende Variablen werden beim nächsten Übernehmen automatisch umgestellt. Der Prüfstand prüft die erlaubten Schlüssel jetzt je Darstellung (Wertanzeige: Value, Caption, IconActive, IconValue, ColorActive, ColorValue; Aufzählung: Value, Caption, IconActive, IconValue, Color) und erfasst auch die 18 bool-Wertanzeigen
- Beim Start von Symcon wertete `ApplyChanges()` die MeterHub-Zuordnung sofort aus. Ist MeterHub in dem Moment noch nicht instanziiert, wurde kein Zähler gefunden und die vier davon abhängigen Variablen (`COP_Measured`, `Heat_Energy_Today`, `Power_Energy_Today`, `COP_Today`) wurden gelöscht. Jetzt läuft diese Pflege nur bei Kernel-Runlevel `KR_READY`; davor bleiben die Variablen unangetastet und die Pflege wird bei `IPS_KERNELSTARTED` nachgeholt (danach erst das Abonnieren der Zählervariablen). Die immer geführten Variablen `Power_Total` und `Heat_Output_Total` sind davon nicht betroffen

## 1.35.0 — 2026-10-17

- Neu: **Heizungs-Automatik** (optional, Panel "Heizungs-Automatik"). Schaltet NUR den Heizbetrieb der Räume ein und aus, nie die ganze Wärmepumpe: `SetOperationMode` wechselt zwischen Heizen+Warmwasser (4, alternativ Auto+Warmwasser 6), Kühlen+Warmwasser (5) und nur Warmwasser (3) - das Warmwasser läuft in jedem Zustand weiter. Anlass: Wunsch, die Heizung im Frühjahr/Herbst nach dem Wetter statt nach der Heizgrenze der Anlage zu schalten. Entschieden wird alle 15 Minuten aus einem kurzen und einem langen Mittel der Außentemperatur (Standard 24 h und 48 h; eigener Ringpuffer, beim ersten Start aus dem Archiv vorbefüllt, falls die Quelle geloggt wird) mit Hysterese: Einschalten unter 12 °C (nur das kurze Mittel, damit schnell reagiert wird), Ausschalten erst, wenn BEIDE Mittel über 16 °C liegen und das lange Mittel mindestens 90 % seines Fensters abdeckt. Dazwischen können wahlweise Raumtemperaturen entscheiden (Mittel gewählter Wandfühler, Mindestwert 19,5 °C, Hysterese 1,5 K, Verzögerung 120 min). Der Frostschutz (Außenmittel unter 5 °C oder ein Raum unter 10 °C) hat Vorrang und übergeht die Sperrzeit (12 h nach dem Ausschalten, ein Viertel davon nach dem Einschalten); fehlen die Außendaten, bleibt die Heizung an. Ausgeliefert ist die Automatik **aus**: sie wirkt erst, wenn die neue Schaltervariable `HeatAuto_Active` eingeschaltet wird, und das Ausschalten stellt einen abgeschalteten Heizbetrieb wieder her. Neue Variablen `HeatAuto_Active`, `HeatAuto_State`, `HeatAuto_Reason` (Begründung im Klartext). Die Entscheidungslogik liegt als reine, einzeln getestete Klasse in `libs/HeatingAutomation.php`
- Neu: optionales **Kühlen** in der Automatik, nur mit Taupunkt- oder Feuchte-Quelle der Raumluft: Es startet nur, wenn das tiefste Kühlziel der Kühlkurve mindestens den Sicherheitsabstand (Standard 2 K) über dem Taupunkt liegt, und stoppt sofort, sobald die gemessene Vorlauftemperatur darunter fällt. Ohne Quelle bleibt das Kühlen aus und die Begründung sagt warum
- Neu: Befehle der Automatik werden nach ca. 45 s über die gemeldete Betriebsart (`Operating_Mode_State`) kontrolliert und bis zu dreimal wiederholt (die Anlage quittiert Befehle nie); danach meldet die Begründung eine Störung
- Neu: **automatische Quellensuche** statt Handarbeit. Feuchte: alle frischen, plausiblen Variablen mit Feuchteprofil oder „Luftfeuchte/Humidity" im Namen, ohne Außen-, Boden- und Wetterwerte (ein „Innen"-Wert einer Wetterstation bleibt), der höchste Wert zählt, Taupunkt mit der höchsten Raumtemperatur (ohne bekannte 26 °C) - Fehlgriffe gehen nur auf die sichere Seite. Räume: ein Fühler je Raum der Raumstruktur (`RAUM_GetStructure`, Wandfühler vor Thermostat), Außen-/unbeheizte Räume ausgenommen, ab drei gültigen Räumen, Median statt Mittelwert. Eigene Auswahl überschreibt jeweils; Statuszeilen im Formular zeigen 🔗/✏️/ℹ️. Die gefundenen Quellen werden nie in eine Property kopiert. Die Einstellung `humidityVariableID` ist dafür zur Liste `humidityVariableIDs` geworden (vor der Veröffentlichung), `GetHeatingAutomation()` liefert zusätzlich `sources` (Modus und IDs je Raum/Feuchte, höchste Feuchte, Taupunkt); `rooms` zeigt die wirksamen Räume mit ihrer Quelle
- Neu: Die Ausschlussliste der Quellensuche (Carport, Terrasse, Keller, Boden, Wetter …) steht im Formular und ist editierbar (Config-Feld `excludeWords`, kommagetrennt, Teilstring-Treffer ohne Groß-/Kleinschreibung, ß/ä/ö/ü egal), damit Nutzer mit anderen Raumnamen (Wintergarten, Werkstatt) sie anpassen können (Hinweis EMS); leer = Standardliste
- Neu: Rangfolge Frostschutz > Nutzer > Automatik (Vorschlag EMS): wird die Betriebsart von außen geändert (z. B. im Dashboard), übernimmt die Automatik den Zustand, sendet keinen Gegenbefehl und beginnt die Sperrzeit neu; nur der Frostschutz greift sofort ein. Auto+Warmwasser gilt als Variante von Heizen+Warmwasser. EMS selbst schreibt `SetOperationMode` nicht (Situation B), WPHub hat keine Automatik
- Neu: Funktionspaar `HEISHA_GetHeatingAutomation()` / `HEISHA_SetHeatingAutomation()` (heatpump-Vertrag 1.15, Feldnamen im Register von EMS, Schnitt mit dem Dashboard abgestimmt). Get liefert u. a. `featureEnabled`, `enabled` (Nutzerschalter), `state` (`heating`/`cooling`/`off`/`fault`), `reason`, `outsideMeanShortC`/`outsideMeanLongC`, `roomMeanC`, `lastSwitchAt`/`nextSwitchAllowedAt` (Unix-Zeit, 0 = nie/sofort), `lastError`, `config`, `configRevision`, `limits` (min/max/step/unit/default je Einstellung, damit der Monitor ohne eigene Zahlen auskommt) und `rooms`. Set ist ein Teil-Update und liefert `ok`, `errors` (je Feld), die geltende `config` und die neue `configRevision`; bei jedem Fehler oder veralteter Revision wird nichts geändert (kein Teil-Ergebnis). Prüfung und Begrenzung geschehen ausschließlich im Modul

## 1.34.1 — 2026-10-13

- Falscher Icon-Schlüssel in allen Options-Darstellungen korrigiert (Verbund-Fund RoboHub/EMS, gegen die offizielle Symcon-Doku zu Aufzählungs-Darstellungen geprüft): Einträge im `OPTIONS`-Parameter kennen `IconValue`, nicht `Icon`. Ältere Symcon-Versionen haben das still toleriert, neuere brechen das ANLEGEN einer Instanz mit "Entry in parameter OPTIONS includes unknown sub-parameters" (-32603) ab. Betraf 8 Stellen (Online/Offline-Status, Betriebsart, alle Aufzählungen, Bool-Anzeigen, Optional-PCB-Emulation). Bestehende Variablen werden beim nächsten Übernehmen automatisch auf den richtigen Schlüssel migriert (die Darstellung wird nur bei tatsächlicher Abweichung neu geschrieben). Prüfstand prüft jetzt alle OPTIONS-Einträge gegen die erlaubten Schlüssel (Value, Caption, IconActive, IconValue, Color)

## 1.34.0 — 2026-09-29

- MeterHub-Verbindung folgt jetzt dauerhaft der Quelle, statt sie einmalig zu kopieren (EMS-Fund gegen SUITE.md "Verbund-Verbindungen im Formular sichtbar machen", 21.09.2026): der eigene 1.33.0-Fix hatte den gefundenen MeterHub-Zähler zwar korrekt nur in die offene Maske geschrieben statt ihn per `IPS_ApplyChanges` zu erzwingen - aber sobald der Nutzer "Übernehmen" klickte, landete er trotzdem dauerhaft in `PowerVariable`/`EnergyVariable`. Änderte MeterHub die Zuordnung später (anderer Zähler, Funktion entfernt), blieb HeishaMon stur bei der alten Kopie. Jetzt wird nichts mehr übernommen: `PowerVariable`/`EnergyVariable` bleiben ausschließlich für eine bewusste EIGENE Wahl reserviert (jetzt in einem eingeklappten Bereich "✏️ Eigenen Zähler stattdessen verwenden"), MeterHubs Zuordnung wird bei jedem Übernehmen/Formular-Öffnen frisch aufgelöst und wirkt sofort - keine Property, kein "Adopt"-Knopf mehr nötig. Neue Statuszeile im Panel "Externer Stromzähler" zeigt live, was tatsächlich gilt (🔗 automatisch mit Wert+Quelle, ✏️ eigene Wahl, ℹ️ nichts verfügbar), Referenzmuster ChargerHub `LinkStatusLines()`. Betrifft alle Lesestellen (`Power_Total`, gemessener COP, Tages-Arbeitszahl, `HEISHA_GetFunctions()`-Vertrag) und die Live-Aktualisierung bei Wertänderungen. `HEISHA_AdoptMeterHubAssignment()` entfällt ersatzlos - es gibt nichts mehr zu übernehmen

## 1.33.1 — 2026-09-28

- `AdoptMeterHubAssignment()` füllt jetzt nur noch die Kanäle vor, die MeterHub tatsächlich gefunden hat (WPHub-Fund beim eigenen Nachbau desselben Fixes): `meterHubHeatpumpAssignment()` kann eine Zuordnung mit nur einem der beiden Kanäle liefern (z. B. nur Leistung, kein Energiezähler für die Wärmepumpe). Die 1.33.0-Fassung füllte beide Felder unbedingt, auch mit 0 - ein bereits von Hand in der offenen Maske eingetragener anderer Kanal wäre dabei überschrieben worden

## 1.33.0 — 2026-09-28

Reaktion auf ein abgelehntes Symcon-Store-Review, drei Funde:

- Automatische Archivierung ist jetzt standardmäßig **aus** statt an - bisher loggte das Modul sofort, ohne dass der Nutzer zugestimmt hatte; er konnte das nur nachträglich abwählen. Wer die Zeitreihen-Kacheln nutzt, aktiviert die Option "Monitoring-Datenpunkte automatisch archivieren" jetzt bewusst selbst. Dabei auch das seit IPS 5.5 überflüssige `IPS_ApplyChanges` auf die Archiv-Instanz entfernt (Archive Control arbeitet seither intern über Attribute statt Properties und wirkt sofort)
- "Von MeterHub übernehmen" setzte bisher `PowerVariable`/`EnergyVariable` per `IPS_SetProperty` + `IPS_ApplyChanges` UND danach `UpdateFormField` auf dieselbe Session - das funktioniert nicht, `ApplyChanges` lädt das Formular neu und die `UpdateFormField`-Aufrufe liefen ins Leere. Setzt jetzt wie "Reihenfolge und Auswahl zurücksetzen" nur noch die offene Maske vor, der Nutzer prüft und klickt selbst "Änderungen übernehmen"
- Die Datenpunkt-Liste im Formular zeigte immer nur die zuletzt gespeicherte Reihenfolge. Da Symcon beim Übernehmen jedes Listenfeld der offenen Maske persistiert - unabhängig davon, ob der Nutzer gerade dieses Feld angefasst hat -, wurde eine Umsortierung von außen (z. B. Ziehen im Objektbaum der Konsole) beim nächsten Übernehmen automatisch wieder überschrieben. Die Maske zeigt jetzt beim Öffnen die tatsächliche Reihenfolge der Variablen im Objektbaum; nur eine Umsortierung in der offenen Maske selbst führt noch zu einer aktiven Neupositionierung. Betrifft Datenpunkt- und 1-Wire-Liste gleichermaßen (dieselbe Ursache)

## 1.32.0 — 2026-09-27

- kW/W-Falle beim externen Stromzähler behoben (Dashboard-Fund, analog zum NRGDashboard-Forum-Fund somm): `PowerVariable` ist eine frei vom Nutzer gewählte IPS-Variable, deren Herkunftsprofil das Modul nicht kennt - lieferte sie Kilowatt statt Watt, wurden `Power_Total`, der gemessene COP und die Tages-Arbeitszahl um den Faktor 1000 falsch berechnet, ohne jede Fehlermeldung. Neues Feld „Einheit" (Watt/Kilowatt, Vorgabe Watt) direkt neben der Zähler-Auswahl; die Skalierung wirkt an beiden betroffenen Stellen (`updateTotalPower()` und die COP-Berechnung bei jeder Wertänderung). Vorgabe Watt ändert nichts am bisherigen Verhalten
- „Neu in Version"-Panel auf die verbundweite `NEWS_VERSIONS`-Umstellung gebracht (SUITE.md "Einheitliche Formular-Optik" Punkt 1, Referenz NRGDashboard Build 201): zeigt künftig gesammelt alle Neuerungen seit der zuletzt bestätigten Version statt nur die der zuletzt installierten - wer länger nicht bestätigt hat, sieht jetzt wirklich die ganze Lücke. `AckNews()` merkt sich dafür die tatsächlich installierte Bibliotheksversion statt eines festen Versions-Strings. Rein strukturelle Umstellung, keine Verhaltensänderung für den obigen Fund - der zählt inhaltlich als erster Eintrag unter der neuen Versionsnummer

## 1.31.0 — 2026-09-21

- Extra-Datenblock der HeishaMon-Firmware unterstützt (Anlass: Firmware-Update auf 4.2.2, dessen Doku die Sache klarstellt). Wärmepumpen der K/L-Serie und neuer senden einen zusätzlichen Datenblock, den die Platine als `extra/Heat_Power_Consumption_Extra`, `…Cool_…`, `…DHW_…` (Aufnahme) und `…Heat_Power_Production_Extra`, `…Cool_…`, `…DHW_…` (Wärmeleistung) veröffentlicht (seit Firmware 4.1.7). Bei solchen Anlagen liefern die alten `main/*_Power_*`-Topics laut Firmware-Doku ungültige Werte (z. B. -200). Das Modul kannte `extra/` bisher nicht und bildete daraus die elektrische Leistung (ohne externen Zähler), die thermische Gesamtleistung und die COP-Schätzung - auf solchen Anlagen waren diese Werte falsch. Neu: sechs Datenpunkte (Gruppe Leistung & COP, Idents `Heat_Power_Consumption_Extra` usw.), und sobald mindestens ein Extra-Wert der jeweiligen Art vorliegt, zählen für die Summen ausschließlich die Extra-Werte; ohne Extra-Datenblock ändert sich nichts. Kein Vertragsbruch: `PowerID` und die übrigen Felder bleiben, nur die Werte dahinter stimmen jetzt. Einschränkung: wer die Extra-Datenpunkte in der Liste abwählt, bekommt sie nicht angelegt und damit weiter die alten Werte
- Doku-Fehler korrigiert: der Integrations-Abschnitt verwies auf einen GitHub-Link "im Forum-Hinweis", der dort seit 1.28.0 nicht mehr steht

## 1.30.0 — 2026-09-19

- Vertrag erweitert (contractVersion 1.13 → 1.14, additiv) für die Panasonic-Bedienung im NRGDashboard-WP-Monitor. `HEISHA_GetHeatingCurve()` liefert je Zone zusätzlich `shift` (Heizen/Kühlen: `mode` `'shift'` für Verschiebung -5..+5, `'direct'` für die direkte Vorlauf-Solltemperatur, sonst `null`, dazu `valueC`) und oben `boardRulesActive`; neu `HEISHA_SetHeatingCurveShift()`, das nur im Verschiebungsmodus sendet (die Firmware klemmt nichts, im Direktmodus käme ein "+2" als 2 °C Vorlauf an). Neu `HEISHA_GetOperations()`/`HEISHA_SetOperation()` für Flüsterbetrieb, Leistungsbetrieb, Urlaub (nur an/aus, kein Zeitraum möglich), Notbetrieb (Heizstab) und Warmwasser-Soll (40..75 °C). Alle Sets liefern `true` nur für „abgeschickt“, schreiben nicht optimistisch in die Variablen und ergeben `false` bei ungültiger Eingabe/fehlendem Gateway. Am Firmware-Quelltext geprüft, mit Dashboard abgestimmt, bei EMS erfasst. Bekannte Wechselwirkung: das optionale Taktschutz-Regelwerk arbeitet mit der Verschiebung 0/-5 und kann eine gesetzte Verschiebung überschreiben bzw. wird bei Verschiebung ungleich 0 wirkungslos - deshalb `boardRulesActive`

## 1.29.0 — 2026-09-18

- Neue Vertragsfunktionen `HEISHA_GetHeatingCurve()` und `HEISHA_SetHeatingCurve()` (contractVersion 1.12 → 1.13) für den grafischen Heizkurven-Editor im NRGDashboard-WP-Monitor: Zwei-Punkt-Modell je Zone (z1/z2) und Modus (heat/cool) mit `targetHighC`/`targetLowC`/`outsideHighC`/`outsideLowC` in ganzen °C, alles auf einmal ohne MQTT-Roundtrip aus den bereits empfangenen Variablen. Ein Modus ist `null`, solange nicht alle vier Werte empfangen sind; `z2` ist `null`, wenn keine Zone 2 aktiv ist (Zones_State, sonst Vorhandensein der Zone-2-Kurvenvariablen). `SetHeatingCurve` sendet das SET16-JSON der Firmware (an `commands.cpp` `set_curves()` geprüft: alle 16 Kombinationen zone1/zone2 x heat/cool x target/outside x high/low existieren real) und liefert `true` nur für „abgeschickt" - HeishaMon quittiert Set-Befehle nicht, ungültige Eingabe/fehlende Zone 2/kein aktives Gateway ergibt `false`, keine Exception; Wertegrenze -50..100 °C nur als Schutz vor Byte-Überlauf, nicht die echten Panasonic-Grenzen. Mit Dashboard abgestimmt, bei EMS in SUITE.md unter „Funktionspaare oberhalb des Feldregisters" erfasst. Keine neuen Formularfelder, `HEISHA_SetCurves` bleibt unverändert

## 1.28.2 — 2026-09-18

- Doku & Hilfe geprüft und eine Ungenauigkeit korrigiert: der Archivierungs-Abschnitt nannte nur "Leistung", tatsächlich werden seit 1.15.0 sowohl die elektrische als auch die thermische Gesamtleistung automatisch archiviert - Text nennt jetzt beides. Rest des Doku-Panels gegen den aktuellen Formularstand geprüft, keine weiteren Lücken gefunden

## 1.28.1 — 2026-09-16

- Undokumentierte Presentation-Parameter entfernt, die der Symcon-Kernel bislang nur still ignoriert hat: `CAPTION_ON`/`CAPTION_OFF` bei `VARIABLE_PRESENTATION_SWITCH` (Relais 1+2, schaltbare bool-Werte ohne festen Bereich) sowie `DIGITS` bei `VARIABLE_PRESENTATION_VALUE_INPUT` (schaltbare Ganzzahlfelder ohne Min/Max wie Zonen-Solltemperaturen). Kein sichtbarer Verhaltensunterschied - beide Parameter hatten laut SDK-Dokumentation nie eine Wirkung, `DIGITS` betraf ausschließlich `kind=int`-Felder ohne eigenes `digits` (Standard bereits 0). Anlass: Tessie/Dr. Niels haben eine bevorstehende strengere Presentation-Validierung im Symcon-Kernel angekündigt (Ninja-Build in Kürze, öffentliche Beta nächste Woche), die aus dem bisherigen stillen Ignorieren einen harten Abbruch macht. Gegen die offizielle SDK-Doku (Darstellungen: Schalter, Werteingabe) verifiziert, nicht nur den Hinweis übernommen

## 1.28.0 — 2026-09-14

- Neues "🧡 Über dieses Modul"-Panel ganz unten im Formular (SUITE.md "Einheitliche Formular-Optik" Punkt 5, verbundweit einheitlicher Wortlaut "Variante A"): dokumentiert die Lizenz (PolyForm Noncommercial) und bietet einen optionalen Spenden-Knopf zu PayPal - dauerhaft sichtbar, eingeklappt, bewusst NICHT ausblendbar (anders als die übrigen Hinweis-Panels). Der Symcon-Forum-Hinweis wurde vom alten RowLayout-Stil auf ein ausblendbares ExpansionPanel umgestellt (Muster: MeterHub) und verlinkt jetzt den echten, im Forum bestätigten HeishaMon-Vorstellungs-Thread statt der allgemeinen PHP-Modul-Kategorie. Anlass: EMS-Fund im Auftrag von Dietmar vor dem Store-Launch (zwei echte Lücken gegenüber der Verbund-Konvention)

## 1.27.0 — 2026-09-14

- Neues "👋 Wozu dieses Modul?"-Panel ganz oben im Formular, noch vor dem "Neu in Version"-Panel: erklärt in zwei Sätzen, was das Modul tut (lokale MQTT-Anbindung einer Panasonic-Wärmepumpe über die HeishaMon-Platine, ohne Cloud-Abhängigkeit) und welchen Nutzen das stiftet (Auswertung/Automatisierung wie jedes Symcon-Gerät, Einbindung in den NRG-Stack), mit Verweis auf WPHub als Cloud-Alternative ohne eigene HeishaMon-Platine. Aufgeklappt, einmalig dauerhaft ausblendbar (nicht versioniert wie das News-Panel). Verbundweite Konvention (SUITE.md "Einheitliche Formular-Optik" Punkt 0, Auslöser: ein Nutzer wusste beim ersten Öffnen nicht, wofür das Modul gut ist), Referenzimplementierung MeterHub

## 1.26.0 — 2026-09-14

- Automatische MeterHub-Zuordnung im Bereich "Externer Stromzähler": Hat MeterHub bereits einen Zähler mit Funktionszuordnung "Wärmepumpe" (`MHUB_GetFunctions`), erscheint automatisch ein Vorschlag mit Ein-Klick-Knopf "Von MeterHub übernehmen" - keine manuelle Variablensuche mehr nötig. Nur solange PowerVariable/EnergyVariable noch nicht verknüpft sind, Übernahme ausschließlich auf Klick, nie automatisch im Hintergrund. Anlass: beim Neuinstallations-Check (InverterHub-Anstoß) als Lücke gegenüber WPHub gefunden, das dieses Muster schon hat; 1:1 nach WPHubs Quellcode übernommen, EMS hat vorab zugestimmt (kein neues Vertragsfeld, reiner Konsum von MeterHubs bestehendem Vertrag)

## 1.25.2 — 2026-09-13

- Absicherung gegen SUITE.md-Verbund-Regel 9c (Tibber/OCPPHub/Dashboard-Fund, dreimal unabhängig aufgetreten): `ReadPropertyString`/`ReadAttributeString`/`ReadPropertyInteger` liefern während eines kurzen Kernel-Reload-Fensters `false` statt des erwarteten Typs zurück - ungecastet an `json_decode()` oder eigene typisierte Funktionen (`buildShortCycleGuardRules()`, `GetValue()`, `trim()`, `SendDebug()`) weitergereicht, hätte das wegen `declare(strict_types=1)` einen `TypeError` ausgelöst und die Instanz zum Absturz gebracht. 15 Stellen mit `(string)`/`(int)`-Casts abgesichert (Datenpunkt-Liste, 1-Wire-Liste, Taktschutz-Regelwerk, HeishaMon-IP, elektrische Gesamtleistung). Kein bislang beobachteter Absturz bei Dietmar, reine Vorsorge nach dem Fund in anderen Modulen. 4 neue Regressionstests, die den Fehler vor dem Fix nachweislich auslösten
- SUITE.md-Regel 9b (Datumsformat/Umlaute) und 9d (Instanzstatus) geprüft: keine Änderung nötig - HeishaMon hat keine nutzersichtbaren Datumsfelder (die einzige interne Datumsverwendung ist ein nicht angezeigter Tagesschlüssel), verwendet bereits ausschließlich `IS_ACTIVE`/`IS_INACTIVE` statt eigener Fehlercodes, und die gefundenen ue/ae/oe-Schreibweisen stecken ausschließlich in Code-Kommentaren, nicht in nutzersichtbarem Text

## 1.25.1 — 2026-09-13

- Hilfe-Fragen der neun PopupButtons nachgeschärft: EMS wies darauf hin, dass Fragen wie "Warum ist das wichtig?" den Gegenstand nicht benennen und bei mehreren Knöpfen im Formular nicht unterscheidbar sind (SUITE.md-Konvention verlangt den konkreten Gegenstand in der Frage, Referenz MeterHub). Alle neun Fragen benennen jetzt explizit ihr Feld (z. B. "Warum muss der Zähler kumulativ sein?" statt "Warum ist das wichtig?"), Breite auf 400-460px vereinheitlicht

## 1.25.0 — 2026-09-13

- Alle neun "?"-Hilfe-Schaltflächen im Formular tragen jetzt die volle Frage als Beschriftung statt eines bloßen "?" (z. B. "Wie funktioniert der Taktschutz?"), Popup-Titel identisch zur Beschriftung, Breite an der Fragelänge statt am alten 70px-"?"-Quadrat ausgerichtet. Dietmars verbundweite Vorgabe (13.09.2026, bereits am 01.09.2026 in SUITE.md/MeterHub etabliert, hier nachgezogen) - Nutzer sehen vor dem Klick, welche Frage eine Schaltfläche beantwortet

## 1.24.0 — 2026-09-13

- Neue Warnung im Konfigurationsformular vor möglicher Doppelsteuerung: existiert zusätzlich eine aktive WPHub-Instanz, weist ein Hinweis ganz oben darauf hin, dass beide dieselbe physische Panasonic-Wärmepumpe ansteuern könnten (HeishaMon lokal per MQTT, WPHub über die Panasonic Comfort Cloud) - gleichzeitiges Schreiben über beide Kanäle kann sich widersprechen. Anlass: verbundweite Konfliktprüfung nach dem ChargerHub/OCPPHub-Wallbox-Vorfall deckte denselben Doppelsteuerungs-Verdacht bei Dietmars Anlage auf (bei ihm live bestätigt: WPHub ist aktiv). Rein informativ, kein Blockieren - die Geräteidentität lässt sich nicht automatisch/zuverlässig beweisen (kein gemeinsames Seriennummernfeld im Panasonic-Protokoll). WPHub spiegelt denselben Check auf HeishaMon-Instanzen (0.5.0)

## 1.23.1 — 2026-08-24

- Falsche Doku-Aussage bei `fan2SpeedID` korrigiert (Dashboard-Fund: Dietmars Panasonic hat nur einen Lüfter, meldet aber trotzdem eine echte fan2SpeedID-Variable). Der bisherige Kommentar "Fan2 nur bei größeren Geräten mit zwei Lüftern" war falsch - main/Fan2_Motor_Speed liegt an einer festen Byte-Position im CN-CNT-Protokoll und wird von der Firmware für JEDES Modell dekodiert/gesendet, unabhängig von der tatsächlichen Lüfteranzahl (decode.h: fixer Offset, generische RotationsPerMin-Formel, keine Modellunterscheidung). Reine Dokumentationskorrektur im Vertrags-PHPDoc, kein Feld-/Verhaltensänderung

## 1.23.0 — 2026-08-24

- `HEISHA_GetFunctions()` liefert jetzt `internalHeaterStateID`/`externalHeaterStateID` (Backup-/Zusatzheizstab aktiv, main/Internal_Heater_State bzw. main/External_Heater_State) sowie `forceHeaterStateID` (Notheizstab-Taste, main/Force_Heater_State) - contractVersion 1.12. Auslöser: NRGDashboard wollte den Heizstab im Hydraulikschema zeigen; im Feldregister mit EMS abgestimmt. Wichtige Klarstellung dabei: main/DHW_Heater_State und main/Room_Heater_State (Gegenstücke zu SetDHWHeaterState/SetRoomHeaterState) sind reine Freigabe-Flags, keine Laufzeit-Statuswerte - der reale Split ist Intern/Extern nach Hardware-Lage, nicht WW/Raum. Reine Vertragserweiterung, keine neuen Formularfelder in diesem Modul

## 1.22.0 — 2026-08-21

- Taktschutz-Regelwerk schützt jetzt optional auch den Kühlbetrieb (Dietmars Nachfrage: Taktung trat während laufender Kühlung auf). Grund war ein echter Geltungslücken-Fund: der Taktschutz sperrt nach Verdichterstopp die Heizanforderung (`Z1_Heat_Request_Temp`) — beim Kühlen steuert die Anlage aber über eine eigene Firmware-Variable (`Z1_Cool_Request_Temp`), die der Taktschutz nie berührt hat, daher wirkungslos während des Kühlens. Neu: Kontrollkästchen "Auch im Kühlbetrieb schützen" ergänzt einen unabhängigen, gleichartigen zweiten Regelzweig auf die Kühlanforderung (eigener Timer, eigene Außentemperatur-Obergrenze — bei großer Hitze hat Wiederanlauf Vorrang, spiegelbildlich zur Kälte-Priorität beim Heizen). Beide Namen gegen die Firmware-Tabellen (`decode.h`/`commands.h`) verifiziert; die reale Regelwerk-Syntax (mehrere unabhängige `if`-Blöcke in einem `on`-Ereignis) ist im Firmware-Beispiel `Jeisha-DHW-Radiators-Rowbuffer` bereits so belegt

## 1.21.1 — 2026-08-20

- Sichtbare Rückmeldung bei "Reihenfolge und Auswahl zurücksetzen" ergänzt (neue verbindliche Verbund-Konvention, SUITE.md: jeder Button muss ohne Formular-Neuöffnen erkennen lassen, dass etwas passiert ist). Der Button änderte die Liste zwar bereits live, aber ohne Hinweis, dass die Änderung nur in der offenen Maske liegt und noch "Änderungen übernehmen" fehlt — jetzt mit Bestätigungstext. Alle anderen Buttons und schaltbaren Variablen im Formular hatten bereits sichtbares Feedback (geprüft)

## 1.21.0 — 2026-08-18

- Dokumentation & Hilfe massiv ausgebaut (Dietmars Feedback "viel zu wenig"): Das Doku-Panel erklärt jetzt jeden Formularbereich ausführlich (Verbindung, Datenpunkte inkl. beider Schaltflächen, 1-Wire, Verknüpfungsstruktur, externer Stromzähler, Energiespar-Prüfung, Regelwerke, Neustart-Watchdog, Archivierung, Zusätzliche Befehle, Platinen-Diagnose, Verbund-Integration). Vier neue ?-Hilfen direkt am Feld: Debug-Option, Leistungs- und Energiezähler-Auswahl (inkl. der klassischen Fallstricke Hauszähler bzw. Tageswert statt kumulativem Zähler) und HeishaMon-IP. Rein dokumentarisch, keine Verhaltensänderung

## 1.20.0 — 2026-08-18

- Abschlusspaket nach vollständiger Repo-/Integrations-Durchsicht (Lückenvergleich mit Home Assistant, openHAB, Domoticz, ioBroker, Node-RED):
  - **Platinen-Diagnose** aus dem bisher ignorierten `stats`-Topic der Firmware: WLAN-Qualität, Laufzeit seit Neustart, MQTT-Neuverbindungen, Bus-Lesequalität (Anteil fehlerfreier Datagramme), aktive Regeln, Firmware-Version — als Variablen in der neuen Gruppe **Platinen-Diagnose**, WLAN-Qualität und MQTT-Neuverbindungen automatisch archiviert (Datenbasis für die Aussetzer-Analyse). Aktive Regeln zeigt zudem, ob das aufgespielte Taktschutz-Regelwerk läuft
  - **S0-Zähler** direkt an der Platine (GPIO12/GPIO14): Leistung und Gesamtenergie je Port als Datenpunkte (neue Gruppe **S0-Zähler**); die Gesamtenergie wird von Wh auf kWh skaliert und taugt damit direkt als Quelle für den externen Energiezähler der COP-Berechnung — echte Messung ganz ohne zusätzlichen Shelly
  - Generischer `scale`-Faktor in der Topic-Definition (für die Wh→kWh-Umrechnung)

## 1.19.0 — 2026-08-18

- Neuer Bereich **🔄 Neustart-Watchdog** (Dietmars Wunsch nach Selbstheilung bei Netzwerk-Hängern; Rules können das nicht — die Engine hat weder eine Neustart-Funktion noch WLAN-Sichtbarkeit, im Firmware-Code verifiziert): Bleibt die Wärmepumpe länger als eingestellt (Standard 10 min) per MQTT offline, stößt das Modul über den `/reboot`-Endpunkt der Firmware einen Platinen-Neustart an. Höchstens ein Versuch je 30 Minuten (Schutz vor Neustart-Schleifen); klare Log-Meldung, wenn auch HTTP nicht mehr antwortet (dann hilft nur Stromtrennung). Standardmäßig aus (Opt-in), nutzt die Platinen-IP aus dem Regelwerke-Bereich

## 1.18.1 — 2026-08-18

- Regelwerk-Upload repariert: der Upload schlug mit "nicht erreichbar" fehl, obwohl die Platine antwortete — `Sys_GetURLContentEx` kennt laut IPS-Doku nur Timeout-/Auth-/SSL-Optionen und ignorierte die `Method`/`Content`-Parameter stillschweigend (es ging ein GET statt POST raus, den der HeishaMon-Webserver ablehnt). Der POST läuft jetzt über PHP-Streams

## 1.18.0 — 2026-08-17

- Neuer Bereich **⚙️ Energiespar-Regelwerke** (Ebene A des Energiespar-Konzepts, EMS-Schichtung abgestimmt: Platinen-Regelwerke = autonome Schutz-Schicht, Planung bleibt bei EMS/IPS — Stellhebel-Konflikt geprüft, EMS nutzt `SetZ1HeatRequestTemperature` nicht): Das Modul kann einen **parametrisierten Taktschutz** (Vorlage: `Compressor-Short-Cycle-Guard` aus dem HeishaMon-Repo; Sperrzeit und Außentemperatur-Schwelle einstellbar) per HTTP direkt auf die HeishaMon-Platine spielen (`POST /saverules`, gleiches Format wie deren Weboberfläche) — läuft dort autonom weiter, auch wenn WLAN/IPS ausfallen. Deutliche Warnung im Formular + Bestätigungsdialog: der Upload ersetzt das komplette auf der Platine gespeicherte Regelwerk; die Firmware validiert selbst und behält bei Fehlern das alte. Neue Properties: HeishaMon-IP, Sperrzeit (Standard 45 min), Außentemperatur-Schwelle (Standard 2 °C)

## 1.17.0 — 2026-08-17

- Neuer Bereich **💡 Energiespar-Prüfung** (Dietmars Auftrag, Ebene B des Energiespar-Konzepts): bewertet die von der Anlage empfangenen Einstellwerte gegen Richtwerte aus den dokumentierten HeishaMon-Beispielregelwerken (`Examples/Rules/`) und dem Panasonic-Servicehandbuch — Takt-Analyse (Laufzeit je Verdichterstart aus den echten Zählern), Warmwasser-Sollwert und -Nachheizdelta, Heizstab-Freigabetemperatur und -Verzögerung, Heizgrenze, Heizkurven-Sollwert, Pumpenansteuerung. Reine Anzeige mit ✅/💡/⚠️-Befunden, es wird nichts verändert; Prüfungen ohne empfangene Datenbasis entfallen still. Regelwerk-Vorlagen-Verwaltung (Ebene A/C) folgt nach EMS-Abstimmung separat

## 1.16.0 — 2026-08-17

- Automatische Archivierung der Monitoring-Datenpunkte (Anfrage der HeatMonitor-Kachel, nach Dietmars Test "Kachel zeigt nichts": ohne Archivdaten bleiben alle Zeitreihen-Ansichten leer). Neues Panel "📊 Archivierung": aktiviert per Standard das Logging für elektrische/thermische Leistung, Vorlauf/Rücklauf/Außentemperatur, COP (3×), Abtaustatus sowie Verdichter-Starts/-Betriebsstunden (letztere mit Zähler-Aggregation → Starts/Stunden je Periode). Nutzer-Hoheit gewahrt: jede Variable wird nur EINMAL aktiviert — eine spätere manuelle Abwahl im Archiv-Handler bleibt dauerhaft erhalten; die Checkbox stoppt künftige Aktivierungen, deaktiviert aber nichts rückwirkend

## 1.15.0 — 2026-08-17

- Vertragsfelder für WP-Monitoring-Seiten (contractVersion 1.9 → 1.10, für die geplante Monitoring-Kachel im NRGDashboard nach OpenEnergyMonitor-Vorbild): `heatOutputPowerID` (neue Summenvariable **Thermische Leistung (gesamt)** = Heizen+Kühlen+WW-Erzeugung), `outsideTempID` (Außenfühler der WP), `compressorStartsID` (Starts-Zähler, für Takt-Analysen), `operationsHoursID` (Betriebsstunden). Rein additiv

## 1.14.0 — 2026-08-17

- `HEISHA_GetFunctions()` um COP/Arbeitszahl erweitert (contractVersion 1.8 → 1.9, mit EMS/Dashboard abgestimmt): `copEstimateID` (WP-eigene Schätzung), `copMeasuredID` (echte Messung via externem Zähler), `dailyPerformanceFactorID` (Tages-Arbeitszahl) — jeweils 0, wenn die Datenquelle nicht konfiguriert ist. Monats-/Jahres-Arbeitszahlen bewusst NICHT im Vertrag (EMS-Entscheid): Zeitraum-Aggregation über die kumulativen Werte ist Sache der Konsumenten (Archiv/GleitenderMittelwert). Rein additiv

## 1.13.2 — 2026-08-16

- Mischventil-Positionsvariablen verbessert (Beitrag der NRGDashboard-Sitzung, ausgelöst durch Dietmars Frage zum Prozentwert im Anlagenschema): `Z1/Z2_Valve_PID` zeigen jetzt das Suffix " %" und heißen "Mischventil Zone 1/2 Stellung" statt des Implementierungsdetails "Zone 1/2 Ventil PID". Bestehende Installationen: Suffix kommt automatisch beim Übernehmen; die Umbenennung über die Schaltfläche "Variablennamen aktualisieren" (erkennt den alten deutschen UND englischen Standardnamen, eigene Namen bleiben unangetastet)

## 1.13.1 — 2026-08-15

- Mobile-App-Absturz behoben ("Invalid Configuration: type 'Null' is not a subtype of type 'int'" auf iPad/iPhone, z. B. bei der SmartGrid-Modus-Kachel) — Fund aus einer Nutzerrückmeldung im Symcon-Forum: alle Options-Darstellungen (Enums, Online/Offline-Status) nutzten den falschen Schlüssel `ColorValue` statt `Color`. Die Web-/Konsolen-Darstellung tolerierte das, die Mobile-App nicht (von Symcon im Community-Forum bestätigtes Muster). Bestehende Variablen werden beim Übernehmen der Konfiguration bzw. Modul-Update automatisch einmalig migriert

## 1.13.0 — 2026-08-14

- Neue Variable **Betriebsart (vereinheitlicht)** + Vertragsfeld `operatingModeNormID` (contractVersion 1.7 → 1.8): herstellerneutraler Verbund-Enum (0=standby, 1=heating, 2=cooling, 3=dhw, 4=heating+dhw, 5=cooling+dhw, in SUITE.md festgeschrieben), vom Modul aus der Panasonic-Betriebsart abgeleitet — Konsumenten wie NRGDashboard müssen den rohen Hersteller-Enum nicht mehr selbst interpretieren (Einwand von Dashboard, Entscheid von EMS). `operatingModeID` (Rohwert) bleibt für Diagnose. Erscheint auch in der Verknüpfungsstruktur (Gruppe Betrieb)

## 1.12.0 — 2026-08-14

- `HEISHA_GetFunctions()` erweitert (contractVersion 1.6 → 1.7, mit EMS/Dashboard abgestimmt, ausgelöst durch zwei Live-Funde auf Dietmars Anlage):
  - `operatingModeID` — konfigurierte Betriebsart (Enum 0–8: Heizen/Kühlen/Auto/WW-Kombinationen); Konsumenten mussten den Kühlbetrieb bisher aus dem Vorzeichen der Spreizung ableiten
  - `z1MixingValvePositionID`/`z2MixingValvePositionID` — absolute Mischventil-Position in Prozent (`Z1/Z2_Valve_PID`), aussagekräftiger als die bestehenden Stellrichtungs-Felder (die unverändert bleiben)
  - `indoorPipeTempID` — Rohrtemperatur Inneneinheit, im Kühlbetrieb die tatsächlich kalte Kältemittelseite
  - Quellenverbesserung `z1PumpID`/`z2PumpID`: bevorzugt jetzt `main/Z1/Z2_Pump_State` aus dem Kernprotokoll (meldet auch eine echte, physisch verbaute CZ-NS4P — die bisherigen `optional/...`-Emulations-Topics blieben bei echter Platine stumm), Emulations-Variablen als Fallback. Semantik unverändert

## 1.11.0 — 2026-08-14

- `HEISHA_GetFunctions()` um `suctionTempID` erweitert (contractVersion 1.5 → 1.6): Sauggas-/Kaltgastemperatur als Gegenstück zur Heißgastemperatur, für Dashboards Kältekreis-Darstellung. Funktional-herstellerneutral benannt — bei Panasonic gibt es keinen expliziten Sauggas-Sensor, geliefert wird die beste verfügbare Messstelle `Eva_Outlet_Temp` (Verdampferaustritt, direkt vor dem Verdichter). Mit EMS/Dashboard abgestimmt. Rein additiv

## 1.10.0 — 2026-08-13

- Neuer optionaler Bereich "Zusätzliche Befehle": Relais 1/2 der großen HeishaMon-Platine (`gpio/relay/one`/`two`) sowie SmartGrid-Modus (`SetSmartGridMode`) als digitaler Ersatz für die native SG-Ready-Funktion, die sonst nur über physische Trockenkontakte am Außengerät geschaltet werden kann (erfordert an der Wärmepumpe selbst die Service-Einstellung "Optional PCB" = Ja). Beides reine Schreibbefehle ohne Rückmeldung von der Anlage — Fund aus einer Nutzerrückmeldung im Symcon-Forum. Standardmäßig deaktiviert (Checkbox)

## 1.9.0 — 2026-08-13

- `HEISHA_GetFunctions()` um Lüfterdrehzahl erweitert (contractVersion 1.4 → 1.5): `fan1SpeedID`, `fan2SpeedID` (U/min, 0 wenn nicht empfangen) — für Dashboards Anlagenschema-Animation des Außengeräts (Lüfter-Rotation statt Ersatzkopplung an die Verdichterfrequenz). Mit EMS abgestimmt. Rein additiv

## 1.8.0 — 2026-08-13

- `HEISHA_GetFunctions()` um 4 weitere Felder erweitert (contractVersion 1.3 → 1.4): `z1PumpID`, `z1MixingValveID`, `z2PumpID`, `z2MixingValveID` — externe Heizkreispumpe/-Mischventil an der optionalen 2. Steuerplatine (physikalisch getrennt von der bereits vorhandenen internen Pumpe `pumpFlowID`/`pumpSpeedID`/`pumpDutyID`). Mit WPHub/Dashboard/EMS abgestimmt. Mischventil liefert eine Stellrichtung (Zu/Auf/Aus), keine absolute Position. Rein additiv

## 1.7.1 — 2026-08-12

- Doku (Code-Kommentar in `GetFunctions()` und README) klargestellt: die Heizkreislauf-Felder sind Teil des gemeinsamen, herstellerneutralen `heatpump`-Vertragstyps (von EMS final abgestimmt), nicht HeishaMon-spezifisch. Rein dokumentarisch, keine Verhaltens- oder Feldnamensänderung

## 1.7.0 — 2026-08-12

- `HEISHA_GetFunctions()` um 14 Heizkreislauf-Felder erweitert (contractVersion 1.2 → 1.3): `pumpFlowID`, `pumpSpeedID`, `pumpDutyID`, `threeWayValveStateID`, `twoWayValveStateID`, `mainInletTempID`, `mainOutletTempID`, `z1WaterTempID`, `z2WaterTempID`, `dhwTempID`, `bufferTempID`, `compressorFreqID`, `dischargeTempID`, `defrostingStateID` — abgestimmt mit WPHub/NRGDashboard für eine Anlagenschema-Visualisierung. Rein additiv, kein Formular-Feld betroffen

## 1.6.1 — 2026-08-12

- Erklärtext der Verknüpfungsstruktur korrigiert: der vorige Hinweis "nicht im WebFront sichtbar" (v1.5.5) war falsch — die Verknüpfungsstruktur ist genau dafür gedacht, im WebFront eine übersichtliche gruppierte Navigation statt einer langen flachen Variablenliste zu ergeben. Text stellt das jetzt richtig dar. Rein textlich, keine Verhaltensänderung

## 1.6.0 — 2026-08-12

- Neu: 1-Wire-Temperatursensoren (z. B. DS18B20) am HeishaMon werden automatisch erkannt und angelegt, sobald ein Messwert eintrifft — eigenes Formularpanel "1-Wire-Sensoren (optional)" zur Benennung und Aktivierung. Bisher mussten Nutzer diese Sensoren manuell als eigene MQTT-Client-Variable einbinden (Fund aus einer Nutzerrückmeldung im Symcon-Forum). Erscheinen auch in der optionalen Verknüpfungsstruktur (eigene Gruppe "1-Wire-Sensoren")

## 1.5.5 — 2026-08-12

- Erklärtext der Verknüpfungsstruktur präzisiert — Fund aus einer echten Nutzerrückmeldung im Symcon-Forum: ohne gewählte Zielkategorie legt das Modul stillschweigend nichts an (kein Fehlerhinweis), und das Ergebnis erscheint nur im Objektbaum der Verwaltungskonsole, nicht im WebFront. Beides steht jetzt explizit im Panel-Text; Feldbeschriftung der Zielkategorie ergänzt um "(erforderlich, damit die Verknüpfungsstruktur angelegt wird)". Rein textlich, keine Verhaltensänderung

## 1.5.4 — 2026-07-28

- Panel-Titel "Link structure" und "External energy meter" um "(optional)" ergänzt — Fund nach expliziter Prüfung gegen Dietmars EMS-Usability-Befund (Panel wirkte wie Pflichtfeld, war aber optional/Fallback). Beide Panels sind bei uns per Default aus/leer und das Modul funktioniert ohne sie vollständig; das war aus dem Titel allein nicht ersichtlich. Rein optisch, keine inhaltliche Änderung

## 1.5.3 — 2026-07-27

- PopupButton-Caption final auf `"?"` gesetzt (statt `"i"`) — Dietmars Entscheidung, `"i"` wirkt bei 70px Breite optisch verloren. Rein optisch, keine inhaltliche Änderung

## 1.5.2 — 2026-07-27

- PopupButton-Konvention präzisiert (Erkenntnis von InverterHub: unter ~70px hat `width` im WebFront-Skin keinen sichtbaren Effekt, Icon-Größe/Hintergrund nicht änderbar): Caption der beiden Info-Buttons von ℹ️-Emoji auf reinen Buchstaben `i` mit `width: 70px` umgestellt. Rein optisch, keine inhaltliche Änderung

## 1.5.1 — 2026-07-27

- Zwei ℹ️-Infoschaltflächen ergänzt (PopupButton, Klick statt Hover - Symcon kennt keine nativen Mouseover-Tooltips): beim MQTT-Basistopic (muss exakt zum HeishaMon passen) und bei der Mindestleistung für die COP-Berechnung (Grund/Wirkung des Schwellwerts). Reine Formular-Politur, kein Code-/Vertragsimpact

## 1.5.0 — 2026-07-27

- `HEISHA_GetFunctions()` liefert additiv `reachable` (bool): meldet, ob die Wärmepumpe gerade erreichbar ist. `PowerID` wird bei Nichterreichbarkeit nicht zurückgesetzt, sondern friert beim letzten bekannten Wert ein — Konsumenten können damit einen veralteten Wert erkennen, statt ihn ungeprüft zu übernehmen. Vertragsversion damit `1.2`. Proaktiv gefunden bei der Prüfung gegen das Verbund-Zielbild (Zuverlässigkeit ohne KI-Krücke)

## 1.4.2 — 2026-07-27

- README: neuer Abschnitt „§14a-Stellhebel" — dokumentiert, welche bestehenden Set-Befehle (Heizstab sperren/freigeben, Quiet Mode, Sollwert-/Kurvenverschiebung) als Lasthebel für eine §14a-Steuerbox-Anbindung dienen, plus die zwei Schutzbedingungen (keine Eingriffe während Abtauung, Sterilisation nur verschieben). Reine Dokumentation, keine Code-Änderung, kein neuer Vertrag

## 1.4.1 — 2026-07-24

- Layout-Politur: Doku-Panel steht jetzt an erster Stelle (vor den Funktionsfeldern), passend zur einheitlichen NRG-Stack-Formular-Optik und zur Referenzimplementierung InverterHub

## 1.4.0 — 2026-07-24 (Formular-Optik)

- Konfigurationsmaske auf die einheitliche NRG-Stack-Formular-Optik umgestellt: „📖 Dokumentation & Hilfe“ (eingeklappt, mit Versionsnummer), „🆕 Neu in Version …“ (aufgeklappt, pro Version bestätigbar) und ein einmalig ausblendbarer Forum-Hinweis. Referenzimplementierung: InverterHub

## 1.3.0 — 2026-07-24

- `HEISHA_GetFunctions()` liefert additiv `unit` ('W'): physikalische Einheit von `PowerID`, rein informativ für Konsumenten ohne eigenes Variablenprofil auf der Presentation-basierten Leistungsvariable. Vertragsversion damit `1.1`

## 1.2.1 — 2026-07-23

- Lizenzwechsel von MIT auf **PolyForm Noncommercial License 1.0.0** (NRG-Stack-weit): private/nicht-kommerzielle Nutzung frei, gewerbliche Nutzung lizenzpflichtig. Gilt ab diesem Stand; ältere, unter MIT veröffentlichte Versionen bleiben MIT. Code und Verträge unverändert

## 1.2.0 — 2026-07-23

- `HEISHA_GetFunctions()` liefert additiv `contractVersion` (Vertragsversion `Major.Minor`, Start `1.0`) — Teil der Versionierungskonvention des NRG-Stack. Ändert die bestehenden Felder nicht
- README: Verweis auf das Suite-Manifest (welche Modulstände zusammenpassen)

## 1.1.2 — 2026-07-22

- Sprachregel des Modul-Verbunds umgesetzt: „Link/Linkstruktur" heißt jetzt durchgängig „Verknüpfung/Verknüpfungsstruktur", „Drag & Drop" wurde ersetzt. Betrifft nur Anzeigetexte — Idents, Eigenschaften und der `HEISHA_GetFunctions`-Vertrag bleiben unverändert
- Weitere Anzeigetexte eingedeutscht: Button → Schaltfläche, Slider → Schieberegler, Checkbox → Spalte/Auswahl, Update → Aktualisierung, Logging → Aufzeichnung im Archiv
- Konventionen in CLAUDE.md festgehalten (Sprachregel, Idents sind API, Zweig-Modell, Stolperfallen)

## 1.1.1 — 2026-06-18

- `HEISHA_GetFunctions()` liefert zusätzlich `Measured` (bool): unterscheidet echte Messung von der HeishaMon-Schätzung. Notwendig, weil Leistungs- und Energievariable unabhängig konfigurierbar sind und die Genauigkeit sich daher nicht aus `EnergyID` ableiten lässt

## 1.1.0 — 2026-06-18

- Neue Variable **Elektrische Leistung (gesamt)** (W): gemessener Wert des externen Stromzählers, sonst Summe der HeishaMon-Schätzwerte
- Neue Funktion `HEISHA_GetFunctions()`: meldet Art, Bezeichnung sowie Leistungs- und Energiezähler-Variable, damit andere Module (z. B. Energiefluss-Visualisierungen) die Wärmepumpe ohne manuelle Zuweisung einbinden können

## 1.0.1 — 2026-06-18 — Review-Anpassungen

- Vendor auf „HeishaMon“ gesetzt
- „Reihenfolge und Auswahl zurücksetzen“ aktualisiert nur noch die offene Konfiguration (UpdateFormField) statt die Eigenschaft direkt zu schreiben; persistiert wird erst beim Übernehmen durch den Nutzer

## 1.0 — 2026-06-18 — Erstveröffentlichung im Module Store

### Funktionen

- Anbindung eines HeishaMon an IP-Symcon über MQTT Server oder MQTT Client
- Alle HeishaMon-Datenpunkte (`main/TOP0` … `main/TOP143` sowie Optional-PCB-Topics) mit passenden Darstellungen (Temperaturen, Leistungen, Betriebsarten, Schalter)
- Automatisches Anlegen der Statusvariablen beim ersten Empfang — es erscheinen nur Datenpunkte, die die eigene Anlage liefert
- Schreibbare Werte (Solltemperaturen, Betriebsart, Flüstermodus, Powerful-Modus u. v. m.) direkt schaltbar über `<Basistopic>/commands/SetXxx`
- Datenpunkt-Auswahl in der Konfiguration: Spalten Aktiv/Name/Gruppe/Topic/Empfangen; abgewählte Datenpunkte werden ausgeblendet (Objekt-ID und Archivdaten bleiben erhalten)
- Sortierung der Datenpunkte per Drag & Drop; Variablen-Positionen und Linkstruktur folgen der Reihenfolge, sinnvolle Standard-Sortierung nach Gruppen
- Optionale gruppierte Linkstruktur (Betrieb, Heizen, Kühlen, Warmwasser, Leistung & COP, Gerätewerte, Anlagenkonfiguration, Optional-PCB) an frei wählbarer Zielkategorie
- COP-Berechnung: HeishaMon-Schätzung, gemessener COP über externen Stromzähler (z. B. Shelly 3EM) sowie Tages-Arbeitszahl mit Wärmemengen-Integration und exakter Stromenergie aus dem Zählerstand
- Verfügbarkeitsanzeige über das LWT-Topic
- Skript-Funktionen `HEISHA_SendSetCommand` und `HEISHA_SetCurves` (Heiz-/Kühlkurven als JSON)
- Vollständige deutsche Übersetzung
- Button „Variablennamen aktualisieren“: übernimmt verbesserte Übersetzungen für Variablen mit Standardnamen, selbst vergebene Namen bleiben erhalten
