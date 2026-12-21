<?php
declare(strict_types=1);
require_once __DIR__.'/ProfileBridgeTicket.php';

final class SuppliesProfileBridge
{
    public static function ticket(array $session, callable $fetch, string $key, string $sessionId, string $environment): string
    {
        if(empty($session['user_id']) || empty($session['last_login']) || isset($session['impersonation_admin_center_id']) || isset($session['impersonation_admin']))throw new RuntimeException('กรุณาใช้บัญชีจริงเพื่อเปิดโปรไฟล์');
        $sql='SELECT TOP 2 c.dc_user_id AS center_user_id FROM dbo.dc_user s INNER JOIN '.DB_CENTER.'dc_user c ON c.c_user_name=s.c_user_name WHERE s.dc_user_id=? AND s.i_enable=1 AND s.i_delete=2 AND c.i_enable=1 AND c.i_delete=2';
        $params=[(int)$session['user_id']];
        if((int)($session['dc_center_user']??0)>0){$sql.=' AND c.dc_user_id=?';$params[]=(int)$session['dc_center_user'];}
        $rows=$fetch($sql,$params);
        if(count($rows)!==1 || (int)$rows[0]['center_user_id']<1)throw new RuntimeException('บัญชี Supplies ยังเชื่อมบัญชีกลางไม่ถูกต้อง กรุณาติดต่อผู้ดูแล');
        $sourceSession=hash('sha256','SUPPLIES|'.$sessionId.'|'.$session['user_id'].'|'.$session['last_login']);
        return ProfileBridgeTicket::issue($key,(int)$rows[0]['center_user_id'],$sourceSession,$environment);
    }
}
