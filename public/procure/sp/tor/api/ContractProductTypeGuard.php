<?php
function contractProductTypeError($db, $prId, $contractId = 0)
{
    if ($contractId > 0) {
        $stmt = $db->QueryParam('SELECT s.i_purchase,s.i_product_type FROM dbo.sp_tor_contract c INNER JOIN dbo.sp_tor s ON s.tor_id=c.sp_tor_id WHERE c.sp_tor_contract_id=?', array($contractId));
    } else {
        $stmt = $db->QueryParam('SELECT i_purchase,i_product_type FROM dbo.sp_tor WHERE tor_id=?', array($prId));
    }
    $row = $stmt ? $db->Fetch($stmt) : false;
    if (!$row) return 'ไม่พบข้อมูล PR สำหรับตรวจประเภทของที่ได้มา';
    if ((int)$row['i_purchase'] === 1 && !in_array((int)$row['i_product_type'], array(1,2,3), true)) {
        return 'รายการจัดซื้อยังไม่ได้ระบุวัสดุ/ครุภัณฑ์ กรุณากลับไปแท็บรายละเอียด PR เลือกของที่ได้มาและกดบันทึกรายการ จากนั้นเปิด PR ใหม่เพื่อเพิ่มสัญญา';
    }
    return '';
}
