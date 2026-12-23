<?php

declare(strict_types=1);

/**
 * Adresse und Firmware der HeishaMon-Platine (seit 1.50.0).
 *
 * Adresse: Die Platine veroeffentlicht bei jeder MQTT-Verbindung <Basistopic>/ip (retained). Neustart-Waechter,
 * Regelwerk-Upload und Firmware-Aufspielen haengen damit nicht mehr an einer von Hand eingetragenen Adresse, die
 * der Router unbemerkt aendern kann (Anlass 23.12.2026: eingetragen .16, Platine auf .97, Waechter wirkungslos).
 *
 * Firmware: neueste Veroeffentlichung von heishamon/HeishaMon auf GitHub. Aufgespielt wird wie auf der
 * Firmware-Seite der Platine (POST /firmware, Felder "md5" und "firmware"). Eine falsche Datei macht die Platine
 * unbrauchbar (Rettung nur per Kabel), deshalb wird nur geschrieben, wenn Platinentyp, Pruefsummen und
 * Dateikopf zusammenpassen.
 */
trait HeishaFirmwareUpdate
{
    private function registerFirmwareUpdate()
    {
        $this->RegisterPropertyBoolean('FirmwareCheck', false);
        $this->RegisterAttributeString('BoardIP', '');
        $this->RegisterAttributeString('BoardType', '');
        $this->RegisterAttributeString('FirmwareLatest', '');
        $this->RegisterAttributeInteger('FirmwareBusyUntil', 0);
        $this->RegisterTimer('FirmwareCheck', 0, 'HEISHA_CheckFirmware($_IPS[\'TARGET\']);');
    }

    private function maintainFirmwareUpdate()
    {
        if (!$this->ReadPropertyBoolean('FirmwareCheck')) {
            $this->SetTimerInterval('FirmwareCheck', 0);
            if ($this->idForIdent('FirmwareUpdate') !== 0) {
                $this->MaintainVariable('FirmwareUpdate', $this->Translate('Firmware update'), VARIABLETYPE_STRING, '', 3006, false);
                $this->maintainLinkTree();
            }
            return;
        }
        if ($this->maintainDefaultPresentation('FirmwareUpdate', $this->Translate('Firmware update'), VARIABLETYPE_STRING, [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION
        ], 3006)) {
            $this->maintainLinkTree();
        }
        $this->refreshFirmwareVariable();
        //Faellige Pruefung nach einer Minute nachholen, sonst zum naechsten faelligen Zeitpunkt
        $due = (int) ($this->firmwareState()['checked'] ?? 0) + 86400 - time();
        $this->SetTimerInterval('FirmwareCheck', max(60, min(86400, $due)) * 1000);
    }

    // =================================================================
    // Adresse der Platine
    // =================================================================

