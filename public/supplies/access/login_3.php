<?PHP

require_once __DIR__ . '/../conf/presence/SuppliesLogin.php';
require_once("../conf/config.php");
require_once("../lib/database/DatabaseServer.php");

/*
 * เปลี่ยนสิทธิ์ (หน้าต่าง "เปลี่ยนสิทธิ์ Administrator" ใน js/show_nat.js): ผู้ดูแลสวมบัญชีผู้ใช้ supplies โดยไม่ต้องใช้รหัสผ่าน
 * - ตั้งแต่ All_empUserRight.php เลิกส่งรหัสผ่าน (hash) มาที่หน้าเว็บ (19 ธ.ค. 2569) วิธีเดิมที่ส่ง hash มา login จึงใช้ไม่ได้ -> Login False
 * - ตรวจสิทธิ์ฝั่ง server: ต้องเป็นผู้ดูแล (NMU_DATACENTER dc_user.i_type_user = 2) ที่ login อยู่จริง
 *   หรือผู้ดูแลที่กำลังสวมบัญชีอยู่ (session มี impersonation_admin_center_id) จึงสลับต่อไปบัญชีอื่นได้
 * - ใช้กลไกเดียวกับ access/impersonate.php (impersonation_admin_center_id): ไม่นับเป็นการ login ของผู้ใช้คนนั้นเอง
 */
if (isset($_POST["switch_user_id"])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $deny = function ($msg, $code = 403) {
        http_response_code($code);
        echo json_encode(array("reval" => 1, "success" => false, "msg" => $msg), JSON_UNESCAPED_UNICODE);
        exit;
    };
    if (empty($_SESSION['user_id']) || !empty($_SESSION['login_replaced']) || !SuppliesLogin::validate()) {
        $deny('เซสชันหมดอายุ กรุณาเข้าสู่ระบบใหม่', 401);
    }
    $db = new DatabaseServer();
    $adminCenterId = (int) ($_SESSION['impersonation_admin_center_id'] ?? 0);
    if ($adminCenterId <= 0) {
        $adminCenterId = (int) ($_SESSION['dc_center_user'] ?? 0);
        if ($adminCenterId <= 0) {
            $adminCenterId = (int) $db->GetDataBySQL("SELECT TOP 1 c.dc_user_id FROM dbo.dc_user u INNER JOIN " . DB_CENTER . "dc_user c ON c.c_user_name = u.c_user_name WHERE u.dc_user_id = ?", array((int) $_SESSION['user_id']));
        }
    }
    $isAdmin = $adminCenterId > 0 && (int) $db->GetDataBySQL("SELECT COUNT(*) FROM " . DB_CENTER . "dc_user WHERE dc_user_id = ? AND i_type_user = 2 AND i_enable = 1 AND i_delete = 2", array($adminCenterId)) > 0;
    if (!$isAdmin) {
        $deny('เฉพาะผู้ดูแลระบบเท่านั้นที่เปลี่ยนสิทธิ์ได้');
    }
    // บัญชีปลายทาง: รหัสผู้ใช้ของ NMU_DATACENTER จากรายชื่อในหน้าต่าง -> บัญชี supplies ที่ชื่อผู้ใช้ตรงกัน
    $targetName = (string) $db->GetDataBySQL("SELECT TOP 1 c_user_name FROM " . DB_CENTER . "dc_user WHERE dc_user_id = ? AND i_enable = 1 AND i_delete = 2", array((int) $_POST["switch_user_id"]));
    if ($targetName === '') {
        $deny('ไม่พบผู้ใช้ที่เลือก หรือผู้ใช้ถูกปิดการใช้งาน', 404);
    }
    $_POST["username"] = $targetName;
    $switchExtra = array('menu' => 'bi/dashBard.php', 'impersonation_admin_center_id' => $adminCenterId);
}

