<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/HeishaMonTopics.php';
require_once __DIR__ . '/../libs/HeatingAutomation.php';
require_once __DIR__ . '/../libs/Schedule.php';
require_once __DIR__ . '/../libs/RoomAdvice.php';
require_once __DIR__ . '/../libs/FirmwareUpdate.php';

/**
 * HeishaMon
 *
 * Bindet einen HeishaMon (https://github.com/heishamon/HeishaMon) an Symcon an.
 * Das Modul wird unter einem MQTT Server / MQTT Client (Splitter) angelegt und
 * erzeugt fuer jedes empfangene Topic automatisch eine passende Statusvariable.
 * Schreibbare Werte werden ueber <Basistopic>/commands/SetXxx an den HeishaMon gesendet.
 *
 * Wichtig: Der Klassenname muss exakt dem "name" in der module.json entsprechen
 * und ein gueltiger PHP-Klassenname sein (keine Bindestriche).
 */
class HeishaMon extends IPSModule
{
    //Adresse und Firmware der Platine (seit 1.50.0)
    use HeishaFirmwareUpdate;

    //Einheitliche Formular-Optik (NRG-Stack-Konvention, siehe SUITE.md "Funktionspaare..."/
    //"Einheitliche Formular-Optik" Punkt 1): NEWS_VERSIONS-Array statt einzelnem NEWS_VERSION/
    //NEWS_ITEMS (verbundweite Umstellung, Dashboard/Dietmar 23.09.2026, Referenz NRGDashboard
    //Build 201) - Schluessel = Versionsnummer, newsBanner() zeigt gesammelt alles Neuere als
    //SeenNews. Die alte, ueber viele Releases gewachsene Liste bleibt als EIN Eintrag unter
    //ihrer letzten bisherigen NEWS_VERSION ('1.31.0') erhalten, neue Eintraege ab jetzt
    //bekommen ihre eigene Versionsnummer als Schluessel.
    private const NEWS_VERSIONS = [
        '1.31.0' => [
            'New: heat pumps of the K/L series and newer report invalid values in the standard power topics (e.g. -200 W). The module now automatically uses the precise power values of the firmware\'s extra data block (extra/ topics) for electrical power, thermal power and the estimated COP as soon as they arrive - previously these values were wrong on such units unless an external meter was set.',
            'New: a "🧡 About this module" panel at the very bottom of the form documents the license (PolyForm Noncommercial) and offers an optional PayPal donation link - always visible, never dismissible. The Symcon forum hint above it was restyled to match the rest of the module (dismissible panel instead of a plain row) and now links to the module\'s own discussion thread instead of the generic PHP module category.',
            'New: a "What is this module for?" panel now appears at the very top of the form, explaining in a couple of sentences what the module does and why - helpful when setting it up for the first time. Shown once, then dismissible for good.',
            'New: if MeterHub already has a meter assigned to function "heat pump", the "External energy meter" panel now suggests it automatically with a one-click "Adopt from MeterHub" button - no more manual variable search.',
            'New: the "?" help buttons next to individual fields now show the actual question they answer (e.g. "How does the short-cycle guard work?") instead of a bare "?" - you can see what a button explains before clicking it.',
            'New: the configuration form now warns when an active WPHub instance also exists - if both control the same physical heat pump (one locally via MQTT, one via the Panasonic Comfort Cloud), using both to send commands at the same time can produce contradicting settings. Display only, nothing is blocked or changed automatically.',
            'New: the short-cycle guard can now also protect cooling mode - the original guard only suppressed the heat request, which has no effect while the unit is cooling. Enable "Also protect cooling mode" in the "Energy saving rulesets" panel.',
            'New: board diagnostics - WiFi quality, uptime, MQTT reconnects, bus read quality, active rules and firmware version from the HeishaMon stats topic, as variables in the new "Board diagnostics" group.',
            'New: S0 meters connected directly to the HeishaMon board (power + energy total in kWh) are now available as datapoints - usable as source for the measured COP.',
            'New: reboot watchdog - after a prolonged MQTT outage the module can restart the HeishaMon board via its /reboot endpoint. See "Reboot watchdog" panel.',
            'New: energy saving rulesets - the module can deploy a parameterized short-cycle guard directly to the HeishaMon board, where it keeps running even without WiFi/Symcon. See "Energy saving rulesets" panel.',
            'New: energy saving check - the module assesses the received unit settings (DHW target, backup heater enables, heating curve, cycling) against reference values. See "Energy saving check" panel.',
            'New: monitoring datapoints (power, temperatures, COP, defrost, compressor starts) are now archived automatically for time-series tiles - see "Archiving" panel to opt out.',
            'New: optional extra commands (large board relays, SmartGrid mode as a digital SG ready replacement) - see "Extra commands" panel.'
        ],
        '1.32.0' => [
            'New: the manually linked external power meter (for measured COP / performance factor) now has a selectable unit (Watt or Kilowatt) next to it. A meter reporting kilowatts was previously read as watts, making the reported electrical power, measured COP and daily performance factor wrong by a factor of 1000. Default stays Watt, matching prior behavior.'
        ],
        '1.33.0' => [
            'Change: automatic archiving of the monitoring datapoints is now off by default - previously it logged right away, a user should decide this deliberately instead of having to opt out afterwards. Enable "Archive monitoring datapoints automatically" in the "Archiving" panel if you want it.',
            'Fix: the datapoint list in the configuration form now always shows the order the variables actually have - if you reorder them from outside this module (e.g. by dragging in the console object tree), the form used to overwrite that on the next Apply even without touching the list yourself. It now keeps whatever order is really there.',
            'Fix: "Adopt from MeterHub" now only fills in the open form (as with "Reset order and selection") instead of also saving the properties directly - the previous combination could silently lose the filled-in values, since applying properties reloads the form.'
        ],
        '1.34.0' => [
            'Change: a meter MeterHub already has assigned to function "heat pump" is now used automatically for the measured COP - no click needed, and the module keeps following later changes to that assignment instead of a one-time snapshot. A status line in the "External energy meter" panel shows what is actually in effect; your own meter selection (now in a collapsed "Use your own meter instead" section) always takes priority over MeterHub.'
        ],
        '1.35.0' => [
            'New: heating automation (optional, panel "Heating automation"). Switches only the room heating on and off - never the whole heat pump, hot water keeps running - from the outside temperature (short and long mean, hysteresis, lock time) and optionally your room temperatures. Frost protection always wins, missing data keeps the heating on. Off by default; it only acts once you switch the new variable "Heating automation" on, and switching it off restores the heating.',
            'New: optional cooling in the automation, only with a dew point (or humidity) source: it starts only if the lowest cooling target of the heating curve stays above the dew point plus a safety margin and stops at once when the flow temperature falls below it.',
            'New: the automation finds its sources on its own - humidity sensors of the rooms (outdoor and soil moisture excluded, highest value counts) and one temperature sensor per room of the Raumstruktur module (outdoor and unheated rooms excluded, at least three rooms, median). Your own selection always overrides; the exclusion list of room and sensor names can be edited in the form, and status lines show what applies.',
            'New: after every operating mode command the module reads the mode back and retries up to three times - the unit never acknowledges commands itself. If someone changes the operating mode from outside (e.g. in the dashboard), the automation accepts that and waits for the lock time; only frost protection acts immediately.'
        ],
        '1.35.1' => [
            'Fix: after a restart of Symcon the measured-COP variables (COP measured, heat energy today, energy consumption today, performance factor today) could be deleted when MeterHub was not instantiated yet at that moment. The module now waits until Symcon is fully started before deciding about them and only then picks up the MeterHub meter.',
            'Fix: the on/off displays of boolean values (e.g. Online/Offline) used a color key that only enumerations know. Symcon 9.1 refused to create the instance because of it. Existing variables are converted automatically.'
        ],
        '1.36.0' => [
            'New: price block for dynamic electricity tariffs (optional, in the "Heating automation" panel). In the most expensive hours of the day the automation can pause the room heating (hot water is not touched), so the heat pump does not run exactly then. The price curve is found automatically (Tibber Grid Rewards, Börsenpreis) or taken from your own price variable. A block only starts when the rooms have a reserve, the daily number of blocks is not reached and frost protection is not active; it ends when the price drops, after the maximum duration or when the rooms get too cold.',
            'New: if you enter the usable capacity of your battery, no block happens while the battery (state of charge from InverterHub or your own variable, above its reserve) can carry the heat pump through the expensive hours anyway.'
        ],
        '1.37.0' => [
            'New: the price block now asks EMS (if installed) whether grid import would arise without the heat pump block - EMS knows PV forecast, battery plan, prices and reserve. If the PV system or the battery carries the load anyway, there is no block. Nothing to enter; the simple battery check from 1.36.0 only remains as fallback when EMS is missing or has no answer. The reason text shows what EMS expects (avoided grid import and price).'
        ],
        '1.38.0' => [
            'New: the shift of the heating and cooling request (the "-5 to +5 K" setting, i.e. ECO and comfort) now reports its limits and presets - ECO -5, normal 0, comfort +5 - so a dashboard can offer quick buttons and a slider without numbers of its own. The module version reports interface version 1.15.'
        ],
        '1.39.0' => [
            'New: weekly time schedule for ECO / normal / comfort (the shift of the heating and cooling request, zone 1 and zone 2, heating and cooling) and for the quiet mode level (optional, panel "Time schedule for ECO / comfort and quiet mode"). The heat pump cannot store such a schedule, so the module runs it: it sends a value only when the planned value changes, reads it back, repeats it up to three times, and leaves a value you changed by hand alone until the next switching time. The graphical editor is in the heat pump monitor of the NRGDashboard. Off by default; a channel takes part only when you enable it in the schedule.'
        ],
        '1.39.1' => [
            'Fix: while the instance reloads (for example during a module update) a received message could stop with an error in the log ("InstanceInterface is not available"). Messages in that short window are now skipped and processed normally afterwards.'
        ],
        '1.39.2' => [
            'New: the time schedule now remembers since when a channel is in its current state ("changed by hand", "fault") and writes a line to the log when a channel changes to it - so you can see when the planned value was overwritten. A new action "apply the schedule again now" ends a manual change at once and applies the planned value for the current time.',
            'Fix: if the heat pump had not reported the value yet when the schedule sent a command, a value reported later could be mistaken for a manual change. The command is now sent again in that case.'
        ],
        '1.39.3' => [
            'New: the interface of the time schedule and of the heating automation now also reports when the last rejected change happened ("lastErrorAt"), so a failed attempt is not mistaken for a permanent problem. The next valid change clears the message.'
        ],
        '1.39.4' => [
            'Fix: the value ranges of the sliders now always have the type of their variable (whole numbers for integer values, decimal numbers for decimal values such as the hot water target temperature). Before, Symcon could log the warning "The parameter MAX has the wrong type" when creating the variable.'
        ],
        '1.39.5' => [
            'Fix: values that are only displayed and cannot be changed (for example the standardized operating mode, the heating automation state and read-only status values such as the heating mode) are now shown as value display with a text for each value instead of a selection. Symcon does not allow a selection for variables without an action: they could not be edited in the console and the archive could not be switched on.'
        ],
        '1.39.6' => [
            'Fix: since version 1.39.5 the read-only status values (for example the standardized operating mode, the heating automation state and the heating mode) showed a bare number instead of text. They show the text for each value again.'
        ],
        '1.40.0' => [
            'New: you can now choose the layout of the configuration form: in the new panel "Form layout" you set for each area (1-Wire, link structure, energy meter, heating automation, time schedule and so on) whether it is expanded, collapsed or hidden when the form opens, and at which position it stands. Hidden areas keep their settings and keep working. Nothing changes until you choose something.'
        ],
        '1.40.1' => [
            'Fix: the display of a variable (icon, decimals, unit, colors, labels) belongs to you: the module no longer resets it when you apply the configuration. An invalid display left behind by an older version is repaired once; everything else stays as you set it.',
            'Change: Symcon translates the configuration form itself, so the module no longer translates its fixed form texts; "IP-Symcon" is now simply called "Symcon" in all texts, and the English README (README.en.md) is new. The evaporator outlet temperature now has a clearer English name.'
        ],
        '1.41.0' => [
            'New: the EMS can now ask the heat pump for a hot water boost when there is surplus power (optional, off by default; panel "EMS hot water boost"). The module starts the run with the hot water command of the unit only if the operating mode includes hot water, no defrosting or legionella protection is running, the hot water is still clearly below its target and the minimum interval and daily limit allow it; it never changes setpoints or curves. The new variable "Hot water boost (EMS)" shows the real state of the unit.'
        ],
        '1.41.1' => [
            'Fix: a request of the EMS for a hot water boost that cannot start right away (for example because the hot water is still close to its target) is now kept by the module for two hours by default. The module starts the run itself as soon as the conditions are met, within the minimum interval and the daily limit; switching the variable off or taking back the enable clears the request.'
        ],
        '1.42.0' => [
            'New: the daily values are now split into heating, hot water and standby: heat energy and electrical energy per operating mode and a separate performance factor for heating and for hot water (only with an energy meter, as for the performance factor today). The electrical energy is assigned to hot water while the compressor runs with the 3-way valve on hot water, to heating while it runs otherwise, and to standby while it stands still.'
        ],
        '1.43.0' => [
            'New: room-guided shift (optional, off by default, in the "Time schedule" panel). A slow controller adds an offset to the planned heating shift of the schedule: if the rooms are warmer than the target on average over 24 hours, the offset is lowered by 1 K, if they are colder, it is raised by 1 K, at most once per hold time (24 hours by default) and within a limit (3 K by default). The time schedule applies the result with its usual check, so only a few changes a day reach the heat pump.'
        ],
        '1.43.1' => [
            'New: the interface for other modules (EMS, dashboard) now describes itself: HEISHA_GetFunctions() additionally reports contractType, failsafeSec (maximum duration of the hot water boost, 0 without release), failsafeMode ("maxDuration": a one-time request, the consumer does not rewrite) and lastSeenAt (time of the last message of the heat pump). New guide "Connect your own heat pump module to the NRG-Stack" (EIGENES_WAERMEPUMPEN_MODUL.md). The store now shows the release date.'
        ],
        '1.44.0' => [
            'New: support for the HeishaMon firmware 4.3/4.4. New optional data points (data point list): actual quiet and powerful mode, activity of zone 1 and 2, heating water target including buffer delta, rated capacity and type of the heat pump, defrost signal and the maximum times for room heating and DHW heat-up. 45 further read-back values of the installer menus can be switched on in the list, they are off by default. New commands for newly created variables: quiet mode schedule on/off, sterilization temperature and holding time, switch-over temperatures heating/cooling, maximum room heating and DHW heat-up times. The relays and, optionally, the five extra GPIOs of the large board are now read back from the board; new button "Reset the fault code of the heat pump". The time schedule says when board rules overwrite a shift value. The module is shown as "NRG-Stack HeishaMon" in the object tree. If the topic group "Installer settings" of a firmware 4.4 board is switched off, the form says so and links to the firmware page.'
        ],
        '1.45.0' => [
            'New: the solar heat of the shading (NRG-Stack Verschattung 0.11, contract shading 1.1) can lower the shift of the heating channels by 1 to 2 K while the sun heats the house strongly (optional, off by default). With a fast heating the current value counts, with a slow heating the expectation for the next hours. The module only reads; if the shading is missing or outdated, the rooms are cool or the heating is not running, the plan applies unchanged.'
        ],
        '1.46.0' => [
            'New: the solar heat of the shading is now switched with the variable "Use the solar heat of the shading" (shown next to the time schedule) instead of the check box in the form, so the shading wizard can offer to switch it on after your click; a check box set in version 1.45.0 is taken over once. New interface HEISHA_GetSolarAssist() reports whether the function is available and switched on, the reaction of the heating and the current lowering. The solar heat only needs the time schedule to be switched on.'
        ],
        '1.47.0' => [
            'New: optional heating curve advice (off by default): the module compares the 24 hour mean of the room temperature with the target room temperature and suggests how the heating curve of zone 1 could be changed (or the shift "Normal" in the schedule), shown in the form and in the variable "Heating curve advice". It only calculates and never writes into the heat pump.'
        ],
        '1.47.1' => [
            'Fix: the heating curve advice now starts its measurement anew after a change of the room-guided shift, the schedule or the heating curve, so an already applied change is no longer counted twice; the variable "Heating curve advice" is no longer empty before the first measurement.'
        ],
        '1.48.0' => [
            'New: optional room advice (off by default): for every heated room of Raumstruktur the module compares the 24 hour mean of the room temperature with a target per room and says what to do at the thermostats (set them higher or lower, check radiator and valve), and names thermostats that are unreachable, low on battery or set differently. It only shows the advice and never writes to thermostats or heat pump.',
            'Change: the automatically found room temperatures now count several sensors per room (median per room, then over the rooms), and rooms without a heating surface, unheated rooms and outdoor areas as entered in Raumstruktur are left out.'
        ],
        '1.49.0' => [
            'New: the room-guided shift can measure every room against its thermostat (off by default). Rooms you keep cooler no longer drive the heating up; a floor-area share decides whether the offset is raised or lowered, and the curve advice rests meanwhile. Assign the thermostats in Raumstruktur or in the panel "Room advice".'
        ],
        '1.49.1' => [
            'Fix: in the guidance by thermostats, warmth above the target (for example at night with a lowered setpoint) no longer makes up for a shortfall during the day.'
        ],
        '1.50.0' => [
            'New: the module takes over the address the HeishaMon board reports itself, so the reboot watchdog and the ruleset upload keep working when the router gives the board another address.',
            'New: panel "Firmware of the HeishaMon board": check GitHub for a new firmware and install it on the board at the push of a button (optional daily check, off by default).'
        ],
        '1.50.1' => [
            'Fix: installing a firmware from version 1.50.0 froze the board until it was powered off. The module now sends the file first and the checksum second, like the firmware page of the board.'
        ],
        '1.50.2' => [
            'Fix: with an MQTT base topic containing a slash (for example Verbindungen/wp) nothing was received.'
        ],
        '1.51.0' => [
            'New: the button "Find base topic" at the top of the form searches the MQTT server of Symcon for your HeishaMon and enters its base topic; the line below shows whether data is arriving.'
        ]
    ];
    //Der eigene Vorstellungs-Thread, live im Forum bestaetigt (14.09.2026) - vorher stand hier
    //ein Platzhalter auf die allgemeine Modul-Kategorie.
    private const FORUM_URL = 'https://community.symcon.de/t/modul-nrg-stack-heishamon-panasonic-aquarea-waermepumpe-in-ip-symcon/143993';

    //Wortlaut/Struktur verbundweit identisch ("Variante A"), SUITE.md "Einheitliche
    //Formular-Optik" Punkt 5. LICENSE_URL zeigt auf `beta`, nicht `main` - main traegt noch
    //die alte MIT-Lizenz (Store-Uebernahme steht noch aus), beta bereits PolyForm (geprueft
    //14.09.2026: git show origin/beta:LICENSE).
    private const LICENSE_URL = 'https://github.com/DG65/NRGHeishaMon/blob/beta/LICENSE';
    private const PAYPAL_URL = 'https://paypal.me/DietmarGureth';

    //Verbund-Fund 13.09.2026 (ChargerHub/WPHub): WPHub kann dieselbe Panasonic-Waermepumpe
    //parallel ueber die Comfort Cloud ansteuern. Rein informative, gegenseitige Warnung
    //(WPHub spiegelt denselben Check auf uns) - kein Blockieren, da die Geraeteidentitaet
    //nicht zuverlaessig automatisch beweisbar ist (kein gemeinsames Seriennummernfeld).
    private const WPHUB_MODULE_GUID = '{5BE429EA-3AAD-4A8B-85DE-5778CCA2E6BC}';

    //MeterHub-Modul-GUID (DG65/NRGMeterHub) - fuer die optionale Autozuordnung des externen
    //Stromzaehlers, 1:1 nach WPHubs Vorbild (meterHubHeatpumpAssignment()), von EMS bestaetigt.
    private const METERHUB_MODULE_GUID = '{BAB8E05C-9150-43B9-9F2B-E5215FA54F0A}';

    //MQTT-Server von Symcon: nur er bietet die Liste der gespeicherten (retained) Nachrichten fuer "Basistopic suchen"
    private const MQTT_SERVER_GUID = '{C6D2AEB3-6E1F-4B2E-8E69-3A1A00246850}';

    //Bis zu diesem Alter gelten Daten als aktuell (die Platine sendet mindestens alle fuenf Minuten)
    private const DATA_FRESH_SECONDS = 600;

    public function Create()
    {
        //Never delete this line!
        parent::Create();

        $this->RegisterPropertyString('MQTTTopic', 'panasonic_heat_pump');
        $this->RegisterPropertyBoolean('DebugUnknownTopics', false);

        //Formular-Hinweise: "Wozu dieses Modul?" (einmalig, ganz oben) + "Neu in Version"
        //(pro Version bestaetigt) + Forum-Hinweis (einmalig)
        $this->RegisterAttributeBoolean('PurposeIntroGone', false);
        $this->RegisterAttributeString('SeenNews', '');
        $this->RegisterAttributeBoolean('ForumHintDismissed', false);

        //Auswahl der gewuenschten Datenpunkte (leer = alle aktiv)
        $this->RegisterPropertyString('VariableList', '[]');
        $this->RegisterAttributeString('SeenTopics', '[]');

        //Optionale, gruppierte Linkstruktur (nach Vorbild des Tessie-Moduls)
        $this->RegisterPropertyBoolean('CreateLinks', false);
        $this->RegisterPropertyInteger('LinksLocation', 0);

        //1-Wire-Temperatursensoren (z.B. DS18B20) am HeishaMon: dynamisches Topic pro
        //Sensoradresse, daher eigene Erkennungs-/Benennungsliste statt der festen TopicMap
        $this->RegisterPropertyString('OneWireSensors', '[]');
        //Formular: Aufbau (SUITE.md Einheitliche Formular-Optik 3a): je Fachpanel Aufklapp-Zustand und Position
        $this->RegisterPropertyString('FormLayout', '[]');
        $this->RegisterAttributeString('SeenOneWire', '[]');

        //Zusaetzliche, reine Schreibbefehle ohne Rueckmeldung von der Waermepumpe (SmartGrid-
        //Modus, Relais der grossen Platine) - optional, da nicht jede Anlage das unterstuetzt
        $this->RegisterPropertyBoolean('EnableExtraCommands', false);
        //Zustand der fuenf Zusatz-GPIOs der grossen Platine (Firmware 4.3 und neuer, nur lesen) - optional
        $this->RegisterPropertyBoolean('EnableExtraGpio', false);

        //Automatische Archivierung der Monitoring-Datenpunkte (fuer Zeitreihen-Kacheln wie
        //NRGDashboardWPMonitor). Attribut merkt sich einmal aktivierte Variablen, damit
        //eine spaetere Nutzer-Abwahl im Archiv-Handler nicht wieder ueberschrieben wird.
        //Store-Review-Fund (28.09.2026): Standard war 'automatisch an' - ein Nutzer sollte
        //selbst entscheiden, ob geloggt wird, nicht nachtraeglich abwaehlen muessen.
        $this->RegisterPropertyBoolean('ArchiveMonitoring', false);
        $this->RegisterAttributeString('ArchivedIdents', '[]');

        //Energiespar-Regelwerke: Upload kuratierter Vorlagen auf die HeishaMon-Platine
        //(laufen dort autonom weiter, auch wenn WLAN/IPS ausfallen)
        $this->RegisterPropertyString('DeviceIP', '');
        $this->RegisterPropertyInteger('GuardOffMinutes', 45);
        $this->RegisterPropertyInteger('GuardMinOutsideTemp', 2);
        $this->RegisterPropertyBoolean('GuardCoolingEnabled', false);
        $this->RegisterPropertyInteger('GuardMaxOutsideTempCool', 30);

        //Neustart-Watchdog: stoesst nach laengerem MQTT-Ausfall einen Platinen-Neustart
        //ueber den /reboot-Endpunkt der Firmware an (hilft, wenn MQTT haengt, aber der
        //Webserver noch antwortet - bei komplettem Netzverlust greift die Firmware-eigene
        //Reconnect-Logik). Cooldown gegen Neustart-Schleifen.
        $this->RegisterPropertyBoolean('RebootWatchdog', false);
        $this->RegisterPropertyInteger('RebootWatchdogMinutes', 10);
        $this->RegisterAttributeInteger('OfflineSince', 0);
        //Zuletzt uebernommenes Basistopic und seit wann: aeltere Werte zaehlen in der Statuszeile nicht als Empfang
        $this->RegisterAttributeString('ActiveTopic', '');
        $this->RegisterAttributeInteger('TopicSince', 0);
        //Stand der Darstellungs-Reparatur bestehender Variablen (siehe presentationRepairDue())
        $this->RegisterAttributeInteger('PresentationSchema', 0);
        $this->RegisterAttributeInteger('LastRebootAttempt', 0);
        $this->RegisterTimer('RebootWatchdog', 0, 'HEISHA_CheckRebootWatchdog($_IPS[\'TARGET\']);');
        $this->registerFirmwareUpdate();

        //COP / Arbeitszahl: externe Messung ueber Stromzaehler (z.B. Shelly 3EM, Phase der Waermepumpe)
        $this->RegisterPropertyInteger('PowerVariable', 0);
        //Einheit von PowerVariable (26.09.2026, Dashboard-Fund analog NRGDashboard-Forum-Fund
        //somm: eine frei gewaehlte Variable kann Kilowatt statt Watt liefern, das Modul kannte
        //nur Watt). Vorgabe "W" aendert am bisherigen Verhalten nichts.
        $this->RegisterPropertyString('PowerVariableUnit', 'W');
        $this->RegisterPropertyInteger('EnergyVariable', 0);
        $this->RegisterPropertyFloat('COPMinPower', 100);

        //Persistente Zwischenstaende der Tagesberechnung (ueberleben einen IPS-Neustart)
        $this->RegisterAttributeString('CurrentDay', '');
        $this->RegisterAttributeFloat('EnergyCounterBase', -1);
        $this->RegisterAttributeFloat('HeatWhToday', 0);
        //Aufschluesselung der Tageswerte nach Heizen / Warmwasser / Bereitschaft (seit 1.42.0)
        $this->RegisterAttributeFloat('SplitSpaceHeatWh', 0);
        $this->RegisterAttributeFloat('SplitDhwHeatWh', 0);
        $this->RegisterAttributeFloat('SplitSpaceElKwh', 0);
        $this->RegisterAttributeFloat('SplitDhwElKwh', 0);
        $this->RegisterAttributeFloat('SplitStandbyElKwh', 0);
        $this->RegisterAttributeFloat('SplitCounterLast', -1);
        $this->RegisterAttributeInteger('LastIntegration', 0);

        $this->RegisterTimer('COPUpdate', 0, 'HEISHA_UpdateCOPCalculation($_IPS[\'TARGET\']);');

        //Heizungs-Automatik (nur Heizbetrieb ein/aus, optional Kuehlen mit Taupunkt-Schutz)
        $this->registerHeatingAutomation();
        $this->registerSchedule();
        $this->registerEmsRun();

        $this->RegisterVariableBoolean('Reachable', $this->Translate('Reachable'), $this->reachablePresentation(), 0);
    }

    /**
     * Options-Schluessel haengen von der Darstellung ab (Symcon-Doku, geprueft 18.10.2026,
     * Store-Review): Wertanzeige (VALUE_PRESENTATION, auch bool) kennt ColorActive + ColorValue,
     * Aufzaehlung (ENUMERATION) kennt NUR Color. Ein falscher Schluessel bricht das Anlegen der
     * Instanz ab (Symcon 9.1) bzw. stuerzt die Mobile-App ab.
     */
    private function reachablePresentation(): array
    {
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'OPTIONS'      => json_encode([
                [
                    'Value'       => true,
                    'Caption'     => 'Online',
                    'IconActive'  => false,
                    'IconValue'   => '',
                    'ColorActive' => true,
                    'ColorValue'  => 65280
                ],
                [
                    'Value'       => false,
                    'Caption'     => 'Offline',
                    'IconActive'  => false,
                    'IconValue'   => '',
                    'ColorActive' => true,
                    'ColorValue'  => 16711680
                ]
            ])
        ];
    }

    /**
     * Repariert die Reachable-Darstellung bestehender Installationen, falls sie ungueltig ist (einmalig, siehe
     * presentationRepairDue()). Die Variable entsteht in Create(), dort greift die Korrektur fuer Bestandsanlagen nie.
     */
    private function maintainReachablePresentation()
    {
        $variableID = @$this->GetIDForIdent('Reachable');
        if ($variableID === false) {
            return;
        }
        $this->repairPresentation($variableID, VARIABLETYPE_BOOLEAN, $this->reachablePresentation());
    }

    public function Destroy()
    {
        //Never delete this line!
        parent::Destroy();
    }

    public function GetConfigurationForm()
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);

        //Zeilen in der Reihenfolge, die die Variablen TATSAECHLICH im Objektbaum haben (Store-
        //Review-Fund 28.09.2026, siehe reconcileOrderWithLivePositions()), nicht blind in der
        //zuletzt gespeicherten - Versionsnummer im Doku-Panel
        $this->patchFormElement($form['elements'], 'VariableList', function (&$element) {
            $order = $this->reconcileOrderWithLivePositions(
                $this->getOrderedTopics(),
                fn ($topic) => HeishaMonTopics::identFromTopic($topic)
            );
            $element['values'] = $this->buildVariableListRows($order, $this->getSelectionMap());
        });
        $this->patchFormElement($form['elements'], 'OneWireList', function (&$element) {
            $order = $this->reconcileOrderWithLivePositions(
                $this->getOrderedOneWireAddresses(),
                fn ($address) => 'OneWire_' . $address
            );
            $element['values'] = $this->buildOneWireListRows($order);
        });
        $this->patchFormElement($form['elements'], 'DocsPanel', function (&$element) {
            $element['caption'] = $this->Translate('📖  Documentation & help') . ' (' . $this->moduleVersion() . ')';
        });
        $this->patchFormElement($form['elements'], 'EnergyCheckPanel', function (&$element) {
            $items = [[
                'type'    => 'Label',
                'caption' => 'Assessment of the received unit settings against reference values from the documented HeishaMon example rulesets and the Panasonic service manual. Display only - nothing is changed. These are service settings of the heat pump: adjust them deliberately, when in doubt with your installer.'
            ]];
            foreach ($this->buildEnergySavingFindings() as $finding) {
                $items[] = ['type' => 'Label', 'caption' => $finding[0] . ' ' . $finding[1]];
            }
            $element['items'] = $items;
        });

        //Fachpanels nach "Formular: Aufbau" ordnen und das Aufbau-Panel dahinter setzen (SUITE.md 3a)
        $this->applyFormLayout($form['elements']);

        //Forum-Hinweis am Ende, solange nicht bestaetigt
        $forumHint = $this->buildForumHint();
        if ($forumHint !== null) {
            $form['elements'][] = $forumHint;
        }

        //"Ueber dieses Modul" ganz unten, NACH dem Forum-Hinweis - anders als die anderen
        //Hinweis-Panels bewusst NICHT dismissible (SUITE.md "Einheitliche Formular-Optik" Punkt 5).
        $form['elements'][] = $this->buildLicenseHint();

        //Neue Firmware fuer die Platine, unterhalb von "Neu in Version"
        $updateHint = $this->buildFirmwareUpdateHint();
        if ($updateHint !== null) {
            array_unshift($form['elements'], $updateHint);
        }

        //Firmware-Hinweis (Installateur-Topics aus), unterhalb von "Neu in Version"
        $firmwareHint = $this->buildFirmwareHint();
        if ($firmwareHint !== null) {
            array_unshift($form['elements'], $firmwareHint);
        }

        //"Neu in Version" ganz oben, solange die aktuelle Version nicht bestaetigt wurde
        $newsPanel = $this->buildNewsPanel();
        if ($newsPanel !== null) {
            array_unshift($form['elements'], $newsPanel);
        }

        //"Wozu dieses Modul?" noch davor - Zweck-Einfuehrung, einmalig dismissible, nicht
        //versioniert (SUITE.md "Einheitliche Formular-Optik" Punkt 0, Referenz MeterHub).
        $purposeIntro = $this->buildPurposeIntro();
        if ($purposeIntro !== null) {
            array_unshift($form['elements'], $purposeIntro);
        }

        //Warnung vor moeglicher Doppelsteuerung ganz oben (noch vor "Neu in Version") -
        //Sicherheitshinweis, kein Release-Hinweis, daher ausserhalb der ueblichen Reihenfolge.
        $crossModuleWarning = $this->buildWPHubOverlapWarning();
        if ($crossModuleWarning !== null) {
            array_unshift($form['elements'], $crossModuleWarning);
        }

        //MeterHub-Verbindung live sichtbar machen (SUITE.md "Verbund-Verbindungen im Formular
        //sichtbar machen", 21.09.2026, EMS-Fund 29.09.2026): frisch berechnet bei jedem
        //Formular-Aufbau, kein einmaliges Uebernehmen-in-Property mehr - das Modul folgt damit
        //spaeteren Aenderungen der MeterHub-Zuordnung, statt eine veraltete Kopie zu behalten.
        [$heatAutoLine, $heatAutoColor] = $this->heatAutoStatusLine();
        $this->patchFormElement($form['elements'], 'HeatAutoStatus', function (&$element) use ($heatAutoLine, $heatAutoColor) {
            $element['caption'] = $heatAutoLine;
            $element['color'] = $heatAutoColor;
        });

        $connectionLine = $this->connectionStatusLine();
        $this->patchFormElement($form['elements'], 'ConnectionStatus', function (&$element) use ($connectionLine) {
            $element['caption'] = $connectionLine;
        });

        $boardAddressLine = $this->boardAddressLine();
        $this->patchFormElement($form['elements'], 'BoardAddressStatus', function (&$element) use ($boardAddressLine) {
            $element['caption'] = $boardAddressLine;
        });
        $firmwareStatusLine = $this->firmwareStatusLine();
        $this->patchFormElement($form['elements'], 'FirmwareStatus', function (&$element) use ($firmwareStatusLine) {
            $element['caption'] = $firmwareStatusLine;
        });

        $schedLine = $this->ReadPropertyBoolean('SchedEnabled')
            ? '🗓️ ' . (string) (@$this->GetIDForIdent('Sched_Status') !== false ? GetValue(@$this->GetIDForIdent('Sched_Status')) : '')
            : $this->Translate('ℹ️ The time schedule is not used. Enable it above.');
        $this->patchFormElement($form['elements'], 'SchedStatus', function (&$element) use ($schedLine) {
            $element['caption'] = $schedLine;
        });
        $roomShiftLine = $this->roomShiftStatusLine();
        $this->patchFormElement($form['elements'], 'RoomShiftStatus', function (&$element) use ($roomShiftLine) {
            $element['caption'] = $roomShiftLine;
        });
        $roomShiftSolarLine = $this->roomShiftSolarStatusLine();
        $this->patchFormElement($form['elements'], 'RoomShiftSolarStatus', function (&$element) use ($roomShiftSolarLine) {
            $element['caption'] = $roomShiftSolarLine;
        });
        $curveAdviceLine = $this->curveAdvisorStatusLine();
        $this->patchFormElement($form['elements'], 'CurveAdvisorStatus', function (&$element) use ($curveAdviceLine) {
            $element['caption'] = $curveAdviceLine;
        });
        $this->patchRoomAdvisorForm($form['elements']);
        $emsRunLine = $this->emsRunStatusLine();
        $this->patchFormElement($form['elements'], 'EmsRunStatus', function (&$element) use ($emsRunLine) {
            $element['caption'] = $emsRunLine;
        });
        $priceLine = $this->heatAutoPriceStatusLine();
        $batteryLine = $this->heatAutoBatteryStatusLine();
        $this->patchFormElement($form['elements'], 'HeatAutoPriceStatus', function (&$element) use ($priceLine) {
            $element['caption'] = $priceLine;
        });
        $this->patchFormElement($form['elements'], 'HeatAutoBatteryStatus', function (&$element) use ($batteryLine) {
            $element['caption'] = $batteryLine;
        });
        [$roomsLine, $humidityLine] = $this->heatAutoSourceStatusLines();
        $this->patchFormElement($form['elements'], 'HeatAutoRoomsStatus', function (&$element) use ($roomsLine) {
            $element['caption'] = $roomsLine;
        });
        $this->patchFormElement($form['elements'], 'HeatAutoHumidityStatus', function (&$element) use ($humidityLine) {
            $element['caption'] = $humidityLine;
        });

        [$statusLine, $statusColor] = $this->meterHubLinkStatusLine();
        $this->patchFormElement($form['elements'], 'MeterHubLinkStatus', function (&$element) use ($statusLine, $statusColor) {
            $element['caption'] = $statusLine;
            $element['color'] = $statusColor;
        });
        $this->patchFormElement($form['elements'], 'MeterHubOverridePanel', function (&$element) {
            $element['expanded'] = !$this->meterHubAutomaticActive();
        });

        return json_encode($form);
    }

    /**
     * Sucht ueber alle installierten MeterHub-Instanzen nach einer Funktionszuordnung
     * "Waermepumpe" (Vertrag MHUB_GetFunctions($id), Feld 'function' === 'heatpump' -
     * MeterHub fuehrt dafuer bereits ein festes Vokabular, siehe dessen eigene Doku). Rein
     * lesend, MeterHub ist optional (function_exists-Wache) und HeishaMon aendert an dessen
     * Zuordnung nichts. Liefert die erste gefundene Zuordnung mit mindestens einer Groesse
     * (Leistung oder Energie) als ['powerID','energyID','label'], oder null, wenn kein
     * MeterHub installiert ist oder keine Waermepumpe zugeordnet wurde. 1:1 nach WPHubs
     * Vorbild (meterHubHeatpumpAssignment()), von EMS bestaetigt (13.09.2026).
     */
    private function meterHubHeatpumpAssignment(): ?array
    {
        if (!function_exists('MHUB_GetFunctions') || !function_exists('IPS_GetInstanceListByModuleID')) {
            return null;
        }
        try {
            $instances = @IPS_GetInstanceListByModuleID(self::METERHUB_MODULE_GUID);
            if (!is_array($instances)) {
                return null;
            }
            foreach ($instances as $instanceID) {
                $raw = @MHUB_GetFunctions((int) $instanceID);
                $data = is_string($raw) ? json_decode($raw, true) : null;
                if (!is_array($data) || !isset($data['assignments']) || !is_array($data['assignments'])) {
                    continue;
                }
                foreach ($data['assignments'] as $a) {
                    if (!is_array($a) || ($a['function'] ?? '') !== 'heatpump') {
                        continue;
                    }
                    $powerID = (int) ($a['powerID'] ?? 0);
                    $energyID = (int) ($a['energyImportID'] ?? 0);
                    if ($powerID <= 0 && $energyID <= 0) {
                        continue;
                    }
                    return [
                        'powerID'  => $powerID,
                        'energyID' => $energyID,
                        'label'    => (string) ($a['label'] ?? $this->Translate('Heat pump'))
                    ];
                }
            }
        } catch (\Throwable $e) {
            $this->SendDebug('MeterHub-Erkennung', $e->getMessage(), 0);
        }
        return null;
    }

    /**
     * Uebernimmt eine per meterHubHeatpumpAssignment() gefundene Zuordnung in die OFFENE
     * Konfigurationsmaske - ausschliesslich auf Klick der Formular-Schaltflaeche, nie
     * automatisch im Hintergrund (gleiches Prinzip wie AckNews/DismissForumHint). Setzt
     * bewusst KEINE Properties und ruft KEIN ApplyChanges auf (Store-Review-Fund 28.09.2026):
     * IPS_ApplyChanges laedt das Formular neu, wodurch die direkt danach abgesetzten
     * UpdateFormField-Aufrufe ins Leere liefen. Stattdessen nur die offene Maske
     * vorausfuellen (wie ResetVariableList()) - der Nutzer prueft und klickt selbst
     * "Aenderungen uebernehmen".
     */
    /**
     * Wer liefert Leistung/Energiezaehler: eigene Wahl (PowerVariable/EnergyVariable) hat
     * Vorrang, sonst automatisch die MeterHub-Zuordnung "Waermepumpe" - bei jedem
     * ApplyChanges/Formular-Aufbau FRISCH aufgeloest, nie einmalig in eine Property kopiert
     * (SUITE.md "Verbund-Verbindungen im Formular sichtbar machen", 21.09.2026: eine Kopie
     * wuerde spaeteren Aenderungen der MeterHub-Zuordnung nicht mehr folgen). Ersetzt die
     * frueheren AdoptMeterHubAssignment()/MeterHubSuggestion-Buttons - es gibt nichts mehr zu
     * "uebernehmen", die Verbindung wirkt automatisch.
     */

    /**
     * Entfernter Formular-Knopf (v1.34.0) - MeterHub wird seither automatisch genutzt, ohne
     * Uebernehmen. Bleibt als wirkungsloser Deprecation-Hinweis stehen (Migrationsvergleich:
     * eine oeffentliche Funktion darf nicht ersatzlos verschwinden, auch wenn sie nie als
     * Skript-Befehl dokumentiert war - siehe CLAUDE.md "Idents sind API").
     */
    public function AdoptMeterHubAssignment()
    {
        echo $this->Translate('This action is no longer needed since v1.34.0 - a MeterHub meter assigned to function "heat pump" is now used automatically, without adopting it first.');
    }

    private function resolvedPowerID(): int
    {
        $manual = $this->ReadPropertyInteger('PowerVariable');
        if ($manual > 0) {
            return $manual;
        }
        return (int) ($this->meterHubHeatpumpAssignment()['powerID'] ?? 0);
    }

    private function resolvedEnergyID(): int
    {
        $manual = $this->ReadPropertyInteger('EnergyVariable');
        if ($manual > 0) {
            return $manual;
        }
        return (int) ($this->meterHubHeatpumpAssignment()['energyID'] ?? 0);
    }

    /**
     * true, solange kein eigener Zaehler gewaehlt ist UND MeterHub tatsaechlich eine
     * Waermepumpen-Zuordnung liefert - steuert, ob das Override-Panel eingeklappt bleibt.
     */
    private function meterHubAutomaticActive(): bool
    {
        return $this->ReadPropertyInteger('PowerVariable') <= 0
            && $this->ReadPropertyInteger('EnergyVariable') <= 0
            && $this->meterHubHeatpumpAssignment() !== null;
    }

    /**
     * Statuszeile fuer die MeterHub-Verbindung (SUITE.md "Verbund-Verbindungen im Formular
     * sichtbar machen"): [Text, Farbe]. 🔗 automatisch uebernommen (gruen, 0x2E8B3D), ✏️ eigene
     * Wahl (Standardfarbe), ℹ️ nichts verfuegbar (Standardfarbe). Werte + Quelle werden genannt,
     * nicht nur "verbunden".
     */
    private function meterHubLinkStatusLine(): array
    {
        if ($this->ReadPropertyInteger('PowerVariable') > 0 || $this->ReadPropertyInteger('EnergyVariable') > 0) {
            return [$this->Translate('✏️ Using your own meter selection below instead of MeterHub.'), -1];
        }
        if (!function_exists('MHUB_GetFunctions')) {
            return [$this->Translate('ℹ️ MeterHub not installed - no automatic meter, select your own below if you have one.'), -1];
        }
        $found = $this->meterHubHeatpumpAssignment();
        if ($found === null) {
            return [$this->Translate('ℹ️ MeterHub installed, but no meter assigned to function "heat pump" - select your own below if you have one.'), -1];
        }
        $powerNote = $found['powerID'] > 0 ? round(floatval(@GetValue($found['powerID']))) . ' W' : null;
        $energyNote = $found['energyID'] > 0 ? round(floatval(@GetValue($found['energyID'])), 2) . ' kWh' : null;
        if ($powerNote !== null && $energyNote !== null) {
            $text = sprintf($this->Translate('🔗 Power and energy meter from MeterHub "%s" taken over automatically: %s, %s.'), $found['label'], $powerNote, $energyNote);
        } elseif ($powerNote !== null) {
            $text = sprintf($this->Translate('🔗 Power meter from MeterHub "%s" taken over automatically: %s (no energy counter assigned there).'), $found['label'], $powerNote);
        } else {
            $text = sprintf($this->Translate('🔗 Energy meter from MeterHub "%s" taken over automatically: %s (no power meter assigned there).'), $found['label'], $energyNote);
        }
        return [$text, 0x2E8B3D];
    }

    /**
     * Prueft, ob eine aktive WPHub-Instanz existiert (dieselbe Panasonic-Waermepumpe koennte
     * dann parallel ueber die Comfort Cloud angesteuert werden). Rein informativ, kein
     * Blockieren - die Geraeteidentitaet laesst sich nicht automatisch/zuverlaessig pruefen
     * (kein gemeinsames Identitaetsfeld, main/Heat_Pump_Model liefert nur einen rohen
     * Hex-Bytestring). WPHub spiegelt denselben Check auf HeishaMon-Instanzen.
     */
    private function buildWPHubOverlapWarning(): ?array
    {
        $activeInstanceIDs = array_values(array_filter(
            @IPS_GetInstanceListByModuleID(self::WPHUB_MODULE_GUID) ?: [],
            function ($id) {
                return IPS_GetInstance($id)['InstanceStatus'] === 102;
            }
        ));
        if (count($activeInstanceIDs) === 0) {
            return null;
        }
        return [
            'type'    => 'Label',
            'name'    => 'WPHubOverlapWarning',
            'caption' => sprintf(
                $this->Translate('⚠️ An active WPHub instance also exists (#%s). If both control the same physical heat pump - one locally via MQTT (HeishaMon), one via the Panasonic Comfort Cloud (WPHub) - do not use both to send commands at the same time, or their settings can contradict each other.'),
                implode(', #', $activeInstanceIDs)
            )
        ];
    }

    /**
     * Sucht rekursiv (auch innerhalb von Panels/RowLayouts) das Formularelement mit dem
     * uebergebenen Namen und wendet den Callback per Referenz darauf an.
     */
    /**
     * Die waehlbaren Fachpanels des Formulars (Name des ExpansionPanels in form.json => stabiler Schluessel).
     * Die Schluessel bleiben, auch wenn sich eine Beschriftung aendert; die Reihenfolge hier ist nur die
     * Dokumentation, die Standardreihenfolge ergibt sich aus form.json. Fest stehen die Panels oben (Zweck,
     * Neu, Dokumentation) und unten (Forum, Ueber dieses Modul) sowie die Felder davor und die Datenpunkt-Liste.
     */
    /**
     * Version der Darstellungs-Reparatur: Wird sie angehoben, prueft das Modul beim naechsten Uebernehmen
     * EINMAL, ob bestehende Variablen eine ungueltige Darstellung tragen (siehe presentationNeedsRepair()).
     * Danach fasst es die Darstellung bestehender Variablen nie wieder an: sie liegt in der Hoheit des Nutzers
     * (Store-Review Messwertrechner, SUITE.md Punkt 28).
     */
    private const PRESENTATION_SCHEMA = 2;

    private const FORM_PANELS = [
        'OneWirePanel'       => 'onewire',
        'LinkTreePanel'      => 'links',
        'MeterPanel'         => 'meter',
        'HeatAutoPanel'      => 'heatauto',
        'SchedulePanel'      => 'schedule',
        'EnergyCheckPanel'   => 'energycheck',
        'RulesetsPanel'      => 'rulesets',
        'WatchdogPanel'      => 'watchdog',
        'FirmwarePanel'      => 'firmware',
        'ArchivePanel'       => 'archive',
        'ExtraCommandsPanel' => 'extra',
        'EmsPanel'           => 'ems'
    ];

    /**
     * Die einklappbaren Fachpanels der obersten Ebene in der Reihenfolge der Formulardatei: Schluessel => Panel.
     */
    private function formLayoutPanels(array $elements): array
    {
        $panels = [];
        foreach ($elements as $element) {
            $key = self::FORM_PANELS[$element['name'] ?? ''] ?? null;
            if (($element['type'] ?? '') === 'ExpansionPanel' && $key !== null) {
                $panels[$key] = $element;
            }
        }
        return $panels;
    }

    /**
     * Reihenfolge und Aufklapp-Zustand der Fachpanels aus der Einstellung "FormLayout". Unbekannte oder
     * fehlende Eintraege fallen auf die Standardreihenfolge und "Standard" zurueck.
     *
     * @param string[] $keys Schluessel der Fachpanels in Standardreihenfolge
     * @return array Schluessel => ['open' => 'std'|'open'|'closed'|'hidden', 'pos' => int, 'idx' => int], in der anzuwendenden Reihenfolge
     */
    private function formLayout(array $keys): array
    {
        $saved = json_decode((string) $this->ReadPropertyString('FormLayout'), true);
        $byKey = [];
        foreach (is_array($saved) ? $saved : [] as $row) {
            if (is_array($row) && isset($row['Key'])) {
                $byKey[(string) $row['Key']] = $row;
            }
        }
        $layout = [];
        foreach (array_values($keys) as $index => $key) {
            $row = $byKey[$key] ?? [];
            //Widerspruch: ausgeblendet vor zugeklappt vor aufgeklappt, kein Haken = Standard
            $open = !empty($row['Hidden']) ? 'hidden' : (!empty($row['Closed']) ? 'closed' : (!empty($row['Opened']) ? 'open' : 'std'));
            $layout[$key] = [
                'open' => $open,
                'pos'  => isset($row['Pos']) ? max(1, min(99, (int) $row['Pos'])) : $index + 1,
                'idx'  => $index
            ];
        }
        uasort($layout, fn ($a, $b) => [$a['pos'], $a['idx']] <=> [$b['pos'], $b['idx']]);
        return $layout;
    }

    /**
     * Anzeigename eines Fachpanels in der Liste: uebersetzt, ohne den Zusatz in Klammern ("(optional ...)").
     */
    private function formLayoutPanelName(array $panel, string $key): string
    {
        $caption = (string) $this->Translate((string) ($panel['caption'] ?? $key));
        $name = trim((string) preg_replace('/\s*\(.*$/u', '', $caption));
        return $name === '' ? $key : $name;
    }

    private function formLayoutRows(array $layout, array $panels): array
    {
        $rows = [];
        foreach ($layout as $key => $entry) {
            $rows[] = [
                'Key'    => $key,
                'Panel'  => $this->formLayoutPanelName($panels[$key], $key),
                'Opened' => $entry['open'] === 'open',
                'Closed' => $entry['open'] === 'closed',
                'Hidden' => $entry['open'] === 'hidden',
                'Pos'    => $entry['pos']
            ];
        }
        return $rows;
    }

    /**
     * Ordnet die Fachpanels nach der Einstellung "Formular: Aufbau" und setzt das Aufbau-Panel dahinter.
     * Ausgeblendete Panels bleiben mit visible=false im Formular, damit ihre Werte beim Uebernehmen
     * erhalten bleiben und der Bereich weiterarbeitet (SUITE.md 3a).
     */
    private function applyFormLayout(array &$elements)
    {
        $panels = $this->formLayoutPanels($elements);
        if (count($panels) === 0) {
            return;
        }
        $layout = $this->formLayout(array_keys($panels));

        $position = null;
        $rest = [];
        foreach ($elements as $element) {
            if (($element['type'] ?? '') === 'ExpansionPanel' && isset(self::FORM_PANELS[$element['name'] ?? ''])) {
                $position ??= count($rest);
                continue;
            }
            $rest[] = $element;
        }

        $ordered = [];
        $hidden = [];
        foreach ($layout as $key => $entry) {
            $panel = $panels[$key];
            if ($entry['open'] === 'open') {
                $panel['expanded'] = true;
            } elseif ($entry['open'] === 'closed') {
                $panel['expanded'] = false;
            } elseif ($entry['open'] === 'hidden') {
                $panel['visible'] = false;
                $hidden[] = trim((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $this->formLayoutPanelName($panel, $key)));
            }
            $ordered[] = $panel;
        }
        $ordered[] = $this->buildLayoutPanel($layout, $panels, $hidden);

        array_splice($rest, (int) $position, 0, $ordered);
        $elements = $rest;
    }

    private function buildLayoutPanel(array $layout, array $panels, array $hidden): array
    {
        //Die Konsole uebersetzt Formulartexte selbst (Store-Review WPModbusHub 0.8.0, SUITE.md Punkt 25); nur zusammengesetzte
        //Texte mit eingesetzten Werten uebersetzt das Modul selbst
        $caption = '🪟  Form layout';
        if (count($hidden) > 0) {
            $caption = $this->Translate($caption) . ' (' . sprintf($this->Translate('%d hidden'), count($hidden)) . ')';
        }
        $items = [];
        if (count($hidden) > 0) {
            $items[] = [
                'type'    => 'Label',
                'caption' => '🙈 ' . $this->Translate('Hidden:') . ' ' . implode(', ', $hidden) . ' - ' . $this->Translate('to show them again, remove the tick at "Hidden". Hidden areas keep working, only the display is missing.')
            ];
        }
        $items[] = [
            'type'    => 'Label',
            'caption' => 'Here you decide which areas are expanded when the form opens and in which order they appear. Symcon does not remember expanding and collapsing, so the setting applies every time the form opens. It takes effect after "Apply" the next time you open the form.'
        ];
        $items[] = [
            'type'    => 'Label',
            'caption' => 'No tick means "default": as the module intends it. The position is a number; with equal numbers the default order stays. "Hidden" takes an area out of the display without losing anything: its settings are kept and keep working (meant for areas you rarely need). To show it again remove the tick at "Hidden" or click "Reset to default". With several ticks set, "Hidden" wins over "Collapsed", which wins over "Expanded". The areas above (purpose, news, documentation) and below (forum, about this module), the connection fields and the datapoint list stay where they are and cannot be hidden.'
        ];
        $items[] = [
            'type'                        => 'List',
            'name'                        => 'FormLayout',
            'caption'                     => 'Areas',
            'rowCount'                    => count($layout),
            'add'                         => false,
            'delete'                      => false,
            'loadValuesFromConfiguration' => false,
            'values'                      => $this->formLayoutRows($layout, $panels),
            'columns'                     => [
                ['caption' => 'Area', 'name' => 'Panel', 'width' => 'auto', 'add' => ''],
                ['caption' => 'Key', 'name' => 'Key', 'width' => '0px', 'visible' => false, 'add' => '', 'save' => true],
                ['caption' => 'Expanded', 'name' => 'Opened', 'width' => '110px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                ['caption' => 'Collapsed', 'name' => 'Closed', 'width' => '110px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                ['caption' => '🙈 Hidden', 'name' => 'Hidden', 'width' => '130px', 'add' => false, 'edit' => ['type' => 'CheckBox']],
                ['caption' => 'Position', 'name' => 'Pos', 'width' => '100px', 'add' => 1, 'edit' => ['type' => 'NumberSpinner', 'minimum' => 1, 'maximum' => 99]]
            ]
        ];
        $items[] = [
            'type'    => 'Button',
            'caption' => '↩️ Reset to default',
            'onClick' => 'echo HEISHA_ResetFormLayout($id);'
        ];
        return [
            'type'     => 'ExpansionPanel',
            'name'     => 'FormLayoutPanel',
            'caption'  => $caption,
            'expanded' => false,
            'items'    => $items
        ];
    }

    /**
     * Setzt Aufklapp-Zustand und Reihenfolge der Fachpanels im OFFENEN Formular auf den Standard. Gespeichert
     * wird erst, wenn der Nutzer "Uebernehmen" klickt (keine Selbstpersistenz).
     */
    public function ResetFormLayout(): string
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        $panels = $this->formLayoutPanels(is_array($form) ? ($form['elements'] ?? []) : []);
        $layout = [];
        foreach (array_keys($panels) as $index => $key) {
            $layout[$key] = ['open' => 'std', 'pos' => $index + 1, 'idx' => $index];
        }
        $this->UpdateFormField('FormLayout', 'values', json_encode($this->formLayoutRows($layout, $panels), JSON_UNESCAPED_UNICODE));
        return $this->Translate('ℹ️ Reset to default. Click "Apply" below to save.');
    }

    private function patchFormElement(array &$elements, string $name, callable $callback)
    {
        foreach ($elements as &$element) {
            if (($element['name'] ?? '') === $name) {
                $callback($element);
            }
            if (isset($element['items']) && is_array($element['items'])) {
                $this->patchFormElement($element['items'], $name, $callback);
            }
        }
        unset($element);
    }

    private function moduleVersion(): string
    {
        return 'v' . $this->libraryVersion();
    }

    /**
     * Rohe Versionsnummer aus library.json, ungecastet (z.B. "1.32.0" oder waehrend einer
     * Beta-Auslieferung "1.32.0-beta.1"). Direkter Dateizugriff statt IPS_GetLibrary() - genau
     * das, was moduleVersion() schon immer so gemacht hat, hier fuer AckNews() wiederverwendet.
     */
    private function libraryVersion(): string
    {
        $library = json_decode(file_get_contents(__DIR__ . '/../library.json'), true);
        return (string) ($library['version'] ?? '');
    }

    /**
     * Reine Versionszahl ohne Beta-/Build-Zusatz ("1.32.0-beta.1" -> "1.32.0") - Vergleichsbasis
     * fuer NEWS_VERSIONS (SUITE.md "Einheitliche Formular-Optik" Punkt 1).
     */
    private function baseVersion(string $version): string
    {
        return preg_replace('/-.*$/', '', $version) ?? $version;
    }

    /**
     * "Wozu dieses Modul?"-Panel: aufgeklappt, einmalig dismissible (nicht versioniert wie
     * das News-Panel - der Zweck eines Moduls aendert sich nicht mit jedem Release). SUITE.md
     * "Einheitliche Formular-Optik" Punkt 0, Referenzimplementierung MeterHub.
     */
    private function buildPurposeIntro(): ?array
    {
        if ($this->ReadAttributeBoolean('PurposeIntroGone')) {
            return null;
        }
        return [
            'type'     => 'ExpansionPanel',
            'name'     => 'PurposeIntroPanel',
            'expanded' => true,
            'caption'  => '👋  What is this module for?',
            'items'    => [
                [
                    'type'    => 'Label',
                    'caption' => 'This module connects a Panasonic heat pump to Symcon locally via MQTT through the HeishaMon board - all readings, operating states and control options become available as Symcon variables automatically, without any cloud dependency.'
                ],
                [
                    'type'    => 'Label',
                    'caption' => 'That lets you evaluate and automate the heat pump like any other Symcon device, and connect it to the rest of your home energy system through the NRG-Stack (e.g. energy management, system schematic). No HeishaMon board? WPHub offers a cloud alternative via the Panasonic Comfort Cloud.'
                ],
                [
                    'type'    => 'Button',
                    'caption' => 'Understood - do not show again',
                    'onClick' => 'HEISHA_AckPurposeIntro($id);'
                ]
            ]
        ];
    }

    public function AckPurposeIntro()
    {
        $this->WriteAttributeBoolean('PurposeIntroGone', true);
        $this->UpdateFormField('PurposeIntroPanel', 'visible', false);
    }

    /**
     * "Neu in Version X.Y"-Panel: aufgeklappt, bis der Nutzer "Verstanden" klickt.
     * Danach (auch nach einem IPS-Neustart) bleibt es fuer diese Version verborgen.
     */
    private function buildNewsPanel(): ?array
    {
        $seen = (string) $this->ReadAttributeString('SeenNews');
        $pending = [];
        foreach (self::NEWS_VERSIONS as $version => $lines) {
            if ($seen === '' || version_compare($version, $seen, '>')) {
                $pending[$version] = $lines;
            }
        }
        if (count($pending) === 0) {
            return null;
        }
        uksort($pending, 'version_compare');
        $items = [];
        $multipleVersions = count($pending) > 1;
        foreach ($pending as $version => $lines) {
            if ($multipleVersions) {
                $items[] = ['type' => 'Label', 'caption' => $this->Translate('Version') . ' ' . $version . ':'];
            }
            foreach ($lines as $line) {
                $items[] = ['type' => 'Label', 'caption' => $line];
            }
        }
        $items[] = [
            'type'    => 'Button',
            'caption' => 'Understood - do not show again',
            'onClick' => 'HEISHA_AckNews($id);'
        ];
        return [
            'type'     => 'ExpansionPanel',
            'name'     => 'NewsPanel',
            'caption'  => $this->Translate('🆕 New up to version') . ' ' . array_key_last($pending),
            'expanded' => true,
            'items'    => $items
        ];
    }

    /**
     * Merkt sich nicht mehr den zuletzt gezeigten NEWS_VERSIONS-Schluessel, sondern die
     * tatsaechlich installierte Bibliotheksversion - ein spaeteres Update mit neuem
     * NEWS_VERSIONS-Eintrag zeigt den Banner damit sicher wieder, auch wenn zwischen den
     * beiden Versionen kein Eintrag lag (SUITE.md "Einheitliche Formular-Optik" Punkt 1).
     */
    public function AckNews()
    {
        $version = $this->baseVersion($this->libraryVersion());
        $this->WriteAttributeString('SeenNews', $version !== '' ? $version : (string) array_key_last(self::NEWS_VERSIONS));
        $this->UpdateFormField('NewsPanel', 'visible', false);
    }

    /** Download der HeishaMon-Firmware (aktuelle Version, Hinweis im Formular und in der Doku). */
    private const FIRMWARE_URL = 'https://github.com/heishamon/HeishaMon/releases/latest';

    /**
     * Installateur-Topics, die die Firmware ab 4.4.0 nur noch in der Topic-Gruppe "Installer settings"
     * veroeffentlicht (ab Werk aus). Aus der Release-Beschreibung der Firmware 4.4.0 uebernommen.
     */
    private const INSTALLER_TOPIC_IDENTS = ['Max_Pump_Duty', 'Buffer_Installed', 'DHW_Installed', 'Pump_Flowrate_Mode', 'Liquid_Type',
        'Alt_External_Sensor', 'Anti_Freeze_Mode', 'Z1_Sensor_Settings', 'Z2_Sensor_Settings', 'Heating_Control',
        'Quiet_Mode_Priority', 'DHW_Sensor_Selection'];

    /**
     * Anzahl der Installateur-Variablen, die seit Stunden nicht mehr aktualisiert wurden, obwohl die Platine
     * sonst Werte liefert und eine Firmware ab 4.4.0 meldet. Dann ist die Topic-Gruppe "Installer settings"
     * der Platine sehr wahrscheinlich aus. 0 = kein Hinweis noetig oder nicht beurteilbar.
     */
    private function staleInstallerVariableCount(): int
    {
        $versionID = $this->idForIdent('Stats_FirmwareVersion');
        if ($versionID === 0 || !preg_match('/(\d+)\.(\d+)\.(\d+)/', (string) GetValue($versionID), $m)) {
            return 0;
        }
        if (((int) $m[1] * 10000 + (int) $m[2] * 100 + (int) $m[3]) < 40400) {
            return 0;
        }
        //Platine liefert sonst frische Werte (Aussentemperatur in den letzten 15 Minuten)?
        $freshID = $this->idForIdent('Outside_Temp');
        if ($freshID === 0 || time() - (int) IPS_GetVariable($freshID)['VariableUpdated'] > 900) {
            return 0;
        }
        $stale = 0;
        foreach (self::INSTALLER_TOPIC_IDENTS as $ident) {
            $id = $this->idForIdent($ident);
            if ($id > 0 && time() - (int) IPS_GetVariable($id)['VariableUpdated'] > 7200) {
                $stale++;
            }
        }
        return $stale;
    }

    private function buildFirmwareHint(): ?array
    {
        $stale = $this->staleInstallerVariableCount();
        if ($stale === 0) {
            return null;
        }
        return [
            'type'     => 'ExpansionPanel',
            'name'     => 'FirmwareHintPanel',
            'expanded' => true,
            'caption'  => '⚠️ Firmware 4.4: topic group "Installer settings" is switched off',
            'items'    => [
                ['type' => 'Label', 'caption' => sprintf($this->Translate('%d variables of the installer menu (for example the maximum pump duty) have not been updated for hours. From firmware 4.4.0 the HeishaMon board no longer publishes them by default. Switch the group on in the web interface of the board under Settings > Advanced > Topic groups > "Installer settings" and save.'), $stale)],
                ['type' => 'Button', 'caption' => 'Open the HeishaMon firmware page', 'onClick' => "echo '" . self::FIRMWARE_URL . "';", 'link' => true]
            ]
        ];
    }

    /**
     * Einmaliger Hinweis auf den Symcon-Forum-Thread, solange nicht ausgeblendet. Dismissible
     * ExpansionPanel (SUITE.md "Einheitliche Formular-Optik" Punkt 4, Referenz MeterHub) -
     * abgeloest die alte RowLayout-Fassung mit dem generischen Kategorie-Link.
     */
    private function buildForumHint(): ?array
    {
        if ($this->ReadAttributeBoolean('ForumHintDismissed')) {
            return null;
        }
        return [
            'type'     => 'ExpansionPanel',
            'name'     => 'ForumHintPanel',
            'expanded' => true,
            'caption'  => '💬  Feedback in the Symcon forum',
            'items'    => [
                ['type' => 'Label', 'caption' => 'Feedback and suggestions are welcome in the module thread on the Symcon forum.'],
                ['type' => 'Button', 'caption' => 'Go to the forum thread', 'onClick' => "echo '" . self::FORUM_URL . "';", 'link' => true],
                ['type' => 'Button', 'caption' => 'Understood - do not show again', 'onClick' => 'HEISHA_DismissForumHint($id);']
            ]
        ];
    }

    public function DismissForumHint()
    {
        $this->WriteAttributeBoolean('ForumHintDismissed', true);
        $this->UpdateFormField('ForumHintPanel', 'visible', false);
    }

    /**
     * "Ueber dieses Modul": Lizenz + Spenden, ganz unten, NACH dem Forum-Hinweis. Bewusst NICHT
     * dismissible (kein Attribut, kein AckX()) - eine Lizenz ist kein einmaliger Hinweis.
     * Wortlaut verbundweit identisch ("Variante A"), SUITE.md "Einheitliche Formular-Optik"
     * Punkt 5, Referenz MeterHub. LICENSE_URL zeigt auf `beta`, NICHT `main` - der main-Stand
     * ist noch vor dem Lizenzwechsel (v1.2.1), main traegt dort noch MIT (Store-Uebernahme
     * durch Dietmar noch offen, siehe CHANGELOG).
     */
    private function buildLicenseHint(): array
    {
        return [
            'type'     => 'ExpansionPanel',
            'expanded' => false,
            'caption'  => '🧡  About this module',
            'items'    => [
                ['type' => 'Label', 'caption' => 'Born out of genuine enthusiasm for my own system - and quite a few late-night typing sessions. Still: software hobby or not, this is intellectual property and real work went into it.'],
                ['type' => 'Label', 'caption' => 'License: PolyForm Noncommercial 1.0.0 - free for private and non-commercial use, commercial use requires a separate license from the rights holder.'],
                ['type' => 'Button', 'caption' => 'View license text', 'onClick' => "echo '" . self::LICENSE_URL . "';", 'link' => true],
                ['type' => 'Label', 'caption' => 'Commercial use or license questions? Just get in touch: dietmar@gureth.eu'],
                ['type' => 'Label', 'caption' => 'Do you like the module and still want to leave something behind? A small donation is very welcome - entirely optional, no strings attached.'],
                ['type' => 'Button', 'caption' => '☕  Donate via PayPal', 'onClick' => "echo '" . self::PAYPAL_URL . "';", 'link' => true]
            ]
        ];
    }

    /**
     * Baut die Zeilen der Datenpunkt-Liste in der uebergebenen Reihenfolge.
     * $selection liefert den Aktiv-Zustand; nicht gelistete Topics gelten als aktiv.
     */
    private function buildVariableListRows(array $orderedTopics, array $selection): array
    {
        $seenTopics = json_decode((string) $this->ReadAttributeString('SeenTopics'), true) ?: [];
        $topics = HeishaMonTopics::topics();
        $rows = [];
        //Jeder Translate()-Aufruf liest die locale.json: Gruppen und "Yes" wiederholen sich in jeder Zeile und werden
        //deshalb nur einmal je Formularaufbau uebersetzt (SUITE.md Stolperstein 24)
        $memo = [];
        $text = function (string $key) use (&$memo): string {
            if (!isset($memo[$key])) {
                $translated = $this->Translate($key);
                //waehrend des Neuladefensters liefert Translate() false: dann den englischen Schluessel zeigen
                $memo[$key] = is_string($translated) && $translated !== '' ? $translated : $key;
            }
            return $memo[$key];
        };
        foreach ($orderedTopics as $topic) {
            $rows[] = [
                'Selected' => $selection[$topic] ?? HeishaMonTopics::defaultSelected($topic),
                'Caption'  => $text($topics[$topic]['cap']),
                'Group'    => $text(HeishaMonTopics::groupForTopic($topic)),
                'Topic'    => $topic,
                'Received' => in_array($topic, $seenTopics) ? $text('Yes') : ''
            ];
        }
        return $rows;
    }

    private function rememberActiveTopic(string $baseTopic): void
    {
        $previous = (string) $this->ReadAttributeString('ActiveTopic');
        if ($previous === $baseTopic) {
            return;
        }
        //Beim ersten Mal (Update von einer aelteren Version) gelten die vorhandenen Werte weiter
        if ($previous !== '') {
            $this->WriteAttributeInteger('TopicSince', time());
        }
        $this->WriteAttributeString('ActiveTopic', $baseTopic);
    }

    /** Instanz-ID des MQTT-Servers/-Clients ueber dieser Instanz, 0 ohne Verbindung. */
    private function mqttParentID(): int
    {
        return (int) (@IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0);
    }

    /** Statuszeile oben im Formular: kommt unter dem eingetragenen Basistopic etwas an? */
    private function connectionStatusLine(): string
    {
        $baseTopic = (string) $this->ReadPropertyString('MQTTTopic');
        if ($baseTopic === '') {
            return $this->Translate('⚠️ No MQTT base topic is entered. Press "Find base topic".');
        }
        if ($this->mqttParentID() === 0) {
            return $this->Translate('⚠️ The instance is not connected to an MQTT server.');
        }
        $lastSeen = $this->lastSeenAt();
        if ($lastSeen === 0 || $lastSeen < (int) $this->ReadAttributeInteger('TopicSince')) {
            return sprintf($this->Translate('⚠️ Nothing has arrived under the base topic "%s" yet. Press "Find base topic".'), $baseTopic);
        }
        $reachableID = $this->idForIdent('Reachable');
        $offlineSince = (int) $this->ReadAttributeInteger('OfflineSince');
        if ($reachableID > 0 && !GetValue($reachableID) && $offlineSince > 0 && $offlineSince >= $lastSeen) {
            return sprintf($this->Translate('⚠️ The HeishaMon board reports itself offline (last data %s).'), $this->formatDataTime($lastSeen));
        }
        if (time() - $lastSeen > self::DATA_FRESH_SECONDS) {
            return sprintf($this->Translate('⚠️ Nothing has arrived under the base topic "%s" since %s.'), $baseTopic, $this->formatDataTime($lastSeen));
        }
        return sprintf($this->Translate('✅ Data is arriving under the base topic "%s" (last %s).'), $baseTopic, $this->formatDataTime($lastSeen));
    }

    /** Uhrzeit, bei einem anderen Tag mit Datum davor. */
    private function formatDataTime(int $time): string
    {
        return date(date('Y-m-d', $time) === date('Y-m-d') ? 'H:i:s' : 'd.m.Y H:i', $time);
    }

    /**
     * Basistopics aller HeishaMon-Platinen, die der MQTT-Server kennt: Basistopic => Zeit der letzten
     * Nachricht auf <basis>/main/Heatpump_State, neueste zuerst. Rein lesend. Die gespeicherte
     * LWT-Nachricht taugt dafuer nicht: sie bleibt auf "Offline" stehen, weil die Platine ihr
     * "Online" nicht speichern laesst.
     */
    private function retainedBaseTopics(int $serverID): array
    {
        $found = [];
        $topics = @MQTT_GetRetainedMessageTopicList($serverID);
        foreach (is_array($topics) ? $topics : [] as $topic) {
            if (!preg_match('#^(.+)/main/Heatpump_State$#', (string) $topic, $matches)) {
                continue;
            }
            $message = @MQTT_GetRetainedMessage($serverID, (string) $topic);
            $found[$matches[1]] = (int) (is_array($message) ? ($message['Updated'] ?? 0) : 0);
        }
        arsort($found);
        return $found;
    }

    /**
     * Schaltflaeche "Basistopic suchen": traegt einen eindeutigen Fund nur in die offene Maske ein,
     * gespeichert wird erst mit "Aenderungen uebernehmen" durch den Nutzer.
     */
    public function FindBaseTopic()
    {
        [$line, $baseTopic] = $this->searchBaseTopic();
        if ($baseTopic !== '') {
            $this->UpdateFormField('MQTTTopic', 'value', $baseTopic);
        }
        $this->UpdateFormField('ConnectionStatus', 'caption', $line);
    }

    /** @return array{0: string, 1: string} Meldung und einzutragendes Basistopic ('' = nichts aendern) */
    private function searchBaseTopic(): array
    {
        $serverID = $this->mqttParentID();
        if ($serverID === 0) {
            return [$this->Translate('⚠️ The instance is not connected to an MQTT server.'), ''];
        }
        $moduleID = (string) (IPS_GetInstance($serverID)['ModuleInfo']['ModuleID'] ?? '');
        if (strcasecmp($moduleID, self::MQTT_SERVER_GUID) !== 0 || !function_exists('MQTT_GetRetainedMessageTopicList')) {
            return [$this->Translate('ℹ️ The search only works with the MQTT server of Symcon. With an MQTT client, take the base topic from the web page of the HeishaMon board.'), ''];
        }
        $found = $this->retainedBaseTopics($serverID);
        if ($found === []) {
            return [$this->Translate('⚠️ No HeishaMon was found on the MQTT server. Check on the web page of the board, in its settings, that MQTT server address, port, user and password point to this Symcon.'), ''];
        }
        //Alte Basistopics bleiben im Server gespeichert: gibt es aktuelle Funde, zaehlen nur diese
        $fresh = array_filter($found, fn ($updated) => time() - $updated <= self::DATA_FRESH_SECONDS);
        $candidates = $fresh !== [] ? $fresh : $found;
        if (count($candidates) > 1) {
            return [sprintf($this->Translate('⚠️ Several HeishaMon base topics were found: %s. Enter the one of this heat pump yourself.'), implode(', ', array_keys($candidates))), ''];
        }
        $baseTopic = (string) array_key_first($candidates);
        $time = $this->formatDataTime((int) $candidates[$baseTopic]);
        if ($baseTopic === (string) $this->ReadPropertyString('MQTTTopic')) {
            return [sprintf($this->Translate('✅ The base topic "%s" is correct (last data %s).'), $baseTopic, $time), ''];
        }
        return [sprintf($this->Translate('✅ Base topic "%s" found (last data %s) and entered in the field. Click "Apply changes".'), $baseTopic, $time), $baseTopic];
    }

    public function ApplyChanges()
    {
        //Never delete this line!
        parent::ApplyChanges();

        $baseTopic = $this->ReadPropertyString('MQTTTopic');
        if ($baseTopic == '') {
            //Nichts empfangen, solange kein Topic konfiguriert ist
            $this->SetReceiveDataFilter('(?!)');
            $this->SetStatus(IS_INACTIVE);
            return;
        }

        //Der Filter laeuft gegen das rohe JSON-Datenpaket; darin kann ein Schraegstrich als "/" oder "\/" stehen.
        //Beides zulassen (seit 1.50.2): vorher kam bei einem Basistopic mit Unterordner gar nichts an.
        $filterTopic = implode('\\\\?/', array_map(static function ($part) {
            return preg_quote($part, '/');
        }, explode('/', $baseTopic)));
        $this->SetReceiveDataFilter('.*' . $filterTopic . '.*');
        $this->SetStatus(IS_ACTIVE);
        $this->rememberActiveTopic((string) $baseTopic);

        //Elektrische Gesamtleistung: gemessen, wenn ein Zaehler konfiguriert ist, sonst HeishaMon-Schaetzung.
        //Wird immer gefuehrt und ist der Anknuepfungspunkt fuer andere Module (siehe GetFunctions).
        $this->maintainCalculationVariable('Power_Total', $this->Translate('Electrical power (total)'), [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'SUFFIX'       => ' W',
            'DIGITS'       => 0
        ], 199, true);
        //Thermische Gesamtleistung (Heizen+Kuehlen+WW-Erzeugung) - fuer Monitoring-Seiten,
        //die elektrische und thermische Leistung uebereinanderlegen (siehe GetFunctions)
        $this->maintainCalculationVariable('Heat_Output_Total', $this->Translate('Thermal output (total)'), [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'SUFFIX'       => ' W',
            'DIGITS'       => 0
        ], 198, true);
        $this->updateHeatOutputTotal();
        //Die Messwert-Variablen haengen von der MeterHub-Zuordnung ab. Beim Symcon-Start ist MeterHub
        //evtl. noch nicht instanziiert und wuerde nicht gefunden - dann wuerden vier Variablen
        //geloescht (Store-Review 18.10.2026). Deshalb erst bei KR_READY; sonst uebernimmt das
        //MessageSink bei IPS_KERNELSTARTED (siehe unten).
        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->maintainMeasuredVariables();
        }

        //Neustart-Watchdog nur mit aktivierter Option und bekannter Platinen-Adresse (eingetragen oder gemeldet)
        $watchdogActive = $this->ReadPropertyBoolean('RebootWatchdog') && $this->boardCandidates() !== [];
        $this->SetTimerInterval('RebootWatchdog', $watchdogActive ? 60000 : 0);
        $this->maintainFirmwareUpdate();

        $this->maintainHeatingAutomation();
        $this->maintainSchedule();
        $this->maintainCurveAdvisor();
        $this->maintainRoomAdvisor();
        $this->maintainEmsRun();

        $this->SendDebug('VariableList', (string) $this->ReadPropertyString('VariableList'), 0);

        //Praesentationen bestehender Variablen auffrischen (z.B. neue Enum-Optionen nach Modul-Update);
        //geschrieben wird nur bei tatsaechlicher Aenderung, sonst loest jedes Uebernehmen einen
        //Update-Sturm fuer alle Variablen aus, der die Konsole zum Absturz bringen kann
        $topics = HeishaMonTopics::topics();
        foreach ($topics as $topic => $definition) {
            $this->maintainTopicVariable(HeishaMonTopics::identFromTopic($topic), $topic, $definition, true);
        }

        //Abgewaehlte Datenpunkte ausblenden statt loeschen (Objekt-ID und Archivdaten bleiben
        //erhalten) und Positionen gemaess der Listen-Reihenfolge nachfuehren
        $selection = $this->getSelectionMap();
        $positions = $this->getPositionMap();
        foreach ($topics as $topic => $definition) {
            $variableID = @$this->GetIDForIdent(HeishaMonTopics::identFromTopic($topic));
            if ($variableID === false) {
                continue;
            }
            $object = IPS_GetObject($variableID);
            $hidden = !($selection[$topic] ?? HeishaMonTopics::defaultSelected($topic));
            if ($object['ObjectIsHidden'] != $hidden) {
                IPS_SetHidden($variableID, $hidden);
            }
            if ($object['ObjectPosition'] != $positions[$topic]) {
                IPS_SetPosition($variableID, $positions[$topic]);
            }
        }

        //1-Wire-Sensoren: Namen/Darstellung bestehender Variablen auffrischen, abgewaehlte
        //ausblenden statt loeschen, Positionen gemaess der Listen-Reihenfolge nachfuehren
        $oneWireSelection = [];
        foreach ($this->getOneWireConfigMap() as $address => $row) {
            $oneWireSelection[$address] = boolval($row['Selected'] ?? true);
        }
        $oneWirePositions = $this->getOneWirePositionMap();
        foreach ($this->getOrderedOneWireAddresses() as $address) {
            $this->maintainOneWireVariable($address, true);
            $variableID = @$this->GetIDForIdent('OneWire_' . $address);
            if ($variableID === false) {
                continue;
            }
            $object = IPS_GetObject($variableID);
            $hidden = !($oneWireSelection[$address] ?? true);
            if ($object['ObjectIsHidden'] != $hidden) {
                IPS_SetHidden($variableID, $hidden);
            }
            if ($object['ObjectPosition'] != $oneWirePositions[$address]) {
                IPS_SetPosition($variableID, $oneWirePositions[$address]);
            }
        }

        //Reachable-Darstellung bestehender Installationen auffrischen (Migration auf die laut
        //Symcon-Doku gueltigen Schluessel, siehe reachablePresentation(); die Variable entsteht
        //in Create(), dort greift die Korrektur fuer Bestandsanlagen nie)
        $this->maintainReachablePresentation();

        //Vereinheitlichte Betriebsart (Verbund-Enum, siehe SUITE.md) aus der Panasonic-
        //Betriebsart ableiten - immer gefuehrt, analog Power_Total
        $this->maintainOperatingModeNormVariable();
        $rawModeID = @$this->GetIDForIdent('Operating_Mode_State');
        if ($rawModeID !== false) {
            $this->SetValue('Operating_Mode_Norm', $this->normalizeOperatingMode(intval(GetValue($rawModeID))));
        }

        //Archivierung der Monitoring-Datenpunkte nachziehen (nur einmal je Variable)
        $this->maintainMonitoringArchive();

        //Zusaetzliche Schreibbefehle: nur anlegen, wenn ausdruecklich aktiviert
        $extraEnabled = $this->ReadPropertyBoolean('EnableExtraCommands');
        $this->maintainSmartGridModeVariable($extraEnabled);
        $this->maintainRelayVariable('GpioRelay1', $this->Translate('Relay 1 (large board)'), 260, $extraEnabled);
        $this->maintainRelayVariable('GpioRelay2', $this->Translate('Relay 2 (large board)'), 261, $extraEnabled);
        $this->maintainExtraGpioVariables($this->ReadPropertyBoolean('EnableExtraGpio'));

        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->registerExternalMessages();
            $this->maintainLinkTree();
        } else {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
        }

        //Die einmalige Darstellungs-Reparatur ist durch: ab jetzt bleibt die Darstellung bestehender Variablen unangetastet
        if ($this->presentationRepairDue()) {
            $this->WriteAttributeInteger('PresentationSchema', self::PRESENTATION_SCHEMA);
        }
    }

    /**
     * Variablen der COP-Berechnung anlegen bzw. entfernen, je nach Konfiguration (eigene Wahl ODER
     * automatische MeterHub-Zuordnung - beide zaehlen fuer "ein Zaehler ist da"). Nur bei
     * Kernel-Runlevel KR_READY aufrufen: vorher kann MeterHub noch nicht instanziiert sein.
     */
    private function maintainMeasuredVariables()
    {
        $powerID = $this->resolvedPowerID();
        $energyID = $this->resolvedEnergyID();
        $copPresentation = [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'DIGITS'       => 2
        ];
        $kwhPresentation = [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'SUFFIX'       => ' kWh',
            'DIGITS'       => 2
        ];
        $this->maintainCalculationVariable('COP_Measured', $this->Translate('COP (measured)'), $copPresentation, 201, $powerID > 0);
        $this->maintainCalculationVariable('Heat_Energy_Today', $this->Translate('Heat energy today'), $kwhPresentation, 202, $energyID > 0);
        $this->maintainCalculationVariable('Power_Energy_Today', $this->Translate('Energy consumption today'), $kwhPresentation, 203, $energyID > 0);
        $this->maintainCalculationVariable('COP_Today', $this->Translate('Performance factor today'), $copPresentation, 204, $energyID > 0);
        //Aufschluesselung nach Heizen / Warmwasser / Bereitschaft: wohin die Energie geht und wie gut jede Betriebsart arbeitet
        $this->maintainCalculationVariable('Space_Heat_Today', $this->Translate('Heating: heat energy today'), $kwhPresentation, 205, $energyID > 0);
        $this->maintainCalculationVariable('DHW_Heat_Today', $this->Translate('Hot water: heat energy today'), $kwhPresentation, 206, $energyID > 0);
        $this->maintainCalculationVariable('Space_Power_Today', $this->Translate('Heating: energy consumption today'), $kwhPresentation, 207, $energyID > 0);
        $this->maintainCalculationVariable('DHW_Power_Today', $this->Translate('Hot water: energy consumption today'), $kwhPresentation, 208, $energyID > 0);
        $this->maintainCalculationVariable('Standby_Power_Today', $this->Translate('Standby: energy consumption today'), $kwhPresentation, 209, $energyID > 0);
        $this->maintainCalculationVariable('COP_Space_Today', $this->Translate('Performance factor heating today'), $copPresentation, 210, $energyID > 0);
        $this->maintainCalculationVariable('COP_DHW_Today', $this->Translate('Performance factor hot water today'), $copPresentation, 211, $energyID > 0);
        $this->updateTotalPower();

        $this->SetTimerInterval('COPUpdate', $energyID > 0 ? 60000 : 0);
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        switch ($Message) {
            case IPS_KERNELSTARTED:
                //jetzt ist MeterHub sicher instanziiert: Messwert-Variablen nachziehen, dann abonnieren
                $this->maintainMeasuredVariables();
                $this->registerExternalMessages();
                $this->maintainLinkTree();
                break;
            case VM_UPDATE:
                if ($SenderID == $this->resolvedPowerID()) {
                    $scale = $this->ReadPropertyInteger('PowerVariable') > 0 ? $this->powerVariableScale() : 1.0;
                    $this->updateMeasuredCOP(floatval($Data[0]) * $scale);
                    $this->updateTotalPower();
                } elseif ($SenderID == $this->resolvedEnergyID()) {
                    $this->updateDailyValues();
                }
                break;
        }
    }

    /**
     * Timer-Funktion: integriert die thermische Leistung zur Tageswaermemenge
     * und aktualisiert die Tages-Arbeitszahl.
     */
    public function UpdateCOPCalculation()
    {
        $now = time();
        $today = date('Y-m-d', $now);

        //Tageswechsel: Zaehlerbasis neu setzen, Waermemenge zuruecksetzen
        if ($this->ReadAttributeString('CurrentDay') != $today) {
            $this->WriteAttributeString('CurrentDay', $today);
            $this->WriteAttributeFloat('HeatWhToday', 0);
            foreach (['SplitSpaceHeatWh', 'SplitDhwHeatWh', 'SplitSpaceElKwh', 'SplitDhwElKwh', 'SplitStandbyElKwh'] as $splitAttribute) {
                $this->WriteAttributeFloat($splitAttribute, 0);
            }
            $this->WriteAttributeInteger('LastIntegration', $now);
            $energyID = $this->resolvedEnergyID();
            if ($energyID > 0 && IPS_VariableExists($energyID)) {
                $this->WriteAttributeFloat('EnergyCounterBase', floatval(GetValue($energyID)));
            }
        }

        //Thermische Leistung ueber die Zeit integrieren (Trapez waere uebertrieben, Rechteck reicht)
        $last = $this->ReadAttributeInteger('LastIntegration');
        $dt = $now - $last;
        if ($last > 0 && $dt > 0 && $dt <= 600) {
            $heatWh = $this->ReadAttributeFloat('HeatWhToday') + $this->getThermalPower() * $dt / 3600;
            $this->WriteAttributeFloat('HeatWhToday', $heatWh);
            [$spaceW, $dhwW] = $this->getThermalPowerSplit();
            $this->WriteAttributeFloat('SplitSpaceHeatWh', $this->ReadAttributeFloat('SplitSpaceHeatWh') + $spaceW * $dt / 3600);
            $this->WriteAttributeFloat('SplitDhwHeatWh', $this->ReadAttributeFloat('SplitDhwHeatWh') + $dhwW * $dt / 3600);
        }
        $this->WriteAttributeInteger('LastIntegration', $now);
        $this->splitElectricalEnergy($now);

        $this->updateDailyValues();
    }

    /**
     * Auswahl aus der Konfigurationsliste: Topic => aktiv. Nicht gelistete Topics gelten als aktiv.
     */
    private function getSelectionMap(): array
    {
        $map = [];
        $rows = json_decode((string) $this->ReadPropertyString('VariableList'), true);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (isset($row['Topic'])) {
                    $map[$row['Topic']] = boolval($row['Selected'] ?? true);
                }
            }
        }
        return $map;
    }

    private function isTopicSelected(string $topic): bool
    {
        $map = $this->getSelectionMap();
        return $map[$topic] ?? HeishaMonTopics::defaultSelected($topic);
    }

    /**
     * Alle Topics in Anzeige-Reihenfolge: zuerst die gespeicherte (per Drag & Drop
     * sortierte) Liste, danach noch unbekannte Topics in TopicMap-Reihenfolge.
     */
    /**
     * Gleicht eine gespeicherte Reihenfolge mit der tatsaechlichen Position der Variablen im
     * Objektbaum ab (Store-Review-Fund 28.09.2026): ApplyChanges() persistiert beim naechsten
     * Uebernehmen JEDES Listenfeld der offenen Maske, unabhaengig davon, ob der Nutzer gerade
     * DIESES Feld angefasst hat - zeigte die Maske also weiterhin nur die zuletzt gespeicherte
     * Reihenfolge, wurde eine Umsortierung von aussen (z.B. Ziehen im Objektbaum der Konsole)
     * beim naechsten Uebernehmen automatisch wieder ueberschrieben. Jetzt zeigt die offene
     * Maske die WIRKLICHE Reihenfolge; nur eine tatsaechliche Umsortierung IN der offenen
     * Maske selbst fuehrt danach noch zu einer aktiven IPS_SetPosition() in ApplyChanges().
     * Eintraege ohne existierende Variable (noch nie empfangen) haben keine echte Position und
     * behalten daher ihren bisherigen relativen Platz, gebuendelt ans Ende.
     */
    private function reconcileOrderWithLivePositions(array $items, callable $identFor): array
    {
        $sortKeys = [];
        foreach ($items as $item) {
            $variableID = @$this->GetIDForIdent($identFor($item));
            $sortKeys[$item] = $variableID === false ? [1, 0] : [0, IPS_GetObject($variableID)['ObjectPosition']];
        }
        $ordered = $items;
        usort($ordered, fn ($a, $b) => $sortKeys[$a] <=> $sortKeys[$b]);
        return $ordered;
    }

    private function getOrderedTopics(): array
    {
        $all = HeishaMonTopics::defaultOrder();
        $saved = [];
        $rows = json_decode((string) $this->ReadPropertyString('VariableList'), true);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (isset($row['Topic']) && in_array($row['Topic'], $all, true)) {
                    $saved[] = $row['Topic'];
                }
            }
        }
        foreach ($all as $topic) {
            if (!in_array($topic, $saved, true)) {
                $saved[] = $topic;
            }
        }
        return $saved;
    }

    /**
     * Topic => Variablen-Position, abgeleitet aus der Listen-Reihenfolge.
     */
    private function getPositionMap(): array
    {
        $map = [];
        $position = 10;
        foreach ($this->getOrderedTopics() as $topic) {
            $map[$topic] = $position;
            $position += 10;
        }
        return $map;
    }

    /**
     * Setzt Reihenfolge und Auswahl der Datenpunkte in der offenen Konfiguration
     * auf den Standard zurueck (Standard-Reihenfolge, alle aktiv). Persistiert wird
     * erst, wenn der Nutzer selbst "Aenderungen uebernehmen" klickt.
     */
    public function ResetVariableList()
    {
        $rows = $this->buildVariableListRows(HeishaMonTopics::defaultOrder(), []);
        $this->UpdateFormField('VariableList', 'values', json_encode($rows));
        echo $this->Translate('Order and selection reset in the open form - click "Apply changes" to save.');
    }

    /**
     * Frueher verwendete Standard-Uebersetzungen => Caption-Key.
     * Wird von UpdateVariableNames genutzt, um nur unveraenderte Standardnamen umzubenennen.
     */
    private const RENAMED_CAPTIONS = [
        'Eva outlet temperature'                      => 'Evaporator outlet temperature',
        'Rohrtemperatur außen'                        => 'Outside pipe temperature',
        'Rohrtemperatur innen'                        => 'Inside pipe temperature',
        'Pumpenleistung'                              => 'Pump duty',
        'Maximale Pumpenleistung'                     => 'Maximum pump duty',
        'Heizen Delta'                                => 'Heat delta',
        'Kühlen Delta'                                => 'Cool delta',
        'Warmwasser Heizdelta'                        => 'DHW heating delta',
        'Zone 1 Heizanforderung'                      => 'Zone 1 heat request temperature',
        'Zone 1 Kühlanforderung'                      => 'Zone 1 cool request temperature',
        'Zone 2 Heizanforderung'                      => 'Zone 2 heat request temperature',
        'Zone 2 Kühlanforderung'                      => 'Zone 2 cool request temperature',
        'Raum Urlaubsverschiebung'                    => 'Room holiday shift temperature',
        'Warmwasser Urlaubsverschiebung'              => 'DHW holiday shift temperature',
        'Solar Ein-Delta'                             => 'Solar on delta',
        'Solar Aus-Delta'                             => 'Solar off delta',
        'Einschaltzyklen'                             => 'Heatpump starts',
        'Heizstab Warmwasser erlaubt'                 => 'DHW heater allowed',
        'Heizstab Heizung erlaubt'                    => 'Room heater allowed',
        'Bivalent erweitert: Heizungs-Steuerung'      => 'Bivalent advanced heat control',
        'Bivalent erweitert: Warmwasser-Steuerung'    => 'Bivalent advanced DHW control',
        'Bivalent erweitert: Warmwasser-Verzögerung'  => 'Bivalent advanced DHW delay',
        'Bivalent erweitert: Startverzögerung'        => 'Bivalent advanced start delay',
        'Bivalent erweitert: Starttemperatur'         => 'Bivalent advanced start temperature',
        'Bivalent erweitert: Stoppverzögerung'        => 'Bivalent advanced stop delay',
        'Bivalent erweitert: Stopptemperatur'         => 'Bivalent advanced stop temperature',
        //Cap-Umbenennung v1.13.2 ("valve PID" -> "mixing valve position"): sowohl der alte
        //deutsche als auch der alte englische Standardname muessen erkannt werden
        'Zone 1 Ventil PID'                           => 'Zone 1 mixing valve position',
        'Zone 2 Ventil PID'                           => 'Zone 2 mixing valve position',
        'Zone 1 valve PID'                            => 'Zone 1 mixing valve position',
        'Zone 2 valve PID'                            => 'Zone 2 mixing valve position'
    ];

    /**
     * Benennt Variablen mit altem Standardnamen auf die aktuelle Uebersetzung um.
     * Selbst vergebene Namen werden nicht angefasst.
     */
    public function UpdateVariableNames()
    {
        $count = 0;
        foreach (HeishaMonTopics::topics() as $topic => $definition) {
            $variableID = @$this->GetIDForIdent(HeishaMonTopics::identFromTopic($topic));
            if ($variableID === false) {
                continue;
            }
            $target = $this->Translate($definition['cap']);
            $current = IPS_GetName($variableID);
            if ($current == $target) {
                continue;
            }
            //nur Standardnamen umbenennen: englischer Caption-Key oder bekannte alte Uebersetzung
            $isOldDefault = ($current == $definition['cap'])
                || (isset(self::RENAMED_CAPTIONS[$current]) && self::RENAMED_CAPTIONS[$current] == $definition['cap']);
            if ($isOldDefault) {
                IPS_SetName($variableID, $target);
                $count++;
            }
        }
        //Linknamen in der Linkstruktur nachziehen
        $this->maintainLinkTree();
        echo sprintf($this->Translate('%d variable names updated'), $count);
    }

    /**
     * Merkt sich, welche Topics die Anlage tatsaechlich sendet (Spalte "Empfangen" in der Konfiguration).
     */
    private function rememberSeenTopic(string $topic)
    {
        $seen = json_decode((string) $this->ReadAttributeString('SeenTopics'), true) ?: [];
        if (!in_array($topic, $seen)) {
            $seen[] = $topic;
            $this->WriteAttributeString('SeenTopics', json_encode($seen));
        }
    }

    /**
     * Pflegt die optionale Linkstruktur: <Zielort>/<Instanzname>/<Gruppe>/<Link auf Variable>.
     * Nur aktivierte, vorhandene Datenpunkte werden verlinkt; Links abgewaehlter
     * Datenpunkte werden entfernt, leere Gruppen geloescht.
     */
    private function maintainLinkTree()
    {
        if (!$this->ReadPropertyBoolean('CreateLinks')) {
            return;
        }
        $parentID = $this->ReadPropertyInteger('LinksLocation');
        if ($parentID <= 0 || !IPS_ObjectExists($parentID)) {
            return;
        }

        //Wurzelkategorie pro Instanz
        $rootIdent = 'HEISHA_LINKROOT_' . $this->InstanceID;
        $rootID = @IPS_GetObjectIDByIdent($rootIdent, $parentID);
        if ($rootID === false) {
            $rootID = IPS_CreateCategory();
            IPS_SetParent($rootID, $parentID);
            IPS_SetIdent($rootID, $rootIdent);
            IPS_SetName($rootID, IPS_GetName($this->InstanceID));
        }

        //Gewuenschte Links je Gruppe zusammenstellen, in der Reihenfolge der Datenpunkt-Liste
        $selection = $this->getSelectionMap();
        $desired = [];
        foreach ($this->getOrderedTopics() as $topic) {
            if (!($selection[$topic] ?? HeishaMonTopics::defaultSelected($topic))) {
                continue;
            }
            $variableID = @$this->GetIDForIdent(HeishaMonTopics::identFromTopic($topic));
            if ($variableID === false) {
                continue;
            }
            $desired[HeishaMonTopics::groupForTopic($topic)]['HEISHA_LNK_' . HeishaMonTopics::identFromTopic($topic)] = $variableID;
        }
        //Modul-eigene Variablen ausserhalb der TopicMap
        $extraIdents = [
            'Reachable'             => 'Operation',
            'Operating_Mode_Norm'   => 'Operation',
            'Heat_Output_Total'     => 'Power & COP',
            'Stats_WifiQuality'     => 'Board diagnostics',
            'Stats_Uptime'          => 'Board diagnostics',
            'Stats_MqttReconnects'  => 'Board diagnostics',
            'Stats_ReadQuality'     => 'Board diagnostics',
            'Stats_RulesActive'     => 'Board diagnostics',
            'Stats_FirmwareVersion' => 'Board diagnostics',
            'FirmwareUpdate'        => 'Board diagnostics',
            'Power_Total'        => 'Power & COP',
            'COP_Internal'       => 'Power & COP',
            'COP_Measured'       => 'Power & COP',
            'Heat_Energy_Today'  => 'Power & COP',
            'Power_Energy_Today' => 'Power & COP',
            'COP_Today'          => 'Power & COP',
            'Space_Heat_Today'    => 'Power & COP',
            'DHW_Heat_Today'      => 'Power & COP',
            'Space_Power_Today'   => 'Power & COP',
            'DHW_Power_Today'     => 'Power & COP',
            'Standby_Power_Today' => 'Power & COP',
            'COP_Space_Today'     => 'Power & COP',
            'COP_DHW_Today'       => 'Power & COP'
        ];
        foreach ($extraIdents as $ident => $group) {
            $variableID = @$this->GetIDForIdent($ident);
            if ($variableID !== false) {
                $desired[$group]['HEISHA_LNK_' . $ident] = $variableID;
            }
        }
        //1-Wire-Sensoren, ebenfalls nur aktivierte
        foreach ($this->getOrderedOneWireAddresses() as $address) {
            if (!$this->isOneWireSelected($address)) {
                continue;
            }
            $variableID = @$this->GetIDForIdent('OneWire_' . $address);
            if ($variableID !== false) {
                $desired['1-Wire sensors']['HEISHA_LNK_OneWire_' . $address] = $variableID;
            }
        }

        foreach (HeishaMonTopics::groupOrder() as $index => $group) {
            $groupIdent = 'HEISHA_GRP_' . preg_replace('/[^A-Za-z0-9]/', '', $group);
            $categoryID = @IPS_GetObjectIDByIdent($groupIdent, $rootID);
            $links = $desired[$group] ?? [];

            if ($categoryID === false) {
                if (count($links) == 0) {
                    continue;
                }
                $categoryID = IPS_CreateCategory();
                IPS_SetParent($categoryID, $rootID);
                IPS_SetIdent($categoryID, $groupIdent);
                IPS_SetName($categoryID, $this->Translate($group));
                IPS_SetPosition($categoryID, $index);
            }

            //verwaltete Links entfernen, deren Datenpunkt abgewaehlt oder verschwunden ist
            foreach (IPS_GetChildrenIDs($categoryID) as $childID) {
                $child = IPS_GetObject($childID);
                if ($child['ObjectType'] == OBJECTTYPE_LINK && strpos($child['ObjectIdent'], 'HEISHA_LNK_') === 0 && !isset($links[$child['ObjectIdent']])) {
                    IPS_DeleteLink($childID);
                }
            }

            $position = 0;
            foreach ($links as $linkIdent => $variableID) {
                $linkID = @IPS_GetObjectIDByIdent($linkIdent, $categoryID);
                if ($linkID === false) {
                    $linkID = IPS_CreateLink();
                    IPS_SetParent($linkID, $categoryID);
                    IPS_SetIdent($linkID, $linkIdent);
                }
                //nur bei Abweichung schreiben, um keine unnoetigen Objekt-Updates auszuloesen
                if (IPS_GetLink($linkID)['TargetID'] != $variableID) {
                    IPS_SetLinkTargetID($linkID, $variableID);
                }
                if (IPS_GetName($linkID) != IPS_GetName($variableID)) {
                    IPS_SetName($linkID, IPS_GetName($variableID));
                }
                if (IPS_GetObject($linkID)['ObjectPosition'] != $position) {
                    IPS_SetPosition($linkID, $position);
                }
                $position++;
            }

            //leere Gruppe aufraeumen
            if (count($links) == 0 && count(IPS_GetChildrenIDs($categoryID)) == 0) {
                IPS_DeleteCategory($categoryID);
            }
        }
    }

    private function registerExternalMessages()
    {
        foreach ($this->GetMessageList() as $senderID => $messages) {
            if (in_array(VM_UPDATE, $messages)) {
                $this->UnregisterMessage($senderID, VM_UPDATE);
            }
        }
        foreach ($this->GetReferenceList() as $referenceID) {
            $this->UnregisterReference($referenceID);
        }
        foreach ([$this->resolvedPowerID(), $this->resolvedEnergyID()] as $variableID) {
            if ($variableID > 0 && IPS_VariableExists($variableID)) {
                $this->RegisterMessage($variableID, VM_UPDATE);
                $this->RegisterReference($variableID);
            }
        }
    }

    /**
     * Summe der thermischen Leistung (Heizen + Kuehlen + Warmwasser) in Watt.
     */
    /**
     * Thermische Leistung getrennt nach Heizen/Kuehlen und Warmwasser: [Raum-W, Warmwasser-W]. Gleiche Quellenwahl
     * wie getThermalPower() (Extra-Datenblock, wenn vorhanden).
     */
    private function getThermalPowerSplit(): array
    {
        $space = $this->sumPowerIdents(['Heat_Power_Production_Extra', 'Cool_Power_Production_Extra'], ['Heat_Power_Production', 'Cool_Power_Production']);
        $dhw = $this->sumPowerIdents(['DHW_Power_Production_Extra'], ['DHW_Power_Production']);
        return [$space, $dhw];
    }

    /**
     * Teilt den Stromverbrauch seit dem letzten Aufruf (Zuwachs des Energiezaehlers) der Betriebsart zu, die gerade arbeitet:
     * laeuft der Verdichter und steht das 3-Wege-Ventil auf Warmwasser, geht er ins Warmwasser, sonst ins Heizen (auch Kuehlen);
     * laeuft der Verdichter nicht, ist es Bereitschaft (Steuerung, Pumpen, Kurbelwannenheizung). Die Zuordnung gilt fuer das
     * ganze Intervall (60 s) und ist damit an den Umschaltpunkten ungenau, im Tagesmittel aber belastbar.
     */
    private function splitElectricalEnergy(int $now)
    {
        $energyID = $this->resolvedEnergyID();
        if ($energyID <= 0 || !IPS_VariableExists($energyID)) {
            return;
        }
        $counter = floatval(GetValue($energyID));
        $last = $this->ReadAttributeFloat('SplitCounterLast');
        $this->WriteAttributeFloat('SplitCounterLast', $counter);
        if ($last < 0 || $counter < $last) {
            return;
        }
        $delta = $counter - $last;
        if ($delta <= 0 || $delta > 5) {
            //kein Zuwachs, oder unglaubwuerdig viel auf einmal (Zaehlerwechsel/Luecke): nicht zuordnen
            return;
        }
        $frequency = $this->emsRunValue('Compressor_Freq');
        [$spaceW, $dhwW] = $this->getThermalPowerSplit();
        $running = ($frequency !== null && floatval($frequency) > 0) || ($spaceW + $dhwW) > 0;
        if (!$running) {
            $attribute = 'SplitStandbyElKwh';
        } else {
            $valve = $this->emsRunValue('ThreeWay_Valve_State');
            $attribute = $valve !== null && intval($valve) === 1 ? 'SplitDhwElKwh' : 'SplitSpaceElKwh';
        }
        $this->WriteAttributeFloat($attribute, $this->ReadAttributeFloat($attribute) + $delta);
    }

    private function getThermalPower(): float
    {
        return $this->sumPowerIdents(
            ['Heat_Power_Production_Extra', 'Cool_Power_Production_Extra', 'DHW_Power_Production_Extra'],
            ['Heat_Power_Production', 'Cool_Power_Production', 'DHW_Power_Production']
        );
    }

    /**
     * Summe der Leistungswerte. Meldet die Anlage den Extra-Datenblock (K/L-Serie und neuer),
     * zaehlen ausschliesslich dessen Werte: die alten main/*_Power_*-Topics liefern dort laut
     * Firmware-Doku ungueltige Werte (z.B. -200). Sonst die alten Topics wie bisher.
     */
    private function sumPowerIdents(array $extraIdents, array $standardIdents): float
    {
        $idents = $standardIdents;
        foreach ($extraIdents as $ident) {
            if (@$this->GetIDForIdent($ident) !== false) {
                $idents = $extraIdents;
                break;
            }
        }
        $sum = 0.0;
        foreach ($idents as $ident) {
            $variableID = @$this->GetIDForIdent($ident);
            if ($variableID !== false) {
                $sum += floatval(GetValue($variableID));
            }
        }
        return $sum;
    }

    /**
     * Erzeugt das parametrisierte Taktschutz-Regelwerk (Vorlage: Compressor-Short-Cycle-Guard
     * aus dem HeishaMon-Repo, Examples/Rules/). Nach einem Verdichterstopp wird der
     * Wiederanlauf fuer die konfigurierte Zeit unterdrueckt (Heizanforderung -5 als Sentinel),
     * nur bei mildem Wetter und nicht waehrend einer Abtauung; faellt die Aussentemperatur
     * unter die Schwelle, endet die Sperre sofort. Ein einziger Restore-Pfad (timer=1).
     *
     * Optional ein zweiter, unabhaengiger Zweig fuer den Kuehlbetrieb (timer=2, eigener
     * Sentinel auf @Z1_Cool_Request_Temp): die Heizanforderung wird beim Kuehlen von der
     * Anlage nicht angesteuert, daher greift der Heiz-Zweig dort nicht - siehe Dietmars
     * Nachfrage vom 21.08.2026 (Taktung trat waehrend Kuehlbetrieb auf, Heiz-Guard wirkungslos).
     * Bei Kaelte hat der Heiz-Zweig Vorrang vor Wiederanlauf-Sperre (Schwelle als Untergrenze);
     * bei Kuehlung ist es spiegelbildlich Hitze, die Vorrang hat (Schwelle als Obergrenze).
     */
    private function buildShortCycleGuardRules(int $offMinutes, int $minOutsideTemp, bool $coolingEnabled, int $maxOutsideTempCool): string
    {
        $seconds = max(60, $offMinutes * 60);
        $rules = "on System#Boot then\n" .
            "   setTimer(1, 60);\n" .
            ($coolingEnabled ? "   setTimer(2, 60);\n" : '') .
            "end\n\n" .
            "on @Compressor_Freq then\n" .
            "   if @Compressor_Freq == 0 && @Defrosting_State == 0 && @Outside_Temp >= $minOutsideTemp && @Z1_Heat_Request_Temp == 0 then\n" .
            "      @SetZ1HeatRequestTemperature = -5;\n" .
            "      setTimer(1, $seconds);\n" .
            "   end\n" .
            ($coolingEnabled
                ? "   if @Compressor_Freq == 0 && @Outside_Temp <= $maxOutsideTempCool && @Z1_Cool_Request_Temp == 0 then\n" .
                  "      @SetZ1CoolRequestTemperature = -5;\n" .
                  "      setTimer(2, $seconds);\n" .
                  "   end\n"
                : '') .
            "end\n\n" .
            "on timer=1 then\n" .
            "   if @Z1_Heat_Request_Temp == -5 then\n" .
            "      @SetZ1HeatRequestTemperature = 0;\n" .
            "   end\n" .
            "end\n\n" .
            "on @Outside_Temp then\n" .
            "   if @Outside_Temp < $minOutsideTemp && @Z1_Heat_Request_Temp == -5 then\n" .
            "      setTimer(1, 1);\n" .
            "   end\n";
        if ($coolingEnabled) {
            $rules .= "   if @Outside_Temp > $maxOutsideTempCool && @Z1_Cool_Request_Temp == -5 then\n" .
                "      setTimer(2, 1);\n" .
                "   end\n";
        }
        $rules .= "end\n";
        if ($coolingEnabled) {
            $rules .= "\non timer=2 then\n" .
                "   if @Z1_Cool_Request_Temp == -5 then\n" .
                "      @SetZ1CoolRequestTemperature = 0;\n" .
                "   end\n" .
                "end\n";
        }
        return $rules;
    }

    /**
     * Spielt das parametrisierte Taktschutz-Regelwerk auf die HeishaMon-Platine
     * (POST /saverules, gleiches Format wie deren eigene Weboberflaeche). ACHTUNG:
     * ersetzt das komplette dort gespeicherte Regelwerk - die Firmware validiert den
     * Upload selbst und behaelt bei Fehlern das alte Regelwerk.
     */
    public function DeployShortCycleGuard()
    {
        $candidates = $this->boardCandidates();
        if ($candidates === []) {
            echo $this->Translate('Please enter the HeishaMon IP address first.');
            return;
        }
        $rules = $this->buildShortCycleGuardRules(
            (int) $this->ReadPropertyInteger('GuardOffMinutes'),
            (int) $this->ReadPropertyInteger('GuardMinOutsideTemp'),
            $this->ReadPropertyBoolean('GuardCoolingEnabled'),
            (int) $this->ReadPropertyInteger('GuardMaxOutsideTempCool')
        );
        $result = false;
        foreach ($candidates as $deviceIP) {
            $result = $this->sendHttpPost('http://' . $deviceIP . '/saverules', http_build_query(['rules' => $rules]));
            if ($result !== false) {
                break;
            }
        }
        if ($result === false) {
            echo sprintf($this->Translate('Upload failed - HeishaMon at %s is not reachable via HTTP.'), implode(', ', $candidates));
            return;
        }
        echo $this->Translate('Ruleset uploaded. HeishaMon validates it itself - an invalid ruleset is discarded and the previous one stays active (see the HeishaMon console for details).');
    }

    /**
     * Neustart-Watchdog (Timer, minuetlich): Ist die Waermepumpe laenger als konfiguriert
     * per MQTT offline, wird ueber den /reboot-Endpunkt der Firmware ein Platinen-Neustart
     * angestossen. Hilft im haeufigsten Haenger-Fall (MQTT tot, Webserver antwortet noch);
     * ist die Platine komplett vom Netz, greift die Firmware-eigene Reconnect-Logik.
     * 30 Minuten Cooldown zwischen Versuchen, gegen Neustart-Schleifen.
     */
    public function CheckRebootWatchdog()
    {
        $reachableID = @$this->GetIDForIdent('Reachable');
        if ($reachableID !== false && (bool) GetValue($reachableID)) {
            $this->WriteAttributeInteger('OfflineSince', 0);
            return;
        }
        $offlineSince = $this->ReadAttributeInteger('OfflineSince');
        if ($offlineSince == 0) {
            //offline ohne bekannten Beginn (z.B. IPS-Neustart wahrend Offline-Phase)
            $this->WriteAttributeInteger('OfflineSince', time());
            return;
        }
        $threshold = max(2, $this->ReadPropertyInteger('RebootWatchdogMinutes')) * 60;
        if (time() - $offlineSince < $threshold) {
            return;
        }
        if (time() - $this->ReadAttributeInteger('LastRebootAttempt') < 1800) {
            return;
        }
        //waehrend eines Firmware-Updates ist die Platine absichtlich offline
        $candidates = $this->boardCandidates();
        if (time() < $this->ReadAttributeInteger('FirmwareBusyUntil') || $candidates === []) {
            return;
        }
        $this->WriteAttributeInteger('LastRebootAttempt', time());
        $result = false;
        foreach ($candidates as $deviceIP) {
            $result = $this->sendHttpGet('http://' . $deviceIP . '/reboot');
            if ($result !== false) {
                break;
            }
        }
        $this->LogMessage(
            $result === false
                ? sprintf($this->Translate('Reboot watchdog: heat pump offline for %d minutes, but HeishaMon at %s does not respond to HTTP either - a power cycle may be required.'), intdiv(time() - $offlineSince, 60), $deviceIP)
                : sprintf($this->Translate('Reboot watchdog: heat pump offline for %d minutes - restart of the HeishaMon board triggered.'), intdiv(time() - $offlineSince, 60)),
            KL_WARNING
        );
    }

    /**
     * HTTP-GET, gleiche Stream-Basis wie sendHttpPost. Rueckgabe: Antwort-Body oder false.
     */
    protected function sendHttpGet(string $url)
    {
        $context = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 5]]);
        return @file_get_contents($url, false, $context);
    }

    /**
     * HTTP-POST als Formulardaten. Bewusst ueber PHP-Streams statt Sys_GetURLContentEx -
     * letzteres kennt laut IPS-Doku nur Timeout/Auth/SSL-Optionen und ignoriert
     * Method/Content stillschweigend (es ginge ein GET raus, den der HeishaMon-Webserver
     * ablehnt). Rueckgabe: Antwort-Body oder false.
     */
    protected function sendHttpPost(string $url, string $body)
    {
        $context = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $body,
                'timeout' => 5
            ]
        ]);
        return @file_get_contents($url, false, $context);
    }

    /**
     * Energiespar-Pruefung: bewertet die von der Anlage empfangenen Einstellwerte gegen
     * Richtwerte aus den dokumentierten HeishaMon-Beispielregelwerken (Examples/Rules/)
     * und dem Panasonic-Servicehandbuch. Reine Anzeige - es wird nichts veraendert.
     * Liefert Zeilen als [Symbol, Text]; Pruefungen ohne Datenbasis entfallen still.
     */
    private function buildEnergySavingFindings(): array
    {
        $value = function (string $ident) {
            $variableID = @$this->GetIDForIdent($ident);
            return $variableID === false ? null : GetValue($variableID);
        };
        $findings = [];

        //Takt-Analyse aus den echten Zaehlern - der aussagekraeftigste Einzelbefund
        $starts = $value('Operations_Counter');
        $hours = $value('Operations_Hours');
        if ($starts !== null && $hours !== null && $starts > 100 && $hours > 100) {
            $hoursPerStart = $hours / $starts;
            if ($hoursPerStart < 0.5) {
                $findings[] = ['⚠️', sprintf($this->Translate('The unit short-cycles: on average %.1f minutes of runtime per compressor start. Frequent starts cost efficiency and compressor lifetime - consider the short-cycle guard ruleset and a flatter heating curve.'), $hoursPerStart * 60)];
            } elseif ($hoursPerStart < 1.0) {
                $findings[] = ['💡', sprintf($this->Translate('On average %.1f minutes of runtime per compressor start - acceptable, but longer runtimes would improve efficiency.'), $hoursPerStart * 60)];
            } else {
                $findings[] = ['✅', sprintf($this->Translate('Good runtime per compressor start (%.1f hours on average).'), $hoursPerStart)];
            }
        }

        //Warmwasser-Sollwert
        $dhwTarget = $value('DHW_Target_Temp');
        if ($dhwTarget !== null && $dhwTarget > 0) {
            if ($dhwTarget > 52) {
                $findings[] = ['⚠️', sprintf($this->Translate('DHW target temperature %d °C is high - each degree less improves the COP noticeably. The reference ruleset uses 43-50 °C depending on outside temperature; legionella protection is covered by the sterilization program.'), $dhwTarget)];
            } elseif ($dhwTarget > 50) {
                $findings[] = ['💡', sprintf($this->Translate('DHW target temperature %d °C - a small reduction usually goes unnoticed and saves energy.'), $dhwTarget)];
            } else {
                $findings[] = ['✅', sprintf($this->Translate('DHW target temperature %d °C is in the efficient range.'), $dhwTarget)];
            }
        }

        //Warmwasser-Nachheiz-Hysterese (negativ; kleiner Betrag = springt oft an)
        $dhwDelta = $value('DHW_Heat_Delta');
        if ($dhwDelta !== null && $dhwDelta < 0 && $dhwDelta > -5) {
            $findings[] = ['💡', sprintf($this->Translate('DHW reheat delta %d K is narrow - the tank reheats often. A wider delta (e.g. -8 K) means fewer, longer DHW runs.'), $dhwDelta)];
        }

        //Heizstab-Freigaben
        $heaterOutdoor = $value('Heater_On_Outdoor_Temp');
        if ($heaterOutdoor !== null && $heaterOutdoor > -5) {
            $findings[] = ['💡', sprintf($this->Translate('Backup heater is allowed from %d °C outside temperature - the electric heater is the most expensive heat source. If the heat pump covers the load on its own, a lower enable temperature saves money.'), $heaterOutdoor)];
        }
        $heaterDelay = $value('Heater_Delay_Time');
        if ($heaterDelay !== null && $heaterDelay > 0 && $heaterDelay < 60) {
            $findings[] = ['💡', sprintf($this->Translate('Backup heater delay is only %d minutes - a longer delay gives the compressor more time before the expensive heater kicks in.'), $heaterDelay)];
        }

        //Heizgrenze
        $heatingOff = $value('Heating_Off_Outdoor_Temp');
        if ($heatingOff !== null && $heatingOff > 17) {
            $findings[] = ['💡', sprintf($this->Translate('Heating stays enabled up to %d °C outside temperature - lowering the heating-off threshold shortens the heating season.'), $heatingOff)];
        }

        //Vorlauf-Solltemperatur der Heizkurve
        $curveHigh = $value('Z1_Heat_Curve_Target_High_Temp');
        if ($curveHigh !== null && $curveHigh > 50) {
            $findings[] = ['⚠️', sprintf($this->Translate('Heating curve target of %d °C flow temperature is very high - every degree of flow temperature costs roughly 2-3%% efficiency. Check whether a flatter curve still keeps the rooms warm.'), $curveHigh)];
        }

        //Pumpenansteuerung
        $maxDuty = $value('Max_Pump_Duty');
        if ($maxDuty !== null && $maxDuty > 200) {
            $findings[] = ['💡', sprintf($this->Translate('Maximum pump duty %d is close to the limit - the reference ruleset caps it at 112 (quiet) / 170 (boost). A lower cap saves pump energy and noise; make sure the flow stays sufficient.'), $maxDuty)];
        }

        if (count($findings) == 0) {
            $findings[] = ['✅', $this->Translate('No findings - either the settings look efficient or the relevant datapoints have not been received yet.')];
        }
        return $findings;
    }

    /**
     * Monitoring-Datenpunkte, die fuer Zeitreihen-Kacheln archiviert werden sollen.
     * true = kumulativer Zaehler (Archiv-Aggregation "Zaehler": liefert den Zuwachs je
     * Periode, z.B. Starts pro Tag), false = Momentanwert (Standard-Aggregation).
     */
    private const ARCHIVE_IDENTS = [
        'Power_Total'        => false,
        'Heat_Output_Total'  => false,
        'Main_Inlet_Temp'    => false,
        'Main_Outlet_Temp'   => false,
        'Outside_Temp'       => false,
        'Defrosting_State'   => false,
        'COP_Measured'       => false,
        'COP_Internal'       => false,
        'COP_Today'          => false,
        'Space_Heat_Today'    => false,
        'DHW_Heat_Today'      => false,
        'Space_Power_Today'   => false,
        'DHW_Power_Today'     => false,
        'Standby_Power_Today' => false,
        'COP_Space_Today'     => false,
        'COP_DHW_Today'       => false,
        'Operations_Counter' => true,
        'Operations_Hours'   => true,
        //Platinen-Diagnose: Verlauf von WLAN-Qualitaet und MQTT-Neuverbindungen ist die
        //Datenbasis fuer die Aussetzer-Analyse
        'Stats_WifiQuality'     => false,
        'Stats_MqttReconnects'  => true
    ];

    /**
     * Aktiviert die Archivierung der Monitoring-Datenpunkte - je Variable nur EINMAL
     * (Attribut ArchivedIdents), damit eine spaetere manuelle Abwahl des Nutzers im
     * Archiv-Handler erhalten bleibt (gleiche Nutzer-Hoheits-Logik wie bei Profilen).
     * Das Abwaehlen der Formular-Option stoppt nur kuenftige Aktivierungen, bereits
     * aktives Logging bleibt unangetastet.
     */
    private function maintainMonitoringArchive()
    {
        if (!$this->ReadPropertyBoolean('ArchiveMonitoring')) {
            return;
        }
        $archives = IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
        if (count($archives) == 0) {
            return;
        }
        $archiveID = $archives[0];
        $done = json_decode((string) $this->ReadAttributeString('ArchivedIdents'), true) ?: [];
        foreach (self::ARCHIVE_IDENTS as $ident => $isCounter) {
            if (in_array($ident, $done)) {
                continue;
            }
            $variableID = @$this->GetIDForIdent($ident);
            if ($variableID === false) {
                continue; //Variable existiert noch nicht - naechster Versuch bei Neuanlage
            }
            if (!AC_GetLoggingStatus($archiveID, $variableID)) {
                AC_SetLoggingStatus($archiveID, $variableID, true);
                if ($isCounter) {
                    AC_SetAggregationType($archiveID, $variableID, 1);
                }
            }
            $done[] = $ident;
        }
        //Store-Review-Fund (28.09.2026): AC_Set* wirkt seit IPS 5.5 sofort (Archiv arbeitet
        //intern ueber Attribute statt Properties) - IPS_ApplyChanges auf die Archiv-Instanz
        //ist seither ueberfluessig.
        $this->WriteAttributeString('ArchivedIdents', json_encode($done));
    }

    /**
     * Fuehrt die thermische Gesamtleistung (Summe der Erzeugungswerte) als Variable nach.
     */
    private function updateHeatOutputTotal()
    {
        if (@$this->GetIDForIdent('Heat_Output_Total') !== false) {
            $this->SetValue('Heat_Output_Total', $this->getThermalPower());
        }
    }

    private function getElectricalPower(): float
    {
        return $this->sumPowerIdents(
            ['Heat_Power_Consumption_Extra', 'Cool_Power_Consumption_Extra', 'DHW_Power_Consumption_Extra'],
            ['Heat_Power_Consumption', 'Cool_Power_Consumption', 'DHW_Power_Consumption']
        );
    }

    /**
     * COP aus den HeishaMon-eigenen Schaetzwerten, bei jedem Empfang der Leistungs-Topics.
     */
    private function updateInternalCOP()
    {
        $ident = 'COP_Internal';
        if (@$this->GetIDForIdent($ident) === false) {
            $this->MaintainVariable($ident, $this->Translate('COP (HeishaMon estimate)'), VARIABLETYPE_FLOAT, [
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                'DIGITS'       => 2
            ], 200, true);
        }
        $consumption = $this->getElectricalPower();
        $this->SetValue($ident, $consumption > 0 ? round($this->getThermalPower() / $consumption, 2) : 0.0);
    }

    /**
     * COP aus der gemessenen elektrischen Leistung des Stromzaehlers.
     */
    private function updateMeasuredCOP(float $electricalPower)
    {
        if (@$this->GetIDForIdent('COP_Measured') === false) {
            return;
        }
        $minPower = $this->ReadPropertyFloat('COPMinPower');
        $cop = 0.0;
        if ($electricalPower >= $minPower) {
            //Obergrenze gegen Ausreisser beim Anlaufen/Takten
            $cop = round(min($this->getThermalPower() / $electricalPower, 15), 2);
        }
        $this->SetValue('COP_Measured', $cop);
    }

    /**
     * Tageswerte: Stromverbrauch aus dem Energiezaehler, Waermemenge aus der Integration,
     * daraus die Tages-Arbeitszahl.
     */
    private function updateDailyValues()
    {
        $energyID = $this->resolvedEnergyID();
        if ($energyID <= 0 || !IPS_VariableExists($energyID) || @$this->GetIDForIdent('COP_Today') === false) {
            return;
        }

        $counter = floatval(GetValue($energyID));
        $base = $this->ReadAttributeFloat('EnergyCounterBase');
        //Erststart oder Zaehler wurde zurueckgesetzt/getauscht
        if ($base < 0 || $counter < $base) {
            $base = $counter;
            $this->WriteAttributeFloat('EnergyCounterBase', $base);
        }

        $electricalKwh = $counter - $base;
        $heatKwh = $this->ReadAttributeFloat('HeatWhToday') / 1000;

        $this->SetValue('Power_Energy_Today', round($electricalKwh, 3));
        $this->SetValue('Heat_Energy_Today', round($heatKwh, 3));
        //Erst ab einer Mindestenergie rechnen, sonst dominiert das Rauschen
        $this->SetValue('COP_Today', $electricalKwh >= 0.05 ? round($heatKwh / $electricalKwh, 2) : 0.0);

        //Aufschluesselung nach Heizen / Warmwasser / Bereitschaft
        $spaceHeat = $this->ReadAttributeFloat('SplitSpaceHeatWh') / 1000;
        $dhwHeat = $this->ReadAttributeFloat('SplitDhwHeatWh') / 1000;
        $spaceEl = $this->ReadAttributeFloat('SplitSpaceElKwh');
        $dhwEl = $this->ReadAttributeFloat('SplitDhwElKwh');
        $standbyEl = $this->ReadAttributeFloat('SplitStandbyElKwh');
        $splitValues = [
            'Space_Heat_Today'    => round($spaceHeat, 3),
            'DHW_Heat_Today'      => round($dhwHeat, 3),
            'Space_Power_Today'   => round($spaceEl, 3),
            'DHW_Power_Today'     => round($dhwEl, 3),
            'Standby_Power_Today' => round($standbyEl, 3),
            'COP_Space_Today'     => $spaceEl >= 0.05 ? round($spaceHeat / $spaceEl, 2) : 0.0,
            'COP_DHW_Today'       => $dhwEl >= 0.05 ? round($dhwHeat / $dhwEl, 2) : 0.0
        ];
        foreach ($splitValues as $ident => $value) {
            if (@$this->GetIDForIdent($ident) !== false) {
                $this->SetValue($ident, $value);
            }
        }
    }

    public function ReceiveData($JSONString)
    {
        $buffer = json_decode($JSONString, true);
        if (!is_array($buffer) || !array_key_exists('Topic', $buffer)) {
            return '';
        }

        //Beim Neuladen der Instanz (Modul-Update, Kernel-Reload) ist das Modulobjekt kurz nicht an den Kernel
        //gebunden ("InstanceInterface is not available"): Translate() und andere Aufrufe liefern dann false und
        //ein streng typisierter Aufruf bricht mit einem TypeError ab (Live-Fund 18.10.2026 bei maintainStatsVariable).
        //Die Nachricht wird in dem Fall verworfen - die Platine veroeffentlicht regelmaessig neu.
        if (@$this->Translate('Reachable') === false) {
            return '';
        }

        $baseTopic = $this->ReadPropertyString('MQTTTopic');
        $topic = $buffer['Topic'];
        $payload = strval($buffer['Payload']);

        if (strpos($topic, $baseTopic . '/') !== 0) {
            return '';
        }
        $subTopic = substr($topic, strlen($baseTopic) + 1);

        //Verfuegbarkeit (Last Will Topic)
        if ($subTopic == 'LWT') {
            $online = $payload == 'Online';
            $this->SetValue('Reachable', $online);
            //Offline-Beginn fuer den Neustart-Watchdog festhalten
            if ($online) {
                $this->WriteAttributeInteger('OfflineSince', 0);
            } elseif ($this->ReadAttributeInteger('OfflineSince') == 0) {
                $this->WriteAttributeInteger('OfflineSince', time());
            }
            return '';
        }

        //1-Wire-Sensoren (z.B. DS18B20) senden auf einem dynamischen, adressabhaengigen
        //Topic statt der festen TopicMap - eigene Erkennung und Variablenpflege.
        if (preg_match('/^1wire\/([0-9a-fA-F]+)$/', $subTopic, $matches)) {
            $this->receiveOneWire(strtoupper($matches[1]), $payload);
            return '';
        }

        //Adresse der Platine: bei jeder MQTT-Verbindung auf <base>/ip (retained)
        if ($subTopic == 'ip') {
            $this->receiveBoardIp($payload);
            return '';
        }

        //Platinen-Diagnose: HeishaMon publiziert zyklisch ein Status-JSON auf <base>/stats
        if ($subTopic == 'stats') {
            $this->receiveStats($payload);
            return '';
        }

        //Zustand der Relais und Zusatz-GPIOs der grossen Platine (Firmware 4.3 und neuer, retained):
        //<base>/gpio/relay/one|two/state und <base>/gpio/extra/1..5/state, Werte 0/1
        if (preg_match('#^gpio/(?:relay/(one|two)|extra/([1-5]))/state$#', $subTopic, $matches)) {
            $this->receiveGpioState($matches[1] !== '' ? ($matches[1] === 'one' ? 'GpioRelay1' : 'GpioRelay2') : 'GpioExtra' . $matches[2], $payload);
            return '';
        }

        $topics = HeishaMonTopics::topics();
        if (!array_key_exists($subTopic, $topics)) {
            if ($this->ReadPropertyBoolean('DebugUnknownTopics')) {
                $this->SendDebug('Unknown Topic', $subTopic . ' = ' . $payload, 0);
            }
            return '';
        }

        $this->rememberSeenTopic($subTopic);

        $definition = $topics[$subTopic];
        $ident = HeishaMonTopics::identFromTopic($subTopic);

        //Bestehende (auch ausgeblendete) Variablen werden weiter aktualisiert,
        //neue entstehen nur fuer aktivierte Datenpunkte
        if (@$this->GetIDForIdent($ident) === false) {
            if (!$this->isTopicSelected($subTopic)) {
                return '';
            }
            $this->maintainTopicVariable($ident, $subTopic, $definition);
            //neue Variable sofort in die Linkstruktur aufnehmen
            $this->maintainLinkTree();
            //Monitoring-Datenpunkte direkt bei Neuanlage archivieren
            if (array_key_exists($ident, self::ARCHIVE_IDENTS)) {
                $this->maintainMonitoringArchive();
            }
        }

        switch ($definition['kind']) {
            case 'bool':
                $this->SetValue($ident, intval($payload) == 1);
                break;
            case 'int':
            case 'enum':
                $this->SetValue($ident, intval($payload));
                break;
            case 'float':
                //optionaler Skalierungsfaktor (z.B. S0-WatthourTotal: Wh -> kWh)
                $this->SetValue($ident, floatval($payload) * ($definition['scale'] ?? 1));
                break;
            default:
                $this->SetValue($ident, $payload);
                break;
        }

        //Warmwasser-Zusatzlauf fuer das EMS: Ist-Zustand der Anlage spiegeln
        if ($subTopic == 'main/Force_DHW_State') {
            $this->emsRunMirror();
        }

        //Vereinheitlichte Betriebsart (Verbund-Enum) nachfuehren
        if ($subTopic == 'main/Operating_Mode_State' && @$this->GetIDForIdent('Operating_Mode_Norm') !== false) {
            $this->SetValue('Operating_Mode_Norm', $this->normalizeOperatingMode(intval($payload)));
        }

        //COP aus den HeishaMon-Schaetzwerten nachfuehren
        if (in_array($subTopic, [
            'main/Heat_Power_Production', 'main/Heat_Power_Consumption',
            'main/Cool_Power_Production', 'main/Cool_Power_Consumption',
            'main/DHW_Power_Production', 'main/DHW_Power_Consumption',
            'extra/Heat_Power_Production_Extra', 'extra/Heat_Power_Consumption_Extra',
            'extra/Cool_Power_Production_Extra', 'extra/Cool_Power_Consumption_Extra',
            'extra/DHW_Power_Production_Extra', 'extra/DHW_Power_Consumption_Extra'
        ])) {
            $this->updateInternalCOP();
            $this->updateTotalPower();
            $this->updateHeatOutputTotal();
        }
        return '';
    }

    /**
     * Platinen-Diagnose aus dem stats-JSON der Firmware: WLAN-Qualitaet, Laufzeit,
     * MQTT-Neuverbindungen, Bus-Lesequalitaet (Anteil fehlerfreier Datagramme),
     * aktive Regeln und Firmware-Version. Genau die Werte, die bei Verbindungs-
     * abbruechen die Ursache eingrenzen (schwaches WLAN? MQTT-Haenger? Neustarts?
     * Kabel-/CRC-Fehler?).
     */
    private function receiveStats(string $payload)
    {
        $data = json_decode($payload, true);
        if (!is_array($data)) {
            return;
        }
        $percentPresentation = ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' %', 'DIGITS' => 0];
        if (array_key_exists('wifi', $data)) {
            $this->maintainStatsVariable('Stats_WifiQuality', $this->Translate('WiFi quality'), VARIABLETYPE_INTEGER, $percentPresentation, 3000);
            $this->SetValue('Stats_WifiQuality', intval($data['wifi']));
        }
        if (array_key_exists('uptime', $data)) {
            $this->maintainStatsVariable('Stats_Uptime', $this->Translate('Uptime since board restart'), VARIABLETYPE_FLOAT, [
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' h', 'DIGITS' => 1
            ], 3001);
            $this->SetValue('Stats_Uptime', round(floatval($data['uptime']) / 3600000, 1));
        }
        if (array_key_exists('mqtt reconnects', $data)) {
            $this->maintainStatsVariable('Stats_MqttReconnects', $this->Translate('MQTT reconnects'), VARIABLETYPE_INTEGER, [
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'DIGITS' => 0
            ], 3002);
            $this->SetValue('Stats_MqttReconnects', intval($data['mqtt reconnects']));
        }
        if (array_key_exists('total reads', $data) && intval($data['total reads']) > 0) {
            $this->maintainStatsVariable('Stats_ReadQuality', $this->Translate('Bus read quality'), VARIABLETYPE_FLOAT, [
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' %', 'DIGITS' => 1
            ], 3003);
            $this->SetValue('Stats_ReadQuality', round(intval($data['good reads'] ?? 0) / intval($data['total reads']) * 100, 1));
        }
        if (array_key_exists('rules active', $data)) {
            $this->maintainStatsVariable('Stats_RulesActive', $this->Translate('Active rules'), VARIABLETYPE_INTEGER, [
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'DIGITS' => 0
            ], 3004);
            $this->SetValue('Stats_RulesActive', intval($data['rules active']));
        }
        if (array_key_exists('version', $data)) {
            $this->maintainStatsVariable('Stats_FirmwareVersion', $this->Translate('Firmware version'), VARIABLETYPE_STRING, [
                'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION
            ], 3005);
            $this->SetValue('Stats_FirmwareVersion', strval($data['version']));
            $this->refreshFirmwareVariable();
        }
        if (in_array($data['board'] ?? '', ['ESP32', 'ESP8266'], true) && $data['board'] !== (string) $this->ReadAttributeString('BoardType')) {
            $this->WriteAttributeString('BoardType', $data['board']);
        }
        //Diagnose-Variablen ggf. nachtraeglich archivieren (WifiQuality/MqttReconnects)
        $this->maintainMonitoringArchive();
    }

    /**
     * Legt eine Diagnose-Variable mit Standarddarstellung an; eine bestehende bleibt unangetastet.
     */
    private function maintainStatsVariable(string $ident, string $caption, int $type, array $presentation, int $position)
    {
        if ($this->maintainDefaultPresentation($ident, $caption, $type, $presentation, $position)) {
            //neue Diagnose-Variable sofort in die Linkstruktur aufnehmen
            $this->maintainLinkTree();
        }
    }

    /**
     * Verarbeitet den Messwert eines 1-Wire-Sensors (z.B. DS18B20). Neue Adressen werden
     * automatisch in der Sensorliste vermerkt (Formular zeigt sie beim naechsten Oeffnen
     * zur Benennung an); die Variable entsteht erst, wenn der Sensor aktiv geschaltet ist.
     */
    private function receiveOneWire(string $address, string $payload)
    {
        $this->rememberSeenOneWire($address);

        $ident = 'OneWire_' . $address;
        if (@$this->GetIDForIdent($ident) === false) {
            if (!$this->isOneWireSelected($address)) {
                return;
            }
            $this->maintainOneWireVariable($address);
            $this->maintainLinkTree();
        }
        $this->SetValue($ident, floatval($payload));
    }

    private function rememberSeenOneWire(string $address)
    {
        $seen = json_decode((string) $this->ReadAttributeString('SeenOneWire'), true) ?: [];
        if (!in_array($address, $seen)) {
            $seen[] = $address;
            $this->WriteAttributeString('SeenOneWire', json_encode($seen));
        }
    }

    /**
     * Adresse => Konfigurationszeile (Name/Auswahl), aus der vom Nutzer gepflegten Liste.
     */
    private function getOneWireConfigMap(): array
    {
        $map = [];
        $rows = json_decode((string) $this->ReadPropertyString('OneWireSensors'), true);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (isset($row['Address'])) {
                    $map[$row['Address']] = $row;
                }
            }
        }
        return $map;
    }

    private function isOneWireSelected(string $address): bool
    {
        $config = $this->getOneWireConfigMap();
        return boolval($config[$address]['Selected'] ?? true);
    }

    /**
     * Anzeigename: vom Nutzer vergebener Name, sonst ein generischer Standardname mit den
     * letzten vier Adressstellen zur Unterscheidung mehrerer Sensoren.
     */
    private function oneWireCaption(string $address): string
    {
        $config = $this->getOneWireConfigMap();
        $name = trim($config[$address]['Name'] ?? '');
        if ($name !== '') {
            return $name;
        }
        return $this->Translate('1-Wire sensor') . ' ' . substr($address, -4);
    }

    /**
     * Alle bekannten Adressen in Anzeige-Reihenfolge: zuerst die gespeicherte (per Drag & Drop
     * sortierte) Liste, danach noch unbekannte, aber bereits empfangene Adressen.
     */
    private function getOrderedOneWireAddresses(): array
    {
        $seen = json_decode((string) $this->ReadAttributeString('SeenOneWire'), true) ?: [];
        $saved = [];
        $rows = json_decode((string) $this->ReadPropertyString('OneWireSensors'), true);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (isset($row['Address']) && in_array($row['Address'], $seen, true)) {
                    $saved[] = $row['Address'];
                }
            }
        }
        foreach ($seen as $address) {
            if (!in_array($address, $saved, true)) {
                $saved[] = $address;
            }
        }
        return $saved;
    }

    private function getOneWirePositionMap(): array
    {
        $map = [];
        //Bewusst oberhalb des Wertebereichs der festen TopicMap-Positionen (max. rund 1510
        //bei 151 Topics), damit 1-Wire-Sensoren nicht mit deren Reihenfolge kollidieren.
        $position = 2000;
        foreach ($this->getOrderedOneWireAddresses() as $address) {
            $map[$address] = $position;
            $position += 10;
        }
        return $map;
    }

    /**
     * Legt die Variable eines 1-Wire-Sensors an bzw. fuehrt den Namen nach (die Darstellung gehoert dem Nutzer).
     */
    private function maintainOneWireVariable(string $address, bool $refreshOnly = false)
    {
        $ident = 'OneWire_' . $address;
        $variableID = @$this->GetIDForIdent($ident);
        if (($variableID !== false) != $refreshOnly) {
            return;
        }

        $presentation = [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'SUFFIX'       => ' °C',
            'DIGITS'       => 1
        ];
        if ($refreshOnly) {
            $this->repairPresentation($variableID, VARIABLETYPE_FLOAT, $presentation);
            //Vom Nutzer gepflegten Namen nachfuehren, unabhaengig von der Darstellung
            if (IPS_GetName($variableID) !== $this->oneWireCaption($address)) {
                IPS_SetName($variableID, $this->oneWireCaption($address));
            }
            return;
        }

        $this->MaintainVariable($ident, $this->oneWireCaption($address), VARIABLETYPE_FLOAT, $presentation, $this->getOneWirePositionMap()[$address] ?? 2000, true);
    }

    /**
     * Baut die Zeilen der 1-Wire-Sensorliste im Formular: alle jemals empfangenen Adressen,
     * inklusive Name/Auswahl aus der gespeicherten Konfiguration.
     */
    private function buildOneWireListRows(?array $orderedAddresses = null): array
    {
        $seen = json_decode((string) $this->ReadAttributeString('SeenOneWire'), true) ?: [];
        $config = $this->getOneWireConfigMap();
        $rows = [];
        foreach ($orderedAddresses ?? $this->getOrderedOneWireAddresses() as $address) {
            $rows[] = [
                'Selected' => boolval($config[$address]['Selected'] ?? true),
                'Name'     => $config[$address]['Name'] ?? '',
                'Address'  => $address,
                'Received' => in_array($address, $seen) ? $this->Translate('Yes') : ''
            ];
        }
        return $rows;
    }

    /**
     * Meldet die Funktionen dieser Instanz an andere Module (z.B. Energiefluss-Visualisierungen),
     * damit die Waermepumpe dort ohne manuelle Zuweisung auftaucht.
     *
     * Teil des gemeinsamen, herstellerneutralen 'heatpump'-Vertragstyps (NRG-Stack-Konvention,
     * von EMS final abgestimmt): jedes Waermepumpen-Modul (z.B. auch WPHub fuer die Panasonic-
     * Comfort-Cloud) implementiert denselben Feldsatz additiv, fuellt aber nur, was seine
     * eigene Datenquelle tatsaechlich hergibt - fehlende Felder bleiben 0. Konsumenten (z.B.
     * NRGDashboard) sollten generisch je nach vorhandenem Feld rendern, nicht HeishaMon-
     * spezifisch wissen, welche Quelle welche Felder liefert.
     *
     * Rueckgabe je Eintrag:
     *   Type     'heatpump'
     *   Caption  Name der Instanz
     *   PowerID  Variable mit der elektrischen Leistung in W (0, falls nicht vorhanden)
     *   EnergyID Variable mit dem Energiezaehlerstand in kWh, 0 wenn kein externer Zaehler
     *            konfiguriert ist. Bewusst NICHT "Stromverbrauch heute", da dieser Wert
     *            taeglich zurueckgesetzt wird und als kumulativer Zaehler ungeeignet ist.
     *   Measured true  = PowerID stammt aus einer echten Messung
     *            false = HeishaMon-Schaetzung der Waermepumpe, grob in ~200-W-Stufen.
     *                    Konsumenten sollten den Wert dann nicht mit Nachkommastellen
     *                    darstellen, das waere Scheingenauigkeit.
     *            Nicht aus EnergyID ableitbar: Leistungs- und Energiezaehler lassen sich
     *            unabhaengig voneinander konfigurieren.
     *   unit     Physikalische Einheit von PowerID, informativ (z.B. fuer Konsumenten ohne
     *            eigenes Variablenprofil auf der Presentation-basierten Power_Total-Variable).
     *   *ID      Ab contractVersion 1.3: ausgewaehlte Heizkreislauf-Datenpunkte fuer eine
     *            Anlagenschema-Visualisierung (z.B. NRGDashboard) - pumpFlowID, pumpSpeedID,
     *            pumpDutyID, threeWayValveStateID, twoWayValveStateID, mainInletTempID,
     *            mainOutletTempID, z1WaterTempID, z2WaterTempID, dhwTempID, bufferTempID,
     *            compressorFreqID, dischargeTempID, defrostingStateID. Jeweils 0, wenn der
     *            Datenpunkt (noch) nicht empfangen wurde oder abgewaehlt/versteckt ist -
     *            NICHT abhaengig vom Sichtbarkeitsstatus (analog PowerID/EnergyID).
     *            WICHTIG: pumpFlowID/pumpSpeedID/pumpDutyID/twoWayValveStateID betreffen die
     *            INTERNE Pumpe/das interne Ventil im Innengeraet (main/...-Kernprotokoll).
     *            Fuer eine externe, von der optionalen 2. Steuerplatine angesteuerte
     *            Heizkreis-Pumpe/-Mischventil siehe z1PumpID/z1MixingValveID unten - das ist
     *            physikalisch etwas anderes, nicht dieselbe Pumpe an anderer Stelle im Vertrag.
     *   z1PumpID/z2PumpID Ab contractVersion 1.4: externe Zone-1/2-Heizkreispumpe (An/Aus,
     *            Boolean-Variable). Quelle seit contractVersion 1.7 priorisiert: bevorzugt
     *            main/Z1_Pump_State bzw. main/Z2_Pump_State (Kernprotokoll - meldet auch den
     *            Zustand einer ECHTEN, physisch verbauten CZ-NS4P), Fallback auf die
     *            optional/...-Emulations-Variablen, falls nur diese existieren. Semantik
     *            unveraendert. 0, wenn keine der Quellen Daten liefert.
     *   z1MixingValveID/z2MixingValveID Ab contractVersion 1.4: externes Zone-1/2-Mischventil
     *            an der optionalen 2. Steuerplatine. Integer-Variable mit STELLRICHTUNG, KEINER
     *            absoluten Position: 0=Aus, 1=Zu (Decrease), 2=Auf (Increase). 0-Wert also
     *            zweideutig zwischen "kein Datenpunkt vorhanden" und "Ventil steht gerade still"
     *            - Konsumenten, die das unterscheiden muessen, sollten zusaetzlich pruefen, ob
     *            die Variable ueberhaupt existiert (IPS_VariableExists), nicht nur den Wert.
     *   fan1SpeedID/fan2SpeedID Ab contractVersion 1.5: Luefterdrehzahl des Aussengeraets in
     *            U/min (main/Fan1_Motor_Speed bzw. main/Fan2_Motor_Speed). 0, wenn nicht
     *            empfangen. ACHTUNG (Korrektur 24.08.2026, Dashboard-Fund bei Dietmars
     *            Ein-Luefter-Geraet): main/Fan2_Motor_Speed liegt an einer fixen Byte-Position
     *            im CN-CNT-Protokoll und wird von der Firmware IMMER dekodiert/gesendet,
     *            unabhaengig davon, ob das konkrete Modell ueberhaupt zwei Luefter hat - die
     *            reine Existenz von fan2SpeedID ist daher KEIN verlaesslicher Beleg fuer einen
     *            zweiten Luefter. Konsumenten, die das brauchen, sollten pruefen, ob der Wert
     *            jemals > 0 war, nicht nur ob die Variable existiert.
     *   suctionTempID Ab contractVersion 1.6: Sauggas-/Kaltgastemperatur in °C, Gegenstueck
     *            zur Heissgastemperatur (dischargeTempID). Funktional-herstellerneutral
     *            benannt: jedes heatpump-Modul liefert seine beste verfuegbare Messstelle
     *            der Sauggasseite - bei HeishaMon/Panasonic ist das main/Eva_Outlet_Temp
     *            (Verdampferaustritt, direkt vor dem Verdichter-Saugstutzen; einen explizit
     *            "Suction" benannten Sensor gibt es im Panasonic-Protokoll nicht).
     *            0, wenn nicht empfangen. Achtung: gilt fuer den HEIZbetrieb - im
     *            Kuehlbetrieb kehrt sich der Kaeltekreis um, dann ist indoorPipeTempID die
     *            tatsaechlich kalte Seite.
     *   operatingModeID Ab contractVersion 1.7: konfigurierte Betriebsart
     *            (main/Operating_Mode_State), Integer/Enum: 0=Nur Heizen, 1=Nur Kuehlen,
     *            2=Auto(Heizen), 3=Nur Warmwasser, 4=Heizen+WW, 5=Kuehlen+WW,
     *            6=Auto(Heizen)+WW, 7=Auto(Kuehlen), 8=Auto(Kuehlen)+WW, -1=unbekannt.
     *            ROHER Panasonic-Enum, nur fuer Diagnose - Konsumenten sollten stattdessen
     *            operatingModeNormID ablesen (herstellerneutral).
     *            Das ist die KONFIGURIERTE Betriebsart - ob gerade tatsaechlich gelaufen
     *            wird, zeigen compressorFreqID/PowerID; ob gerade Warmwasser bereitet wird,
     *            threeWayValveStateID.
     *   operatingModeNormID Ab contractVersion 1.8: VEREINHEITLICHTE Betriebsart mit dem
     *            Verbund-Enum des heatpump-Vertrags (SUITE.md): 0=standby, 1=heating,
     *            2=cooling, 3=dhw, 4=heating+dhw, 5=cooling+dhw, -1=unbekannt. Zeigt auf
     *            eine modul-gepflegte, abgeleitete Variable (Praezedenzfall Power_Total) -
     *            jedes heatpump-Modul mappt seinen Hersteller-Enum selbst auf diese Werte,
     *            Konsumenten muessen keine Herstellersemantik nachbauen. Auto-Modi werden
     *            auf die aktuell aktive Richtung abgebildet; standby (0) liefert HeishaMon
     *            nie (Panasonic kennt keine leere Betriebsart), andere Hersteller schon.
     *   z1MixingValvePositionID/z2MixingValvePositionID Ab contractVersion 1.7: absolute
     *            Position des Zone-1/2-Mischventils in Prozent (0-100, Float-Variable,
     *            main/Z1_Valve_PID bzw. Z2) - aussagekraeftiger als die Stellrichtungs-Felder
     *            z1/z2MixingValveID, die unveraendert bestehen bleiben.
     *   indoorPipeTempID Ab contractVersion 1.7: Rohrtemperatur der Inneneinheit in °C
     *            (main/Inside_Pipe_Temp) - im Kuehlbetrieb die tatsaechlich kalte
     *            Kaeltemittelseite am Waermetauscher (suctionTempID liegt dann auf der
     *            warmen Verfluessigerseite).
     *   copEstimateID Ab contractVersion 1.9: momentaner COP aus den WP-eigenen
     *            Leistungs-Schaetzwerten (~200-W-Stufen, entsprechend grob - nicht mit
     *            Nachkommastellen-Genauigkeit interpretieren). 0, wenn noch keine
     *            Leistungswerte empfangen wurden.
     *   copMeasuredID Ab contractVersion 1.9: momentaner COP aus Waermeleistung geteilt
     *            durch den EXTERN gemessenen Stromverbrauch (konfigurierter Zaehler,
     *            z.B. Shelly). 0, wenn kein externer Leistungszaehler konfiguriert ist.
     *   dailyPerformanceFactorID Ab contractVersion 1.9: Tages-Arbeitszahl (Waermemenge
     *            heute / Stromverbrauch heute, ab Mitternacht). 0, wenn kein externer
     *            Energiezaehler konfiguriert ist. Monats-/Jahres-Arbeitszahlen liefert der
     *            Vertrag BEWUSST nicht (EMS-Entscheid): Zeitraum-Aggregation ueber die
     *            kumulativen Werte ist Sache der Konsumenten (Archiv/GleitenderMittelwert).
     *   heatOutputPowerID Ab contractVersion 1.10: thermische Gesamtleistung in W
     *            (Heizen + Kuehlen + WW-Erzeugung, modul-gepflegte Summenvariable aus den
     *            WP-eigenen Schaetzwerten, ~200-W-Stufen). Fuer Monitoring-Seiten, die
     *            elektrische (PowerID) und thermische Leistung uebereinanderlegen.
     *   outsideTempID Ab contractVersion 1.10: Aussentemperatur in °C (main/Outside_Temp,
     *            Fuehler der Waermepumpe).
     *   compressorStartsID Ab contractVersion 1.10: kumulierter Starts-Zaehler des
     *            Verdichters (main/Operations_Counter) - fuer Takt-Analysen (Starts/Tag).
     *   operationsHoursID Ab contractVersion 1.10: kumulierte Betriebsstunden
     *            (main/Operations_Hours) - zusammen mit compressorStartsID ergibt sich die
     *            mittlere Laufzeit je Start.
     *   internalHeaterStateID/externalHeaterStateID Ab contractVersion 1.12: Backup-/
     *            Zusatzheizstab aktiv (main/Internal_Heater_State, main/External_Heater_State,
     *            je Boolean). WICHTIG: Der Split ist Intern/Extern nach Hardware-Lage (Heizstab
     *            im Innengeraet vs. externer Zusatz-/Booster-Heizer) - NICHT WW/Raum. Die
     *            gleichnamig wirkenden main/DHW_Heater_State/main/Room_Heater_State sind reine
     *            Freigabe-Flags (Gegenstueck zu SetDHWHeaterState/SetRoomHeaterState), keine
     *            Laufzeit-Statuswerte, und werden deshalb hier nicht abgebildet (Klaerung mit
     *            Dashboard/EMS, 24.08.2026 - siehe SUITE.md-Feldregister).
     *   forceHeaterStateID Ab contractVersion 1.12: Notheizstab-Taste aktiv
     *            (main/Force_Heater_State, Boolean) - entspricht dem physischen Heizstab-Knopf
     *            an der Fernbedienung (SetForceHeater).
     *   Heizkurven Ab contractVersion 1.13: kein Feld, sondern das Funktionspaar
     *            HEISHA_GetHeatingCurve()/HEISHA_SetHeatingCurve() (Zwei-Punkt-Modell je Zone
     *            und Modus, siehe dort; SUITE.md "Funktionspaare oberhalb des Feldregisters").
     *            Ab contractVersion 1.14 additiv: Verschiebung (zones.zX.shift, boardRulesActive,
     *            HEISHA_SetHeatingCurveShift) und Bedienfunktionen (HEISHA_GetOperations/
     *            HEISHA_SetOperation).
     *            Ab contractVersion 1.16 additiv: HEISHA_GetSchedule/HEISHA_SetSchedule (Wochen-Zeitplan fuer
     *            Verschiebung und Fluesterstufe).
     *            Ab contractVersion 1.15 additiv: HEISHA_GetHeatingAutomation/HEISHA_SetHeatingAutomation
     *            (Heizungs-Automatik) sowie in zones.zX.shift.heat|cool die Felder minC, maxC und
     *            presets (eco/normal/comfort) fuer Regler und Schnellwahl.
     *   optionalRunID  Ab contractVersion 1.18 (WP-Steuermuster): schaltbarer Warmwasser-Zusatzlauf (Variable
     *            Optional_Run, nur wenn der Nutzer das EMS dafuer freigegeben hat, sonst 0). Schreiben true = Ein-Wunsch
     *            (SetForceDHW), false = Abbruch eines vom Modul gestarteten Laufs; der gelesene Wert ist der Ist-Zustand
     *            der Anlage. controllable = true nur mit Freigabe. optionalRunPowerID/optionalRunPowerMaxID,
     *            powerLimitID und powerLimitActiveID sind 0.
     *   contractType, failsafeSec, failsafeMode, lastSeenAt  Ab contractVersion 1.19 (Fremdanbindung): contractType 'heatpump';
     *            failsafeSec = Hoechstdauer des Zusatzlaufs in Sekunden (0 ohne Freigabe), failsafeMode 'maxDuration' (Ein-Wunsch,
     *            das Modul beendet selbst, der Konsument schreibt nicht nach); lastSeenAt = Unix-Zeit der letzten Nachricht der
     *            Anlage (0 = nie, bleibt bei Ausfall stehen).
     *   contractVersion 'Major.Minor' des Vertrags (Suite-Konvention, SUITE.md im EMS-Repo).
     *            Major nur bei Bruch; Kompatibilitaet nur innerhalb derselben Major. Fehlt = '1.0'.
     */
    public function GetFunctions(): array
    {
        $powerID = @$this->GetIDForIdent('Power_Total');
        $energyID = $this->resolvedEnergyID();
        $reachableID = @$this->GetIDForIdent('Reachable');

        return [
            [
                'Type'            => 'heatpump',
                'Caption'         => IPS_GetName($this->InstanceID),
                'PowerID'         => $powerID === false ? 0 : $powerID,
                'EnergyID'        => ($energyID > 0 && IPS_VariableExists($energyID)) ? $energyID : 0,
                'Measured'        => $this->hasMeasuredPower(),
                'unit'            => 'W',
                //Wenn die WP nicht erreichbar ist, friert PowerID beim letzten bekannten Wert ein
                //(kein aktiver Reset auf 0, um keinen falschen "Anlage aus"-Zustand vorzutaeuschen).
                //Konsumenten sollten bei reachable=false den Wert als potenziell veraltet behandeln.
                'reachable'            => $reachableID === false ? true : (bool) GetValue($reachableID),
                'pumpFlowID'           => $this->idForIdent('Pump_Flow'),
                'pumpSpeedID'          => $this->idForIdent('Pump_Speed'),
                'pumpDutyID'           => $this->idForIdent('Pump_Duty'),
                'threeWayValveStateID' => $this->idForIdent('ThreeWay_Valve_State'),
                'twoWayValveStateID'   => $this->idForIdent('TwoWay_Valve_State'),
                'mainInletTempID'      => $this->idForIdent('Main_Inlet_Temp'),
                'mainOutletTempID'     => $this->idForIdent('Main_Outlet_Temp'),
                'z1WaterTempID'        => $this->idForIdent('Z1_Water_Temp'),
                'z2WaterTempID'        => $this->idForIdent('Z2_Water_Temp'),
                'dhwTempID'            => $this->idForIdent('DHW_Temp'),
                'bufferTempID'         => $this->idForIdent('Buffer_Temp'),
                'compressorFreqID'     => $this->idForIdent('Compressor_Freq'),
                'dischargeTempID'      => $this->idForIdent('Discharge_Temp'),
                'defrostingStateID'    => $this->idForIdent('Defrosting_State'),
                //Kernprotokoll bevorzugt (meldet auch eine echte CZ-NS4P), Emulation als Fallback
                'z1PumpID'             => $this->firstIdForIdents(['Z1_Pump_State', 'Optional_Z1_Water_Pump']),
                'z1MixingValveID'      => $this->idForIdent('Optional_Z1_Mixing_Valve'),
                'z2PumpID'             => $this->firstIdForIdents(['Z2_Pump_State', 'Optional_Z2_Water_Pump']),
                'z2MixingValveID'      => $this->idForIdent('Optional_Z2_Mixing_Valve'),
                'fan1SpeedID'          => $this->idForIdent('Fan1_Motor_Speed'),
                'fan2SpeedID'          => $this->idForIdent('Fan2_Motor_Speed'),
                'suctionTempID'        => $this->idForIdent('Eva_Outlet_Temp'),
                'operatingModeID'      => $this->idForIdent('Operating_Mode_State'),
                'operatingModeNormID'  => $this->idForIdent('Operating_Mode_Norm'),
                'z1MixingValvePositionID' => $this->idForIdent('Z1_Valve_PID'),
                'z2MixingValvePositionID' => $this->idForIdent('Z2_Valve_PID'),
                'indoorPipeTempID'     => $this->idForIdent('Inside_Pipe_Temp'),
                'copEstimateID'        => $this->idForIdent('COP_Internal'),
                'copMeasuredID'        => $this->idForIdent('COP_Measured'),
                'dailyPerformanceFactorID' => $this->idForIdent('COP_Today'),
                'heatOutputPowerID'    => $this->idForIdent('Heat_Output_Total'),
                'outsideTempID'        => $this->idForIdent('Outside_Temp'),
                'compressorStartsID'   => $this->idForIdent('Operations_Counter'),
                'operationsHoursID'    => $this->idForIdent('Operations_Hours'),
                'internalHeaterStateID' => $this->idForIdent('Internal_Heater_State'),
                'externalHeaterStateID' => $this->idForIdent('External_Heater_State'),
                'forceHeaterStateID'   => $this->idForIdent('Force_Heater_State'),
                //WP-Steuermuster (heatpump-Vertrag 1.18): nur der Warmwasser-Zusatzlauf, und nur mit Freigabe des Nutzers;
                //Leistungsfelder und Leistungsgrenze kann die Anlage nicht, daher 0
                'optionalRunID'        => $this->idForIdent('Optional_Run'),
                'optionalRunPowerID'   => 0,
                'optionalRunPowerMaxID' => 0,
                'powerLimitID'         => 0,
                'powerLimitActiveID'   => 0,
                'controllable'         => $this->idForIdent('Optional_Run') > 0,
                //Fremdanbindung (heatpump-Vertrag 1.19): Selbstbeschreibung und Rueckfall. failsafeSec ist bei HeishaMon die Hoechstdauer,
                //nach der das Modul einen selbst gestarteten Zusatzlauf beendet (nur mit Freigabe, sonst 0); es ist ein Ein-Wunsch,
                //der Konsument schreibt nicht nach ('maxDuration', kein Totmann)
                'contractType'         => 'heatpump',
                'failsafeSec'          => $this->idForIdent('Optional_Run') > 0 ? max(0, (int) $this->ReadPropertyInteger('EmsRunMaxMinutes')) * 60 : 0,
                'failsafeMode'         => 'maxDuration',
                'lastSeenAt'           => $this->lastSeenAt(),
                'contractVersion'      => '1.19'
            ]
        ];
    }

    /**
     * Unix-Zeit der letzten Nachricht der Anlage (0 = nie): der juengste Aktualisierungszeitpunkt der Datenpunkte, die die
     * Platine in jedem Sendezyklus veroeffentlicht. Fuer den Frische-Check der Konsumenten (aelter als 10 Minuten = unbekannt);
     * bleibt bei einem Ausfall stehen, statt auf 0 zu fallen.
     */
    private function lastSeenAt(): int
    {
        $latest = 0;
        foreach (['Outside_Temp', 'Main_Outlet_Temp', 'Main_Inlet_Temp', 'Operating_Mode_State', 'Heatpump_State', 'Stats_Uptime'] as $ident) {
            $variableID = @$this->GetIDForIdent($ident);
            if ($variableID !== false) {
                $latest = max($latest, (int) (IPS_GetVariable($variableID)['VariableUpdated'] ?? 0));
            }
        }
        return $latest;
    }

    /**
     * Variablen-ID zu einem Ident, 0 wenn (noch) nicht vorhanden - unabhaengig vom
     * Sichtbarkeitsstatus (siehe GetFunctions-Dokumentation).
     */
    private function idForIdent(string $ident): int
    {
        $variableID = @$this->GetIDForIdent($ident);
        return $variableID === false ? 0 : $variableID;
    }

    /**
     * Erste existierende Variable aus einer Prioritaetenliste von Idents, 0 wenn keine
     * vorhanden ist (z.B. Kernprotokoll bevorzugt, Emulations-Topic als Fallback).
     */
    private function firstIdForIdents(array $idents): int
    {
        foreach ($idents as $ident) {
            $variableID = $this->idForIdent($ident);
            if ($variableID !== 0) {
                return $variableID;
            }
        }
        return 0;
    }

    /**
     * Liegt eine echte Leistungsmessung vor? Einzige Quelle der Wahrheit fuer die
     * Wertermittlung in updateTotalPower und das Measured-Flag in GetFunctions.
     */
    private function hasMeasuredPower(): bool
    {
        $powerID = $this->resolvedPowerID();
        return $powerID > 0 && IPS_VariableExists($powerID);
    }

    /**
     * Skalierungsfaktor fuer PowerVariable: die Variable ist frei vom Nutzer gewaehlt, das Modul
     * kennt ihr Herkunftsprofil nicht (anders als die eigenen Hub-Vertragsfelder, die immer Watt
     * liefern). Vorgabe "W" (Faktor 1) aendert nichts am bisherigen Verhalten.
     */
    private function powerVariableScale(): float
    {
        return (string) $this->ReadPropertyString('PowerVariableUnit') === 'kW' ? 1000.0 : 1.0;
    }

    /**
     * Fuehrt die elektrische Gesamtleistung nach: gemessener Wert des externen Zaehlers,
     * andernfalls die Summe der HeishaMon-Schaetzwerte (Heizen + Kuehlen + Warmwasser).
     */
    private function updateTotalPower()
    {
        if (@$this->GetIDForIdent('Power_Total') === false) {
            return;
        }
        if ($this->hasMeasuredPower()) {
            //Die Einheiten-Skalierung gilt nur fuer die eigene Variablenwahl - MeterHubs
            //Vertrag liefert immer Watt, keine unbekannte Einheit.
            $scale = $this->ReadPropertyInteger('PowerVariable') > 0 ? $this->powerVariableScale() : 1.0;
            $this->SetValue('Power_Total', floatval(GetValue($this->resolvedPowerID())) * $scale);
            return;
        }
        $this->SetValue('Power_Total', $this->getElectricalPower());
    }

    public function RequestAction($Ident, $Value)
    {
        //Zusaetzliche Schreibbefehle liegen ausserhalb der TopicMap (keine Rueckmeldung von
        //der Waermepumpe, daher kein passender Eintrag in getDefinitionByIdent)
        if ($Ident === 'SmartGridMode') {
            $this->SetValue($Ident, intval($Value));
            $this->SendSetCommand('SetSmartGridMode', strval(intval($Value)));
            return;
        }
        if ($Ident === 'Optional_Run') {
            //Der Wert der Variable ist der Ist-Zustand der Anlage (Force_DHW_State), nicht der Wunsch (heatpump-Vertrag 1.18)
            $this->emsRunRequest(boolval($Value));
            return;
        }
        if ($Ident === 'Sched_Active') {
            $this->SetValue($Ident, boolval($Value));
            //Einschalten wendet den Sollwert fuer jetzt sofort an, Ausschalten laesst die Anlage unveraendert
            $this->WriteAttributeString('SchedRuntime', '{}');
            $this->ScheduleTick();
            return;
        }
        if ($Ident === 'RoomShift_SolarAssist') {
            $on = boolval($Value);
            $this->WriteAttributeBoolean('RoomShiftSolarOn', $on);
            $this->WriteAttributeString('RoomShiftSolarReason', '');
            $this->WriteAttributeInteger('RoomShiftSolarOffset', 0);
            $this->SetValue($Ident, $on);
            $this->LogMessage($on ? 'Solar heat of the shading switched on' : 'Solar heat of the shading switched off', KL_MESSAGE);
            //Einschalten prueft sofort, Ausschalten nimmt die Absenkung im selben Durchlauf zurueck
            $this->ScheduleTick();
            return;
        }
        if ($Ident === 'HeatAuto_Active') {
            $this->SetValue($Ident, boolval($Value));
            if (boolval($Value)) {
                $this->WriteAttributeString('HeatAutoState', '');
                $this->WriteAttributeInteger('HeatAutoTries', 0);
                $this->WriteAttributeBoolean('HeatAutoFault', false);
                $this->HeatingAutomationTick();
            } else {
                $this->heatAutoRestore();
                $this->heatAutoPublish('', 'inactive', [], []);
            }
            return;
        }
        if ($Ident === 'GpioRelay1' || $Ident === 'GpioRelay2') {
            $this->SetValue($Ident, boolval($Value));
            $baseTopic = $this->ReadPropertyString('MQTTTopic');
            if ($baseTopic !== '') {
                $relayNumber = $Ident === 'GpioRelay1' ? 'one' : 'two';
                $this->sendMQTT($baseTopic . '/gpio/relay/' . $relayNumber, boolval($Value) ? '1' : '0');
            }
            return;
        }

        $definition = $this->getDefinitionByIdent($Ident);
        if ($definition === null) {
            throw new Exception($this->Translate('Unknown Ident: ') . $Ident);
        }
        if (!array_key_exists('set', $definition)) {
            throw new Exception($this->Translate('Variable is read-only: ') . $Ident);
        }

        switch ($definition['kind']) {
            case 'bool':
                $payload = boolval($Value) ? '1' : '0';
                $this->SetValue($Ident, boolval($Value));
                break;
            case 'float':
                $payload = strval(floatval($Value));
                $this->SetValue($Ident, floatval($Value));
                break;
            default:
                $payload = strval(intval($Value));
                $this->SetValue($Ident, intval($Value));
                break;
        }

        $this->SendSetCommand($definition['set'], $payload);
    }

    /**
     * Quittiert einen anstehenden Fehlercode der Waermepumpe (HeishaMon-Befehl SetReset, wie die Taste
     * "Reset" an der Fernbedienung CZ-TAW1 bzw. am Innengeraet). Loest Fehler, die ein Aus- und Einschalten
     * (SetHeatpump 0, 1) nicht loest. Nur mit aktivierten Extra-Befehlen.
     */
    public function ResetFault()
    {
        if (!$this->ReadPropertyBoolean('EnableExtraCommands')) {
            echo $this->Translate('Enable "Show extra command variables" and apply the changes first.');
            return;
        }
        $this->SendSetCommand('SetReset', '1');
        echo $this->Translate('Reset command sent. Whether the heat pump accepts it, shows in the error variable.');
    }

    /**
     * Zustand eines Relais bzw. Zusatz-GPIOs von der Platine uebernehmen. Die Platine meldet den Zustand
     * bei jeder Aenderung, egal ob sie von MQTT, REST, Modbus oder einer Regel kommt, und nach jeder
     * MQTT-Verbindung neu. Variablen, die es nicht gibt (Option aus), werden nicht angelegt.
     */
    private function receiveGpioState(string $ident, string $payload)
    {
        $variableID = @$this->GetIDForIdent($ident);
        if ($variableID === false) {
            return;
        }
        $this->SetValue($ident, trim($payload) === '1');
    }

    /**
     * Die fuenf Zusatz-GPIOs der grossen Platine als reine Zustandsanzeige (Eingang oder Ausgang, je
     * nach Einstellung der Platine). Ausgaenge schaltet der Nutzer weiter ueber die Platine selbst.
     */
    private function maintainExtraGpioVariables(bool $enabled)
    {
        for ($number = 1; $number <= 5; $number++) {
            $ident = 'GpioExtra' . $number;
            $variableID = @$this->GetIDForIdent($ident);
            $caption = $this->Translate('Extra GPIO') . ' ' . $number;
            $presentation = $this->buildPresentation(['kind' => 'bool', 'on' => 'On', 'off' => 'Off']);
            if (!$enabled) {
                if ($variableID !== false) {
                    $this->MaintainVariable($ident, $caption, VARIABLETYPE_BOOLEAN, $presentation, 261 + $number, false);
                }
                continue;
            }
            $this->maintainDefaultPresentation($ident, $caption, VARIABLETYPE_BOOLEAN, $presentation, 261 + $number);
        }
    }

    /**
     * Sendet einen beliebigen HeishaMon-Befehl, z.B. HEISHA_SendSetCommand(12345, 'SetQuietMode', '2');
     */
    public function SendSetCommand(string $Command, string $Value)
    {
        $baseTopic = $this->ReadPropertyString('MQTTTopic');
        if ($baseTopic == '') {
            return;
        }
        $this->sendMQTT($baseTopic . '/commands/' . $Command, $Value);
    }

    /**
     * Setzt die Heiz-/Kuehlkurven, erwartet das JSON-Dokument laut HeishaMon-Doku (SET16).
     */
    public function SetCurves(string $CurvesJSON)
    {
        json_decode($CurvesJSON);
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo $this->Translate('Invalid JSON document');
            return;
        }
        $this->SendSetCommand('SetCurves', $CurvesJSON);
    }

    /**
     * Heizkurven lesen (Vertrag mit NRGDashboard/EMS, SUITE.md "Funktionspaare oberhalb des
     * Feldregisters", contractVersion 1.13). Zwei-Punkt-Modell: je Zone und Modus zwei
     * Ankerpunkte Aussentemperatur -> Vorlauf-Solltemperatur, alles ganzzahlig in °C (echte
     * Firmware-Aufloesung). Alles auf einmal, ohne MQTT-Roundtrip - gelesen werden die bereits
     * empfangenen Variablen. Ein Modus ist null, solange nicht alle vier Werte empfangen sind;
     * z2 ist null, wenn keine Zone 2 aktiv ist. curveWritable meldet nur die Faehigkeit des
     * Moduls (immer true), nicht die Erreichbarkeit - dafuer gibt es reachable in GetFunctions().
     */
    public function GetHeatingCurve(): array
    {
        $zones = [];
        foreach (['z1' => 'Z1', 'z2' => 'Z2'] as $zone => $prefix) {
            if (!$this->isCurveZoneActive($zone)) {
                $zones[$zone] = null;
                continue;
            }
            $zones[$zone] = [
                'heat'  => $this->readCurve($prefix, 'Heat'),
                'cool'  => $this->readCurve($prefix, 'Cool'),
                'shift' => [
                    'heat' => $this->readShift($prefix, 'Heat'),
                    'cool' => $this->readShift($prefix, 'Cool')
                ]
            ];
        }
        $rulesID = $this->idForIdent('Stats_RulesActive');
        return [
            'curveModel'      => 'twoPoint',
            'curveWritable'   => true,
            //Regeln auf der Platine (z.B. der Taktschutz) koennen die Verschiebung ueberschreiben
            'boardRulesActive' => $rulesID === 0 ? null : ((int) GetValue($rulesID)) > 0,
            'zones'           => $zones
        ];
    }

    /**
     * Verschiebung der Heiz-/Kuehlanforderung einer Zone setzen (Vertrag contractVersion 1.14).
     * Der Wert der Anlage ist je nach Reglermodus entweder eine Verschiebung (-5..+5) oder direkt
     * die Vorlauf-Solltemperatur; die Firmware klemmt nichts, ein gesendetes "+2" kaeme im
     * Direktmodus als 2 °C Vorlauf an. Deshalb false, solange die Anlage nicht nachweislich im
     * Verschiebungsmodus meldet (mode 'shift'). true heisst nur "abgeschickt".
     */
    public function SetHeatingCurveShift(string $Zone, string $Mode, int $ShiftC): bool
    {
        if (!in_array($Zone, ['z1', 'z2'], true) || !in_array($Mode, ['heat', 'cool'], true) || $ShiftC < self::SHIFT_MIN_C || $ShiftC > self::SHIFT_MAX_C) {
            return false;
        }
        $prefix = $Zone === 'z1' ? 'Z1' : 'Z2';
        $shift = $this->readShift($prefix, $Mode === 'heat' ? 'Heat' : 'Cool');
        if (!$this->isCurveZoneActive($Zone) || $shift['mode'] !== 'shift'
            || (string) $this->ReadPropertyString('MQTTTopic') === '' || !$this->HasActiveParent()) {
            return false;
        }
        $this->SendSetCommand('Set' . $prefix . ($Mode === 'heat' ? 'Heat' : 'Cool') . 'RequestTemperature', (string) $ShiftC);
        return true;
    }

    /**
     * Bedienfunktionen lesen (Vertrag contractVersion 1.14). value ist null, solange das Topic
     * nie empfangen wurde; min/max ist der SCHREIBbereich (holiday liest 0/1/2 = aus/geplant/
     * aktiv, schreibt aber nur 0/1). Die Werte stammen aus den Variablen, die HeishaMon zuletzt
     * gemeldet hat - nach einem SetOperation() aus diesem Vertrag bleibt der alte Wert stehen,
     * bis die Anlage die Aenderung meldet (kein optimistisches Vorschreiben).
     */
    public function GetOperations(): array
    {
        $operations = [];
        foreach (self::OPERATIONS as $name => $definition) {
            $variableID = $this->idForIdent($definition['ident']);
            $value = null;
            if ($variableID !== 0) {
                $raw = GetValue($variableID);
                $value = is_float($raw) ? (int) round($raw) : (int) $raw;
                if ($value < 0) {
                    //-1 = unbekannt laut HeishaMon-Doku
                    $value = null;
                }
            }
            $operations[$name] = ['value' => $value, 'min' => $definition['min'], 'max' => $definition['max']];
        }
        return $operations;
    }

    /**
     * Bedienfunktion setzen (name quiet|powerful|holiday|emergencyHeater|dhwTargetC). true heisst
     * NUR: Name und Wert gueltig, Gateway aktiv, MQTT-Befehl abgeschickt - die Anlage quittiert
     * nicht (und im HeishaMon-Modus "nur mithoeren" verwirft die Platine jeden Befehl, ohne dass
     * es hier erkennbar waere). Bestaetigung nur durch Zuruecklesen ueber GetOperations().
     */
    public function SetOperation(string $Name, int $Value): bool
    {
        $definition = self::OPERATIONS[$Name] ?? null;
        if ($definition === null || $Value < $definition['min'] || $Value > $definition['max']
            || (string) $this->ReadPropertyString('MQTTTopic') === '' || !$this->HasActiveParent()) {
            return false;
        }
        $this->SendSetCommand($definition['command'], (string) $Value);
        return true;
    }

    private const OPERATIONS = [
        'quiet'           => ['ident' => 'Quiet_Mode_Level',   'command' => 'SetQuietMode',    'min' => 0,  'max' => 3],
        'powerful'        => ['ident' => 'Powerful_Mode_Time', 'command' => 'SetPowerfulMode', 'min' => 0,  'max' => 3],
        'holiday'         => ['ident' => 'Holiday_Mode_State', 'command' => 'SetHolidayMode',  'min' => 0,  'max' => 1],
        'emergencyHeater' => ['ident' => 'Force_Heater_State', 'command' => 'SetForceHeater',  'min' => 0,  'max' => 1],
        'dhwTargetC'      => ['ident' => 'DHW_Target_Temp',    'command' => 'SetDHWTemp',      'min' => 40, 'max' => 75]
    ];

    // ---------------------------------------------------------------------------------------
    // Heizungs-Automatik: schaltet NUR den Raumbetrieb (Heizen+WW / Kuehlen+WW / nur WW) ueber
    // SetOperationMode, nie die ganze Waermepumpe. Entscheidungslogik: libs/HeatingAutomation.php
    // ---------------------------------------------------------------------------------------

    private const HEATAUTO_TICK_MS = 900000;
    private const HEATAUTO_RING_KEEP_HOURS = 200;
    private const HEATAUTO_MAX_AGE_SECONDS = 10800;
    private const HEATAUTO_MAX_TRIES = 3;
    private const HEATAUTO_MODE_OFF = 3;
    private const HEATAUTO_MODE_COOLING = 5;

    /** API-Feld => [Property, Typ, Minimum, Maximum]; gemeinsame Quelle fuer Get-/SetHeatingAutomation. */
    private const HEATAUTO_CONFIG = [
        'heatMode'                 => ['HeatAutoHeatMode', 'int', 4, 6],
        'outsideSourceVariableID'  => ['HeatAutoOutsideSource', 'int', 0, null],
        'onBelowC'                 => ['HeatAutoOnBelowC', 'float', -10, 30],
        'offAboveC'                => ['HeatAutoOffAboveC', 'float', -5, 35],
        'frostC'                   => ['HeatAutoFrostC', 'float', -20, 15],
        'meanShortHours'           => ['HeatAutoMeanShortHours', 'int', 6, 72],
        'meanLongHours'            => ['HeatAutoMeanLongHours', 'int', 12, 168],
        'minHoldHours'             => ['HeatAutoMinHoldHours', 'int', 1, 72],
        'roomMinC'                 => ['HeatAutoRoomMinC', 'float', 10, 30],
        'roomHystK'                => ['HeatAutoRoomHystK', 'float', 0.5, 5],
        'useRoom'                  => ['HeatAutoUseRoom', 'bool', null, null],
        'roomDelayHours'           => ['HeatAutoRoomDelayHours', 'float', 0, 12],
        'excludeWords'             => ['HeatAutoExcludeWords', 'string', null, null],
        'priceBlockEnabled'        => ['HeatAutoPriceBlock', 'bool', null, null],
        'priceBlockMaxHours'       => ['HeatAutoPriceBlockMaxHours', 'int', 1, 4],
        'priceBlocksPerDay'        => ['HeatAutoPriceBlocksPerDay', 'int', 1, 3],
        'priceMinSpreadCt'         => ['HeatAutoPriceMinSpreadCt', 'float', 1, 30],
        'priceRoomReserveK'        => ['HeatAutoPriceRoomReserveK', 'float', 0, 5],
        'priceVariableID'          => ['HeatAutoPriceVariable', 'int', 0, null],
        'batteryCapacityKwh'       => ['HeatAutoBatteryCapacityKwh', 'float', 0, 200],
        'batteryReservePct'        => ['HeatAutoBatteryReservePct', 'float', 0, 90],
        'batterySocVariableID'     => ['HeatAutoBatterySocVariable', 'int', 0, null],
        'batteryLoadKw'            => ['HeatAutoBatteryLoadKw', 'float', 0.2, 10],
        'coolingEnabled'           => ['HeatAutoCooling', 'bool', null, null],
        'coolRoomOnC'              => ['HeatAutoCoolRoomOnC', 'float', 20, 32],
        'coolOutsideMinC'          => ['HeatAutoCoolOutsideMinC', 'float', 10, 35],
        'dewPointVariableID'       => ['HeatAutoDewVariable', 'int', 0, null],
        'dewMarginK'               => ['HeatAutoDewMarginK', 'float', 0.5, 10]
    ];

    private function registerHeatingAutomation()
    {
        $this->RegisterPropertyBoolean('HeatAutoEnabled', false);
        $this->RegisterPropertyInteger('HeatAutoHeatMode', 4);
        $this->RegisterPropertyInteger('HeatAutoOutsideSource', 0);
        $this->RegisterPropertyFloat('HeatAutoOnBelowC', 12);
        $this->RegisterPropertyFloat('HeatAutoOffAboveC', 16);
        $this->RegisterPropertyFloat('HeatAutoFrostC', 5);
        $this->RegisterPropertyInteger('HeatAutoMeanShortHours', 24);
        $this->RegisterPropertyInteger('HeatAutoMeanLongHours', 48);
        $this->RegisterPropertyInteger('HeatAutoMinHoldHours', 12);
        $this->RegisterPropertyString('HeatAutoRooms', '[]');
        $this->RegisterPropertyFloat('HeatAutoRoomMinC', 19.5);
        $this->RegisterPropertyFloat('HeatAutoRoomHystK', 1.5);
        $this->RegisterPropertyBoolean('HeatAutoUseRoom', true);
        $this->RegisterPropertyFloat('HeatAutoRoomDelayHours', 2);
        $this->RegisterPropertyString('HeatAutoExcludeWords', HeishaHeatingAutomation::DEFAULT_EXCLUDE_WORDS);
        $this->RegisterPropertyBoolean('HeatAutoPriceBlock', false);
        $this->RegisterPropertyInteger('HeatAutoPriceBlockMaxHours', 2);
        $this->RegisterPropertyInteger('HeatAutoPriceBlocksPerDay', 2);
        $this->RegisterPropertyFloat('HeatAutoPriceMinSpreadCt', 5);
        $this->RegisterPropertyFloat('HeatAutoPriceRoomReserveK', 1);
        $this->RegisterPropertyInteger('HeatAutoPriceVariable', 0);
        $this->RegisterPropertyFloat('HeatAutoBatteryCapacityKwh', 0);
        $this->RegisterPropertyFloat('HeatAutoBatteryReservePct', 20);
        $this->RegisterPropertyInteger('HeatAutoBatterySocVariable', 0);
        $this->RegisterPropertyFloat('HeatAutoBatteryLoadKw', 1);
        $this->RegisterPropertyBoolean('HeatAutoCooling', false);
        $this->RegisterPropertyFloat('HeatAutoCoolRoomOnC', 25);
        $this->RegisterPropertyFloat('HeatAutoCoolOutsideMinC', 20);
        $this->RegisterPropertyInteger('HeatAutoDewVariable', 0);
        $this->RegisterPropertyString('HeatAutoHumidityVariables', '[]');
        $this->RegisterPropertyFloat('HeatAutoDewMarginK', 2);

        //Zustand ueberlebt Neustarts: Aussentemperatur-Stuetzstellen, letzter Zustand, Sperrzeit-
        //Bezug, Zaehler fuer die Raumverzoegerung, Sende-Versuche
        $this->RegisterAttributeString('HeatAutoRing', '[]');
        $this->RegisterAttributeInteger('HeatAutoRingSource', -1);
        $this->RegisterAttributeString('HeatAutoState', '');
        $this->RegisterAttributeInteger('HeatAutoSince', 0);
        $this->RegisterAttributeInteger('HeatAutoColdSince', 0);
        $this->RegisterAttributeInteger('HeatAutoWarmSince', 0);
        $this->RegisterAttributeInteger('HeatAutoHotSince', 0);
        $this->RegisterAttributeInteger('HeatAutoTries', 0);
        $this->RegisterAttributeInteger('HeatAutoLastSend', 0);
        $this->RegisterAttributeBoolean('HeatAutoFault', false);
        $this->RegisterAttributeString('HeatAutoLast', '{}');
        $this->RegisterAttributeString('HeatAutoLastError', '');
        $this->RegisterAttributeInteger('HeatAutoLastErrorAt', 0);
        $this->RegisterAttributeString('HeatAutoPriceRing', '[]');
        $this->RegisterAttributeInteger('HeatAutoBlockStart', 0);
        $this->RegisterAttributeString('HeatAutoBlockLog', '[]');
        $this->RegisterAttributeString('HeatAutoBatteryCache', '{}');
        $this->RegisterAttributeInteger('HeatAutoPreBlockSince', 0);
        $this->RegisterAttributeString('HeatAutoBlocksDay', '');
        $this->RegisterAttributeInteger('HeatAutoBlocksToday', 0);
        $this->RegisterAttributeString('HeatAutoHumidityCache', '{}');
        $this->RegisterAttributeString('HeatAutoRoomCache', '{}');
        $this->RegisterTimer('HeatAutoTick', 0, 'HEISHA_HeatingAutomationTick($_IPS[\'TARGET\']);');
        $this->RegisterTimer('HeatAutoVerify', 0, 'HEISHA_HeatingAutomationVerify($_IPS[\'TARGET\']);');
    }

    /** Variablen/Timer je nach Option anlegen bzw. entfernen; ein abgeschaltetes Modul stellt den Heizbetrieb wieder her. */
    private function maintainHeatingAutomation()
    {
        $enabled = $this->ReadPropertyBoolean('HeatAutoEnabled');
        $stateVariableID = @$this->GetIDForIdent('HeatAuto_State');

        if (!$enabled) {
            if ($stateVariableID !== false || (string) $this->ReadAttributeString('HeatAutoState') !== '') {
                $this->heatAutoRestore();
            }
            $this->SetTimerInterval('HeatAutoTick', 0);
            $this->SetTimerInterval('HeatAutoVerify', 0);
            $this->MaintainVariable('HeatAuto_Active', $this->Translate('Heating automation'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], 270, false);
            $this->MaintainVariable('HeatAuto_State', $this->Translate('Heating automation: state'), VARIABLETYPE_INTEGER, [], 271, false);
            $this->MaintainVariable('HeatAuto_Reason', $this->Translate('Heating automation: reason'), VARIABLETYPE_STRING, [], 272, false);
            return;
        }

        $this->maintainDefaultPresentation('HeatAuto_Active', $this->Translate('Heating automation'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], 270);
        $this->EnableAction('HeatAuto_Active');
        $options = [];
        foreach ([0 => 'Heating off (hot water only)', 1 => 'Heating', 2 => 'Cooling', 3 => 'Heating blocked (high price)'] as $value => $caption) {
            $options[] = ['Value' => $value, 'Caption' => $this->Translate($caption), 'IconActive' => false, 'IconValue' => '', 'Color' => -1];
        }
        $this->maintainDefaultPresentation('HeatAuto_State', $this->Translate('Heating automation: state'), VARIABLETYPE_INTEGER, $this->displayOnlyOptionsPresentation($options), 271);
        $this->maintainDefaultPresentation('HeatAuto_Reason', $this->Translate('Heating automation: reason'), VARIABLETYPE_STRING, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION
        ], 272);
        $this->SetTimerInterval('HeatAutoTick', self::HEATAUTO_TICK_MS);
        //Quellen nach jeder Aenderung der Einstellungen neu suchen
        $this->WriteAttributeString('HeatAutoHumidityCache', '{}');
        $this->WriteAttributeString('HeatAutoRoomCache', '{}');
        //Wurde die Aussentemperatur-Quelle geaendert, taugen die alten Stuetzstellen nicht mehr
        if ((int) $this->ReadAttributeInteger('HeatAutoRingSource') !== $this->heatAutoOutsideID()) {
            $this->WriteAttributeString('HeatAutoRing', '[]');
            $this->WriteAttributeInteger('HeatAutoRingSource', $this->heatAutoOutsideID());
        }
    }

    private function heatAutoIsActive(): bool
    {
        $id = @$this->GetIDForIdent('HeatAuto_Active');
        return $id !== false && (bool) GetValue($id);
    }

    private function heatAutoConfig(): array
    {
        return [
            'onBelowC'        => (float) $this->ReadPropertyFloat('HeatAutoOnBelowC'),
            'offAboveC'       => (float) $this->ReadPropertyFloat('HeatAutoOffAboveC'),
            'frostC'          => (float) $this->ReadPropertyFloat('HeatAutoFrostC'),
            'minHoldHours'    => (float) $this->ReadPropertyInteger('HeatAutoMinHoldHours'),
            'roomMinC'        => (float) $this->ReadPropertyFloat('HeatAutoRoomMinC'),
            'roomHystK'       => (float) $this->ReadPropertyFloat('HeatAutoRoomHystK'),
            'roomDelayMin'    => (int) round(((float) $this->ReadPropertyFloat('HeatAutoRoomDelayHours')) * 60),
            //Kuehlen nur im Modus "Heizen+WW": Auto+WW entscheidet die Anlage selbst
            'coolEnabled'     => $this->ReadPropertyBoolean('HeatAutoCooling') && (int) $this->ReadPropertyInteger('HeatAutoHeatMode') === 4,
            'coolRoomOnC'     => (float) $this->ReadPropertyFloat('HeatAutoCoolRoomOnC'),
            'coolOutsideMinC' => (float) $this->ReadPropertyFloat('HeatAutoCoolOutsideMinC'),
            'priceBlock'         => $this->ReadPropertyBoolean('HeatAutoPriceBlock'),
            'priceBlockMaxMin'   => (int) $this->ReadPropertyInteger('HeatAutoPriceBlockMaxHours') * 60,
            'priceBlocksPerDay'  => (int) $this->ReadPropertyInteger('HeatAutoPriceBlocksPerDay'),
            'priceRoomReserveK'  => (float) $this->ReadPropertyFloat('HeatAutoPriceRoomReserveK')
        ];
    }

    private function heatAutoModeFor(string $state): int
    {
        if ($state === 'cooling') {
            return self::HEATAUTO_MODE_COOLING;
        }
        if ($state === 'off' || $state === 'blocked') {
            return self::HEATAUTO_MODE_OFF;
        }
        return (int) $this->ReadPropertyInteger('HeatAutoHeatMode');
    }

    /** Aktuell gemeldete Betriebsart der Anlage (Operating_Mode_State) oder null, wenn unbekannt. */
    private function heatAutoActualMode(): ?int
    {
        $id = $this->idForIdent('Operating_Mode_State');
        if ($id === 0) {
            return null;
        }
        $value = (int) GetValue($id);
        return $value >= 0 ? $value : null;
    }

    /** Die Preis-Sperre schaltet dieselbe Betriebsart wie "aus" (nur Warmwasser) - fuer Vergleiche mit der gemeldeten Betriebsart. */
    private function heatAutoModeState(string $state): string
    {
        return $state === 'blocked' ? 'off' : $state;
    }

    private function heatAutoStateFromMode(?int $mode): string
    {
        if ($mode === self::HEATAUTO_MODE_OFF) {
            return 'off';
        }
        if ($mode === self::HEATAUTO_MODE_COOLING || $mode === 1) {
            return 'cooling';
        }
        return 'heating';
    }

    private function heatAutoReadNumber(int $variableID, float $min, float $max): ?float
    {
        if ($variableID <= 0 || !@IPS_VariableExists($variableID)) {
            return null;
        }
        if (time() - (int) IPS_GetVariable($variableID)['VariableUpdated'] > self::HEATAUTO_MAX_AGE_SECONDS) {
            return null;
        }
        $raw = GetValue($variableID);
        if (!is_numeric($raw)) {
            return null;
        }
        $value = (float) $raw;
        return ($value < $min || $value > $max) ? null : $value;
    }

    private function heatAutoOutsideID(): int
    {
        $own = (int) $this->ReadPropertyInteger('HeatAutoOutsideSource');
        return $own > 0 ? $own : $this->idForIdent('Outside_Temp');
    }

    private function heatAutoOutside(): ?float
    {
        return $this->heatAutoReadNumber($this->heatAutoOutsideID(), -50, 60);
    }

    private const RAUMSTRUKTUR_MODULE_GUID = '{CA700334-0982-F356-0617-6952868137E9}';
    private const HEATAUTO_DISCOVERY_TTL = 21600;

    /** @return string[] Ausschlussworte aus dem Formular (Standardliste, wenn leer) */
    private function heatAutoExcludeWords(): array
    {
        $words = HeishaHeatingAutomation::parseWords((string) $this->ReadPropertyString('HeatAutoExcludeWords'));
        return $words === [] ? HeishaHeatingAutomation::parseWords(HeishaHeatingAutomation::DEFAULT_EXCLUDE_WORDS) : $words;
    }

    private function heatAutoVariableProfile(int $variableID): string
    {
        $variable = IPS_GetVariable($variableID);
        return (string) (($variable['VariableCustomProfile'] ?? '') !== '' ? $variable['VariableCustomProfile'] : ($variable['VariableProfile'] ?? ''));
    }

    private function heatAutoIsNumeric(int $variableID): bool
    {
        return in_array((int) (IPS_GetVariable($variableID)['VariableType'] ?? -1), [VARIABLETYPE_INTEGER, VARIABLETYPE_FLOAT], true);
    }

    /** Aussen-/Bodenfeuchte u. ae. ausschliessen: eigener Name, sonst Namen der uebergeordneten Geraete (bis 3 Ebenen). */
    private function heatAutoLooksOutdoor(int $variableID, string $name): bool
    {
        $words = $this->heatAutoExcludeWords();
        if (HeishaHeatingAutomation::looksOutdoorOrUnheated($name, $words)) {
            return true;
        }
        if (HeishaHeatingAutomation::looksIndoor($name)) {
            return false;
        }
        $parent = $variableID;
        for ($level = 0; $level < 3; $level++) {
            $parent = (int) @IPS_GetParent($parent);
            if ($parent <= 0) {
                break;
            }
            if ($parent === $this->InstanceID) {
                return true;
            }
            if (HeishaHeatingAutomation::looksOutdoorOrUnheated((string) @IPS_GetName($parent), $words)) {
                return true;
            }
        }
        return false;
    }

    /** @return int[] Variablen mit Feuchte-Charakter (Profil ~Humidity* oder Name), ohne Aussen/Boden; 6 h gecacht */
    private function heatAutoDiscoverHumidity(): array
    {
        $cache = json_decode((string) $this->ReadAttributeString('HeatAutoHumidityCache'), true);
        if (is_array($cache) && isset($cache['at']) && time() - (int) $cache['at'] < self::HEATAUTO_DISCOVERY_TTL) {
            return array_map('intval', (array) ($cache['ids'] ?? []));
        }
        $ids = [];
        foreach (@IPS_GetVariableList() ?: [] as $id) {
            if (!$this->heatAutoIsNumeric($id)) {
                continue;
            }
            $name = (string) IPS_GetName($id);
            if (!HeishaHeatingAutomation::looksLikeHumidity($name, $this->heatAutoVariableProfile($id)) || $this->heatAutoLooksOutdoor($id, $name)) {
                continue;
            }
            $ids[] = (int) $id;
        }
        $this->WriteAttributeString('HeatAutoHumidityCache', json_encode(['at' => time(), 'ids' => $ids]));
        return $ids;
    }

    /**
     * Raeume aus der Raumstruktur mit ihren Fuehlern und Thermostaten (seit 1.48.0 auch mehrere je Raum). Ausgenommen sind Aussenbereiche,
     * Raeume ohne Heizflaeche und unbeheizte Raeume (Angaben der Raumstruktur ab Vertrag 1.4), ohne diese Angaben wie bisher nach
     * Namenswoertern. Listen temperatureIDs/thermostatInstanceIDs werden genutzt, sobald die Raumstruktur sie liefert.
     *
     * @return array<int, array{key: string, label: string, sensors: int[], thermostats: int[]}> thermostats = Sollwert-Variablen
     */
    private function heatAutoStructureRooms(): array
    {
        $cache = json_decode((string) $this->ReadAttributeString('HeatAutoRoomCache'), true);
        if (is_array($cache) && isset($cache['at'], $cache['rooms']) && time() - (int) $cache['at'] < self::HEATAUTO_DISCOVERY_TTL) {
            return (array) $cache['rooms'];
        }
        $words = $this->heatAutoExcludeWords();
        $function = function_exists('RAUM_GetStructure') ? 'RAUM_GetStructure' : (function_exists('STRUKT_GetStructure') ? 'STRUKT_GetStructure' : '');
        $rooms = [];
        if ($function !== '') {
            foreach (@IPS_GetInstanceListByModuleID(self::RAUMSTRUKTUR_MODULE_GUID) ?: [] as $structureID) {
                $structure = json_decode((string) @$function($structureID), true);
                foreach (is_array($structure) ? ($structure['rooms'] ?? []) : [] as $room) {
                    $excluded = HeishaRoomAdvice::excludedByStructure($room);
                    $label = (string) ($room['label'] ?? '');
                    if ($excluded === true || ($excluded === null && HeishaHeatingAutomation::looksOutdoorOrUnheated($label, $words))) {
                        continue;
                    }
                    $candidates = [];
                    $setpoints = [];
                    foreach ((array) ($room['deviceInstanceIDs'] ?? []) as $deviceID) {
                        $setpointID = $this->heatAutoSetpointOf((int) $deviceID);
                        if ($setpointID > 0) {
                            $setpoints[] = $setpointID;
                        }
                        foreach (@IPS_GetChildrenIDs((int) $deviceID) ?: [] as $childID) {
                            if (!@IPS_VariableExists($childID) || !$this->heatAutoIsNumeric($childID)) {
                                continue;
                            }
                            $rank = HeishaHeatingAutomation::roomTemperatureRank((string) IPS_GetName($childID), $this->heatAutoVariableProfile($childID));
                            if ($rank !== null) {
                                $candidates[] = ['id' => (int) $childID, 'rank' => $rank, 'thermostat' => $setpointID > 0];
                            }
                        }
                    }
                    //vom Nutzer in der Raumstruktur bestaetigte Thermostate gehen vor dem Erkennen
                    $listedThermostats = [];
                    foreach ((array) ($room['thermostatInstanceIDs'] ?? []) as $thermostatID) {
                        $setpointID = $this->heatAutoSetpointOf((int) $thermostatID);
                        if ($setpointID > 0) {
                            $listedThermostats[] = $setpointID;
                        }
                    }
                    $listed = array_filter(array_map('intval', (array) ($room['temperatureIDs'] ?? [])), fn ($id) => $id > 0 && @IPS_VariableExists($id));
                    $leading = (int) ($room['temperatureID'] ?? 0);
                    $leading = $leading > 0 && @IPS_VariableExists($leading) ? $leading : 0;
                    $sensors = HeishaRoomAdvice::pickSensors($candidates, $leading, $listed);
                    $thermostats = array_values(array_unique($listedThermostats !== [] ? $listedThermostats : $setpoints));
                    if ($sensors !== [] || $thermostats !== []) {
                        $key = (string) ($room['key'] ?? '');
                        $rooms[] = ['key' => $key !== '' ? $key : $label, 'label' => $label, 'sensors' => $sensors, 'thermostats' => $thermostats, 'area' => (float) ($room['areaM2'] ?? 0)];
                    }
                }
            }
        }
        $this->WriteAttributeString('HeatAutoRoomCache', json_encode(['at' => time(), 'rooms' => $rooms]));
        return $rooms;
    }

    /** Sollwert-Variable einer Thermostat-Instanz (Comet WiFi, Matter, Z-Wave, Zigbee2MQTT), 0 wenn die Instanz kein Thermostat ist. */
    private function heatAutoSetpointOf(int $instanceID): int
    {
        if ($instanceID <= 0) {
            return 0;
        }
        $info = @IPS_GetInstance($instanceID);
        $moduleID = (string) (is_array($info) ? ($info['ModuleInfo']['ModuleID'] ?? '') : '');
        foreach (@IPS_GetChildrenIDs($instanceID) ?: [] as $childID) {
            $object = @IPS_GetObject($childID);
            if (is_array($object) && (int) ($object['ObjectType'] ?? -1) === 2 && HeishaRoomAdvice::isSetpointIdent((string) ($object['ObjectIdent'] ?? ''), $moduleID)) {
                return (int) $childID;
            }
        }
        return 0;
    }

    /** @return int[] alle Fuehler aller beruecksichtigten Raeume */
    private function heatAutoDiscoverRooms(): array
    {
        $ids = [];
        foreach ($this->heatAutoStructureRooms() as $room) {
            foreach ((array) $room['sensors'] as $id) {
                $ids[] = (int) $id;
            }
        }
        return array_values(array_unique($ids));
    }

    /** Raumtemperatur eines Raums: Median seiner Fuehler mit frischem, plausiblem Wert, null ohne solchen. */
    private function heatAutoRoomValue(array $sensors): ?float
    {
        $values = [];
        foreach ($sensors as $id) {
            $value = $this->heatAutoReadNumber((int) $id, 5, 45);
            if ($value !== null) {
                $values[] = $value;
            }
        }
        return $values === [] ? null : HeishaHeatingAutomation::median($values);
    }

    /**
     * Raumquelle: eigene Auswahl > automatisch aus der Raumstruktur (mind. 3 Raeume mit gueltigem Wert,
     * Median statt Mittelwert gegen Ausreisser) > keine. mode: own|auto|none|off
     *
     * @return array{mode: string, ids: int[]}
     */
    private function heatAutoRoomSource(): array
    {
        if (!$this->ReadPropertyBoolean('HeatAutoUseRoom')) {
            return ['mode' => 'off', 'ids' => []];
        }
        $own = $this->heatAutoRoomIDs();
        if ($own !== []) {
            return ['mode' => 'own', 'ids' => $own];
        }
        $valid = array_filter($this->heatAutoStructureRooms(), fn ($room) => $this->heatAutoRoomValue((array) $room['sensors']) !== null);
        if (count($valid) >= HeishaHeatingAutomation::AUTO_ROOMS_MIN) {
            return ['mode' => 'auto', 'ids' => $this->heatAutoDiscoverRooms()];
        }
        return ['mode' => 'none', 'ids' => []];
    }

    /** @return array{mean: ?float, min: ?float, max: ?float, count: int, mode: string} */
    private function heatAutoRooms(): array
    {
        $source = $this->heatAutoRoomSource();
        $values = [];
        if ($source['mode'] === 'auto') {
            //je Raum zuerst der Median seiner Fuehler, dann ueber die Raeume: ein Raum mit vielen Fuehlern zaehlt nicht mehrfach
            foreach ($this->heatAutoStructureRooms() as $room) {
                $value = $this->heatAutoRoomValue((array) $room['sensors']);
                if ($value !== null) {
                    $values[] = $value;
                }
            }
        } else {
            foreach ($source['ids'] as $id) {
                $value = $this->heatAutoReadNumber((int) $id, 5, 45);
                if ($value !== null) {
                    $values[] = $value;
                }
            }
        }
        if ($values === []) {
            return ['mean' => null, 'min' => null, 'max' => null, 'count' => 0, 'mode' => $source['mode']];
        }
        //Automatisch gefundene Raeume: Median (ein Fuehler neben einer Waermequelle darf nicht entscheiden)
        $mean = $source['mode'] === 'auto' ? HeishaHeatingAutomation::median($values) : array_sum($values) / count($values);
        return ['mean' => $mean, 'min' => min($values), 'max' => max($values), 'count' => count($values), 'mode' => $source['mode']];
    }

    /**
     * Feuchtequelle: Taupunkt-Variable > eigene Feuchte-Liste > automatisch gefundene Feuchtesensoren > keine.
     *
     * @return array{mode: string, ids: int[]}
     */
    private function heatAutoHumiditySource(): array
    {
        $dewID = (int) $this->ReadPropertyInteger('HeatAutoDewVariable');
        if ($dewID > 0) {
            return ['mode' => 'own', 'ids' => [$dewID], 'isDewPoint' => true];
        }
        $own = $this->heatAutoListIDs('HeatAutoHumidityVariables');
        if ($own !== []) {
            return ['mode' => 'own', 'ids' => $own, 'isDewPoint' => false];
        }
        $auto = $this->heatAutoDiscoverHumidity();
        return $auto === [] ? ['mode' => 'none', 'ids' => [], 'isDewPoint' => false] : ['mode' => 'auto', 'ids' => $auto, 'isDewPoint' => false];
    }

    /** Hoechste gueltige Feuchte aller Quellen (konservativ) bzw. der Taupunkt der Taupunkt-Variable. */
    private function heatAutoHumidity(?float $roomMaxC): array
    {
        $source = $this->heatAutoHumiditySource();
        $result = ['mode' => $source['mode'], 'count' => 0, 'rh' => null, 'dewC' => null];
        if ($source['isDewPoint']) {
            $dew = $this->heatAutoReadNumber($source['ids'][0], -40, 40);
            return ['count' => $dew === null ? 0 : 1, 'dewC' => $dew] + $result;
        }
        $values = [];
        foreach ($source['ids'] as $id) {
            $value = $this->heatAutoReadNumber((int) $id, 1, 100);
            if ($value !== null) {
                $values[] = $value;
            }
        }
        if ($values === []) {
            return $result;
        }
        $rh = max($values);
        //Ohne bekannte Raumtemperatur bewusst hoch angenommen (hoeherer Taupunkt = sicherer)
        $temperature = $roomMaxC ?? HeishaHeatingAutomation::DEW_ASSUMED_ROOM_C;
        return ['count' => count($values), 'rh' => $rh, 'dewC' => HeishaHeatingAutomation::dewPoint($temperature, $rh)] + $result;
    }

    /** Beim ersten Start die Stuetzstellen aus dem Archiv vorbefuellen (falls die Quelle geloggt wird). */
    private function heatAutoSeedFromArchive(int $now): array
    {
        $variableID = $this->heatAutoOutsideID();
        $archives = @IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}');
        if ($variableID <= 0 || !is_array($archives) || $archives === [] || !function_exists('AC_GetAggregatedValues')) {
            return [];
        }
        try {
            if (!AC_GetLoggingStatus($archives[0], $variableID)) {
                return [];
            }
            $from = $now - (int) ($this->ReadPropertyInteger('HeatAutoMeanLongHours') * 3600);
            $rows = AC_GetAggregatedValues($archives[0], $variableID, 0, $from, $now, 0);
        } catch (Throwable $e) {
            return [];
        }
        $samples = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (isset($row['TimeStamp'], $row['Avg']) && is_numeric($row['Avg'])) {
                $samples[] = [(int) $row['TimeStamp'] + 1800, round((float) $row['Avg'], 2)];
            }
        }
        return HeishaHeatingAutomation::trim($samples, $now, self::HEATAUTO_RING_KEEP_HOURS);
    }

    private function heatAutoSample(int $now)
    {
        $ring = json_decode((string) $this->ReadAttributeString('HeatAutoRing'), true);
        $ring = is_array($ring) ? $ring : [];
        if ($ring === []) {
            $ring = $this->heatAutoSeedFromArchive($now);
        }
        $value = $this->heatAutoOutside();
        $last = $ring === [] ? 0 : (int) end($ring)[0];
        if ($value !== null && $now - $last >= 300) {
            $ring[] = [$now, round($value, 2)];
        }
        $ring = HeishaHeatingAutomation::trim($ring, $now, self::HEATAUTO_RING_KEEP_HOURS);
        $this->WriteAttributeString('HeatAutoRing', json_encode($ring));
    }

    /** Taupunkt der Raumluft und Freigabe: tiefster Kuehl-Sollwert muss ueber Taupunkt + Sicherheitsabstand liegen. */
    private function heatAutoDew(?float $roomMaxC, string $state): array
    {
        $humidity = $this->heatAutoHumidity($roomMaxC);
        $dew = $humidity['dewC'];
        if ($dew === null) {
            return ['dewC' => null, 'ok' => null, 'rh' => $humidity['rh'], 'mode' => $humidity['mode'], 'count' => $humidity['count']];
        }
        $lowest = null;
        foreach (['z1' => 'Z1', 'z2' => 'Z2'] as $zone => $prefix) {
            if (!$this->isCurveZoneActive($zone)) {
                continue;
            }
            $curve = $this->readCurve($prefix, 'Cool');
            if ($curve !== null) {
                $zoneLow = min($curve['targetHighC'], $curve['targetLowC']);
                $lowest = $lowest === null ? $zoneLow : min($lowest, $zoneLow);
            }
        }
        $info = ['rh' => $humidity['rh'], 'mode' => $humidity['mode'], 'count' => $humidity['count']];
        if ($lowest === null) {
            return ['dewC' => $dew, 'ok' => null] + $info;
        }
        $margin = (float) $this->ReadPropertyFloat('HeatAutoDewMarginK');
        $ok = $lowest >= $dew + $margin;
        if ($ok && $state === 'cooling') {
            $outletID = $this->idForIdent('Main_Outlet_Temp');
            if ($outletID !== 0 && (float) GetValue($outletID) < $dew + $margin) {
                $ok = false;
            }
        }
        return ['dewC' => $dew, 'ok' => $ok] + $info;
    }

    private static function heatAutoMinutes(int $since, int $now): int
    {
        return $since > 0 ? intdiv(max(0, $now - $since), 60) : 0;
    }

    // ---------------------------------------------------------------------------------------
    // Wochen-Zeitplan fuer Verschiebung (ECO/Normal/Komfort) und Fluesterstufe. Die Anlage kann keinen solchen Plan
    // aufnehmen, das Modul fuehrt ihn aus. Pruefung und Sollwerte: libs/Schedule.php
    // ---------------------------------------------------------------------------------------

    private const SCHED_TICK_MS = 60000;
    private const SCHED_MAX_TRIES = 3;
    private const SCHED_MIN_WRITE_GAP = 300;

    // ------------------------------------------------------------------------------------------------
    // Warmwasser-Zusatzlauf fuer das EMS (WP-Steuermuster, heatpump-Vertrag 1.18)
    // ------------------------------------------------------------------------------------------------
    //Das EMS darf bei PV-Ueberschuss einen Warmwasser-Lauf (Bedienbefehl SetForceDHW, entspricht der Warmwasser-Taste) anfordern.
    //Nur mit Freigabe des Nutzers (ab Werk aus). Keine Einstellwerte der Anlage, keine Kurven: ob SetForceDHW im EEPROM landet,
    //ist nicht dokumentiert, deshalb begrenzen Mindestabstand und Tagesgrenze die Zahl der Befehle.

    private const EMSRUN_TICK_MS = 60000;
    private const EMSRUN_VERIFY_SECONDS = 45;
    private const EMSRUN_RETRIES = 3;
    /** Betriebsarten (Operating_Mode_State) mit Warmwasser: 3 nur WW, 4 Heizen+WW, 5 Kuehlen+WW, 6 Auto+WW, 8 Auto(Kuehlen)+WW */
    private const EMSRUN_DHW_MODES = [3, 4, 5, 6, 8];

    private function registerEmsRun()
    {
        $this->RegisterPropertyBoolean('EmsRunEnabled', false);
        $this->RegisterPropertyInteger('EmsRunMinGapMinutes', 60);
        $this->RegisterPropertyInteger('EmsRunMaxPerDay', 4);
        $this->RegisterPropertyInteger('EmsRunMaxMinutes', 120);
        $this->RegisterPropertyInteger('EmsRunMinDeltaK', 3);
        //Wie lange ein abgelehnter Wunsch des EMS im Modul bleibt (Minuten)
        $this->RegisterPropertyInteger('EmsRunWishMinutes', 120);
        //Startzeiten (Unix) der letzten 24 Stunden, Beginn eines von uns gestarteten Laufs (0 = keiner), offener Befehl
        $this->RegisterAttributeString('EmsRunStarts', '[]');
        $this->RegisterAttributeInteger('EmsRunStartedAt', 0);
        //Zeitpunkt des gespeicherten Ein-Wunsches des EMS (0 = keiner); das EMS schreibt true nur einmal beim Wunschwechsel
        $this->RegisterAttributeInteger('EmsRunWish', 0);
        $this->RegisterAttributeString('EmsRunPending', '');
        $this->RegisterAttributeInteger('EmsRunSentAt', 0);
        $this->RegisterAttributeInteger('EmsRunTries', 0);
        $this->RegisterAttributeString('EmsRunLastRefusal', '');
        $this->RegisterAttributeInteger('EmsRunLastRefusalAt', 0);
        $this->RegisterTimer('EmsRunTick', 0, 'HEISHA_EmsRunTick($_IPS[\'TARGET\']);');
    }

    /** Variable/Timer je nach Freigabe anlegen bzw. entfernen; wird die Freigabe zurueckgenommen, endet ein eigener Lauf. */
    private function maintainEmsRun()
    {
        if (!$this->ReadPropertyBoolean('EmsRunEnabled')) {
            $this->SetTimerInterval('EmsRunTick', 0);
            if ((int) $this->ReadAttributeInteger('EmsRunStartedAt') > 0 && (bool) $this->emsRunValue('Force_DHW_State')) {
                $this->SendSetCommand('SetForceDHW', '0');
            }
            $this->WriteAttributeInteger('EmsRunStartedAt', 0);
            $this->WriteAttributeInteger('EmsRunWish', 0);
            $this->WriteAttributeString('EmsRunPending', '');
            if (@$this->GetIDForIdent('Optional_Run') !== false) {
                $this->MaintainVariable('Optional_Run', $this->Translate('Hot water boost (EMS)'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], 280, false);
            }
            return;
        }
        $this->maintainDefaultPresentation('Optional_Run', $this->Translate('Hot water boost (EMS)'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], 280);
        $this->EnableAction('Optional_Run');
        $this->SetTimerInterval('EmsRunTick', self::EMSRUN_TICK_MS);
        $this->emsRunMirror();
    }

    /** Wert einer Statusvariable oder null, wenn es sie (noch) nicht gibt. */
    private function emsRunValue(string $ident)
    {
        $variableID = @$this->GetIDForIdent($ident);
        return $variableID === false ? null : GetValue($variableID);
    }

    /** Optional_Run zeigt den Ist-Zustand der Anlage (Force_DHW_State), nicht den Wunsch. */
    private function emsRunMirror()
    {
        if (@$this->GetIDForIdent('Optional_Run') === false) {
            return;
        }
        $running = (bool) $this->emsRunValue('Force_DHW_State');
        if ((bool) GetValue($this->GetIDForIdent('Optional_Run')) !== $running) {
            $this->SetValue('Optional_Run', $running);
        }
    }

    /** Startzeiten der letzten 24 Stunden. */
    private function emsRunStarts(int $now): array
    {
        $starts = json_decode((string) $this->ReadAttributeString('EmsRunStarts'), true);
        $starts = is_array($starts) ? $starts : [];
        return array_values(array_filter(array_map('intval', $starts), fn ($t) => $t > $now - 86400 && $t <= $now));
    }

    /** Grund, warum jetzt kein Zusatzlauf gestartet wird (englischer Schluessel), '' = darf starten. */
    private function emsRunRefusal(int $now): string
    {
        if ($this->emsRunValue('Reachable') === false) {
            return 'The heat pump is not reachable';
        }
        if ($this->emsRunValue('Force_DHW_State') === null) {
            return 'The datapoint "Force DHW" has not been received';
        }
        $mode = $this->emsRunValue('Operating_Mode_State');
        if ($mode === null) {
            return 'The operating mode is unknown';
        }
        if (!in_array((int) $mode, self::EMSRUN_DHW_MODES, true)) {
            return 'The operating mode does not include hot water';
        }
        if ((bool) $this->emsRunValue('Defrosting_State')) {
            return 'Defrosting is running';
        }
        if ((bool) $this->emsRunValue('Sterilization_State')) {
            return 'The legionella protection is running';
        }
        if ((bool) $this->emsRunValue('Force_Heater_State')) {
            return 'The backup heater is forced';
        }
        $target = $this->emsRunValue('DHW_Target_Temp');
        $actual = $this->emsRunValue('DHW_Temp');
        if ($target === null || $actual === null) {
            return 'The hot water temperature is unknown';
        }
        if (floatval($target) - floatval($actual) < max(1, (int) $this->ReadPropertyInteger('EmsRunMinDeltaK'))) {
            return 'The hot water is already close to its target temperature';
        }
        $starts = $this->emsRunStarts($now);
        if (count($starts) > 0 && $now - max($starts) < max(1, (int) $this->ReadPropertyInteger('EmsRunMinGapMinutes')) * 60) {
            return 'The minimum interval since the last boost has not passed';
        }
        if (count($starts) >= max(1, (int) $this->ReadPropertyInteger('EmsRunMaxPerDay'))) {
            return 'The daily limit of boosts is reached';
        }
        return '';
    }

    private function emsRunSend(bool $on, int $now)
    {
        $this->SendSetCommand('SetForceDHW', $on ? '1' : '0');
        $this->WriteAttributeString('EmsRunPending', $on ? 'on' : 'off');
        $this->WriteAttributeInteger('EmsRunSentAt', $now);
        $this->WriteAttributeInteger('EmsRunTries', 1);
    }

    /**
     * Versucht, den Zusatzlauf jetzt zu starten. Ein Start verbraucht den gespeicherten Wunsch. Abgelehnt wird mit dem
     * Grund (Statuszeile); der Wunsch bleibt dann gespeichert und wird vom Minuten-Timer erneut versucht.
     */
    private function emsRunTryStart(int $now, bool $firstTry): bool
    {
        $reason = $this->emsRunRefusal($now);
        if ($reason !== '') {
            $changed = $reason !== (string) $this->ReadAttributeString('EmsRunLastRefusal');
            $this->WriteAttributeString('EmsRunLastRefusal', $reason);
            $this->WriteAttributeInteger('EmsRunLastRefusalAt', $now);
            if ($firstTry || $changed) {
                $this->LogMessage('Hot water boost for EMS not started yet (request kept for up to ' . max(1, (int) $this->ReadPropertyInteger('EmsRunWishMinutes')) . ' minutes): ' . $reason, KL_MESSAGE);
            }
            return false;
        }
        $starts = $this->emsRunStarts($now);
        $starts[] = $now;
        $this->WriteAttributeString('EmsRunStarts', json_encode($starts));
        $this->WriteAttributeInteger('EmsRunStartedAt', $now);
        $this->WriteAttributeInteger('EmsRunWish', 0);
        $this->emsRunSend(true, $now);
        $this->LogMessage('Hot water boost for EMS started (SetForceDHW 1)', KL_MESSAGE);
        return true;
    }

    /**
     * Wunsch des EMS (RequestAction auf Optional_Run): true = Warmwasser-Lauf anfordern, false = Wunsch zuruecknehmen
     * und einen eigenen Lauf abbrechen. Das EMS schreibt true nur einmal beim Wunschwechsel (heatpump-Vertrag 1.18):
     * ein abgelehnter Wunsch bleibt deshalb gespeichert und wird gestartet, sobald die Bedingungen erfuellt sind.
     */
    private function emsRunRequest(bool $on)
    {
        if (!$this->ReadPropertyBoolean('EmsRunEnabled')) {
            return;
        }
        $now = time();
        $running = (bool) $this->emsRunValue('Force_DHW_State');
        $pending = (string) $this->ReadAttributeString('EmsRunPending');
        if ($on) {
            if ($running || $pending === 'on') {
                $this->SendDebug('EmsRun', 'Hot water boost already running or requested', 0);
                return;
            }
            $this->WriteAttributeInteger('EmsRunWish', $now);
            $this->emsRunTryStart($now, true);
            return;
        }
        $this->WriteAttributeInteger('EmsRunWish', 0);
        //Abbruch nur, wenn der Lauf von uns stammt - ein von Hand gestarteter Lauf bleibt unberuehrt
        if ((int) $this->ReadAttributeInteger('EmsRunStartedAt') === 0) {
            if ($running) {
                $this->SendDebug('EmsRun', 'Running hot water boost was not started by this module - left alone', 0);
            }
            return;
        }
        $this->WriteAttributeInteger('EmsRunStartedAt', 0);
        if ($running || $pending === 'on') {
            $this->emsRunSend(false, $now);
            $this->LogMessage('Hot water boost for EMS cancelled (SetForceDHW 0)', KL_MESSAGE);
        } else {
            $this->WriteAttributeString('EmsRunPending', '');
        }
    }

    /** Minuetlich: Befehl kontrollieren (45 s, bis zu 3 Versuche), Sicherheitsabbruch, Ende des Laufs erkennen. */
    public function EmsRunTick()
    {
        if (!$this->ReadPropertyBoolean('EmsRunEnabled')) {
            return;
        }
        $now = time();
        $running = (bool) $this->emsRunValue('Force_DHW_State');
        $pending = (string) $this->ReadAttributeString('EmsRunPending');
        $this->emsRunMirror();

        if ($pending !== '') {
            if ($running === ($pending === 'on')) {
                $this->WriteAttributeString('EmsRunPending', '');
                $this->WriteAttributeInteger('EmsRunTries', 0);
                $pending = '';
            } elseif ($now - (int) $this->ReadAttributeInteger('EmsRunSentAt') >= self::EMSRUN_VERIFY_SECONDS) {
                $tries = (int) $this->ReadAttributeInteger('EmsRunTries');
                if ($tries < self::EMSRUN_RETRIES) {
                    $this->SendSetCommand('SetForceDHW', $pending === 'on' ? '1' : '0');
                    $this->WriteAttributeInteger('EmsRunSentAt', $now);
                    $this->WriteAttributeInteger('EmsRunTries', $tries + 1);
                } else {
                    $this->LogMessage('Hot water boost for EMS: the heat pump did not take over the command', KL_WARNING);
                    $this->WriteAttributeString('EmsRunPending', '');
                    $this->WriteAttributeInteger('EmsRunTries', 0);
                    if ($pending === 'on') {
                        $this->WriteAttributeInteger('EmsRunStartedAt', 0);
                    }
                }
                return;
            } else {
                return;
            }
        }

        $startedAt = (int) $this->ReadAttributeInteger('EmsRunStartedAt');
        $wish = (int) $this->ReadAttributeInteger('EmsRunWish');
        if ($wish > 0 && $startedAt === 0) {
            if ($running) {
                //die Anlage heizt das Warmwasser ohnehin (zum Beispiel von Hand gestartet): der Wunsch ist erfuellt
                $this->WriteAttributeInteger('EmsRunWish', 0);
            } elseif ($now - $wish >= max(1, (int) $this->ReadPropertyInteger('EmsRunWishMinutes')) * 60) {
                $this->WriteAttributeInteger('EmsRunWish', 0);
                $this->LogMessage('Hot water boost request of the EMS expired without a start: ' . (string) $this->ReadAttributeString('EmsRunLastRefusal'), KL_MESSAGE);
            } else {
                $this->emsRunTryStart($now, false);
            }
            return;
        }
        if ($startedAt === 0) {
            return;
        }
        if (!$running) {
            //der Lauf ist beendet (von selbst oder von Hand)
            $this->WriteAttributeInteger('EmsRunStartedAt', 0);
            $this->LogMessage('Hot water boost for EMS ended', KL_MESSAGE);
            return;
        }
        if ($now - $startedAt >= max(1, (int) $this->ReadPropertyInteger('EmsRunMaxMinutes')) * 60) {
            $this->WriteAttributeInteger('EmsRunStartedAt', 0);
            $this->emsRunSend(false, $now);
            $this->LogMessage('Hot water boost for EMS cancelled: maximum duration reached', KL_WARNING);
        }
    }

    /** Statuszeile im Formular. */
    private function emsRunStatusLine(): string
    {
        if (!$this->ReadPropertyBoolean('EmsRunEnabled')) {
            return $this->Translate('ℹ️ The hot water boost for the EMS is not enabled. Enable it above.');
        }
        $now = time();
        if ((bool) $this->emsRunValue('Force_DHW_State')) {
            return $this->Translate((int) $this->ReadAttributeInteger('EmsRunStartedAt') > 0
                ? '🔥 A hot water boost requested by the EMS is running.'
                : '🔥 A hot water boost is running (not started by the EMS).');
        }
        $wish = (int) $this->ReadAttributeInteger('EmsRunWish');
        $refusal = (string) $this->ReadAttributeString('EmsRunLastRefusal');
        if ($wish > 0) {
            return sprintf($this->Translate('⏳ Request of the EMS kept since %s, it expires at %s. Waiting for: %s.'), date('H:i', $wish), date('H:i', $wish + max(1, (int) $this->ReadPropertyInteger('EmsRunWishMinutes')) * 60), $refusal === '' ? '-' : $this->Translate($refusal));
        }
        $line = sprintf($this->Translate('✅ Ready: the EMS may request a hot water boost (%d of %d boosts in the last 24 hours).'), count($this->emsRunStarts($now)), (int) $this->ReadPropertyInteger('EmsRunMaxPerDay'));
        $refusedAt = (int) $this->ReadAttributeInteger('EmsRunLastRefusalAt');
        if ($refusal !== '' && $now - $refusedAt < 86400) {
            $line .= ' ' . sprintf($this->Translate('Last request refused at %s: %s.'), date('H:i', $refusedAt), $this->Translate($refusal));
        }
        return $line;
    }

    private function registerSchedule()
    {
        $this->RegisterPropertyBoolean('SchedEnabled', false);
        $this->RegisterPropertyString('SchedData', json_encode(HeishaSchedule::emptyPlan()));
        //Laufzeitzustand je Kanal: letzter Sollwert, offener Befehl, Versuche, Status
        $this->RegisterAttributeString('SchedRuntime', '{}');
        $this->RegisterAttributeString('SchedLastError', '');
        $this->RegisterAttributeInteger('SchedLastErrorAt', 0);
        $this->RegisterTimer('SchedTick', 0, 'HEISHA_ScheduleTick($_IPS[\'TARGET\']);');
        //Raumfuehrung der Verschiebung (seit 1.43.0): ein langsamer Versatz auf den geplanten Wert der Heiz-Kanaele
        $this->RegisterPropertyBoolean('RoomShiftEnabled', false);
        $this->RegisterPropertyFloat('RoomShiftTargetC', 22.0);
        $this->RegisterPropertyFloat('RoomShiftBandK', 0.5);
        $this->RegisterPropertyInteger('RoomShiftHoldHours', 24);
        $this->RegisterPropertyInteger('RoomShiftMaxOffset', 3);
        $this->RegisterAttributeInteger('RoomShiftOffset', 0);
        $this->RegisterAttributeInteger('RoomShiftChangedAt', 0);
        $this->RegisterAttributeString('RoomShiftRing', '[]');
        $this->RegisterAttributeInteger('RoomShiftSampleAt', 0);
        $this->RegisterAttributeString('RoomShiftReason', '');
        //Raumfuehrung nach Thermostaten (seit 1.49.0): jeder Raum wird an seinem eigenen Ziel gemessen
        $this->RegisterPropertyBoolean('RoomShiftThermostats', false);
        $this->RegisterAttributeString('RoomShiftRoomRing', '{}');
        $this->RegisterAttributeString('RoomShiftRoomResult', '');
        $this->RegisterAttributeInteger('RoomShiftLastStep', 0);
        //Sonnenwaerme der Verschattung als zusaetzliche Eingangsgroesse (seit 1.45.0): senkt die Verschiebung der Heiz-Kanaele zeitweise ab
        //seit 1.46.0 ist die Eigenschaft nur noch Quelle der einmaligen Uebernahme in die Schaltvariable (RoomShift_SolarAssist); der Zustand liegt im Attribut
        $this->RegisterPropertyBoolean('RoomShiftSolarEnabled', false);
        $this->RegisterAttributeBoolean('RoomShiftSolarOn', false);
        $this->RegisterAttributeBoolean('RoomShiftSolarMigrated', false);
        $this->RegisterPropertyInteger('RoomShiftSolarInertia', 0);
        $this->RegisterPropertyInteger('RoomShiftSolarThresholdW', 1500);
        $this->RegisterPropertyInteger('RoomShiftSolarOffsetK', 1);
        $this->RegisterPropertyInteger('RoomShiftSolarLeadHours', 3);
        $this->RegisterPropertyInteger('RoomShiftSolarInstance', 0);
        $this->RegisterAttributeInteger('RoomShiftSolarOffset', 0);
        $this->RegisterAttributeInteger('RoomShiftSolarChangedAt', 0);
        $this->RegisterAttributeString('RoomShiftSolarReason', '');
        $this->RegisterAttributeFloat('RoomShiftSolarPowerW', 0.0);
        //Heizkurven-Vorschlag (seit 1.47.0): rechnet nur, schreibt nie in die Anlage
        $this->RegisterPropertyBoolean('CurveAdvisorEnabled', false);
        $this->RegisterAttributeString('CurveAdvisorRing', '[]');
        $this->RegisterAttributeInteger('CurveAdvisorSampleAt', 0);
        $this->RegisterAttributeString('CurveAdvisorResult', '');
        $this->RegisterAttributeString('CurveAdvisorSignature', '');
        $this->RegisterTimer('CurveAdvisorTick', 0, 'HEISHA_CurveAdvisorTick($_IPS[\'TARGET\']);');
        //Raumvorschlag (seit 1.48.0): je Raum zu warm/zu kalt und was an den Thermostaten zu tun waere, schreibt nie
        $this->RegisterPropertyBoolean('RoomAdvisorEnabled', false);
        $this->RegisterPropertyString('RoomAdvisorRooms', '[]');
        $this->RegisterPropertyString('RoomAdvisorThermostats', '[]');
        $this->RegisterAttributeString('RoomAdvisorRing', '{}');
        $this->RegisterAttributeInteger('RoomAdvisorSampleAt', 0);
        $this->RegisterAttributeString('RoomAdvisorResult', '');
        $this->RegisterTimer('RoomAdvisorTick', 0, 'HEISHA_RoomAdvisorTick($_IPS[\'TARGET\']);');
    }

    private function maintainSchedule()
    {
        if (!(bool) $this->ReadAttributeBoolean('RoomShiftSolarMigrated')) {
            //1.45.0 kannte nur das Haekchen im Formular: sein Wert wird einmal in den Zustand der Schaltvariable uebernommen
            $this->WriteAttributeBoolean('RoomShiftSolarOn', $this->ReadPropertyBoolean('RoomShiftSolarEnabled'));
            $this->WriteAttributeBoolean('RoomShiftSolarMigrated', true);
        }
        $enabled = $this->ReadPropertyBoolean('SchedEnabled');
        if (!$enabled) {
            $this->MaintainVariable('RoomShift_SolarAssist', $this->Translate('Use the solar heat of the shading'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], 278, false);
            $this->WriteAttributeInteger('RoomShiftSolarOffset', 0);
            $this->SetTimerInterval('SchedTick', 0);
            $this->MaintainVariable('Sched_Active', $this->Translate('Time schedule'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], 275, false);
            $this->MaintainVariable('Sched_Status', $this->Translate('Time schedule: status'), VARIABLETYPE_STRING, [], 276, false);
            return;
        }
        $this->maintainDefaultPresentation('Sched_Active', $this->Translate('Time schedule'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], 275);
        $this->EnableAction('Sched_Active');
        $this->maintainDefaultPresentation('Sched_Status', $this->Translate('Time schedule: status'), VARIABLETYPE_STRING, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 276);
        if ($this->ReadPropertyBoolean('RoomShiftEnabled')) {
            $this->maintainDefaultPresentation('RoomShift_Offset', $this->Translate('Room-guided shift offset'), VARIABLETYPE_INTEGER, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'SUFFIX' => ' K'], 277);
            $this->SetValue('RoomShift_Offset', (int) $this->ReadAttributeInteger('RoomShiftOffset'));
        } else {
            //Raumfuehrung aus: der Versatz entfaellt, der Plan gilt wieder unveraendert
            $this->WriteAttributeInteger('RoomShiftOffset', 0);
            $this->WriteAttributeString('RoomShiftRing', '[]');
            $this->WriteAttributeString('RoomShiftRoomRing', '{}');
            $this->WriteAttributeString('RoomShiftRoomResult', '');
            $this->WriteAttributeInteger('RoomShiftLastStep', 0);
            if (@$this->GetIDForIdent('RoomShift_Offset') !== false) {
                $this->MaintainVariable('RoomShift_Offset', $this->Translate('Room-guided shift offset'), VARIABLETYPE_INTEGER, [], 277, false);
            }
        }
        //Schaltvariable der Sonnenwaerme-Nutzung (seit 1.46.0): Zustand = Attribut, die Variable zeigt ihn und nimmt Schaltbefehle an
        $this->maintainDefaultPresentation('RoomShift_SolarAssist', $this->Translate('Use the solar heat of the shading'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], 278);
        $this->EnableAction('RoomShift_SolarAssist');
        $this->SetValue('RoomShift_SolarAssist', $this->roomShiftSolarOn());
        if (!$this->roomShiftSolarOn()) {
            //Sonnenwaerme-Nutzung aus: die Absenkung entfaellt, der Plan gilt wieder unveraendert
            $this->WriteAttributeInteger('RoomShiftSolarOffset', 0);
            $this->WriteAttributeString('RoomShiftSolarReason', '');
        }
        $this->SetTimerInterval('SchedTick', self::SCHED_TICK_MS);
    }

    private function scheduleIsActive(): bool
    {
        $id = @$this->GetIDForIdent('Sched_Active');
        return $id !== false && (bool) GetValue($id);
    }

    /** Gespeicherter Plan, fehlende Kanaele/Felder aufgefuellt. */
    private function schedulePlan(): array
    {
        $stored = json_decode((string) $this->ReadPropertyString('SchedData'), true);
        $plan = HeishaSchedule::emptyPlan();
        foreach (is_array($stored) ? ($stored['channels'] ?? []) : [] as $key => $channel) {
            if (isset($plan['channels'][$key]) && is_array($channel)) {
                [$normalized] = HeishaSchedule::validateChannel((string) $key, $channel);
                if ($normalized !== null) {
                    $plan['channels'][$key] = $normalized + $plan['channels'][$key];
                }
            }
        }
        return $plan;
    }

    // ------------------------------------------------------------------------------------------------
    // Raumfuehrung der Verschiebung (seit 1.43.0)
    // ------------------------------------------------------------------------------------------------
    //Ein langsamer Regler, der die Verschiebung der Heiz-Kanaele des Zeitplans nachfuehrt: Liegt die Raumtemperatur im 24-h-Mittel
    //ueber dem Zielband, wird der Versatz um 1 K gesenkt, liegt sie darunter, um 1 K angehoben. Er schreibt nicht selbst in die Anlage,
    //sondern der Zeitplan (einziger Schreiber der Verschiebung) setzt "geplanter Wert + Versatz" mit seiner Kontrolle und dem
    //Flatter-Schutz um. Hoechstens eine Aenderung je Haltezeit (Standard 24 h), also wenige Schreibvorgaenge am Tag.

    private const ROOMSHIFT_SAMPLE_SECONDS = 600;
    private const ROOMSHIFT_WINDOW_SECONDS = 86400;
    private const ROOMSHIFT_MIN_SPAN_SECONDS = 72000;
    private const ROOMSHIFT_MIN_SAMPLES = 100;
    /** Betriebsarten, in denen geheizt wird: 0 nur Heizen, 2 Auto, 4 Heizen+WW, 6 Auto+WW */
    private const ROOMSHIFT_HEAT_MODES = [0, 2, 4, 6];

    /** Versatz auf den geplanten Wert eines Kanals: nur die Heiz-Kanaele, nur mit eingeschalteter Raumfuehrung. */
    private function roomShiftOffsetFor(string $key): int
    {
        if (!in_array($key, ['z1Heat', 'z2Heat'], true)) {
            return 0;
        }
        $offset = 0;
        if ($this->ReadPropertyBoolean('RoomShiftEnabled')) {
            $offset += (int) $this->ReadAttributeInteger('RoomShiftOffset');
        }
        if ($this->roomShiftSolarOn()) {
            //Absenkung durch die Sonnenwaerme (0 oder negativ), unabhaengig vom langsamen Raumregler
            $offset += (int) $this->ReadAttributeInteger('RoomShiftSolarOffset');
        }
        return $offset;
    }

    /** Wirksamer Sollwert eines Kanals: geplanter Wert plus Versatz der Raumfuehrung, innerhalb der Grenzen des Kanals. */
    private function scheduleEffectiveValue(string $key, array $channel, int $now): int
    {
        $planned = HeishaSchedule::plannedValue($channel, $now);
        $offset = $this->roomShiftOffsetFor($key);
        if ($offset === 0) {
            return $planned;
        }
        $definition = HeishaSchedule::CHANNELS[$key];
        return max((int) $definition['min'], min((int) $definition['max'], $planned + $offset));
    }

    /** Heizt die Anlage gerade? Mit Heizungs-Automatik gilt deren Zustand, sonst die Betriebsart. */
    private function roomShiftHeating(): bool
    {
        if ($this->emsRunValue('Heatpump_State') === false) {
            return false;
        }
        $mode = $this->emsRunValue('Operating_Mode_State');
        if ($mode === null || !in_array((int) $mode, self::ROOMSHIFT_HEAT_MODES, true)) {
            return false;
        }
        if ($this->ReadPropertyBoolean('HeatAutoEnabled') && (string) $this->ReadAttributeString('HeatAutoState') !== '') {
            return (string) $this->ReadAttributeString('HeatAutoState') === 'heating';
        }
        return true;
    }

    /** Mittel der Raumtemperatur der letzten 24 Stunden, null wenn die Beobachtung noch nicht reicht. */
    private function roomShiftMean(array $ring, int $now): ?float
    {
        if (count($ring) < self::ROOMSHIFT_MIN_SAMPLES) {
            return null;
        }
        $span = $ring[count($ring) - 1][0] - $ring[0][0];
        if ($span < self::ROOMSHIFT_MIN_SPAN_SECONDS) {
            return null;
        }
        return array_sum(array_column($ring, 1)) / count($ring);
    }

    private function roomShiftTick(int $now)
    {
        if (!$this->ReadPropertyBoolean('RoomShiftEnabled') || !$this->scheduleIsActive()) {
            return;
        }
        if ($now - (int) $this->ReadAttributeInteger('RoomShiftSampleAt') < self::ROOMSHIFT_SAMPLE_SECONDS) {
            return;
        }
        $this->WriteAttributeInteger('RoomShiftSampleAt', $now);

        $plan = $this->schedulePlan();
        if (!$plan['channels']['z1Heat']['enabled'] && !$plan['channels']['z2Heat']['enabled']) {
            $this->WriteAttributeString('RoomShiftReason', 'No heating channel of the time schedule is enabled');
            return;
        }
        if (!$this->roomShiftHeating()) {
            $this->WriteAttributeString('RoomShiftReason', 'The heating is not running');
            return;
        }
        if ($this->ReadPropertyBoolean('RoomShiftThermostats')) {
            $thermostatRooms = $this->roomShiftThermostatRooms();
            if ($this->roomShiftHasThermostat($thermostatRooms)) {
                $this->roomShiftThermostatTick($thermostatRooms, $now);
                return;
            }
        }
        $rooms = $this->heatAutoRooms();
        if ($rooms['mean'] === null || $rooms['count'] < 1 || ($rooms['mode'] === 'none')) {
            $this->WriteAttributeString('RoomShiftReason', 'No rooms with a valid temperature');
            return;
        }

        //Messreihe: alle 10 Minuten ein Wert, 24 Stunden Fenster; eine Luecke ueber 3 Stunden verwirft die alte Reihe
        $ring = json_decode((string) $this->ReadAttributeString('RoomShiftRing'), true);
        $ring = is_array($ring) ? $ring : [];
        if ($ring !== [] && $now - (int) $ring[count($ring) - 1][0] > 10800) {
            $ring = [];
        }
        $ring[] = [$now, round((float) $rooms['mean'], 2)];
        $ring = array_values(array_filter($ring, fn ($row) => $row[0] > $now - self::ROOMSHIFT_WINDOW_SECONDS));
        $this->WriteAttributeString('RoomShiftRing', json_encode($ring));

        $mean = $this->roomShiftMean($ring, $now);
        if ($mean === null) {
            $this->WriteAttributeString('RoomShiftReason', 'Collecting room temperatures');
            return;
        }
        $hold = max(6, (int) $this->ReadPropertyInteger('RoomShiftHoldHours')) * 3600;
        if ($now - (int) $this->ReadAttributeInteger('RoomShiftChangedAt') < $hold) {
            $this->WriteAttributeString('RoomShiftReason', 'Waiting after the last change');
            return;
        }
        $target = (float) $this->ReadPropertyFloat('RoomShiftTargetC');
        $band = max(0.1, (float) $this->ReadPropertyFloat('RoomShiftBandK'));
        $max = max(1, min(5, (int) $this->ReadPropertyInteger('RoomShiftMaxOffset')));
        $offset = (int) $this->ReadAttributeInteger('RoomShiftOffset');
        $new = $offset;
        if ($mean > $target + $band) {
            $new = max(-$max, $offset - 1);
        } elseif ($mean < $target - $band) {
            $new = min($max, $offset + 1);
        }
        if ($new === $offset) {
            $this->WriteAttributeString('RoomShiftReason', $mean > $target + $band || $mean < $target - $band ? 'The offset limit is reached' : 'The rooms are within the target band');
            return;
        }
        $this->roomShiftApply($offset, $new, $now);
        $this->LogMessage(sprintf('Room-guided shift: offset %+d -> %+d K (24 h room mean %.1f C, target %.1f C +/- %.1f K)', $offset, $new, $mean, $target, $band), KL_MESSAGE);
    }

    /** Neuen Versatz uebernehmen; beide Messreihen beginnen danach neu. */
    private function roomShiftApply(int $offset, int $new, int $now)
    {
        $this->WriteAttributeInteger('RoomShiftOffset', $new);
        $this->WriteAttributeInteger('RoomShiftChangedAt', $now);
        $this->WriteAttributeInteger('RoomShiftLastStep', $new > $offset ? 1 : -1);
        $this->WriteAttributeString('RoomShiftRing', '[]');
        $this->WriteAttributeString('RoomShiftRoomRing', '{}');
        $this->WriteAttributeString('RoomShiftReason', 'Offset changed');
        if (@$this->GetIDForIdent('RoomShift_Offset') !== false) {
            $this->SetValue('RoomShift_Offset', $new);
        }
    }

    /**
     * Raeume der Raumfuehrung nach Thermostaten (dieselben wie beim Raumvorschlag, mit dessen Ziel je Raum, Ausblendung und
     * eigener Thermostat-Zuordnung) mit dem aktuellen Abstand zum eigenen Ziel. Raeume ohne gueltigen Messwert fehlen.
     */
    private function roomShiftThermostatRooms(): array
    {
        $rooms = [];
        foreach ($this->roomAdvisorRooms() as $room) {
            $current = $this->heatAutoRoomValue($room['sensors']);
            if ($current === null) {
                continue;
            }
            $setpoints = [];
            foreach ($room['thermostats'] as $id) {
                $thermostat = $this->roomAdvisorThermostat((int) $id);
                if ($thermostat['setpoint'] !== null && $thermostat['reachable'] !== false) {
                    $setpoints[] = $thermostat['setpoint'];
                }
            }
            $target = HeishaRoomAdvice::guidanceTarget($setpoints, (float) $room['target']);
            $rooms[] = [
                'key'        => (string) $room['key'],
                'label'      => (string) $room['label'],
                'area'       => (float) ($room['area'] ?? 0),
                'deviationK' => round($current - $target, 2),
                'thermostat' => $setpoints !== []
            ];
        }
        return $rooms;
    }

    private function roomShiftHasThermostat(array $rooms): bool
    {
        return array_filter($rooms, fn ($room) => $room['thermostat']) !== [];
    }

    /** Fuehrt die Raumfuehrung gerade nach den Thermostaten? */
    private function roomShiftByThermostats(): bool
    {
        return $this->ReadPropertyBoolean('RoomShiftEnabled') && $this->ReadPropertyBoolean('RoomShiftThermostats')
            && $this->roomShiftHasThermostat($this->roomShiftThermostatRooms());
    }

    private function roomShiftThermostatTick(array $rooms, int $now)
    {
        //ein anderes Ziel oder eine andere Zuordnung macht die alte Reihe wertlos
        $signature = md5((string) json_encode([(float) $this->ReadPropertyFloat('RoomShiftTargetC'), (string) $this->ReadPropertyString('RoomAdvisorRooms'), (string) $this->ReadPropertyString('RoomAdvisorThermostats')]));
        $stored = json_decode((string) $this->ReadAttributeString('RoomShiftRoomRing'), true);
        $ring = is_array($stored) && ($stored['sig'] ?? '') === $signature ? (array) ($stored['rows'] ?? []) : [];
        if ($ring !== [] && $now - (int) $ring[count($ring) - 1][0] > 10800) {
            $ring = [];
        }
        $ring[] = [$now, array_column($rooms, 'deviationK', 'key')];
        $ring = array_values(array_filter($ring, fn ($row) => $row[0] > $now - self::ROOMSHIFT_WINDOW_SECONDS));
        $this->WriteAttributeString('RoomShiftRoomRing', json_encode(['sig' => $signature, 'rows' => $ring]));

        if (count($ring) < self::ROOMSHIFT_MIN_SAMPLES || $ring[count($ring) - 1][0] - $ring[0][0] < self::ROOMSHIFT_MIN_SPAN_SECONDS) {
            $this->WriteAttributeString('RoomShiftReason', 'Collecting room temperatures');
            return;
        }
        //je Raum das 24-h-Mittel der Unterschreitung; ein Raum mit Messwerten in weniger als der halben Reihe zaehlt nicht.
        //Seit 1.49.1 zaehlt Waerme ueber dem Ziel als 0: sonst gliche z. B. die Nacht mit abgesenktem Sollwert einen am Tag zu kalten Raum aus.
        $means = [];
        foreach ($rooms as $room) {
            $values = [];
            foreach ($ring as $row) {
                if (isset($row[1][$room['key']])) {
                    $values[] = min(0.0, (float) $row[1][$room['key']]);
                }
            }
            if (count($values) * 2 >= count($ring)) {
                $means[] = ['deviationK' => round(array_sum($values) / count($values), 2)] + $room;
            }
        }
        $band = max(0.1, (float) $this->ReadPropertyFloat('RoomShiftBandK'));
        $result = HeishaRoomAdvice::guidanceStep($means, $band);
        $this->WriteAttributeString('RoomShiftRoomResult', json_encode(['ts' => $now, 'share' => round($result['share'], 3), 'short' => $result['short']]));

        $hold = max(6, (int) $this->ReadPropertyInteger('RoomShiftHoldHours')) * 3600;
        $since = $now - (int) $this->ReadAttributeInteger('RoomShiftChangedAt');
        if ($since < $hold) {
            $this->WriteAttributeString('RoomShiftReason', 'Waiting after the last change');
            return;
        }
        if ($result['step'] === 0) {
            $this->WriteAttributeString('RoomShiftReason', 'Only a small part of the house is too cold: no change');
            return;
        }
        //gegen taegliches Hin und Her: nach einem Anheben dauert das naechste Senken dreimal so lang
        if ($result['step'] < 0 && (int) $this->ReadAttributeInteger('RoomShiftLastStep') > 0 && $since < 3 * $hold) {
            $this->WriteAttributeString('RoomShiftReason', 'Waiting longer before lowering again after a raise');
            return;
        }
        $max = max(1, min(5, (int) $this->ReadPropertyInteger('RoomShiftMaxOffset')));
        $offset = (int) $this->ReadAttributeInteger('RoomShiftOffset');
        $new = max(-$max, min($max, $offset + $result['step']));
        if ($new === $offset) {
            $this->WriteAttributeString('RoomShiftReason', 'The offset limit is reached');
            return;
        }
        $this->roomShiftApply($offset, $new, $now);
        $this->LogMessage(sprintf('Room-guided shift by thermostats: offset %+d -> %+d K (%.0f %% of the area below its target)', $offset, $new, $result['share'] * 100), KL_MESSAGE);
    }

    /** Zustand der Raumfuehrung fuer GetSchedule(). */
    private function roomShiftInfo(): array
    {
        $enabled = $this->ReadPropertyBoolean('RoomShiftEnabled');
        $ring = json_decode((string) $this->ReadAttributeString('RoomShiftRing'), true);
        $ring = is_array($ring) ? $ring : [];
        $mean = $ring === [] ? null : $this->roomShiftMean($ring, time());
        $reason = (string) $this->ReadAttributeString('RoomShiftReason');
        $byThermostats = $this->roomShiftByThermostats();
        $result = $byThermostats ? json_decode((string) $this->ReadAttributeString('RoomShiftRoomResult'), true) : null;
        return [
            'basis'     => $byThermostats ? 'thermostats' : 'mean',
            'shortShare' => is_array($result) ? (float) $result['share'] : null,
            'shortRooms' => is_array($result) ? (array) $result['short'] : [],
            'enabled'   => $enabled,
            'offset'    => $enabled ? (int) $this->ReadAttributeInteger('RoomShiftOffset') : 0,
            'targetC'   => (float) $this->ReadPropertyFloat('RoomShiftTargetC'),
            'bandK'     => (float) $this->ReadPropertyFloat('RoomShiftBandK'),
            'meanC'     => $mean === null || $byThermostats ? null : round($mean, 1),
            'changedAt' => (int) $this->ReadAttributeInteger('RoomShiftChangedAt'),
            'reason'    => $enabled && $reason !== '' ? $this->Translate($reason) : '',
            'solar'     => $this->roomShiftSolarInfo()
        ];
    }

    /** Statuszeile im Formular. */
    private function roomShiftStatusLine(): string
    {
        if (!$this->ReadPropertyBoolean('RoomShiftEnabled')) {
            return $this->Translate('ℹ️ The room-guided shift is not used. Enable it above.');
        }
        $info = $this->roomShiftInfo();
        if ($info['basis'] === 'thermostats') {
            $rooms = $this->roomShiftThermostatRooms();
            $line = sprintf($this->Translate('🏠 Room-guided shift by thermostats: offset %+d K, at most %s °C. %d rooms, %d with a thermostat.'), $info['offset'], $this->heatAutoNumber($info['targetC']), count($rooms), count(array_filter($rooms, fn ($r) => $r['thermostat'])));
            if ($info['shortShare'] !== null) {
                $line .= ' ' . ($info['shortRooms'] === []
                    ? $this->Translate('All rooms reach their own target.')
                    : sprintf($this->Translate('Below their own target: %s (%d %% of the area).'), implode(', ', $info['shortRooms']), (int) round($info['shortShare'] * 100)));
            }
        } else {
            $line = sprintf($this->Translate('🏠 Room-guided shift: offset %+d K, target %s °C.'), $info['offset'], $this->heatAutoNumber($info['targetC']));
            if ($info['meanC'] !== null) {
                $line .= ' ' . sprintf($this->Translate('24 h room mean %s °C.'), $this->heatAutoNumber($info['meanC']));
            }
            if ($this->ReadPropertyBoolean('RoomShiftThermostats')) {
                $line .= ' ' . $this->Translate('⚠️ No thermostat found in the rooms, so the room mean applies. Assign the thermostats in Raumstruktur or in the panel "Room advice".');
            }
        }
        if ($info['reason'] !== '') {
            $line .= ' ' . $info['reason'] . '.';
        }
        return $line;
    }

    // ------------------------------------------------------------------------------------------------
    // Heizkurven-Vorschlag (seit 1.47.0)
    // ------------------------------------------------------------------------------------------------
    //Stufe 1 des Heizkurven-Reglers: Das Modul vergleicht das 24-h-Mittel der Raumtemperatur (dieselben Raeume wie die Heizungs-Automatik,
    //Median) mit der Ziel-Raumtemperatur der Raumfuehrung und schlaegt vor, wie die Heizkurve von Zone 1 geaendert werden koennte -
    //nur als Anzeige. Es schreibt NIE in die Anlage (die Schreibgrenze des Speichers der Waermepumpe ist unbekannt, HeishaMon-README
    //"EEPROM warning"). Die Korrektur wird nach der mittleren Aussentemperatur des Tages auf die beiden Kurvenpunkte verteilt.

    private const CURVEADVICE_SAMPLE_SECONDS = 600;
    private const CURVEADVICE_WINDOW_SECONDS = 86400;
    private const CURVEADVICE_MIN_SPAN_SECONDS = 72000;
    private const CURVEADVICE_MIN_SAMPLES = 100;
    /** Grobe Schaetzung: so viele Kelvin Vorlauf braucht ein Kelvin Raumtemperatur (aus den Archivdaten, nicht belastbar) */
    private const CURVEADVICE_FLOW_PER_ROOM_K = 2.5;
    private const CURVEADVICE_MAX_STEP_K = 4;
    private const CURVEADVICE_FLOW_MIN_C = 20;
    private const CURVEADVICE_FLOW_MAX_C = 55;

    private function maintainCurveAdvisor()
    {
        if ($this->ReadPropertyBoolean('CurveAdvisorEnabled')) {
            $this->maintainDefaultPresentation('CurveAdvice', $this->Translate('Heating curve advice'), VARIABLETYPE_STRING, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 279);
            if ((string) GetValue($this->GetIDForIdent('CurveAdvice')) === '') {
                //bis zum ersten Messtakt nicht leer lassen
                $this->SetValue('CurveAdvice', $this->curveAdvisorStatusLine());
            }
            $this->SetTimerInterval('CurveAdvisorTick', self::CURVEADVICE_SAMPLE_SECONDS * 1000);
        } else {
            $this->SetTimerInterval('CurveAdvisorTick', 0);
            $this->WriteAttributeString('CurveAdvisorRing', '[]');
            $this->WriteAttributeString('CurveAdvisorResult', '');
            $this->WriteAttributeString('CurveAdvisorSignature', '');
            if (@$this->GetIDForIdent('CurveAdvice') !== false) {
                $this->MaintainVariable('CurveAdvice', $this->Translate('Heating curve advice'), VARIABLETYPE_STRING, [], 279, false);
            }
        }
    }

    /** Alle 10 Minuten ein Messwert (Raum-Mittel, Aussentemperatur) waehrend des Heizbetriebs, danach neu rechnen. */
    public function CurveAdvisorTick()
    {
        if (!$this->ReadPropertyBoolean('CurveAdvisorEnabled')) {
            return;
        }
        $now = time();
        if ($now - (int) $this->ReadAttributeInteger('CurveAdvisorSampleAt') < self::CURVEADVICE_SAMPLE_SECONDS - 5) {
            return;
        }
        $this->WriteAttributeInteger('CurveAdvisorSampleAt', $now);
        $result = $this->curveAdvisorSample($now);
        $this->WriteAttributeString('CurveAdvisorResult', json_encode($result));
        if (@$this->GetIDForIdent('CurveAdvice') !== false) {
            $text = $this->curveAdvisorText($result);
            if (GetValue($this->GetIDForIdent('CurveAdvice')) !== $text) {
                $this->SetValue('CurveAdvice', $text);
            }
        }
    }

    private function curveAdvisorSample(int $now): array
    {
        $base = ['ts' => $now, 'ready' => false, 'reason' => ''];
        //Mit Raumfuehrung nach Thermostaten widerspraeche ein Vorschlag aus dem Raummittel der Fuehrung: er ruht
        if ($this->roomShiftByThermostats()) {
            $this->WriteAttributeString('CurveAdvisorRing', '[]');
            return ['reason' => 'The curve advice rests while the room guidance follows the thermostats'] + $base;
        }
        $ring = json_decode((string) $this->ReadAttributeString('CurveAdvisorRing'), true);
        $ring = is_array($ring) ? $ring : [];
        $outsideID = $this->idForIdent('Outside_Temp');
        $curve = $this->readCurve('Z1', 'Heat');
        $heatingMode = $this->idForIdent('Heating_Mode');
        if ($curve === null || ($heatingMode !== 0 && (int) GetValue($heatingMode) !== 0)) {
            return ['reason' => 'The heating curve of zone 1 is not available (direct mode or not reported)'] + $base;
        }
        //Aendert sich die Fuehrung der Raeume (Versatz der Raumfuehrung, Zeitplan, Kurve), sagt die alte Messreihe nichts mehr ueber den neuen
        //Zustand: sie beginnt neu (sonst zaehlt der Vorschlag eine schon umgesetzte Aenderung doppelt)
        $signature = $this->curveAdvisorSignature($curve);
        if ($signature !== (string) $this->ReadAttributeString('CurveAdvisorSignature')) {
            $ring = [];
            $this->WriteAttributeString('CurveAdvisorSignature', $signature);
        }
        //Messreihe nur fuehren, wenn geheizt wird; eine Luecke ueber 3 Stunden verwirft die alte Reihe
        $rooms = $this->heatAutoRooms();
        //Zeiten mit Sonnenabsenkung zaehlen nicht (die Raeume sind dann absichtlich anders gefuehrt)
        $sampleOk = $this->roomShiftHeating() && $rooms['mean'] !== null && $rooms['count'] > 0 && $outsideID !== 0
            && (int) $this->ReadAttributeInteger('RoomShiftSolarOffset') === 0;
        if ($ring !== [] && $now - (int) $ring[count($ring) - 1][0] > 10800 + self::CURVEADVICE_SAMPLE_SECONDS) {
            $ring = [];
        }
        if ($sampleOk) {
            $ring[] = [$now, round((float) $rooms['mean'], 2), round((float) GetValue($outsideID), 1)];
        }
        $ring = array_values(array_filter($ring, fn ($row) => $row[0] > $now - self::CURVEADVICE_WINDOW_SECONDS));
        $this->WriteAttributeString('CurveAdvisorRing', json_encode($ring));
        if (!$this->roomShiftHeating()) {
            $base['reason'] = 'The heating is not running';
        } elseif ($rooms['mean'] === null || $rooms['count'] < 1) {
            $base['reason'] = 'No rooms with a valid temperature';
        }
        $span = $ring === [] ? 0 : $ring[count($ring) - 1][0] - $ring[0][0];
        if (count($ring) < self::CURVEADVICE_MIN_SAMPLES || $span < self::CURVEADVICE_MIN_SPAN_SECONDS) {
            return ['reason' => $base['reason'] !== '' ? $base['reason'] : 'Collecting room and outside temperatures', 'samples' => count($ring)] + $base;
        }
        return $this->curveAdvisorCompute($ring, $curve, $now);
    }

    /** Fingerabdruck dessen, was die Vorlauftemperatur fuehrt: Kurve, Zeitplan des Kanals Zone 1 Heizen, Versatz der Raumfuehrung. */
    private function curveAdvisorSignature(array $curve): string
    {
        $plan = $this->schedulePlan();
        $parts = [
            $curve,
            $this->ReadPropertyBoolean('SchedEnabled') && $this->scheduleIsActive() ? $plan['channels']['z1Heat'] : null,
            $this->ReadPropertyBoolean('RoomShiftEnabled') ? (int) $this->ReadAttributeInteger('RoomShiftOffset') : 0
        ];
        return md5((string) json_encode($parts));
    }

    /** Rechnet aus Messreihe und Kurve den Vorschlag (rein rechnerisch, ohne Zugriff auf die Anlage). */
    private function curveAdvisorCompute(array $ring, array $curve, int $now): array
    {
        $roomMean = array_sum(array_column($ring, 1)) / count($ring);
        $outsideMean = array_sum(array_column($ring, 2)) / count($ring);
        $target = (float) $this->ReadPropertyFloat('RoomShiftTargetC');
        $band = max(0.1, (float) $this->ReadPropertyFloat('RoomShiftBandK'));
        $error = $target - $roomMean;
        $result = [
            'ts'          => $now, 'ready' => true, 'samples' => count($ring), 'roomMeanC' => round($roomMean, 1), 'targetC' => $target, 'bandK' => $band,
            'errorK'      => round($error, 1), 'outsideMeanC' => round($outsideMean, 1), 'deltaK' => 0, 'curve' => $curve, 'suggested' => $curve, 'shiftK' => 0,
            'reason'      => ''
        ];
        if (abs($error) <= $band) {
            $result['reason'] = 'The curve fits the rooms';
            return $result;
        }
        $delta = (int) round($error * self::CURVEADVICE_FLOW_PER_ROOM_K);
        $delta = max(-self::CURVEADVICE_MAX_STEP_K, min(self::CURVEADVICE_MAX_STEP_K, $delta === 0 ? ($error > 0 ? 1 : -1) : $delta));
        //Gewicht des kalten Kurvenpunkts nach der mittleren Aussentemperatur (0 = mild, 1 = kalt), Verteilung mit kleinster Aenderung
        $span = max(1, $curve['outsideHighC'] - $curve['outsideLowC']);
        $w = max(0.0, min(1.0, ($curve['outsideHighC'] - $outsideMean) / $span));
        $norm = $w * $w + (1 - $w) * (1 - $w);
        $dCold = (int) round($delta * $w / $norm);
        $dMild = (int) round($delta * (1 - $w) / $norm);
        $cold = max(self::CURVEADVICE_FLOW_MIN_C, min(self::CURVEADVICE_FLOW_MAX_C, $curve['targetHighC'] + $dCold));
        $mild = max(self::CURVEADVICE_FLOW_MIN_C, min(self::CURVEADVICE_FLOW_MAX_C, $curve['targetLowC'] + $dMild));
        $mild = min($mild, $cold);
        $result['suggested'] = ['targetHighC' => $cold, 'targetLowC' => $mild, 'outsideHighC' => $curve['outsideHighC'], 'outsideLowC' => $curve['outsideLowC']];
        $result['deltaK'] = $delta;
        $result['shiftK'] = max(-5, min(5, $delta));
        $result['reason'] = $delta > 0 ? 'Raise the heating curve' : 'Lower the heating curve';
        return $result;
    }

    private function curveAdvisorText(array $result): string
    {
        if (!($result['ready'] ?? false)) {
            return $this->Translate((string) ($result['reason'] ?? '')) . (isset($result['samples']) ? ' (' . (int) $result['samples'] . ')' : '');
        }
        if ((int) $result['deltaK'] === 0) {
            return $this->Translate('The curve fits the rooms');
        }
        $c = $result['curve'];
        $n = $result['suggested'];
        if ((int) $result['deltaK'] > 0) {
            $format = '💡 Curve advice: the rooms are %1$s K too cold (24 h mean %2$s °C, target %3$s °C, outside %4$s °C). Raise the heating curve: cold point (at %5$d °C outside) %6$d → %7$d °C, mild point (at %8$d °C outside) %9$d → %10$d °C - or raise "Normal" in the schedule by %11$d K. This is only a suggestion, nothing is written.';
        } else {
            $format = '💡 Curve advice: the rooms are %1$s K too warm (24 h mean %2$s °C, target %3$s °C, outside %4$s °C). Lower the heating curve: cold point (at %5$d °C outside) %6$d → %7$d °C, mild point (at %8$d °C outside) %9$d → %10$d °C - or lower "Normal" in the schedule by %11$d K. This is only a suggestion, nothing is written.';
        }
        return sprintf($this->Translate($format), $this->heatAutoNumber(abs((float) $result['errorK'])), $this->heatAutoNumber($result['roomMeanC']), $this->heatAutoNumber($result['targetC']), $this->heatAutoNumber($result['outsideMeanC']),
            $c['outsideLowC'], $c['targetHighC'], $n['targetHighC'], $c['outsideHighC'], $c['targetLowC'], $n['targetLowC'], abs((int) $result['shiftK']));
    }

    private function curveAdvisorStatusLine(): string
    {
        if (!$this->ReadPropertyBoolean('CurveAdvisorEnabled')) {
            return $this->Translate('ℹ️ The heating curve advice is not used. Enable it above.');
        }
        $result = json_decode((string) $this->ReadAttributeString('CurveAdvisorResult'), true);
        if (!is_array($result)) {
            return $this->Translate('Collecting room and outside temperatures');
        }
        return $this->curveAdvisorText($result);
    }

    /**
     * Heizkurven-Vorschlag (rein lesend, schreibt nie in die Anlage): enabled, ready, roomMeanC, targetC, errorK, outsideMeanC, deltaK
     * (+ = Kurve anheben), curve (jetzt), suggested (Vorschlag), shiftK (gleichwertige Aenderung der Verschiebung "Normal"), reason.
     */
    public function GetCurveAdvice()
    {
        $enabled = $this->ReadPropertyBoolean('CurveAdvisorEnabled');
        $result = json_decode((string) $this->ReadAttributeString('CurveAdvisorResult'), true);
        $result = is_array($result) ? $result : ['ready' => false, 'reason' => 'Collecting room and outside temperatures'];
        $result['contractVersion'] = '1.0';
        $result['enabled'] = $enabled;
        $result['reason'] = $this->Translate((string) ($result['reason'] ?? ''));
        return $result;
    }

    // ------------------------------------------------------------------------------------------------
    // Raumvorschlag (seit 1.48.0)
    // ------------------------------------------------------------------------------------------------
    //Je Raum der Raumstruktur: 24-h-Mittel der Raumtemperatur gegen das Ziel, dazu die Thermostate des Raums (Sollwert, erreichbar,
    //Batterie). Ergebnis ist reiner Text und GetRoomAdvice() - weder Thermostate noch Waermepumpe werden beschrieben.

    private function maintainRoomAdvisor()
    {
        //Raumliste nach jeder Aenderung neu suchen (z. B. neu zugeordnete Thermostate)
        $this->WriteAttributeString('HeatAutoRoomCache', '{}');
        if ($this->ReadPropertyBoolean('RoomAdvisorEnabled')) {
            $this->maintainDefaultPresentation('RoomAdvice', $this->Translate('Room advice'), VARIABLETYPE_STRING, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION], 280);
            if ((string) GetValue($this->GetIDForIdent('RoomAdvice')) === '') {
                $this->SetValue('RoomAdvice', $this->roomAdvisorStatusText());
            }
            $this->SetTimerInterval('RoomAdvisorTick', self::CURVEADVICE_SAMPLE_SECONDS * 1000);
        } else {
            $this->SetTimerInterval('RoomAdvisorTick', 0);
            $this->WriteAttributeString('RoomAdvisorRing', '{}');
            $this->WriteAttributeString('RoomAdvisorResult', '');
            if (@$this->GetIDForIdent('RoomAdvice') !== false) {
                $this->MaintainVariable('RoomAdvice', $this->Translate('Room advice'), VARIABLETYPE_STRING, [], 280, false);
            }
        }
    }

    private function roomAdvisorList(string $property): array
    {
        $list = json_decode((string) $this->ReadPropertyString($property), true);
        return is_array($list) ? $list : [];
    }

    /** Raeume mit Ziel, Ausblendung und gegebenenfalls eigener Thermostat-Auswahl aus dem Formular. */
    private function roomAdvisorRooms(): array
    {
        $settings = [];
        foreach ($this->roomAdvisorList('RoomAdvisorRooms') as $row) {
            $settings[(string) ($row['Room'] ?? '')] = $row;
        }
        $own = [];
        foreach ($this->roomAdvisorList('RoomAdvisorThermostats') as $row) {
            $variableID = (int) ($row['Variable'] ?? 0);
            if ($variableID > 0 && @IPS_VariableExists($variableID)) {
                $own[(string) ($row['Room'] ?? '')][] = $variableID;
            }
        }
        $general = (float) $this->ReadPropertyFloat('RoomShiftTargetC');
        $rooms = [];
        foreach ($this->heatAutoStructureRooms() as $room) {
            $row = $settings[$room['key']] ?? [];
            if (!empty($row['Ignore'])) {
                continue;
            }
            $target = (float) ($row['Target'] ?? 0);
            $room['target'] = $target > 0 ? $target : $general;
            if (isset($own[$room['key']])) {
                $room['thermostats'] = array_values(array_unique($own[$room['key']]));
            }
            $rooms[] = $room;
        }
        return $rooms;
    }

    /** @return array{instanceID: int, setpointID: int, name: string, setpoint: ?float, reachable: ?bool, batteryLow: ?bool} */
    private function roomAdvisorThermostat(int $setpointID): array
    {
        $instanceID = (int) @IPS_GetParent($setpointID);
        $values = [];
        foreach (@IPS_GetChildrenIDs($instanceID) ?: [] as $childID) {
            $object = @IPS_GetObject($childID);
            if (is_array($object) && (int) ($object['ObjectType'] ?? -1) === 2 && (string) ($object['ObjectIdent'] ?? '') !== '') {
                $values[(string) $object['ObjectIdent']] = GetValue($childID);
            }
        }
        $health = HeishaRoomAdvice::thermostatHealth($values);
        if ($health['reachable'] === null && $instanceID > 0) {
            $info = @IPS_GetInstance($instanceID);
            if (is_array($info) && isset($info['InstanceStatus']) && (int) $info['InstanceStatus'] >= 200) {
                $health['reachable'] = false;
            }
        }
        $raw = @IPS_VariableExists($setpointID) ? GetValue($setpointID) : null;
        $name = $instanceID > 0 ? (string) @IPS_GetName($instanceID) : (string) @IPS_GetName($setpointID);
        return ['instanceID' => $instanceID, 'setpointID' => $setpointID, 'name' => $name, 'setpoint' => is_numeric($raw) ? (float) $raw : null] + $health;
    }

    /** Alle 10 Minuten je Raum ein Messwert (waehrend des Heizbetriebs), dann den Vorschlag neu bilden. */
    public function RoomAdvisorTick()
    {
        if (!$this->ReadPropertyBoolean('RoomAdvisorEnabled')) {
            return;
        }
        $now = time();
        if ($now - (int) $this->ReadAttributeInteger('RoomAdvisorSampleAt') < self::CURVEADVICE_SAMPLE_SECONDS - 5) {
            return;
        }
        $this->WriteAttributeInteger('RoomAdvisorSampleAt', $now);
        $result = $this->roomAdvisorEvaluate($now);
        $this->WriteAttributeString('RoomAdvisorResult', json_encode($result, JSON_PRESERVE_ZERO_FRACTION));
        if (@$this->GetIDForIdent('RoomAdvice') !== false) {
            $text = $this->roomAdvisorText($result);
            if (GetValue($this->GetIDForIdent('RoomAdvice')) !== $text) {
                $this->SetValue('RoomAdvice', $text);
            }
        }
    }

    private function roomAdvisorEvaluate(int $now): array
    {
        $rings = json_decode((string) $this->ReadAttributeString('RoomAdvisorRing'), true);
        $rings = is_array($rings) ? $rings : [];
        $band = max(0.1, (float) $this->ReadPropertyFloat('RoomShiftBandK'));
        $heating = $this->roomShiftHeating();
        $newRings = [];
        $rooms = [];
        foreach ($this->roomAdvisorRooms() as $room) {
            $thermostats = array_map(fn ($id) => $this->roomAdvisorThermostat((int) $id), $room['thermostats']);
            $current = $this->heatAutoRoomValue($room['sensors']);
            $entry = $rings[$room['key']] ?? [];
            //ein neues Ziel oder andere Fuehler machen die alte Reihe wertlos
            $signature = md5((string) json_encode([$room['target'], $room['sensors']]));
            $ring = ($entry['sig'] ?? '') === $signature ? (array) ($entry['rows'] ?? []) : [];
            if ($ring !== [] && $now - (int) $ring[count($ring) - 1][0] > 10800 + self::CURVEADVICE_SAMPLE_SECONDS) {
                $ring = [];
            }
            if ($heating && $current !== null) {
                $setpoints = [];
                foreach ($thermostats as $t) {
                    if ($t['setpoint'] !== null && $t['reachable'] !== false) {
                        $setpoints[] = $t['setpoint'];
                    }
                }
                $ring[] = [$now, round($current, 2), $setpoints === [] ? null : max($setpoints)];
            }
            $ring = array_values(array_filter($ring, fn ($row) => $row[0] > $now - self::CURVEADVICE_WINDOW_SECONDS));
            $newRings[$room['key']] = ['sig' => $signature, 'rows' => $ring];
            $span = $ring === [] ? 0 : $ring[count($ring) - 1][0] - $ring[0][0];
            $ready = count($ring) >= self::CURVEADVICE_MIN_SAMPLES && $span >= self::CURVEADVICE_MIN_SPAN_SECONDS;
            $mean = $ready ? array_sum(array_column($ring, 1)) / count($ring) : null;
            $day = array_filter(array_column($ring, 2), fn ($v) => $v !== null);
            $advice = HeishaRoomAdvice::advise($mean ?? (float) $room['target'], (float) $room['target'], $band, $thermostats, $day === [] ? null : (float) max($day));
            if (!$ready) {
                $advice['state'] = $current === null ? 'noData' : 'collecting';
                $advice['action'] = 'none';
                $advice['setpointC'] = null;
            }
            $rooms[] = [
                'key'         => $room['key'],
                'label'       => $room['label'],
                'ready'       => $ready,
                'currentC'    => $current === null ? null : round($current, 1),
                'meanC'       => $mean === null ? null : round($mean, 1),
                'targetC'     => (float) $room['target'],
                'daySetpointC' => $day === [] ? null : (float) max($day),
                'state'       => $advice['state'],
                'action'      => $advice['action'],
                'setpointC'   => $advice['setpointC'],
                'offline'     => $advice['offline'],
                'batteryLow'  => $advice['battery'],
                'spread'      => $advice['spread'],
                'thermostats' => $thermostats
            ];
        }
        $this->WriteAttributeString('RoomAdvisorRing', json_encode((object) $newRings));
        $cold = count(array_filter($rooms, fn ($r) => $r['action'] === 'checkHeat'));
        return ['ts' => $now, 'bandK' => $band, 'curveHint' => $cold >= 2, 'rooms' => $rooms];
    }

    /** Eine Zeile je Raum, an dem etwas zu tun ist; passende und noch messende Raeume zusammengefasst. */
    private function roomAdvisorText(array $result): string
    {
        $rooms = (array) ($result['rooms'] ?? []);
        if ($rooms === []) {
            return $this->Translate('No heated rooms found. The room advice needs the module Raumstruktur with temperature sensors.');
        }
        $lines = [];
        $fine = [];
        $collecting = [];
        foreach ($rooms as $room) {
            $parts = [];
            $day = $room['daySetpointC'] === null ? '-' : $this->heatAutoNumber($room['daySetpointC']);
            switch ($room['action']) {
                case 'raiseSetpoint':
                    $parts[] = sprintf($this->Translate('too cold: set the thermostats to %s °C (highest setpoint of the last day %s °C)'), $this->heatAutoNumber($room['setpointC']), $day);
                    break;
                case 'lowerSetpoint':
                    $parts[] = sprintf($this->Translate('too warm: set the thermostats back to %s °C (highest setpoint of the last day %s °C)'), $this->heatAutoNumber($room['setpointC']), $day);
                    break;
                case 'checkHeat':
                    $parts[] = sprintf($this->Translate('too cold although the thermostats ask for %s °C: check radiator and valve'), $day);
                    break;
                case 'checkValve':
                    $parts[] = sprintf($this->Translate('too warm although the thermostats ask for only %s °C: another heat source or a valve that does not close'), $day);
                    break;
                default:
                    if ($room['state'] === 'cold') {
                        $parts[] = $this->Translate('too cold, no thermostat assigned');
                    } elseif ($room['state'] === 'warm') {
                        $parts[] = $this->Translate('too warm, no thermostat assigned');
                    }
            }
            if ($room['offline'] !== []) {
                $parts[] = sprintf($this->Translate('not reachable: %s'), implode(', ', $room['offline']));
            }
            if ($room['batteryLow'] !== []) {
                $parts[] = sprintf($this->Translate('battery low: %s'), implode(', ', $room['batteryLow']));
            }
            if ($room['spread']) {
                $set = [];
                foreach ($room['thermostats'] as $t) {
                    if ($t['setpoint'] !== null && $t['reachable'] !== false) {
                        $set[] = $t['name'] . ' ' . $this->heatAutoNumber($t['setpoint']);
                    }
                }
                $parts[] = sprintf($this->Translate('thermostats are set differently: %s'), implode(', ', $set));
            }
            if ($parts !== []) {
                $values = $room['meanC'] === null ? '' : ' (' . sprintf($this->Translate('24 h mean %s °C, target %s °C'), $this->heatAutoNumber($room['meanC']), $this->heatAutoNumber($room['targetC'])) . ')';
                $lines[] = $room['label'] . $values . ': ' . implode('; ', $parts) . '.';
            }
            if ($room['state'] === 'ok') {
                $fine[] = $room['label'];
            } elseif ($room['state'] === 'collecting') {
                $collecting[] = $room['label'];
            } elseif ($room['state'] === 'noData') {
                $lines[] = $room['label'] . ': ' . $this->Translate('no current temperature') . '.';
            }
        }
        if (!empty($result['curveHint'])) {
            $lines[] = $this->Translate('Several rooms stay too cold although the thermostats are open: that points to the heating curve (see the heating curve advice).');
        }
        if ($fine !== []) {
            $lines[] = sprintf($this->Translate('Fine: %s.'), implode(', ', $fine));
        }
        if ($collecting !== []) {
            $lines[] = sprintf($this->Translate('Collecting data: %s.'), implode(', ', $collecting));
        }
        return implode("\n", $lines);
    }

    private function roomAdvisorStatusText(): string
    {
        $result = json_decode((string) $this->ReadAttributeString('RoomAdvisorResult'), true);
        return is_array($result) ? $this->roomAdvisorText($result) : $this->Translate('Collecting room temperatures');
    }

    /** Raumliste, Thermostat-Auswahl und Vorschlag im Formular. */
    private function patchRoomAdvisorForm(array &$elements)
    {
        $stored = [];
        foreach ($this->roomAdvisorList('RoomAdvisorRooms') as $row) {
            $stored[(string) ($row['Room'] ?? '')] = $row;
        }
        $values = [];
        $options = [];
        foreach ($this->heatAutoStructureRooms() as $room) {
            $row = $stored[$room['key']] ?? [];
            $names = [];
            foreach ($room['thermostats'] as $setpointID) {
                $names[] = $this->roomAdvisorThermostat((int) $setpointID)['name'];
            }
            $values[] = [
                'Room'    => $room['key'],
                'Name'    => $room['label'],
                'Sensors' => count($room['sensors']),
                'Found'   => $names === [] ? '-' : implode(', ', $names),
                'Target'  => (float) ($row['Target'] ?? 0),
                'Ignore'  => (bool) ($row['Ignore'] ?? false)
            ];
            $options[] = ['caption' => $room['label'], 'value' => $room['key']];
        }
        $this->patchFormElement($elements, 'RoomAdvisorRooms', function (&$element) use ($values) {
            $element['values'] = $values;
            $element['rowCount'] = max(3, min(14, count($values)));
        });
        $this->patchFormElement($elements, 'RoomAdvisorThermostats', function (&$element) use ($options) {
            foreach ($element['columns'] as &$column) {
                if ($column['name'] === 'Room') {
                    $column['edit']['options'] = $options === [] ? [['caption' => '-', 'value' => '']] : $options;
                }
            }
            unset($column);
        });
        $line = $this->ReadPropertyBoolean('RoomAdvisorEnabled') ? $this->roomAdvisorStatusText() : $this->Translate('ℹ️ The room advice is not used. Enable it above.');
        $this->patchFormElement($elements, 'RoomAdvisorStatus', function (&$element) use ($line) {
            $element['caption'] = $line;
        });
    }

    /**
     * Raumvorschlag (rein lesend): enabled, ts, curveHint, rooms[] (key, label, ready, currentC, meanC, targetC, daySetpointC,
     * state ok|cold|warm|collecting|noData, action none|raiseSetpoint|lowerSetpoint|checkHeat|checkValve, setpointC, offline[],
     * batteryLow[], spread, thermostats[] (instanceID, setpointID, name, setpoint, reachable, batteryLow)), text.
     */
    public function GetRoomAdvice()
    {
        $result = json_decode((string) $this->ReadAttributeString('RoomAdvisorResult'), true);
        $result = is_array($result) ? $result : ['ts' => 0, 'curveHint' => false, 'rooms' => []];
        return ['contractType' => 'roomAdvice', 'contractVersion' => '1.0', 'enabled' => $this->ReadPropertyBoolean('RoomAdvisorEnabled')] + $result
            + ['text' => $this->roomAdvisorStatusText()];
    }

    // ------------------------------------------------------------------------------------------------
    // Sonnenwaerme der Verschattung als Eingangsgroesse der Raumfuehrung (seit 1.45.0)
    // ------------------------------------------------------------------------------------------------
    //Liest den Vertrag "shading" 1.1 (VSCH_GetState, rein lesend, optional) und senkt die Verschiebung der Heiz-Kanaele um 1-2 K ab,
    //solange die Sonne kraeftig ins Haus heizt. Auch dieser Versatz laeuft ueber den Zeitplan (einziger Schreiber der Verschiebung)
    //mit Kontrolle und Flatter-Schutz. Bei jeder Unklarheit (kein Vertrag, veraltet, kein Heizbetrieb) gilt der Plan unveraendert.
    //Traege Heizung (Fussboden): Erwartung der naechsten Stunden (nur mit Wolkenprognose); schnelle Heizung (Heizkoerper): Momentwert.

    private const SHADING_MODULE_GUID = '{DAD1C0DF-D8EA-4839-8CAC-84C36A944F2D}';
    private const SOLAR_MAX_AGE_SECONDS = 1800;
    private const SOLAR_MIN_HOLD_SECONDS = 1800;
    private const SOLAR_OFF_FACTOR = 0.6;

    /** Ist die Sonnenwaerme-Nutzung eingeschaltet? (Zustand der Schaltvariable RoomShift_SolarAssist, seit 1.46.0 ein Attribut) */
    private function roomShiftSolarOn(): bool
    {
        return (bool) $this->ReadAttributeBoolean('RoomShiftSolarOn');
    }

    /**
     * Schnittstelle fuer die Verschattung (und andere Module): Ist die Sonnenwaerme-Nutzung verfuegbar, an, und welche Traegheit gilt?
     * Rein lesend. Geschaltet wird ueber die Variable "RoomShift_SolarAssist" (RequestAction), nie ueber eine Eigenschaft dieser Instanz.
     * 'available' ist wahr, wenn der Zeitplan eingeschaltet ist (ohne ihn gibt es keine Verschiebung, die man absenken koennte).
     * 'inertia': 'auto' (folgt dem Feld heating der Verschattung), 'short' (aktueller Wert) oder 'long' (Erwartung der naechsten Stunden).
     */
    public function GetSolarAssist()
    {
        $available = (bool) $this->ReadPropertyBoolean('SchedEnabled');
        $inertia = (int) $this->ReadPropertyInteger('RoomShiftSolarInertia');
        $info = $this->roomShiftSolarInfo();
        $variableID = @$this->GetIDForIdent('RoomShift_SolarAssist');
        return [
            'contractVersion' => '1.0',
            'available'       => $available,
            'enabled'         => $available && $this->roomShiftSolarOn(),
            'active'          => $info['offset'] !== 0,
            'offsetK'         => $info['offset'],
            'inertia'         => $inertia === 1 ? 'short' : ($inertia === 2 ? 'long' : 'auto'),
            'thresholdW'      => $info['thresholdW'],
            'switchIdent'     => 'RoomShift_SolarAssist',
            'switchID'        => $variableID === false ? 0 : (int) $variableID,
            'reason'          => $info['reason']
        ];
    }

    /** Liest den Zustand der Verschattung; null mit Grund, wenn nichts Brauchbares vorliegt. */
    private function roomShiftSolarRead(int $now): array
    {
        if (!function_exists('VSCH_GetState') || !function_exists('IPS_GetInstanceListByModuleID')) {
            return ['ok' => false, 'reason' => 'The shading module is not installed'];
        }
        try {
            $instanceID = (int) $this->ReadPropertyInteger('RoomShiftSolarInstance');
            if ($instanceID <= 0 || !@IPS_InstanceExists($instanceID)) {
                $list = @IPS_GetInstanceListByModuleID(self::SHADING_MODULE_GUID);
                $instanceID = is_array($list) && $list !== [] ? (int) $list[0] : 0;
            }
            if ($instanceID <= 0) {
                return ['ok' => false, 'reason' => 'No shading instance found'];
            }
            $raw = @VSCH_GetState($instanceID);
            $data = is_string($raw) ? json_decode($raw, true) : null;
        } catch (\Throwable $e) {
            $this->SendDebug('Sonnenwaerme', $e->getMessage(), 0);
            return ['ok' => false, 'reason' => 'The shading does not answer'];
        }
        if (!is_array($data)) {
            return ['ok' => false, 'reason' => 'The shading does not answer'];
        }
        if (($data['contractType'] ?? '') !== 'shading' || version_compare((string) ($data['contractVersion'] ?? '0'), '1.1', '<')) {
            return ['ok' => false, 'reason' => 'The shading is too old (contract shading 1.1 needed)'];
        }
        $ts = (int) ($data['ts'] ?? 0);
        if ($ts <= 0 || $now - $ts > self::SOLAR_MAX_AGE_SECONDS || $ts - $now > 300) {
            return ['ok' => false, 'reason' => 'The values of the shading are outdated'];
        }
        if (($data['mode'] ?? '') !== 'heat') {
            return ['ok' => false, 'reason' => 'The shading is not in heating mode'];
        }
        $inertia = (int) $this->ReadPropertyInteger('RoomShiftSolarInertia');
        if ($inertia !== 1 && $inertia !== 2) {
            //automatisch nach der Einstellung "Heizung in den Raeumen" der Verschattung
            $inertia = in_array((string) ($data['heating'] ?? 'unknown'), ['floor', 'mixed'], true) ? 2 : 1;
        }
        if ($inertia === 1) {
            //null (kein Einstrahlungssensor) gilt wie "keine Sonne"
            $power = is_numeric($data['gainNowW'] ?? null) ? max(0.0, (float) $data['gainNowW']) : 0.0;
            return ['ok' => true, 'power' => $power, 'inertia' => 1, 'basis' => (string) ($data['basis'] ?? '')];
        }
        if (($data['basis'] ?? '') !== 'forecast') {
            return ['ok' => false, 'reason' => 'The expectation of the shading has no cloud forecast (clear sky only)'];
        }
        $hours = max(1, min(6, (int) $this->ReadPropertyInteger('RoomShiftSolarLeadHours')));
        $series = $data['gainNextHoursWh'] ?? null;
        if (!is_array($series) || count($series) < $hours) {
            return ['ok' => false, 'reason' => 'The expectation of the shading is incomplete'];
        }
        $sum = 0.0;
        for ($i = 0; $i < $hours; $i++) {
            $sum += is_numeric($series[$i] ?? null) ? max(0.0, (float) $series[$i]) : 0.0;
        }
        //Wh je Stunde = mittlere Leistung in W ueber die naechsten Stunden
        return ['ok' => true, 'power' => $sum / $hours, 'inertia' => 2, 'basis' => 'forecast'];
    }

    private function roomShiftSolarSet(int $offset, string $reason, ?float $power, int $now)
    {
        $this->WriteAttributeString('RoomShiftSolarReason', $reason);
        if ($power !== null) {
            $this->WriteAttributeFloat('RoomShiftSolarPowerW', $power);
        }
        $old = (int) $this->ReadAttributeInteger('RoomShiftSolarOffset');
        if ($offset === $old) {
            return;
        }
        $this->WriteAttributeInteger('RoomShiftSolarOffset', $offset);
        $this->WriteAttributeInteger('RoomShiftSolarChangedAt', $now);
        $this->LogMessage(sprintf('Solar heat: offset %+d -> %+d K (%s)', $old, $offset, $reason), KL_MESSAGE);
    }

    private function roomShiftSolarTick(int $now)
    {
        if (!$this->roomShiftSolarOn() || !$this->scheduleIsActive()) {
            return;
        }
        $plan = $this->schedulePlan();
        if (!$plan['channels']['z1Heat']['enabled'] && !$plan['channels']['z2Heat']['enabled']) {
            $this->roomShiftSolarSet(0, 'No heating channel of the time schedule is enabled', null, $now);
            return;
        }
        if (!$this->roomShiftHeating()) {
            $this->roomShiftSolarSet(0, 'The heating is not running', null, $now);
            return;
        }
        $read = $this->roomShiftSolarRead($now);
        if (!$read['ok']) {
            //bei jeder Unklarheit: Plan unveraendert, ohne Wartezeit
            $this->roomShiftSolarSet(0, (string) $read['reason'], 0.0, $now);
            return;
        }
        $power = (float) $read['power'];
        $threshold = max(100, (int) $this->ReadPropertyInteger('RoomShiftSolarThresholdW'));
        $active = (int) $this->ReadAttributeInteger('RoomShiftSolarOffset') !== 0;
        $want = $active ? $power > $threshold * self::SOLAR_OFF_FACTOR : $power >= $threshold;
        $reason = $want ? 'The sun heats the house, the shift is lowered' : 'The solar heat is below the threshold';

        //Schutz: nie absenken, wenn die Raeume schon unter dem Zielband liegen
        if ($want) {
            $rooms = $this->heatAutoRooms();
            $floor = (float) $this->ReadPropertyFloat('RoomShiftTargetC') - max(0.1, (float) $this->ReadPropertyFloat('RoomShiftBandK'));
            if ($rooms['mean'] !== null && $rooms['count'] > 0 && (float) $rooms['mean'] < $floor) {
                $want = false;
                $reason = 'The rooms are cooler than the target band';
            }
        }
        $offset = $want ? -max(1, min(2, (int) $this->ReadPropertyInteger('RoomShiftSolarOffsetK'))) : 0;
        if ($want !== $active && $now - (int) $this->ReadAttributeInteger('RoomShiftSolarChangedAt') < self::SOLAR_MIN_HOLD_SECONDS
            && $reason !== 'The rooms are cooler than the target band') {
            //Verdichter-Schutz: hoechstens eine Aenderung je halbe Stunde
            $this->WriteAttributeString('RoomShiftSolarReason', 'Waiting after the last change');
            $this->WriteAttributeFloat('RoomShiftSolarPowerW', $power);
            return;
        }
        $this->roomShiftSolarSet($offset, $reason, $power, $now);
    }

    /** Zustand der Sonnenwaerme-Nutzung fuer GetSchedule() und das Formular. */
    private function roomShiftSolarInfo(): array
    {
        $enabled = $this->roomShiftSolarOn();
        $reason = (string) $this->ReadAttributeString('RoomShiftSolarReason');
        return [
            'enabled'    => $enabled,
            'offset'     => $enabled ? (int) $this->ReadAttributeInteger('RoomShiftSolarOffset') : 0,
            'powerW'     => $enabled ? round((float) $this->ReadAttributeFloat('RoomShiftSolarPowerW')) : null,
            'thresholdW' => (int) $this->ReadPropertyInteger('RoomShiftSolarThresholdW'),
            'changedAt'  => (int) $this->ReadAttributeInteger('RoomShiftSolarChangedAt'),
            'reason'     => $enabled && $reason !== '' ? $this->Translate($reason) : ''
        ];
    }

    private function roomShiftSolarStatusLine(): string
    {
        if (!$this->ReadPropertyBoolean('SchedEnabled')) {
            return $this->Translate('ℹ️ The solar heat of the shading needs the time schedule. Enable it above.');
        }
        if (!$this->roomShiftSolarOn()) {
            return $this->Translate('ℹ️ The solar heat of the shading is not used. Switch on the variable "Use the solar heat of the shading".');
        }
        $info = $this->roomShiftSolarInfo();
        $line = sprintf($this->Translate('☀️ Solar heat: offset %+d K, %d W (threshold %d W).'), $info['offset'], (int) $info['powerW'], $info['thresholdW']);
        if ($info['reason'] !== '') {
            $line .= ' ' . $info['reason'] . '.';
        }
        return $line;
    }

    /** Verfuegbarkeit, Istwert und Befehl eines Kanals. */
    private function scheduleChannelInfo(string $key): array
    {
        $definition = HeishaSchedule::CHANNELS[$key];
        if ($definition['kind'] === 'level') {
            $id = $this->idForIdent('Quiet_Mode_Level');
            $value = $id === 0 ? null : (int) GetValue($id);
            return ['available' => $id !== 0, 'actual' => ($value !== null && $value >= 0) ? $value : null, 'command' => 'SetQuietMode'];
        }
        $prefix = $definition['zone'] === 'z1' ? 'Z1' : 'Z2';
        $modeName = $definition['mode'] === 'heat' ? 'Heat' : 'Cool';
        $shift = $this->readShift($prefix, $modeName);
        $available = $this->isCurveZoneActive($definition['zone']) && $shift['mode'] === 'shift';
        return ['available' => $available, 'actual' => $available ? $shift['valueC'] : null, 'command' => 'Set' . $prefix . $modeName . 'RequestTemperature'];
    }

    private function scheduleCanSend(): bool
    {
        $reachableID = $this->idForIdent('Reachable');
        return (string) $this->ReadPropertyString('MQTTTopic') !== '' && $this->HasActiveParent() && ($reachableID === 0 || (bool) GetValue($reachableID));
    }

    public function ScheduleTick()
    {
        $now = time();
        $this->roomShiftTick($now);
        $this->roomShiftSolarTick($now);
        $this->scheduleProcess($now);
    }

    /**
     * Ein Durchlauf des Zeitplans zum Zeitpunkt $now (getrennt von time(), damit Sommerzeit-Faelle testbar sind).
     * Die Segmente sind Wanduhr-Zeit. Beim Zurueckstellen der Uhr (Herbst: die Stunde 02-03 kommt zweimal) wird der
     * Sollwert bis zum Aufholen der Wanduhr gehalten, damit kein Schaltpunkt doppelt ausloest; beim Vorstellen
     * (Fruehjahr: 02-03 faellt aus) ergibt sich der Sollwert fuer die neue Uhrzeit von selbst, die uebersprungene
     * Schaltzeit ist damit nachgeholt.
     */
    private function scheduleProcess(int $now)
    {
        if (!$this->ReadPropertyBoolean('SchedEnabled')) {
            return;
        }
        $plan = $this->schedulePlan();
        $runtime = json_decode((string) $this->ReadAttributeString('SchedRuntime'), true);
        $runtime = is_array($runtime) ? $runtime : [];
        $active = $this->scheduleIsActive();
        $sent = false;

        $offset = (int) date('Z', $now);
        $wall = (int) date('N', $now) * 1440 + (int) date('G', $now) * 60 + (int) date('i', $now);
        $meta = $runtime['_meta'] ?? ['offset' => $offset, 'wall' => $wall, 'hold' => 0, 'holdSince' => 0];
        if ($offset < (int) $meta['offset']) {
            //Uhr wurde zurueckgestellt: bis zur zuletzt erreichten Wanduhrzeit nichts Neues planen
            $meta['hold'] = max((int) $meta['hold'], (int) $meta['wall']);
            $meta['holdSince'] = $now;
        }
        if ((int) $meta['hold'] > 0 && ($wall >= (int) $meta['hold'] || $now - (int) $meta['holdSince'] > 3 * 3600)) {
            $meta['hold'] = 0;
        }
        $holding = (int) $meta['hold'] > 0;
        $meta['offset'] = $offset;
        $meta['wall'] = $wall;
        $runtime['_meta'] = $meta;

        foreach (HeishaSchedule::CHANNELS as $key => $definition) {
            $channel = $plan['channels'][$key];
            $rec = $runtime[$key] ?? ['lastPlanned' => null, 'pending' => false, 'tries' => 0, 'lastSend' => 0, 'state' => 'off'];
            if (!$active || !$channel['enabled']) {
                $runtime[$key] = ['lastPlanned' => null, 'pending' => false, 'tries' => 0, 'lastSend' => 0, 'state' => 'off'];
                continue;
            }
            $info = $this->scheduleChannelInfo($key);
            if (!$info['available']) {
                $runtime[$key] = ['lastPlanned' => null, 'pending' => false, 'tries' => 0, 'lastSend' => 0, 'state' => 'unavailable'];
                continue;
            }
            $stateBefore = (string) ($rec['state'] ?? 'off');
            $sinceBefore = (int) ($rec['stateSince'] ?? 0);
            $planned = $holding && $rec['lastPlanned'] !== null ? (int) $rec['lastPlanned'] : $this->scheduleEffectiveValue($key, $channel, $now);
            if ($rec['lastPlanned'] !== $planned) {
                //neue Schaltzeit (oder erster Lauf): Sollwert gilt ab jetzt, ein vorheriger manueller Eingriff endet
                $rec = ['lastPlanned' => $planned, 'pending' => true, 'tries' => 0, 'lastSend' => 0, 'state' => 'pending', 'lastNewSend' => (int) ($rec['lastNewSend'] ?? 0), 'unverified' => false];
            }
            if ($rec['pending']) {
                if ($info['actual'] === $planned) {
                    $rec['pending'] = false;
                    $rec['tries'] = 0;
                    $rec['state'] = 'ok';
                } elseif ($rec['tries'] >= self::SCHED_MAX_TRIES) {
                    //die Anlage uebernimmt den Wert nicht: Stoerung bis zur naechsten Schaltzeit, kein Dauerfeuer
                    $rec['pending'] = false;
                    $rec['state'] = 'fault';
                } elseif ($this->scheduleCanSend() && $now - (int) $rec['lastSend'] >= 30
                    && ($rec['tries'] > 0 || $now - (int) ($rec['lastNewSend'] ?? 0) >= self::SCHED_MIN_WRITE_GAP)) {
                    //Flatter-Schutz: ein NEUER Wert frueher als SCHED_MIN_WRITE_GAP nach dem letzten neuen Wert wartet
                    if ($rec['tries'] === 0) {
                        $rec['lastNewSend'] = $now;
                    }
                    $this->SendSetCommand($info['command'], (string) $planned);
                    $rec['tries']++;
                    $rec['lastSend'] = $now;
                    $rec['state'] = 'pending';
                    $sent = true;
                    if ($info['actual'] === null) {
                        //Istwert unbekannt: nicht pruefbar. Einmal senden, aber NICHT als erledigt werten - eine spaeter
                        //bekannte Abweichung ist dann keine Handaenderung, sondern der Befehl kam nie an
                        $rec['pending'] = false;
                        $rec['unverified'] = true;
                    }
                }
            } elseif ($rec['state'] !== 'fault') {
                if (!empty($rec['unverified'])) {
                    if ($info['actual'] === null) {
                        $rec['state'] = 'pending';
                    } elseif ($info['actual'] === $planned) {
                        $rec['unverified'] = false;
                        $rec['state'] = 'ok';
                    } else {
                        $rec['unverified'] = false;
                        $rec['pending'] = true;
                        $rec['tries'] = 0;
                        $rec['state'] = 'pending';
                    }
                } else {
                    $rec['state'] = $info['actual'] === $planned || $info['actual'] === null ? 'ok' : 'manual';
                }
            }
            //Seit wann gilt der Status, und bei Handaenderung/Stoerung eine Spur im Protokoll (wer, wann, welcher Wert)
            if ($rec['state'] !== $stateBefore) {
                $rec['stateSince'] = $now;
                if ($rec['state'] === 'manual' || $rec['state'] === 'fault') {
                    $this->LogMessage(sprintf('Time schedule: channel %s is now "%s" (planned %d, heat pump reports %s)', $key, $rec['state'], $planned, $info['actual'] === null ? 'unknown' : (string) $info['actual']), KL_MESSAGE);
                }
            } else {
                $rec['stateSince'] = $sinceBefore > 0 ? $sinceBefore : $now;
            }
            $runtime[$key] = $rec;
        }
        $this->WriteAttributeString('SchedRuntime', json_encode($runtime));
        if ($sent) {
            //Kontrolle ueber den gemeldeten Wert (die Anlage quittiert nie), im Takt der Pruefung
            $this->SetTimerInterval('SchedTick', 45000);
        } else {
            $this->SetTimerInterval('SchedTick', self::SCHED_TICK_MS);
        }
        $statusID = @$this->GetIDForIdent('Sched_Status');
        if ($statusID !== false) {
            $text = $this->scheduleStatusText($plan, $runtime, $active, $now);
            if (GetValue($statusID) !== $text) {
                $this->SetValue('Sched_Status', $text);
            }
        }
    }

    /** Klartext zum Kanalstatus (deutsch) fuer Editor und Status. */
    private function scheduleStateReason(string $state, bool $scheduleActive, bool $channelEnabled): string
    {
        if (!$scheduleActive) {
            return $this->Translate('The time schedule is switched off - the heat pump keeps its current settings.');
        }
        if (!$channelEnabled) {
            return $this->Translate('This channel does not take part in the time schedule.');
        }
        switch ($state) {
            case 'ok':
                return $this->Translate('The time schedule is in effect.');
            case 'pending':
                return $this->Translate('Waiting for the heat pump to take over the planned value.');
            case 'manual':
                //Laufen Regeln auf der Platine (Stats_RulesActive > 0), ist das die naheliegende Ursache
                //(z.B. ein Taktschutz, der die Verschiebung nach einem Verdichterstopp kurz absenkt) -
                //dann sinkt der Wert von selbst wieder auf den Plan zurueck, sobald die Regel fertig ist
                $rulesID = $this->idForIdent('Stats_RulesActive');
                if ($rulesID > 0 && (int) GetValue($rulesID) > 0) {
                    return $this->Translate('The heat pump reports a different value. Rules are running on the board, which can overwrite shift values (for example a short-cycle protection after the compressor stops). The planned value applies again when the rule resets it, at the latest at the next switching time.');
                }
                return $this->Translate('The heat pump reports a different value (changed by hand or overwritten by board rules) - the schedule applies again at the next switching time.');
            case 'fault':
                return $this->Translate('The heat pump does not take over the value.');
            case 'unavailable':
                return $this->Translate('Not available: the heat pump reports no shift (absolute flow temperature) or the zone is not active.');
        }
        return '';
    }

    private function scheduleValueText(string $key, int $value): string
    {
        if (HeishaSchedule::CHANNELS[$key]['kind'] === 'level') {
            return $value === 0 ? $this->Translate('Off') : sprintf($this->Translate('Level %d'), $value);
        }
        if ($value === -5) {
            return $this->Translate('ECO') . ' (-5 K)';
        }
        if ($value === 5) {
            return $this->Translate('Comfort') . ' (+5 K)';
        }
        return $value === 0 ? $this->Translate('Normal') . ' (0 K)' : sprintf('%+d K', $value);
    }

    private function scheduleStatusText(array $plan, array $runtime, bool $active, int $now): string
    {
        if (!$active) {
            return $this->Translate('The time schedule is switched off - the heat pump keeps its current settings.');
        }
        $parts = [];
        foreach (HeishaSchedule::CHANNELS as $key => $definition) {
            if (!$plan['channels'][$key]['enabled']) {
                continue;
            }
            $state = (string) ($runtime[$key]['state'] ?? 'off');
            if ($state === 'unavailable') {
                $parts[] = $this->Translate($definition['label']) . ': ' . $this->Translate('not available');
                continue;
            }
            $text = $this->Translate($definition['label']) . ': ' . $this->scheduleValueText($key, $this->scheduleEffectiveValue($key, $plan['channels'][$key], $now));
            if ($state === 'manual') {
                $text .= ' (' . $this->Translate('changed manually, until the next switching time') . ')';
            } elseif ($state === 'fault') {
                $text .= ' ⚠️ ' . $this->Translate('the heat pump does not take over the value');
            }
            $parts[] = $text;
        }
        return $parts === [] ? $this->Translate('No channel takes part in the time schedule yet.') : implode(' | ', $parts);
    }

    /**
     * Wochen-Zeitplan lesen (Vertrag heatpump, ab contractVersion 1.16). Zeiten sind die lokale Zeit des IPS-Servers.
     * Je Kanal: Verfuegbarkeit, Grenzen, Plan (Abschnitte), Sollwert/Istwert jetzt, naechste Schaltzeit, Status.
     */
    public function GetSchedule(): array
    {
        $now = time();
        $plan = $this->schedulePlan();
        $runtime = json_decode((string) $this->ReadAttributeString('SchedRuntime'), true);
        $runtime = is_array($runtime) ? $runtime : [];
        $enabled = $this->ReadPropertyBoolean('SchedEnabled');
        $active = $enabled && $this->scheduleIsActive();
        $channels = [];
        foreach (HeishaSchedule::CHANNELS as $key => $definition) {
            $channel = $plan['channels'][$key];
            $info = $this->scheduleChannelInfo($key);
            $entry = [
                'label'         => $this->Translate($definition['label']),
                'kind'          => $definition['kind'],
                'available'     => $info['available'],
                'min'           => $definition['min'],
                'max'           => $definition['max'],
                'step'          => 1,
                'unit'          => $definition['kind'] === 'shift' ? 'K' : '',
                'maxSegmentsPerDay' => HeishaSchedule::MAX_SEGMENTS_PER_DAY,
                'enabled'       => $channel['enabled'],
                'default'       => $channel['default'],
                'segments'      => $channel['segments'],
                'plannedNow'    => $info['available'] ? $this->scheduleEffectiveValue($key, $channel, $now) : null,
                'actualNow'     => $info['actual'],
                'nextChangeAt'  => $info['available'] ? HeishaSchedule::nextChange($channel, $now) : 0,
                'state'         => $active && $channel['enabled'] ? (string) ($runtime[$key]['state'] ?? 'pending') : 'off',
                'stateSince'    => $active && $channel['enabled'] ? (int) ($runtime[$key]['stateSince'] ?? 0) : 0
            ];
            $entry['reason'] = $this->scheduleStateReason($entry['state'], $active, $channel['enabled']);
            if ($definition['kind'] === 'shift') {
                $entry['presets'] = ['eco' => -5, 'normal' => 0, 'comfort' => 5];
            } else {
                $entry['labels'] = [0 => $this->Translate('Off'), 1 => sprintf($this->Translate('Level %d'), 1), 2 => sprintf($this->Translate('Level %d'), 2), 3 => sprintf($this->Translate('Level %d'), 3)];
            }
            $channels[$key] = $entry;
        }
        $rulesID = $this->idForIdent('Stats_RulesActive');
        $quietScheduleID = $this->idForIdent('Quiet_Mode_Schedule');
        $lastError = (string) $this->ReadAttributeString('SchedLastError');
        return [
            'featureEnabled'          => $enabled,
            'enabled'                 => $active,
            'now'                     => $now,
            'granularityMin'          => HeishaSchedule::GRANULARITY_MIN,
            'revision'                => HeishaSchedule::revision($plan),
            'lastError'               => $lastError === '' ? null : $lastError,
            'lastErrorAt'             => $lastError === '' ? 0 : (int) $this->ReadAttributeInteger('SchedLastErrorAt'),
            'boardRulesActive'        => $rulesID === 0 ? null : ((int) GetValue($rulesID)) > 0,
            'unitQuietScheduleActive' => $quietScheduleID === 0 ? null : (bool) GetValue($quietScheduleID),
            'roomShift'               => $this->roomShiftInfo(),
            'channels'                => $channels
        ];
    }

    /**
     * Wochen-Zeitplan aendern. $Json: {"revision": int?, "enabled": bool?, "featureEnabled": bool?, "applyNow": bool? (Plan jetzt
     * wieder durchsetzen, beendet Handaenderungen/Stoerungen), "channels": {kanal:
     * {"enabled": bool?, "default": int?, "segments": [{"day","from","to","value"}]?}}}. Teil-Update je Kanal (segments
     * ersetzt die ganze Liste des Kanals); bei jedem Fehler oder abweichender revision wird nichts geaendert.
     * Rueckgabe: ['ok', 'errors' => [['field','message']], 'schedule' => GetSchedule(), 'revision'].
     */
    public function SetSchedule(string $Json): array
    {
        $errors = [];
        $fail = function (string $field, string $message) use (&$errors) {
            $errors[] = ['field' => $field, 'message' => $this->Translate($message)];
        };
        $input = json_decode($Json, true);
        if (!is_array($input) || $input === []) {
            $fail('', 'Expected a JSON object with at least one field');
            return $this->scheduleSetResult($errors);
        }
        $plan = $this->schedulePlan();
        if (array_key_exists('revision', $input)) {
            if (!is_int($input['revision']) || $input['revision'] !== HeishaSchedule::revision($plan)) {
                $fail('revision', 'The time schedule was changed in the meantime - please reload it');
            }
            unset($input['revision']);
        }
        foreach (['enabled', 'featureEnabled', 'applyNow'] as $flag) {
            if (array_key_exists($flag, $input) && !is_bool($input[$flag])) {
                $fail($flag, 'Value must be true or false');
            }
        }
        foreach ((array) ($input['channels'] ?? []) as $key => $data) {
            if (!is_array($data)) {
                $fail('channels.' . $key, 'Value must be an object');
                continue;
            }
            $current = $plan['channels'][$key] ?? null;
            if ($current === null) {
                $fail('channels.' . $key, 'Unknown channel');
                continue;
            }
            [$normalized, $channelErrors] = HeishaSchedule::validateChannel((string) $key, array_merge($current, $data));
            foreach ($channelErrors as $error) {
                $fail('channels.' . $error['field'], $error['message']);
            }
            if ($normalized !== null) {
                $plan['channels'][$key] = $normalized;
            }
        }
        foreach (array_diff(array_keys($input), ['enabled', 'featureEnabled', 'applyNow', 'channels']) as $unknown) {
            $fail((string) $unknown, 'Unknown field');
        }
        if ($errors !== []) {
            return $this->scheduleSetResult($errors);
        }

        $changed = false;
        if (json_encode($plan) !== json_encode($this->schedulePlan())) {
            IPS_SetProperty($this->InstanceID, 'SchedData', json_encode($plan));
            $changed = true;
        }
        if (array_key_exists('featureEnabled', $input) && $input['featureEnabled'] !== $this->ReadPropertyBoolean('SchedEnabled')) {
            IPS_SetProperty($this->InstanceID, 'SchedEnabled', $input['featureEnabled']);
            $changed = true;
        }
        if ($changed) {
            IPS_ApplyChanges($this->InstanceID);
        }
        $featureNow = array_key_exists('featureEnabled', $input) ? $input['featureEnabled'] : $this->ReadPropertyBoolean('SchedEnabled');
        if (array_key_exists('enabled', $input) && $featureNow) {
            $this->RequestAction('Sched_Active', $input['enabled']);
        } elseif ($changed && $featureNow && $this->scheduleIsActive()) {
            //geaenderter Plan gilt sofort fuer jetzt
            $this->ScheduleTick();
        }
        if (($input['applyNow'] ?? false) === true && $featureNow && $this->scheduleIsActive()) {
            //Plan jetzt wieder durchsetzen: Handaenderungen/Stoerungen enden, der Sollwert fuer jetzt wird neu angewendet
            $this->WriteAttributeString('SchedRuntime', '{}');
            $this->ScheduleTick();
        }
        return $this->scheduleSetResult([]);
    }

    private function scheduleSetResult(array $errors): array
    {
        $this->WriteAttributeString('SchedLastError', implode('; ', array_map(
            fn ($e) => ($e['field'] !== '' ? $e['field'] . ': ' : '') . $e['message'],
            $errors
        )));
        //Zeitpunkt der letzten Ablehnung (0 = keine): ein Fehlversuch ist kein Dauerzustand, der naechste gueltige Set loescht beides
        $this->WriteAttributeInteger('SchedLastErrorAt', $errors === [] ? 0 : time());
        $schedule = $this->GetSchedule();
        return ['ok' => $errors === [], 'errors' => $errors, 'schedule' => $schedule, 'revision' => $schedule['revision']];
    }

    private const TIBBERGR_MODULE_GUID = '{E92F62F4-88A6-4C6E-9F0D-E76C3B1C9A01}';
    private const BOERSENPREIS_MODULE_GUID = '{11BBF147-16A1-4332-82A3-29BB31154D03}';
    private const INVERTERHUB_MODULE_GUID = '{BBE2C593-1A91-426D-A714-29A9C7E87589}';

    /**
     * Preiskurve aus dem Verbund (Vertrag TIBBERGR_/SPOT_GetPriceCurve: Slots mit start, end, price in ct/kWh):
     * Tibber Grid Rewards (Endkundenpreis) vor Boersenpreis. Nur lesend; die Module cachen selbst.
     *
     * @return array{mode: string, slots: array}
     */
    private function heatAutoPriceCurve(): array
    {
        foreach ([['tibber', 'TIBBERGR_GetPriceCurve', self::TIBBERGR_MODULE_GUID], ['spot', 'SPOT_GetPriceCurve', self::BOERSENPREIS_MODULE_GUID]] as [$mode, $function, $guid]) {
            if (!function_exists($function)) {
                continue;
            }
            foreach (@IPS_GetInstanceListByModuleID($guid) ?: [] as $instanceID) {
                try {
                    $curve = $function($instanceID);
                } catch (Throwable $e) {
                    continue;
                }
                if (is_array($curve) && $curve !== []) {
                    return ['mode' => $mode, 'slots' => $curve];
                }
            }
        }
        return ['mode' => 'none', 'slots' => []];
    }

    /** Eigene Preisvariable (ct/kWh, aktueller Preis): Verlauf fuer die Preislage mitschreiben (7 Tage). */
    private function heatAutoSamplePrice(int $now)
    {
        $variableID = (int) $this->ReadPropertyInteger('HeatAutoPriceVariable');
        if ($variableID <= 0 || !$this->ReadPropertyBoolean('HeatAutoPriceBlock')) {
            return;
        }
        $ring = json_decode((string) $this->ReadAttributeString('HeatAutoPriceRing'), true);
        $ring = is_array($ring) ? $ring : [];
        $value = $this->heatAutoReadNumber($variableID, -1000, 5000);
        $last = $ring === [] ? 0 : (int) end($ring)[0];
        if ($value !== null && $now - $last >= 600) {
            $ring[] = [$now, round($value, 3)];
        }
        $this->WriteAttributeString('HeatAutoPriceRing', json_encode(HeishaHeatingAutomation::trim($ring, $now, 7 * 24)));
    }

    /** @return array{mode: string, expensive: ?bool, price: ?float, threshold: ?float, median: ?float, until: int} */
    private function heatAutoPrice(int $now): array
    {
        $spread = (float) $this->ReadPropertyFloat('HeatAutoPriceMinSpreadCt');
        if ((int) $this->ReadPropertyInteger('HeatAutoPriceVariable') > 0) {
            $ring = json_decode((string) $this->ReadAttributeString('HeatAutoPriceRing'), true);
            $ring = is_array($ring) ? $ring : [];
            //Ohne mindestens einen Tag Verlauf ist die Preislage nicht beurteilbar
            if ($ring === [] || $now - (int) $ring[0][0] < 86400) {
                return ['mode' => 'variable', 'expensive' => null, 'price' => null, 'threshold' => null, 'median' => null, 'until' => 0];
            }
            return ['mode' => 'variable'] + HeishaHeatingAutomation::priceState(HeishaHeatingAutomation::slotsFromHistory($ring), $now, $spread, false);
        }
        $curve = $this->heatAutoPriceCurve();
        if ($curve['mode'] === 'none') {
            return ['mode' => 'none', 'expensive' => null, 'price' => null, 'threshold' => null, 'median' => null, 'until' => 0];
        }
        return ['mode' => $curve['mode']] + HeishaHeatingAutomation::priceState($curve['slots'], $now, $spread);
    }

    private function heatAutoBatterySoc(): ?float
    {
        $own = (int) $this->ReadPropertyInteger('HeatAutoBatterySocVariable');
        if ($own > 0) {
            return $this->heatAutoReadNumber($own, 0, 100);
        }
        if (!function_exists('IHUB_GetFunctions')) {
            return null;
        }
        foreach (@IPS_GetInstanceListByModuleID(self::INVERTERHUB_MODULE_GUID) ?: [] as $instanceID) {
            try {
                $functions = IHUB_GetFunctions($instanceID);
            } catch (Throwable $e) {
                continue;
            }
            $entry = is_array($functions) && isset($functions['socID']) ? $functions : (is_array($functions) ? ($functions[0] ?? []) : []);
            $soc = $this->heatAutoReadNumber((int) ($entry['socID'] ?? 0), 0, 100);
            if ($soc !== null) {
                return $soc;
            }
        }
        return null;
    }

    /** Traegt die Batterie die Waermepumpe waehrend einer Sperre ohnehin? Nur mit eingetragener Kapazitaet. */
    private const EMS_MODULE_GUID = '{31C61A7B-28C4-4F97-9651-1A64B3469E3C}';

    /**
     * Batterie-/Netzbezug-Pruefung fuer die Preis-Sperre. Bevorzugt EMS (EMS_GetGridImportOutlook, Vertrag 1.0, reiner
     * Berater: PV-Prognose, Batterieplan, Preise, Reserve), sonst die einfache Ersatzregel aus Ladestand und eingetragener
     * Kapazitaet. Mit $fresh=false (Formular, Get) gilt ein bis zu 5 Minuten altes Ergebnis, damit eine oft abfragende
     * Oberflaeche EMS nicht belastet. covers = true heisst: kein Netzbezug zu erwarten, also nicht sperren.
     *
     * @return array{covers: bool, source: string, avoidedKwh: ?float, avgPriceCt: ?float}
     */
    private function heatAutoBatteryCheck(bool $fresh = true): array
    {
        $cache = json_decode((string) $this->ReadAttributeString('HeatAutoBatteryCache'), true);
        if (!$fresh && is_array($cache) && isset($cache['at'], $cache['result']) && time() - (int) $cache['at'] < 300) {
            $cached = $cache['result'];
            //nach dem JSON-Rundlauf wieder sauber typisieren
            return [
                'covers'     => (bool) ($cached['covers'] ?? false),
                'source'     => (string) ($cached['source'] ?? 'none'),
                'avoidedKwh' => isset($cached['avoidedKwh']) ? (float) $cached['avoidedKwh'] : null,
                'avgPriceCt' => isset($cached['avgPriceCt']) ? (float) $cached['avgPriceCt'] : null
            ];
        }
        $result = $this->heatAutoBatteryViaEms();
        if ($result === null) {
            $simple = (float) $this->ReadPropertyFloat('HeatAutoBatteryCapacityKwh') > 0;
            $result = ['covers' => $simple && $this->heatAutoBatteryCoversSimple(), 'source' => $simple ? 'simple' : 'none', 'avoidedKwh' => null, 'avgPriceCt' => null];
        }
        $this->WriteAttributeString('HeatAutoBatteryCache', json_encode(['at' => time(), 'result' => $result]));
        return $result;
    }

    /**
     * Fragt EMS, ob in der Sperrdauer ohne die Waermepumpe-Last Netzbezug entstanden waere. Ausgewertet wird das
     * BASELINE-Szenario (Plan inklusive Waermepumpe): nur wenn dort Batterie/PV die Last ohnehin tragen und die Reserve
     * eingehalten bleibt, ist eine Sperre sinnlos. null = EMS nicht erreichbar oder ohne Antwort (dann Ersatzregel).
     */
    private function heatAutoBatteryViaEms(): ?array
    {
        if (!function_exists('EMS_GetGridImportOutlook')) {
            return null;
        }
        $instances = @IPS_GetInstanceListByModuleID(self::EMS_MODULE_GUID);
        if (!is_array($instances) || $instances === []) {
            return null;
        }
        $powerID = $this->idForIdent('Power_Total');
        $measuredW = $powerID === 0 ? 0.0 : max(0.0, (float) GetValue($powerID));
        $loadW = max((float) $this->ReadPropertyFloat('HeatAutoBatteryLoadKw') * 1000.0, $measuredW);
        $hours = min(12, max(1, (int) $this->ReadPropertyInteger('HeatAutoPriceBlockMaxHours')));
        $now = time();
        try {
            //alle fuenf Argumente sind Pflicht (feste Arität des Kernel-Wrappers); konservativ = PV p10
            $outlook = EMS_GetGridImportOutlook($instances[0], $now, $now + $hours * 3600, -$loadW, true);
        } catch (Throwable $e) {
            return null;
        }
        if (!is_array($outlook) || empty($outlook['ok'])) {
            return null;
        }
        $baseline = (array) ($outlook['baseline'] ?? []);
        $price = $baseline['avgPriceCt'] ?? ($outlook['avgPriceCt'] ?? null);
        return [
            'covers'     => !empty($baseline['batteryCoversLoad']) && !empty($baseline['reserveRespected']),
            'source'     => 'ems',
            'avoidedKwh' => isset($outlook['avoidedImportKwh']) && is_numeric($outlook['avoidedImportKwh']) ? (float) $outlook['avoidedImportKwh'] : null,
            'avgPriceCt' => is_numeric($price) ? (float) $price : null
        ];
    }

    private function heatAutoBatteryCoversSimple(): bool
    {
        $capacity = (float) $this->ReadPropertyFloat('HeatAutoBatteryCapacityKwh');
        if ($capacity <= 0) {
            return false;
        }
        $powerID = $this->idForIdent('Power_Total');
        $measuredKw = $powerID === 0 ? 0.0 : max(0.0, (float) GetValue($powerID)) / 1000.0;
        $loadKw = max((float) $this->ReadPropertyFloat('HeatAutoBatteryLoadKw'), $measuredKw);
        $hours = (int) $this->ReadPropertyInteger('HeatAutoPriceBlockMaxHours');
        return HeishaHeatingAutomation::batteryCovers($this->heatAutoBatterySoc(), (float) $this->ReadPropertyFloat('HeatAutoBatteryReservePct'), $capacity, $loadKw * $hours);
    }

    /**
     * Protokoll der Preis-Sperren (14 Tage, hoechstens 60 Fenster) fuer GetHeatingAutomation()['price']['blockWindows']:
     * EMS fuehrt sie als Sondereffekt (affects=load), damit die Lastprognose die gesperrte Last nicht als Normalfall lernt.
     */
    private function heatAutoBlockLog(int $now, ?string $action = null): array
    {
        $log = json_decode((string) $this->ReadAttributeString('HeatAutoBlockLog'), true);
        $log = is_array($log) ? $log : [];
        if ($action === 'open') {
            $log[] = ['from' => $now, 'to' => 0];
        } elseif ($action === 'close') {
            for ($i = count($log) - 1; $i >= 0; $i--) {
                if ((int) $log[$i]['to'] === 0) {
                    $log[$i]['to'] = $now;
                    break;
                }
            }
        }
        $log = array_values(array_filter($log, static fn ($w) => (int) $w['to'] === 0 || (int) $w['to'] >= $now - 14 * 86400));
        $log = array_slice($log, -60);
        if ($action !== null) {
            $this->WriteAttributeString('HeatAutoBlockLog', json_encode($log));
        }
        return $log;
    }

    /** Anzahl der heute begonnenen Preis-Sperren (setzt sich mit dem Tageswechsel zurueck). */
    private function heatAutoBlocksToday(int $now): int
    {
        $day = date('Y-m-d', $now);
        if ((string) $this->ReadAttributeString('HeatAutoBlocksDay') !== $day) {
            $this->WriteAttributeString('HeatAutoBlocksDay', $day);
            $this->WriteAttributeInteger('HeatAutoBlocksToday', 0);
            return 0;
        }
        return (int) $this->ReadAttributeInteger('HeatAutoBlocksToday');
    }

    public function HeatingAutomationTick()
    {
        if (!$this->ReadPropertyBoolean('HeatAutoEnabled')) {
            return;
        }
        $now = time();
        $this->heatAutoSample($now);
        $this->heatAutoSamplePrice($now);
        if (!$this->heatAutoIsActive()) {
            $this->heatAutoPublish('', 'inactive', [], []);
            return;
        }

        $cfg = $this->heatAutoConfig();
        $state = (string) $this->ReadAttributeString('HeatAutoState');
        if (!in_array($state, HeishaHeatingAutomation::STATES, true)) {
            //Erste Auswertung: aktuellen Betriebsmodus uebernehmen, Sperrzeit gilt noch nicht
            $state = $this->heatAutoStateFromMode($this->heatAutoActualMode());
            $this->WriteAttributeString('HeatAutoState', $state);
            $this->WriteAttributeInteger('HeatAutoSince', $now - (int) ($cfg['minHoldHours'] * 3600));
        }
        $since = (int) $this->ReadAttributeInteger('HeatAutoSince');

        //Rangfolge Frostschutz > Nutzer > Automatik: wurde die Betriebsart von aussen geaendert (und
        //es laeuft kein eigener Befehl mehr), gilt der neue Zustand und die Sperrzeit beginnt neu
        $manual = false;
        $actualMode = $this->heatAutoActualMode();
        if ($actualMode !== null && $this->heatAutoStateFromMode($actualMode) !== $this->heatAutoModeState($state)
            && (int) $this->ReadAttributeInteger('HeatAutoTries') === 0 && !$this->ReadAttributeBoolean('HeatAutoFault')) {
            if ($state === 'blocked') {
                $this->heatAutoBlockLog($now, 'close');
            }
            $this->LogMessage(sprintf('Heating automation: operating mode changed from outside (%s -> %s), waiting for the lock time', $state, $this->heatAutoStateFromMode($actualMode)), KL_MESSAGE);
            $state = $this->heatAutoStateFromMode($actualMode);
            $since = $now;
            $manual = true;
            $this->WriteAttributeString('HeatAutoState', $state);
            $this->WriteAttributeInteger('HeatAutoSince', $since);
            $this->WriteAttributeInteger('HeatAutoLastSend', 0);
        }

        $ring = json_decode((string) $this->ReadAttributeString('HeatAutoRing'), true);
        $ring = is_array($ring) ? $ring : [];
        $short = HeishaHeatingAutomation::mean($ring, $now, (float) $this->ReadPropertyInteger('HeatAutoMeanShortHours'));
        $long = HeishaHeatingAutomation::mean($ring, $now, (float) $this->ReadPropertyInteger('HeatAutoMeanLongHours'));

        $rooms = $this->heatAutoRooms();
        $roomMean = $rooms['mean'];
        $roomMin = $rooms['min'];
        $roomCount = $rooms['count'];
        $coldSince = $this->heatAutoCounter('HeatAutoColdSince', $roomMean !== null && $roomMean < $cfg['roomMinC'], $now);
        $warmSince = $this->heatAutoCounter('HeatAutoWarmSince', $roomMean !== null && $roomMean >= $cfg['roomMinC'] + $cfg['roomHystK'], $now);
        $hotSince = $this->heatAutoCounter('HeatAutoHotSince', $roomMean !== null && $roomMean > $cfg['coolRoomOnC'], $now);
        $dew = $cfg['coolEnabled'] ? $this->heatAutoDew($rooms['max'], $state) : ['dewC' => null, 'ok' => null];

        $price = $cfg['priceBlock'] ? $this->heatAutoPrice($now) : ['mode' => 'off', 'expensive' => null, 'price' => null, 'threshold' => null, 'median' => null, 'until' => 0];
        $blocksToday = $this->heatAutoBlocksToday($now);
        $blockStart = (int) $this->ReadAttributeInteger('HeatAutoBlockStart');
        $battery = $cfg['priceBlock'] && $price['expensive'] === true ? $this->heatAutoBatteryCheck(true) : ['covers' => false, 'source' => 'none', 'avoidedKwh' => null, 'avgPriceCt' => null];
        $batteryCovers = $battery['covers'];

        $decision = HeishaHeatingAutomation::decide([
            'state'        => $state,
            'hoursInState' => max(0, $now - $since) / 3600,
            'outsideNowC'  => $this->heatAutoOutside(),
            'meanShortC'   => $short['mean'],
            'meanLongC'    => $long['mean'],
            'coverShort'   => $short['coverage'],
            'coverLong'    => $long['coverage'],
            'roomMeanC'    => $roomMean,
            'roomMinC'     => $roomMin,
            'roomColdMin'  => self::heatAutoMinutes($coldSince, $now),
            'roomWarmMin'  => self::heatAutoMinutes($warmSince, $now),
            'roomHotMin'   => self::heatAutoMinutes($hotSince, $now),
            'dewOk'        => $dew['ok'],
            'priceExpensive' => $price['expensive'],
            'priceBlockedMin' => $state === 'blocked' ? self::heatAutoMinutes($blockStart, $now) : 0,
            'priceBlocksToday' => $blocksToday,
            'batteryCovers' => $batteryCovers,
            'cfg'          => $cfg
        ]);
        //Zahlen fuer die Begruendung der Preis-Sperre
        $blockUntil = $price['until'] > 0 ? $price['until'] : $now + $cfg['priceBlockMaxMin'] * 60;
        if ($decision['reason'] === 'price_block') {
            $blockUntil = min($blockUntil, $blockStart + $cfg['priceBlockMaxMin'] * 60);
        } else {
            $blockUntil = min($blockUntil, $now + $cfg['priceBlockMaxMin'] * 60);
        }
        $decision['params'] += ['price' => $price['price'], 'threshold' => $price['threshold'], 'until' => $blockUntil,
            'avoidedKwh' => $battery['avoidedKwh'], 'avgPriceCt' => $battery['avgPriceCt'], 'batterySource' => $battery['source']];

        //Kuehlen gewuenscht, aber nicht taupunktsicher belegbar: im Status sichtbar machen
        if ($cfg['coolEnabled'] && $decision['state'] === 'off' && $dew['ok'] !== true && $roomMean !== null
            && $roomMean > $cfg['coolRoomOnC'] && self::heatAutoMinutes($hotSince, $now) >= $cfg['roomDelayMin']) {
            $decision['reason'] = 'cool_blocked';
        }

        if ($manual && $decision['state'] === $state && in_array($decision['reason'], ['hold', 'keep_heating', 'keep_off', 'keep_cooling', 'cold', 'warm', 'room_cold', 'room_warm', 'cooling'], true)) {
            $decision['params']['remaining'] = $decision['params']['remaining'] ?? (float) $cfg['minHoldHours'];
            $decision['reason'] = 'manual';
        }
        if ($decision['state'] !== $state) {
            $this->WriteAttributeString('HeatAutoState', $decision['state']);
            $this->WriteAttributeInteger('HeatAutoSince', $now);
            $this->WriteAttributeInteger('HeatAutoTries', 0);
            $this->WriteAttributeInteger('HeatAutoLastSend', 0);
            $this->WriteAttributeBoolean('HeatAutoFault', false);
            $this->LogMessage(sprintf('Heating automation: %s -> %s (%s)', $state, $decision['state'], $decision['reason']), KL_MESSAGE);
            $sinceBefore = $since;
            $since = $now;
            if ($decision['state'] === 'blocked') {
                //Preis-Sperre beginnt: Zeit merken, damit die 12-h-Sperrzeit danach dort weiterlaeuft, wo sie stand
                $this->WriteAttributeInteger('HeatAutoBlockStart', $now);
                $this->WriteAttributeInteger('HeatAutoPreBlockSince', $sinceBefore);
                $this->WriteAttributeInteger('HeatAutoBlocksToday', $blocksToday + 1);
                $this->heatAutoBlockLog($now, 'open');
            } elseif ($state === 'blocked') {
                $this->heatAutoBlockLog($now, 'close');
                $pre = (int) $this->ReadAttributeInteger('HeatAutoPreBlockSince');
                if ($pre > 0) {
                    $since = $pre;
                    $this->WriteAttributeInteger('HeatAutoSince', $pre);
                }
            }
        }
        $this->heatAutoEnforce($decision['state'], $now);
        $this->heatAutoPublish($decision['state'], $decision['reason'], $decision['params'], [
            'outsideNowC' => $this->heatAutoOutside(),
            'meanShortC'  => $short['mean'],
            'meanLongC'   => $long['mean'],
            'coverShort'  => $short['coverage'],
            'coverLong'   => $long['coverage'],
            'roomMeanC'   => $roomMean,
            'roomMinC'    => $roomMin,
            'roomCount'   => $roomCount,
            'roomSource'  => $rooms['mode'],
            'humidityRH'  => $dew['rh'] ?? null,
            'humiditySource' => $dew['mode'] ?? null,
            'humidityCount' => $dew['count'] ?? 0,
            'dewPointC'   => $dew['dewC'],
            'dewOk'       => $dew['ok'],
            'priceMode'   => $price['mode'],
            'priceNowCt'  => $price['price'],
            'priceThresholdCt' => $price['threshold'],
            'priceMedianCt' => $price['median'],
            'priceExpensive' => $price['expensive'],
            'priceUntil'  => $price['until'],
            'blocksToday' => $blocksToday + ($decision['state'] === 'blocked' && $state !== 'blocked' ? 1 : 0),
            'since'       => $since
        ]);
    }

    /** Beginn eines Zustands (z.B. "Raum zu kalt") als Zeitstempel fuehren; 0 = Bedingung nicht erfuellt. */
    private function heatAutoCounter(string $attribute, bool $condition, int $now): int
    {
        if (!$condition) {
            $this->WriteAttributeInteger($attribute, 0);
            return 0;
        }
        $since = (int) $this->ReadAttributeInteger($attribute);
        if ($since === 0) {
            $since = $now;
            $this->WriteAttributeInteger($attribute, $since);
        }
        return $since;
    }

    /** Folgekontrolle ~45 s nach dem Senden: uebernimmt die Anlage die Betriebsart? (Befehle werden nie quittiert.) */
    public function HeatingAutomationVerify()
    {
        $this->SetTimerInterval('HeatAutoVerify', 0);
        if (!$this->ReadPropertyBoolean('HeatAutoEnabled') || !$this->heatAutoIsActive()) {
            return;
        }
        $state = (string) $this->ReadAttributeString('HeatAutoState');
        if (!in_array($state, HeishaHeatingAutomation::STATES, true)) {
            return;
        }
        $this->heatAutoEnforce($state, time());
        $last = json_decode((string) $this->ReadAttributeString('HeatAutoLast'), true);
        $this->heatAutoPublish($state, (string) ($last['reasonCode'] ?? 'keep_' . $state), (array) ($last['params'] ?? []), (array) ($last['values'] ?? []));
    }

    private function heatAutoEnforce(string $state, int $now)
    {
        $desired = $this->heatAutoModeFor($state);
        $actual = $this->heatAutoActualMode();
        //Auch eine Variante desselben Zustands (z.B. Auto+WW statt Heizen+WW) gilt als erfuellt
        if ($actual === $desired || ($actual !== null && $this->heatAutoStateFromMode($actual) === $this->heatAutoModeState($state))) {
            $this->WriteAttributeInteger('HeatAutoTries', 0);
            $this->WriteAttributeBoolean('HeatAutoFault', false);
            return;
        }
        $reachableID = $this->idForIdent('Reachable');
        if ((string) $this->ReadPropertyString('MQTTTopic') === '' || !$this->HasActiveParent()
            || ($reachableID !== 0 && !GetValue($reachableID))) {
            return;
        }
        $lastSend = (int) $this->ReadAttributeInteger('HeatAutoLastSend');
        $tries = (int) $this->ReadAttributeInteger('HeatAutoTries');
        if ($tries >= self::HEATAUTO_MAX_TRIES) {
            $this->WriteAttributeBoolean('HeatAutoFault', true);
            //Nach zwei Stunden einen neuen Versuchszyklus erlauben (Anlage war z.B. nur kurz unerreichbar)
            if ($now - $lastSend >= 7200) {
                $this->WriteAttributeInteger('HeatAutoTries', 0);
            }
            return;
        }
        if ($now - $lastSend < 30) {
            return;
        }
        if ($actual === null && $lastSend >= (int) $this->ReadAttributeInteger('HeatAutoSince') && $lastSend > 0) {
            //Betriebsart unbekannt (nie empfangen): nicht pruefbar, daher je Zustand nur einmal senden
            return;
        }
        $this->SendSetCommand('SetOperationMode', (string) $desired);
        $this->WriteAttributeInteger('HeatAutoLastSend', $now);
        $this->WriteAttributeInteger('HeatAutoTries', $tries + 1);
        $this->SendDebug('HeatAuto', 'SetOperationMode ' . $desired . ' (state ' . $state . ', try ' . ($tries + 1) . ')', 0);
        $this->SetTimerInterval('HeatAutoVerify', 45000);
    }

    /** Beim Ausschalten der Automatik: war der Heizbetrieb abgeschaltet, wird er sicherheitshalber wiederhergestellt. */
    private function heatAutoRestore()
    {
        $state = (string) $this->ReadAttributeString('HeatAutoState');
        if ($state === 'blocked') {
            $this->heatAutoBlockLog(time(), 'close');
        }
        $this->WriteAttributeString('HeatAutoState', '');
        $this->WriteAttributeInteger('HeatAutoTries', 0);
        $this->WriteAttributeBoolean('HeatAutoFault', false);
        $this->SetTimerInterval('HeatAutoVerify', 0);
        if (($state === 'off' || $state === 'cooling' || $state === 'blocked') && (string) $this->ReadPropertyString('MQTTTopic') !== '' && $this->HasActiveParent()) {
            $this->SendSetCommand('SetOperationMode', (string) $this->heatAutoModeFor('heating'));
            $this->LogMessage('Heating automation switched off: heating mode restored', KL_MESSAGE);
        }
    }

    private function heatAutoPublish(string $state, string $reason, array $params, array $values)
    {
        $fault = (bool) $this->ReadAttributeBoolean('HeatAutoFault');
        $text = $this->heatAutoReasonText($fault ? 'fault' : $reason, $params);
        $this->WriteAttributeString('HeatAutoLast', json_encode([
            'reasonCode' => $reason,
            'params'     => $params,
            'values'     => $values,
            'text'       => $text,
            'at'         => time()
        ]));
        $stateID = @$this->GetIDForIdent('HeatAuto_State');
        if ($stateID !== false && $state !== '') {
            $this->SetValue('HeatAuto_State', ['off' => 0, 'heating' => 1, 'cooling' => 2, 'blocked' => 3][$state]);
        }
        $reasonID = @$this->GetIDForIdent('HeatAuto_Reason');
        if ($reasonID !== false && GetValue($reasonID) !== $text) {
            $this->SetValue('HeatAuto_Reason', $text);
        }
    }

    private function heatAutoNumber($value): string
    {
        $separator = $this->Translate('decimal-separator');
        return number_format((float) $value, 1, strlen($separator) === 1 ? $separator : '.', '');
    }

    private function heatAutoReasonText(string $code, array $params): string
    {
        $n = fn ($key) => $this->heatAutoNumber($params[$key] ?? 0);
        $shortHours = (int) $this->ReadPropertyInteger('HeatAutoMeanShortHours');
        $longHours = (int) $this->ReadPropertyInteger('HeatAutoMeanLongHours');
        switch ($code) {
            case 'price_start':
                $text = sprintf($this->Translate('Price block: the current price %s ct/kWh is among the most expensive (from %s ct/kWh) - heating paused until %s at the latest.'), $n('price'), $n('threshold'), date('H:i', (int) ($params['until'] ?? 0)));
                if (($params['batterySource'] ?? '') === 'ems' && isset($params['avoidedKwh'])) {
                    $text .= ' ' . (isset($params['avgPriceCt'])
                        ? sprintf($this->Translate('According to EMS this avoids about %s kWh grid import at around %s ct/kWh.'), $n('avoidedKwh'), $n('avgPriceCt'))
                        : sprintf($this->Translate('According to EMS this avoids about %s kWh grid import.'), $n('avoidedKwh')));
                }
                return $text;
            case 'price_block':
                return sprintf($this->Translate('Price block active until %s at the latest (price %s ct/kWh).'), date('H:i', (int) ($params['until'] ?? 0)), $n('price'));
            case 'price_end':
                return $this->Translate('Price block ended: the price is no longer high - heating on.');
            case 'price_limit':
                return $this->Translate('Price block ended: maximum duration reached - heating on.');
            case 'price_comfort':
                return $this->Translate('Price block ended: the rooms are getting too cold - heating on.');
            case 'price_battery':
                return ($params['batterySource'] ?? '') === 'ems'
                    ? $this->Translate('Price block ended: according to EMS no grid import is expected any more - heating on.')
                    : $this->Translate('Price block ended: the battery now covers the load - heating on.');
            case 'manual':
                return sprintf($this->Translate('Operating mode was changed from outside - the automation waits for the lock time (up to %s h).'), $n('remaining'));
            case 'inactive':
                return $this->Translate('Automation is switched off - the operating mode is left unchanged.');
            case 'fault':
                return $this->Translate('The heat pump does not take over the operating mode - please check the unit and the MQTT connection.');
            case 'no_data':
                return $this->Translate('No current outside temperature available - heating stays on for safety.');
            case 'frost':
                return $this->Translate('Frost protection active - heating on.');
            case 'cold':
                return sprintf($this->Translate('Outside mean %s °C (%d h) is below the switch-on threshold %s °C - heating on.'), $n('meanShort'), $shortHours, $n('on'));
            case 'warm':
                return sprintf($this->Translate('Outside means %s °C (%d h) and %s °C (%d h) are above the switch-off threshold %s °C - heating off.'), $n('meanShort'), $shortHours, $n('meanLong'), $longHours, $n('off'));
            case 'room_cold':
                return sprintf($this->Translate('Rooms too cold (mean %s °C, minimum %s °C) - heating on.'), $n('room'), $n('roomMin'));
            case 'room_warm':
                return sprintf($this->Translate('Rooms warm enough (mean %s °C, minimum %s °C) - heating off.'), $n('room'), $n('roomMin'));
            case 'keep_heating':
                return sprintf($this->Translate('Outside mean %s °C is between the thresholds - heating stays on.'), $n('meanShort'));
            case 'keep_off':
                return sprintf($this->Translate('Outside mean %s °C is between the thresholds - heating stays off.'), $n('meanShort'));
            case 'keep_cooling':
            case 'cooling':
                return $this->Translate('Cooling continues.');
            case 'cool_start':
                return sprintf($this->Translate('Rooms too warm (mean %s °C, limit %s °C), dew point safe - cooling on.'), $n('room'), $n('coolRoom'));
            case 'cool_end':
                return $this->Translate('Cooling ended.');
            case 'cool_blocked':
                return $this->Translate('Rooms are too warm, but cooling is not allowed: dew point or cooling curve unknown, or the cooling target would fall below the dew point.');
            case 'dew_stop':
                return $this->Translate('Cooling stopped: the flow temperature would fall below the dew point.');
            case 'hold':
                $names = ['heating' => 'heating', 'off' => 'heating off', 'cooling' => 'cooling'];
                return sprintf($this->Translate('Lock time active: switching to "%s" is possible in %s h.'), $this->Translate($names[$params['wanted'] ?? 'heating'] ?? 'heating'), $n('remaining'));
        }
        return $code;
    }

    /** Zeilen "Raeume" und "Feuchte" fuer das Konfigurationsformular: was gilt tatsaechlich (🔗 automatisch / ✏️ eigen / ℹ️ nichts). */
    private function heatAutoSourceStatusLines(): array
    {
        if (!$this->ReadPropertyBoolean('HeatAutoEnabled')) {
            return ['', ''];
        }
        $rooms = $this->heatAutoRooms();
        switch ($rooms['mode']) {
            case 'own':
                $roomsLine = sprintf($this->Translate('✏️ Your own room selection: %d rooms with a valid value (mean %s °C).'), $rooms['count'], $this->heatAutoNumber($rooms['mean'] ?? 0));
                break;
            case 'auto':
                $roomsLine = sprintf($this->Translate('🔗 Rooms found automatically via Raumstruktur: %d rooms with a valid value (median %s °C).'), $rooms['count'], $this->heatAutoNumber($rooms['mean'] ?? 0));
                break;
            case 'off':
                $roomsLine = $this->Translate('ℹ️ Rooms are switched off - only the outside temperature decides.');
                break;
            default:
                $roomsLine = $this->Translate('ℹ️ No rooms: without your own selection and without Raumstruktur (at least three rooms with a temperature sensor) only the outside temperature decides.');
        }
        $humidity = $this->heatAutoHumidity($rooms['max']);
        $dew = $humidity['dewC'] === null ? '' : ' → ' . sprintf($this->Translate('dew point %s °C'), $this->heatAutoNumber($humidity['dewC']));
        if ($humidity['count'] === 0) {
            $humidityLine = $humidity['mode'] === 'none'
                ? $this->Translate('ℹ️ No humidity or dew point source found - select your own below, otherwise cooling stays off.')
                : $this->Translate('⚠️ The humidity or dew point sources currently have no valid value - cooling stays off.');
        } elseif ($humidity['mode'] === 'auto') {
            $humidityLine = sprintf($this->Translate('🔗 Humidity found automatically: %d sensors, highest value %s %%'), $humidity['count'], $this->heatAutoNumber($humidity['rh'] ?? 0)) . $dew . '.';
        } else {
            $humidityLine = $humidity['rh'] === null
                ? $this->Translate('✏️ Your own dew point variable') . $dew . '.'
                : sprintf($this->Translate('✏️ Your own humidity variables: highest value %s %%'), $this->heatAutoNumber($humidity['rh'])) . $dew . '.';
        }
        return [$roomsLine, $humidityLine];
    }

    /** Preislage und Sperr-Zaehler fuer GetHeatingAutomation() (immer vorhanden, 'enabled' = Preis-Sperre eingeschaltet). */
    private function heatAutoPriceInfo(): array
    {
        $enabled = $this->ReadPropertyBoolean('HeatAutoPriceBlock');
        $price = $enabled ? $this->heatAutoPrice(time()) : ['mode' => 'off', 'expensive' => null, 'price' => null, 'threshold' => null, 'median' => null, 'until' => 0];
        $battery = $enabled && $price['expensive'] === true ? $this->heatAutoBatteryCheck(false) : ['covers' => false, 'source' => 'none', 'avoidedKwh' => null, 'avgPriceCt' => null];
        $state = (string) $this->ReadAttributeString('HeatAutoState');
        return [
            'enabled'          => $enabled,
            'source'           => $price['mode'],
            'nowCtKwh'         => $price['price'],
            'thresholdCtKwh'   => $price['threshold'],
            'medianCtKwh'      => $price['median'],
            'expensive'        => $price['expensive'],
            'blocksToday'      => (string) $this->ReadAttributeString('HeatAutoBlocksDay') === date('Y-m-d') ? (int) $this->ReadAttributeInteger('HeatAutoBlocksToday') : 0,
            'blockedSince'     => $state === 'blocked' ? (int) $this->ReadAttributeInteger('HeatAutoBlockStart') : 0,
            'blockWindows'     => $this->heatAutoBlockLog(time()),
            'batteryCoversLoad' => $battery['covers'],
            'batterySource'    => $battery['source'],
            'avoidedImportKwh' => $battery['avoidedKwh'],
            'importPriceCt'    => $battery['avgPriceCt']
        ];
    }

    /** Zeile "Preis" fuer das Konfigurationsformular. */
    private function heatAutoPriceStatusLine(): string
    {
        if (!$this->ReadPropertyBoolean('HeatAutoEnabled') || !$this->ReadPropertyBoolean('HeatAutoPriceBlock')) {
            return '';
        }
        $price = $this->heatAutoPrice(time());
        switch ($price['mode']) {
            case 'tibber':
                $source = $this->Translate('🔗 Price curve from Tibber Grid Rewards');
                break;
            case 'spot':
                $source = $this->Translate('🔗 Price curve from the Börsenpreis module');
                break;
            case 'variable':
                $source = $this->Translate('✏️ Your own price variable');
                break;
            default:
                return $this->Translate('ℹ️ No price source found (Tibber Grid Rewards, Börsenpreis) - select your own price variable below, otherwise there is no price block.');
        }
        if ($price['price'] === null) {
            return $source . ': ' . $this->Translate('the price situation cannot be judged yet (too little price data).');
        }
        return $source . sprintf($this->Translate(': now %s ct/kWh, high from %s ct/kWh (median %s ct/kWh) - %s.'),
            $this->heatAutoNumber($price['price']), $this->heatAutoNumber($price['threshold']), $this->heatAutoNumber($price['median']),
            $price['expensive'] ? $this->Translate('expensive now') : $this->Translate('not expensive now'));
    }

    /** Zeile "Batterie" fuer das Konfigurationsformular. */
    private function heatAutoBatteryStatusLine(): string
    {
        if (!$this->ReadPropertyBoolean('HeatAutoEnabled') || !$this->ReadPropertyBoolean('HeatAutoPriceBlock')) {
            return '';
        }
        $check = $this->heatAutoBatteryCheck(false);
        if ($check['source'] === 'ems') {
            return $this->Translate('🔗 Checked via EMS (PV forecast, battery plan, prices): ') . ($check['covers']
                ? $this->Translate('no grid import expected during a block, no price block.')
                : $this->Translate('grid import would arise, the price block applies.'));
        }
        if ((float) $this->ReadPropertyFloat('HeatAutoBatteryCapacityKwh') <= 0) {
            return $this->Translate('ℹ️ No battery capacity entered - the price block applies even if a battery could carry the load.');
        }
        $soc = $this->heatAutoBatterySoc();
        if ($soc === null) {
            return $this->Translate('⚠️ Battery capacity entered, but no state of charge found (InverterHub or own variable) - the price block applies.');
        }
        return sprintf($this->Translate('✅ Battery at %s %%: %s.'), $this->heatAutoNumber($soc), $check['covers'] ? $this->Translate('it carries the heat pump during a block, no price block') : $this->Translate('not enough reserve, the price block applies'));
    }

    /** Zeile fuer das Konfigurationsformular. */
    private function heatAutoStatusLine(): array
    {
        if (!$this->ReadPropertyBoolean('HeatAutoEnabled')) {
            return [$this->Translate('ℹ️ Heating automation is not used. Enable it below.'), -1];
        }
        $last = json_decode((string) $this->ReadAttributeString('HeatAutoLast'), true);
        if (!is_array($last) || !isset($last['text'])) {
            return [$this->Translate('ℹ️ Heating automation enabled, waiting for the first evaluation (every 15 minutes).'), -1];
        }
        $icon = $this->ReadAttributeBoolean('HeatAutoFault') ? '⚠️ ' : '✅ ';
        return [$icon . (string) $last['text'], $this->ReadAttributeBoolean('HeatAutoFault') ? 0xC0392B : 0x2E8B3D];
    }

    /** API-Feld => [Schrittweite, Einheit, Standardwert]; Standardwerte wie bei RegisterProperty in registerHeatingAutomation(). */
    private const HEATAUTO_META = [
        'heatMode'                => [1, '', 4],
        'outsideSourceVariableID' => [1, '', 0],
        'onBelowC'                => [0.5, '°C', 12.0],
        'offAboveC'               => [0.5, '°C', 16.0],
        'frostC'                  => [0.5, '°C', 5.0],
        'meanShortHours'          => [1, 'h', 24],
        'meanLongHours'           => [1, 'h', 48],
        'minHoldHours'            => [1, 'h', 12],
        'roomMinC'                => [0.5, '°C', 19.5],
        'roomHystK'               => [0.5, 'K', 1.5],
        'useRoom'                 => [null, '', true],
        'roomDelayHours'          => [0.25, 'h', 2.0],
        'excludeWords'            => [null, '', HeishaHeatingAutomation::DEFAULT_EXCLUDE_WORDS],
        'priceBlockEnabled'       => [null, '', false],
        'priceBlockMaxHours'      => [1, 'h', 2],
        'priceBlocksPerDay'       => [1, '', 2],
        'priceMinSpreadCt'        => [0.5, 'ct/kWh', 5.0],
        'priceRoomReserveK'       => [0.5, 'K', 1.0],
        'priceVariableID'         => [1, '', 0],
        'batteryCapacityKwh'      => [0.5, 'kWh', 0.0],
        'batteryReservePct'       => [1, '%', 20.0],
        'batterySocVariableID'    => [1, '', 0],
        'batteryLoadKw'           => [0.1, 'kW', 1.0],
        'coolingEnabled'          => [null, '', false],
        'coolRoomOnC'             => [0.5, '°C', 25.0],
        'coolOutsideMinC'         => [0.5, '°C', 20.0],
        'dewPointVariableID'      => [1, '', 0],
        'dewMarginK'              => [0.5, 'K', 2.0]
    ];

    private function heatAutoCurrentConfig(): array
    {
        $config = [];
        foreach (self::HEATAUTO_CONFIG as $field => [$property, $type]) {
            switch ($type) {
                case 'bool':
                    $config[$field] = (bool) $this->ReadPropertyBoolean($property);
                    break;
                case 'float':
                    $config[$field] = (float) $this->ReadPropertyFloat($property);
                    break;
                case 'string':
                    $config[$field] = (string) $this->ReadPropertyString($property);
                    break;
                default:
                    $config[$field] = (int) $this->ReadPropertyInteger($property);
            }
        }
        $config['roomVariableIDs'] = $this->heatAutoRoomIDs();
        $config['humidityVariableIDs'] = $this->heatAutoListIDs('HeatAutoHumidityVariables');
        return $config;
    }

    private function heatAutoRoomIDs(): array
    {
        return $this->heatAutoListIDs('HeatAutoRooms');
    }

    /** Variablen-IDs einer Listen-Eigenschaft (Spalte "Variable"). */
    private function heatAutoListIDs(string $property): array
    {
        $ids = [];
        $rows = json_decode((string) $this->ReadPropertyString($property), true);
        foreach (is_array($rows) ? $rows : [] as $row) {
            if ((int) ($row['Variable'] ?? 0) > 0) {
                $ids[] = (int) $row['Variable'];
            }
        }
        return $ids;
    }

    /** Pruefsumme der geltenden Einstellungen: aendert sich bei JEDER Aenderung, auch ueber das Formular. */
    private function heatAutoRevision(): int
    {
        return crc32(json_encode($this->heatAutoCurrentConfig()));
    }

    /**
     * Zustand und Einstellungen der Heizungs-Automatik (Vertrag heatpump, ab contractVersion 1.15).
     * Immer vorhanden. 'featureEnabled' sagt, ob die Funktion in dieser Instanz verwendet wird,
     * 'enabled' ist der Nutzerschalter der Automatik (Variable HeatAuto_Active), 'state' was sie
     * gerade eingestellt hat (heating|cooling|off|fault, null = laeuft nicht). Zeitstempel sind
     * Unix-Sekunden, 0 = nie bzw. sofort.
     * 'limits' nennt je Einstellung Grenzen, Schrittweite, Einheit und Standardwert (der Aufrufer
     * baut seine Eingabefelder daraus); die Pruefung geschieht trotzdem hier. 'configRevision'
     * gehoert zu SetHeatingAutomation (optimistische Sperre). 'rooms' zeigt die gewaehlten Raeume
     * mit Wert - sie werden im HeishaMon-Formular gepflegt.
     */
    public function GetHeatingAutomation(): array
    {
        $config = $this->heatAutoCurrentConfig();
        $limits = [];
        foreach (self::HEATAUTO_CONFIG as $field => [, $type, $min, $max]) {
            [$step, $unit, $default] = self::HEATAUTO_META[$field];
            $limits[$field] = ['type' => $type, 'min' => $min, 'max' => $max, 'step' => $step, 'unit' => $unit, 'default' => $default];
        }

        $roomSource = $this->heatAutoRoomSource();
        $humiditySource = $this->heatAutoHumiditySource();
        $roomStats = $this->heatAutoRooms();
        $humidity = $this->heatAutoHumidity($roomStats['max']);
        $rooms = [];
        foreach ($roomSource['ids'] as $id) {
            $parent = @IPS_GetParent($id);
            $rooms[] = [
                'id'     => $id,
                'label'  => trim(($parent ? (string) @IPS_GetName($parent) . ' – ' : '') . (string) @IPS_GetName($id)),
                'valueC' => $this->heatAutoReadNumber($id, 5, 45),
                'source' => $roomSource['mode']
            ];
        }
        $sources = [
            'rooms'    => ['mode' => $roomSource['mode'], 'ids' => $roomSource['ids']],
            'humidity' => ['mode' => $humiditySource['mode'], 'ids' => $humiditySource['ids'], 'valueRH' => $humidity['rh'], 'dewPointC' => $humidity['dewC']]
        ];

        $last = json_decode((string) $this->ReadAttributeString('HeatAutoLast'), true);
        $last = is_array($last) ? $last : [];
        $values = (array) ($last['values'] ?? []);
        $enabled = $this->ReadPropertyBoolean('HeatAutoEnabled');
        $state = (string) $this->ReadAttributeString('HeatAutoState');
        $since = (int) $this->ReadAttributeInteger('HeatAutoSince');
        $hold = (float) $this->ReadPropertyInteger('HeatAutoMinHoldHours');
        $holdHours = $state === 'heating' ? $hold : max(min(1.0, $hold), $hold / 4.0);
        $running = $enabled && $this->heatAutoIsActive() && in_array($state, HeishaHeatingAutomation::STATES, true);
        $lastError = (string) $this->ReadAttributeString('HeatAutoLastError');
        return [
            'featureEnabled'      => $enabled,
            'enabled'             => $enabled && $this->heatAutoIsActive(),
            'state'               => $running ? ($this->ReadAttributeBoolean('HeatAutoFault') ? 'fault' : $state) : null,
            'reasonCode'          => $last['reasonCode'] ?? null,
            'reason'              => $last['text'] ?? null,
            'outsideNowC'         => $values['outsideNowC'] ?? null,
            'outsideMeanShortC'   => $values['meanShortC'] ?? null,
            'outsideMeanLongC'    => $values['meanLongC'] ?? null,
            'roomMeanC'           => $values['roomMeanC'] ?? null,
            'roomMinC'            => $values['roomMinC'] ?? null,
            'dewPointC'           => $values['dewPointC'] ?? null,
            'lastSwitchAt'        => $running && $since > 0 ? $since : 0,
            'nextSwitchAllowedAt' => $running && $since > 0 ? ($state === 'blocked' ? $since + (int) $this->ReadPropertyInteger('HeatAutoPriceBlockMaxHours') * 3600 : $since + (int) round($holdHours * 3600)) : 0,
            'evaluatedAt'         => $last['at'] ?? 0,
            'lastError'           => $lastError === '' ? null : $lastError,
            'lastErrorAt'         => $lastError === '' ? 0 : (int) $this->ReadAttributeInteger('HeatAutoLastErrorAt'),
            'config'            => $config,
            'configRevision'    => $this->heatAutoRevision(),
            'limits'            => $limits,
            'rooms'             => $rooms,
            'sources'           => $sources,
            'price'             => $this->heatAutoPriceInfo()
        ];
    }

    /**
     * Einstellungen der Heizungs-Automatik aendern. $ConfigJson enthaelt beliebige Felder aus
     * GetHeatingAutomation()['config'] (Teil-Update: nur die genannten aendern sich) und optional
     * "enabled": true|false (Nutzerschalter der Automatik), "featureEnabled": true|false
     * (Funktion in dieser Instanz nutzen) sowie
     * "configRevision" (Wert aus Get; weicht er ab, wurde zwischenzeitlich anderswo geaendert und
     * es passiert nichts). Rueckgabe: ['ok' => bool, 'errors' => [['field','message'],...],
     * 'config' => geltende Einstellungen danach, 'configRevision' => neue Pruefsumme]. Bei jedem
     * Fehler wird NICHTS geaendert (kein Teil-Ergebnis), alle Fehler kommen gesammelt zurueck.
     */
    public function SetHeatingAutomation(string $ConfigJson): array
    {
        $errors = [];
        $fail = function (string $field, string $message) use (&$errors) {
            $errors[] = ['field' => $field, 'message' => $this->Translate($message)];
        };
        $input = json_decode($ConfigJson, true);
        if (!is_array($input) || $input === []) {
            $fail('', 'Expected a JSON object with at least one field');
            return $this->heatAutoSetResult($errors);
        }
        if (array_key_exists('configRevision', $input)) {
            if (!is_int($input['configRevision']) || $input['configRevision'] !== $this->heatAutoRevision()) {
                $fail('configRevision', 'The configuration was changed in the meantime - please reload it');
            }
            unset($input['configRevision']);
        }

        $changes = [];
        foreach ($input as $field => $value) {
            if ($field === 'enabled' || $field === 'featureEnabled') {
                if (!is_bool($value)) {
                    $fail($field, 'Value must be true or false');
                }
                continue;
            }
            if ($field === 'roomVariableIDs' || $field === 'humidityVariableIDs') {
                if (!is_array($value)) {
                    $fail($field, 'Value must be a list of variable IDs');
                    continue;
                }
                $rows = [];
                foreach ($value as $id) {
                    if (!is_int($id) || !@IPS_VariableExists($id)) {
                        $fail($field, 'A variable in the list does not exist');
                        continue 2;
                    }
                    $rows[] = ['Variable' => $id];
                }
                $changes[$field === 'roomVariableIDs' ? 'HeatAutoRooms' : 'HeatAutoHumidityVariables'] = ['string', json_encode($rows)];
                continue;
            }
            $definition = self::HEATAUTO_CONFIG[$field] ?? null;
            if ($definition === null) {
                $fail((string) $field, 'Unknown field');
                continue;
            }
            [$property, $type, $min, $max] = $definition;
            if ($type === 'bool') {
                if (!is_bool($value)) {
                    $fail($field, 'Value must be true or false');
                    continue;
                }
                $changes[$property] = ['bool', $value];
                continue;
            }
            if ($type === 'string') {
                if (!is_string($value) || strlen($value) > 500) {
                    $fail($field, 'Value must be text of at most 500 characters');
                    continue;
                }
                $changes[$property] = ['string', trim($value)];
                continue;
            }
            if (!is_int($value) && !($type === 'float' && is_float($value))) {
                $fail($field, $type === 'float' ? 'Value must be a number' : 'Value must be a whole number');
                continue;
            }
            if (($min !== null && $value < $min) || ($max !== null && $value > $max)) {
                $fail($field, 'Value is outside the allowed range');
                continue;
            }
            if ($field === 'heatMode' && !in_array($value, [4, 6], true)) {
                $fail($field, 'Value must be 4 or 6');
                continue;
            }
            if (substr($field, -10) === 'VariableID' && $value > 0 && !@IPS_VariableExists((int) $value)) {
                $fail($field, 'The variable does not exist');
                continue;
            }
            $changes[$property] = [$type, $type === 'float' ? (float) $value : $value];
        }

        //Zusammenhaengende Grenzen gegen die kuenftigen Gesamtwerte pruefen
        $future = fn ($property, $type) => array_key_exists($property, $changes) ? $changes[$property][1]
            : ($type === 'float' ? $this->ReadPropertyFloat($property) : $this->ReadPropertyInteger($property));
        if ($future('HeatAutoOffAboveC', 'float') < $future('HeatAutoOnBelowC', 'float') + 1) {
            $fail('offAboveC', 'The switch-off threshold must be at least 1 K above the switch-on threshold');
        }
        if ($future('HeatAutoFrostC', 'float') >= $future('HeatAutoOnBelowC', 'float')) {
            $fail('frostC', 'The frost threshold must be below the switch-on threshold');
        }
        if ($future('HeatAutoMeanLongHours', 'int') < $future('HeatAutoMeanShortHours', 'int')) {
            $fail('meanLongHours', 'The long mean must not be shorter than the short mean');
        }
        if ($errors !== []) {
            return $this->heatAutoSetResult($errors);
        }

        $applyChanges = false;
        foreach ($changes as $property => [$type, $value]) {
            switch ($type) {
                case 'bool':
                    $current = $this->ReadPropertyBoolean($property);
                    break;
                case 'float':
                    $current = $this->ReadPropertyFloat($property);
                    break;
                case 'string':
                    $current = $this->ReadPropertyString($property);
                    break;
                default:
                    $current = $this->ReadPropertyInteger($property);
            }
            if ($current !== $value) {
                IPS_SetProperty($this->InstanceID, $property, $value);
                $applyChanges = true;
            }
        }
        if (array_key_exists('featureEnabled', $input) && $input['featureEnabled'] !== $this->ReadPropertyBoolean('HeatAutoEnabled')) {
            IPS_SetProperty($this->InstanceID, 'HeatAutoEnabled', $input['featureEnabled']);
            $applyChanges = true;
        }
        if ($applyChanges) {
            IPS_ApplyChanges($this->InstanceID);
        }
        $featureNow = array_key_exists('featureEnabled', $input) ? $input['featureEnabled'] : $this->ReadPropertyBoolean('HeatAutoEnabled');
        if (array_key_exists('enabled', $input) && $featureNow) {
            $this->RequestAction('HeatAuto_Active', $input['enabled']);
        }
        return $this->heatAutoSetResult([]);
    }

    private function heatAutoSetResult(array $errors): array
    {
        //Grund der letzten verworfenen Aenderung (GetHeatingAutomation()['lastError']), leer nach Erfolg
        $this->WriteAttributeString('HeatAutoLastError', implode('; ', array_map(
            fn ($e) => ($e['field'] !== '' ? $e['field'] . ': ' : '') . $e['message'],
            $errors
        )));
        $this->WriteAttributeInteger('HeatAutoLastErrorAt', $errors === [] ? 0 : time());
        return [
            'ok'             => $errors === [],
            'errors'         => $errors,
            'config'         => $this->heatAutoCurrentConfig(),
            'configRevision' => $this->heatAutoRevision()
        ];
    }

    /**
     * Wert der Heiz-/Kuehlanforderung: -5..+5 = Verschiebung, ab 20 = direkte Vorlauf-Solltemperatur,
     * alles andere (oder nie empfangen) = unbekannt.
     */
    private function readShift(string $prefix, string $mode): array
    {
        //Grenzen und Voreinstellungen gehoeren zum Vertrag: Aufrufer bauen Regler und Schnellwahl daraus, ohne eigene
        //Zahlen (ECO = -5, Normal = 0, Komfort = +5 - die Verschiebung der Heiz-/Kuehlanforderung in K)
        $limits = ['minC' => self::SHIFT_MIN_C, 'maxC' => self::SHIFT_MAX_C, 'presets' => ['eco' => self::SHIFT_MIN_C, 'normal' => 0, 'comfort' => self::SHIFT_MAX_C]];
        $variableID = $this->idForIdent($prefix . '_' . $mode . '_Request_Temp');
        if ($variableID === 0) {
            return ['mode' => null, 'valueC' => null] + $limits;
        }
        $value = (int) GetValue($variableID);
        if ($value >= self::SHIFT_MIN_C && $value <= self::SHIFT_MAX_C) {
            return ['mode' => 'shift', 'valueC' => $value] + $limits;
        }
        if ($value >= 20) {
            return ['mode' => 'direct', 'valueC' => $value] + $limits;
        }
        return ['mode' => null, 'valueC' => null] + $limits;
    }

    private const SHIFT_MIN_C = -5;
    private const SHIFT_MAX_C = 5;

    /**
     * Heizkurve einer Zone/eines Modus setzen (zone 'z1'|'z2', mode 'heat'|'cool'). Immer alle
     * vier Punkte zusammen. true heisst NUR: Zone vorhanden, Werte plausibel, MQTT-Befehl
     * abgeschickt - HeishaMon quittiert Set-Befehle nicht, ob die Anlage die Kurve uebernommen
     * hat, zeigt erst das spaetere Zuruecklesen (GetHeatingCurve). Ungueltige Eingabe oder nicht
     * vorhandene Zone 2 liefert false, keine Exception. Die Bereichsgrenze -50..100 °C schuetzt
     * nur vor Unsinn/Byte-Ueberlauf in der Firmware (Wert+128), es sind NICHT die echten
     * Panasonic-Grenzen.
     */
    public function SetHeatingCurve(string $Zone, string $Mode, int $TargetHighC, int $TargetLowC, int $OutsideHighC, int $OutsideLowC): bool
    {
        if (!in_array($Zone, ['z1', 'z2'], true) || !in_array($Mode, ['heat', 'cool'], true)) {
            return false;
        }
        foreach ([$TargetHighC, $TargetLowC, $OutsideHighC, $OutsideLowC] as $value) {
            if ($value < -50 || $value > 100) {
                return false;
            }
        }
        if (!$this->isCurveZoneActive($Zone) || (string) $this->ReadPropertyString('MQTTTopic') === '' || !$this->HasActiveParent()) {
            return false;
        }
        $zoneKey = $Zone === 'z1' ? 'zone1' : 'zone2';
        $this->SendSetCommand('SetCurves', json_encode([
            $zoneKey => [$Mode => [
                'target'  => ['high' => $TargetHighC, 'low' => $TargetLowC],
                'outside' => ['high' => $OutsideHighC, 'low' => $OutsideLowC]
            ]]
        ]));
        return true;
    }

    /**
     * Zone 2 gilt als aktiv, wenn Zones_State sie meldet (1 = nur Zone 2, 2 = beide); ohne
     * Zones_State-Meldung, wenn mindestens eine ihrer Kurvenvariablen empfangen wurde. Zone 1
     * ist aktiv, ausser Zones_State meldet ausdruecklich "nur Zone 2".
     */
    private function isCurveZoneActive(string $zone): bool
    {
        $stateID = $this->idForIdent('Zones_State');
        $state = $stateID === 0 ? -1 : (int) GetValue($stateID);
        if ($zone === 'z1') {
            return $state !== 1;
        }
        if ($state === 1 || $state === 2) {
            return true;
        }
        if ($state === 0) {
            return false;
        }
        foreach (['Heat', 'Cool'] as $mode) {
            foreach (['Target_High', 'Target_Low', 'Outside_High', 'Outside_Low'] as $point) {
                if ($this->idForIdent('Z2_' . $mode . '_Curve_' . $point . '_Temp') !== 0) {
                    return true;
                }
            }
        }
        return false;
    }

    private function readCurve(string $prefix, string $mode): ?array
    {
        $curve = [];
        foreach (['targetHighC' => 'Target_High', 'targetLowC' => 'Target_Low', 'outsideHighC' => 'Outside_High', 'outsideLowC' => 'Outside_Low'] as $field => $point) {
            $variableID = $this->idForIdent($prefix . '_' . $mode . '_Curve_' . $point . '_Temp');
            if ($variableID === 0) {
                return null;
            }
            $curve[$field] = (int) GetValue($variableID);
        }
        return $curve;
    }

    private function maintainTopicVariable(string $ident, string $subTopic, array $definition, bool $refreshOnly = false)
    {
        $variableID = @$this->GetIDForIdent($ident);
        //Im Normalfall (Empfang) nur einmal anlegen, nicht bei jeder Nachricht;
        //beim Auffrischen (ApplyChanges) nur bestehende Variablen aktualisieren
        if (($variableID !== false) != $refreshOnly) {
            return;
        }

        $presentation = $this->buildPresentation($definition);

        //Bestehende Variablen: Darstellung gehoert dem Nutzer, nur ungueltige Staende werden einmalig repariert
        if ($refreshOnly) {
            if ($this->repairPresentation($variableID, $this->variableTypeOfKind($definition['kind']), $presentation) && array_key_exists('set', $definition)) {
                $this->EnableAction($ident);
            }
            return;
        }

        $caption = $this->Translate($definition['cap']);
        $position = $this->getPositionMap()[$subTopic] ?? 0;

        switch ($definition['kind']) {
            case 'bool':
                $this->MaintainVariable($ident, $caption, VARIABLETYPE_BOOLEAN, $presentation, $position, true);
                break;
            case 'int':
            case 'enum':
                $this->MaintainVariable($ident, $caption, VARIABLETYPE_INTEGER, $presentation, $position, true);
                break;
            case 'float':
                $this->MaintainVariable($ident, $caption, VARIABLETYPE_FLOAT, $presentation, $position, true);
                break;
            default:
                $this->MaintainVariable($ident, $caption, VARIABLETYPE_STRING, $presentation, $position, true);
                break;
        }

        if (array_key_exists('set', $definition)) {
            $this->EnableAction($ident);
        }
    }

    /**
     * Wie MaintainVariable fuer die Berechnungs-Variablen (Float), aber ohne unnoetige
     * Schreibvorgaenge, wenn die Variable samt Darstellung bereits passt.
     */
    private function maintainCalculationVariable(string $ident, string $caption, array $presentation, int $position, bool $keep)
    {
        $variableID = @$this->GetIDForIdent($ident);
        if (!$keep && $variableID === false) {
            return;
        }
        if ($keep) {
            $this->maintainDefaultPresentation($ident, $caption, VARIABLETYPE_FLOAT, $presentation, $position);
            return;
        }
        $this->MaintainVariable($ident, $caption, VARIABLETYPE_FLOAT, $presentation, $position, false);
    }

    /**
     * SmartGrid-Modus (HeishaMon-Befehl SetSmartGridMode) - reiner Schreibbefehl ohne
     * Rueckmeldung von der Waermepumpe: setzt digital dieselben vier Betriebsarten, die
     * sonst ueber physische Trockenkontakte am Aussengeraet (natives "SG ready") geschaltet
     * werden. Voraussetzung an der Waermepumpe selbst: Service-Einstellung "Optional PCB" auf
     * Ja. Angezeigter Wert spiegelt nur den zuletzt gesendeten Befehl, keine Bestaetigung.
     */
    /**
     * Vereinheitlichte Betriebsart mit dem VERBUND-Enum des heatpump-Vertrags (SUITE.md):
     * 0=standby, 1=heating, 2=cooling, 3=dhw, 4=heating+dhw, 5=cooling+dhw, -1=unbekannt.
     * Modul-gepflegte, abgeleitete Variable (Praezedenzfall Power_Total) - jedes
     * Waermepumpen-Modul mappt seinen Hersteller-Enum selbst auf diese Werte, damit
     * Konsumenten (z.B. NRGDashboard) keine Herstellersemantik nachbauen muessen.
     */
    private function maintainOperatingModeNormVariable()
    {
        $options = [];
        foreach ([
            -1 => 'Unknown',
            0  => 'Standby',
            1  => 'Heating',
            2  => 'Cooling',
            3  => 'Hot water',
            4  => 'Heating + hot water',
            5  => 'Cooling + hot water'
        ] as $value => $optionCaption) {
            $options[] = [
                'Value'       => $value,
                'Caption'     => $this->Translate($optionCaption),
                'IconActive'  => false,
                'IconValue'   => '',
                'Color'       => -1
            ];
        }
        //Nur Anzeige, keine Variablenaktion: ENUMERATION waere dafuer nicht zulaessig (siehe displayOnlyOptionsPresentation)
        $presentation = $this->displayOnlyOptionsPresentation($options);
        $this->maintainDefaultPresentation('Operating_Mode_Norm', $this->Translate('Operating mode (standardized)'), VARIABLETYPE_INTEGER, $presentation, 1);
    }

    /**
     * Uebersetzt die Panasonic-Betriebsart (Operating_Mode_State, 0-8) in den Verbund-Enum.
     * Auto-Modi werden auf ihre aktuell aktive Richtung (Heizen/Kuehlen) abgebildet.
     */
    private function normalizeOperatingMode(int $raw): int
    {
        switch ($raw) {
            case 0: //Heat only
            case 2: //Auto (Heat)
                return 1;
            case 1: //Cool only
            case 7: //Auto (Cool)
                return 2;
            case 3: //DHW only
                return 3;
            case 4: //Heat + DHW
            case 6: //Auto (Heat) + DHW
                return 4;
            case 5: //Cool + DHW
            case 8: //Auto (Cool) + DHW
                return 5;
            default:
                return -1;
        }
    }

    private function maintainSmartGridModeVariable(bool $enabled)
    {
        $ident = 'SmartGridMode';
        $variableID = @$this->GetIDForIdent($ident);
        $options = [];
        foreach ([
            0 => 'Normal',
            1 => 'Increased capacity 1',
            2 => 'Heat pump and heater off',
            3 => 'Increased capacity 2'
        ] as $value => $optionCaption) {
            $options[] = [
                'Value'       => $value,
                'Caption'     => $this->Translate($optionCaption),
                'IconActive'  => false,
                'IconValue'   => '',
                'Color'       => -1
            ];
        }
        $presentation = ['PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION, 'OPTIONS' => json_encode($options)];
        if (!$enabled) {
            if ($variableID !== false) {
                $this->MaintainVariable($ident, $this->Translate('SmartGrid mode'), VARIABLETYPE_INTEGER, $presentation, 259, false);
            }
            return;
        }
        $this->maintainDefaultPresentation($ident, $this->Translate('SmartGrid mode'), VARIABLETYPE_INTEGER, $presentation, 259);
        $this->EnableAction($ident);
    }

    /**
     * Relais der grossen HeishaMon-Platine (gpio/relay/one bzw. .../two) - ebenfalls ein
     * reiner Schreibbefehl ohne Rueckmeldung, unabhaengig vom SmartGrid-Modus.
     */
    private function maintainRelayVariable(string $ident, string $caption, int $position, bool $enabled)
    {
        $variableID = @$this->GetIDForIdent($ident);
        //CAPTION_ON/CAPTION_OFF existieren laut SDK-Doku fuer VARIABLE_PRESENTATION_SWITCH nicht
        //(nur Icon-/Glow-Parameter) - bisher stillschweigend ignoriert, eine kommende strengere
        //Presentation-Validierung wuerde hart abbrechen (Tessie-Fund, per Doku gegengeprueft
        //16.09.2026). Eigene Ein-/Aus-Beschriftung ist mit SWITCH ohnehin nie darstellbar
        //gewesen, kein sichtbarer Verhaltensunterschied durch das Entfernen.
        $presentation = [
            'PRESENTATION' => VARIABLE_PRESENTATION_SWITCH
        ];
        if (!$enabled) {
            if ($variableID !== false) {
                $this->MaintainVariable($ident, $caption, VARIABLETYPE_BOOLEAN, $presentation, $position, false);
            }
            return;
        }
        $this->maintainDefaultPresentation($ident, $caption, VARIABLETYPE_BOOLEAN, $presentation, $position);
        $this->EnableAction($ident);
    }

    /**
     * Darstellung (Standard): Eine neue Variable bekommt die Standarddarstellung des Moduls. Eine bestehende
     * Variable wird NICHT angefasst - Name, Position und Darstellung liegen in der Hoheit des Nutzers und
     * wuerden sonst bei jedem Uebernehmen zurueckgesetzt (Store-Review Messwertrechner, SUITE.md Punkt 28).
     * Die einzige Ausnahme ist die einmalige Reparatur ungueltiger Staende, siehe repairPresentation().
     *
     * @return bool true, wenn die Variable neu angelegt wurde
     */
    private function maintainDefaultPresentation(string $ident, string $caption, int $type, array $presentation, int $position): bool
    {
        $variableID = @$this->GetIDForIdent($ident);
        if ($variableID === false) {
            $this->MaintainVariable($ident, $caption, $type, $presentation, $position, true);
            return true;
        }
        $this->repairPresentation($variableID, $type, $presentation);
        return false;
    }

    /**
     * Ob die einmalige Reparatur ungueltiger Darstellungen noch aussteht (nach einem Update des Moduls).
     * Neue Reparaturregeln brauchen eine hoehere PRESENTATION_SCHEMA und eine Regel in presentationNeedsRepair().
     */
    private function presentationRepairDue(): bool
    {
        return (int) $this->ReadAttributeInteger('PresentationSchema') < self::PRESENTATION_SCHEMA;
    }

    /**
     * Schreibt die Standarddarstellung auf eine BESTEHENDE Variable, aber nur, solange die einmalige Reparatur
     * aussteht und die vorhandene Darstellung ungueltig ist. Name und Position der Variable bleiben, wie der Nutzer
     * sie hat.
     */
    private function repairPresentation(int $variableID, int $type, array $presentation): bool
    {
        if (!$this->presentationRepairDue()) {
            return false;
        }
        $current = @IPS_GetVariablePresentation($variableID);
        if (!$this->presentationNeedsRepair($current, $presentation, $type)) {
            return false;
        }
        $object = IPS_GetObject($variableID);
        $ident = (string) ($object['ObjectIdent'] ?? '');
        if ($ident === '') {
            return false;
        }
        $this->MaintainVariable($ident, IPS_GetName($variableID), $type, $presentation, (int) ($object['ObjectPosition'] ?? 0), true);
        return true;
    }

    /**
     * Ungueltige Staende, die frueher Versionen dieses Moduls hinterlassen haben koennen. Alles andere (Symbol,
     * Farben, Nachkommastellen, Einheit, eigene Beschriftungen) ist Sache des Nutzers und bleibt.
     *  - keine Darstellung vorhanden
     *  - Wertanzeige auf einer Variable mit Aktion (die Konsole bricht ab)
     *  - Aufzaehlung auf einer Variable ohne Aktion (nicht speicherbar, Archiv nicht einschaltbar)
     *  - OPTIONS-Schluessel, die zur Darstellung nicht gehoeren (Color in der Wertanzeige, ColorActive/ColorValue
     *    in der Aufzaehlung, Icon)
     *  - Wertanzeige mit OPTIONS bei Integer/Float, wo Intervalle gemeint sind (wirkungslos)
     *  - Schieberegler, dessen Grenzen nicht zum Variablentyp passen
     *
     * @param mixed $current Rueckgabe von IPS_GetVariablePresentation()
     */
    private function presentationNeedsRepair($current, array $target, int $type): bool
    {
        $targetPresentation = strtoupper((string) ($target['PRESENTATION'] ?? ''));
        if (!is_array($current) || trim((string) ($current['PRESENTATION'] ?? '')) === '') {
            return $targetPresentation !== '';
        }
        $have = strtoupper((string) $current['PRESENTATION']);
        $valuePresentation = strtoupper(VARIABLE_PRESENTATION_VALUE_PRESENTATION);
        $enumeration = strtoupper(VARIABLE_PRESENTATION_ENUMERATION);
        $slider = strtoupper(VARIABLE_PRESENTATION_SLIDER);
        $targetNeedsAction = in_array($targetPresentation, [
            strtoupper(VARIABLE_PRESENTATION_SWITCH),
            strtoupper(VARIABLE_PRESENTATION_SLIDER),
            strtoupper(VARIABLE_PRESENTATION_ENUMERATION),
            strtoupper(VARIABLE_PRESENTATION_VALUE_INPUT)
        ], true);

        if ($have === $valuePresentation && $targetNeedsAction) {
            return true;
        }
        if ($have === $enumeration && !$targetNeedsAction) {
            return true;
        }

        $options = $current['OPTIONS'] ?? null;
        $options = is_string($options) ? json_decode($options, true) : $options;
        if (is_array($options) && count($options) > 0) {
            $allowed = $have === $enumeration
                ? ['Value', 'Caption', 'IconActive', 'IconValue', 'Color']
                : ['Value', 'Caption', 'IconActive', 'IconValue', 'ColorActive', 'ColorValue'];
            foreach ($options as $option) {
                if (is_array($option) && count(array_diff(array_keys($option), $allowed)) > 0) {
                    return true;
                }
            }
            if ($have === $valuePresentation && isset($target['INTERVALS']) && empty($current['INTERVALS_ACTIVE'])) {
                return true;
            }
        }

        if ($have === $slider && $targetPresentation === $slider) {
            foreach (['MIN', 'MAX', 'STEP_SIZE'] as $key) {
                if (!isset($current[$key])) {
                    return true;
                }
                if ($type === VARIABLETYPE_FLOAT ? !is_float($current[$key]) : !is_int($current[$key])) {
                    return true;
                }
            }
        }
        return false;
    }

    private function variableTypeOfKind(string $kind): int
    {
        switch ($kind) {
            case 'bool':
                return VARIABLETYPE_BOOLEAN;
            case 'int':
            case 'enum':
                return VARIABLETYPE_INTEGER;
            case 'float':
                return VARIABLETYPE_FLOAT;
            default:
                return VARIABLETYPE_STRING;
        }
    }

    /**
     * Klartext je Wert fuer ganzzahlige Variablen OHNE Variablenaktion. VARIABLE_PRESENTATION_ENUMERATION ist nur
     * fuer Variablen mit Aktion zulaessig: ohne sie laesst sich die Variable in der Konsole nicht mehr speichern
     * und das Archiv nicht einschalten (SUITE.md Stolperstein 9, 25.10.2026). Die OPTIONS der Wertanzeige wirken
     * aber nur bei Boolean und String - bei Integer/Float ignoriert Symcon sie still und zeigt die nackte Zahl
     * (Korrektur 26.10.2026, RoboHub live geprueft). Deshalb je Wert ein Intervall (Min = Max) mit Konstante.
     */
    private function displayOnlyOptionsPresentation(array $enumerationOptions): array
    {
        $intervals = [];
        foreach ($enumerationOptions as $option) {
            $intervals[] = [
                'IntervalMinValue' => $option['Value'],
                'IntervalMaxValue' => $option['Value'],
                'ConstantActive'   => true,
                'ConstantValue'    => $option['Caption'],
                'ConversionFactor' => 1,
                'PrefixActive'     => false,
                'SuffixActive'     => false,
                'DigitsActive'     => false,
                'IconActive'       => false,
                'IconValue'        => '',
                'ColorActive'      => false,
                'ColorValue'       => -1
            ];
        }
        return [
            'PRESENTATION'     => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'INTERVALS_ACTIVE' => true,
            'INTERVALS'        => json_encode($intervals)
        ];
    }

    private function buildPresentation(array $definition): array
    {
        switch ($definition['kind']) {
            case 'bool':
                if (array_key_exists('set', $definition)) {
                    //CAPTION_ON/CAPTION_OFF existieren bei VARIABLE_PRESENTATION_SWITCH laut
                    //SDK-Doku nicht (Tessie-Fund, gegengeprueft 16.09.2026) - eigene Ein-/Aus-
                    //Beschriftung fuer schaltbare bool-Werte geht nur ueber den nicht-settable
                    //Zweig unten (VALUE_PRESENTATION mit OPTIONS), dafuer gibt es bei SWITCH
                    //keine Entsprechung.
                    return [
                        'PRESENTATION' => VARIABLE_PRESENTATION_SWITCH
                    ];
                }
                return [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'OPTIONS'      => json_encode([
                        [
                            'Value'       => true,
                            'Caption'     => $this->Translate($definition['on'] ?? 'On'),
                            'IconActive'  => false,
                            'IconValue'   => '',
                            'ColorActive' => false,
                            'ColorValue'  => -1
                        ],
                        [
                            'Value'       => false,
                            'Caption'     => $this->Translate($definition['off'] ?? 'Off'),
                            'IconActive'  => false,
                            'IconValue'   => '',
                            'ColorActive' => false,
                            'ColorValue'  => -1
                        ]
                    ])
                ];

            case 'enum':
                //Zustands-Topics koennen laut HeishaMon-Doku -1 (unbekannt) liefern
                $options = [[
                    'Value'       => -1,
                    'Caption'     => $this->Translate('Unknown'),
                    'IconActive'  => false,
                    'IconValue'   => '',
                    'Color'       => -1
                ]];
                foreach ($definition['options'] as $value => $optionCaption) {
                    $options[] = [
                        'Value'       => $value,
                        'Caption'     => $this->Translate($optionCaption),
                        'IconActive'  => false,
                        'IconValue'   => '',
                        'Color'       => -1
                    ];
                }
                if (!array_key_exists('set', $definition)) {
                    return $this->displayOnlyOptionsPresentation($options);
                }
                return [
                    'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
                    'OPTIONS'      => json_encode($options)
                ];

            case 'int':
            case 'float':
                if (array_key_exists('set', $definition) && array_key_exists('min', $definition)) {
                    //Grenzen muessen zum Variablentyp passen (Float => float, Integer => int), sonst
                    //meldet Symcon beim Anlegen "Der Parameter MAX hat einen falschen Typ" (Store-Review)
                    $asType = $definition['kind'] === 'float' ? 'floatval' : 'intval';
                    return [
                        'PRESENTATION' => VARIABLE_PRESENTATION_SLIDER,
                        'MIN'          => $asType($definition['min']),
                        'MAX'          => $asType($definition['max']),
                        'STEP_SIZE'    => $asType($definition['step'] ?? 1),
                        'SUFFIX'       => $definition['suffix'] ?? '',
                        'DIGITS'       => $definition['digits'] ?? 0
                    ];
                }
                if (array_key_exists('set', $definition)) {
                    //Schaltbare Werte ohne festen Bereich brauchen die Eingabe-Darstellung;
                    //die reine Wertedarstellung kann keine Eingabe und laesst die Konsole
                    //mit "Unexpected presentation when trying to determine minimum" abstuerzen.
                    //DIGITS existiert bei VARIABLE_PRESENTATION_VALUE_INPUT laut SDK-Doku nicht
                    //(nur PREFIX/SUFFIX/MULTILINE) - bisher stillschweigend ignoriert, Tessie-Fund
                    //gegengeprueft 16.09.2026. Betrifft hier ausschliesslich kind=int-Felder ohne
                    //eigenes 'digits' (Default 0), also kein sichtbarer Unterschied durchs Entfernen.
                    return [
                        'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_INPUT,
                        'SUFFIX'       => $definition['suffix'] ?? ''
                    ];
                }
                return [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
                    'SUFFIX'       => $definition['suffix'] ?? '',
                    'DIGITS'       => $definition['digits'] ?? 0
                ];

            default:
                return [
                    'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION
                ];
        }
    }

    private function getDefinitionByIdent(string $ident): ?array
    {
        foreach (HeishaMonTopics::topics() as $subTopic => $definition) {
            if (HeishaMonTopics::identFromTopic($subTopic) == $ident) {
                return $definition;
            }
        }
        return null;
    }

    private function sendMQTT(string $topic, string $payload)
    {
        $data = [
            'DataID'           => '{043EA491-0325-4ADD-8FC2-A30C8EEB4D3F}',
            'PacketType'       => 3,
            'QualityOfService' => 0,
            'Retain'           => false,
            'Topic'            => $topic,
            'Payload'          => $payload
        ];
        $dataJSON = json_encode($data, JSON_UNESCAPED_SLASHES);
        $this->SendDebug(__FUNCTION__, $dataJSON, 0);
        $result = @$this->SendDataToParent($dataJSON);
        if ($result === false) {
            $lastError = error_get_last();
            $this->SendDebug(__FUNCTION__ . ' Error', $lastError['message'] ?? 'unknown', 0);
        }
    }
}
