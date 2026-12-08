<?php

declare(strict_types=1);

/**
 * Raumlogik (seit 1.48.0): welche Fuehler zaehlen fuer einen Raum, welche Variablen sind der Sollwert eines Thermostats, und was
 * folgt aus Raumtemperatur, Zieltemperatur und Sollwerten. Reine Rechenfunktionen ohne Zugriff auf Symcon, damit sie vollstaendig
 * pruefbar sind. Das Modul liest die Daten, diese Klasse entscheidet nichts ausser Vorschlaegen - geschrieben wird nirgends.
 */
class HeishaRoomAdvice
{
    /** Modul-GUID der Comet-WiFi-Thermostate (Ident "Setpoint" ist nur dort ein Thermostat-Sollwert, Raum-Instanzen nutzen denselben Namen). */
    public const COMETWIFI_THERMOSTAT_GUID = '{0F552C16-D685-4C9F-86C0-8D89E4BFD158}';

    /** Sollwert-Idents bekannter Thermostat-Anbindungen: Matter (Endpunktnummer davor), Z-Wave, Zigbee2MQTT. */
    private const SETPOINT_PATTERN = '/^(E\d+_Thermostat_OccupiedHeatingSetpoint|ThermostatSetPoint1|occupied_heating_setpoint|current_heating_setpoint)$/';

    /** Ab diesem Batteriestand (Prozent) gilt die Batterie als schwach. */
    public const BATTERY_LOW_PERCENT = 20;

    /** Sollwert-Unterschiede, die als "verschieden" gelten, und Mindestabstand zum Ziel fuer einen Stellvorschlag (K). */
    public const SPREAD_K = 1.0;
    public const SETPOINT_MARGIN_K = 0.4;

    /** Raumfuehrung nach Thermostaten (seit 1.49.0): Flaechenanteil zu kalter Raeume, ab dem angehoben bzw. bis zu dem gesenkt wird. */
    public const SHORT_SHARE_RAISE = 0.15;
    public const SHORT_SHARE_LOWER = 0.05;

    /** Ausserhalb dieses Bereichs gilt ein Thermostat-Sollwert nicht als Wunschtemperatur. */
    public const SETPOINT_MIN_C = 5.0;
    public const SETPOINT_MAX_C = 30.0;

    /**
     * Ziel eines Raums fuer die Raumfuehrung: sein Thermostat, aber nie ueber dem Ziel (ein voll aufgedrehtes Thermostat darf die
     * Vorlauftemperatur nicht hochtreiben); ohne Thermostat das Ziel. Von mehreren Thermostaten zaehlt das hoechste.
     *
     * @param array<int, ?float> $setpoints
     */
    public static function guidanceTarget(array $setpoints, float $target): float
    {
        $valid = array_filter($setpoints, fn ($v) => $v !== null && $v >= self::SETPOINT_MIN_C && $v <= self::SETPOINT_MAX_C);
        return $valid === [] ? $target : min($target, (float) max($valid));
    }

    /**
     * Schritt der Raumfuehrung nach Thermostaten: +1 anheben, -1 senken, 0 halten. Entscheidend ist der Flaechenanteil der Raeume,
     * die unter ihrem eigenen Ziel liegen - so zieht ein winziger Raum nicht das ganze Haus hoch. Raeume ohne Flaechenangabe
     * zaehlen mit der mittleren Flaeche der anderen.
     *
     * @param array<int, array{label: string, deviationK: float, area: float}> $rooms
     * @return array{step: int, share: float, short: string[]}
     */
    public static function guidanceStep(array $rooms, float $band): array
    {
        $known = array_filter(array_column($rooms, 'area'), fn ($a) => $a > 0);
        $fallback = $known === [] ? 1.0 : array_sum($known) / count($known);
        $total = 0.0;
        $cold = 0.0;
        $short = [];
        foreach ($rooms as $room) {
            $area = $room['area'] > 0 ? (float) $room['area'] : $fallback;
            $total += $area;
            if ($room['deviationK'] < -$band) {
                $cold += $area;
                $short[] = (string) $room['label'];
            }
        }
        if ($total <= 0) {
            return ['step' => 0, 'share' => 0.0, 'short' => []];
        }
        $share = $cold / $total;
        $step = $share >= self::SHORT_SHARE_RAISE ? 1 : ($share <= self::SHORT_SHARE_LOWER ? -1 : 0);
        return ['step' => $step, 'share' => $share, 'short' => $short];
    }

    public static function isSetpointIdent(string $ident, string $moduleID): bool
    {
        if ($ident === 'Setpoint') {
            return strcasecmp($moduleID, self::COMETWIFI_THERMOSTAT_GUID) === 0;
        }
        return preg_match(self::SETPOINT_PATTERN, $ident) === 1;
    }