    private function receiveBoardIp(string $payload)
    {
        $ip = trim($payload);
        //Nur eine Adresse aus dem eigenen Netz uebernehmen
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
            || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE) !== false) {
            return;
        }
        if ($ip === (string) $this->ReadAttributeString('BoardIP')) {
            return;
        }
        $this->WriteAttributeString('BoardIP', $ip);
        $this->LogMessage(sprintf($this->Translate('The HeishaMon board reports the address %s.'), $ip), KL_MESSAGE);
        if ($this->ReadPropertyBoolean('RebootWatchdog')) {
            $this->SetTimerInterval('RebootWatchdog', 60000);
        }
    }

    /**
     * Adressen der Platine in der Reihenfolge, in der sie versucht werden. Ein eingetragener Hostname hat Vorrang;
     * sonst zaehlt zuerst die von der Platine gemeldete Adresse, die eingetragene bleibt als zweiter Versuch.
     */
    private function boardCandidates(): array
    {
        $entered = trim((string) $this->ReadPropertyString('DeviceIP'));
        $reported = (string) $this->ReadAttributeString('BoardIP');
        $list = ($entered !== '' && filter_var($entered, FILTER_VALIDATE_IP) === false) ? [$entered, $reported] : [$reported, $entered];
        return array_values(array_unique(array_filter($list, static function ($host) {
            return $host !== '';
        })));
    }

    private function boardAddressLine(): string
    {
        $entered = trim((string) $this->ReadPropertyString('DeviceIP'));
        $reported = (string) $this->ReadAttributeString('BoardIP');
        if ($reported !== '' && $entered !== '' && $entered !== $reported && filter_var($entered, FILTER_VALIDATE_IP) !== false) {
            return sprintf($this->Translate('⚠️ Entered is %1$s, but the board reports %2$s. The module uses the reported address first; please correct or clear the field.'), $entered, $reported);
        }
        if ($entered !== '' && filter_var($entered, FILTER_VALIDATE_IP) === false) {
            return sprintf($this->Translate('ℹ️ The module uses the entered name %s.'), $entered);
        }
        if ($reported !== '') {
            return sprintf($this->Translate('✅ The board reports the address %s. The field may stay empty.'), $reported);
        }
        if ($entered !== '') {
            return sprintf($this->Translate('ℹ️ The module uses the entered address %s. The board has not reported its own yet.'), $entered);
        }
        return $this->Translate('ℹ️ No address known yet: the board reports it at its next MQTT connection, or enter it here.');
    }

    // =================================================================
    // Firmware
    // =================================================================

    private static function firmwareNumber(string $version): string
    {
        return preg_match('/\d+(?:\.\d+)+/', $version, $m) === 1 ? $m[0] : '';
    }

    private function installedFirmware(): string
    {
        $id = $this->idForIdent('Stats_FirmwareVersion');
        return $id === 0 ? '' : self::firmwareNumber((string) GetValue($id));
    }

    private function firmwareState(): array
    {
        $state = json_decode((string) $this->ReadAttributeString('FirmwareLatest'), true);
        return is_array($state) ? $state : [];
    }

    private function refreshFirmwareVariable()
    {
        if ($this->idForIdent('FirmwareUpdate') === 0) {
            return;
        }
        $latest = (string) ($this->firmwareState()['version'] ?? '');
        $current = $this->installedFirmware();
        if ($latest === '' || $current === '') {
            $text = $this->Translate('not checked yet');
        } elseif (version_compare($latest, $current, '>')) {
            $text = sprintf($this->Translate('v%s available'), $latest);
        } else {
            $text = sprintf($this->Translate('up to date (v%s)'), $current);
        }
        $this->SetValue('FirmwareUpdate', $text);
    }

    private function firmwareStatusLine(): string
    {
        $types = ['ESP32' => $this->Translate('large board'), 'ESP8266' => $this->Translate('small board')];
        $current = $this->installedFirmware();
        $type = $types[(string) $this->ReadAttributeString('BoardType')] ?? '';
        $line = $current === ''
            ? $this->Translate('ℹ️ The board has not reported its firmware version yet.')
            : sprintf($this->Translate('Board firmware: v%s'), $current) . ($type !== '' ? ' (' . $type . ')' : '') . '.';
        $state = $this->firmwareState();
        $latest = (string) ($state['version'] ?? '');
        if ($latest === '') {
            return $line . ' ' . $this->Translate('GitHub has not been asked yet.');
        }
        $line .= ' ' . sprintf($this->Translate('Latest release: v%1$s (checked %2$s).'), $latest, date('d.m.Y H:i', (int) ($state['checked'] ?? 0)));
        if ($current !== '' && version_compare($latest, $current, '>')) {
            $line = '⬆️ ' . $line;
        }
        return $line;
    }

    private function buildFirmwareUpdateHint(): ?array
    {
        $latest = (string) ($this->firmwareState()['version'] ?? '');
        $current = $this->installedFirmware();
        if ($latest === '' || $current === '' || !version_compare($latest, $current, '>')) {
            return null;
        }
        return [
            'type'     => 'ExpansionPanel',
            'name'     => 'FirmwareUpdateHint',
            'expanded' => true,
            'caption'  => '⬆️ ' . sprintf($this->Translate('Firmware v%s is available for the HeishaMon board'), $latest),
            'items'    => [
                ['type' => 'Label', 'caption' => 'You can install it in the panel "Firmware of the HeishaMon board".']
            ]
        ];
    }

    /**
     * Version und Platinentyp von der Firmware-Seite der Platine; null, wenn unter der Adresse keine HeishaMon antwortet.
     */
    private function boardInfo(string $host): ?array
    {
        $page = $this->sendHttpGet('http://' . $host . '/firmware');
        if (!is_string($page) || $page === '') {
            return null;
        }
        $version = preg_match('#id=[\'"]sideVersion[\'"]>\s*([^<]+?)\s*<#', $page, $m) === 1 ? self::firmwareNumber($m[1]) : '';
        $type = preg_match('#fwDir=\'model-type-(large|small)/\'#', $page, $m) === 1 ? ($m[1] === 'large' ? 'ESP32' : 'ESP8266') : '';
        if ($version === '' && $type === '' && stripos($page, 'heishamon') === false) {
            return null;
        }
        return ['version' => $version, 'type' => $type];
    }

    /**
     * Neueste Veroeffentlichung ("latest" enthaelt keine Vorabversionen) samt Dateien je Platinentyp.
     * Rueckgabe: Liste oder Fehlertext.
     */
    private function latestRelease()
    {
        [$status, $body] = $this->downloadUrl('https://api.github.com/repos/heishamon/HeishaMon/releases/latest');
        $data = $status === 200 ? json_decode($body, true) : null;
        $tag = (string) ($data['tag_name'] ?? '');
        $version = self::firmwareNumber($tag);
        if ($version === '' || preg_match('/^v?[0-9.]+$/', $tag) !== 1) {
            return sprintf($this->Translate('❌ The latest release cannot be read from GitHub (HTTP %d).'), $status);
        }
        $assets = [];
        foreach ((array) ($data['assets'] ?? []) as $asset) {
            $name = (string) ($asset['name'] ?? '');
            if (preg_match('/^HeishaMon_(ESP32|ESP8266)-Release-([0-9a-f]{32})\.bin$/', $name, $m) !== 1) {
                continue;
            }
            $digest = (string) ($asset['digest'] ?? '');
            $assets[$m[1]] = [
                'md5'    => $m[2],
                'sha256' => strpos($digest, 'sha256:') === 0 ? substr($digest, 7) : '',
                'name'   => $name,
                'url'    => 'https://github.com/heishamon/HeishaMon/releases/download/' . $tag . '/' . $name
            ];
        }
        return ['version' => $version, 'assets' => $assets];
    }

    /**
     * Fragt GitHub nach der neuesten Firmware. Aufgerufen per Knopf und vom taeglichen Timer.
     */
    public function CheckFirmware(): string
    {
        if ($this->ReadPropertyBoolean('FirmwareCheck')) {
            $this->SetTimerInterval('FirmwareCheck', 86400 * 1000);
        }
        $release = $this->latestRelease();
        if (!is_array($release)) {
            return $release;
        }
        $latest = $release['version'];
        $state = $this->firmwareState();
        $announced = (string) ($state['announced'] ?? '');
        $current = $this->installedFirmware();
        if ($current === '') {
            foreach ($this->boardCandidates() as $host) {
                $info = $this->boardInfo($host);
                if ($info !== null) {
                    $current = $info['version'];
                    break;
                }
            }
        }
        $newer = $current !== '' && version_compare($latest, $current, '>');
        if ($newer && $announced !== $latest) {
            $this->LogMessage(sprintf($this->Translate('Firmware v%s is available for the HeishaMon board'), $latest), KL_MESSAGE);
            $announced = $latest;
        }
        $this->WriteAttributeString('FirmwareLatest', (string) json_encode(['version' => $latest, 'checked' => time(), 'announced' => $announced]));
        $this->refreshFirmwareVariable();
        $this->UpdateFormField('FirmwareStatus', 'caption', $this->firmwareStatusLine());

        if ($current === '') {
            return sprintf($this->Translate('Latest release: v%s. The version of your board is not known yet.'), $latest);
        }
        return $newer
            ? sprintf($this->Translate('⬆️ Firmware v%1$s is available, your board runs v%2$s.'), $latest, $current)
            : sprintf($this->Translate('✅ Your board runs v%1$s, the latest release is v%2$s. Nothing to do.'), $current, $latest);
    }

    /**
     * Spielt die neueste Veroeffentlichung auf die Platine.
     *
     * @param bool $reinstall auch aufspielen, wenn die Platine diese Version schon hat (Reparatur)
     */
    public function InstallFirmware(bool $reinstall): string
    {
        $lock = 'HEISHA_Firmware_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 1)) {
            return $this->Translate('ℹ️ A firmware update is already running.');
        }
        try {
            return $this->installFirmwareRun($reinstall);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function installFirmwareRun(bool $reinstall): string
    {
        $candidates = $this->boardCandidates();
        $host = '';
        $info = null;
        foreach ($candidates as $candidate) {
            $info = $this->boardInfo($candidate);
            if ($info !== null) {
                $host = $candidate;
                break;
            }
        }
        if ($info === null) {
            return sprintf($this->Translate('❌ The board does not answer (tried: %s). Nothing was installed.'), $candidates === [] ? '-' : implode(', ', $candidates));
        }

        $reportedType = (string) $this->ReadAttributeString('BoardType');
        if ($info['type'] !== '' && $reportedType !== '' && $info['type'] !== $reportedType) {
            return sprintf($this->Translate('❌ The board at %s is of another type than the one reporting via MQTT. Nothing was installed.'), $host);
        }
        $type = $info['type'] !== '' ? $info['type'] : $reportedType;
        $current = $info['version'] !== '' ? $info['version'] : $this->installedFirmware();
        if ($type === '' || $current === '') {
            return $this->Translate('❌ Board type or firmware version cannot be determined. Please update the board once via its own web page. Nothing was installed.');
        }

        $release = $this->latestRelease();
        if (!is_array($release)) {
            return $release;
        }
        $latest = $release['version'];
        if (version_compare($current, $latest, '>')) {
            return sprintf($this->Translate('ℹ️ Your board runs v%1$s, which is newer than the latest release v%2$s. Nothing was installed.'), $current, $latest);
        }
        if ($current === $latest && !$reinstall) {
            return sprintf($this->Translate('ℹ️ Your board already runs the latest release v%s.'), $latest);
        }
        $asset = $release['assets'][$type] ?? null;
        if ($asset === null) {
            return sprintf($this->Translate('❌ Release v%s contains no file for your board. Nothing was installed.'), $latest);
        }

        [$status, $binary] = $this->downloadUrl($asset['url']);
        if ($status !== 200) {
            return sprintf($this->Translate('❌ Download from GitHub failed (HTTP %d). Nothing was installed.'), $status);
        }
        //0xE9 = Kopf jeder ESP-Firmware, Byte 12 = Chip (9 = ESP32-S3 der grossen Platine)
        if (strlen($binary) < 200000 || md5($binary) !== $asset['md5']
            || ($asset['sha256'] !== '' && !hash_equals($asset['sha256'], hash('sha256', $binary)))
            || $binary[0] !== "\xE9" || ($type === 'ESP32' && ord($binary[12]) !== 9)) {
            return $this->Translate('❌ The downloaded firmware failed the check. Nothing was installed.');
        }

        //Der Neustart-Waechter darf die Platine waehrend des Aufspielens nicht neu starten
        $this->WriteAttributeInteger('FirmwareBusyUntil', time() + 600);
        $this->LogMessage(sprintf($this->Translate('Firmware v%1$s is being installed on the HeishaMon board at %2$s.'), $latest, $host), KL_MESSAGE);
        [$status, $body] = $this->uploadFirmware('http://' . $host . '/firmware', $asset['md5'], $asset['name'], $binary);
        $this->SendDebug('Firmware', 'Upload: HTTP ' . $status . ' ' . substr(trim(strip_tags($body)), 0, 200), 0);
        if ($status >= 400 || stripos($body, 'Update failed') !== false) {
            $this->WriteAttributeInteger('FirmwareBusyUntil', 0);
            return sprintf($this->Translate('❌ The board refused the firmware (%s). The previous version keeps running.'), $status >= 400 ? 'HTTP ' . $status : substr(trim(preg_replace('/\s+/', ' ', strip_tags($body))), 0, 120));
        }
        $accepted = $status === 200 && stripos($body, 'Update success') !== false;

        //Auch ohne Antwort (schwaches WLAN) nachsehen: entscheidend ist, welche Version nach dem Neustart laeuft
        $running = '';
        for ($i = 0; $i < 18; $i++) {
            $this->firmwareWait(5);
            $running = '';
            foreach ($this->boardCandidates() as $candidate) {
                $after = $this->boardInfo($candidate);
                if ($after !== null) {
                    $running = $after['version'];
                    break;
                }
            }
            if ($running === $latest && ($accepted || $current !== $latest)) {
                $this->WriteAttributeInteger('FirmwareBusyUntil', time() + 300);
                $this->WriteAttributeString('FirmwareLatest', (string) json_encode(['version' => $latest, 'checked' => time(), 'announced' => $latest]));
                $id = $this->idForIdent('Stats_FirmwareVersion');
                if ($id !== 0) {
                    $this->SetValue('Stats_FirmwareVersion', 'v' . $latest);
                }
                $this->refreshFirmwareVariable();
                $this->UpdateFormField('FirmwareStatus', 'caption', $this->firmwareStatusLine());
                $this->LogMessage(sprintf($this->Translate('Firmware v%s is installed and running.'), $latest), KL_MESSAGE);
                return '✅ ' . sprintf($this->Translate('Firmware v%s is installed and running.'), $latest);
            }
            if ($running !== '' && !$accepted && $i >= 3) {
                break;
            }
        }
        $this->WriteAttributeInteger('FirmwareBusyUntil', time() + 300);
        return $running !== ''
            ? sprintf($this->Translate('❌ The update did not take effect: the board still runs v%s. Please try again.'), $running)
            : $this->Translate('⚠️ The board does not answer yet after the update. Please check its web page in a few minutes and do not switch it off before.');
    }

    // =================================================================
    // Netzzugriffe (in Tests ueberschrieben)
    // =================================================================

    /** GitHub, nur ueber HTTPS; folgt der Weiterleitung auf GitHubs Dateiserver. Rueckgabe: [Status, Inhalt] */
    protected function downloadUrl(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 5,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_USERAGENT       => 'HeishaMon-Symcon',
            CURLOPT_CONNECTTIMEOUT  => 10,
            CURLOPT_TIMEOUT         => 90
        ]);
        $body = curl_exec($ch);
        return $body === false ? [0, ''] : [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), (string) $body];
    }

    /**
     * Formularfelder wie bei der Firmware-Seite der Platine: ERST die Datei, DANN die Pruefsumme.
     * Die Reihenfolge ist zwingend: Steht die Pruefsumme vorn, haengt sich der Webserver der
     * Platine (v4.4.1) beim Einlesen in einer Endlosschleife auf, und nur Strom weg hilft.
     */
    protected function firmwareUploadFields(string $md5, string $name, string $binary): array
    {
        return ['firmware' => new CURLStringFile($binary, $name, 'application/octet-stream'), 'md5' => $md5];
    }

    /** Aufspielen ueber die Firmware-Seite. Rueckgabe: [Status, Antwort] */
    protected function uploadFirmware(string $url, string $md5, string $name, string $binary): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            //ohne "Expect", das der kleine Webserver nicht beantwortet
            CURLOPT_HTTPHEADER     => ['Expect:'],
            CURLOPT_POSTFIELDS     => $this->firmwareUploadFields($md5, $name, $binary),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 240
        ]);
        $body = curl_exec($ch);
        return $body === false ? [0, curl_error($ch)] : [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), (string) $body];
    }

    protected function firmwareWait(int $seconds)
    {
        IPS_Sleep($seconds * 1000);
    }
}
