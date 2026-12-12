<?php
include("../../conf/config.php");
include("../database/DatabaseServer.php");
header("Content-Type: application/javascript; charset=utf-8");
?>

/* เซสชันหมดอายุ: แสดงการ์ดให้กด "ทำงานต่อ" แล้วเข้าสู่ระบบใหม่อยู่เบื้องหลัง
   หน้าเดิมไม่โหลดใหม่ ข้อมูลที่กรอกค้างไว้ยังอยู่ ถ้าต้องยืนยันตัวตนจึงค่อยแสดงหน้าล็อกอินในการ์ด */
(function () {
    if (!window.Ext || !Ext.Ajax || Ext.eisSessionGuard) return;
    Ext.eisSessionGuard = true;
    var LOGIN_URL = '/NMU_permission/launch.php?system=procure';
    var PING_URL = '/procure/sp/tor/api/mnTorController.php?mode=SESSION_PING';
    var showing = false;

    function el(tag, css, text, parent) {
        var node = document.createElement(tag);
        node.style.cssText = css;
        if (text) node.textContent = text;
        if (parent) parent.appendChild(node);
        return node;
    }

    function notify() {
        // หน้าที่ซ้อนอยู่ใน iframe ส่งไปแจ้งที่หน้านอกสุดที่เดียว กันการ์ดขึ้นซ้อนกัน
        try {
            var topExt = window.top !== window && window.top.Ext;
            if (topExt && topExt.eisSessionNotify) {
                topExt.eisSessionNotify();
                return;
            }
        } catch (e) {} // หน้านอกต่างโดเมน: แจ้งในหน้าตัวเอง
        window.__eisSessionRecovering = true; // บอก presence-client ว่าอย่าพาหน้าไปที่อื่นระหว่างล็อกอินใหม่
        if (showing) return;
        showing = true;
        showCard();
    }

    function showCard() {
        var overlay = el('div', 'position:fixed;left:0;top:0;right:0;bottom:0;z-index:2147483000;background:rgba(15,40,60,.35);'
            + 'display:flex;align-items:center;justify-content:center;font-family:Sarabun,Tahoma,sans-serif', '', document.body);
        var card = el('div', 'background:#fff;border-radius:16px;box-shadow:0 18px 50px rgba(0,0,0,.25);padding:28px 32px;'
            + 'width:380px;max-width:92vw;max-height:94vh;overflow:auto;text-align:center;box-sizing:border-box', '', overlay);
        var icon = el('div', 'width:56px;height:56px;line-height:56px;border-radius:50%;margin:0 auto 14px;background:#e6f4f3;'
            + 'color:#0b6b73;font-size:28px', '⏱', card);
        var title = el('div', 'font-size:19px;font-weight:bold;color:#17324d;margin-bottom:8px', 'เซสชันหมดอายุ', card);
        var text = el('div', 'font-size:14px;line-height:1.7;color:#55687a;margin-bottom:20px', 'ข้อมูลที่กรอกไว้ยังอยู่ครบ กดปุ่มด้านล่างเพื่อทำงานต่อ', card);
        var button = el('button', 'display:block;width:100%;padding:12px;border:0;border-radius:10px;background:#0b6b73;color:#fff;'
            + 'font:bold 15px Sarabun,Tahoma,sans-serif;cursor:pointer', 'ทำงานต่อ', card);
        button.type = 'button';
        var later = el('div', 'margin-top:12px;font-size:13px;color:#8a99a8;cursor:pointer;text-decoration:underline', 'ไว้ภายหลัง', card);
        var frame = null, timer = null, revealTimer = null;

        function close() {
            clearInterval(timer);
            clearTimeout(revealTimer);
            timer = null;
            if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
            showing = false;
            window.__eisSessionRecovering = false; // ปิดการ์ด (ไว้ภายหลัง) แล้วเซสชันครั้งต่อไปต้องขึ้นการ์ดเองได้อีก
        }

        // ต้องพิมพ์รหัส/ชื่อผู้ใช้: ขยายการ์ดแล้วแสดงหน้าล็อกอินข้างใน
        function reveal() {
            if (!timer) return;
            clearTimeout(revealTimer);
            card.style.width = '560px';
            icon.style.display = button.style.display = 'none';
            title.textContent = 'ยืนยันตัวตนเพื่อทำงานต่อ';
            text.textContent = 'ข้อมูลที่กรอกไว้ยังอยู่ครบ';
            text.style.marginBottom = '12px';
            frame.style.cssText = 'display:block;width:100%;height:62vh;border:1px solid #dde5ec;border-radius:10px';
        }

        function succeed() {
            clearInterval(timer);
            clearTimeout(revealTimer);
            timer = null;
            window.__eisSessionRecovering = false;
            if (frame && frame.parentNode) frame.parentNode.removeChild(frame);
            card.style.width = '380px';
            icon.style.display = '';
            icon.style.background = '#e7f6e7';
            icon.style.color = '#1e7d32';
            icon.textContent = '✓';
            title.textContent = 'พร้อมทำงานต่อแล้ว';
            text.textContent = 'ถ้าเมื่อสักครู่กดบันทึกไว้ กรุณากดบันทึกอีกครั้ง';
            button.style.display = '';
            button.textContent = 'ตกลง';
            button.disabled = false;
            button.style.opacity = '1';
            button.onclick = close;
            later.style.display = 'none';
        }

        later.onclick = close;
        button.onclick = function () {
            button.disabled = true;
            button.style.opacity = '.7';
            button.textContent = 'กำลังเชื่อมต่อ...';
            later.textContent = 'ยกเลิก';
            frame = el('iframe', 'position:absolute;width:1px;height:1px;opacity:0;border:0', '', card);
            frame.onload = function () {
                var path = '';
                try { path = frame.contentWindow.location.pathname; } catch (e) {}
                // หน้าที่รอให้ผู้ใช้กรอกข้อมูล
                if (/confirm-login/.test(path) || /admin-identity/.test(path) || /^\/NMU_permission\/(index(\.php)?)?$/.test(path) || /signin/.test(path)) reveal();
            };
            frame.src = LOGIN_URL;
            timer = setInterval(function () {
                // ใช้ fetch ตรง ๆ เพื่อไม่ให้การเช็คไปเรียกการ์ดซ้ำ
                fetch(PING_URL, {credentials: 'same-origin', cache: 'no-store'})
                    .then(function (response) {
                        if (response.ok && timer) succeed();
                    })['catch'](function () {});
            }, 1000);
            revealTimer = setTimeout(reveal, 8000);
        };
    }

    Ext.eisSessionNotify = notify;
    Ext.Ajax.on('requestexception', function (conn, response) {
        if (response && response.status === 401) notify();
    });
    // บาง API ตอบ 200 พร้อมข้อความล้วน
    Ext.Ajax.on('requestcomplete', function (conn, response) {
        if (response && String(response.responseText || '').trim() === 'Session หมดอายุ') notify();
    });
})();

