<?php
/** Bayrol MQTT over native IP-Symcon WebSocket client, read only. */
class BayrolPoolAccess extends IPSModule
{
    private const WSC = '{D68FD31F-0E90-7019-F16C-1949BD3079EF}';
    private const SEND = '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}';
    private const GROUPS = [
        'Readings' => ['Poolübersicht und Messwerte', 1, ['Dashboard', 'PH', 'Redox', 'WaterTemperature', 'LastMeasurement']],
        'Messages' => ['Dosierung und Meldungen', 2, ['PHDoseRate', 'RedoxDoseRate', 'PHEnabled', 'RedoxEnabled',
            'PHCanister', 'RedoxCanister', 'MessageList', 'PHStatus', 'RedoxStatus', 'SystemMessageCode', 'FlowState', 'SystemStatus', 'Alarms']],
        'Diagnostics' => ['Verbindung und Diagnose', 3, ['Connected', 'ConnectionHealth', 'DataQuality', 'Stage', 'Error',
            'Firmware', 'LastPH', 'LastRedox', 'LastTemperature', 'HasPH', 'HasRedox', 'HasTemperature']],
    ];

    public function Create()
    {
        parent::Create();
        $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML);
        $this->RegisterPropertyString('DeviceSerial', '');
        $this->RegisterPropertyString('DeviceToken', '');
        $this->RegisterPropertyString('MQTTPassword', '*'); // Legacy setting, ignored; upstream uses literal *
        // Historical SubscribeTopic property retained solely for seamless upgrades; no longer used.
        $this->RegisterPropertyString('SubscribeTopic', '');
        $this->RegisterPropertyBoolean('ShowDiagnostics', false);
        $this->RegisterPropertyString('VisualTheme', 'light');
        $this->RegisterPropertyString('VisualLayout', 'standard');
        $this->RegisterPropertyString('TileTitle', 'Bayrol PoolAccess');
        $this->RegisterPropertyInteger('StaleAfter', 900);
        $this->RegisterPropertyInteger('Interval', 300);
        $this->RegisterPropertyBoolean('Active', false);
        $this->RegisterPropertyBoolean('ActiveReads', true);
        $this->RegisterPropertyInteger('ReadInterval', 300);
        $this->RegisterPropertyInteger('ReadQoS', 0);
        $this->RegisterPropertyString('ReadPayload', 'empty');
        $this->RegisterTimer('ReadMeasurements', 0, 'BAYMQ_RequestMeasurements($_IPS["TARGET"]);');
        $this->RegisterTimer('Refresh', 0, 'BAYMQ_Refresh($_IPS["TARGET"]);');
        $this->RegisterTimer('KeepAlive', 0, 'BAYMQ_KeepAlive($_IPS["TARGET"]);');
        $this->RegisterTimer('HealthCheck', 0, 'BAYMQ_UpdateDashboard($_IPS["TARGET"]);');
        $this->MaintainRegularVariables();
    }

    private function MaintainRegularVariables(): void
    {
        $this->RegisterGroupedVariable('Stage', 3, 'MQTT Diagnosestatus', '', 1);
        $this->RegisterGroupedVariable('Error', 3, 'MQTT Fehler', '', 2);
        $this->RegisterGroupedVariable('Connected', 0, 'MQTT Verbindung hergestellt', '~Switch', 3);
        $this->RegisterGroupedVariable('PH', 2, 'pH-Wert', '', 10);
        $this->RegisterGroupedVariable('Redox', 2, 'Redox (mV)', '', 11);
        $this->RegisterGroupedVariable('WaterTemperature', 2, 'Wassertemperatur (°C)', '', 12);
        $this->RegisterGroupedVariable('PHDoseRate', 1, 'pH Dosierleistung (%)', '', 13);
        $this->RegisterGroupedVariable('RedoxDoseRate', 1, 'Redox Dosierleistung (%)', '', 14);
        $this->RegisterGroupedVariable('SystemStatus', 3, 'Gerätestatus (Rohcode)', '', 15);
        $this->RegisterGroupedVariable('Alarms', 3, 'Alarmmeldungen (JSON)', '', 16);
        $this->RegisterGroupedVariable('FlowState', 3, 'Durchfluss (Rohcode)', '', 17);
        $this->RegisterGroupedVariable('PHEnabled', 3, 'pH Regelung (Rohcode)', '', 18);
        $this->RegisterGroupedVariable('RedoxEnabled', 3, 'Redox Regelung (Rohcode)', '', 19);
        $this->RegisterGroupedVariable('PHCanister', 3, 'pH Minus Kanister (Rohcode)', '', 20);
        $this->RegisterGroupedVariable('RedoxCanister', 3, 'Redox Kanister (Rohcode)', '', 21);
        $this->RegisterGroupedVariable('Firmware', 3, 'Firmware', '', 22);
        $this->RegisterGroupedVariable('LastMeasurement', 3, 'Letzter Messwertempfang', '', 23);

        $this->RegisterGroupedVariable('LastPH', 3, 'pH letzte Aktualisierung', '', 33);
        $this->RegisterGroupedVariable('LastRedox', 3, 'Redox letzte Aktualisierung', '', 34);
        $this->RegisterGroupedVariable('LastTemperature', 3, 'Temperatur letzte Aktualisierung', '', 35);
        $this->RegisterGroupedVariable('Dashboard', 3, 'Poolübersicht', '~HTMLBox', 0);
        $this->RegisterGroupedVariable('DataQuality', 3, 'Messwertqualität', '', 7);
        $this->RegisterGroupedVariable('ConnectionHealth', 3, 'Verbindungsüberwachung', '', 8);
        $this->RegisterGroupedVariable('HasPH', 0, 'pH-Wert empfangen', '~Switch', 45);
        $this->RegisterGroupedVariable('HasRedox', 0, 'Redox-Wert empfangen', '~Switch', 46);
        $this->RegisterGroupedVariable('HasTemperature', 0, 'Temperatur empfangen', '~Switch', 47);
        $this->RegisterGroupedVariable('PHStatus', 3, 'pH-Status', '', 48);
        $this->RegisterGroupedVariable('RedoxStatus', 3, 'Redox-Status', '', 49);
        $this->RegisterGroupedVariable('SystemMessageCode', 3, 'Systemmeldung (Rohcode)', '', 50);
        $this->RegisterGroupedVariable('MessageList', 3, 'Meldungsliste', '', 51);
    }
    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetVisualizationType(INSTANCE_VISUALIZATION_TYPE_HTML);
        $this->MaintainRegularVariables();
        // Remove the obsolete HTTP fallback status variable from upgrades.
        $this->MaintainVariable('HTTPFallbackState', 'HTTP Fallback Status', 3, '', 29, false);
        $this->SetTimerInterval('Refresh', 0);
        $this->SetTimerInterval('HealthCheck', 60000);
        foreach (self::GROUPS as $group => [$name, $position, $idents]) {
            $folder = $this->EnsureGroupFolder($group, $name, $position);
            foreach ($idents as $ident) {
                $this->MoveGroupedVariable($ident, $folder);
            }
        }
        $this->MaintainDiagnostics();
        $this->RemoveLegacyDosingLinks();
        $interval = max(60, min(3600, $this->ReadPropertyInteger('ReadInterval')));
        $auto = $this->ReadPropertyBoolean('Active') && $this->ReadPropertyBoolean('ActiveReads');
        $this->SetTimerInterval('ReadMeasurements', $auto ? $interval * 1000 : 0);
        $this->SetDiagnostic('ReadMode', $auto ? 'Aktiv – alle ' . $interval . ' Sekunden' : 'Deaktiviert');
        $this->SetDiagnostic('ReadWireFormat', 'QoS 0, Payload leer (Original-Bridge)');
        $this->SetTimerInterval('KeepAlive', $this->ReadPropertyBoolean('Active') ? 15000 : 0);
        if ($this->ReadPropertyBoolean('Active')) {
            $this->Refresh();
        } else {
            $this->SetBuffer('MQTTState', 'offline');
            $this->SetGroupedValue('Connected', false);
            $this->SetGroupedValue('Error', '');
            $this->SetGroupedValue('Stage', 'Deaktiviert');
            $this->SetDiagnostic('StreamState', 'Deaktiviert');
        }
        $this->UpdateDashboard();
    }
    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        parent::MessageSink($TimeStamp, $SenderID, $Message, $Data);
        if ($Message === IM_CHANGESTATUS && $SenderID === (int)$this->GetBuffer('WatchedWebSocket')
            && $Data[0] !== IS_ACTIVE) {
            $this->ResetMQTTSession();
            $this->UpdateDashboard();
        }
    }

    private function ResetMQTTSession(): void
    {
        $this->SetBuffer('MQTTConnectionKey', '');
        $this->SetBuffer('MQTTBuffer', '');
        $this->SetBuffer('MQTTState', 'waiting');
        $this->SetBuffer('LastMQTTPacket', '0');
        $this->SetBuffer('AutoReadQueued', '0');
        $this->SetBuffer('LastPing', '0');
        $this->SetGroupedValue('Connected', false);
    }

    private function RestartWebSocket(int $parent): bool
    {
        foreach (IPS_GetInstanceList() as $instance) {
            if ($instance !== $this->InstanceID && IPS_GetInstance($instance)['ConnectionID'] === $parent) {
                return $this->errorState('WebSocket-Neustart benötigt einen eigenen WS Client für diese Bayrol-Instanz.');
            }
        }
        if (IPS_HasChanges($parent)) {
            return $this->errorState('Offene Änderungen am WS Client zuerst übernehmen.');
        }
        $this->SetGroupedValue('Connected', false);
        try {
            if (!IPS_SetProperty($parent, 'Active', false)) {
                return $this->errorState('WebSocket konnte nicht getrennt werden.');
            }
            try {
                $closed = IPS_ApplyChanges($parent);
                if ($closed) {
                    $this->ResetMQTTSession();
                }
            } finally {
                $restored = IPS_SetProperty($parent, 'Active', true) && IPS_ApplyChanges($parent);
            }
            if (!$restored) {
                return $this->errorState('WebSocket konnte nicht wieder aktiviert werden. WS Client prüfen.');
            }
            if (!$closed) {
                return $this->errorState('WebSocket konnte nicht getrennt werden.');
            }
        } catch (Throwable $e) {
            return $this->errorState('WebSocket-Neustart fehlgeschlagen. WS Client prüfen.');
        }
        $this->SetGroupedValue('Error', '');
        $this->SetGroupedValue('Stage', 'WebSocket-Neustart angefordert; warte auf Verbindung');
        $this->SetDiagnostic('StreamState', 'WebSocket-Neustart angefordert');
        return true;
    }

    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type' => 'require',
            'modules' => [
                [
                    'moduleID' => self::WSC,
                    'configuration' => [
                        'URL' => 'wss://www.bayrol-poolaccess.de:8083',
                        'Headers' => json_encode([
                            ['Name' => 'Sec-WebSocket-Protocol', 'Value' => 'mqtt'],
                        ], JSON_THROW_ON_ERROR),
                        'Type' => 1,
                        'VerifyCertificate' => true,
                    ],
                    'initial' => ['Active' => true],
                ],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function GroupFolder(string $group): int|false
    {
        $folder = IPS_FindObjectIDByIdent('BayrolGroup' . $group, $this->InstanceID);
        return $folder !== false && IPS_CategoryExists($folder) ? $folder : false;
    }

    private function EnsureGroupFolder(string $group, string $name, int $position): int
    {
        $folder = $this->GroupFolder($group);
        if ($folder === false) {
            $folder = IPS_CreateCategory();
            IPS_SetIdent($folder, 'BayrolGroup' . $group);
            IPS_SetParent($folder, $this->InstanceID);
        }
        IPS_SetName($folder, $name);
        IPS_SetPosition($folder, $position);
        return $folder;
    }

    private function FindGroupedVariable(string $ident): int|false
    {
        $group = 'Diagnostics';
        foreach (self::GROUPS as $key => [, , $idents]) {
            if (in_array($ident, $idents, true)) {
                $group = $key;
                break;
            }
        }
        $folder = $this->GroupFolder($group);
        if ($folder !== false) {
            $id = IPS_FindObjectIDByIdent($ident, $folder);
            if ($id !== false && IPS_VariableExists($id)) {
                return $id;
            }
        }
        $id = IPS_FindObjectIDByIdent($ident, $this->InstanceID);
        return $id !== false && IPS_VariableExists($id) ? $id : false;
    }

    private function GetGroupedVariableID(string $ident): int
    {
        $id = $this->FindGroupedVariable($ident);
        if ($id === false) {
            throw new RuntimeException('Bayrol-Variable fehlt: ' . $ident);
        }
        return $id;
    }

    private function SetGroupedValue(string $ident, mixed $value): void
    {
        SetValue($this->GetGroupedVariableID($ident), $value);
    }

    private function RegisterGroupedVariable(string $ident, int $type, string $name, string $profile, int $position): void
    {
        if ($this->FindGroupedVariable($ident) === false) {
            $this->MaintainVariable($ident, $name, $type, $profile, $position, true);
        }
    }

    private function RemoveVariableLink(string $ident, int $folder, int $target): void
    {
        $link = IPS_FindObjectIDByIdent($ident, $folder);
        if ($link !== false && IPS_LinkExists($link) && IPS_GetLink($link)['TargetID'] === $target) {
            IPS_DeleteLink($link);
        }
    }

    private function MoveGroupedVariable(string $ident, int $folder): void
    {
        $id = $this->GetGroupedVariableID($ident);
        if (IPS_GetParent($id) !== $folder) {
            $this->RemoveVariableLink($ident, $folder, $id);
            IPS_SetParent($id, $folder);
        }
    }

    private function RemoveLegacyDosingLinks(): void
    {
        $folder = $this->GroupFolder('Dosing');
        if ($folder === false) {
            return;
        }
        foreach (['PHDoseRate', 'RedoxDoseRate', 'PHEnabled', 'RedoxEnabled', 'PHCanister', 'RedoxCanister'] as $ident) {
            $this->RemoveVariableLink($ident, $folder, $this->GetGroupedVariableID($ident));
        }
        if (IPS_GetChildrenIDs($folder) === []) {
            IPS_DeleteCategory($folder);
        }
    }

    private function MaintainDiagnostics(): void
    {
        $enabled = $this->ReadPropertyBoolean('ShowDiagnostics');
        $diagnostics = [
            ['Messages', 'MQTT Nachrichten (letzter Test)', 1, 4],
            ['Topics', 'MQTT Topics (gekürzt)', 3, 5],
            ['LastCheck', 'Letzter Test', 3, 6],
            ['Decoded', 'Verarbeitete Werte (letzter Test)', 1, 24],
            ['Result', 'Ergebnis letzter Abruf', 3, 25],
            ['StreamState', 'Dauerverbindung Status', 3, 26],
            ['LastPacket', 'Letztes MQTT Paket', 3, 27],
            ['MeasurementSource', 'Messwertquelle', 3, 28],
            ['ReadStatus', 'Aktiver MQTT-Abruf Status', 3, 30],
            ['LastRead', 'Letzte MQTT-Anfrage', 3, 31],
            ['ReadResponseCount', 'Messwertantworten seit Anfrage', 1, 32],
            ['ReadAnswers', 'Antworten zur letzten Anfrage', 3, 36],
            ['ReadMode', 'Automatische Abfrage', 3, 37],
            ['ReadWireFormat', 'Leseanfrage Sendemodus', 3, 38],
            ['ReadAckCount', 'PUBACK zur letzten Anfrage', 1, 39],
            ['LastIncomingPublish', 'Letztes eingehendes PUBLISH', 3, 40],
            ['ReadDiagnostics', 'Abfragediagnose', 3, 41],
            ['WireDiagnostics', 'MQTT Paketdiagnose (ohne Zugangsdaten)', 3, 42],
            ['OutgoingReads', 'Ausgehende Leseanfragen', 1, 43],
            ['IncomingPublishes', 'Empfangene PUBLISH Pakete', 1, 44],
        ];
        $folder = $this->GroupFolder('Diagnostics');
        foreach ($diagnostics as [$ident, $name, $type, $position]) {
            if ($enabled) {
                $this->RegisterGroupedVariable($ident, $type, $name, '', $position);
                $this->MoveGroupedVariable($ident, $folder);
            } else {
                $id = $this->FindGroupedVariable($ident);
                if ($id !== false) {
                    $this->RemoveVariableLink($ident, $folder, $id);
                    IPS_DeleteVariable($id);
                }
            }
        }
    }

    private function SetDiagnostic(string $ident, int|string $value): void
    {
        if ($this->ReadPropertyBoolean('ShowDiagnostics')) {
            $this->SetGroupedValue($ident, $value);
        }
    }

    private function GetDiagnosticCounter(string $ident): int
    {
        if (!$this->ReadPropertyBoolean('ShowDiagnostics')) {
            return 0;
        }
        return GetValueInteger($this->GetGroupedVariableID($ident));
    }

    private function MQTTConnectionKey(int $parent): string
    {
        $serial = trim($this->ReadPropertyString('DeviceSerial'));
        $token = trim($this->ReadPropertyString('DeviceToken'));
        return hash('sha256', $parent . "\0" . $serial . "\0" . $token);
    }

    private function sendPacket(string $packet): void
    {
        // Symcon Simple dataflow transports binary bytes as Latin-1 mapped to UTF-8.
        $encoded = mb_convert_encoding($packet, 'UTF-8', 'ISO-8859-1');
        $this->SendDataToParent(json_encode(['DataID' => self::SEND, 'Buffer' => $encoded], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }
    private function errorState(string $message): bool
    {
        $this->SetGroupedValue('Error', $message);
        $this->SetGroupedValue('Stage', 'Fehler: ' . $message);
        $this->SetDiagnostic('StreamState', 'Fehler: ' . $message);
        $this->SetDiagnostic('Result', 'Fehler: ' . $message);
        $this->SetGroupedValue('Connected', false);
        return false;
    }
    public function Refresh(): bool
    {
        $lock = 'BayrolMQTTConnect_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 0)) {
            return true; // Another refresh already owns the connection attempt.
        }
        try {
            return $this->RefreshMQTT();
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function RefreshMQTT(): bool
    {
        if (!$this->ReadPropertyBoolean('Active')) return $this->errorState('Dauerverbindung ist deaktiviert.');
        $serial = trim($this->ReadPropertyString('DeviceSerial'));
        $token = trim($this->ReadPropertyString('DeviceToken'));
        if (!preg_match('/^[A-Za-z0-9-]{4,64}$/D', $serial)) return $this->errorState('Seriennummer ungültig');
        if (!preg_match('/^[0-9a-fA-F]{32}$/D', $token)) return $this->errorState('Gerätetoken muss 32 Hex-Zeichen haben');

        $parent = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $watched = (int)$this->GetBuffer('WatchedWebSocket');
        if ($parent !== $watched) {
            if ($watched !== 0) {
                $this->UnregisterMessage($watched, IM_CHANGESTATUS);
                $this->ResetMQTTSession();
            }
            $this->SetBuffer('WatchedWebSocket', (string)$parent);
            if ($parent !== 0) {
                $this->RegisterMessage($parent, IM_CHANGESTATUS);
            }
        }
        if (!$this->HasActiveParent()) {
            $this->ResetMQTTSession();
            return $this->errorState('WebSocket-Client nicht verbunden. URL und Aktivierung prüfen.');
        }

        $key = $this->MQTTConnectionKey($parent);
        $previousKey = $this->GetBuffer('MQTTConnectionKey');
        $state = $this->GetBuffer('MQTTState');
        $now = time();
        if ($previousKey !== '') {
            if ($key === $previousKey) {
                if ($state === 'subscribed' && $now - (int)$this->GetBuffer('LastMQTTPacket') <= 60) {
                    $this->SetDiagnostic('Result', 'Dauerempfang läuft bereits; neue Nachrichten werden automatisch übernommen.');
                    return true;
                }
                if (in_array($state, ['connecting', 'subscribing'], true)
                    && $now - (int)$this->GetBuffer('LastPing') <= 25) {
                    return true;
                }
            }
            return $this->RestartWebSocket($parent);
        }

        // Match app/mqtt/MqttClient.py and PoolAccessClient.py from the upstream bridge:
        // stable client ID during module lifetime, clean_session=false, keepalive=60,
        // username=token, MQTT password is literally '*'.
        $clientId = $this->GetBuffer('StableClientId');
        if ($clientId === '') {
            $clientId = 'user_' . substr(bin2hex(random_bytes(6)), 0, 8);
            $this->SetBuffer('StableClientId', $clientId);
        }
        $connect = $this->mqttString('MQTT') . chr(4) . chr(0xC0) . pack('n', 60) . $this->mqttString($clientId) . $this->mqttString($token) . $this->mqttString('*');
        $this->SetBuffer('MQTTConnectionKey', $key);
        $this->SetBuffer('MQTTState', 'connecting');
        $this->SetBuffer('AutoReadQueued', '0');
        $this->SetBuffer('LastPing', (string)time());
        $this->SetGroupedValue('Error', '');
        $this->SetGroupedValue('Stage', 'MQTT-Anmeldung läuft über WebSocket');
        $this->SetDiagnostic('StreamState', 'MQTT CONNECT gesendet; warte auf CONNACK');
        $this->SetDiagnostic('Result', 'MQTT-Anmeldung läuft über WebSocket.');
        $this->SetDiagnostic('LastCheck', date('c'));
        $this->sendPacket($this->mqttPacket(0x10, $connect));
        return true;
    }
    public function KeepAlive(): void
    {
        if (!$this->ReadPropertyBoolean('Active')) return;
        $parent = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        if (!$this->HasActiveParent() || $this->GetBuffer('MQTTState') !== 'subscribed'
            || $this->GetBuffer('MQTTConnectionKey') !== $this->MQTTConnectionKey($parent)
            || time() - (int)$this->GetBuffer('LastMQTTPacket') > 60) {
            $this->Refresh();
            $this->UpdateDashboard();
            return;
        }
        $this->sendPacket($this->mqttPacket(0xC0, ''));
    }
    public function ReceiveData($JSONString)
    {
        $obj = json_decode($JSONString, true);
        if (!is_array($obj) || !isset($obj['Buffer']) || !is_string($obj['Buffer'])) return '';
        if (!$this->ReadPropertyBoolean('Active')
            || !in_array($this->GetBuffer('MQTTState'), ['connecting', 'subscribing', 'subscribed'], true)) return '';
        $incoming = mb_convert_encoding($obj['Buffer'], 'ISO-8859-1', 'UTF-8');
        $buffer = $this->GetBuffer('MQTTBuffer') . $incoming;
        if (strlen($buffer) > 2097152) { $this->SetBuffer('MQTTBuffer', ''); $this->errorState('MQTT-Empfangspuffer zu groß'); return ''; }
        try {
            $packets = $this->parsePackets($buffer);
            $this->SetBuffer('MQTTBuffer', $buffer);
            foreach ($packets as [$header, $body]) {
                $type = $header >> 4;
                $this->SetBuffer('LastMQTTPacket', (string)time());
                $this->SetDiagnostic('LastPacket', date('c') . ' (Typ ' . $type . ')');
                if ($type === 2) {
                    if ($this->GetBuffer('MQTTState') !== 'connecting') continue;
                    if (strlen($body) < 2 || ord($body[1]) !== 0) { $this->errorState('CONNACK abgelehnt'); continue; }
                    $this->SetBuffer('MQTTState', 'subscribing');
                    $this->SetBuffer('LastPing', (string)time());
                    $this->SetGroupedValue('Stage', 'MQTT angemeldet; SUBSCRIBE gesendet');
                    $topic = 'd02/' . trim($this->ReadPropertyString('DeviceSerial')) . '/v/#';
                    $subscribe = $this->mqttPacket(0x82, pack('n', 1) . $this->mqttString($topic) . chr(0));
                    $this->sendPacket($subscribe);
                    // Upstream PoolAccessMqttBridge.on_poolaccess_connect() sends GETs
                    // immediately after subscribe(), before any SUBACK callback.
                    $this->SetDiagnostic('WireDiagnostics', 'CONNECT akzeptiert; SUBSCRIBE gesendet (' . strlen($subscribe) . ' Bytes)');
                    if ($this->ReadPropertyBoolean('ActiveReads')) {
                        $this->SetBuffer('AutoReadQueued', '1');
                        $this->RequestMeasurements();
                    }
                } elseif ($type === 9) {
                    if ($this->GetBuffer('MQTTState') !== 'subscribing') continue;
                    if (strlen($body) < 3 || ord($body[2]) > 2) { $this->errorState('SUBSCRIBE verweigert'); continue; }
                    $this->SetBuffer('MQTTState', 'subscribed');
                    $this->SetGroupedValue('Connected', true);
                    $this->SetGroupedValue('Error', '');
                    $this->SetGroupedValue('Stage', 'MQTT verbunden, Subscription bestätigt');
                    $this->SetDiagnostic('StreamState', 'Dauerempfang aktiv');
                    $this->UpdateDashboard();
                    $this->SetDiagnostic('Result', 'MQTT-Verbindung und Subscription erfolgreich. Dauerempfang aktiv.');
                    $this->SetDiagnostic('WireDiagnostics', 'SUBACK bestätigt; Initialabfragen ' . ($this->GetBuffer('AutoReadQueued') === '1' ? 'bereits vor SUBACK gesendet' : 'nicht gesendet'));
                } elseif ($type === 4 && strlen($body) >= 2) {
                    $pid = unpack('n', substr($body, 0, 2))[1];
                    $sent = json_decode($this->GetBuffer('ReadPacketIds'), true);
                    if (is_array($sent) && in_array($pid, $sent, true)) {
                        $count = $this->GetDiagnosticCounter('ReadAckCount') + 1;
                        $this->SetDiagnostic('ReadAckCount', $count);
                        $this->SetDiagnostic('ReadDiagnostics', 'PUBACK: ' . $count . ' / ' . count($sent) . '; Messwertantworten: ' . $this->GetDiagnosticCounter('ReadResponseCount'));
                    }
                } elseif ($type === 3 && strlen($body) >= 2) {
                    $len = unpack('n', substr($body, 0, 2))[1];
                    if (2 + $len > strlen($body) || $len > 180) continue;
                    $topic = substr($body, 2, $len);
                    $qos = ($header >> 1) & 3;
                    if ($qos > 2) continue;
                    $offset = 2 + $len;
                    $pid = 0;
                    if ($qos > 0) { if (strlen($body) < $offset + 2) continue; $pid = unpack('n', substr($body, $offset, 2))[1]; $offset += 2; }
                    $payload = substr($body, $offset);
                    $this->SetDiagnostic('LastIncomingPublish', date('c') . ' ' . substr($topic, 0, 180));
                    $this->SetDiagnostic('IncomingPublishes', $this->GetDiagnosticCounter('IncomingPublishes') + 1);
                    $this->SetDiagnostic('WireDiagnostics', 'PUBLISH empfangen: ' . substr($topic, 0, 160) . ', Nutzlast ' . strlen($payload) . ' Bytes, QoS ' . $qos);
                    $this->SetDiagnostic('Messages', $this->GetDiagnosticCounter('Messages') + 1);
                    $this->SetDiagnostic('Topics', substr($topic, 0, 180));
                    if ($this->processMeasurement($topic, $payload, trim($this->ReadPropertyString('DeviceSerial')))) {
                        $this->SetDiagnostic('Decoded', $this->GetDiagnosticCounter('Decoded') + 1);
                        $this->UpdateDashboard();
                        $received = (int)$this->GetBuffer('LastReadEpoch');
                        if ($received > 0 && time() - $received < 120) {
                            $code = substr($topic, strlen('d02/' . trim($this->ReadPropertyString('DeviceSerial')) . '/v/'));
                            $seen = json_decode($this->GetBuffer('ReadSeen'), true);
                            if (!is_array($seen)) $seen = [];
                            if (!in_array($code, $seen, true)) {
                                $seen[] = $code;
                                $this->SetBuffer('ReadSeen', json_encode($seen));
                                $this->SetDiagnostic('ReadResponseCount', count($seen));
                                $this->SetDiagnostic('ReadAnswers', implode(', ', $seen));
                            }
                            $this->SetDiagnostic('ReadStatus', 'Anfrage aktiv: ' . count($seen) . ' unterschiedliche Antworten empfangen');
                            $this->SetDiagnostic('ReadDiagnostics', 'Messwertantworten: ' . count($seen) . '; PUBACK: ' . $this->GetDiagnosticCounter('ReadAckCount'));
                        }
                    }
                    if ($qos === 1) $this->sendPacket($this->mqttPacket(0x40, pack('n', $pid)));
                    if ($qos === 2) $this->sendPacket($this->mqttPacket(0x50, pack('n', $pid)));
                } elseif ($type === 13) {
                    // PINGRESP received, connection still healthy.
                }
            }
        } catch (Throwable $e) { $this->SetBuffer('MQTTBuffer', ''); $this->errorState($e->getMessage()); }
        return '';
    }
    /** Publish allowlisted Bayrol GET topics. No dosage/control commands are generated. */
    public function RequestMeasurements(): bool
    {
        if (!$this->ReadPropertyBoolean('Active') || !in_array($this->GetBuffer('MQTTState'), ['subscribed', 'subscribing'], true) || !$this->HasActiveParent()) {
            $this->SetDiagnostic('ReadStatus', 'Nicht gesendet: MQTT nicht angemeldet/abonniert');
            return false;
        }
        $serial = trim($this->ReadPropertyString('DeviceSerial'));
        if (!preg_match('/^[A-Za-z0-9-]{4,64}$/D', $serial)) {
            $this->SetDiagnostic('ReadStatus', 'Ungültige Geräte-Seriennummer');
            return false;
        }
        // Read-only property identifiers confirmed by HAS log.
        $codes = ['4.78', '4.82', '4.98', '4.89', '4.90', '1', '10', '5.29', '5.42', '5.154', '5.80', '5.169', '6.15', '5.45', '5.171', '5.48'];
        $this->SetDiagnostic('ReadResponseCount', 0);
        $this->SetDiagnostic('ReadAnswers', 'Noch keine Antworten auf diese Anfrage');
        $this->SetBuffer('ReadSeen', '[]');
        $this->SetBuffer('LastReadEpoch', (string)time());
        $qos = 0; // Upstream client.publish(topic) defaults to QoS 0.
        $payloadMode = 'empty';
        $payload = ''; // Upstream client.publish(topic) defaults payload=None.
        $packetIds = [];
        $this->SetDiagnostic('ReadAckCount', 0);
        foreach ($codes as $code) {
            // Only known GET topics. QoS and payload are configurable for protocol validation.
            // Retain is NEVER set; no command (/s/) topic can be published here.
            $topic = 'd02/' . $serial . '/g/' . $code;
            $idPart = '';
            if ($qos === 1) {
                $pid = random_int(1, 65535);
                while (in_array($pid, $packetIds, true)) $pid = random_int(1, 65535);
                $packetIds[] = $pid;
                $idPart = pack('n', $pid);
            }
            $this->sendPacket($this->mqttPacket($qos ? 0x32 : 0x30, $this->mqttString($topic) . $idPart . $payload));
        }
        $this->SetBuffer('ReadPacketIds', json_encode($packetIds));
        $this->SetDiagnostic('ReadWireFormat', 'QoS ' . $qos . ', Payload ' . ($payloadMode === 'json' ? '{}': 'leer'));
        $this->SetDiagnostic('ReadDiagnostics', 'Anfragen: ' . count($codes) . '; QoS 0; Payload leer; PUBACK bei QoS 0 nicht vorgesehen; Antworten: 0');
        $this->SetDiagnostic('LastRead', date('c'));
        $this->SetDiagnostic('ReadStatus', 'Anfragen gesendet: ' . count($codes) . ' Lese-Topics (QoS ' . $qos . '); warte auf Antworten');
        $this->SetDiagnostic('OutgoingReads', $this->GetDiagnosticCounter('OutgoingReads') + count($codes));
        $this->SetDiagnostic('WireDiagnostics', count($codes) . ' GET-PUBLISH versendet: QoS 0, leere Payload, Retain 0; MQTT-Status ' . $this->GetBuffer('MQTTState'));
        return true;
    }
    private function mqttString(string $value): string { return pack('n', strlen($value)) . $value; }
    private function mqttLength(int $value): string
    {
        $result = '';
        do { $digit = $value % 128; $value = intdiv($value, 128); if ($value > 0) { $digit |= 128; } $result .= chr($digit); } while ($value > 0);
        return $result;
    }
    private function mqttPacket(int $header, string $payload): string { return chr($header) . $this->mqttLength(strlen($payload)) . $payload; }
    private function parsePackets(string &$buffer): array
    {
        $packets = [];
        while (strlen($buffer) > 1) {
            $mult = 1; $length = 0; $i = 1;
            do {
                if ($i >= strlen($buffer)) { return $packets; }
                $byte = ord($buffer[$i]); $length += ($byte & 127) * $mult; $mult *= 128; ++$i;
                if ($i > 5) { throw new RuntimeException('Ungültige MQTT Paketlänge'); }
            } while ($byte & 128);
            if ($length > 1048576) { throw new RuntimeException('MQTT Paket zu groß'); }
            if (strlen($buffer) < $i + $length) { return $packets; }
            $packets[] = [ord($buffer[0]), substr($buffer, $i, $length)];
            $buffer = substr($buffer, $i + $length);
        }
        return $packets;
    }
    /** Parse a Bayrol value message. Unknown status enumerations are intentionally left as raw strings. */
    private function processMeasurement(string $topic, string $payload, string $serial): bool
    {
        $prefix = 'd02/' . $serial . '/v/';
        if (strncmp($topic, $prefix, strlen($prefix)) !== 0) { return false; }
        $code = substr($topic, strlen($prefix));
        $data = json_decode($payload, true);
        if (!is_array($data) || !array_key_exists('v', $data)) { return false; }
        $v = $data['v'];
        // Numeric limits are checked before any value is written.
        $numeric = is_int($v) || is_float($v) || (is_string($v) && is_numeric($v));
        switch ($code) {
            case '4.78':
                if (!$numeric || (float)$v < 0 || (float)$v > 140) return false;
                $this->SetGroupedValue('PH', round((float)$v / 10.0, 2)); $this->SetGroupedValue('LastPH', date('c')); $this->SetGroupedValue('HasPH', true); $this->SetDiagnostic('MeasurementSource', 'MQTT – pH aktualisiert'); break;
            case '4.82':
                if (!$numeric || (float)$v < 0 || (float)$v > 1500) return false;
                $this->SetGroupedValue('Redox', (float)$v); $this->SetGroupedValue('LastRedox', date('c')); $this->SetGroupedValue('HasRedox', true); $this->SetDiagnostic('MeasurementSource', 'MQTT – Redox aktualisiert'); break;
            case '4.98':
                if (!$numeric || (float)$v < -200 || (float)$v > 800) return false;
                $this->SetGroupedValue('WaterTemperature', round((float)$v / 10.0, 2)); $this->SetGroupedValue('LastTemperature', date('c')); $this->SetGroupedValue('HasTemperature', true); $this->SetDiagnostic('MeasurementSource', 'MQTT – Temperatur aktualisiert'); break;
            case '4.89': case '4.90':
                if (!$numeric || (float)$v < 0 || (float)$v > 100) return false;
                $this->SetGroupedValue($code === '4.89' ? 'PHDoseRate' : 'RedoxDoseRate', (int)round((float)$v)); break;
            case '1': $this->SetGroupedValue('SystemStatus', is_scalar($v) ? (string)$v : json_encode($v)); break;
            case '10': $this->SetGroupedValue('Alarms', json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); break;
            case '5.29': $this->SetGroupedValue('FlowState', is_scalar($v) ? (string)$v : json_encode($v)); break;
            case '5.48':
                if (!is_string($v) && !is_int($v) && !is_float($v)) return false;
                $this->SetGroupedValue('SystemMessageCode', trim((string)$v));
                break;
            case '5.45':
            case '5.171':
                if (!is_string($v) && !is_int($v) && !is_float($v)) return false;
                // Status info values documented in bayrol-poolaccess-mqtt/docs/TOPICS.md.
                $ph = $code === '5.45';
                $labels = $ph ? [
                    '19.157' => 'Gestoppt (pH-Fehler)',
                    '19.159' => 'pH-Minus-Kanister leer',
                    '19.160' => 'pH-Plus-Kanister leer',
                    '19.161' => 'pH zu hoch',
                    '19.162' => 'pH zu niedrig',
                ] : [
                    '19.271' => 'Gestoppt (Redox-Fehler)',
                    '19.272' => 'Chlorkanister leer',
                    '19.163' => 'Redox zu hoch',
                    '19.164' => 'Redox zu niedrig',
                ];
                $labels['19.171'] = 'Einschaltverzögerung';
                $raw = trim((string)$v);
                $this->SetGroupedValue($ph ? 'PHStatus' : 'RedoxStatus', $labels[$raw] ?? $raw);
                break;
            case '5.42': $this->SetGroupedValue('PHEnabled', is_scalar($v) ? (string)$v : json_encode($v)); break;
            case '5.154': $this->SetGroupedValue('RedoxEnabled', is_scalar($v) ? (string)$v : json_encode($v)); break;
            case '5.80': $this->SetGroupedValue('PHCanister', is_scalar($v) ? (string)$v : json_encode($v)); break;
            case '5.169': $this->SetGroupedValue('RedoxCanister', is_scalar($v) ? (string)$v : json_encode($v)); break;
            case '6.15': $this->SetGroupedValue('Firmware', is_scalar($v) ? (string)$v : json_encode($v)); break;
            default: return false;
        }
        $this->SetGroupedValue('LastMeasurement', date('c'));
        return true;
    }
    private const DEVICE_STATUS_LABELS = ['17.0' => 'Offline', '17.4' => 'Online'];
    // The PoolAccess MQTT integration treats 19.96 as filtration on for topic 5.29.
    private const FLOW_STATUS_LABELS = ['19.96' => 'Filtration ein'];
    private const DOSING_STATUS_LABELS = ['19.17' => 'Aktiviert', '19.18' => 'Deaktiviert'];
    private const CANISTER_STATUS_LABELS = ['19.257' => 'Kein Füllstandssensor', '19.258' => 'Voll', '19.259' => 'Leer'];

    // Status descriptions from bayrol-poolaccess-mqtt/docs/TOPICS.md.
    private const SYSTEM_MESSAGE_LABELS = [
        '19.148' => 'Salzelektrolyse wegen Gaserkennung gestoppt',
        '19.150' => 'Salzelektrolyse wegen Redox-Fehler gestoppt',
        '19.152' => 'Salzelektrolyse wegen Salzmangel gestoppt',
        '19.156' => 'Salzelektrolyse im Sicherheitsmodus (Redox-Fehler)',
        '19.158' => 'Gestoppt (pH-Fehler)',
        '19.159' => 'pH-Minus-Kanister leer',
        '19.160' => 'pH-Plus-Kanister leer',
        '19.161' => 'pH zu hoch',
        '19.162' => 'pH zu niedrig',
        '19.163' => 'Redox zu hoch',
        '19.164' => 'Redox zu niedrig',
        '19.165' => 'Salzgehalt niedrig (Zellschutz)',
        '19.166' => 'Temperatur niedrig (Zellschutz)',
        '19.167' => 'Produktion zu niedrig',
        '19.168' => 'Redox-Warnung',
        '19.170' => 'Filtration aus (kein Durchfluss)',
        '19.173' => 'Alles in Ordnung. Genießen Sie Ihren Pool!',
        '19.174' => 'Keine Störung gemeldet',
        '19.215' => 'Salzgehalt unter dem Sollbereich',
        '19.260' => 'Kein Zellstrom',
        '19.272' => 'Chlorkanister leer',
        '19.302' => 'Gestoppt (Redox-Fehler)',
        '19.356' => 'Dosierung bei aktueller Pumpenleistung pausiert',
    ];

    // Topic 10 codes documented by the upstream MessagesSensor.
    private const HIDDEN_MESSAGE_CODES = ['19.173', '8.33'];

    private const ALARM_LABELS = [
        '8.5' => 'Filterpumpe aus (kein Signal vom Paddelschalter)',
        '8.6' => 'Filterpumpe aus (kein 230-V-Signal)',
        '8.7' => 'Einschaltverzögerung',
        '8.8' => 'Gas in der Zelle erkannt, Salzelektrolyse gestoppt',
        '8.9' => 'Redoxwert seit mehreren Tagen zu niedrig, Salzelektrolyse im Sicherheitsmodus',
        '8.10' => 'Redoxwert seit mehreren Tagen zu niedrig, Salzelektrolyse gestoppt',
        '8.11' => 'Redoxwert seit mehreren Tagen zu niedrig',
        '8.12' => 'Redoxwert steigt zu langsam, Salzelektrolyse im Sicherheitsmodus',
        '8.13' => 'Redoxwert steigt zu langsam, Salzelektrolyse gestoppt',
        '8.14' => 'Redoxwert steigt zu langsam',
        '8.15' => 'Gestoppt (pH-Fehler)',
        '8.16' => 'Gestoppt (Redox-Fehler)',
        '8.17' => 'pH-Minus-Kanister leer',
        '8.18' => 'pH-Plus-Kanister leer',
        '8.19' => 'Salzelektrolyse wegen Salzmangel gestoppt',
        '8.20' => 'Salzgehalt niedrig (Zellschutz)',
        '8.21' => 'Salzgehalt unter dem Sollbereich',
        '8.22' => 'Produktion zu niedrig',
        '8.23' => 'pH zu hoch',
        '8.24' => 'pH zu niedrig',
        '8.25' => 'Wassertemperatur zu niedrig, Salzelektrolyse gestoppt',
        '8.26' => 'Wassertemperatur niedrig, Salzelektrolyse gestoppt',
        '8.27' => 'Temperatur niedrig (Zellschutz)',
        '8.28' => 'Redox zu hoch',
        '8.29' => 'Redox zu niedrig',
        '8.30' => 'Kein Zellstrom',
        '8.31' => 'Tägliche Filterlaufzeit möglicherweise zu kurz',
        '8.32' => 'Chlorkanister leer',
        '8.33' => 'Alles in Ordnung. Genießen Sie Ihren Pool!',
        '8.34' => 'Software-Neustart',
        '8.35' => 'Anlage eingeschaltet',
        '8.36' => 'Auf Werkseinstellungen zurückgesetzt',
    ];

    private function DescribeCode(string $code, array $labels = []): string
    {
        if ($code === '') {
            return 'Noch nicht empfangen';
        }
        return $labels[$code] ?? 'Bedeutung unbekannt';
    }

    private function VisibleAlarmData(string $alarmJson): string
    {
        $alarms = json_decode($alarmJson);
        if (is_array($alarms)) {
            $visible = array_values(array_filter($alarms, static fn(mixed $entry): bool =>
                !is_scalar($entry) || !in_array(trim((string)$entry), self::HIDDEN_MESSAGE_CODES, true)
            ));
            if (count($visible) !== count($alarms)) {
                return $visible === [] ? '' : json_encode($visible, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        } elseif (is_scalar($alarms) && in_array(trim((string)$alarms), self::HIDDEN_MESSAGE_CODES, true)) {
            return '';
        }
        return $alarmJson;
    }

    private function CurrentMessages(string $alarmJson): array
    {
        $messages = [];
        foreach (['PHStatus', 'RedoxStatus'] as $ident) {
            $status = GetValueString($this->GetGroupedVariableID($ident));
            if ($status !== '' && !in_array($status, self::HIDDEN_MESSAGE_CODES, true)) {
                $status = preg_match('/^\d+\.\d+$/D', $status) ? $this->DescribeCode($status) : $status;
                $messages[$status] = $status;
            }
        }

        $system = GetValueString($this->GetGroupedVariableID('SystemMessageCode'));
        $alarms = json_decode($alarmJson);
        $codes = array_merge([$system], is_array($alarms) ? $alarms : [$alarms]);
        $labels = self::SYSTEM_MESSAGE_LABELS + self::ALARM_LABELS;
        foreach ($codes as $entry) {
            if (!is_string($entry) && !is_int($entry) && !is_float($entry)) {
                continue;
            }
            $code = trim((string)$entry);
            if ($code === '' || $code === '19.174' || in_array($code, self::HIDDEN_MESSAGE_CODES, true)) {
                continue;
            }
            if (!preg_match('/^\d+(?:\.\d+)?$/D', $code)) {
                $messages[$code] = $code;
                continue;
            }
            $message = $this->DescribeCode($code, $labels);
            $messages[$message] = $message;
        }
        return array_values($messages);
    }

    /** Summarize real validity, not default zero values. Called on a minute timer and on data receipt. */
    public function UpdateDashboard(): void
    {
        $online = GetValueBoolean($this->GetGroupedVariableID('Connected')) && $this->GetBuffer('MQTTState') === 'subscribed';
        $limit = max(120, min(86400, $this->ReadPropertyInteger('StaleAfter')));
        $this->SetGroupedValue('ConnectionHealth', $online ? 'MQTT verbunden' : 'MQTT nicht verbunden');
        $fields = [
            ['pH', 'PH', 'LastPH', 'HasPH', 'pH', 'PHStatus'],
            ['Redox', 'Redox', 'LastRedox', 'HasRedox', 'mV', 'RedoxStatus'],
            ['Wassertemperatur', 'WaterTemperature', 'LastTemperature', 'HasTemperature', '°C', null],
        ];
        $theme = $this->ReadPropertyString('VisualTheme') === 'dark' ? 'dark' : 'light';
        $mini = $this->ReadPropertyString('VisualLayout') === 'mini';
        $cards = '';
        $health = [];
        $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        foreach ($fields as [$title, $ident, $timeIdent, $flagIdent, $unit, $statusIdent]) {
            $stamp = GetValueString($this->GetGroupedVariableID($timeIdent));
            $ts = $stamp !== '' ? strtotime($stamp) : false;
            $valid = GetValueBoolean($this->GetGroupedVariableID($flagIdent)) || $ts !== false;
            $age = $ts === false ? -1 : max(0, time() - $ts);
            $stale = !$valid || $age < 0 || $age > $limit;
            $quality = !$valid ? 'Keine Daten' : ($stale ? 'Veraltet' : 'Aktuell');
            $value = $valid ? number_format((float) GetValue($this->GetGroupedVariableID($ident)), $ident === 'Redox' ? 0 : ($ident === 'PH' ? 2 : 1), ',', '.') : '—';
            $detail = $valid && $ts !== false ? date('d.m. H:i', $ts) : 'Nicht empfangen';
            $icon = $ident === 'PH' ? '◉' : ($ident === 'Redox' ? '〰' : '❄');
            $tone = $ident === 'PH' ? 'ph' : ($ident === 'Redox' ? 'rx' : 'temp');
            $label = $mini && $ident === 'WaterTemperature' ? 'Wasser' : $title;
            $displayUnit = $mini && $ident === 'PH' ? '' : '<small>' . $esc($unit) . '</small>';
            $channelStatus = $statusIdent === null ? '' : GetValueString($this->GetGroupedVariableID($statusIdent));
            if (in_array($channelStatus, self::HIDDEN_MESSAGE_CODES, true)) {
                $channelStatus = '';
            }
            if (preg_match('/^\d+\.\d+$/D', $channelStatus)) {
                $channelStatus = $this->DescribeCode($channelStatus);
            }
            $cards .= '<div class="metric ' . $tone . '"><div class="metric-top"><span class="metric-icon">' . $icon . '</span><span class="metric-label">' . $esc($label) . '</span></div>'
               . '<div class="number">' . $esc($value) . $displayUnit . '</div><div class="quality ' . ($stale ? 'stale' : 'fresh') . '">● ' . $esc($quality) . ' <span>· ' . $esc($detail) . '</span></div>'
               . ($channelStatus === '' ? '' : '<div class="channel-status">' . $esc($channelStatus) . '</div>') . '</div>';
            $health[] = $title . ': ' . $quality;
        }
        $this->SetGroupedValue('DataQuality', implode(' | ', $health));
        $rawValue = fn(string $ident): string => GetValueString($this->GetGroupedVariableID($ident));
        $alarms = $this->VisibleAlarmData($rawValue('Alarms'));
        $systemMessage = $rawValue('SystemMessageCode');
        $rows = [
            'Gerätestatus' => $this->DescribeCode($rawValue('SystemStatus'), self::DEVICE_STATUS_LABELS),
            'Durchfluss' => $this->DescribeCode($rawValue('FlowState'), self::FLOW_STATUS_LABELS),
            'Systemmeldung' => in_array($systemMessage, self::HIDDEN_MESSAGE_CODES, true)
                ? null : $this->DescribeCode($systemMessage, self::SYSTEM_MESSAGE_LABELS),
            'pH-Dosierleistung' => GetValueInteger($this->GetGroupedVariableID('PHDoseRate')) . ' %',
            'Redox-Dosierleistung' => GetValueInteger($this->GetGroupedVariableID('RedoxDoseRate')) . ' %',
            'pH-Regelung' => $this->DescribeCode($rawValue('PHEnabled'), self::DOSING_STATUS_LABELS),
            'Redox-Regelung' => $this->DescribeCode($rawValue('RedoxEnabled'), self::DOSING_STATUS_LABELS),
            'pH-Kanister' => $this->DescribeCode($rawValue('PHCanister'), self::CANISTER_STATUS_LABELS),
            'Redox-Kanister' => $this->DescribeCode($rawValue('RedoxCanister'), self::CANISTER_STATUS_LABELS),
            'Firmware' => $rawValue('Firmware') ?: 'Noch nicht empfangen',
        ];
        $details = '';
        foreach ($rows as $label => $value) {
            if ($value === null) continue;
            $details .= '<div class="line"><span>' . $esc($label) . '</span><b>' . $esc($value) . '</b></div>';
        }
        $messages = $this->CurrentMessages($alarms);
        $messageText = implode("\n", $messages);
        if (GetValueString($this->GetGroupedVariableID('MessageList')) !== $messageText) {
            $this->SetGroupedValue('MessageList', $messageText);
        }
        $messageItems = implode('', array_map(static fn(string $message): string => '<li>' . $esc($message) . '</li>', $messages));
        $messageSummary = 'Meldungen' . ($messages === [] ? '' : ' (' . count($messages) . ')');
        $messageBody = $messages === [] ? '<p>Keine Meldungen zur Anzeige</p>' : '<ul>' . $messageItems . '</ul>';
        if ($alarms !== '') {
            $messageBody .= '<details class="raw-alarms" data-panel="raw"><summary>Meldungs-Rohdaten</summary><div class="alarm">' . $esc($alarms) . '</div></details>';
        }
        $productImage = 'https://www.bayrol.de/sites/bayrol/files/product_file/2025-06/Product-Visual_Automatic-Cl-pH_BAYROL-Technik_0.png';
        $css = <<<'CSS'
/* Responsive HTMLBox: viewport follows the available Symcon tile width. */
*,*::before,*::after{box-sizing:border-box}
html{font-size:16px}
body{margin:0;padding:clamp(6px,2vw,20px);background:var(--bg);color:var(--ink);font:clamp(12px,1.4vw,14px)/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;overflow-wrap:anywhere}
.light{--bg:#f3f7fa;--ink:#152e42;--muted:#71879b;--tile:#fff;--line:#dce7ef;--hero:#e6f3f7;--accent:#078faa;--ok:#099876;--shadow:0 4px 16px rgba(28,63,88,.04)}.dark{--bg:#0b1521;--ink:#edf6fc;--muted:#92a9ba;--tile:#152a3b;--line:#2b4658;--hero:#1b3545;--accent:#5bdac7;--ok:#62ddad;--shadow:none}
.shell{width:100%;max-width:1440px;min-width:0;margin-inline:auto}
.header{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 16px;margin-bottom:clamp(10px,2vw,20px)}
.header>div{flex:1 1 220px;min-width:0}
.header h1{font-size:clamp(18px,2.8vw,28px);line-height:1.2;letter-spacing:-.4px;margin:0;font-weight:780}
.subtitle{font-size:clamp(11px,1.3vw,13px);color:var(--muted);margin-top:4px}
.pill{display:inline-flex;max-width:100%;gap:6px;align-items:center;padding:7px 10px;border-radius:30px;background:var(--tile);border:1px solid var(--line);color:var(--ok);font-size:12px;font-weight:750}
.dot{width:7px;height:7px;flex:none;border-radius:50%;background:currentColor}
.hero{display:flex;flex-wrap:wrap;align-items:center;gap:clamp(10px,3vw,28px);background:var(--hero);border-radius:15px;padding:clamp(10px,2vw,24px);margin-bottom:clamp(10px,1.5vw,18px)}
.hero>div:last-child{flex:1 1 140px;min-width:0}
.device{width:clamp(64px,12vw,110px);max-width:100%;height:clamp(80px,14vw,124px);flex:0 1 auto;display:flex;justify-content:center;align-items:center}
.device img{display:block;max-width:100%;max-height:100%;object-fit:contain;filter:drop-shadow(0 9px 12px #172e3b24)}
.hero-sub{font-size:11px;font-weight:750;color:var(--muted);letter-spacing:1px}
.hero-title{font-size:clamp(20px,3vw,32px);line-height:1.2;font-weight:800;letter-spacing:-.4px;margin:5px 0}
.hero-foot{color:var(--accent);font-size:clamp(12px,1.4vw,14px);font-weight:700}
.metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr));gap:clamp(8px,1.5vw,18px)}
.metric{background:var(--tile);border:1px solid var(--line);box-shadow:var(--shadow);border-radius:14px;padding:clamp(12px,2vw,24px);min-width:0}
.metric-top{display:flex;align-items:center;gap:7px;color:var(--muted);font-weight:600;font-size:clamp(12px,1.4vw,15px)}
.metric-label{min-width:0}
.metric-icon{flex:none;color:#04a9c8;font-size:clamp(20px,2.5vw,28px);line-height:1}
.metric.rx .metric-icon{color:#ff8659}.metric.temp .metric-icon{color:#31a9e6}
.number{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 8px;margin:clamp(12px,2vw,24px) 0 10px;font-size:clamp(28px,4vw,46px);line-height:1.2;font-weight:800;letter-spacing:-.8px}
.number small{font-size:13px;letter-spacing:0;color:var(--muted);font-weight:600}
.quality{font-size:12px;font-weight:650;color:var(--ok)}.quality.stale{color:#d99135}.quality span{color:var(--muted);font-weight:400}
.strip{display:flex;flex-wrap:wrap;gap:8px 20px;margin:clamp(10px,2vw,20px) 2px;color:var(--muted);font-size:12px}.strip>span{min-width:0}.strip strong{color:var(--ink);margin-left:4px}
details{background:var(--tile);border:1px solid var(--line);border-radius:13px;min-width:0}
summary{list-style:none;padding:clamp(12px,2vw,20px);min-height:44px;display:flex;gap:12px;justify-content:space-between;align-items:center;font-size:clamp(12px,1.5vw,15px);font-weight:750;cursor:pointer;border-radius:13px}
summary::-webkit-details-marker{display:none}summary:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
summary>span:first-child{min-width:0}.chevron{flex:none;font-size:18px;color:var(--accent)}details[open] .chevron{transform:rotate(180deg)}
.contents{border-top:1px solid var(--line);padding:7px clamp(12px,2vw,20px) 16px}
.line{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:start;gap:6px 16px;padding:10px 0;border-bottom:1px solid var(--line);font-size:12px}.line>*{min-width:0}.line span{color:var(--muted)}.line b{text-align:right;overflow-wrap:anywhere}
.alarm{margin-top:12px;font-size:12px;color:var(--muted);white-space:pre-wrap;overflow-wrap:anywhere}.notice{font-size:11px;color:var(--muted);margin-top:10px}
@media(max-width:360px){.line{grid-template-columns:minmax(0,1fr)}.line b{text-align:left}.header>div{flex-basis:100%}}
@media(min-width:1000px){.line{grid-template-columns:minmax(0,2fr) minmax(0,3fr)}}
body.mini-layout{padding:4px;font-size:13px;line-height:1.35}
.mini-layout .shell{max-width:280px;padding:7px 10px;border:1px solid var(--line);border-radius:9px;background:var(--mini-bg)}
.mini-layout.light{--mini-bg:#f3f7fa;--mini-muted:#486579;--mini-ok:#08735d;--mini-alert:#983710;--mini-ph:#007c92;--mini-rx:#ad451f;--mini-temp:#156c9c}
.mini-layout.dark{--mini-bg:#152a3b;--mini-muted:#b2c5d3;--mini-ok:#62ddad;--mini-alert:#ffc296;--mini-ph:#5bdac7;--mini-rx:#ff8659;--mini-temp:#69c4f0}
.mini-header{display:flex;flex-wrap:wrap;justify-content:space-between;gap:2px 8px;font-size:11px}
.mini-header strong{min-width:0}
.mini-status{color:var(--mini-ok)}
.mini-status.offline{color:var(--mini-alert)}
.mini-layout .metrics{grid-template-columns:repeat(auto-fit,minmax(min(100%,66px),1fr));gap:5px;margin:5px 0 4px}
.mini-layout .metric{background:var(--tile);border:1px solid var(--line);border-radius:7px;box-shadow:none;padding:5px}
.mini-layout .metric-top{gap:4px;color:var(--mini-muted);font-size:11px}
.mini-layout .metric .metric-icon{font-size:11px;color:var(--mini-ph)}
.mini-layout .metric.rx .metric-icon{color:var(--mini-rx)}
.mini-layout .metric.temp .metric-icon{color:var(--mini-temp)}
.mini-layout .number{gap:0 3px;margin:0;font-size:15px;letter-spacing:0;font-variant-numeric:tabular-nums}
.mini-layout .number small{font-size:11px;color:var(--mini-muted)}
.mini-layout .quality{display:none}
.channel-status{font-size:12px;font-weight:650;margin-top:4px}
.mini-layout .channel-status{font-size:10px;color:var(--mini-muted);line-height:1.3}
.mini-layout .message-list summary{font-weight:650}
.message-list{margin:9px 0}
.message-list ul{margin:0;padding-inline-start:20px}
.message-list li + li{margin-top:3px}
.message-list p{margin:0}
.raw-alarms{margin-top:8px}
.raw-alarms .alarm{padding:0 8px 8px}
.mini-layout details{background:none;border:0}
.mini-layout .message-list{margin:6px 0;border-block:1px solid var(--line)}
.mini-layout summary{display:list-item;list-style:disclosure-closed;padding:0;min-height:18px;color:var(--mini-muted);font-size:11px}
.mini-layout details[open] summary{list-style:disclosure-open}
.mini-layout summary::-webkit-details-marker{display:inline}
.mini-layout .contents{padding:4px 0 0}
.mini-layout .line{padding:4px 0}
.mini-layout .line span,.mini-layout .alarm,.mini-layout .notice{color:var(--mini-muted)}
@media(pointer:coarse){.mini-layout summary{min-height:44px;align-content:center}}
CSS;
        $onlineText = $online ? 'MQTT verbunden' : 'Nicht verbunden';
        $phDose = GetValueInteger($this->GetGroupedVariableID('PHDoseRate'));
        $rxDose = GetValueInteger($this->GetGroupedVariableID('RedoxDoseRate'));
        $html = '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>' . $css . '</style></head><body class="' . $theme . ($mini ? ' mini-layout' : '') . '"><main class="shell">';
        if ($mini) {
            $tileTitle = trim($this->ReadPropertyString('TileTitle'));
            $html .= '<header class="mini-header"><strong>' . $esc($tileTitle !== '' ? $tileTitle : 'Bayrol PoolAccess') . '</strong><span class="mini-status' . ($online ? '' : ' offline') . '">● ' . ($online ? 'Verbunden' : 'Nicht verbunden') . '</span></header>';
        } else {
            $html .= '<header class="header"><div><h1>Bayrol Automatic Cl-pH</h1><div class="subtitle">Poolübersicht · IP-Symcon</div></div><span class="pill"><span class="dot"></span>' . $onlineText . '</span></header>'
                . '<section class="hero"><div class="device"><img src="' . $esc($productImage) . '" alt="Bayrol Automatic Cl-pH" loading="lazy"></div><div><div class="hero-sub">BAYROL AUTOMATIC</div><div class="hero-title">Wasserqualität</div><div class="hero-foot">● ' . ($online ? 'Anlage verbunden' : 'Keine MQTT-Verbindung') . '</div></div></section>';
        }
        $html .= '<section class="metrics">' . $cards . '</section>';
        if (!$mini) {
            $html .= '<div class="strip"><span>pH-Dosierung <strong>' . $phDose . ' %</strong></span><span>Redox-Dosierung <strong>' . $rxDose . ' %</strong></span></div>';
        }
        $html .= '<details class="message-list" data-panel="messages"' . (!$mini && $messages !== [] ? ' open' : '') . '><summary>' . $esc($messageSummary)
            . '</summary><div class="contents">' . $messageBody . '</div></details>';
        $summary = $mini ? 'Anlagendetails' : '<span>⚙ &nbsp; Anlagendetails anzeigen</span><span class="chevron">⌄</span>';
        $healthDetails = $mini ? '<div class="notice">' . $esc(implode(' · ', $health)) . '</div>' : '';
        $html .= '<details data-panel="device"><summary>' . $summary . '</summary><div class="contents">' . $healthDetails . $details
            . '</div></details>'
            . '</main></body></html>';
        $dashboardID = $this->GetGroupedVariableID('Dashboard');
        if (GetValueString($dashboardID) !== $html) {
            SetValue($dashboardID, $html);
            $this->UpdateVisualizationValue($html);
        }
    }

    public function GetVisualizationTile(): string
    {
        $dashboardID = $this->FindGroupedVariable('Dashboard');
        $html = $dashboardID === false ? '' : GetValueString($dashboardID);
        if ($html === '') {
            $html = '<!doctype html><html lang="de"><head><meta charset="utf-8"></head><body>'
                . '<main class="shell">Warte auf die Poolübersicht.</main></body></html>';
        }

        $script = <<<'HTML'
<script>
function handleMessage(html) {
    if (typeof html !== 'string') return;
    const next = new DOMParser().parseFromString(html, 'text/html');
    const current = document.querySelector('main.shell');
    const replacement = next.querySelector('main.shell');
    if (!current || !replacement) return;
    const expanded = new Map(Array.from(current.querySelectorAll('details[data-panel]'),
        (details) => [details.dataset.panel, details.open]));
    replacement.querySelectorAll('details[data-panel]').forEach((details) => {
        if (expanded.has(details.dataset.panel)) details.open = expanded.get(details.dataset.panel);
    });
    if (!document.head.querySelector('style') && next.head.querySelector('style')) {
        document.head.append(next.head.querySelector('style'));
    }
    document.body.className = next.body.className;
    current.replaceWith(replacement);
}
</script>
HTML;
        return str_replace('</body>', $script . '</body>', $html);
    }

 }
