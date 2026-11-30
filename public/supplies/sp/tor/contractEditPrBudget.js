/* ปุ่ม "แก้ไข ประเภท PR/แหล่งเงิน" ที่หน้า ST0009 (บันทึกรายละเอียดในสัญญา)
   เจ้าของเรื่องกรอกคำขอ -> ส่งไปที่ tor/api/mnTorBudgetEditReq.php (mode REQUEST) รอผู้อนุมัติ (พี่เกด)
   ยังไม่มีหน้าอนุมัติในไฟล์นี้
   ใช้ checkbox (ติ๊ก/ไม่ติ๊กได้) ไม่ใช้ radio เพราะ radio เอาออกไม่ได้ */
Ext.openEditPrBudgetReq = function (rec) {
    if (!rec || !rec.data) {
        Ext.MessageBox.alert("แจ้งเตือน", "กรุณาเลือกรายการก่อน");
        return;
    }
    var d = rec.data;
    var win;
    if (d.i_budget_edit_pending == 1) {
        Ext.MessageBox.alert("แจ้งเตือน", "รายการนี้ส่งคำขอแก้ไขแล้ว อยู่ระหว่างรอผู้อนุมัติ");
        return;
    }

    // ประเภท PR: ใช้ combo ประเภท PR ของระบบ (Ext.i_type_bg = sp_type_bg) ต้องเลือกทุกครั้ง
    var typeCombo = new Ext.form.ComboBox({
        fieldLabel: "ประเภท PR *",
        store: Ext.i_type_bg,
        valueField: "id",
        displayField: "c_name",
        mode: "local",
        triggerAction: "all",
        forceSelection: true,
        selectOnFocus: true,
        typeAhead: false,
        editable: true,
        anchor: "100%",
        emptyText: "กรุณาเลือกประเภท PR",
    });

    // ขอยกเลิกแหล่งเงิน (ติ๊กหรือไม่ก็ได้) - ผู้อนุมัติจะเป็นคนตัดสินว่ายกเลิกจริงหรือไม่
    var fundCancelChk = new Ext.form.Checkbox({boxLabel: "ขอยกเลิกแหล่งเงินเดิม (คืนการจอง)", inputValue: "cancel"});

    var reasonField = new Ext.form.TextArea({
        fieldLabel: "เหตุผล",
        name: "reason",
        anchor: "100%",
        height: 70,
        allowBlank: false,
    });

    var form = new Ext.form.FormPanel({
        bodyStyle: "padding:10px",
        labelWidth: 150,
        border: false,
        items: [
            {xtype: "displayfield", fieldLabel: "เลขที่สัญญา", value: d.c_code || ""},
            {xtype: "displayfield", fieldLabel: "รหัส PR (tor_id)", value: d.sp_tor_id || ""},
            typeCombo,
            {xtype: "compositefield", fieldLabel: "แหล่งเงิน", items: [fundCancelChk]},
            reasonField,
        ],
    });

    win = new Ext.Window({
        title: "แก้ไข ประเภท PR / แหล่งเงิน",
        modal: true,
        width: 520,
        autoHeight: true,
        resizable: false,
        items: [form],
        buttons: [
            {
                text: "ส่งคำขอ",
                handler: function () {
                    var newType = parseInt(typeCombo.getValue(), 10) || 0;
                    if (newType <= 0) {
                        Ext.MessageBox.alert("แจ้งเตือน", "กรุณาเลือกประเภท PR ที่ต้องการ");
                        return;
                    }
                    var fundAction = fundCancelChk.getValue() ? "cancel" : "none";
                    if (!reasonField.getValue() || String(reasonField.getValue()).trim() === "") {
                        Ext.MessageBox.alert("แจ้งเตือน", "กรุณากรอกเหตุผลที่ขอแก้ไข");
                        return;
                    }
                    Ext.Ajax.request({
                        url: "tor/api/mnTorBudgetEditReq.php",
                        method: "POST",
                        params: {
                            mode: "REQUEST",
                            tor_id: d.sp_tor_id,
                            sp_tor_contract_id: d.sp_tor_contract_id,
                            new_i_type_bg: newType,
                            fund_action: fundAction,
                            new_dc_expense_budget_type_id: 0,
                            reason: reasonField.getValue(),
                        },
                        success: function (response) {
                            var res = Ext.decode(response.responseText);
                            if (res.success) {
                                // ส่งแล้ว: รายการไปอยู่ที่หน้า แก้ไขเงินงบประมาณ (repSpTorEditBg) ของผู้อนุมัติ ไม่เปิดหน้าใหม่ให้
                                Ext.MessageBox.alert("สำเร็จ", res.msg, function () {
                                    win.close();
                                    // โหลดตารางสัญญาใหม่ทันที ให้สถานะ "รออนุมัติ" ขึ้นโดยไม่ต้องรีเฟรช
                                    var grid = Ext.getCmp("tabpanel1");
                                    if (grid && grid.getStore) { grid.getStore().reload(); }
                                });
                            } else {
                                Ext.MessageBox.alert("แจ้งเตือน", res.msg || "ส่งคำขอไม่สำเร็จ");
                            }
                        },
                        failure: function (response) {
                            Ext.MessageBox.alert("ผิดพลาด", response.responseText);
                        },
                    });
                },
            },
            {
                text: "ปิด",
                handler: function () {
                    win.close();
                },
            },
        ],
    });
    win.show();
};

