<?php
/*
 * รายชื่อพนักงานพัสดุสำหรับ ComboBox (All_RepSpTorPAuser.php ทั้ง sp/api, sp/tor/api, bi/api ใช้ร่วมกัน)
 * - 1 คน = 1 แถว (เดิม join dc_user ตรง ๆ ทำให้คนที่มีหลายบัญชีขึ้นชื่อซ้ำ)
 * - คนที่ใช้งานอยู่ขึ้นก่อน เรียงตามสายงาน แล้วตามชื่อ (แสดงเฉพาะชื่อ)
 * - ไม่แสดงคนที่ปิดใช้งาน (sp_emp.i_enable <> 1 / ถูกลบ / ไม่มีบัญชีผู้ใช้ที่เปิดใช้งาน)
 * ผู้เรียกกำหนดขอบเขต (ใครเห็นใคร) เองผ่าน $where (เงื่อนไขของ sp_emp alias a ใช้ ? ได้) และ $params
 */
if (!function_exists('spEmpListRows')) {
    function spEmpListRows($db, $where = '', array $params = array(), $requireDepartment = true)
    {
        $sql = "SELECT a.sp_emp_id, a.c_name, ISNULL(a.dc_department_id,0) AS dc_department_id,
                       ISNULL(d.c_name,'') AS department_name,
                       CASE WHEN a.i_enable = 1 AND ISNULL(a.i_delete,2) <> 1
                                 AND EXISTS (SELECT 1 FROM dc_user u WHERE u.dc_emp_id = a.dc_emp_id AND u.i_enable = 1 AND ISNULL(u.i_delete,2) <> 1)
                            THEN 1 ELSE 0 END AS is_active
                FROM sp_emp a
                LEFT JOIN sp_department d ON d.dc_department_id = a.dc_department_id
                WHERE a.dc_emp_id > 1
                  AND EXISTS (SELECT 1 FROM dc_user b WHERE b.dc_emp_id = a.dc_emp_id)"
            . ($requireDepartment ? " AND a.dc_department_id > 0" : "")
            . " AND a.i_enable = 1 AND ISNULL(a.i_delete,2) <> 1
                  AND EXISTS (SELECT 1 FROM dc_user u2 WHERE u2.dc_emp_id = a.dc_emp_id AND u2.i_enable = 1 AND ISNULL(u2.i_delete,2) <> 1)"
            . " {$where}
                ORDER BY is_active DESC, CASE WHEN ISNULL(a.dc_department_id,0) > 0 THEN 0 ELSE 1 END, a.dc_department_id, a.c_name, a.sp_emp_id";
        $rows = array();
        $stmt = $db->QueryParam($sql, $params);
        if (!$stmt) {
            return $rows;
        }
        while ($r = $db->Fetch($stmt)) {
            $name = trim((string) $r['c_name']);
            $rows[] = array(
                'id' => (string) $r['sp_emp_id'],
                'c_name' => $name . ((int) $r['is_active'] === 1 ? '' : ' (ปิดใช้งาน)'),
                'c_emp_name' => $name,
                'dc_department_id' => (int) $r['dc_department_id'],
                'department_name' => trim((string) $r['department_name']),
                'is_active' => (int) $r['is_active'],
            );
        }
        return $rows;
    }
}