    /**
     * Zustand eines Thermostats aus den Variablen seiner Instanz.
     *
     * @param array<string, mixed> $values Ident => Wert
     * @return array{reachable: ?bool, batteryLow: ?bool}
     */
    public static function thermostatHealth(array $values): array
    {
        $reachable = null;
        $low = null;
        foreach ($values as $ident => $value) {
            if ($ident === 'Reachable') {
                $reachable = (bool) $value;
            } elseif ($ident === 'BatteryLow' || $ident === 'BatteryLowVariable' || $ident === 'battery_low'
                || preg_match('/^E\d+_PowerSource_BatReplacementNeeded$/', (string) $ident)) {
                $low = ($low === true) || (bool) $value;
            } elseif ($ident === 'Battery' || $ident === 'BatteryVariable' || $ident === 'battery'
                || preg_match('/^E\d+_PowerSource_BatPercentRemaining$/', (string) $ident)) {
                if (is_numeric($value) && (float) $value >= 0 && (float) $value <= self::BATTERY_LOW_PERCENT) {
                    $low = true;
                } elseif ($low === null) {
                    $low = false;
                }
            }
        }
        return ['reachable' => $reachable, 'batteryLow' => $low];
    }

    /**
     * Raum ausgenommen? Was die Raumstruktur ausdruecklich weiss (Aussenbereich, keine Heizflaeche, unbeheizt) gilt vor Namenswoertern;
     * ein Raum mit eingetragener Heizflaeche bleibt, auch wenn sein Name ein Ausschlusswort enthaelt.
     */
    public static function excludedByStructure(array $room): ?bool
    {
        if (($room['outdoor'] ?? null) === true || ($room['heatingSurface'] ?? '') === 'none' || ($room['heated'] ?? null) === false) {
            return true;
        }
        if (in_array($room['heatingSurface'] ?? '', ['floor', 'radiator', 'floor_radiator', 'other'], true) || ($room['heated'] ?? null) === true) {
            return false;
        }
        return null;
    }

    /**
     * Fuehler eines Raums.
     *
     * Reihenfolge: (1) vom Nutzer in der Raumstruktur eingetragene Liste, (2) sein fuehrender Fuehler, ergaenzt um weitere Fuehler
     * derselben Guete, (3) die besten gefundenen Fuehler. Fuehler, die in einem Thermostat sitzen (am Heizkoerper, zu warm), zaehlen
     * nur, wenn es keine anderen gibt.
     *
     * @param array<int, array{id: int, rank: int, thermostat: bool}> $candidates
     * @param int[] $listed
     * @return int[]
     */
    public static function pickSensors(array $candidates, int $leading, array $listed): array
    {
        $listed = array_values(array_unique(array_filter(array_map('intval', $listed))));
        if ($listed !== []) {
            return $listed;
        }
        $pool = array_values(array_filter($candidates, fn ($c) => !$c['thermostat']));
        if ($pool === []) {
            $pool = array_values($candidates);
        }
        $best = [];
        if ($pool !== []) {
            $rank = min(array_column($pool, 'rank'));
            foreach ($pool as $c) {
                if ($c['rank'] === $rank) {
                    $best[] = (int) $c['id'];
                }
            }
        }
        if ($leading > 0) {
            return in_array($leading, $best, true) ? array_values(array_unique($best)) : [$leading];
        }
        return array_values(array_unique($best));
    }

    /**
     * Vorschlag fuer einen Raum.
     *
     * @param array<int, array{name: string, setpoint: ?float, reachable: ?bool, batteryLow: ?bool}> $thermostats
     * @param ?float $daySetpoint hoechster Sollwert der letzten 24 Stunden (damit ein Wochenprogramm mit Nachtabsenkung nicht stoert)
     * @return array{state: string, action: string, setpointC: ?float, offline: string[], battery: string[], spread: bool}
     */
    public static function advise(float $mean, float $target, float $band, array $thermostats, ?float $daySetpoint): array
    {
        $offline = [];
        $battery = [];
        $setpoints = [];
        foreach ($thermostats as $t) {
            if (($t['reachable'] ?? null) === false) {
                $offline[] = (string) $t['name'];
                continue;
            }
            if (($t['batteryLow'] ?? null) === true) {
                $battery[] = (string) $t['name'];
            }
            if ($t['setpoint'] !== null) {
                $setpoints[] = (float) $t['setpoint'];
            }
        }
        $spread = count($setpoints) > 1 && max($setpoints) - min($setpoints) >= self::SPREAD_K;
        $state = $mean < $target - $band ? 'cold' : ($mean > $target + $band ? 'warm' : 'ok');
        $action = 'none';
        $setpoint = null;
        if ($state !== 'ok' && $setpoints !== []) {
            $day = $daySetpoint ?? max($setpoints);
            if ($state === 'cold') {
                if ($day < $target - self::SETPOINT_MARGIN_K) {
                    $action = 'raiseSetpoint';
                    $setpoint = $target;
                } else {
                    $action = 'checkHeat';
                }
            } elseif ($day > $target + self::SETPOINT_MARGIN_K) {
                $action = 'lowerSetpoint';
                $setpoint = $target;
            } else {
                $action = 'checkValve';
            }
        }
        return ['state' => $state, 'action' => $action, 'setpointC' => $setpoint, 'offline' => $offline, 'battery' => $battery, 'spread' => $spread];
    }
}