if (isset($_POST["username"]) && (isset($_POST["password"]) || isset($switchExtra))) {


    $db = new DatabaseServer();

    $sql = "select top 1 a.dc_user_id, a.c_password, a.dc_cost_id, b.dc_emp_id, a.c_full_name
                , IIF(c.sp_emp_id is null, 0, IIF( a.dc_user_id = 1 , 2, 1)) as i_set_type_emp
                , 0 as i_type_emp
                , isnull((select top 1 c_name from NMU_DATACENTER.dbo.dc_cost where dc_cost_id=a.dc_cost_id),'ไม่พบ') as cost_name
                , isnull((select top 1 c_code from NMU_DATACENTER.dbo.dc_cost where dc_cost_id=a.dc_cost_id),'ไม่พบ') as cost_code
                ,(select top 1 dc_area_id from NMU_DATACENTER.dbo.dc_cost where dc_cost_id=a.dc_cost_id) as dc_area_id
                , a.i_type_user
                , 0 as super_user
                , isnull((select top 1  bb.dc_cost_acc_id from NMU_DATACENTER.dbo.dc_cost bb where bb.dc_cost_id=a.dc_cost_id),0) as dc_cost_acc_id
                , isnull(c.c_name,'') as 'c_sp_emp'
                , isnull(e.c_name,'') as 'c_department_type'
                , 'สายงาน '+d.c_name as 'c_department'
                , CASE
                WHEN c.i_level = 1 THEN 'หัวหน้าหน่วยงาน'
                WHEN c.i_level = 2 THEN 'หัวหน้าสายงาน'
                ELSE 'ผู้ปฎิบัติงาน' END AS 'c_position'
                , isnull(c.dc_emp_id,0) as dc_emp_id
                , isnull(c.sp_emp_id,0) as sp_emp_id
                , isnull(c.dc_department_id,0) as dc_department_id
                , isnull(d.dc_department_type_id,0) as dc_department_type_id
                , isnull(d.i_seq,0) as i_seq
                , isnull(c.i_level,0) as i_level
                , isnull((select top 1 dc_user_id from " . DB_CENTER . "dc_user where dc_emp_id = bb.dc_emp_id),0) as dc_center_user
            from dbo.dc_user a
                left join " . DB_CENTER . "dc_emp bb on bb.c_email = a.c_user_name
                left join dbo.dc_emp b on b.dc_emp_id = a.dc_emp_id
                left join dbo.sp_emp c on c.dc_emp_id = b.dc_emp_id
                left join dbo.sp_department d on d.dc_department_id = c.dc_department_id
                left join dbo.sp_department_type e on e.dc_department_type_id = d.dc_department_type_id
            where a.i_enable = ? and a.i_delete = ? and a.c_user_name = ? " . (isset($switchExtra) ? "" : "and a.c_password = ?") . "
            order by a.d_update desc, a.dc_user_id desc";
    $loginParams = array(STATUS_ENABLE, DELETE_FALSE, $_POST["username"]);
    if (!isset($switchExtra)) $loginParams[] = $_POST["password"];
    $stmt = $db->QueryParam($sql, $loginParams);

    $re = array("reval" => 1, "success" => "Error", "msg" => "Login False");
    while ($data = $db->Fetch($stmt)) {
        $loginExtra = isset($switchExtra) ? $switchExtra : ['menu'=>'bi/dashBard.php'];
        $instance = SuppliesLogin::begin($data, $loginExtra);
        SuppliesLogin::activate($data, $instance, $loginExtra);
        $_SESSION["created"] = time();
        $_SESSION["last_activity"] = time();
        //Java Session
//        require_once("../java/Java.inc");
//        $session = java_session();
//        $session->put("DOMAIN_LOGIN", "SUPPLIES");
//        $session->put("DOMAIN", DOMAIN['en']);
//        $session->put("DOMAIN_NAME", DOMAIN['th']);
//        $session->put("user_id", intval($data["dc_user_id"]));
//
//        $session->put("user_name", $_SESSION["user_name"]);
//        $session->put("dc_emp_id", $_SESSION["dc_emp_id"]);
//        $session->put("sp_emp_id", $_SESSION["sp_emp_id"]);
//        $session->put("dc_department_id", $_SESSION["dc_department_id"]);
//        $session->put("dc_department_type_id", $_SESSION["dc_department_type_id"]);
//        $session->put("i_seq", $_SESSION["i_seq"]);
//        $session->put("i_level", $_SESSION["i_level"]);
//        $session->put("dc_center_user", intval($data["dc_center_user"]));
//        $session->put("c_sp_emp", $_SESSION["c_sp_emp"]);
//        $session->put("c_department_type", $_SESSION["c_department_type"]);
//        $session->put("c_department", $_SESSION["c_department"]);
//        $session->put("c_position", $_SESSION["c_position"]);
//        $session->put("dc_cost_id", $_SESSION["dc_cost_id"]);
//        $session->put("cost_name", $_SESSION["cost_name"]);
//        $session->put("cost_code", $_SESSION["cost_code"]);
//        $session->put("i_type_user", $_SESSION["i_type_user"]);
//        $session->put("dc_cost_acc_id", $_SESSION["dc_cost_acc_id"]);
//        $session->put("last_login", $_SESSION["last_login"]);

        $re = array("reval" => 0, "success" => "Success", "msg" => "Login Success");
    }
    if (isset($switchExtra) && (int) $re["reval"] !== 0) {
        $re = array("reval" => 1, "success" => false, "msg" => "ไม่พบบัญชี supplies ที่เปิดใช้งานของผู้ใช้นี้ (" . $_POST["username"] . ")");
    }
}

echo json_encode($re);
exit;
