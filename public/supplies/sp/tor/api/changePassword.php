<?PHP
require_once("../../conf/config.php");
require_once("../../lib/database/DatabaseServer.php");
require_once dirname(__DIR__, 5) . '/app/PasswordHash.php';
$db = new DatabaseServer();

$old_password	= $_REQUEST["old_password"];
$new_password	= $_REQUEST["new_password"];
$user_id 		= $_SESSION["user_id"];

$sql = "select c_password from dc_user where dc_user_id = ? ";
$c_password = $db->GetDataBySQL($sql, array($user_id));

if (PasswordHash::verify($old_password, $c_password)) {
	$new_hash = PasswordHash::make($db, $new_password);
	$db->BeginTran();
	$sql = "UPDATE dc_user SET c_password = ? WHERE dc_user_id = ?";
	$stmt = $db->QueryParam($sql, array($new_hash, $user_id));
	if ($stmt) {
		$db->CommitTran();
		$re = array("reval" => 0, "success" => "Success", "msg" => "บันทึกข้อมูลเรียบร้อย");
	} else {
		$db->RollBackTran();
		$re = array("reval" => 1, "success" => "Error", "msg" => "check statement : {$sql}");
	}
} else {
	$re = array("reval" => 1, "success" => "Error", "msg" => "รหัสผ่านเดิมไม่ถูกต้อง");
}

echo json_encode($re);
exit;