// ประวัติการแก้ไข PR/แหล่งเงิน: ดับเบิลคลิกคอลัมน์ "แก้ไข ประเภท PR/แหล่งเงิน" ที่หน้า ST0009
// แสดงกรอบ "ก่อนแก้ไข" / "หลังแก้ไข" ของคำขอล่าสุด (และรายการก่อนหน้าด้านล่าง)
Ext.showBudgetEditHistory = function (d) {
    var esc = Ext.util.Format.htmlEncode;
    var txt = function (v) { return (v === null || v === undefined || v === "") ? "-" : esc(String(v)); };
    var statusText = {1: "รออนุมัติ", 2: "อนุมัติแล้ว", 3: "ไม่อนุมัติ"};
    var statusColor = {1: "#c60", 2: "#080", 3: "#c00"};

    Ext.Ajax.request({
        url: "tor/api/mnTorBudgetEditReq.php",
        method: "POST",
        params: {mode: "HISTORY", tor_id: d.sp_tor_id},
        success: function (response) {
            var res = Ext.decode(response.responseText);
            if (!res.success) {
                Ext.MessageBox.alert("แจ้งเตือน", res.msg || "ดึงประวัติไม่สำเร็จ");
                return;
            }
            if (!res.data || !res.data.length) {
                Ext.MessageBox.alert("แจ้งเตือน", "PR นี้ยังไม่มีประวัติการแก้ไข");
                return;
            }
            var blocks = res.data.slice(0, 5).map(function (r) {
                var before = "ประเภท PR: " + txt(r.old_type_name) + "<br/>แหล่งเงิน: " + txt(r.old_fund_name) + "<br/>การจอง: <span style=\"color:#1a7f37;font-weight:bold\">จองเงิน</span>";
                var after;
                if (r.i_status == 2) {
                    var typeLine = r.approved_i_type_bg ? txt(r.approved_type_name) : "ไม่เปลี่ยน (" + txt(r.old_type_name) + ")";
                    var cancelLine = r.approved_cancel == 1 ? "<span style=\"color:#c00;font-weight:bold\">ยกเลิกการจอง</span>" : "<span style=\"color:#1a7f37;font-weight:bold\">จองเงิน</span>";
                    after = "ประเภท PR: " + typeLine + "<br/>แหล่งเงิน: " + txt(r.old_fund_name) + "<br/>การจอง: " + cancelLine;
                } else if (r.i_status == 3) {
                    after = "<span style=\"color:#c00\">ไม่อนุมัติ - ไม่มีการเปลี่ยนแปลง</span>";
                } else {
                    after = "<span style=\"color:#c60\">รอการอนุมัติ</span>";
                }
                return "<div style=\"display:inline-block;vertical-align:top;width:46%;border:1px solid #9bb;padding:5px;margin:0 1% 8px 1%;box-sizing:border-box\">"
                    + "<b>คำขอ " + txt(r.d_req) + "</b> สถานะ: <span style=\"color:" + (statusColor[r.i_status] || "#000") + ";font-weight:bold\">" + (statusText[r.i_status] || "-") + "</span><br/>"
                    + "เหตุผลที่ขอ: " + txt(r.c_reason) + "<br/>"
                    + "<table width=\"100%\" cellpadding=\"4\"><tr valign=\"top\">"
                    + "<td width=\"50%\" style=\"border:1px solid #ccc;padding:6px\"><b>ก่อนแก้ไข</b><br/>" + before + "</td>"
                    + "<td width=\"50%\" style=\"border:1px solid #ccc;padding:6px\"><b>หลังแก้ไข</b><br/>" + after + "</td>"
                    + "</tr></table>"
                    + (r.c_result_comment ? "หมายเหตุผู้อนุมัติ: " + txt(r.c_result_comment) + "<br/>" : "")
                    + (r.d_result ? "ผู้อนุมัติ: " + txt(r.result_name) + " / " + txt(r.d_result) : "")
                    + "</div>";
            });
            new Ext.Window({
                title: "ประวัติการแก้ไข PR/แหล่งเงิน - สัญญา " + txt(d.c_code),
                modal: true,
                width: 960,
                autoHeight: true,
                maxHeight: 420,
                autoScroll: true,
                resizable: false,
                bodyStyle: "padding:6px;font-size:11px",
                html: blocks.join(""),
                id: "pbHistWinID",
                buttons: [{text: "ปิด", handler: function () { Ext.getCmp("pbHistWinID").close(); }}],
            }).show();
        },
        failure: function (response) {
            Ext.MessageBox.alert("ผิดพลาด", response.responseText);
        },
    });
};
