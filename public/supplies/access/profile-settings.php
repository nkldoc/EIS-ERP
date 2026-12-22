<?php
declare(strict_types=1);
require_once __DIR__.'/../conf/config.php';
require_once __DIR__.'/../conf/presence/SuppliesLogin.php';
require_once __DIR__.'/../conf/presence/ProfileBridge.php';
header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store, private');header('Referrer-Policy: strict-origin');
try{
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);throw new RuntimeException('เปิดจากเมนูตั้งค่าส่วนตัวเท่านั้น');}
    if(empty($_SESSION['user_id']) || !SuppliesLogin::validate()){http_response_code(401);throw new RuntimeException('กรุณาเข้าสู่ระบบ Supplies ใหม่');}
    $expected=hash_hmac('sha256','supplies-profile|'.$_SESSION['user_id'],session_id());
    if(!hash_equals($expected,(string)($_POST['csrf']??''))){http_response_code(403);throw new RuntimeException('กรุณาโหลดหน้า Supplies ใหม่ก่อนเปิดโปรไฟล์');}
    $profileSession=$_SESSION;$profileSessionId=session_id();session_write_close();
    $file=Presence::directory().'/supplies.secret';
    if(!is_readable($file))throw new RuntimeException('ยังไม่ได้ตั้งค่าการเชื่อมโปรไฟล์');
    $db=new DatabaseServer();
    $fetch=static function($sql,$params)use($db){$s=$db->QueryParam($sql,$params);$rows=[];while($s&&($row=$db->Fetch($s)))$rows[]=$row;if($s)$db->FreeSTMT($s);return $rows;};
    $production=PresenceEnvironment::isProduction();
    $ticket=SuppliesProfileBridge::ticket($profileSession,$fetch,trim(file_get_contents($file)),$profileSessionId,$production?'production':'local');
    $destination=($production?'https://doc-eis.nmu.ac.th':'').'/eis-docs/profile/index.php';
}catch(Throwable $e){
    if(http_response_code()<400)http_response_code(503);
    error_log('Supplies profile launch failed: '.get_class($e));
    echo '<!doctype html><html lang="th"><meta charset="utf-8"><p>เปิดโปรไฟล์ไม่สำเร็จ กรุณาปิดแล้วเปิดจาก Supplies ใหม่ หากยังไม่ได้ให้ผู้ดูแลตรวจบัญชีกลางและสิทธิ์อ่าน supplies.secret</p></html>';exit;
}
?>
<!doctype html><html lang="th"><meta charset="utf-8"><title>กำลังเปิดโปรไฟล์</title><p>กำลังเชื่อมโปรไฟล์ EIS-DOCS…</p><form id="profile-handoff" method="post" action="<?=htmlspecialchars($destination,ENT_QUOTES,'UTF-8')?>"><input type="hidden" name="ticket" value="<?=htmlspecialchars($ticket,ENT_QUOTES,'UTF-8')?>"><noscript><button>เปิดโปรไฟล์</button></noscript></form><script>document.getElementById('profile-handoff').submit();</script></html>