Ext.override(Ext.data.Store,{
addField: function(field){
field = new Ext.data.Field(field);
this.recordType.prototype.fields.replace(field);
if(typeof field.defaultValue != 'undefined'){
this.each(function(r){
if(typeof r.data[field.name] == 'undefined'){
r.data[field.name] = field.defaultValue;
}
});
}
},
removeField: function(name){
this.recordType.prototype.fields.removeKey(name);
this.each(function(r){
delete r.data[name];
if(r.modified){
delete r.modified[name];
}
});
}
});
Ext.override(Ext.grid.ColumnModel,{
addColumn: function(column, colIndex){
if(typeof column == 'string'){
column = {header: column, dataIndex: column};
}
var config = this.config;
this.config = [];
if(typeof colIndex == 'number'){
config.splice(colIndex, 0, column);
}else{
colIndex = config.push(column);
}
this.setConfig(config);
return colIndex;
},
removeColumn: function(colIndex){
var config = this.config;
this.config = [config[colIndex]];
config.splice(colIndex, 1);
this.setConfig(config);
}
});


Ext.override(Ext.grid.GridPanel,{
addColumn: function(field, column, colIndex){
if(!column){
if(field.dataIndex){
column = field;
field = field.dataIndex;
} else{
column = field.name || field;
}
}
this.store.addField(field);
return this.colModel.addColumn(column, colIndex);
},
removeColumn: function(name, colIndex){
this.store.removeField(name);
if(typeof colIndex != 'number'){
colIndex = this.colModel.findColumnIndex(name);
}
if(colIndex >= 0){
this.colModel.removeColumn(colIndex);
}
}
});
<?php
$db = new DatabaseServer();

$requestFile = isset($_REQUEST["f"]) ? (string) $_REQUEST["f"] : "";
list($path) = explode(".", $requestFile);
$arrPath = explode("/", $path);

$file = "";

