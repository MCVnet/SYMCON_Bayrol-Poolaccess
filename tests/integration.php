<?php

// Integration checks with a simulated Symcon object tree and MQTT transport.
const INSTANCE_VISUALIZATION_TYPE_HTML = 1;
const IM_CHANGESTATUS = 10505;
const IS_ACTIVE = 102;
class IPSModule {
    public int $InstanceID;
    public array $properties = [], $buffers = [], $outbox = [], $timers = [], $updates = [];
    public int $visualization = 0;
    public function __construct($id) { $this->InstanceID=$id; }
    public function Create() {}
    public function ApplyChanges() {}
    public function MessageSink($ts,$sender,$message,$data) {}
    public function RegisterPropertyString($key,$value) { $this->properties[$key] ??= $value; }
    public function RegisterPropertyBoolean($key,$value) { $this->properties[$key] ??= $value; }
    public function RegisterPropertyInteger($key,$value) { $this->properties[$key] ??= $value; }
    public function ReadPropertyString($key) { return $this->properties[$key]; }
    public function ReadPropertyBoolean($key) { return $this->properties[$key]; }
    public function ReadPropertyInteger($key) { return $this->properties[$key]; }
    public function RegisterTimer($key,$value,$script) { $this->timers[$key]=$value; }
    public function SetTimerInterval($key,$value) { $this->timers[$key]=$value; }
    public function SetVisualizationType($type) { $this->visualization=$type; }
    public function UpdateVisualizationValue($value) { $this->updates[]=$value; }
    public function RegisterMessage(...$args) {}
    public function UnregisterMessage(...$args) {}
    public function HasActiveParent() { return $GLOBALS['parentOnline']; }
    public function GetBuffer($key) { return $this->buffers[$key]??''; }
    public function SetBuffer($key,$value) { $this->buffers[$key]=$value; }
    public function GetIDForIdent($key) {
        $id=IPS_FindObjectIDByIdent($key,$this->InstanceID);
        if (!IPS_VariableExists($id)) throw new Exception('Missing variable: '.$key);
        return $id;
    }
    public function SetValue($key,$value) { SetValue($this->GetIDForIdent($key),$value); }
    public function SendDataToParent($json) { $this->outbox[]=mb_convert_encoding(json_decode($json,true)['Buffer'],'ISO-8859-1','UTF-8'); }
    protected function MaintainVariable($ident,$name,$type,$profile,$position,$enabled) {
        $id=IPS_FindObjectIDByIdent($ident,$this->InstanceID);
        if (!$enabled) { if ($id!==false) unset($GLOBALS['objects'][$id]); return; }
        if ($id===false) $GLOBALS['objects'][]=[$this->InstanceID,$ident,'variable',null,$name,[false,0,0.0,''][$type]];
    }
}
function IPS_FindObjectIDByIdent($ident,$parent) { foreach ($GLOBALS['objects'] as $id=>$row) if ($row[0]===$parent && $row[1]===$ident) return $id; return false; }
function IPS_SetParent($id,$parent) { $GLOBALS['objects'][$id][0]=$parent; }
function IPS_CategoryExists($id) { return ($GLOBALS['objects'][$id][2]??null)==='category'; }
function IPS_VariableExists($id) { return ($GLOBALS['objects'][$id][2]??null)==='variable'; }
function IPS_LinkExists($id) { return ($GLOBALS['objects'][$id][2]??null)==='link'; }
function IPS_GetChildrenIDs($id) { return array_keys(array_filter($GLOBALS['objects'],fn($row)=>$row[0]===$id)); }
function IPS_GetObject($id) { return ['ObjectIdent'=>$GLOBALS['objects'][$id][1]]; }
function IPS_GetLink($id) { return ['TargetID'=>$GLOBALS['objects'][$id][3]]; }
function IPS_DeleteLink($id) { unset($GLOBALS['objects'][$id]); }
function IPS_DeleteCategory($id) { unset($GLOBALS['objects'][$id]); }
function IPS_GetName($id) { return $GLOBALS['objects'][$id][4]; }
function IPS_SetName($id,$name) { $GLOBALS['objects'][$id][4]=$name; }
function IPS_SetHiddenTitle($id,$hide) { $GLOBALS['titles'][$id]=$hide; }
function IPS_GetInstance($id) { return ['ConnectionID'=>200]; }
function IPS_SemaphoreEnter(...$args) {return true;}
function IPS_SemaphoreLeave(...$args) {}
function SetValue($id,$value) { $GLOBALS['objects'][$id][5]=$value; }
function GetValue($id) { return $GLOBALS['objects'][$id][5]; }
function GetValueBoolean($id) { return (bool)GetValue($id); }
function GetValueString($id) { return (string)GetValue($id); }
function GetValueInteger($id) { return (int)GetValue($id); }
function check($condition,$name) { if (!$condition) throw new Exception($name); echo "PASS: $name\n"; }
function packet($m,$bytes) { $m->ReceiveData(json_encode(['Buffer'=>mb_convert_encoding($bytes,'UTF-8','ISO-8859-1')])); }
function publishPacket($code,$value) {
    $topic='d02/TEST-123/v/'.$code;
    $body=pack('n',strlen($topic)).$topic.json_encode(['v'=>$value]);
    return "\x30".chr(strlen($body)).$body;
}
function publish($m, $code, $value) { packet($m, publishPacket($code, $value)); }

