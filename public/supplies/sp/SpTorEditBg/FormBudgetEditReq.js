/* แท็บ "คำขอแก้ไข PR/แหล่งเงิน" ในหน้า แก้ไขเงินงบประมาณ (repSpTorEditBg.php)
   ดึงคำขอที่รออนุมัติจาก tor/api/mnTorBudgetEditReq.php (mode LIST_PENDING)
   อนุมัติ / ไม่อนุมัติ (APPROVE / REJECT) ; ดับเบิลคลิกดูค่าเดิมกับค่าที่ขอ */
Ext.budgetEditTypeStore = new Ext.data.JsonStore({
    autoLoad: true,
    url: "api/All_spAlert.php",
    baseParams: {type: "sp_type_bg", i_type_bg: true},
    root: "data",
    idProperty: "id",
    fields: ["id", "c_name"],
});

Ext.onReady(function () {
    var reqUrl = "tor/api/mnTorBudgetEditReq.php";

    var reqStore = new Ext.data.JsonStore({
        url: reqUrl,
        baseParams: {mode: "LIST_ALL"},
        root: "data",
        idProperty: "sp_tor_budget_edit_req_id",
        fields: [
            "sp_tor_budget_edit_req_id", "sp_tor_id", "pr_code", "contract_code",
            "old_i_type_bg", "old_type_name", "new_i_type_bg", "new_type_name",
            "old_dc_expense_budget_type_id", "old_fund_name",
            "new_dc_expense_budget_type_id", "new_fund_name",
            "c_fund_action", "c_reason", "d_req", "req_name",
            "i_status", "approved_i_type_bg", "approved_type_name", "approved_cancel", "c_result_comment", "d_result", "result_name",
        ],
        autoLoad: false,
        listeners: {
            load: function (store, records, opts) {
                // ถ้าไม่มีสิทธิ์ ไม่ต้องแสดงอะไร
            },
        },
    });

    function fundActionText(v) {
        if (v === "cancel") return "ยกเลิกแหล่งเงิน (คืนการจอง)";
        if (v === "change") return "เปลี่ยนเป็นแหล่งเงินอื่น";
        return "-";
    }

    function fundText(v) {
        return v === null || v === undefined || v === "" ? "-" : v;
    }

    function sendDecision(params, win) {
        Ext.Ajax.request({
            url: reqUrl,
            method: "POST",
            params: params,
            success: function (response) {
                var res = Ext.decode(response.responseText);
                Ext.MessageBox.alert(res.success ? "สำเร็จ" : "แจ้งเตือน", res.msg || "", function () {
                    if (res.success && win) win.close();
                    // อนุมัติสำเร็จจากฟอร์ม: ปิดแท็บฟอร์มแล้วกลับไปหน้ารายการหลัก
                    if (res.success && params.mode === "APPROVE") Ext.budgetEditAfterApprove();
                });
                if (res.success) reqStore.reload();
            },
            failure: function (response) {
                Ext.MessageBox.alert("ผิดพลาด", response.responseText);
            },
        });
    }

    // อนุมัติ: ผู้อนุมัติเลือกเองว่าจะเปลี่ยนประเภท PR และ/หรือยกเลิกก้อนแหล่งเงิน (แยกกันได้ หรือไม่ทำเลยก็ได้)
    // row = แถวคำขอ, overrideType = ประเภทที่ผู้อนุมัติเลือกไว้ในฟอร์ม (ถ้ามี)
    function approveDialog(row, overrideType, extra) {
        var d = row;
        var typeCombo = new Ext.form.ComboBox({
            fieldLabel: "ประเภท PR",
            store: Ext.budgetEditTypeStore,
            valueField: "id",
            displayField: "c_name",
            mode: "local",
            triggerAction: "all",
            forceSelection: true,
            editable: true,
            anchor: "100%",
            value: overrideType || d.new_i_type_bg || d.old_i_type_bg,
        });
        var chkType = new Ext.form.Checkbox({
            boxLabel: "เปลี่ยนประเภท PR (ตั้งประเภทนี้ให้ PR และก้อนเงินนี้ด้วย)",
            checked: !!(d.new_i_type_bg || overrideType) && String(typeCombo.getValue()) !== String(d.old_i_type_bg),
        });
        var chkCancel = new Ext.form.Checkbox({
            boxLabel: "ยกเลิกก้อนแหล่งเงิน \"" + (d.old_fund_name || "-") + "\" (คืนการจองทั้ง PR และสัญญาของก้อนนี้)",
            checked: false,
        });
        var note = new Ext.form.TextArea({fieldLabel: "หมายเหตุ", anchor: "100%", height: 50});
        var win = new Ext.Window({
            title: "อนุมัติคำขอแก้ไข",
            modal: true,
            width: 540,
            autoHeight: true,
            resizable: false,
            bodyStyle: "padding:10px",
            items: [new Ext.form.FormPanel({
                border: false,
                labelWidth: 80,
                items: [
                    {xtype: "label", html: "<b>PR " + d.sp_tor_id + "</b> สัญญา " + Ext.util.Format.htmlEncode(d.contract_code || "-") + "<br/>เลือกการดำเนินการที่ต้องการ (แยกกันได้ หรือไม่เลือกเลยก็ได้)<br/><br/>"},
                    typeCombo,
                    chkType,
                    chkCancel,
                    note,
                ],
            })],
            buttons: [
                {text: "บันทึกการอนุมัติ / ส่งคืนเจ้าของเรื่อง", handler: function () {
                    var t = chkType.getValue() ? 1 : 0;
                    var c = chkCancel.getValue() ? 1 : 0;
                    if (!t && !c) {
                        Ext.MessageBox.alert("แจ้งเตือน", "กรุณาเลือกอย่างน้อย 1 อย่าง หรือกด \"ไม่อนุมัติ\" จากหน้าหลัก");
                        return;
                    }
                    if (t && !typeCombo.getValue()) {
                        Ext.MessageBox.alert("แจ้งเตือน", "กรุณาเลือกประเภท PR");
                        return;
                    }
                    sendDecision({
                        mode: "APPROVE", id: d.sp_tor_budget_edit_req_id,
                        approve_type: t, approve_new_type: t ? typeCombo.getValue() : 0,
                        approve_cancel: c, comment: note.getValue() || "",
                        approve_fund: (extra && extra.fund) || 0, approve_expense: (extra && extra.expense) || 0,
                        approve_amount: (extra && extra.amount) || 0, approve_year: (extra && extra.year) || 0
                    }, win);
                }},
                {text: "ปิด", handler: function () { win.close(); }},
            ],
        });
        win.show();
    }

    // หลังอนุมัติ: ปิดแท็บรายละเอียด (ข้อมูล) ที่เปิดอยู่ แล้วกลับไปแท็บรายการ PR และโหลดรายการใหม่
    Ext.budgetEditAfterApprove = function () {
        var tabs = Ext.getCmp("contenterCenter");
        if (tabs) {
            var active = tabs.getActiveTab();
            if (active && active.id !== "tabpanel1" && active.id !== "budgetEditReqGridID") {
                tabs.setActiveTab("tabpanel1");
                tabs.remove(active);
            }
            tabs.setActiveTab("tabpanel1");
        }
        var main = Ext.getCmp("tabpanel1");
        if (main && main.getStore()) main.getStore().reload();
    };

    // เปิดจากฟอร์มแก้ไขเงิน (FormAdd): ดึงคำขอที่รออนุมัติของ PR นี้ แล้วเปิดหน้าอนุมัติ
    Ext.openApproveBudgetReq = function (torId, overrideType, extra) {
        Ext.Ajax.request({
            url: reqUrl,
            method: "POST",
            params: {mode: "LIST_PENDING", tor_id: torId},
            success: function (response) {
                var res = Ext.decode(response.responseText);
                if (!res.success) {
                    Ext.MessageBox.alert("แจ้งเตือน", res.msg || "ดึงคำขอไม่สำเร็จ");
                    return;
                }
                if (!res.data || !res.data.length) {
                    Ext.MessageBox.alert("แจ้งเตือน", "PR นี้ยังไม่มีคำขอแก้ไขที่รออนุมัติ");
                    return;
                }
                approveDialog(res.data[0], overrideType, extra);
            },
            failure: function (response) {
                Ext.MessageBox.alert("ผิดพลาด", response.responseText);
            },
        });
    };

    function rejectDialog(rec) {
        Ext.MessageBox.prompt("ไม่อนุมัติ", "กรุณาระบุเหตุผลที่ไม่อนุมัติ", function (btn, text) {
            if (btn !== "ok") return;
            if (Ext.isEmpty(String(text || "").trim())) {
                Ext.MessageBox.alert("แจ้งเตือน", "กรุณาระบุเหตุผลที่ไม่อนุมัติ");
                return;
            }
            sendDecision({mode: "REJECT", id: rec.get("sp_tor_budget_edit_req_id"), comment: text}, null);
        }, this, true);
    }

    var statusText = {1: "รออนุมัติ", 2: "อนุมัติแล้ว", 3: "ไม่อนุมัติ"};
    var statusColor = {1: "#c60", 2: "#080", 3: "#c00"};

    // ดับเบิลคลิก: เปรียบเทียบ ก่อนแก้ไข / หลังแก้ไข (ค่าที่อนุมัติจริง)
    function showDetail(rec) {
        var d = rec.data;
        var esc = Ext.util.Format.htmlEncode;
        var pending = d.i_status == 1;
        var before = "ประเภท PR: " + esc(fundText(d.old_type_name)) + "<br/>แหล่งเงิน: " + esc(fundText(d.old_fund_name)) + "<br/>การจอง: <span style=\"color:#1a7f37;font-weight:bold\">จองเงิน</span>";
        var after;
        if (d.i_status == 2) {
            var typeLine = d.approved_i_type_bg ? esc(fundText(d.approved_type_name)) : "ไม่เปลี่ยน (" + esc(fundText(d.old_type_name)) + ")";
            var cancelLine = d.approved_cancel == 1 ? "<span style=\"color:#c00;font-weight:bold\">ยกเลิกการจอง</span>" : "<span style=\"color:#1a7f37;font-weight:bold\">จองเงิน</span>";
            after = "ประเภท PR: " + typeLine + "<br/>แหล่งเงิน: " + esc(fundText(d.old_fund_name)) + "<br/>การจอง: " + cancelLine;
        } else if (d.i_status == 3) {
            after = "<span style=\"color:#c00\">ไม่อนุมัติ - ไม่มีการเปลี่ยนแปลง</span>";
        } else {
            after = "<span style=\"color:#c60\">รอการอนุมัติ</span>";
        }
        var html = "<table style=\"font-size:13px\" cellpadding=\"4\" width=\"100%\">"
            + "<tr><td colspan=\"2\"><b>สัญญา " + esc(d.contract_code || "-") + " / PR " + d.sp_tor_id + " " + esc(d.pr_code || "") + "</b></td></tr>"
            + "<tr><td><b>สถานะคำขอ</b></td><td><span style=\"color:" + (statusColor[d.i_status] || "#000") + ";font-weight:bold\">" + (statusText[d.i_status] || "-") + "</span></td></tr>"
            + "<tr><td><b>ผู้ขอ / วันที่ขอ</b></td><td>" + esc(d.req_name || "") + " / " + (d.d_req || "") + "</td></tr>"
            + "<tr><td><b>เหตุผลที่ขอ</b></td><td>" + esc(d.c_reason || "") + "</td></tr>"
            + "<tr><td colspan=\"2\"><hr/></td></tr>"
            + "<tr valign=\"top\"><td width=\"50%\" style=\"border:1px solid #9bb;padding:6px\"><b>ก่อนแก้ไข</b><br/>" + before + "</td>"
            + "<td width=\"50%\" style=\"border:1px solid #9bb;padding:6px\"><b>หลังแก้ไข</b><br/>" + after + "</td></tr>"
            + (d.c_result_comment ? "<tr><td><b>หมายเหตุผู้อนุมัติ</b></td><td>" + esc(d.c_result_comment) + "</td></tr>" : "")
            + (d.d_result ? "<tr><td><b>ผู้อนุมัติ / วันที่</b></td><td>" + esc(d.result_name || "") + " / " + d.d_result + "</td></tr>" : "")
            + "</table>";
        new Ext.Window({
            id: "budgetEditReqDetailID",
            title: "รายละเอียดคำขอแก้ไข (ก่อน / หลังแก้ไข)",
            modal: true,
            width: 620,
            autoHeight: true,
            resizable: false,
            bodyStyle: "padding:10px",
            html: html,
            buttons: [{text: "ปิด", handler: function () { Ext.getCmp("budgetEditReqDetailID").close(); }}],
        }).show();
    }

    var reqGrid = new Ext.grid.GridPanel({
        title: "คำขอแก้ไข PR/แหล่งเงิน",
        id: "budgetEditReqGridID",
        store: reqStore,
        border: false,
        loadMask: true,
        stripeRows: true,
        columns: [
            {header: "สถานะ", dataIndex: "i_status", width: 100, align: "center",
                renderer: function (v) { return "<span style=\"color:" + (statusColor[v] || "#000") + ";font-weight:bold\">" + (statusText[v] || "-") + "</span>"; }},
            {header: "เลขสัญญา", dataIndex: "contract_code", width: 130},
            {header: "PR (tor_id)", dataIndex: "sp_tor_id", width: 90},
            {header: "ประเภท PR เดิม", dataIndex: "old_type_name", width: 170},
            {header: "ประเภท PR ที่ขอ", dataIndex: "new_type_name", width: 170},
            {header: "การแก้ไขแหล่งเงิน", dataIndex: "c_fund_action", width: 170,
                renderer: function (v) { return fundActionText(v); }},
            {header: "เหตุผล", dataIndex: "c_reason", width: 260},
            {header: "ผู้ขอ", dataIndex: "req_name", width: 160},
            {header: "วันที่ขอ", dataIndex: "d_req", width: 130},
        ],
        tbar: [
            {text: "อนุมัติ", iconCls: "icon-accept", handler: function () {
                var rec = reqGrid.getSelectionModel().getSelected();
                if (!rec) return Ext.MessageBox.alert("แจ้งเตือน", "กรุณาเลือกคำขอก่อน");
                if (rec.data.i_status != 1) return Ext.MessageBox.alert("แจ้งเตือน", "คำขอนี้ดำเนินการแล้ว");
                approveDialog(rec.data, null);
            }},
            {text: "ไม่อนุมัติ", iconCls: "icon-cancel", handler: function () {
                var rec = reqGrid.getSelectionModel().getSelected();
                if (!rec) return Ext.MessageBox.alert("แจ้งเตือน", "กรุณาเลือกคำขอก่อน");
                if (rec.data.i_status != 1) return Ext.MessageBox.alert("แจ้งเตือน", "คำขอนี้ดำเนินการแล้ว");
                rejectDialog(rec);
            }},
            {text: "รีเฟรช", iconCls: "icon-refresh", handler: function () { reqStore.reload(); }},
        ],
        sm: new Ext.grid.RowSelectionModel({singleSelect: true}),
        listeners: {
            rowdblclick: function (grid, rowIndex) {
                showDetail(grid.getStore().getAt(rowIndex));
            },
        },
    });

    // เพิ่มเป็นแท็บใหม่ข้างแท็บเดิมของหน้า (contenterCenter)
    var tabs = Ext.getCmp("contenterCenter");
    if (tabs) {
        // ไม่เพิ่มแท็บ "คำขอแก้ไข PR/แหล่งเงิน" แล้ว: คำขอจะแสดงที่แท็บแก้ไขเงิน และอนุมัติจากหน้าแก้ไขเงินเลย
        tabs.on("tabchange", function (panel, tab) {
            if (tab && tab.id === "budgetEditReqGridID") reqStore.reload();
        });
    }
});