if (is_array($arrPath)) {
    for ($i = 2; $i <= count($arrPath) - 1; $i++) {
        $file .= "-" . $arrPath[$i];
    }

    $file = substr($file, 1);
}

$sql = "select isnull(b.i_read_self, 0) as i_read_self
			,isnull(b.i_read_cost, 0) as i_read_cost
			,isnull(b.i_read_all, 0) as i_read_all
			,isnull(b.i_per_add, 0) as i_per_add
            ,isnull(b.i_read_overall, 0) as i_read_overall
			,isnull(b.i_per_update, 0) as i_per_update
			,isnull(b.i_per_delete, 0) as i_per_delete
            ,isnull((select dc_emp_id from dbo.dc_user where dc_user_id=b.dc_user_id)
, 0) as dc_emp_id
		 from dc_menu a
			inner join dc_user_menu b on a.dc_menu_id = b.dc_menu_id
		where a.c_filelocation = ? and b.dc_user_id = ?";
$userId = (int) ($_SESSION["user_id"] ?? 0);
$data = $db->GetDataBySQL($sql, array($file, $userId));

if (is_array($data)) {
    $i_add = $data["i_per_add"];
    $i_update = $data["i_per_update"];
    $i_delete = $data["i_per_delete"];
    $dc_emp_id = $data["dc_emp_id"];
    if ($data["i_read_overall"] > 0)
        $i_read = 4;
    else if ($data["i_read_all"] > 0)
        $i_read = 3;
    else if ($data["i_read_cost"] > 0)
        $i_read = 2;
    else
        $i_read = 1;
} else {
    $i_add = 0;
    $i_update = 0;
    $i_delete = 0;
    $i_read = 1;
    $dc_emp_id = 0;
}

$sessionData = array(
    "cost_name" => (string) ($_SESSION["cost_name"] ?? ""),
    "cost_code" => (string) ($_SESSION["cost_code"] ?? ""),
    "i_type_emp" => (string) ($_SESSION["i_type_emp"] ?? ""),
    "dc_cost_id" => (int) ($_SESSION["dc_cost_id"] ?? 0),
    "dc_center_user" => (int) ($_SESSION["dc_center_user"] ?? 0),
    "user_id" => $userId,
    "dc_department_id" => (int) ($_SESSION["dc_department_id"] ?? 0),
    "dc_department_type_id" => (int) ($_SESSION["dc_department_type_id"] ?? 0),
    "i_level" => (int) ($_SESSION["i_level"] ?? 0),
    "sp_emp_id" => (int) ($_SESSION["sp_emp_id"] ?? 0),
    "user_name" => (string) ($_SESSION["user_name"] ?? ""),
    "super_user" => (string) ($_SESSION["super_user"] ?? ""),
    "dc_cost_acc_id" => (string) ($_SESSION["dc_cost_acc_id"] ?? ""),
    "i_sys" => (string) I_SYS,
    "ip_booking" => (string) IPBOOK,
    "HOST_ERP" => (string) NMU_SUPPLIES_HOST,
    "HOST_NMU" => OST_HOST . "://" . NMU_HOST,
    "NMU_EIS_HOST" => OST_HOST . "://" . NMU_EIS_HOST,
    "FM_NMU_HOST" => OST_HOST . "://" . FM_NMU_HOST,
    "NMU_PERMISSION_HOST" => OST_HOST . "://" . NMU_PERMISSION_HOST,
    "HOST_NAME" => (string) MAIN_HOST_NAME,
    "Notif_line" => OST_HOST . "://" . LINE_NOTIF,
    "IPAPIBG" => (string) IPAPIBG,
    "bg_year" => (int) YEARBG
);
$hostData = array(
    "ost_host" => (string) OST_HOST,
    "nmu_permission_host" => (string) NMU_PERMISSION_HOST,
    "nmu_eis_host" => (string) NMU_EIS_HOST,
    "nmu_host" => (string) NMU_HOST,
    "fm_nmu_host" => (string) FM_NMU_HOST,
    "nmu_api_host" => (string) NMU_API_HOST,
    "nmu_supplies_host" => (string) NMU_SUPPLIES_HOST
);

echo "
				var user_right_edit = " . intVal($i_update) . ";
				var user_right_delete = " . intVal($i_delete) . ";
				var user_right_add = " . intVal($i_add) . ";
				var user_right_read = " . intVal($i_read) . ";
				var emp_id = " . intVal($dc_emp_id) . ";
				Ext.session = Ext.apply(" . json_encode($sessionData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ");
				Ext.HostServer = " . json_encode($hostData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";
		";