require __DIR__ . '/../BayrolPoolAccess/module.php';
$parentOnline=true;
$objects=[
    101=>[100,'BayrolGroupReadings','category'],102=>[100,'BayrolGroupDiagnostics','category'],
    103=>[101,'PH','variable',null,'pH',7.4],104=>[100,'Redox','variable',null,'Redox',701.0],
    105=>[101,'Redox','link',104],106=>[102,'UserLink','link',104],107=>[102,'ReadStatus','variable',null,'ReadStatus','alt'],
    108=>[101,'Dashboard','variable',null,'Poolübersicht',''],
];
$m=new BayrolPoolAccess(100);
$m->properties=['ShowDiagnostics'=>true];
$m->Create();
$m->ApplyChanges();
check($m->GetIDForIdent('PH')===103 && GetValue(103)===7.4 && $m->GetIDForIdent('ReadStatus')===107,'Migration erhält IDs und Wert');
check($m->GetIDForIdent('Dashboard')===108 && IPS_GetName(108)==='Visualisierung','Visualisierung behält Objekt-ID');
check(!isset($objects[101]) && !isset($objects[105]) && isset($objects[102],$objects[106]),'Leere Modulordner entfernt, Benutzerobjekte erhalten');
$count=count($objects); $m->ApplyChanges();
check(count($objects)===$count,'Erneutes Anwenden erzeugt keine Duplikate');
$n=new BayrolPoolAccess(300); $n->Create(); $n->ApplyChanges();
check(count(IPS_GetChildrenIDs(300))>20 && array_reduce(IPS_GetChildrenIDs(300),fn($ok,$id)=>$ok&&IPS_VariableExists($id),true),'Neuinstallation legt nur direkte Variablen an');
$m->properties=array_replace($m->properties,['Active'=>true,'DeviceSerial'=>'TEST-123','DeviceToken'=>str_repeat('c',32)]);
$m->ApplyChanges();
check(ord($m->outbox[0][0])===0x10,'MQTT CONNECT');
$m->Refresh();
check(count($m->outbox)===1,'Kein zweiter CONNECT während Anmeldung');
packet($m,"\x20"); packet($m,"\x02\x00\x00");
check(ord($m->outbox[1][0])===0x82 && count($m->outbox)===18,'Fragmentiertes CONNACK, SUBSCRIBE und 16 Leseanfragen');
packet($m,"\x90\x03\x00\x01\x00");
check(GetValue($m->GetIDForIdent('Connected'))===true,'SUBACK setzt Verbindungsstatus');
$updatesBefore = count($m->updates);
packet($m, publishPacket('4.78', 76) . publishPacket('4.82', 788) . publishPacket('4.98', 79));
check(count($m->updates) === $updatesBefore + 1, 'Ein Visualisierungsupdate für drei MQTT-Nachrichten im selben Empfangsblock');
check(GetValue(103)===7.6 && GetValue(104)===788.0 && GetValue($m->GetIDForIdent('WaterTemperature'))===7.9,'Messwerte werden skaliert und geschrieben');
$updatesBefore = count($m->updates);
publish($m,'4.78',999);
check(count($m->updates) === $updatesBefore, 'Ungültige MQTT-Werte lösen kein Visualisierungsupdate aus');
check(GetValue(103)===7.6,'Ungültige Werte werden verworfen');
publish($m,'5.45','19.173'); publish($m,'5.48','19.173'); publish($m,'10',['8.33']);
check(GetValueString($m->GetIDForIdent('MessageList'))==="Alles läuft reibungslos.\nAlles in Ordnung. Genießen Sie Ihren Pool!",'Übersetzte Meldungen ohne Duplikate');
check(str_contains($m->GetVisualizationTile(),'Meldungen (2)') && str_contains($m->GetVisualizationTile(),'handleMessage'),'Standardvisualisierung und natives Update');
$m->properties['VisualLayout']='mini'; $m->properties['ShowTileTitle']=false; $m->ApplyChanges();
check(str_contains($m->GetVisualizationTile(),'7,60') && !str_contains($m->GetVisualizationTile(),'<details') && $titles[100] && $titles[108],'Miniansicht, Messwert und Titelschalter');
$m->properties['ShowDiagnostics']=false; $m->ApplyChanges();
check(IPS_FindObjectIDByIdent('ReadStatus',100)===false && isset($objects[106]),'Diagnose abschaltbar; Benutzerobjekt bleibt');
$parentOnline=false; $m->MessageSink(time(),200,IM_CHANGESTATUS,[104]);
check(!GetValueBoolean($m->GetIDForIdent('Connected')),'Socket-Ausfall setzt Status zurück');
$parentOnline=true; $m->KeepAlive();
check(ord(end($m->outbox)[0])===0x10,'Wiederverbindung nach Socket-Ausfall');
