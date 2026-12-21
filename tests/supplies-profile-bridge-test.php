<?php
declare(strict_types=1);
// php -n tests/supplies-profile-bridge-test.php: no SQL/network/session changes.
const DB_CENTER='NMU_DATACENTER.dbo.';
require_once __DIR__.'/../public/supplies/conf/presence/ProfileBridge.php';
$checks=0;
function profileBridgeCheck($ok){global $checks;if(!$ok)throw new RuntimeException('Assertion failed');$checks++;}
function profileBridgeReject(callable $fn){try{$fn();}catch(RuntimeException $e){global $checks;$checks++;return;}throw new RuntimeException('Expected rejection');}
$key=str_repeat('a',64);$session=['user_id'=>60499,'dc_center_user'=>28,'last_login'=>'fixture'];
$fetch=static function($sql,$params){profileBridgeCheck($params===[60499,28]);profileBridgeCheck(strpos($sql,'c.c_user_name=s.c_user_name')!==false);return [['center_user_id'=>28]];};
$ticket=SuppliesProfileBridge::ticket($session,$fetch,$key,'source-session','production');
$claims=ProfileBridgeTicket::verify($ticket,$key,'production');
profileBridgeCheck($claims['uid']===28 && $claims['uid']!==60499);
profileBridgeReject(static fn()=>SuppliesProfileBridge::ticket(array_replace($session,['impersonation_admin_center_id'=>1]),$fetch,$key,'source-session','production'));
profileBridgeReject(static fn()=>SuppliesProfileBridge::ticket($session,static fn()=>[],$key,'source-session','production'));
profileBridgeReject(static fn()=>SuppliesProfileBridge::ticket($session,static fn()=>[['center_user_id'=>28],['center_user_id'=>29]],$key,'source-session','production'));
profileBridgeReject(static fn()=>SuppliesProfileBridge::ticket([],$fetch,$key,'source-session','production'));
echo "PASS: $checks Supplies profile bridge checks; server-side central identity mapping and denied ambiguous/impersonated/anonymous launch\n";
