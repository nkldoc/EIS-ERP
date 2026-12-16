/* global Ext, user_right_add, user_right_edit, user_right_delete */
// rec.get('i_purchase')==1 line 4682   
// var ip

    Ext.storeBank = new Ext.data.JsonStore({
        autoLoad: true,
        storeId: "myStoreCost",
        url: "api/All_ArCombo.php",
        baseParams: {type: "storeBank"},
        root: "data",
        idProperty: "id",
        totalProperty: "totalCount",
        fields: ["no", "id", "c_code", "c_name"],
    });
 Ext.ColumGridPop = [
        {header: "ID System", sortable: true, hidden: true, dataIndex: "id"},
        {header: "รหัส", sortable: true, dataIndex: "c_code"},
        {
            header: "ชื่อ",
            sortable: true,
            id: "c_name",
            dataIndex: "c_name",
            renderer: function (value, metaData, record, rowIndex, colIndex, store) {
                metaData.attr = "style='cursor:pointer';";
                return value;
            },
        },
    ];
    Ext.PopBank = new Ext.ux.Poplov({
        text: "ชื่อธนาคาร",
        id: "dc_bank_idID", //go to relation
        iconCls: "page_magnify",
        valueHidden: "dc_bank_id", //go to hidden
        store: Ext.storeBank,
        headerGrid: Ext.ColumGridPop,
        widthText: 280,
        fieldLabel: "ชื่อธนาคาร ",
        // listeners   : {'render' : function(p){ this.hide(); } }
    });
const saveDtl = function (mode) {
    let msg = "";
    let jsonArr = [];
    var num = Ext.getCmp("gridEditor").store.data.items.length - 1;
    var row = 0;
    while (num >= row) {
        if (document.getElementById("chk_" + row).checked == true) {
            jsonArr.push({
                sp_tor_id: Ext.TOR_ID,
                sp_tor_dtl_id: document.getElementById("chk_" + row).value,
                sp_tor_contract_id: Ext.SP_TOR_CONTRACT_ID,
                sp_tor_hdr_period_id: Ext.SP_TOR_HDR_PERIOD_ID,
                i_qty: document.getElementById("num_" + row).value,
                // f_net_unit_price: document.getElementById("num_" + row).value,
                // c_name: Ext.getCmp("gridEditor").store.data.items[row].data.c_name,
            });
        }
        row++;
    }

    if (jsonArr.length <= 0) {
        msg += "<span style='white-space: nowrap;'>- กรุณาเลือกรายการ</span><br>";
    }
    if (msg == "") {

        Ext.Ajax.request({
            url: "tor/api/mnTorController.php",
            method: "POST",
            params: {
                mode: "UP_SP_TOR_DTL_PERIOD",
                data: JSON.stringify(jsonArr),
            },
            success: function (result, request) {
                Ext.getCmp("win-frm-perid-bal-dtlID").getEl().unmask();
                let json = Ext.util.JSON.decode(result.responseText);
                Ext.Msg.alert("แจ้งเตือน", json.msg);
                Ext.getCmp("win-frm-perid-bal-dtlID").destroy();
                Ext.store4.load({
                    callback: function (record, operation, success) {
                        if (success) {
                            var i = this.data.length - 1;
                            if (i >= 0) {
                                Ext.getCmp("bbf_total_price4ID").setValue(record[i].get("f_total_amt"));
                                Ext.getCmp("bbf_qty4ID").setValue(record[i].get("i_qty_amt"));
                            } else {
                                Ext.getCmp("bbf_total_price4ID").setValue("0");
                                Ext.getCmp("bbf_qty4ID").setValue("0.00");
                            }
                        }
                    },
                });
                if (json.success == true) {
                    Ext.Msg.alert("แจ้งเตือน", "บันทึกรายการเรียบร้อย");
                }
            },
            failure: function (result, request) {
                Ext.MessageBox.alert("Failed", result.responseText);
            },
        });
    } else {
        Ext.Msg.alert("แจ้งเตือน", msg);
    }
};

// [FUND-GUARD] บันทึกงวดด้วย mode UP_SP_TOR_DTL_PERIOD_NEW แล้วให้เซิร์ฟเวอร์ตรวจว่าแหล่งเงินตรงกับ PR/การจองเงินหรือไม่
// ถ้าไม่ตรง จะถามยืนยันก่อนบันทึก (ส่ง confirm_fund_mismatch=1 ซ้ำ) เพื่อกันเลือกแหล่งเงินผิดตั้งแต่ต้นทาง
// [FUND-GUARD] ฟอร์มงวด (mode UP_SP_TOR_HDR_PERIOD / _NEW / UP_SP_TOR_HDR_DTL_PERIOD ของ contractNew.js) ส่งด้วย form.submit: ให้เซิร์ฟเวอร์ตรวจแหล่งเงิน ถ้าไม่ตรงให้ถามยืนยันแล้วส่งซ้ำ
if (!Ext.fundGuardForm) {
    Ext.fundGuardForm = true;
    (function () {
        var origDoAction = Ext.form.BasicForm.prototype.doAction;
        Ext.form.BasicForm.prototype.doAction = function (action, options) {
            var self = this;
            var mf = self.findField ? self.findField("mode") : null;
            var mode = mf ? mf.getValue() : null;
            if (action === "submit" && (mode === "UP_SP_TOR_HDR_PERIOD" || mode === "UP_SP_TOR_HDR_PERIOD_NEW" || mode === "UP_SP_TOR_HDR_DTL_PERIOD")) {
                options = Ext.apply({}, options);
                var confirmed = options.params && options.params.confirm_fund_mismatch;
                var origFail = options.failure;
                options.params = Ext.apply({}, options.params, {check_fund: 1});
                if (!confirmed) {
                    options.failure = function (f, a) {
                        if (a && a.failureType === Ext.form.Action.SERVER_INVALID && a.result && a.result.fund_mismatch === true) {
                            Ext.Msg.show({
                                title: "ยืนยันแหล่งเงิน",
                                msg: a.result.msg + "<br><br>ต้องการบันทึกด้วยแหล่งเงินที่เลือกต่อหรือไม่?",
                                buttons: Ext.Msg.YESNO,
                                icon: Ext.Msg.WARNING,
                                fn: function (btn) {
                                    if (btn === "yes") {
                                        var o = Ext.apply({}, options);
                                        o.params = Ext.apply({}, options.params, {confirm_fund_mismatch: 1});
                                        o.failure = origFail;
                                        origDoAction.call(self, "submit", o);
                                    }
                                },
                            });
                            return;
                        }
                        if (origFail) origFail.apply(options.scope || this, arguments);
                    };
                }
            }
            return origDoAction.call(this, action, options);
        };
    })();
}
if (!Ext.fundGuardSend) {
    Ext.fundGuardSend = function (cfg) {
        cfg.params = cfg.params || {};
        cfg.params.check_fund = 1;
        var origSuccess = cfg.success;
        cfg.success = function (result, request) {
            var json = null;
            try {
                json = Ext.util.JSON.decode(result.responseText);
            } catch (e) {
                json = null;
            }
            if (json && json.fund_mismatch === true) {
                Ext.Msg.show({
                    title: "ยืนยันแหล่งเงิน",
                    msg: "<span style='white-space: nowrap;'>" + json.msg + "<br><br>ต้องการบันทึกด้วยแหล่งเงินที่เลือกต่อหรือไม่?</span>",
                    buttons: Ext.Msg.YESNO,
                    icon: Ext.Msg.WARNING,
                    fn: function (btn) {
                        if (btn === "yes") {
                            cfg.params.confirm_fund_mismatch = 1;
                            cfg.success = origSuccess;
                            Ext.Ajax.request(cfg);
                        } else if (typeof cfg.onCancel === "function") {
                            cfg.onCancel();
                        }
                    },
                });
                return;
            }
            if (typeof origSuccess === "function") {
                origSuccess.call(this, result, request);
            }
        };
        Ext.Ajax.request(cfg);
    };
}

const savePerid = function () {
    var i_purchase = Ext.selectRow.get('i_purchase'); // ซื้อ/จ้าง/เช่า
    var i_hire_type = Ext.getCmp("period_i_hire_type").getValue().inputValue; // ได้มาเป็นของ 
    var i_product_type = Ext.getCmp("period_i_product_type2").getValue().inputValue; // วัสดุ หรือครุภัณธฑ์

    console.log('ซื้อ/จ้าง/เช่า ' + i_purchase + ' ได้มาเป็นของ ' + i_hire_type + ' วัสดุ หรือครุภัณธฑ์' + i_product_type + ' ');

//    return false;

    let msg = "";

    if (Ext.getCmp("period_dc_expense_budget_type_id").getValue() <= 0) {
        msg += "<span style='white-space: nowrap;'>- กรุณาเลือกแหล่งเงิน</span><br>";
    }
    if (Ext.getCmp("period_po_expense_id").getValue() <= 0) {
        msg += "<span style='white-space: nowrap;'>- กรุณาเลือกรายการย่อย</span><br>";
    }
    if (Ext.getCmp("period_c_name").getValue() == "") {
        msg += "<span style='white-space: nowrap;'>- กรุณาเลือกกรอกชื่อ</span><br>";
    }
    if (Ext.getCmp("period_i_qty").getValue() <= 0) {
        msg += "<span style='white-space: nowrap;'>- กรุณาระบุจำนวน</span><br>";
    }
    if (Ext.getCmp("period_dc_unit_type_id").getValue() <= 0) {
        msg += "<span style='white-space: nowrap;'>- กรุณาเลือกหน่วยนับ</span><br>";
    }


    let jsonArr = [];

    if (msg == "") {

        Ext.fundGuardSend({
            url: "tor/api/mnTorController.php",
            method: "POST",
            params: {
                mode: "UP_SP_TOR_DTL_PERIOD_NEW",
                sp_tor_id: Ext.TOR_ID,
                sp_tor_contract_id: Ext.SP_TOR_CONTRACT_ID,
                sp_tor_hdr_period_id: Ext.SP_TOR_HDR_PERIOD_ID,
                sp_tor_dtl_period_id: Ext.SP_TOR_DTL_PERIOD_ID,
                dc_bg_budget_type_id: Ext.getCmp("period_dc_expense_budget_type_id").getValue(),
                po_expense_id: Ext.getCmp("period_po_expense_id").getValue(),
                i_hire_type: Ext.getCmp("period_i_hire_type").getValue().inputValue,
                i_product_type: Ext.getCmp("period_i_hire_type").getValue().inputValue == 1 ? Ext.getCmp("period_i_product_type2").getValue().inputValue : null,
                //       inv_mode_id: Ext.getCmp("period_i_product_type2").getValue().inputValue == 1 ? Ext.getCmp("inv_mode_idID").value : 0,
                //         am_mode_id: Ext.getCmp("period_i_product_type2").getValue().inputValue == 2 ? Ext.getCmp("am_mode_idID").value : 0,
                i_is_inv: Ext.getCmp("period_i_is_invG2s1").getValue() == true ? 1 : 0,
                c_name: Ext.getCmp("period_c_name").getValue(),
                i_qty: Ext.getCmp("period_i_qty").getValue(),
                f_net_unit_price: Ext.getCmp("period_f_net_unit_price").getValue(),
                dc_unit_type_id: Ext.getCmp("period_dc_unit_type_id").getValue(),
            },
            success: function (result, request) {
                Ext.getCmp("win-frm-perid-bal-dtl2ID").getEl().unmask();
                let json = Ext.util.JSON.decode(result.responseText);
                Ext.Msg.alert("แจ้งเตือน", json.msg);
                Ext.getCmp("win-frm-perid-bal-dtl2ID").destroy();
                Ext.store4.load({
                    callback: function (record, operation, success) {
                        if (success) {
                            var i = this.data.length - 1;
                            if (i >= 0) {
                                Ext.getCmp("bbf_total_price4ID").setValue(record[i].get("f_total_amt"));
                                Ext.getCmp("bbf_qty4ID").setValue(record[i].get("i_qty_amt"));
                            } else {
                                Ext.getCmp("bbf_total_price4ID").setValue("0");
                                Ext.getCmp("bbf_qty4ID").setValue("0.00");
                            }
                        }
                    },
                });

                if (json.success == true) {
                    Ext.Msg.alert("แจ้งเตือน", "บันทึกรายการเรียบร้อย");
                }
            },
            failure: function (result, request) {
                Ext.MessageBox.alert("Failed", result.responseText);
            },
        });
    } else {
        Ext.Msg.alert("แจ้งเตือน", msg);
    }
};

const delete_dtl_period = function () {
    var win = new Ext.Window({
        id: "win-msg-delete",
        title: "Remove",
        modal: true,
        width: 250,
        height: 130,
        html: "ท่านต้องการที่จะลบข้อมูล ?",
        buttons: [
            {
                text: "ตกลง",
                handler: function () {
                    Ext.Ajax.request({
                        url: "tor/api/mnTorController.php",
                        params: {
                            mode: "DELETE_SP_TOR_DTL_PERIOD",
                            id: Ext.SP_TOR_DTL_PERIOD_ID,
                        },
                        method: "GET", //POST
                        success: function (result, request) {
                            Ext.getCmp("win-msg-delete").destroy();
                            Ext.store4.load({
                                callback: function (record, operation, success) {
                                    if (success) {
                                        var i = this.data.length - 1;
                                        if (i >= 0) {
                                            Ext.getCmp("bbf_total_price4ID").setValue(record[i].get("f_total_amt"));
                                            Ext.getCmp("bbf_qty4ID").setValue(record[i].get("i_qty_amt"));
                                        } else {
                                            Ext.getCmp("bbf_total_price4ID").setValue("0");
                                            Ext.getCmp("bbf_qty4ID").setValue("0.00");
                                        }
                                    }
                                },
                            });
                        },
                        failure: function (result, request) {
                            Ext.MessageBox.alert("Failed", result.responseText); // connect error
                        },
                    });
                    Ext.getCmp("gridSub3ID").getStore().reload();
                    Ext.store3.load();
                },
            },
            {
                text: "ยกเลิก",
                handler: function () {
                    Ext.getCmp("win-msg-delete").hide();
                    Ext.getCmp("win-msg-delete").destroy();
                    Ext.getCmp("tabpanel1").getStore().reload();
                },
            },
        ],
    }).show();
};

const delete_htl_period = function () {
    var win = new Ext.Window({
        id: "win-msg-delete",
        title: "Remove",
        modal: true,
        width: 250,
        height: 130,
        html: "ท่านต้องการที่จะลบข้อมูล ?",
        buttons: [
            {
                text: "Confirm",
                handler: function () {
                    Ext.Ajax.request({
                        url: "tor/api/mnTorController.php",
                        params: {
                            mode: "DELETE_SP_TOR_HDR_PERIOD",
                            id: Ext.SP_TOR_HDR_PERIOD_ID,
                        },
                        method: "GET", //POST
                        success: function (result, request) {
                            Ext.getCmp("win-msg-delete").destroy();
                            Ext.store3.load({
                                callback: function (record, operation, success) {
                                    // if (success) {
                                    //   var i = this.data.length - 1;
                                    //   if (i >= 0) {
                                    //     Ext.getCmp("bbf_total_price4ID").setValue(record[i].get("f_total_amt"));
                                    //     Ext.getCmp("bbf_qty4ID").setValue(record[i].get("i_qty_amt"));
                                    //   } else {
                                    //     Ext.getCmp("bbf_total_price4ID").setValue("0");
                                    //     Ext.getCmp("bbf_qty4ID").setValue("0.00");
                                    //   }
                                    // }
                                },
                            });
                        },
                        failure: function (result, request) {
                            Ext.MessageBox.alert("Failed", result.responseText); // connect error
                        },
                    });
                },
            },
            {
                text: "ยกเลิก",
                handler: function () {
                    Ext.getCmp("win-msg-delete").hide();
                    Ext.getCmp("win-msg-delete").destroy();
                    Ext.getCmp("tabpanel1").getStore().reload();
                },
            },
        ],
    }).show();
};

function checkID(id, row) {
    var num2 = Ext.getCmp("gridEditor").store.data.items[row].data.f_unit_price;
    num2 = num2 ? num2.replace(/,/g, "") : "";
    var num = Ext.getCmp("gridEditor").store.data.items[row].data.i_qty;
    if (document.getElementById("chk_" + row).checked == true) {
        document.getElementById("num_" + row).value = num;
        var sum = document.getElementById("num_" + row).value * num2;
        document.getElementById("txt_sum_" + row).innerHTML = floatRenderer(floatMinus(sum, 2) + "&nbsp;&nbsp;&nbsp;");
    } else {
        document.getElementById("num_" + row).value = null;
        document.getElementById("txt_sum_" + row).innerHTML = "&nbsp;";
        // var rowitem = Ext.getCmp("gridEditor").store.data.items[row];
        // rowitem.set("i_num_select", null);
    }
}

function change_checkbox(value, row) {
    var num2 = Ext.getCmp("gridEditor").store.data.items[row].data.f_unit_price;
    var num = Ext.getCmp("gridEditor").store.data.items[row].data.i_qty;
    num2 = num2 ? num2.replace(/,/g, "") : "";
    if (document.getElementById("num_" + row).value > 0 && document.getElementById("num_" + row).value <= num) {
        document.getElementById("chk_" + row).checked = true;
        var sum = document.getElementById("num_" + row).value * num2;
        document.getElementById("txt_sum_" + row).innerHTML = floatRenderer(floatMinus(sum, 2) + "&nbsp;&nbsp;&nbsp;");
    } else {
        if (document.getElementById("num_" + row).value > num) {
            Ext.Msg.alert("แจ้งเตือน", "กรุณาระบุจำนวนไม่เกินที่ Tor กำหนด");
        }
        document.getElementById("chk_" + row).checked = false;
        document.getElementById("num_" + row).value = null;
        document.getElementById("txt_sum_" + row).innerHTML = "&nbsp;";
    }
}

function checkAll(v) {
    if (v) {
        var num = Ext.getCmp("gridEditor").store.data.items.length - 1;
        var row = 0;
        while (num >= row) {
            document.getElementById("chk_" + row).checked = true;
            checkID("", row);
            row++;
        }
    } else {
        var num = Ext.getCmp("gridEditor").store.data.items.length - 1;
        var row = 0;
        while (num >= row) {
            document.getElementById("chk_" + row).checked = false;
            checkID("", row);
            row++;
        }
    }
}

function win_hdr_period() {


    var tabs = new Ext.FormPanel({
        labelWidth: 175,
        bodyStyle: "padding:1px",
        id: "form-widgets",
        url: "tor/api/mnTorController.php",
        border: false,
        width: 1000,
        items: {
            xtype: "tabpanel",
            activeTab: 0,
            defaults: {
                autoHeight: true,
                bodyStyle: "padding:10px",
            },
            items: [
                {
                    title: "รายละเอียดงวดงานในสัญญา", //htmleditor
                    layout: "form",
                    defaults: {width: 430},
                    border: false,
                    defaultType: "textfield",
                    items: [
                        {
                            xtype: "hidden",
                            name: "mode",
                            value: "UP_SP_TOR_HDR_PERIOD",
                        },
                        {
                            xtype: "hidden",
                            name: "sp_tor_hdr_period_id",
                            value: Ext.SP_TOR_HDR_PERIOD_ID,
                        },
                        {
                            xtype: "hidden",
                            name: "tor_id",
                            value: Ext.TOR_ID,
                        },
                        {
                            xtype: "hidden",
                            name: "sp_tor_contract_id",
                            value: Ext.SP_TOR_CONTRACT_ID,
                        },
                        {
                            xtype: "hidden",
                            name: "i_is_po",
                            value: Ext.I_IS_PO,
                        },
                        {
                            xtype: "hidden",
                            name: "i_is_purchase",
                        },
                        {
                            xtype: "hidden",
                            name: "ap_po_hdr_id",
                        },
                        {
                            fieldLabel: "งวดที่",
                            xtype: "numberfield",
                            style: "text-align: center",
                            name: "i_period",
                            width: 50,
                            validator: function (val) {
                                var regex = /^([0-9]+|[0-9]{1,3}(,[0-9]{3})*)(\.)?$/;
                                if (!regex.test(val)) {
                                    return "กรุณากรอก ตัวเลข";
                                    return true;
                                } else {
                                    return true;
                                }
                            },
                        },
//                        {
//                                    fieldLabel: "copy งวด",
//                                    xtype: "numberfield",
//                            style: "text-align: center",
//                            value: 0,
//                            name: "i_copy_period",
//                            id: "i_copy_periodID",
//                                    width: 50,
//                                    validator: function (val) {
//                                        var regex = /^([0-9]+|[0-9]{1,3}(,[0-9]{3})*)(\.)?$/;
//                                        if (!regex.test(val)) {
//                                            return "กรุณากรอก ตัวเลข";
//                                            return true;
//                                        } else {
//                                            return true;
//                                        }
//                                    },
//                                },
                        {
                            xtype: "checkbox",
                            id: "i_is_lastID",
                            name: "i_is_last",
                            height: 20,
                            boxLabel: "กรณีเป็นงวดสุดท้าย/งวดเดียว/PO จะมีการแจ้งเตือนก่อนหมดสัญญา",
                            inputValue: "1",
                        },
                        {
                            xtype: "datefield",
                            fieldLabel: "วันที่ออกเอกสาร  ",
                            id: "d_doc_dateID",
                            name: "d_doc_date",
                            width: 100,
                            validator: function (val) {
                                if (Ext.isEmpty(val)) {
                                    return "กรุณากรอก วันที่ออกเอกสาร ";
                                } else {
                                    return true;
                                }
                            },
                            listeners: {
                                change: function () {
                                    d_doc_dateID_Change();
                                },
                            },
                        },
                        {
                            xtype: "radiogroup",
                            columns: [150, 200],
                            fieldLabel: "ลักษณะบันทึกวันส่งงวด",
                            id: "i_day_useID",
                            name: "i_day_use",
                            items: [
                                {
                                    checked: true,
                                    inputValue: 1,
                                    name: "i_day_use_l",
                                    boxLabel: "วันที่กำหนดส่งในงวดงาน",
                                },
                                {
                                    inputValue: 0,
                                    name: "i_day_use_l",
                                    boxLabel: "จำนวนวันที่กำหนดส่งในงวดงาน",
                                },
                            ], //radiogroup
                            listeners: {
                                change: function () {
                                    if (this.getValue().inputValue == 0) {
                                        Ext.getCmp("group_period_date").hide();
                                        Ext.getCmp("group_i_day").show();
                                    } else {
                                        Ext.getCmp("group_period_date").show();
                                        Ext.getCmp("group_i_day").hide();
                                    }
                                },
                                // afterrender: function () {
                                //   if (this.getValue().inputValue == 0) {
                                //     Ext.getCmp("group_period_date").hide();
                                //     Ext.getCmp("group_i_day").show();
                                //   } else {
                                //     Ext.getCmp("group_period_date").show();
                                //     Ext.getCmp("group_i_day").hide();
                                //   }
                                // },
                            },
                        },
                        {
                            xtype: "buttongroup",
                            fieldLabel: "วันที่กำหนดส่งในงวดงาน  ",
                            id: "group_period_date",
                            width: 500,
                            frame: false,
                            border: false,
                            items: [
                                {
                                    xtype: "datefield",
                                    id: "d_period_dateID",
                                    name: "d_period_date",
                                    width: 100,
                                    validator: function (val) {
                                        if (Ext.isEmpty(val)) {
                                            return "กรุณากรอก วันที่กำหนดส่งในงวดงาน  ";
                                        } else {
                                            return true;
                                        }
                                    },
                                    listeners: {
                                        change: function () {
                                            d_period_dateID_change();
                                        },
                                    },
                                },
                                {
                                    xtype: "tbspacer",
                                    width: 18,
                                },
                                {
                                    xtype: "displayfield",
                                    id: "txt_d_period_dateID",
                                    value: "",
                                    width: 400,
                                    style: {
                                        color: "red",
                                    },
                                },
                            ],
                        },
                        {
                            xtype: "buttongroup",
                            fieldLabel: "จำนวนวันที่กำหนดส่งในงวดงาน  ",
                            id: "group_i_day",
                            hidden: true,
                            hideMode: "offsets",
                            width: 500,
                            frame: false,
                            border: false,
                            items: [
                                {
                                    xtype: "textfield",
                                    id: "i_dayID",
                                    style: "text-align: center",
                                    name: "i_day",
                                    width: 50,
                                    validator: function (val) {
                                        var regex = /^([0-9]+|[0-9]{1,3}(,[0-9]{3})*)(\.)?$/;
                                        if (!regex.test(val)) {
                                            return "กรุณากรอก ตัวเลข";
                                            return true;
                                        } else {
                                            return true;
                                        }
                                    },
                                    listeners: {
                                        change: function () {
                                            i_dayID_Change();
                                        },
                                    },
                                },
                                {
                                    xtype: "displayfield",
                                    value: "วัน",
                                },
                                {
                                    xtype: "tbspacer",
                                    width: 18,
                                },
                                {
                                    xtype: "displayfield",
                                    id: "txt_i_dayID",
                                    value: "",
                                    width: 400,
                                },
                            ],
                        },
                        {
                            xtype: "buttongroup",
                            fieldLabel: "จำนวนวันที่แจ้งเตือน  ",
                            id: "group_i_alert",
                            frame: false,
                            border: false,
                            items: [
                                {
                                    xtype: "textfield",
                                    id: "i_alertID",
                                    style: "text-align: center",
                                    name: "i_alert",
                                    width: 50,
                                    validator: function (val) {
                                        var regex = /^([0-9]+|[0-9]{1,3}(,[0-9]{3})*)(\.)?$/;
                                        if (!regex.test(val)) {
                                            return "กรุณากรอก ตัวเลข";
                                            return true;
                                        } else {
                                            return true;
                                        }
                                    },
                                    listeners: {
                                        change: function () {
                                            i_alertID_Change();
                                        },
                                    },
                                },
                                {
                                    xtype: "displayfield",
                                    value: "วัน",
                                },
                                {
                                    xtype: "tbspacer",
                                    width: 18,
                                },
                                {
                                    xtype: "displayfield",
                                    id: "txt_i_alertID",
                                    value: "",
                                    width: 400,
                                },
                            ],
                        },

                        {
                            fieldLabel: "วงเงินในงวด",
                            id: "f_total_amtID",
                            width: 150,
                            name: "f_total_amt",
                            listeners: {
                                blur: function () {
                                    var f_total = parseFloat(this.getValue().replace(/,/g, "") / 1);
                                    this.setValue(Ext.floatRenderer(f_total));
                                },
                            },
                            style: {
                                labelAlign: "right",
                                "font-weight": "bold",
                                padding: "1px",
                                margin: "1px",
                                color: "blue",
                                "background-color": "#fff",
                                "text-align": "right",
                            },
                        },
                        {
                            xtype: "buttongroup",
                            fieldLabel: "แหล่งเงิน 2",
                            frame: false,
                            border: false,
                            items: [

                                new Ext.form.ComboBox({
                                    mode: "local",
                                    store: Ext.dc_expense_budget_type2,
                                    fieldLabel: "แหล่งเงินที่ 1",
                                    width: 500,
                                    value:Ext.selectRow.get('dtl_dc_expense_budget_type_id'),
                                    submitValue: true,
                                    id: "dc_expense_budget_type_id1TxtID",
                                    name: "dc_bg_budget_type_id",
                                    hiddenName: "dc_expense_budget_type_id",
                                    valueField: "id",
                                    displayField: "c_name",
                                    triggerAction: "all",
                                    forceSelection: true,
                                    selectOnFocus: true,
                                    typeAhead: false,
                                    emptyText: "กรุณาเลือกแหล่งเงิน...",
                                    listeners: {
                                        afterrender: function () {
                                            this.fn = function () {};

                                        },
                                        Change: function () {
                                            this.fn();
                                        },
                                        beforequery: function (q) {
                                            if (q.query) {
                                                var length = q.query.length;
                                                q.query = new RegExp(Ext.escapeRe(q.query));
                                                q.query.length = length;
                                            }
                                        },
                                        blur: function () {
                                            this.getStore().clearFilter();
                                            //***************************************************************************************แผนหรืองวด******************************************************************* 

                                            if (this.getValue() == 4 || this.getValue() == 5) {
                                                Ext.getCmp('i_pr_type2ID').setValue(2);
                                            } else {
                                                Ext.getCmp('i_pr_type2ID').setValue(1);
                                            }
                                            //*********************************************************************************************************************************************************************                                                 
                                            // alert(this.getValue());
                                        },
                                    },
                                }),
                            ]
                        },
                        new Ext.form.ComboBox({
                    mode: "local",
//                    readOnly: true,
                    store: Ext.dc_cost, 
                    anchor: "50%",
                    fieldLabel: "หน่วยงานที่รับของ",
                    value:Ext.selectRow.get('dc_cost_id'),
                    valueField: "id",
                    displayField: "c_name",
                    hiddenName: "dc_cost2_id",
                    id: "dc_cost2_idID",
                    name: "c_cost2_name",
                    triggerAction: "all",
                    forceSelection: true,
                    selectOnFocus: true,
                    typeAhead: false,
                    emptyText: "กรุณาเลือก...",
                    validator: function (val) {
                      if (!Ext.isEmpty(val)) {
                        return true;
                      } else {
                        return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                      }
                    },
                    listeners: {
                      afterrender: function () {
                        this.fn = function () {};
                      },
                      Change: function () {
                        this.fn();
                      },
                      beforequery: function (q) {
                        if (q.query) {
                          var length = q.query.length;
                          q.query = new RegExp(Ext.escapeRe(q.query));
                          q.query.length = length;
                        }
                      },
                      blur: function () {
                        this.getStore().clearFilter();
                      },
                    },
                  }),
                        {
                            xtype: "radiogroup",
                            columns: [98, 98],
                            fieldLabel: "",
                            id: "i_pr_type2ID",
                            name: "i_pr_type1", 
                            items: [
                                {
                                    checked: true,
                                    name: "i_pr_type1",
                                    inputValue: 1,
                                    boxLabel: "จองแบบแผน",
                                },
                                {
                                    inputValue: 2,
                                    name: "i_pr_type1",
                                    boxLabel: "จองแบบงวด",
                                }
                            ], //radiogroup
                        },
                        {
                            fieldLabel: "หมายเหตุ",
                            id: "c_comment_product3ID",
                            name: "c_discription3",
                            xtype: "textarea",
                            height: 40,
                            width: 430,
                            listeners: {
                                render: function (p) {
                                    // this.hide();
                                },
                                afterrender: function () {
                                    if (Ext.SP_TOR_HDR_PERIOD_ID > 0) {
                                        d_doc_dateID_Change();
                                    }
                                },
                            },
                        },
                        {
                            fieldLabel: "",
                            id: "copy_contract_dtl_id",
                            name: "copy_contract_dtl",
                            xtype: "radiogroup",
                            columns: [150, 150],
                            items: [
                                {
                                    checked: true,
                                    inputValue: "save",
                                    name: "copy_contract_dtl",
                                    boxLabel: "บันทึกรายการ"
                                },
                                {

                                    inputValue: "copy_period",
                                    hidden: (Ext.SP_TOR_HDR_PERIOD_ID > 0) ? false : true,
                                    name: "copy_contract_dtl",
                                    boxLabel: "คัดลอกรายการ"
                                }
                            ]
                        },
                    ],
                },
            ],
        },
    });
    Ext.storeUnitType.load({
        callback: function (recordx, operation, success) {
            if (success) {
                var win = new Ext.Window({
                    id: "win-frm-dtlID",
//                    layout: "fit",
                    width: 1000,
                    height: 500,
                    //closeAction: 'hide',
                    plain: true,
                    modal: true,
                    items: tabs,
                    buttons: [
                        {
                            text: "บันทึกรายการ",
                            id: "buSaveSub2ID",
                            iconCls: "icon-save",
//                text: "Save",
                            handler: function () {


                                msg = "";
                                var formSubmit = function () {
                                    form.submit({
                                        waitMsg: "Saving Data...",
                                        success: function (form, action) {
                                            Ext.SP_TOR_HDR_PERIOD_ID = action.result.id;
                                            var d_period_date = action.result.d_period_date;
                                            var i_period = action.result.i_period;
                                            var c_doc_ref_contract = action.result.c_doc_ref_contract;
                                            var dc_creditor_name = action.result.dc_creditor_name;
                                            var f_total_amt = action.result.f_total_amt;
                                            Ext.Msg.alert("Success", action.result.msg, function (form, action) {
                                                Ext.getCmp("gridSub3ID").getStore().reload();
                                                Ext.store3.load();
                                                // Ext.selectRow = null;
                                                Ext.getCmp("win-frm-dtlID").destroy();
                                                Ext.store4.setBaseParam("tor_id", Ext.SP_TOR_HDR_PERIOD_ID);
                                                Ext.store4.setBaseParam("sp_tor_hdr_period_id", Ext.SP_TOR_HDR_PERIOD_ID);
                                                Ext.store4.load({
                                                    callback: function (record, operation, success) {

                                                    },
                                                });
                                                Ext.getCmp("DISPLAY_c_name_dtl_period").setValue(c_doc_ref_contract);
                                                Ext.getCmp("DISPLAY_creditor_name_dtl_period").setValue(dc_creditor_name);
                                                Ext.getCmp("DISPLAY_creditor_d_doc_date_dtl_period").setValue(d_period_date);
                                                Ext.getCmp("DISPLAY_creditor_f_total_amt_dtl_period").setValue(f_total_amt);
                                                Ext.getCmp("winChequeID").unhideTabStripItem(2);
                                                Ext.getCmp("winChequeID").setActiveTab(1);
                                               
                                                // if (Ext.getCmp("copy_contract_dtl_id").getValue().inputValue == 'save')
                                                //     Ext.getCmp("winChequeID").setActiveTab(2);
                                                // else

                                            });
                                        },
                                        failure: function (form, action) {
                                            switch (action.failureType) {
                                                case Ext.form.Action.CLIENT_INVALID:
                                                    Ext.Msg.alert("แจ้งเตือน", "กรอกข้อมูลให้ครบถ้วน !!!");
                                                    break;
                                                case Ext.form.Action.CONNECT_FAILURE:
                                                    Ext.Msg.alert("แจ้งเตือน", "พลข้อผิดพลาดในการเชื่อต่อเครือข่าย");
                                                    break;
                                                case Ext.form.Action.SERVER_INVALID:
                                                    Ext.Msg.alert("แจ้งเตือน", action.result.msg);
                                            }
                                        },
                                    });
                                }; //END
                                var form = Ext.getCmp("form-widgets").getForm();
                                formSubmit(form);
                            },
                        },
                        {
                            text: "ยกเลิก",
                            handler: function () {
                                Ext.getCmp("win-frm-dtlID").destroy();
                            },
                        },
                    ],
                });
                var rec = Ext.selectRow_PeridHdr;
                if (Ext.selectRow_PeridHdr != null) {
                    Ext.getCmp("win-frm-dtlID").items.items[0].getForm().loadRecord(rec);
                }
                win.show();
                
            }
        },
    });
}

function win_dtl_period() {

    Ext.am_mode_acc = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_AmModeAcc.php",
        baseParams: {
            type: "am_mode_acc",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_code", "c_name"],
    });
    Ext.inv_mode_acc = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_AmModeAcc.php",
        baseParams: {
            type: "inv_mode_acc",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_code", "c_name"],
    });
    var tabs = new Ext.FormPanel({
        labelWidth: 175,
        border: false,
        width: 1000,
        items: {
            xtype: "tabpanel",
            activeTab: 0,
            defaults: {
                autoHeight: true,
                bodyStyle: "padding:10px",
            },
            items: [
                {
                    title: "รายละเอียดของที่จัดซื้อไม่อยู่ใน TOR",
                    id: "form-dtl-period",
                    layout: "form",
                    defaults: {width: 430},
                    defaultType: "textfield",
                    items: [
                        new Ext.form.ComboBox({
                            mode: "local",
                            store: Ext.dc_expense_budget_type2,
                            fieldLabel: "แหล่งเงิน",
                            anchor: "60%",
                            submitValue: true,
                            id: "period_dc_expense_budget_type_id",
                            name: "dc_bg_budget_type_id",
                            valueField: "id",
                            displayField: "c_name",
                            triggerAction: "all",
                            forceSelection: true,
                            selectOnFocus: true,
                            typeAhead: false,
                            emptyText: "กรุณาเลือกแหล่งเงิน...",
                            listeners: {
                                afterrender: function () {
                                    this.setValue(Ext.selectRow.data.dc_expense_budget_type_id);
                                    this.fn = function () {};
                                },
                                Change: function () {
                                    this.fn();
                                },
                                beforequery: function (q) {
                                    if (q.query) {
                                        var length = q.query.length;
                                        q.query = new RegExp(Ext.escapeRe(q.query));
                                        q.query.length = length;
                                    }
                                },
                                blur: function () {
                                    this.getStore().clearFilter();
                                },
                            },
                        }), //
                        new Ext.form.ComboBox({
                            mode: "local",
                            store: Ext.po_expense,
                            valueField: "id",
                            displayField: "c_name",
                            anchor: "70%",
                            submitValue: true,
                            id: "period_po_expense_id",
                            name: "po_expense_id",
                            triggerAction: "all",
                            allBlank: true,
                            forceSelection: true,
                            selectOnFocus: true,
                            fieldLabel: "รายการย่อย",
                            width: 200,
                            typeAhead: false,
                            emptyText: "กรุณาเลือกใช้จ่าย...",
                            listeners: {
                                afterrender: function () {
                                    this.setValue(Ext.selectRow.data.po_expense_id);
                                    this.fn = function () {};
                                },
                                Change: function () {
                                    this.fn();
                                },
                                beforequery: function (q) {
                                    if (q.query) {
                                        var length = q.query.length;
                                        q.query = new RegExp(Ext.escapeRe(q.query));
                                        q.query.length = length;
                                    }
                                },
                                blur: function () {
                                    this.getStore().clearFilter();

                                },
                            },
                        }),
                        {
                            xtype: "radiogroup",
                            columns: [98, 110],
                            fieldLabel: "ลักษณะการจ้าง",
                            id: "period_i_hire_type",
                            name: "i_hire_type",
                            items: [
                                {
                                    checked: true,
                                    inputValue: 1,
                                    name: "i_hire_type_l",
                                    boxLabel: "จ้างแบบได้ของ",
                                },
                                {
                                    inputValue: 0,
                                    name: "i_hire_type_l",
                                    boxLabel: "จ้างแบบไม่มีของ",
                                },
                            ], //radiogroup
                            listeners: {
                                change: function () {
                                    if (this.getValue().inputValue == 0) {
                                        Ext.getCmp("period_i_product_type2").hide();
                                        Ext.getCmp("period_i_is_invG2").hide();
                                        //                                       Ext.getCmp('inv_mode_idID').hide();
                                        //                                    Ext.getCmp('am_mode_idID').hide();
                                    } else {
                                        Ext.getCmp("period_i_product_type2").show();
                                        Ext.getCmp("period_i_is_invG2").show();
                                        //      Ext.getCmp('inv_mode_idID').show();
                                        //       Ext.getCmp('am_mode_idID').show();
                                    }
                                },
                                afterrender: function () {
                                    if (Ext.selectRow.get('i_purchase') == 1)
                                        this.hide();
                                    else
                                        this.show();
                                }
                            },
                        },
                        {
                            xtype: "radiogroup",
                            columns: [98, 98],
                            fieldLabel: "ของที่ได้มา",
                            id: "period_i_product_type2",
                            name: "i_product_type",
                            items: [
                                {
                                    checked: true,
                                    // hidden: true,
                                    name: "i_product_type",
                                    id: "i_product_type0",
                                    inputValue: 0,
                                    boxLabel: "ไม่มีของ",
                                },
                                {
                                    inputValue: 2,
                                    name: "i_product_type",
                                    id: "i_product_type2",
                                    boxLabel: "ครุภัณฑ์",
                                },
                                {
                                    // checked: true,
                                    name: "i_product_type",
                                    inputValue: 1,
                                    boxLabel: "วัสดุทั่วไป",
                                    id: "i_product_type1",
                                },
                            ], //radiogroup
                            listeners: {
                                /* change: function () {
                                 if (Ext.getCmp('period_i_product_type2').getValue().inputValue == 1) { //วัสดุ
                                 Ext.getCmp('inv_mode_idID').show();
                                 Ext.getCmp('am_mode_idID').hide();
                                 
                                 } else {
                                 Ext.getCmp('am_mode_idID').show();
                                 Ext.getCmp('inv_mode_idID').hide();
                                 }
                                 },*/
                                afterrender: function () {
                                    if (Ext.getCmp("period_i_hire_type").getValue().inputValue == 0) {
                                        Ext.getCmp("period_i_product_type2").hide();
                                        Ext.getCmp("period_i_is_invG2").hide();
                                    } else {
                                        Ext.getCmp("period_i_product_type2").show();
                                        Ext.getCmp("period_i_is_invG2").show();
                                    }
                                },
                            },
                        },
                        /*          new Ext.form.ComboBox({
                         mode: "local",
                         store: Ext.am_mode_acc,
                         fieldLabel: "หมวดค่าสินทรัพย์",
                         anchor: "98%",
                         id: "am_mode_idID",
                         submitValue: true,
                         name: "c_am_mode_id",
                         hiddenName: "am_mode_id",
                         valueField: "id",
                         displayField: "c_name",
                         triggerAction: "all",
                         forceSelection: true,
                         selectOnFocus: true,
                         typeAhead: false,
                         emptyText: "กรุณาเลือกหมวดสินทรัพย์...",
                         listeners: {
                         Change: function () {},
                         beforequery: function (q) {
                         if (q.query) {
                         var length = q.query.length;
                         q.query = new RegExp(Ext.escapeRe(q.query));
                         q.query.length = length;
                         }
                         },
                         blur: function () {
                         this.getStore().clearFilter();
                         },
                         },
                         }),
                         new Ext.form.ComboBox({
                         mode: "local",
                         store: Ext.inv_mode_acc,
                         fieldLabel: "หมวดค่าวัสดุ",
                         anchor: "98%",
                         id: "inv_mode_idID",
                         submitValue: true,
                         name: "c_inv_mode_id",
                         hiddenName: "inv_mode_id",
                         valueField: "id",
                         displayField: "c_name",
                         triggerAction: "all",
                         forceSelection: true,
                         selectOnFocus: true,
                         typeAhead: false,
                         emptyText: "กรุณาเลือกหมวดวัสดุ",
                         listeners: {
                         Change: function () {},
                         beforequery: function (q) {
                         if (q.query) {
                         var length = q.query.length;
                         q.query = new RegExp(Ext.escapeRe(q.query));
                         q.query.length = length;
                         }
                         },
                         blur: function () {
                         this.getStore().clearFilter();
                         },
                         },
                         }),*/

                        {
                            xtype: "checkboxgroup",
                            fieldLabel: "การจัดเก็บ",
                            name: "period_i_is_inv",
                            id: "period_i_is_invG2",
                            items: [
                                {
                                    id: "period_i_is_invG2s1",
                                    boxLabel: "เข้าคลัง",
                                    name: "i_is_inv",
                                    // inputValue: 1,
                                    listeners: {
                                        afterrender: function () {
                                            if (Ext.selectRow_PeridDtl != null) {
                                                if (Ext.selectRow_PeridDtl.get("i_is_inv") == true) {
                                                    Ext.getCmp("period_i_is_invG2s1").setValue(true);
                                                }
                                            }
                                        },
                                    },
                                },
                            ],
                        },
                        {
                            fieldLabel: "ชื่อรายการ",
                            id: "period_c_name",
                            name: "c_name",
                            allowBlank: false,
                        },
                        {
                            fieldLabel: "จำนวน",
                            xtype: "numberfield",
                            id: "period_i_qty",
                            name: "i_qty",
                            value: 1,
                        },
                        {
                            fieldLabel: "ราคา/ต่อหน่วย ",
                            id: "period_f_net_unit_price",
                            name: "f_net_unit_price",
                            listeners: {
                                blur: function () {
                                    var f_total = parseFloat(this.getValue().replace(/,/g, "") / 1);
                                    this.setValue(Ext.floatRenderer(f_total));
                                    if (this.getValue() == "" || this.getValue() == 0) {
                                        this.setValue("0.00")
                                    }
                                },
                                afterrender: function () {
                                    if (this.getValue() == "" || this.getValue() == 0) {
                                        this.setValue("0.00")
                                    }
                                },
                            },
                            style: {
                                labelAlign: "right",
                                "font-weight": "bold",
                                padding: "1px",
                                margin: "1px",
                                color: "blue",
                                "background-color": "#fff",
                                "text-align": "right",
                            },
                        },
                        new Ext.form.ComboBox({
                            mode: "local",
                            fieldLabel: "หน่วยนับ",
                            submitValue: true,
                            // hiddenName: "dc_unit_type_id",
                            id: "period_dc_unit_type_id",
                            name: "dc_unit_type_id",
                            store: Ext.storeUnitType,
                            valueField: "id",
                            displayField: "c_name",
                            //value: Ext.bgYear,
                            triggerAction: "all",
                            forceSelection: true,
                            selectOnFocus: true,
                            typeAhead: false,
                            emptyText: "กรุณาเลือกหน่วยนับ...",
                            listeners: {
                                beforequery: function (q) {
                                    if (q.query) {
                                        var length = q.query.length;
                                        q.query = new RegExp(Ext.escapeRe(q.query));
                                        q.query.length = length;
                                    }
                                },
                                blur: function () {
                                    this.getStore().clearFilter();
                                },
                            },
                        }),
                    ],
                },
            ],
        },
        buttons: [
            {
                text: "บันทึกรายการ",
                id: "buSaveSub3ID",
                iconCls: "icon-save",
//                            text: "Save",
                handler: function () {
                    savePerid();
                    Ext.getCmp("gridSub3ID").getStore().reload();
                    Ext.store3.load();
                },
            },
            {
                text: "ยกเลิก",
                handler: function () {
                    Ext.getCmp("win-frm-perid-bal-dtl2ID").destroy();
                },
            },
        ],
    });
    var win = new Ext.Window({
        collapsible: true,
        maximizable: true,
        id: "win-frm-perid-bal-dtl2ID",
        layout: "fit",
        width: 1000,
        height: 400,
        title: "รายการของ",
        plain: true,
        modal: true,
        items: tabs,
        bbar: [{xtype: "button"}],
    });
    var rec = Ext.selectRow_PeridDtl;
    if (Ext.selectRow_PeridDtl != null) {

//        Ext.getCmp("win-frm-perid-bal-dtl2ID").items.items[0].getForm().loadRecord(rec);
        Ext.am_mode_acc.reload({
            callback: function (record, operation, success) {
                if (success) {
                    Ext.am_mode_acc.reload({
                        callback: function (record, operation, success) {
                            if (success) {

                                Ext.getCmp("win-frm-perid-bal-dtl2ID").items.items[0].getForm().loadRecord(rec);
                            }
                        },
                    });

                }
            },
        });
    } else {

//        Ext.selectRow.set('c_name', null); 
        Ext.getCmp("win-frm-perid-bal-dtl2ID").items.items[0].getForm().loadRecord(Ext.selectRow);
    }
    win.show();

    /*if (Ext.getCmp('period_i_product_type2').getValue().inputValue == 1) { //วัสดุ
     Ext.getCmp('inv_mode_idID').show();
     Ext.getCmp('am_mode_idID').hide();
     
     } else {
     Ext.getCmp('am_mode_idID').show();
     Ext.getCmp('inv_mode_idID').hide();
     }*/

    // }
    // },
    // });
}

function i_alertID_Change() {
    if (Ext.getCmp("i_alertID").getValue() != "") {
        var Text_alert = "";
        if (Ext.getCmp("d_period_dateID").getValue() == "") {
            var Txt = Ext.getCmp("i_day_useID").getValue().inputValue == 0 ? "จำนวนวันที่กำหนดส่งในงวดงาน" : "วันที่กำหนดส่งในงวดงาน";
            Text_alert = "<font color='red'>* กรุณากรอก : " + Txt + "</font>";
        }
        if (Ext.getCmp("i_alertID").getValue() < 0) {
            Text_alert = "<font color='red'> * กรุณากรอก : จำนวนวัน ตั้งแต่ 0 ขึ้นไป</font>";
        }

        if (Text_alert == "") {
            var day = Ext.getCmp("i_alertID").getValue();
            var oneDay = 24 * 60 * 60 * 1000;
            var secondDate = new Date(Ext.util.Format.date(Ext.getCmp("d_period_dateID").getValue(), "Y/m/d"));
            var date = new Date(secondDate.getTime() - oneDay * day);

            var FullDay = date.toLocaleDateString("th-TH", {
                year: "numeric",
                month: "short",
                day: "numeric",
                weekday: "long",
            });
            var Txt2 = "";
            if (date.getTime() == addY(0).getTime()) {
                Txt2 = "<font color='red'> *(วันแจ้งเตือนเท่ากับวันปัจุบัน)</font>";
            }
            if (date.getTime() < addY(0).getTime()) {
                Txt2 = "<font color='red'> *(วันแจ้งเตือนน้อยกว่าวันปัจุบัน)</font>";
            }
            Ext.getCmp("txt_i_alertID").setValue("<font color='green'>แจ้งเตือน ณ " + FullDay + "</font> " + Txt2);
        } else {
            Ext.getCmp("txt_i_alertID").setValue(Text_alert);
            Ext.getCmp("i_alertID").setValue(null);
        }
    } else {
        Ext.getCmp("txt_i_alertID").setValue(null);
        Ext.getCmp("i_alertID").setValue(null);
    }
}

function i_dayID_Change() {
    if (Ext.getCmp("i_dayID").getValue() != "") {
        var Text_alert = "";
        if (Ext.getCmp("d_doc_dateID").getValue() == "") {
            Text_alert = "<font color='red'>* กรุณากรอก : วันที่ออกเอกสาร</font>";
        }
        if (Ext.getCmp("i_dayID").getValue() < 0) {
            Text_alert = "<font color='red'> * กรุณากรอก : จำนวนวัน ตั้งแต่ 0 ขึ้นไป</font>";
        }

        if (Text_alert == "") {
            var day = Ext.getCmp("i_dayID").getValue();
            var oneDay = 24 * 60 * 60 * 1000;
            var firstDate = new Date(Ext.util.Format.date(Ext.getCmp("d_doc_dateID").getValue(), "Y/m/d"));
            var date = new Date(firstDate.getTime() + oneDay * day);
            Ext.getCmp("d_period_dateID").setValue(new Date(firstDate.getTime() + oneDay * day));
            Ext.getCmp("txt_d_period_dateID").setValue("<font color='green'>จำนวน " + day + " วัน</font>");

            var FullDay = date.toLocaleDateString("th-TH", {
                year: "numeric",
                month: "short",
                day: "numeric",
                weekday: "long",
            });
            Ext.getCmp("txt_i_dayID").setValue("<font color='green'>" + FullDay + "</font>");

            if (Ext.getCmp("i_alertID").getValue() != "") {
                i_alertID_Change();
            }
        } else {
            Ext.getCmp("txt_i_dayID").setValue(Text_alert);
            Ext.getCmp("d_period_dateID").setValue("");
            Ext.getCmp("i_dayID").setValue(null);
            Ext.getCmp("i_alertID").setValue(null);
            Ext.getCmp("txt_i_alertID").setValue(null);
            Ext.getCmp("txt_d_period_dateID").setValue(null);
        }
    } else {
        Ext.getCmp("txt_i_dayID").setValue(null);
        Ext.getCmp("d_period_dateID").setValue("");
        Ext.getCmp("i_dayID").setValue(null);
        Ext.getCmp("i_alertID").setValue(null);
        Ext.getCmp("txt_i_alertID").setValue(null);
        Ext.getCmp("txt_d_period_dateID").setValue(null);
    }
}

function d_period_dateID_change() {
    if (Ext.getCmp("d_period_dateID").getValue() != "") {
        var Text_alert = "";
        if (Ext.getCmp("d_doc_dateID").getValue() == "") {
            Text_alert = "<font color='red'>* กรุณากรอก : วันที่ออกเอกสาร</font>";
        } else {
            var oneDay = 24 * 60 * 60 * 1000;
            var firstDate = new Date(Ext.util.Format.date(Ext.getCmp("d_doc_dateID").getValue(), "Y/m/d"));
            var secondDate = new Date(Ext.util.Format.date(Ext.getCmp("d_period_dateID").getValue(), "Y/m/d"));
            var days = Math.round(Math.abs((firstDate - secondDate) / oneDay));
            if (firstDate.getTime() > secondDate.getTime()) {
                Text_alert = "<font color='red'>* กรุณากรอกวันที่ให้มากกว่าวันที่ออกเอกสาร</font>";
            }
        }

        if (Text_alert == "") {
            Ext.getCmp("i_dayID").setValue(days);
            Ext.getCmp("txt_d_period_dateID").setValue("<font color='green'>จำนวน " + days + " วัน</font>");

            var date = new Date(Ext.util.Format.date(Ext.getCmp("d_period_dateID").getValue(), "Y/m/d"));
            var FullDay = date.toLocaleDateString("th-TH", {
                year: "numeric",
                month: "short",
                day: "numeric",
                weekday: "long",
            });
            Ext.getCmp("txt_i_dayID").setValue("<font color='green'>" + FullDay + "</font>");
            if (Ext.getCmp("i_alertID").getValue() != "") {
                i_alertID_Change();
            }
        } else {
            Ext.getCmp("txt_d_period_dateID").setValue(Text_alert);
            Ext.getCmp("d_period_dateID").setValue("");
            Ext.getCmp("txt_i_dayID").setValue(null);
            Ext.getCmp("i_dayID").setValue(null);
            Ext.getCmp("i_alertID").setValue(null);
            Ext.getCmp("txt_i_alertID").setValue(null);
        }
    } else {
        Ext.getCmp("txt_d_period_dateID").setValue(null);
        Ext.getCmp("d_period_dateID").setValue("");
        Ext.getCmp("txt_i_dayID").setValue(null);
        Ext.getCmp("i_dayID").setValue(null);
        Ext.getCmp("i_alertID").setValue(null);
        Ext.getCmp("txt_i_alertID").setValue(null);
    }
}

function d_doc_dateID_Change() {
    if (Ext.getCmp("d_doc_dateID").getValue() == "") {
        Ext.getCmp("d_period_dateID").setValue("");
        Ext.getCmp("txt_d_period_dateID").setValue("");
        Ext.getCmp("i_alertID").setValue("");
        Ext.getCmp("txt_i_alertID").setValue("");
        Ext.getCmp("i_dayID").setValue("");
        Ext.getCmp("txt_i_dayID").setValue("");
    } else {
        if (Ext.getCmp("d_period_dateID").getValue() != "") {
            if (Ext.getCmp("i_day_useID").getValue().inputValue == 1) {
                d_period_dateID_change();
            } else {
                i_dayID_Change();
            }
        }
    }
}

Ext.AppUx = function (app, menu) {
    //...
    Ext.status = Ext.apply({
        name: menu,
        process: function (menuCode, record) {
            Ext.Ajax.request({
                url: "tor/api/mnTorController.php",
                params: {
                    mode: "UPSTATUS_CONTRACT",
                    menuCode: menuCode,
                    // tor_status_id: record.get("tor_status_id"),
                    id: record.get("sp_tor_contract_id"),
                },
                method: "POST", //GET
                success: function (result, request) {
                    var jsonData = Ext.util.JSON.decode(result.responseText); //decode json
                    if (jsonData.success) {
                        Ext.MessageBox.alert("Success", jsonData.msg, function () {
                            Ext.getCmp("tabpanel1").getStore().reload();
                        });
                    } else {
                        Ext.MessageBox.alert("Failed", jsonData.msg); // alert massage error
                    }
                },
                failure: function (result, request) {
                    Ext.MessageBox.alert("Failed", result.responseText); // connect error
                },
            });
        },
    });
    Ext.chkBg = false;
    Ext.chkBg.status = false;
    Ext.chkBgfn = function (st, f, f_bg, cancle) {
        Ext.chkBg = Ext.apply({status: st, f_amt: f, f_bg: f_bg});
        var cl = cancle || null;
        if (cl) {
            Ext.getCmp("disBgID").setValue(cl === true ? "เบิกได้ไม่ผ่าน" : "กรุณาตรวจสอบเงินตามงวด");
            Ext.getCmp("buSaveSubID").setText(cl === true ? "บันทึกรายการไม่ผ่าน" : "ตรวจสอบเงิน");
        } else {
            Ext.getCmp("disBgID").setValue(Ext.chkBg.status === true ? "เบิกได้" : "กรุณาตรวจสอบเงินตามงวด");
            Ext.getCmp("buSaveSubID").setText(Ext.chkBg.status === true ? "บันทึกรายการ" : "ตรวจสอบเงิน");
        }
    };
    Ext.user_right_add = user_right_add;
    Ext.user_right_edit = user_right_edit;
    Ext.user_right_delete = user_right_delete;
    Ext.title = "รายการขยายสัญญา";
    Ext.HDR_ID = null;
    // storeYear
    Ext.selectRow = [];
    Ext.menuEditGrid = true;
    Ext.menuRightEditgrid = true;
    let years = [];
    let currentTime = new Date();
    let now = currentTime.getFullYear() + 1;
    let id = currentTime.getFullYear() - 3;
    while (id <= now) {
        let c_name = id + 543;
        years.push({
            id,
            c_name,
        });
        id++;
    }
    Ext.bgYear = now - 1;
    // copy text in cell on select row no
    function CopyToClipboard(rec, arrDataCopy) {
        var input = rec;
        var textToClipboard = "";
        //text on
        var success = true;
        for (var i = 0; i < arrDataCopy.length; i++) {
            textToClipboard += ", " + input.get(arrDataCopy[i]);
        }

        if (window.clipboardData) {
            // Internet Explorer
            window.clipboardData.setData("Text", textToClipboard);
        } else {
            var forExecElement = CreateElementForExecCommand(textToClipboard);
            SelectContent(forExecElement);
            var supported = true;
            // UniversalXPConnect privilege is required for clipboard access in Firefox
            try {
                if (window.netscape && netscape.security) {
                    netscape.security.PrivilegeManager.enablePrivilege("UniversalXPConnect");
                }
                success = document.execCommand("copy", false, null);
            } catch (e) {
                success = false;
            }
            document.body.removeChild(forExecElement);
        }

        if (success) {
            console.log("The text is on the clipboard, try to paste it!");
        } else {
            console.log("Your browser doesn't allow clipboard access!");
        }
    }
    function CreateElementForExecCommand(textToClipboard, arrDataCopy) {
        var forExecElement = document.createElement("div");
        forExecElement.style.position = "absolute";
        forExecElement.style.left = "-10000px";
        forExecElement.style.top = "-10000px";
        forExecElement.textContent = textToClipboard;
        document.body.appendChild(forExecElement);
        forExecElement.contentEditable = true;
        return forExecElement;
    }
    function SelectContent(element) {
        // first create a range
        var rangeToSelect = document.createRange();
        rangeToSelect.selectNodeContents(element);
        // select the contents
        var selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(rangeToSelect);
    }

    function controller(rec, evt) {

        //Add these values dynamically so they aren't hard-coded in the html

        if (Ext.isEmpty(rec)) {
            Ext.Msg.alert("แจ้งเตือน", "กรุณา click เลือกข้อมูลที่จะแก้ไขใน data grid", function (bu, action) {
                return false;
            });
        } else if (Ext.isPerioid == 0 && Ext.selectRow.get("i_type_contract") != 3 ) { 
                    Ext.Msg.alert("แจ้งเตือน", "งวดยังไม่ได้ระบุงวดสุดท้าย", function (bu, action) {
                        return false;
                    });
        } else if ( Ext.selectRow.get("c_bg_reserve_money1_id") == 0) {
            Ext.Msg.alert("แจ้งเตือน", "ยังไม่ได้ทำการจองเงิน", function (bu, action) {
                return false;
            });
        } else {
            if (rec.data.i_contract_status == 1) {
                Ext.Msg.show({
                    title: "แจ้งเตือน!",
                    msg: "ลงนามในสัญญาหรือข้อตกลงเป็นหนังสือโดยสมบูรณ์  " + rec.data.c_code,
                    width: 400,
                    icon: Ext.MessageBox.info,
                    // buttons: Ext.MessageBox.YESNOCANCEL,
                    buttons: Ext.MessageBox.YESNO,
                    fn: function (btn, text) {
                        if (btn === "yes")
                            Ext.status.process("ST0009", rec);
                        else
                            null;
                    },
                    //icon: Ext.MessageBox.ERROR
                });
 
            } else if (rec.data.i_contract_status == 2) {
                Ext.Msg.show({
                    title: "แจ้งเตือน!",
                    msg: "รายการนี้ผ่านรายการไปแล้ว",
                    width: 185,
               });
            }
        }
    }
    function cellClick(grid, rowIndex, columnIndex, e) {
        Ext.selectRow = this.selModel.selection.record;
        Ext.isPerioid = Ext.selectRow.get("i_last_period");
        Ext.TOR_ID = Ext.selectRow.data.sp_tor_id;
        Ext.SP_TOR_CONTRACT_ID = Ext.selectRow.data.sp_tor_contract_id;
        Ext.I_IS_PO = Ext.selectRow.data.i_is_po;
        // var record = grid.getStore().getAt(rowIndex);
        if(Ext.selectRow.get('i_type_bg')===8){ 
          
            Ext.getCmp('extConID').hide();
            Ext.getCmp('extBgID').show();
//            Ext.getCmp('extConPrID').show();
            Ext.getCmp('updateExtID').show();
            
            /*updateExtID extConPrID extBgID*/
        }else{
            Ext.getCmp('extConID').show(); 
            Ext.getCmp('extBgID').hide();
//            Ext.getCmp('extConPrID').hide();
            Ext.getCmp('updateExtID').hide();
        }

    }
    
    function gridDetail() {
        new Ext.Window({
            id: "win-frm-perid-bal-dtlID",
            title: "รายการของ",
            modal: true,
            resizable: false,
            // collapsible: true,
            // maximizable: true,
            width: 1255,
            height: 500,

            layout: "form",
            bodyStyle: "padding:3px;",
            items: [
                new Ext.grid.GridPanel({
                    id: "gridEditor",
                    region: "center",
                    layout: "fit",
                    border: true,
                    stripeRows: true,
                    loadMask: true,
                    clicksToEdit: 1,
                    height: 450,
                    store: Ext.store5,
                    // viewConfig: {
                    //   emptyText: "ไม่มีข้อมูล..",
                    //   deferEmptyText: false,
                    //   getRowClass: function (record, index, rowParams) {
                    //     if (record.data.i_type == 1) {
                    //       return "td-cost";
                    //     } else if (record.data.i_type == 2) {
                    //       return "td-total";
                    //     }
                    //     return index % 2 == 0 ? "grid-odd padd-6" : "grid-even padd-6";
                    //   },
                    // },
                    // listeners: {
                    //   beforeedit: function (editor) {
                    //     let row = editor.record.data;
                    //     if (row.i_type != 0) {
                    //       return false;
                    //     }
                    //   },
                    // },
                    tbar: [],
                    columns: [
                        new Ext.grid.RowNumberer({
                            header: "ที่",
                            width: 30,
                            renderer: function (value, metaData, record, row, col, store, gridView) {
                                metaData.attr = "style='cursor:pointer; text-align:center;';";
                                return record.get("no");
                            },
                        }),
                        {
                            header: "<div class='topAlign'><input id='checkAll' type='checkbox' onchange='checkAll(this.checked)'></div>",
                            sortable: false,
                            align: "center",
                            dataIndex: "sp_tor_dtl_id",
                            width: 60,
                            renderer: function (value, metaData, record, row, col, store, gridView) {
                                // metaData.style="background-color:#ffaaaa !important;";
                                metaData.attr = 'style="background-color:#FFE0D2 !important;"';
                                // metaData.style = "background:#FFE0D2;";
                                return "<input style='margin-top:3px; margin-bottom:2px;' type='checkbox' onchange='checkID(" + id + "," + row + ")' id='chk_" + row + "' value=" + value + ">";
                            },
                        },
                        {
                            header: "จำนวน ที่เลือก",
                            sortable: false,
                            align: "center",
                            dataIndex: "i_num_select",
                            width: 80,
                            renderer: function (value, metaData, record, row, col, store, gridView) {
                                metaData.attr = 'style="background-color:#FFE0D2 !important;"';
                                return "<input type='number' autocomplete='off' style=' width:50px; text-align:center; ' onchange='change_checkbox(" + id + "," + row + ")' id='num_" + row + "'>";
                            },
                        },
                        {
                            header: "จำนวนเงินรวม ที่เลือก",
                            sortable: false,
                            align: "right",
                            dataIndex: "iiiii_sum_select",
                            width: 120,
                            renderer: function (value, metaData, record, row, col, store, gridView) {
                                metaData.attr = 'style="background-color:#FFE0D2 !important;"';
                                return "<p style='margin-bottom:6px;' text-align:right; id ='txt_sum_" + row + "'>&nbsp;</p>";
                            },
                        },
                        {
                            header: "รายละเอียด จัดซื้อ",
                            sortable: false,
                            align: "left",
                            dataIndex: "c_name",
                            width: 400,
                        },
                        {
                            header: "จำนวน ที่เหลือ",
                            sortable: false,
                            align: "center",
                            dataIndex: "i_qty",
                            width: 100,
                        },
                        {
                            header: "จำนวน ทั้งหมด",
                            sortable: false,
                            align: "center",
                            dataIndex: "i_qty_all",
                            width: 100,
                        },
                        {
                            header: "หน่วยนับ",
                            sortable: false,
                            align: "center",
                            dataIndex: "c_unit",
                            width: 100,
                        },
                        {
                            header: "จำนวนเงิน ต่อหน่อย",
                            sortable: false,
                            align: "right",
                            dataIndex: "f_unit_price",
                            width: 100,
                        },
                        {
                            header: "จำนวนเงินรวม",
                            sortable: false,
                            align: "right",
                            dataIndex: "f_total_price",
                            width: 100,
                        },
                        {width: 20, dataIndex: ""},
                    ],
                    bbar: [
                        {
                            text: "&nbsp;" + Ext.GLOBAL_BU_SAVE_TH + "รายละเอียดฯ&nbsp;",
                            id: "saveDtl",
                            iconCls: "icon-save",
                            handler: function () {
                                saveDtl("SAVE_DTL");
                            },
                        },
                        "->",
                        {
                            xtype: "label",
                            id: "statusbar",
                            html: "<div style='padding: 3px 6px 2px;'><img src='../images/icons/accept.png'><span style='position: relative; top: -4px; left: 5px;'>Ready</span></div>",
                        },
                    ],
                }),
            ],
        }).show();
    }
    Ext.po_user = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_PoWorkingImpHdr.php",
        baseParams: {
            type: "po_user",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_name"],
    });
    // copy text in cell on select row no
    Ext.po_emp = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_PoWorkingImpHdr.php",
        baseParams: {
            type: "po_emp",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_code", "c_name"],
    });
    Ext.bgProject = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_PoWorkingImpHdr.php",
        baseParams: {
            type: "bg_project",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_name", "f_project"],
    });

    Ext.po_user_permission = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: false,
        url: "api/All_PoWorkingImpHdr.php",
        baseParams: {
            type: "po_user_permission",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_name"],
    });
    Ext.dc_cost = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_PoWorkingImpHdr.php",
        baseParams: {
            type: "dc_cost",
        },

        root: "data",
        idProperty: "id",
        fields: ["id", "c_code", "c_name"],
    });


    Ext.dc_expense_budget_type = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_PoWorkingImpHdr.php",
        baseParams: {
            type: "dc_expense_budget_type",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_name"],
    });
    Ext.dc_expense_budget_type2 = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_PoWorkingImpHdr.php",
        baseParams: {
            type: "dc_expense_budget_type",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_name"],
    });
    Ext.po_expense_group = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_PoWorkingImpHdr.php",

        baseParams: {
            type: "po_expense_group",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_name"],
    });
    Ext.po_expense = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "api/All_PoWorkingImpHdr.php",
        baseParams: {
            type: "po_expense",
        },
        root: "data",
        idProperty: "id",
        fields: ["id", "c_name"],
    });
    Ext.storeDtl = new Ext.data.JsonStore({
        autoDestroy: false,
        autoLoad: true,
        url: "tor/api/List_DeliveryStep.php",
        baseParams: {
            type: "deliveriesExt",
            keyData: Ext.keyData,
            tor_status_id: Ext.menu_id,
        },
        root: "data",
        idProperty: "id",
        totalProperty: "totalCount",
        fields: [
            {
                name: "no",
            },
            {
                name: "id", //id sp_tor_id i_period c_doc_ref f_total_amt d_period_date
            },
            {
                name: "sp_tor_id",
            },
            {
                name: "i_type_bg" , type:'int',
            },
            {
                name: "count_period",
            },
            {
                name: "i_is_notor",
            },
            {
                name: "sp_tor_contract_id",
            },
            {
                name: "dtl_po_expense_id1",
            },
            {
                name: "dtl_dc_bg_budget_type_id1",
            },
            {
                name: "dtl_i_pr_type1",
            },
            {
                name: "dtl_f_type_amt1",
            },
            {
                name: "bg_reserve_i_last1",
            },
            {
                name: "dtl_po_expense_id2",
            },
            {
                name: "dtl_dc_bg_budget_type_id2",
            },
            {
                name: "dtl_i_pr_type2",
            },
            {
                name: "dtl_f_type_amt2",
            },
            {
                name: "bg_reserve_i_last2",
            },
            {
                name: "i_yyyy", //แหล่งเงิน
            },
            {
                name: "dc_expense_id", //แหล่งเงิน
            },
            {
                name: "i_last_period", //แหล่งเงิน
            },
            {
                name: "c_expense_budget_type_name", //แหล่งเงิน
            },
            {
                name: "c_expense_name", //c_expense_name c_expense_budget_type_name
            },
            {
                name: "dtl_dc_expense_budget_type_id",
            },
            {
                name: "dtl_i_pr_type",
            },
            {
                name: "c_dc_expense_budget_type_id",
            },
            {
                name: "c_f_type_amt",
            },
            {
                name: "c_i_pr_type2",
            },
            {
                name: "f_dtl1_amt",
            },
            {
                name: "f_dtl2_amt",
            },
            {
                name: "c_bg_reserve_money1_id",
            },
            {
                name: "c_dc_expense_budget_type2_id",
            },
            {
                name: "c_f_type2_amt",
            },
            {
                name: "c_i_pr_type2",
            },
            {
                name: "c_bg_reserve_money2_id",
            },
            {
                name: "dc_expense_budget_type_id",
            },
            {
                name: "f_type_amt",
            },
            {
                name: "bg_reserve_money1_id",
            },
            {
                name: "dc_expense_budget_type2_id",
            },
            {
                name: "f_type2_amt",
            },
            {
                name: "bg_reserve_money2_id",
            },
            {
                name: "dc_expense_budget_type3_id",
            },
            {
                name: "f_type3_amt",
            },
            {
                name: "bg_reserve_money3_id",
            },
            {
                name: "dc_expense_budget_type4_id",
            },
            {
                name: "f_type4_amt",
            },
            {
                name: "bg_reserve_money4_id",
            },
            {
                name: "dc_expense_budget_type5_id",
            },
            {
                name: "f_type5_amt",
            },
            {
                name: "bg_reserve_money5_id",
            },
            {
                name: "i_pr_type1",
            },
            {
                name: "i_pr_type2",
            },
            {
                name: "i_pr_type3",
            },
            {
                name: "i_pr_type4",
            },
            {
                name: "i_pr_type5",
            },
            {
                name: "po_expense_id",
            },
            {
                name: "po_expense_main_id",
            },
            {
                name: "d_due_date", type: 'datetime' //d_due_date f_total_amt
            },
            {
                name: "i_is_po", //d_due_date f_total_amt
            },
            {
                name: "c_doc_ref",
            },
            {
                name: "dc_creditor_idTxt",
            },
            {
                name: "f_total_amt",
            },
            {
                name: "d_period_date",
            },
            {
                name: "c_code",
            },
            {
                name: "bg_budget_item_project_id",
            },
            {
                name: "c_budget_dtl_project",
            },
            {
                name: "c_name",
            },
            {
                name: "c_tax_number_imp"
            },
            {
                name: "c_tor_type",
            },
            {
                name: "tor_type_id",
            },
            {
                name: "c_purchase",
            },
            {
                name: "i_purchase",
            },
            {
                name: "i_type_contract",
            },
            {
                name: "i_parent",
            },
            {
                name: "i_is_parent",
            },
            {
                name: "dc_cost_id",
            },
            {
                name: "dc_cost_idTxt",
            },
            {
                name: "c_discription",
            },
            {
                name: "i_delivery",
            },
            {
                name: "i_type_fine",
            },
            {
                name: "f_fine",
            },
            {
                name: "i_year",
            },
            {
                name: "c_year",
            },
            {
                name: "dc_department_id",
            },
            {
                name: "c_department",
            },
            {
                name: "d_tor_date",
            },
            {
                name: "d_doc_ref",
            },
            {
                name: "dc_expense_budget_type_id",
            },
            {
                name: "dc_cost_id",
            },
            {
                name: "po_expense_id",
            },
            {
                name: "dc_user_create_id",
            },
            {
                name: "dc_user_create_cost_id",
            },
            {
                name: "d_create",
            },
            {
                name: "dc_user_update_id",
            },
            {
                name: "dc_user_update_cost_id",
            },
            {
                name: "d_update",
            },
            {
                name: "c_comment",
            },
            {
                name: "c_remake",
            },
            {
                name: "dc_creditor_id",
            },
            {
                name: "po_creditor_id",
            },
            {
                name: "po_creditor_idTxt",
            },
            {
                name: "start_date",
            },
            {
                name: "end_date",
            },
            {
                name: "c_doc_date",
            },
            {
                name: "c_due_date",
            },
            {
                name: "d_doc_date", type: 'datetime'
            },
            {
                name: "d_po_date",
            },
            {
                name: "c_po_no",
            },
            {
                name: "i_contract_status",
            },
            {name: "i_is_warranty"},
            {name: "i_is_warranty_book"},
            {name: "c_books_receipt"},
            {name: "c_receipt_no"},
            {name: "d_book_date"},
            {name: "f_warranty_amt"},
            {name: "c_remark"},
            
            {name: "c_doc_no"},
            {name: "d_doc_date1"},
            {name: "dc_bank_id"},
            {name: "dc_bank_idID_Name"},
            {name: "f_warranty_amt1"},
            {name: "d_expire_warranty"},
            {name: "c_comment1"}, 
            {name: "c_books_cashiercheque"},
            {name: "c_receipt_cashiercheque"},
            {name: "d_cashiercheque_date"},
            {name: "f_cashiercheque_warranty_amt2"},
            {name: "c_comment2"},
        ],
    });

    Ext.store_year = new Ext.data.JsonStore({
        fields: ["id", "c_name"],
        autoDestroy: false,
        autoLoad: false,
        data: years,
    });

    //Ext
    Ext.keyData = 1; //type data key in

    Ext.poFormID = "grid-form-cheque";
    Ext.getDate = Ext.apply({
        year: new Date().getFullYear(),
        month: new Date().getMonth() + 1,
        day: new Date().getDay(),
        getNowCarlen: function () {
            var day = new Date();
            var dd = day.getDate();
            var mm = day.getMonth() + 1;
            var yy = day.getFullYear() + 543;
            mm = mm < 10 ? "0" + mm : mm;
            dd = dd < 10 ? "0" + dd : dd;
            return dd + "-" + mm + "-" + yy;
        },
        defaultDate: function (typeStartDate) {
            var day = new Date();
            var dd = day.getDate();
            var mm = day.getMonth() + 1;
            var yy = day.getFullYear() + 543;
            if (typeStartDate === 1) {
                // วันที่เริ่ม -1 เดือน
                dd = "01";
                mm = "0" + mm.toString();
            } else {
                dd = "0" + dd.toString();
                mm = "0" + mm.toString();
            }
            return dd.substr(-2) + "-" + mm.substr(-2) + "-" + yy.toString();
        },
    });
    //interlizing


    var AppPoStore = function (statuss) {
        var comboCost = new Ext.form.ComboBox({
            mode: "local",
            readOnly: true,
            store: Ext.dc_cost,
            anchor: "100%",
            fieldLabel: "หน่วยงานที่รับผิดชอบ",
            valueField: "id",
            displayField: "c_name",
            hiddenName: "dc_cost_id",
            name: "c_cost_name",
            triggerAction: "all",
            forceSelection: true,
            selectOnFocus: true,
            typeAhead: false,
            emptyText: "กรุณาเลือก...",
            validator: function (val) {
                if (!Ext.isEmpty(val)) {
                    return true;
                } else {
                    return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                }
            },
            listeners: {
                afterrender: function () {
                    this.fn = function () {};
                },
                Change: function () {
                    this.fn();
                },
                beforequery: function (q) {
                    if (q.query) {
                        var length = q.query.length;
                        q.query = new RegExp(Ext.escapeRe(q.query));
                        q.query.length = length;
                    }
                },
                blur: function () {
                    this.getStore().clearFilter();
                },
            },
        });

        var statusx = statuss; 
        if (statusx == "add") {
            Ext.getCmp("tabpanel1").getSelectionModel().clearSelections();
        }
        var col1 = [
            new Ext.grid.RowNumberer({width: 35, header: " No ", dataIndex: "no"}),
            {header: "ID System", hidden: true, dataIndex: "id"},
            {header: "งวดที่", align: "center", dataIndex: "i_seq", width: 10},
            {
                header: "วันที่ส่งมอบ",
                align: "center",
                dataIndex: "d_period_date",
                width: 25,
                renderer: function (value, metaData, record, rowIndex, colIndex, store) {
                    if (value == "รวม") {
                        metaData.attr = "style='font-weight:bold;color:blue'; align='right'";
                        return Ext.floatRenderer(value);
                    } else {
                        metaData.attr = "";
                        if (record.get("i_is_dtl")) {
                            return "";
                        } else {
                            return DategetShortDateMonthName(value);
                        }
                    }
                },
            },
            {
                header: "รายละเอียด จัดซื้อ",
                dataIndex: "c_name",
                width: 35,
                renderer: function (value, metaData, record, rowIndex, colIndex, store) {
                    if (value.substring(0, 3) == "รวม") {
                        metaData.attr = "style='font-weight:bold;color:blue'; align='right'";
                    } else {
                        metaData.attr = "";
                    }
                    return value; //DategetShortDateMonthName(value);
                },
            },
            {header: "จำนวน", dataIndex: "f_quan", width: 20, align: "right"},
            {
                header: "ก่อน VAT",
                dataIndex: "f_unit_cost",
                align: "right",
                width: 25,
            },
            {
                header: "รวม VAT",
                dataIndex: "f_unit_cost_vat",
                align: "right",
                width: 25,
            },
            {
                header: "บันทึกรายละเอียดในงวดงาน",
                sortable: false,
                hideable: false,
                draggable: false,
                align: "center",
                id: "edit21",
                width: 25,
                dataIndex: "id",
                renderer: function (value, metaData, record, row, col, store, gridView) {
                    if (record.get("id") == "grandtotal" || record.get("i_is_dtl")) {
                        return "";
                    } else {
                        if (record.get("buStatus") == true) {
                            return '<img src="../images/icons/document_edit.gif"); style="cursor:pointer"/>';
                        } else {
                            return record.get("buStatus");
                        }
                    }
                },
            },
        ];
        Ext.storeUnitType = new Ext.data.JsonStore({
            autoDestroy: false,
            autoLoad: true,
            url: "api/All_PoWorkingImpHdr.php",
            baseParams: {
                type: "dc_unit_type",
            },
            root: "data",
            idProperty: "id",
            fields: ["id", "c_code", "c_name"],
        });
        //คูสัญญา
        Ext.store1 = new Ext.data.JsonStore({
            storeId: "myStore2",
            autoLoad: false,
            url: "tor/api/mnTorController.php",
            root: "data",
            baseParams: {mode: "LISTCREDITOR", i_read: user_right_read}, //Permission i_read
            idProperty: "id",
            totalProperty: "totalCount",
            fields: [
                {name: "no"},
                {name: "id", type: "int"},
                {name: "sp_tor_id", type: "int"},
                {name: "dc_creditor_id", type: "int"},
                {name: "f_total_amt", type: "string"},
                {name: "c_name", type: "string"},
                {name: "i_enable", type: "int"},
                {name: "dc_user_create_id"},
                {name: "dc_user_create_cost_id"},
                {name: "d_create"},
                {name: "dc_user_update_id"},
                {name: "dc_user_update_cost_id"},
                {name: "d_update"},
            ],
        }); //dc_creditor
        //เลขสัญญา
        Ext.store2 = new Ext.data.JsonStore({
            storeId: "myStore2",
            autoLoad: false,
            url: "tor/api/mnTorController.php",
            root: "data",
            baseParams: {mode: "LISTCREDITOR", i_read: user_right_read}, //Permission i_read
            idProperty: "id",
            totalProperty: "totalCount",
            fields: [
                {name: "no"},
                {name: "id"},
                {name: "creditor_name", type: "string"},
                {name: "c_name", type: "string"},
                {name: "d_doc_date", type: "string"},
                {name: "c_doc_ref", type: "string"},
                {name: "f_total_amt", type: "string"},
                {name: "i_enabled", type: "int"},
                {name: "dc_user_create_id"},
                {name: "dc_user_create_cost_id"},
                {name: "d_create"},
                {name: "dc_user_update_id"},
                {name: "dc_user_update_cost_id"},
                {name: "d_update"},
            ],
        });
        //งวด
        Ext.store3 = new Ext.data.JsonStore({
            storeId: "myStore3",
            autoLoad: false,
            url: "tor/api/mnTorController.php",
            root: "data",
            baseParams: {
                mode: "LISTHDRPERIOD",
                sp_tor_contract_id: Ext.SP_TOR_CONTRACT_ID,
            }, //Permission i_read
            idProperty: "id",
            totalProperty: "totalCount",
            fields: [
                {name: "no"},
                {name: "id"},
                {name: "dc_creditor_id"},
                {name: "i_yyyy"},
                {name: "dc_expense_id"},
                {name: "dc_creditor_name"},
                {name: "sp_tor_contract_id", type: "string"},
                {name: "c_contract_code", type: "string"},
                {name: "c_doc_ref_contract"},
                {name: "sp_po_id", type: "int"},
                {name: "dc_cost2_id", type: "int"},
                {name: "bg_reserve_money_id"},
                {name: "i_period", type: "int"},
                {name: "f_total_amt", type: "string"},
                {name: "d_doc_date"},
                {name: "d_period_date"},
                {name: "i_day"},
                {name: "i_alert"},
                {name: "dtl_period_count"},
                {name: "i_is_last"},
                {name: "i_pr_type1"},
                {name: "dc_expense_budget_type_id"},
                {name: "bg_reserve_money_id"},
                {name: "c_discription"},
            ],
        });
        //ของ
//ContractF
        function updateCloseBg(contract_id, ii) {


            Ext.Ajax.request({
                url: "tor/api/mnTorController.php",
                params: {
                    mode: "UPDATE_CONTRACT_CLOSE_BG", //UPDATE_TOR_DTL_BG
                    sp_tor_contract_id: contract_id, //sp_dtl_id 
                    ii: ii
                },
                method: "POST", //POST
                success: function (result, request) {
                    Ext.storeDtl.reload();
                    Ext.getCmp('winDcExpTypeDddID').destroy();
                    Ext.getCmp(Ext.poFormID).destroy();
                },
                failure: function (result, request) {
                    Ext.MessageBox.alert("Failed", result.responseText); // connect error
                },
            });


        }

        function updateBookingContract(id, bg_reserve_money_id, ii) {
//                            alert(id+' > '+bg_reserve_money_id+' > '+ii);
//                            return false;
            if (ii == 1) {
                Ext.Ajax.request({
                    url: "tor/api/mnTorController.php",
                    params: {
                        mode: "UPDATE_CONTRACT_BG", //UPDATE_TOR_DTL_BG
                        sp_tor_contract_id: id, //sp_dtl_id
                        bg_reserve_money1_id: bg_reserve_money_id,
                        i_pr_type1: Ext.getCmp('i_pr_type1ID').getValue().inputValue,
                        f_type_amt: Ext.getCmp('f_type_amtID').getValue(),
                        ii: ii
                    },
                    method: "POST", //POST
                    success: function (result, request) {
                        Ext.storeDtl.reload();
                        Ext.getCmp('winDcExpTypeDddID').destroy();
                        Ext.getCmp(Ext.poFormID).destroy();
                    },
                    failure: function (result, request) {
                        Ext.MessageBox.alert("Failed", result.responseText); // connect error
                    },
                });

            } else {

                Ext.Ajax.request({
                    url: "tor/api/mnTorController.php",
                    params: {
                        mode: "UPDATE_CONTRACT2_BG", //UPDATE_TOR_DTL_BG
                        sp_tor_contract_id: id, //sp_dtl_id
                        bg_reserve_money2_id: bg_reserve_money_id,
                        i_pr_type2: Ext.getCmp('i_pr_type2ID').getValue().inputValue,
                        f_type2_amt: Ext.getCmp('f_type2_amtID').getValue(),
                        ii: ii
                    },
                    method: "POST", //POST
                    success: function (result, request) {
                        Ext.storeDtl.reload();
                        Ext.getCmp('winDcExpTypeDddID').destroy();
                        Ext.getCmp(Ext.poFormID).destroy();

                    },
                    failure: function (result, request) {
                        Ext.MessageBox.alert("Failed", result.responseText); // connect error
                    },
                });

            }
            Ext.getCmp('button' + ii).disable();

        }
        //BG
        function genBookBg(v, i) {
            var ii = i;
            //  var ip = 'localhost';  // 192
           var ip = Ext.session.ip_booking;// 192
            var dc_budget_type_id = 0;
            var i_pr_type1 = 0;

            i_pr_type1 = Ext.selectRow.get('i_pr_type1');
            dc_budget_type_id = Ext.selectRow.get('dc_expense_budget_type_id');

            var link = 'http://' + ip + '/api-nmu/?/bg/mn_BgReserveMoney/mode/POST'
                    + '/i_sys/1'
                    + '/pr_id/' + Ext.selectRow.get('sp_tor_id')
                    + '/po_id/' + Ext.selectRow.get('sp_tor_contract_id')
                    + '/chk_id/0'
                    + '/i_year/' + Ext.selectRow.get('i_yyyy')
                    + '/i_pr_type/' + i_pr_type1  //  plan or period
                    + '/i_reserve/2' // step 1 PR step 2 po step3 checking
                    + '/dc_cost_id/' + Ext.selectRow.get('dc_cost_id')
                    + '/dc_budget_type_id/' + dc_budget_type_id
                    + '/bg_expense_id/' + Ext.selectRow.get('po_expense_id')
                    + '/i_last/' + ((Ext.selectRow.get('i_type_contract') == 3) ? 0 : 1)
                    + '/f_amt/' + v;

//     alert(Ext.selectRow.get('i_type_contract'));
//     alert(ii);
//     return false;

            Ext.Ajax.request({
                url: link,
                method: "GET", //POST
                disableCaching: false,
                success: function (result, request) {
                    var jsonData = Ext.util.JSON.decode(result.responseText); //decode json
//                    console.log(jsonData);
                    if (jsonData.success) {

                        Ext.MessageBox.alert("Success", "ทำการเรียบร้อยแล้ว", function () {
                            //update where id   
//                            alert(Ext.selectRow.get('sp_tor_contract_id')+' > '+jsonData.bg_reserve_money_id+' > '+ii);
//                            return false;
                            updateBookingContract(Ext.selectRow.get('sp_tor_contract_id'), jsonData.bg_reserve_money_id, ii);
                            Ext.getCmp('formDcExpTypeDddID').getEl().unmask();
                        });
                    } else {
                        Ext.MessageBox.alert("Failed", jsonData.msg); // alert massage error
                        Ext.getCmp('formDcExpTypeDddID').getEl().unmask();
                    }
                },
                failure: function (result, request) {
                    Ext.MessageBox.alert("Failed", result.responseText); // connect error
                    Ext.getCmp('formDcExpTypeDddID').getEl().unmask();
                },
            });
            return link;
        }

        function genBookBgClose(v, i) {
            var ii = i;
            //  var ip = 'localhost';  // 192
         var ip = Ext.session.ip_booking; // 192
            var dc_budget_type_id = 0;
            var bg_reserve_money_id = 0;
            var run = (i > 1) ? "2" : "";
            if (Ext.selectRow.get('i_purchase') === 1) {

                dc_budget_type_id = Ext.selectRow.get('dtl_dc_expense_budget_type_id');
                bg_reserve_money_id = Ext.selectRow.get('c_bg_reserve_money1_id');

            } else {
                var run = (i > 1) ? "2" : "";
                dc_budget_type_id = Ext.selectRow.get('dc_expense_budget_type' + run + '_id');
                bg_reserve_money_id = Ext.selectRow.get('c_bg_reserve_money1_id');
            }


            var link = 'http://' + ip + '/api-nmu/?/bg/mn_BgReserveMoney/mode/PUT'
                    + '/bg_reserve_money_id/' + bg_reserve_money_id
                    + '/i_year/' + Ext.selectRow.get('i_yyyy')
                    + '/dc_budget_type_id/' + dc_budget_type_id
                    + '/bg_expense_id/' + Ext.selectRow.get('po_expense_id')
                    + '/i_last/1'
                    + '/f_amt/' + v;
//                  alert(link);
//            return false;
            Ext.Ajax.request({
                url: link,
                method: "GET", //POST
                disableCaching: false,
                success: function (result, request) {
                    var jsonData = Ext.util.JSON.decode(result.responseText); //decode json
//                    console.log(jsonData);

                    if (jsonData.success) {

                        Ext.MessageBox.alert("Success", "ทำการเรียบร้อยแล้ว", function () {
                            updateCloseBg(Ext.selectRow.get('sp_tor_contract_id'), ii);
                            Ext.getCmp('formDcExpTypeDddID').getEl().unmask();

                        });
                    } else {
                        Ext.MessageBox.alert("Failed", jsonData.msg); // alert massage error
                        Ext.getCmp('formDcExpTypeDddID').getEl().unmask();
                    }
                },
                failure: function (result, request) {
                    Ext.MessageBox.alert("Failed", result.responseText); // connect error
                    Ext.getCmp('formDcExpTypeDddID').getEl().unmask();
                },
            });
            return link;
        }


        //----------------------------------------------------------------- -----------       
        Ext.store4 = new Ext.data.JsonStore({
            storeId: "myStore4",
            autoLoad: false,
            url: "tor/api/mnTorController.php",
            root: "data",
            baseParams: {
                mode: "LISTDTLPERIODUSED",
                sp_tor_hdr_period_id: Ext.SP_TOR_HDR_PERIOD_ID,
            }, //Permission i_read
            idProperty: "id",
            totalProperty: "totalCount",
            fields: [
                {name: "no"},
                {name: "id"},
                {name: "sp_tor_dtl_period_id"},
                {name: "sp_tor_dtl_id"},
                {name: "dc_bg_budget_type_id"},
                {name: "po_expense_id"},
                {name: "i_period", type: "int"},
                {name: "c_code", type: "string"},
                {name: "c_name", type: "string"},
                {name: "dc_unit_type_id"},
                {name: "dc_unit_name", type: "string"},
                {name: "i_qty"},
                {name: "f_net_unit_price"}, // f_net_unit_price f_net_total_price
                {name: "f_net_total_price"}, // f_net_unit_price f_net_total_price
                {name: "i_qty_amt"}, //sum
                {name: "i_hire_type"},
                {name: "i_product_type"},
                {name: "i_is_inv"},
                {name: "f_total_amt"},
                {name: "c_comment_product", type: "string"},
                {name: "c_comment_asset", type: "string"},
                {name: "i_enable", type: "int"},
                {name: "dc_user_create_id"},
                {name: "dc_user_create_cost_id"},
                {name: "d_create"},
                {name: "dc_user_update_id"},
                {name: "dc_user_update_cost_id"},
                {name: "d_update"},
            ],
        });
        Ext.store5 = new Ext.data.JsonStore({
            storeId: "myStore4",
            autoLoad: false,
            url: "tor/api/mnTorController.php",
            root: "data",
            baseParams: {
                mode: "LISTTORDTL",
                sp_tor_hdr_period_id: Ext.SP_TOR_HDR_PERIOD_ID,
                sp_tor_id: Ext.TOR_ID,
                dc_creditor_id: Ext.DC_CREDITOR_ID,
            }, //Permission i_read
            idProperty: "id",
            totalProperty: "totalCount",
            fields: [
                {name: "no"},
                {name: "sp_tor_dtl_id"},
                {name: "sp_tor_id", type: "int"},
                {name: "c_name", type: "string"},
                {name: "i_qty"},
                {name: "i_qty_all"},
                {name: "c_unit"},
                {name: "f_unit_price"}, // f_net_unit_price f_net_total_price
                {name: "f_total_price"}, // f_net_unit_price f_net_total_price
            ],
        });

        var col4 = [
            new Ext.grid.RowNumberer({width: 35, header: " No ", dataIndex: "no"}),
            {header: "ID System", hidden: true, dataIndex: "id"},
            {
                header: "รายละเอียด จัดซื้อ",
                dataIndex: "c_name",
                width: 35,
                renderer: function (value, metaData, record, rowIndex, colIndex, store) {
                    if (value.substring(0, 3) == "รวม") {
                        metaData.attr = "style='font-weight:bold;color:blue'; align='right'";
                    } else {
                        metaData.attr = "";
                    }
                    return value; //DategetShortDateMonthName(value);
                },
            },
            {
                header: "หน่วยนับ",
                align: "left",
                dataIndex: "dc_unit_name",
                width: 20,
            },
            {header: "จำนวน", dataIndex: "i_qty", width: 20, align: "right"},
            {
                header: "ราคา/หน่วย",
                dataIndex: "f_net_unit_price",
                align: "right",
                width: 25,
            },
            {
                header: "รวม",
                dataIndex: "f_net_total_price",
                align: "right",
                width: 25,
                renderer: function (value, metaData, record, rowIndex, colIndex, store) {
                    return value;
                },
            },
            {
                id: "edit_dtl_period",
                header: "แก้ไข",
                sortable: false,
                align: "center",
                width: 10,
                dataIndex: "id",
                renderer: function (value, metaData, record, row, col, store, gridView) {
                    // if (record.data.sp_tor_dtl_id < 1) {
                        return '<img src="../images/icons/table_edit.png"); style="cursor:pointer"/>';
                    // } else {
                        // return "-";
                        // return '<img src="../images/icons/cross.png"); style="cursor:pointer"/>';
                    // }
                },
            },
         /*   {
                id: "delete_dtl_period",
                header: "ลบ",
                sortable: false,
                align: "center",
                width: 8,
                dataIndex: "id",
                renderer: function (value, metaData, record, row, col, store, gridView) {
                    // if (record.data.sp_tor_dtl_id < 1 ?? 0 == 0)
                    return '<img src="../images/icons/table_delete.png"); style="cursor:pointer"/>';
                },
            },*/    //ของในงวด
            {width: 1, dataIndex: ""},
        ];

        var colPeriod = [
            new Ext.grid.RowNumberer({width: 35, header: " No ", dataIndex: "no"}),
            {header: "ID System", hidden: true, dataIndex: "id"},
            {
                header: "รายละเอียด",
                align: "left",
                dataIndex: "id",
                width: 60,
                id: "hdrPeriod",
                renderer: function (value, metaData, record, row, col, store, gridView) {
                    return "<button style='font-size:10px;'>รายละเอียดของในงวด </button>";
                },
            },
            {header: "งวดที่/สัญญา2", align: "center", width: 80, dataIndex: "i_period",
                renderer: function (value, metaData, record, row, col, store, gridView) {
                    if (Ext.selectRow.get("i_type_contract") == 3)
                        return 'สัญญา ' + record.get('c_contract_code');
                    else
                        return 'งวด ' + value;
                }
            },
            {header: "สถานะแจ้งเตือน", align: "center", width: 80, dataIndex: "i_is_last",
                renderer: function (value, metaData, record, row, col, store, gridView) {

                    if (value == 1)
                        return 'งวดสุดท้าย';
                    else
                        return '';
                }
            },
            {header: "วันที่ส่งมอบ", dataIndex: "d_period_date", align: "center"},
            {header: "จำนวนเงิน", dataIndex: "f_total_amt", align: "right"},
            {
                header: "สถานะ",
                dataIndex: "id",
                align: "center",
                renderer: function (value, metaData, record, rowIndex, colIndex, store) {
                    if (record.get("i_is_status") == 1) {
                        return '<img src="../images/icons/accept.png"); style="cursor:pointer"/>';
                    } else if (record.get("i_is_status") == 2) {
                        return '<img src="../images/icons/arrow_redo.png"); style="cursor:pointer"/>';
                    } else {
                        return '<img src="../images/icons/add.png"); style="cursor:pointer"/>';
                    }
                },
            },
            {
                header: "แก้ไข/คัดลอก",
                align: "center",
                width: 35,
                dataIndex: "i_period",
                id: "i_peridEdit",
                renderer: function (value, metaData, record, row, col, store, gridView) {
                    if (record.get("i_status") == 2) {
                        return "";
                    } else {
                        return '<img src="../images/icons/table_edit.png"); style="cursor:pointer"/>';
                    }
                },
            },
            /*{
                header: "ลบ",
                align: "center",
                hidden : true,
                width: 35,
                dataIndex: "i_period",
                id: "i_peridDel",
                renderer: function (value, metaData, record, row, col, store, gridView) {
                    if (record.get("i_status") == 2) {
                        return "";
                    } else {
                        return '<img src="../images/icons/table_delete.png"); style="cursor:pointer"/>';
                    }
                },
            },*/        // งวด
        ];

        var disp = false ? "displayfield" : "textfield";
        if (!Ext.isEmpty(Ext.getCmp("winChequeID"))) {
            Ext.getCmp("winChequeID").destroy();
        }


        Ext.poFormID = "win-frm-xxx001";


        function bgBagedType() {
            return new Ext.Window({
                id: "winDcExpTypeDddID",
                modal: true,
                width: 850,
                //                height: 430,
                title: "เปลี่ยนแปลงแหล่งเงินที่จัด ซื้อ/เช่า/จ้าง เงินในสัญญา " + (Ext.selectRow.get('f_total_amt')),
                layout: "form",
                items: new Ext.FormPanel({
                    frame: true,
                    labelWidth: 160,
                    padding: "10px 10px 10px 10px",
                    url: "tor/api/mnBgExpenseController2.php",
                    id: "formDcExpTypeDddID",
                    items: [
                        {
                            xtype: "hidden",
                            name: "tor_id",
                            id: "tor_id",
                            value: Ext.selectRow.get('sp_tor_id'),
                        },
                        {
                            xtype: "hidden",
                            name: "sp_tor_contract_id",
                            id: "sp_tor_contract_idID",
                            value: Ext.selectRow.get('sp_tor_contract_id'),
                        },
                        new Ext.form.ComboBox({
                            mode: "local",
                            store: Ext.dc_expense_budget_type,
                            fieldLabel: "แหล่งเงินที่ 1",
                            anchor: "60%",
                            submitValue: true,
                            id: "dc_expense_budget_type_id1TxtID",
                            name: "dc_bg_budget_type_id",
                            hiddenName: "dc_expense_budget_type_id",
                            valueField: "id",
                            displayField: "c_name",
                            triggerAction: "all",
                            forceSelection: true,
                            selectOnFocus: true,
                            typeAhead: false,
                            emptyText: "กรุณาเลือกแหล่งเงิน...",
                            listeners: {
                                afterrender: function () {
                                    this.fn = function () {};
                                },
                                Change: function () {
                                    this.fn();
                                },
                                beforequery: function (q) {
                                    if (q.query) {
                                        var length = q.query.length;
                                        q.query = new RegExp(Ext.escapeRe(q.query));
                                        q.query.length = length;
                                    }
                                },
                                blur: function () {
                                    this.getStore().clearFilter();
                                },
                            },
                        }),
                        {
                            xtype: "buttongroup",
                            fieldLabel: "จำนวนเงินจากแหล่งเงิน 1",
                            frame: false,
                            border: false,

                            items: [{
                                    xtype: 'displayfield', name: 'f_type_amt'
                                },
                                {
                                    xtype: "textfield",
                                    fieldLabel: "จำนวนเงินจากแหล่งเงิน",
                                    disabled: ((Ext.selectRow.get('c_bg_reserve_money1_id') > 0 && Ext.selectRow.get('c_f_type_amt').replace(/,/g, "")) > 0 ? true : false),
                                    name: "c_f_type_amt",
                                    id: "f_type_amtID",
                                    value: 20,
                                    listeners: {
                                        blur: function () {
                                            this.fn(true);
                                        },
                                        afterrender: function () {

                                            this.fn = function (t) {
                                                //                                        console.log('dddddddddd');
                                                //                                        console.log(Ext.getCmp('f_totalID').getValue());
                                                var val = 0;
                                                val = this.getValue();
                                                this.setValue(Ext.floatRenderer(parseFloat(val.replace(/,/g, "") / 1)));
                                            };
                                            this.fn();
                                        },
                                    },
                                    style: {
                                        labelAlign: "right",
                                        "font-weight": "bold",
                                        padding: "1px",
                                        margin: "1px",
                                        color: "blue",
                                        "background-color": "#fff",
                                        "text-align": "right",
                                    },
                                },
                                {
                                    xtype: "tbspacer",
                                    width: 18,
                                },
                                {
                                    xtype: "button",
                                    text: "* บันทึกรายการจอง",
                                    id: 'button1',
                                    listeners: {
                                        afterrender: function () {
                                            this.setDisabled((Ext.selectRow.get('c_bg_reserve_money1_id') > 0 && Ext.selectRow.get('c_f_type_amt').replace(/,/g, "")) > 0 ? true : false);
                                        }
                                    },
                                    handler: function () {
                                        if (Ext.isEmpty(Ext.getCmp('f_type_amtID').getValue())) {
                                            Ext.MessageBox.alert("Failed", " กรุณากรอกเงินที่ทำสัญญา แยกแหล่งเงิน ");
                                            return false;
                                        } else {
                                            Ext.getCmp('formDcExpTypeDddID').getEl().mask("Please wait...", "x-mask-loading");
//                                            alert(Ext.getCmp('f_type_amtID').getValue());
//                                            return false;
                                            genBookBg(Ext.getCmp('f_type_amtID').getValue(), 1);
                                        }
                                    }
                                },
                                {
                                    xtype: "radiogroup",
                                    columns: [98, 98],
                                    fieldLabel: "ขอดำเนินการ",
                                    id: "i_pr_type1ID",
                                    name: "i_pr_type1",
                                    items: [
                                        {
                                            // checked: true,
                                            name: "i_pr_type1",
                                            inputValue: 1,
                                            boxLabel: "จองแบบแผน",
                                        },
                                        {
                                            inputValue: 2,
                                            name: "i_pr_type1",
                                            boxLabel: "จองแบบงวด",
                                        }
                                    ], //radiogroup
                                },
                            ],
                        }, {
                            xtype: "buttongroup",
                            fieldLabel: "ปิดสัญญาจองจะซื้อจะขาย 1",
                            hidden: (Ext.selectRow.get('i_type_contract') == 3 ? false : true),
                            frame: false,
                            border: false,
                            items: [
                                {
                                    xtype: "button",
                                    text: "* แก้ไขเงินการจอง",
                                    id: 'button11',
                                    disabled: ((Ext.selectRow.get('bg_reserve_i_last1') > 0) ? true : false),
                                    handler: function () {
//                                        alert(Ext.selectRow.get('bg_reserve_i_last1'));
//                                        console.log(Ext.selectRow.get('bg_reserve_i_last1'));
//                                        return false;
                                        Ext.Ajax.request({
                                            url: "tor/api/mnValidGetBgPeriod.php",
                                            method: "POST",
                                            params: {
                                                mode: "SUM_BG_TYPE_PERIOD",
                                                dc_expense_budget_type_id: Ext.selectRow.get("dc_expense_budget_type_id"),
                                                sp_tor_contract_id: Ext.selectRow.get("sp_tor_contract_id"),
                                            },
                                            success: function (result, request) {
                                                let json = Ext.util.JSON.decode(result.responseText);
                                                Ext.getCmp('formDcExpTypeDddID').getEl().mask("Please wait...", "x-mask-loading");
                                                genBookBgClose(json.f_dtl_amt, 1);
                                            },
                                            failure: function (result, request) {
                                                Ext.MessageBox.alert("Failed", result.responseText);
                                            },
                                        });
                                    }
                                }
                                , {
                                    xtype: "tbspacer",
                                    width: 18,
                                }, {
                                    xtype: 'displayfield',
                                    value: '* กรณีใช้เงินในงวดไม่ตรงกับสัญญา',
                                    style: {
                                        width: "200px",
                                        padding: "1px",
                                        margin: "1px",
                                        color: "red",
                                        "background-color": "#fff",
                                        "text-align": "right",
                                    },
                                }
                            ],
                        },
                        new Ext.form.ComboBox({
                            mode: "local",
                            store: Ext.dc_expense_budget_type,
                            fieldLabel: "แหล่งเงินที่ 2",
                            disabled: ((Ext.selectRow.get('dc_expense_budget_type2_id') > 0) ? false : true),
                            anchor: "60%",
                            submitValue: true,
                            id: "dc_expense_budget_type2_idTxtID",
                            name: "dc_bg_budget_type2_id",
                            hiddenName: "dc_expense_budget_type2_id",
                            valueField: "id",
                            displayField: "c_name",
                            triggerAction: "all",
                            forceSelection: true,
                            selectOnFocus: true,
                            typeAhead: false,
                            emptyText: "กรุณาเลือกแหล่งเงิน...",
                            listeners: {
                                afterrender: function () {
                                    this.fn = function () {};
                                },
                                Change: function () {
                                    this.fn();
                                },
                                beforequery: function (q) {
                                    if (q.query) {
                                        var length = q.query.length;
                                        q.query = new RegExp(Ext.escapeRe(q.query));
                                        q.query.length = length;
                                    }
                                },
                                blur: function () {
                                    this.getStore().clearFilter();
                                }
                            }
                        }),
                        {
                            xtype: "buttongroup",
                            fieldLabel: "จำนวนเงินจากแหล่งเงิน 2",
                            frame: false,
                            disabled: (Ext.selectRow.get('c_bg_reserve_money2_id') > 0 ? true : false),
                            border: false,
                            items: [{
                                    xtype: 'displayfield', name: 'f_type2_amt'
                                },
                                {
                                    xtype: "textfield",
                                    fieldLabel: "จำนวนเงินจากแหล่งเงิน 2",
                                    name: "c_f_type2_amt",
                                    id: "f_type2_amtID",
                                    disabled: ((Ext.selectRow.get('c_bg_reserve_money2_id') > 0) ? true : false),
                                    listeners: {
                                        blur: function () {
                                            this.fn();
                                        },
                                        afterrender: function () {
                                            this.fn = function () {
                                                var val = 0;
                                                val = this.getValue();
                                                this.setValue(Ext.floatRenderer(parseFloat(val.replace(/,/g, "") / 1)));
                                            };
                                            this.fn();
                                        },
                                    },
                                    style: {
                                        labelAlign: "right",
                                        "font-weight": "bold",
                                        padding: "1px",
                                        margin: "1px",
                                        color: "blue",
                                        "background-color": "#fff",
                                        "text-align": "right",
                                    },
                                },
                                {
                                    xtype: "tbspacer",
                                    width: 18,
                                },
                                {//disabled: ((Ext.selectRow.get('c_bg_reserve_money2_id') > 0) ? false : true),
                                    xtype: "button",
                                    text: "* บันทึกรายการจอง",
                                    id: 'button2',
                                    disabled: (Ext.getCmp('dc_expense_budget_type2_idTxtID').getValue()/1)===0
                                     || ((Ext.selectRow.get('c_bg_reserve_money2_id') !=0)
                                    || (isNaN(Ext.selectRow.get('dc_bg_budget_type2_id'))!=true)
                            || (typeof Ext.selectRow.get('dc_bg_budget_type2_id')!=="undefined"))
                    ? true : false,
                                    handler: function () { 
//if(Ext.getCmp('dc_expense_budget_type2_idTxtID').getValue()==0){
//    alert(isNaN(Ext.selectRow.get('dc_bg_budget_type2_id')));
//    alert(Ext.selectRow.get('dc_bg_budget_type2_id'));
//    
//} 
alert(Ext.getCmp('dc_expense_budget_type2_idTxtID').getValue()); //2
alert(Ext.selectRow.get('c_bg_reserve_money2_id')); //0
alert(isNaN(Ext.selectRow.get('dc_bg_budget_type2_id'))); //true
alert(Ext.selectRow.get('dc_bg_budget_type2_id')); // undefined
return false;
                                        if (Ext.isEmpty(Ext.getCmp('f_type2_amtID').getValue())) {
                                            Ext.MessageBox.alert("Failed", " กรุณากรอกเงินที่ทำสัญญา แยกแหล่งเงิน ");
                                            return false;
                                        } else {
                                            Ext.getCmp('formDcExpTypeDddID').getEl().mask("Please wait...", "x-mask-loading");
                                            genBookBg(Ext.getCmp('f_type_amtID').getValue(), 2);
                                        }

                                    }
                                }, {
                                    xtype: "radiogroup",
                                    columns: [98, 98],
                                    fieldLabel: "ขอดำเนินการ",
                                    id: "i_pr_type2ID",
                                    disabled: (Ext.selectRow.get('c_bg_reserve_money2_id') > 0 ? true : false),
                                    name: "i_pr_type2",
                                    items: [
                                        {
                                            //  checked: true,
                                            name: "i_pr_type2",
                                            inputValue: 1,
                                            boxLabel: "จองแบบแผน",
                                        },
                                        {
                                            inputValue: 2,
                                            name: "i_pr_type2",
                                            boxLabel: "จองแบบงวด",
                                        }
                                    ], //radiogroup
                                }
                            ],
                        },
                        {
                            xtype: "buttongroup",
                            fieldLabel: "ปิดสัญญาจองจะซื้อจะขาย 2",
                            hidden: (Ext.selectRow.get('i_type_contract') == 3 ? false : true),
                            frame: false,
                            border: false,
                            disabled: ((Ext.selectRow.get('c_bg_reserve_money2_id') > 0) ? false : true),
                            items: [
                                {
                                    xtype: "button",
                                    text: "* แก้เงินจอง",
                                    id: 'button22',
                                    disabled: ((Ext.selectRow.get('bg_reserve_i_last2') > 0) ? true : false),
                                    handler: function () {

                                        Ext.Ajax.request({
                                            url: "tor/api/mnValidGetBgPeriod.php",
                                            method: "POST",
                                            params: {
                                                mode: "SUM_BG_TYPE_PERIOD",
                                                dc_expense_budget_type_id: Ext.selectRow.get("dc_expense_budget_type2_id"),
                                                sp_tor_contract_id: Ext.selectRow.get("sp_tor_contract_id"),
                                            },
                                            success: function (result, request) {

                                                let json = Ext.util.JSON.decode(result.responseText);
                                                Ext.getCmp('formDcExpTypeDddID').getEl().mask("Please wait...", "x-mask-loading");
                                                genBookBgClose(json.f_dtl_amt, 2);
                                            },
                                            failure: function (result, request) {
                                                Ext.MessageBox.alert("Failed", result.responseText);
                                            },
                                        });
                                    }
                                }
                            ],
                        },
                    ],
                    buttons: [ 
                        {
                            text: "Cancel",
                            handler: function () {
                                Ext.getCmp("winDcExpTypeDddID").destroy(); 
                                Ext.storeDtl.reload();
                            },
                        },
                    ],
                }),
            });
        }
 
        return new Ext.Window({
            collapsible: true,
            maximizable: true,
            title: "การขยายสัญญา",
            id: Ext.poFormID,
            width: Ext.getCmp("contenterCenter").getWidth() - 5,
            height: Ext.getCmp("contenterCenter").getHeight() - 5,
            layout: "fit",
            modal: true,
            plain: true,
            items: [
                {
                    xtype: "tabpanel",
                    activeTab: 0,
                    id: "winChequeID",
                    // defaults: {autoHeight: true, bodyStyle: 'padding:10px'},
                    items: [
                        //--รายละเอียด TOR
                        new Ext.FormPanel({
                            title: "รายละเอียดการลงนามในสัญญา 2",
                            id: "tap_main",
                            iconCls: "icon-start",
                            columnWidth: 1,
//                            url: "tor/api/mnTorController.php",
                            url: "tor/api/mnContractProject.php",
                            frame: true,
                            autoScroll: true,
                            labelAlign: "left",
                            bodyStyle: "padding:1px",
                            labelWidth: 200,
                            items: [
                                {
                                    layout: "column",
                                    border: false,
                                    items: [
                                        {
                                            columnWidth: 0.8,
                                            layout: "form",
                                            border: true,
                                            items: [
                                                {
                                                    xtype: "hidden",
                                                    name: "sp_tor_contract_id",
                                                    id: "sp_tor_contract_id",
                                                },
                                                {
                                                    xtype: "hidden",
                                                    name: "i_yyyy",
                                                    id: "i_yyyyID",
                                                },
                                                {
                                                    xtype: "hidden",
                                                    name: "dc_expense_budget_type_id",
                                                    id: "dc_expense_budget_type_idID",

                                                }, ////i_yyyy dc_expense_budget_type_id po_expense_id
                                                {
                                                    xtype: "hidden",
                                                    name: "po_expense_id",
                                                    id: "po_expense_idID",

                                                },
                                                {
                                                    xtype: disp,
                                                    readOnly: true,
                                                    fieldLabel: "เลขสัญญา",
                                                    id: "codeHdrID",
                                                    style: "text-align: center;font-weight:bold;background:#eee;",
                                                    name: "c_code",
                                                },
                                                {
                                                    xtype: disp,
                                                    readOnly: true,
                                                    fieldLabel: "แหล่งเงิน",
                                                    name: "c_expense_budget_type_name", width: 300, // c_expense_name c_expense_budget_type_name
                                                },
                                                {
                                                    xtype: disp,
                                                    readOnly: true,
                                                    fieldLabel: "รายจ่าย",
                                                    name: "c_expense_name", width: 300,
                                                },
                                                {
                                                    xtype: "textarea",
                                                    readOnly: true,
                                                    fieldLabel: "เรื่อง/โครงการ",
                                                    id: 'main_c_nameID',
                                                    name: "c_name",
                                                    width: 500,
                                                    height: 35,
                                                },
                                                {
                                                    xtype: "datefield",
                                                    fieldLabel: "วันที่เริ่มสัญญา",
                                                    id: "d_doc_dateMianID", //d_due_dateMianID d_doc_dateMianID
                                                    name: "d_doc_date",
                                                    width: 150,
                                                    listeners: {
                                                        change: function () {
                                                            Ext.getCmp('d_due_dateMianID').fn();
                                                        },
                                                    }
                                                },
                                                {
                                                    xtype: "datefield",
                                                    fieldLabel: "วันที่สิ้นสุดสัญญา",
                                                    id: "d_due_dateMianID",
                                                    name: "d_due_date",
                                                    width: 150,
                                                    listeners: {
                                                        change: function () {
                                                            this.fn();
                                                        },
                                                        beforrender: function () {

                                                        },
                                                        afterrender: function () {
                                                            this.fn = function () {
                                                                var oneDay = 24 * 60 * 60 * 1000;
                                                                var firstDate = new Date(Ext.util.Format.date(Ext.getCmp("d_doc_dateMianID").getValue(), "Y/m/d"));
                                                                var secondDate = new Date(Ext.util.Format.date(Ext.getCmp("d_due_dateMianID").getValue(), "Y/m/d"));
                                                                var days = Math.round(Math.abs((firstDate - secondDate) / oneDay)) ;
                                                                Ext.getCmp('i_deliveryID').setValue((parseInt(days)-1)) ;
                                                   
                                                            };
                                                        }

                                                    }
                                                },
                                                {
                                                    xtype: "datefield",
                                                    fieldLabel: "วันที่รับสนองราคา ",
                                                    id: "d_doc_resp_dateID",
                                                    name: "d_doc_resp_date",
                                                    width: 150,
                                                    listeners: {
                                                        render: function (p) {
                                                            this.hide();
                                                        },
                                                    },
                                                },
                                                {
                                                    xtype: "button",
                                                    text: "จองเงินงบประมาณ",
                                                    name: "i_ren_bgType",
                                                    hidden: true,
                                                    id: "i_ren_bgTypeID",
                                                    disabled: Ext.selectRow.get('i_is_notor') ? true : false,
                                                    fieldLabel: "บันทึกแหล่งเงิน",
                                                    listeners: {
                                                        beforerender: function () {
                                                            this.fn = function () {

//                                                                if (Ext.selectRow.get('count_period') === 0)
//                                                                    this.setDisabled(true);
//                                                                else
//                                                                    this.setDisabled(false);

                                                            };
                                                        },
                                                        afterrender: function () {
//                                                            if (Ext.selectRow.get("i_is_notor") === 1) {
                                                            if (true) {
                                                                this.hide();
                                                            } else {
                                                                this.show();
                                                            }
//                                                            Ext.getCmp('i_ren_bgTypeID').fn();
                                                        },
                                                    },
                                                    handler: function () {


                                                        Ext.storeDtl.reload({
                                                            callback: function (record, operation, success) {
                                                                if (success) {
                                                                    //Override SelectRow Record  
                                                                    record.forEach(function (v) {
                                                                        if (Ext.selectRow.get('sp_tor_contract_id') == v.get('sp_tor_contract_id')) {
                                                                            Ext.selectRow = v;
                                                                            var rec = v;
                                                                                
                                                                                if (Ext.selectRow.get('i_purchase') == 1) {
                                                                                    //แหล่งเงินที่ 1 
                                                                                    Ext.selectRow.set('f_type_amt', rec.get('dtl_f_type_amt1'));
                                                                                    Ext.selectRow.set('i_pr_type1', rec.get('dtl_i_pr_type1')/1);
                                                                                    Ext.selectRow.set('po_expense_id', parseInt(rec.get('dtl_po_expense_id1'))/1);
                                                                                    Ext.selectRow.set('dc_expense_budget_type_id', parseInt(rec.get('dtl_dc_bg_budget_type_id1'))/1);
                                                                                    //แหล่งเงินที่ 2
                                                                                    Ext.selectRow.set('f_type2_amt', rec.get('dtl_f_type_amt2'));
                                                                                    Ext.selectRow.set('i_pr_type2', rec.get('dtl_i_pr_type2')/1);
                                                                                    Ext.selectRow.set('po_expense2_id', parseInt(rec.get('dtl_po_expense_id2'))/1);
                                                                                    Ext.selectRow.set('dc_expense_budget_type2_id', parseInt(rec.get('dtl_dc_bg_budget_type_id2'))/1);

                                                                                }
                                                                                
                                                                            if (Ext.selectRow.get('count_period') === 0) {
                                                                                Ext.MessageBox.alert("Warning", " กรุณากรอกข้อมูลงวด /" + Ext.selectRow.get('count_period'));
                                                                                return false;
                                                                            } else {
                                                                             
//                                                                                  console.log(Ext.selectRow);
//                                                                                   return false;
                                                                                var win = bgBagedType();
                                                                                win.items.items[0].getForm().loadRecord(Ext.selectRow);
                                                                                win.show();
                                                                            } //else 
                                                                        }
                                                                    });

                                                                } //success
                                                            } //callback
                                                        });



                                                    }
                                                },
                                                {
                                                    xtype: "displayfield",
                                                    fieldLabel: "รหัสเอกสารอ้างอิง",
                                                    name: "d_doc_ref",
                                                },
                                                {
                                                    fieldLabel: "เหตผล",
                                                    xtype: "textarea",
                                                    width: 400,
                                                    name: "c_discription",
                                                },
                                                {
                                                    xtype: "textfield",
                                                    fieldLabel: " เลขที่เอกสารรับสนองราคา ",
                                                    id: "c_doc_resp_noID",
                                                    name: "c_doc_resp_no",
                                                    width: 150,
                                                    listeners: {
                                                        render: function (p) {
                                                            this.hide();
                                                        },
                                                    },
                                                },
                                                {
                                                    xtype: "hidden",
//                                                    fieldLabel: " เลขที่เอกสารใบสั่งซื้อ/สั่งจ้าง/สั่งเช่า",
                                                    id: "c_po_noID",
                                                    name: "c_po_no",

                                                },
                                                {
                                                    xtype: "displayfield",
                                                    fieldLabel: "คู่สัญญา/ผู้ขาย ",
                                                    name: "dc_creditor_idTxt",
                                                    cls: "my-label-style",
                                                },
                                                {
                                                    fieldLabel: "กำหนดส่งภายใน ",
                                                    xtype: "radiogroup",
                                                    columns: [50, 150],
                                                    items: [
                                                        {
                                                            xtype: "textfield",
                                                            name: "i_delivery",
                                                            id: "i_deliveryID",
                                                            value: 1,
                                                            validator: function (val) {
                                                                var regex = /^([0-9]+|[0-9]{1,3}(,[0-9]{3})*)(\.[0-9]{1,2})?$/;
                                                                var strMoney = val.replace(",", "");
                                                                if (!regex.test(val)) {
                                                                    return "กรุณากรอก จำนวนเงินเป็นจำนวนทศนิยม มูลค่ามากกว่า 0.00";
                                                                } else {
                                                                    return true;
                                                                }
                                                            },
                                                        },
                                                        {
                                                            xtype: "displayfield",
                                                            value: "วัน ",
                                                            cls: "my-label-style",
                                                        },
                                                    ],
                                                },
                                                {
                                                    xtype: "radiogroup",
                                                    columns: [250],
                                                    fieldLabel: "การคิดค่าปรับแบบ",
                                                    id: "type_fineID",
                                                    style: {
                                                        "font-weight": "bold",
                                                    },
                                                    items: [
                                                        {
                                                            name: "i_type_fine",
                                                            checked: true,
                                                            inputValue: 0,
                                                            boxLabel: "ปรับตามความสำเร็จของงานพร้อมกันทั้งหมด",
                                                        },
                                                        {
                                                            name: "i_type_fine",
                                                            inputValue: 1,
                                                            boxLabel: "ปรับแยกตามรายงวด",
                                                        },
                                                    ],
                                                },
                                                {
                                                    fieldLabel: "คิดจากวงเงินในสัญญาจำนวน ",
                                                    id: "i_is_fineID",
                                                    xtype: "radiogroup",
                                                    columns: [150, 150],
                                                    items: [
                                                        {
                                                            xtype: "textfield",
                                                            id: "i_is_fineTextID", //(i_fine_amt,i_fine_per) in i_is_fineTextID fn(cal)
                                                            name: "f_fine",
                                                            width: 430,
                                                            value: "0.00",
                                                            validator: function (val) {
                                                                var regex = /^([0-9]+|[0-9]{1,3}(,[0-9]{3})*)(\.[0-9]{1,2})?$/;
                                                                if (!regex.test(val)) {
                                                                    return "กรุณากรอก จำนวนเงินเป็นจำนวนทศนิยม มูลค่ามากกว่า 0.00";
                                                                } else {
                                                                    return true;
                                                                }
                                                            },
                                                        },
                                                        {
                                                            xtype: "displayfield",
                                                            id: "fpBt",
                                                            value: "(บาท)/วัน",
                                                            cls: "my-label-style",
                                                        },
                                                    ],
                                                },
 //>>>>>>>>>>>>>>>>>>>>>>>>
   {
                                                                    bodyStyle: "padding-left:0px;",
                                                                    items: {
                                                                        xtype: "fieldset",
                                                                        id: "fieldsetID",
                                                                        title: "ข้อมูลหลักประกันสัญญา ",
                                                                        autoHeight: true,
                                                                        // defaultType: 'radio', // each item will be a radio button
                                                                        items: [
                                                                            {
                                                                                xtype: "checkbox",
                                                                                id: "i_is_bank_warranty0ID",
                                                                                name: "i_is_bank_warranty0",
                                                                                height: 20,
                                                                                boxLabel: "ไม่มีการค้ำประกัน ",
                                                                                inputValue: "1",
                                                                                checked: true,
                                                                                listeners: {
                                                                                    check: function (checkbox, checked) {
                                                                                        if (checked) {
                                                                                            Ext.getCmp("i_warranty_typeID").hide();
                                                                                            Ext.getCmp("c_books_receiptID").hide();
                                                                                            Ext.getCmp("c_receipt_noID").hide();
                                                                                            Ext.getCmp("d_doc_dateID").hide();
                                                                                            Ext.getCmp("c_commentID").hide();
                                                                                            Ext.getCmp("i_warranty_type1ID").hide();
                                                                                            Ext.getCmp("c_doc_noID").hide();
                                                                                            Ext.getCmp("d_doc_date1ID").hide();
                                                                                            Ext.getCmp("c_comment1ID").hide();
                                                                                            Ext.getCmp("d_expire_warrantyID").hide();
                                                                                            Ext.getCmp("frmPopBankID").hide();

                                                                                            Ext.getCmp("i_is_bank_warranty1ID").setValue(null);
                                                                                            Ext.getCmp("i_is_bank_warrantyID").setValue(null);
                                                                                            Ext.getCmp("i_is_cashiercheque_warrantyID").setValue(null);
                                                                                        }
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                xtype: "checkbox",
                                                                                id: "i_is_bank_warrantyID",
                                                                                name: "i_is_bank_warranty",
                                                                                height: 20,
                                                                                boxLabel: "เงินสด ",
                                                                                inputValue: "1",
                                                                                listeners: {
                                                                                    check: function (checkbox, checked) {
                                                                                        if (checked) {
                                                                                            Ext.getCmp("i_warranty_typeID").show();
                                                                                            Ext.getCmp("c_books_receiptID").show();
                                                                                            Ext.getCmp("c_receipt_noID").show();
                                                                                            Ext.getCmp("d_book_dateID").show();
                                                                                            Ext.getCmp("c_commentID").show();
                                                                                            // Ext.getCmp("i_is_bank_warranty1ID").setValue(null);
                                                                                            Ext.getCmp("i_is_bank_warranty0ID").setValue(null);
                                                                                            /* console.log(Ext.getCmp('i_is_bank_warrantyID'));
                                                                                             console.log(Ext.getCmp('i_is_bank_warranty1ID')); */
                                                                                        } else {
                                                                                            Ext.getCmp("i_warranty_typeID").hide();
                                                                                            Ext.getCmp("c_books_receiptID").hide();
                                                                                            Ext.getCmp("c_receipt_noID").hide();
                                                                                            Ext.getCmp("d_book_dateID").hide();
                                                                                            Ext.getCmp("c_commentID").hide();
                                                                                        }
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "ใบเสร็จเล่มที่",
                                                                                id: "c_books_receiptID",
                                                                                name: "c_books_receipt",
                                                                                xtype: "textfield",
                                                                                hidden: true,
                                                                                width: 200,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "ใบเสร็จเลขที่",
                                                                                id: "c_receipt_noID",
                                                                                name: "c_receipt_no",
                                                                                xtype: "textfield",
                                                                                hidden: true,
                                                                                width: 200,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                }, //d_doc_date_M
                                                                            },
                                                                            {
                                                                                fieldLabel: "วันที่รับเงิน ",
                                                                                id: "d_book_dateID",
                                                                                name: "d_book_date",
                                                                                hidden: true,
                                                                                xtype: "datefield",
                                                                                width: 180,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                }, //d_doc_date_M
                                                                            },
                                                                            {
                                                                                fieldLabel: "วงเงินค้ำประกัน ",
                                                                                layout: "column",
                                                                                hidden: true,
                                                                                id: "i_warranty_typeID",
                                                                                items: [
                                                                                    {
                                                                                        fieldLabel: "วงเงินในสัญญา ",
                                                                                        id: "f_warranty_amtID",
                                                                                        name: "f_warranty_amt",
                                                                                        xtype: "textfield",
                                                                                        style: "color:blue; text-align: right;",
                                                                                        listeners: {
                                                                                            blur: function () {
                                                                                                this.fn();
                                                                                            },
                                                                                            afterrender: function () {
                                                                                                this.fn = function () {
                                                                                                    var val = 0;
                                                                                                    val = this.getValue();
                                                                                                    var f_total = parseFloat(val.replace(/,/g, "") / 1);
                                                                                                    this.setValue(Ext.floatRenderer(f_total));
                                                                                                };
                                                                                                this.fn();
                                                                                            },
                                                                                        },
                                                                                    },
                                                                                    // {
                                                                                    //   xtype: "numberfield",
                                                                                    //   id: "f_warranty_amtID",
                                                                                    //   width: 150,
                                                                                    //   name: "f_warranty_amt",
                                                                                    //   value: "0.00",
                                                                                    //   validator: function (val) {
                                                                                    //     var regex =
                                                                                    //       /^([0-9]+|[0-9]{1,3}(,[0-9]{3})*)(\.[0-9]{1,2})?$/;
                                                                                    //     var strMoney = val.replace(
                                                                                    //       ",",
                                                                                    //       ""
                                                                                    //     );
                                                                                    //     if (!regex.test(val)) {
                                                                                    //       return "กรุณากรอก จำนวนเงินเป็นจำนวนทศนิยม มูลค่ามากกว่า 0.00";
                                                                                    //       return true;
                                                                                    //     } else {
                                                                                    //       return true;
                                                                                    //     }
                                                                                    //   },
                                                                                    // },
                                                                                    {
                                                                                        xtype: "displayfield",
                                                                                        id: "fpBt31",
                                                                                        value: "บาท ",
                                                                                        cls: "my-label-style",
                                                                                    },
                                                                                ],
                                                                                listeners: {
                                                                                    change: function (cb, rec, ind) {
                                                                                        // this.fnValue(rec.inputValue);
                                                                                    },
                                                                                    afterrender: function (obj, eOpts) {
                                                                                        // this.hide();
                                                                                        // this.fnValue = function (id) {
                                                                                        //   if (id == "2") {
                                                                                        //     Ext.getCmp("fpPt3").hide();
                                                                                        //     Ext.getCmp("fpBt3").show();
                                                                                        //   } else {
                                                                                        //     Ext.getCmp("fpPt3").show();
                                                                                        //     Ext.getCmp("fpBt3").hide();
                                                                                        //   }
                                                                                        // };
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "หมายเหตุ",
                                                                                id: "c_commentID",
                                                                                hidden: true,
                                                                                name: "c_remark",
                                                                                xtype: "textarea",
                                                                                height: 60,
                                                                                width: 430,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                },

                                                                                /*product*/
                                                                            },
                                                                            {
                                                                                xtype: "checkbox",
                                                                                id: "i_is_cashiercheque_warrantyID",
                                                                                name: "i_is_cashiercheque_warranty",
                                                                                height: 20,
                                                                                boxLabel: "แคชเชียร์เช็ค ",
                                                                                inputValue: "1",
                                                                                listeners: {
                                                                                    check: function (checkbox, checked) {
                                                                                        
                                                                                        if (checked) {
                                                                                            
                                                                                            Ext.getCmp("i_cashiercheque_typeID").show();
                                                                                            Ext.getCmp("c_books_cashierchequeID").show();
                                                                                            Ext.getCmp("c_receipt_cashierchequeID").show();
                                                                                            Ext.getCmp("d_cashiercheque_dateID").show();
                                                                                            Ext.getCmp("c_commentID2").show(); 
                                                                                            Ext.getCmp("i_is_bank_warranty0ID").setValue(null); 
                                                                                        } else {
                                                                                            
                                                                                            Ext.getCmp("i_cashiercheque_typeID").hide();
                                                                                            Ext.getCmp("c_books_cashierchequeID").hide();
                                                                                            Ext.getCmp("c_receipt_cashierchequeID").hide();
                                                                                            Ext.getCmp("d_cashiercheque_dateID").hide();
                                                                                            Ext.getCmp("c_commentID2").hide();
                                                                                        }
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "ใบเสร็จลำดับที่",
                                                                                id: "c_books_cashierchequeID",
                                                                                name: "c_books_cashiercheque",
                                                                                xtype: "textfield",
                                                                                hidden: true,
                                                                                width: 200,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "ใบเสร็จเลขที่",
                                                                                id: "c_receipt_cashierchequeID",
                                                                                name: "c_receipt_cashiercheque",
                                                                                xtype: "textfield",
                                                                                hidden: true,
                                                                                width: 200,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                }, //d_doc_date_M
                                                                            },
                                                                            {
                                                                                fieldLabel: "วันที่รับเงิน ",
                                                                                id: "d_cashiercheque_dateID",
                                                                                name: "d_cashiercheque_date",
                                                                                hidden: true,
                                                                                xtype: "datefield",
                                                                                width: 180,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                        
                                                                                    },
                                                                                }, //d_doc_date_M
                                                                            },
                                                                            {
                                                                                fieldLabel: "วงเงินค้ำประกัน ",
                                                                                layout: "column",
                                                                                hidden: true,
                                                                                id: "i_cashiercheque_typeID",
                                                                                items: [
                                                                                    {
                                                                                        fieldLabel: "วงเงินในสัญญา ",
                                                                                        id: "f_warranty_amtID2",
                                                                                        name: "f_cashiercheque_warranty_amt2",
                                                                                        xtype: "textfield",
                                                                                        style: "color:blue; text-align: right;",
                                                                                        listeners: {
                                                                                            blur: function () {
                                                                                                this.fn();
                                                                                            },
                                                                                            afterrender: function () {
                                                                                                this.fn = function () {
                                                                                                    var val = 0;
                                                                                                    val = this.getValue();
                                                                                                    var f_total = parseFloat(val.replace(/,/g, "") / 1);
                                                                                                    this.setValue(Ext.floatRenderer(f_total));
                                                                                                };
                                                                                                this.fn();
                                                                                            },
                                                                                        },
                                                                                    }, 
                                                                                    {
                                                                                        xtype: "displayfield",
                                                                                        id: "fpBt3",
                                                                                        value: "บาท ",
                                                                                        cls: "my-label-style",
                                                                                    },
                                                                                ],
                                                                                listeners: {
                                                                                    change: function (cb, rec, ind) {
                                                                                        // this.fnValue(rec.inputValue);
                                                                                    },
                                                                                    afterrender: function (obj, eOpts) {
                                                                                        // this.hide();
                                                                                        // this.fnValue = function (id) {
                                                                                        //   if (id == "2") {
                                                                                        //     Ext.getCmp("fpPt3").hide();
                                                                                        //     Ext.getCmp("fpBt3").show();
                                                                                        //   } else {
                                                                                        //     Ext.getCmp("fpPt3").show();
                                                                                        //     Ext.getCmp("fpBt3").hide();
                                                                                        //   }
                                                                                        // };
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "หมายเหตุ",
                                                                                id: "c_commentID2",
                                                                                hidden: true,
                                                                                name: "c_comment2",
                                                                                xtype: "textarea",
                                                                                height: 60,
                                                                                width: 430,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                }, 
                                                                            },
                                                                            {
                                                                                xtype: "checkbox",
                                                                                id: "i_is_bank_warranty1ID",
                                                                                name: "i_is_bank_warranty1",
                                                                                height: 20,
                                                                                boxLabel: "หนังสือค้ำประกัน",
                                                                                inputValue: "1",
                                                                                listeners: {
                                                                                    check: function (checkbox, checked) {
                                                                                        if (checked) {
                                                                                            Ext.getCmp("i_warranty_type1ID").show();
                                                                                            Ext.getCmp("c_doc_noID").show();
                                                                                            Ext.getCmp("d_doc_date1ID").show();
                                                                                            Ext.getCmp("c_comment1ID").show();
                                                                                            Ext.getCmp("d_expire_warrantyID").show();
                                                                                            Ext.getCmp("frmPopBankID").show(); 
                                                                                            Ext.getCmp("i_is_bank_warranty0ID").setValue(null);
                                                                                        } else {
                                                                                            Ext.getCmp("i_warranty_type1ID").hide();
                                                                                            Ext.getCmp("c_doc_noID").hide();
                                                                                            Ext.getCmp("d_doc_date1ID").hide();
                                                                                            Ext.getCmp("c_comment1ID").hide();
                                                                                            Ext.getCmp("d_expire_warrantyID").hide();
                                                                                            Ext.getCmp("frmPopBankID").hide();
                                                                                        }
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "เลขที่หนังสือค้ำประกัน ",
                                                                                id: "c_doc_noID",
                                                                                name: "c_doc_no",
                                                                                xtype: "textfield",
                                                                                hidden: true,
                                                                                width: 200,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "วันที่หนังสือค้ำประกัน  ",
                                                                                id: "d_doc_date1ID",
                                                                                name: "d_doc_date1",
                                                                                xtype: "datefield",
                                                                                hidden: true,
                                                                                width: 180,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                }, //d_doc_date_M
                                                                            },
                                                                            {
                                                                                layout: "column",
                                                                                id: "frmPopBankID",
                                                                                hidden: true,
                                                                                border: false,
                                                                                items: [
                                                                                    {
                                                                                        columnWidth: 1,
                                                                                        layout: "form",
                                                                                        border: false,
                                                                                        items: [Ext.PopBank.mini],
                                                                                    },
                                                                                ],
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "วงเงินค้ำประกัน",
                                                                                layout: "column",
                                                                                hidden: true,
                                                                                id: "i_warranty_type1ID",
                                                                                items: [
                                                                                    {
                                                                                        fieldLabel: "วงเงินในสัญญา ",
                                                                                        id: "f_warranty_amt1ID",
                                                                                        name: "f_warranty_amt1",
                                                                                        xtype: "textfield",
                                                                                        style: "color:blue; text-align: right;",
                                                                                        listeners: {
                                                                                            blur: function () {
                                                                                                var f_total = parseFloat(this.getValue().replace(/,/g, "") / 1);
                                                                                                this.setValue(Ext.floatRenderer(f_total));
                                                                                            },
                                                                                        },
                                                                                    },
                                                                                    {
                                                                                        xtype: "displayfield",
                                                                                        id: "fpBt32",
                                                                                        value: "บาท ",
                                                                                        cls: "my-label-style",
                                                                                    },
                                                                                ],
                                                                                listeners: {
                                                                                    change: function (cb, rec, ind) {
                                                                                        // this.fnValue(rec.inputValue);
                                                                                    },
                                                                                    afterrender: function (obj, eOpts) {
                                                                                        // this.hide();
                                                                                        // this.fnValue = function (id) {
                                                                                        //   if (id == "2") {
                                                                                        //     Ext.getCmp("fpPt3").hide();
                                                                                        //     Ext.getCmp("fpBt3").show();
                                                                                        //   } else {
                                                                                        //     Ext.getCmp("fpPt3").show();
                                                                                        //     Ext.getCmp("fpBt3").hide();
                                                                                        //   }
                                                                                        // };
                                                                                    },
                                                                                },
                                                                            },
                                                                            {
                                                                                fieldLabel: "วันหมดอายุหนังสือค้ำประกัน  ",
                                                                                id: "d_expire_warrantyID",
                                                                                name: "d_expire_warranty",
                                                                                xtype: "datefield",
                                                                                hidden: true,
                                                                                width: 180,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                }, //d_doc_date_M
                                                                            },
                                                                            {
                                                                                fieldLabel: "หมายเหตุ",
                                                                                id: "c_comment1ID",
                                                                                name: "c_comment1",
                                                                                xtype: "textarea",
                                                                                hidden: true,
                                                                                height: 60,
                                                                                width: 430,
                                                                                listeners: {
                                                                                    render: function (p) {
                                                                                        // this.hide();
                                                                                    },
                                                                                },
                                                                            },
                                                                        ],
                                                                    },
                                                                    
                                                                },                                                                                                                                           
 //>>>>>>>>>>>>>>>>>>>>>>>>                                               
                                                
                                                {
                                                    xtype: "radiogroup",
                                                    columns: [180],
                                                    fieldLabel: "โหมดการบันทึก",
                                                    id: "modesubID",
                                                    style: {
                                                        "font-weight": "bold",
                                                    },
                                                    items: [
                                                        {
//                                                            name: "mode", 
//                                                            id: "updateID", 
//                                                            inputValue: "UPDATE_EXT_CONTRACT",
//                                                            boxLabel: "อัพเดทรายการ",
//                                                            hidden:true
//                                                        },{ 
                                                            name: "mode", 
                                                            id: "extID", 
                                                            inputValue: "NEW_EXT_CONTRACT",
                                                            boxLabel: "คัดลอกสัญญา/ขยายสัญญา", 
                                                            hidden:true
                                                        },{
                                                            name: "mode", 
                                                            id: "sentID", 
                                                            inputValue: "REQUEST_EXT_CONTRACT",
                                                            boxLabel: "ส่งคำขอฝ่ายจัดสรรเงิน",  
                                                            hidden:true
                                                        }
                                                    ],
                                                },
                                            ],
                                            buttonAlign: "center",
                                            buttons: [
                                                {
                                                    text: "บันทึกรายการ",
                                                    id: "buSaveSubID",
                                                    iconCls: "icon-save",
                                                    //disabled: true,
                                                    listeners: {
                                                        afterrender: function () {

                                                        }
                                                    },
                                                    handler: function () {
                                                        var formSubmit = function () {
                                                            form.submit({
                                                                waitMsg: "Saving Data...",
                                                                success: function (form, action) {
                                                                    Ext.Msg.alert("Success", action.result.msg, function (form, action) {
                                                                        Ext.getCmp("tabpanel1").getStore().reload();
                                                                        Ext.selectRow = null;
                                                                        Ext.getCmp(Ext.poFormID).destroy();
                                                                    });
                                                                    /**/
                                                                },
                                                                failure: function (form, action) {
                                                                    switch (action.failureType) {
                                                                        case Ext.form.Action.CLIENT_INVALID:
                                                                            Ext.Msg.alert("Failure", "Form fields may not be submitted with invalid values");
                                                                            break;
                                                                        case Ext.form.Action.CONNECT_FAILURE:
                                                                            Ext.Msg.alert("Failure", "พลข้อผิดพลาดในการเชื่อต่อเครือข่าย");
                                                                            break;
                                                                        case Ext.form.Action.SERVER_INVALID:
                                                                            Ext.Msg.alert("Failure", action.result.msg);
                                                                    }
                                                                },
                                                            });
                                                        }; //END

                                                        var form = Ext.getCmp("tap_main").getForm();
                                                        
                                                            if(Ext.getCmp('modesubID').getValue().inputValue=="NEW_EXT_CONTRACT"){
                                                                Ext.MessageBox.show({
                                                                    title: "Icon Support",
                                                                    msg: "คุณต้องการขยายสัญญา "+Ext.selectRow.get('c_code')+" รายการที่เลือกนี้ใช่ใหม ?",
                                                                    buttons: Ext.MessageBox.OKCANCEL,
                                                                    icon: Ext.MessageBox.WARNING,
                                                                    fn: function (btn) {
                                                                        if (btn === "ok") {
                                                                            formSubmit(form);
                                                                        } else {
                                                                            return;
                                                                        }
                                                                    } 
                                                                }); 
                                                            }else if(Ext.getCmp('modesubID').getValue().inputValue=='REQUEST_EXT_CONTRACT'){
                                                                Ext.MessageBox.show({
                                                                    title: "Icon Support",
                                                                    msg: "คุณต้องการส่งคำขอเงินฝ่านจัดสรรเงิน เพื่อขยายสัญญา "+Ext.selectRow.get('c_code')+" รายการที่เลือกนี้ใช่ใหม ?",
                                                                    buttons: Ext.MessageBox.OKCANCEL,
                                                                    icon: Ext.MessageBox.WARNING,
                                                                    fn: function (btn) {
                                                                        if (btn === "ok") {
                                                                            formSubmit(form);
                                                                        } else {
                                                                            return;
                                                                        }
                                                                    } 
                                                                });
                                                            }else if(Ext.getCmp('modesubID').getValue().inputValue=='UPDATE_EXT_CONTRACT'){
                                                                 formSubmit(form);
                                                            }
                                                    } 
                                                    //haddler
                                                },
                                                {
                                                    text: Ext.GLOBAL_BU_BACK_TH,
                                                    handler: function () {
                                                        Ext.getCmp(Ext.poFormID).hide();
                                                        Ext.getCmp(Ext.poFormID).destroy();
                                                    },
                                                },
                                            ],
                                        },
                                        {
                                            columnWidth: 0.4,
                                            layout: "table",
                                        },
                                    ],
                                },
                            ],
                        }),
                        //รายละเอียดงวดงาน
                        {
                            title: "ข้อมูลงวดงาน",
                            frame: true,
                            autoScroll: true,
                            id: "tabpanelMain2ID",
                            iconCls: "icon-contract",
                            layout: "form", //form
                            border: false,
                            viewConfig: {forceFit: true},
                            items: [
                                {
                                    labelStyle: "padding: 10px 10px;",
                                    fieldLabel: "เลขที่สัญญา",
                                    xtype: "displayfield",
                                    id: "DISPLAY_c_name_hdr_period",
                                    name: "c_name",
                                },
                                {
                                    labelStyle: "padding: 10px 10px;",
                                    fieldLabel: "คู่สัญญา",
                                    xtype: "displayfield",
                                    id: "DISPLAY_creditor_name_hdr_period",
                                    name: "creditor_name",
                                },
                                {
                                    labelStyle: "padding: 10px 10px;",
                                    fieldLabel: "วันที่ในสัญญา",
                                    xtype: "displayfield",
                                    id: "DISPLAY_creditor_d_doc_date_hdr_period",
                                    name: "d_doc_date",
                                },
                                {
                                    labelStyle: "padding: 10px 10px;",
                                    fieldLabel: "วงเงินในสัญญา",
                                    xtype: "displayfield",
                                    id: "DISPLAY_creditor_f_total_amt_hdr_period",
                                    name: "f_total_amt",
                                },
                                /*    {
                                 labelStyle: "padding: 10px 10px;",
                                 xtype: "button",
                                 text: "จองเงินงบประมาณ",
                                 name: "i_ren_bgType",
                                 //  hidden: true,
                                 // id: "i_ren_bgTypeID",
                                 fieldLabel: "บันทึกแหล่งเงิน",
                                 listeners: {
                                 beforerender: function () {
                                 this.fn = function () {
                                 if (Ext.selectRow.get("i_purchase")=== 1)
                                 this.hide();
                                 else
                                 this.show();
                                 }
                                 
                                 },
                                 afterrender: function () {
                                 Ext.getCmp('i_ren_bgTypeID').fn();
                                 },
                                 },
                                 handler: function () {
                                 var win = bgBagedType();
                                 win.items.items[0].getForm().loadRecord(Ext.selectRow);
                                 win.show();
                                 },
                                 },*/
                                {
                                    xtype: "hidden",
                                    name: "id",
                                },
                                {
                                    xtype: "hidden",
                                    name: "sp_tor_id",
                                },
                                {
                                    xtype: "grid",
                                    id: "gridSub3ID",
                                    border: false,
                                    stripeRows: true,
                                    loadMask: true,
                                    // autoHeight: true,
                                    height: 500,
                                    store: Ext.store3,
                                    tbar: [
                                        {
                                            xtype: "button",
                                            iconCls: "icon-add",
                                            text: "เพิ่มงวดงานในสัญญา",
                                            handler: function () {
                                                Ext.SP_TOR_HDR_PERIOD_ID = null;
                                                Ext.selectRow_PeridHdr = null;
                                                win_hdr_period("ADD");
                                            },
                                        },
                                    ],
                                    columns: colPeriod,
                                    listeners: {
                                        beforerender: function () {
                                            function controller(rec, event) {
                                                if (event == "view") {
                                                    Ext.SP_TOR_HDR_PERIOD_ID = rec.get("id");
                                                    Ext.i_period = rec.get("i_period");
                                                    Ext.store4.setBaseParam("tor_id", Ext.SP_TOR_HDR_PERIOD_ID);
                                                    Ext.store4.setBaseParam("sp_tor_hdr_period_id", rec.get("id"));
                                                    Ext.store4.setBaseParam("i_period", rec.get("i_period"));
                                                    Ext.store4.load({
                                                        callback: function (record, operation, success) {
                                                            if (success) {
                                                                Ext.i_period = rec.get("i_period");
                                                                Ext.getCmp("winChequeID").setActiveTab(2);
                                                                Ext.getCmp("tabpanelMain3ID").setTitle("วันส่งมอบ " + rec.get("d_period_date") + "  งวดที่ " + rec.get("i_period"));
                                                                //SET BBTOTAL
                                                                var i = this.data.length - 1;
                                                                if (i >= 0) {
                                                                    Ext.getCmp("bbf_total_price4ID").setValue(record[i].get("f_total_amt")); // bbf_total_price4ID bbf_qty4ID
                                                                    Ext.getCmp("bbf_qty4ID").setValue(record[i].get("i_qty_amt"));
                                                                } else {
                                                                    Ext.getCmp("bbf_total_price4ID").setValue("0"); // bbf_total_price4ID bbf_qty4ID
                                                                    Ext.getCmp("bbf_qty4ID").setValue("0.00");
                                                                }
                                                            }
                                                        },
                                                    });
                                                }
                                            }
                                            this.thisCick = function (grid, rowIndex, columnIndex, e) {
                                                var record = grid.getStore().getAt(rowIndex);
                                                if (columnIndex === grid.getColumnModel().getIndexById("hdrPeriod")) {
                                                    controller(record, "view"); //on
                                                    Ext.getCmp("DISPLAY_c_name_dtl_period").setValue(record.data.c_doc_ref_contract);
                                                    Ext.getCmp("DISPLAY_creditor_name_dtl_period").setValue(record.data.dc_creditor_name);
                                                    Ext.getCmp("DISPLAY_creditor_d_doc_date_dtl_period").setValue(record.data.d_period_date);
                                                    Ext.getCmp("DISPLAY_creditor_f_total_amt_dtl_period").setValue(record.data.f_total_amt);
                                                    Ext.getCmp("winChequeID").unhideTabStripItem(2);
                                                }
                                                var record = grid.getStore().getAt(rowIndex);
                                                if (columnIndex === grid.getColumnModel().getIndexById("i_peridEdit")) {
                                                    Ext.selectRow_PeridHdr = record;
                                                    Ext.SP_TOR_HDR_PERIOD_ID = record.data.id;
                                                    win_hdr_period("EDIT");
                                                }
                                                if (columnIndex === grid.getColumnModel().getIndexById("i_peridDel")) {
                                                    Ext.SP_TOR_HDR_PERIOD_ID = record.data.id;
                                                    delete_htl_period();
                                                }
                                            };
                                        },
                                        afterrender: function () {
                                            Ext.getCmp("gridSub3ID").on("cellclick", this.thisCick, this);
                                        },
                                    },
                                    viewConfig: {
                                        forceFit: true,
                                        emptyText: "ไม่มีข้อมูล..",
                                        deferEmptyText: false,
                                        getRowClass: function (record) {
                                            if (record.data.dtl_period_count > 0) {
                                                return "td-succeed ";
                                            }
                                        },
                                    },

                                },
                            ],
                            bbar: [
                                "->",
                                {
                                    id: "buBackSub2ID",
                                    xtype: "button",
                                    iconCls: "icon-back",
                                    text: "ย้อนกลับ",
                                    handler: function () {
                                        Ext.getCmp("winChequeID").setActiveTab(0);
                                    },
                                },
                            ],
                        },
                        {
                            title: "ข้อมูลรายละเอียดของในงวด",
                            iconCls: "icon-detail",
                            id: "tabpanelMain3ID",
                            layout: "form", //form
                            frame: true,
                            autoScroll: true,
                            border: false,
                            viewConfig: {forceFit: true},
                            labelWidth: 175,
                            items: [
                                {
                                    labelStyle: "padding: 10px 10px;",
                                    fieldLabel: "เลขที่สัญญา",
                                    xtype: "displayfield",
                                    id: "DISPLAY_c_name_dtl_period",
                                    name: "c_name",
                                },
                                {
                                    labelStyle: "padding: 10px 10px;",
                                    fieldLabel: "คู่สัญญา",
                                    xtype: "displayfield",
                                    id: "DISPLAY_creditor_name_dtl_period",
                                    name: "creditor_name",
                                },
                                {
                                    labelStyle: "padding: 10px 10px;",
                                    fieldLabel: "วันที่กำหนดส่งในงวดงาน",
                                    xtype: "displayfield",
                                    id: "DISPLAY_creditor_d_doc_date_dtl_period",
                                    name: "d_doc_date",
                                },
                                {
                                    labelStyle: "padding: 10px 10px;",
                                    fieldLabel: "วงเงินในงวด",
                                    xtype: "displayfield",
                                    id: "DISPLAY_creditor_f_total_amt_dtl_period",
                                    name: "f_total_amt",
                                },
                                {
                                    xtype: "hidden",
                                    name: "id",
                                },
                                {
                                    xtype: "hidden",
                                    name: "sp_tor_id",
                                },
                                {
                                    xtype: "grid",
                                    id: "gridSub4ID",
                                    border: false,
                                    stripeRows: true,
                                    loadMask: true,
                                    height: 500,
                                    tbar: [
                                        // {
                                        //     xtype: "button",
                                        //     iconCls: "icon-add",
                                        //     text: "เพิ่ม/แก้ไข ของในงวดงานตาม PR",
                                        //     handler: function () {
                                        //         Ext.store5.setBaseParam("sp_tor_hdr_period_id", Ext.SP_TOR_HDR_PERIOD_ID);
                                        //         Ext.store5.setBaseParam("dc_creditor_id", Ext.DC_CREDITOR_ID);
                                        //         Ext.store5.load({
                                        //             callback: function (rec, operation, success) {
                                        //                 if (success) {
                                        //                 }
                                        //             },
                                        //         });

                                        //         gridDetail();
                                        //     },
                                        // },
                                        "",
                                        {
                                            xtype: "button",
                                            iconCls: "icon-add",
                                            text: "เพิ่มของในงวดงานไม่มีใน PR",
                                            handler: function () {
                                                Ext.selectRow_PeridDtl = null;
                                                Ext.SP_TOR_DTL_PERIOD_ID = null;
                                                win_dtl_period("ADD");


                                            },
                                        },
                                    ],
                                    store: Ext.store4,
                                    columns: col4,
                                    listeners: {
                                        beforerender: function () {
                                            this.thisCick = function (grid, rowIndex, columnIndex, e) {
                                                var record = grid.getStore().getAt(rowIndex);
                                                if (columnIndex === grid.getColumnModel().getIndexById("edit_dtl_period")) {
                                                    Ext.selectRow_PeridDtl = record;
                                                    if (record.data.sp_tor_dtl_id < 1) {
                                                        Ext.SP_TOR_DTL_PERIOD_ID = record.data.sp_tor_dtl_period_id;
                                                        win_dtl_period("EDIT");
                                                    } else {
                                                        // Ext.Msg.alert("แจ้งเตือน", "ไม่สามารถแก้ไขได้<br>เนื่องจากเป็นรายการจาก Tor");
                                                    }
                                                }
                                                if (columnIndex === grid.getColumnModel().getIndexById("delete_dtl_period")) {
                                                    Ext.SP_TOR_DTL_PERIOD_ID = record.data.sp_tor_dtl_period_id;
                                                    delete_dtl_period();
                                                }
                                            };
                                        },
                                        afterrender: function () {
                                            Ext.getCmp("gridSub4ID").on("cellclick", this.thisCick, this);
                                        },
                                    },
                                    viewConfig: {forceFit: true},
                                },
                            ],
                            bbar: [
                                "->",
                                new Ext.Panel({
                                    layout: "form",
                                    width: 300,
                                    bodyStyle: "padding-right:10px",
                                    items: [
                                        {
                                            xtype: "displayfield",
                                            id: "bbf_qty4ID",
                                            fieldLabel: "จำนวน",
                                            style: "color:blue;float:right; text-align: right;",
                                        },
                                        {
                                            xtype: "displayfield",
                                            id: "bbf_total_price4ID",
                                            fieldLabel: "ราคารวม",
                                            style: "color:blue;text-align: right; font-weight:bold; ",
                                        },
                                    ],
                                    // buttons: [
                                    //   {
                                    //     id: "buSaveSub3ID",
                                    //     iconCls: "icon-save",
                                    //     text: "บันทึกงวด",
                                    //     handler: function () {
                                    //       Ext.Msg.alert("บันทึกงวด", "รายการทำการส่งงวดเพื่อรอตรวจรับ", function (form, action) {
                                    //         return Ext.getCmp("winChequeID").setActiveTab(1);
                                    //       });
                                    //     },
                                    //   },
                                    //   {
                                    //     id: "buBackSub3ID",
                                    //     iconCls: "icon-back",
                                    //     text: "ย้อนกลับ",
                                    //     handler: function () {
                                    //       Ext.getCmp("winChequeID").setActiveTab(1);
                                    //     },
                                    //   },
                                    // ],
                                }),
                            ],
                        },
                    ],
                },
            ],listeners:{
                
            }
        });
    };
    
    var MenuButton = function () {
        // show Menu Edit Grid
        var editm = Ext.menuEditGrid;
        var menu = new Ext.menu.Menu({
            id: "mainMenu",
            border: false,
            style: {
                overflow: "visible",
            },
            /*
             items: [{
             text: "ประเภทข้อมูล",
             icon: "../images/icons/application_form_magnify.png",
             menu: {
             items: [
             '<b class="menu-title">  เลือกประเภทข้อมูล </b>',
             {
             text: " เลือกประเภทข้อมูลบันทึกจากระบบเท่านั้น",
             checked: false,
             id: "keyDatat1",
             uri: 1,
             group: "theme",
             checkHandler: onLocationCheck
             },
             {
             text: " เลือกประเภทนำเข้าจากการ import Excel เท่านั้น",
             checked: false,
             uri: 0,
             id: "keyDatat2",
             group: "theme",
             checkHandler: onLocationCheck
             },
             {
             text: " เลือกประเภทข้อมูลที่ทั้งหมด",
             checked: true,
             id: "keyDatat3",
             uri: null,
             group: "theme",
             checkHandler: onLocationCheck
             }
             ]
             }
             }]*/
        });
        var tb = new Ext.Toolbar({
            text: " รายการเมนู ",
            border: false,
            icon: "../images/icons/text_list_bullets.png",
            iconCls: "menu",
            // <-- icon
            menu: menu,
            // assign menu by instance
        });
        //    รายการเมนู
        tb.add({
            text: " รายการเมนู ",
            icon: "../images/icons/text_list_bullets.png",
            iconCls: "bmenu",
            // <-- icon
            border: false,
            bodyStyle: "padding:0px 0px 0px 0px !important;",
            menu: menu,
            // assign menu by instance
        });
        menu.addSeparator();
        //  เพิ่มข้อมูล
        menu.add({text: "ค้นหาข้อมูล", icon: "../images/icons/book_magnify.png"}).on("click", click = function () {
            //             Ext.loadStore("add", false); // app,data.load
        });
        // แก้ไขข้อมูล
        menu.add({text: "จัดการข้อมูล View/Copy/Edit/Delete", icon: "../images/icons/application_edit.png"}).on("click", click = function () {
            Ext.loadStore("edit", true);
        });
      

        tb.doLayout();
        return tb;
    }; //MenuButton
    Ext.gridMainfn = function (editAbled) {
        if (!Ext.isEmpty(Ext.getCmp("tabpanel1")))
            Ext.getCmp("contenterCenter").remove(Ext.getCmp("tabpanel1"), true) || {};

        var gridMains = new gridMain();
        Ext.getCmp("contenterCenter").add(gridMains);
        Ext.getCmp("contenterCenter").setActiveTab(gridMains);
        Ext.getCmp("tabpanel1").on("beforeedit", function () {
            return editAbled;
        });
        if (editAbled)
            Ext.getCmp("buSaveGridID").show();
        else
            Ext.getCmp("buSaveGridID").hide();
        return gridMains;
    };
    /////////////////// searchGrid Extend
    Ext.extend(
            (searchGrid = function () {
                var mnController = "reg/controller/mnPoWorkingHdrBegin.php";
                //classOverride
                searchGrid.superclass.constructor.call(this, {
                    initComponent: function () {
                        searchGrid.superclass.initComponent.call(this);
                        this.fn(this);
                    },
                    listeners: {
                        afterrender: function (obj, eOpts) {},
                    },
                    fn: function () {},
                    id: "frm-grid-searchID",
                    frame: true,
                    bodyStyle: "padding:1px",
                    autoHeight: true,
                    border: false,
                    width: 600,
                    url: mnController,
                    labelWidth: 180,
                    defaults: {
                        anchor: "0",
                    },
                    items: [
                        {
                            xtype: "hidden",
                            name: "mode",
                            value: "saveDataGrid",
                        },
                        {
                            xtype: "hidden",
                            name: "gridMain",
                            id: "gridMainID",
                        },
                        menu ? MenuButton() : [],
                    ],
                    buttonAlign: "left",
                    buttons: [
                        {
                            text: "บันทึกรายการ ",
                            id: "buSaveGridID",
                            iconCls: "icon-save",
                            listeners: {
                                afterrender: function () {
                                    this.hide();
                                },
                            },
                            handler: function () {
                                var formSubmit = function () {
                                    form.submit({
                                        waitMsg: "Saving Data...",
                                        success: function (form, action) {
                                            Ext.Msg.alert("Success", action.result.msg, function (form, action) {
                                                Ext.getCmp("tabpanel1").getStore().reload();
                                                Ext.getCmp("winChequeID").hide();
                                                Ext.getCmp("winChequeID").destroy();
                                            });
                                        },
                                        failure: function (form, action) {
                                            switch (action.failureType) {
                                                case Ext.form.Action.CLIENT_INVALID:
                                                    Ext.Msg.alert("Failure", "Form fields may not be submitted with invalid values");
                                                    break;
                                                case Ext.form.Action.CONNECT_FAILURE:
                                                    Ext.Msg.alert("Failure", "พลข้อผิดพลาดในการเชื่อต่อเครือข่าย");
                                                    break;
                                                case Ext.form.Action.SERVER_INVALID:
                                                    Ext.Msg.alert("Failure", action.result.msg);
                                            }
                                        },
                                    });
                                }; //func submit
                                var saveDtl = function (mode) {
                                    let msg = "";
                                    let jsonArr = [];
                                    let sto = Ext.getCmp("tabpanel1").store.data.items;
                                    sto.forEach(function (v) {
                                        //d_audit_date d_approve_date d_doc_date d_inv_date
                                        jsonArr.push({
                                            po_working_dtl_id: v.data.id,
                                            d_audit_date: Ext.isEmpty(v.data.d_audit_date) ? null : v.data.d_audit_date.add("Y", -543).dateFormat("Y-m-d"),
                                            d_approve_date: v.data.d_approve_date.add("Y", -543).dateFormat("Y-m-d"),
                                            d_doc_date: v.data.d_doc_date.add("Y", -543).dateFormat("Y-m-d"),
                                            d_inv_date: v.data.d_inv_date.add("Y", -543).dateFormat("Y-m-d"),
                                        });
                                    });
                                    Ext.getCmp("gridMainID").setValue(JSON.stringify(jsonArr));
                                    formSubmit(form); //submit grid form
                                }; // saveDtl
                                var form = Ext.getCmp("frm-grid-searchID").getForm();
                                if (form.isValid()){
                                    Ext.MessageBox.show({
                                        title: "Icon Support",
                                        msg: "คุณต้องการที่จะบันทึกข้อมูลใน Data Grid ใช่ใหม ?",
                                        buttons: Ext.MessageBox.OKCANCEL,
                                        icon: Ext.MessageBox.WARNING,
                                        fn: function (btn) {
                                            if (btn === "ok") {
                                                //TODO @ setGridDirty to idCmp
                                                saveDtl();
                                            } else {
                                                return;
                                            }
                                        },
                                    });
                                }
                            },
                            //haddler
                        },
                        {
                            xtype: "tbfill",
                        },
                        {
                            text: "ค้นหา",
                            id: "buSearchID",
                            iconCls: "icon-magnifier",
                            handler: function () {
                                search();
                            },
                        },
                        {
                            text: "เริ่มใหม",
                            iconCls: "icon-reset",
                            handler: function () {
                                Ext.getCmp("frm-grid-searchID").getForm().reset();
                            },
                        },
                    ],
                });
            }),
            Ext.FormPanel,
            {}
    );
    function SearchFrm() {
        return new Ext.Window({
            //                     collapsible: true,
            //                     maximizable: true,
            title: "ค้นหารายการ",
            width: 700,
            id: "winSearchFrm",
            height: 150,
            layout: "fit",
            //                     modal: true,
            plain: true,
            bodyStyle: "padding:5px;",
            buttonAlign: "center",

            items: [
                {
                    layout: "column",
                    border: false,
                    defauls: {background: "#eee"},
                    items: [
                        {
                            columnWidth: 0.5,
                            layout: "form",
                            border: false,
                            items: [
                                {
                                    xtype: "textfield",
                                    //       height: 18,
                                    fieldLabel: "เลขที่สัญญา",
                                    id: "sc_codeID", // sd_tor_dateID sc_codeID sc_nameID searchEnabledID
                                    name: "c_code",
//                                    value: 'พวช.ซ.02005/2566',

                                },{
                                    xtype: "radiogroup",
                                    columns: [150, 200],
                                    fieldLabel: "ประเภทสัญญา",
                                    id: "i_contractID",
                                    name: "i_contract",
                                    items: [
                                        {
                                            checked: true,
                                            inputValue: 8,
                                            name: "i_contract",
                                            boxLabel: "สัญญาที่ขยาย",
                                        },
                                        {
                                            inputValue: 1,
                                            name: "i_contract",
                                            boxLabel: "สัญญาปกติ",
                                        },
                                    ] 
                                }
                            ],
                        },
                        {
                            columnWidth: 0.5,
                            layout: "form",
                            border: false,
                            items: [
                                {
                                    xtype: "textfield",
                                    fieldLabel: "ชื่อคู่สัญญา2",
                                    id: "sc_nameID",
                                    name: "c_name",
                                },
                            ],
                        },
                    ],
                    buttonAlign: "left",
                    buttons: [
                        {
                            text: "ค้นหา",
                            handler: function () {
                                Ext.storeDtl.setBaseParam("mode", "LIST");
                                Ext.storeDtl.setBaseParam("act", "SEARCH"); 
                                Ext.storeDtl.setBaseParam("c_code", Ext.getCmp("sc_codeID").getValue());
                                Ext.storeDtl.setBaseParam("c_name", Ext.getCmp("sc_nameID").getValue()); 
                                Ext.storeDtl.setBaseParam("i_contract", Ext.getCmp("i_contractID").getValue().inputValue); 
                                Ext.storeDtl.load();
                            }
                        },
                        {
                            text: "ปิด",
                            handler: function () {
                                Ext.getCmp("winSearchFrm").hide();
                            },
                        },
                    ],
                },
            ],
        });
    }
    /////////////////// gridMain
    Ext.extend(
            (gridMain = function () {
                var colmnn = [
                    new Ext.grid.RowNumberer({
                        header: "ที่",
                        dataIndex: "no",
                        id: "idID",
                        width: 30,
                        renderer: function (value, metaData, record, row, col, store, gridView) {
                            metaData.attr = "style='cursor:pointer; text-align:center;';";
                            return record.get("no");
                        },
                    }),
                    {
                        header: "ลำดับ",
                        sortable: false,
                        align: "left",
                        dataIndex: "id",
                        hidden: true, // icon: "../images/icons/application_view_tile.png"
                    },
                    {
                        header: "ชื่อคู่สัญญา1",
                        sortable: false,
                        align: "left",
                        dataIndex: "dc_creditor_idTxt",
                        width: 250,

                    },
                    {
                        header: "เลขประจำตัวผู้เสียภาษี(คู่สัญญา)",
                        sortable: false,
                        align: "left",
                        dataIndex: "c_tax_number_imp",
                        width: 150,

                    },
                    {
                        header: "เลขที่สัญญา",
                        sortable: false,
                        align: "left",
                        dataIndex: "c_doc_ref",
                        width: 150, renderer: function (val, metaData, record, rowIndex, colIndex, store) {

                            metaData.attr = record.get('i_is_notor') == 1 ? "style='color:blue;font-wieght:bold';" : "";
                            return record.get('c_code') + '/' + record.get('d_doc_ref');
                        },
                    },
                    {
                        header: "สถานะการจอง",
                        sortable: false,
                        align: "left",
                        dataIndex: "c_bg_reserve_money1_id",
                        width: 150, renderer: function (val, metaData, record, rowIndex, colIndex, store) {

                            return (val > 0) ? "จองแล้ว" : "-";
                        },
                    },
                    {
                        header: "สัญญาแบบ",
                        sortable: false,
                        align: "left",
                        dataIndex: "i_type_contract",
                        width: 90,
                        renderer: function (val, metaData, record, rowIndex, colIndex, store) {

                            var i = val == 3 ? "&nbsp;&nbsp;สัญญาย่อย" : "สัญญาปกติ";
                            return i;
                        },
//                    },
//                    {
//                        header: "ผ่านรายการ",
//                        sortable: false,
//                        align: "center",
//                        dataIndex: "d_period_date",
//                        id: "processDueID",
//                        width: 50,
//                        renderer: function (value, metaData, record, row, col, store, gridView) {
//                            metaData.attr = "style='cursor:pointer; text-align:center;';";
//                            //...
//                            // if (record.get('i_last_period') > 0)
//                            //     Ext.isPerioid = 1;
//                            // else
//                            //     Ext.isPerioid = 0;
//
//                            if (record.data.i_contract_status == 1) {
//                                return '<img src="../images/icons/application_view_tile.png"); style="cursor:pointer"/>';
//                            } else if (record.data.i_contract_status > 1) {
//                                return '<img src="../images/icons/application_go.png" style="cursor:pointer"/>';
//                            }
//                        },
                    },
                    {
                        header: "วันที่เริ่มสัญญา",
                        sortable: false,
                        align: "center",
                        dataIndex: "d_doc_date",
                        width: 100,
                    },
                    {
                        header: "วันที่สิ้นสุดสัญญา",
                        sortable: false,
                        align: "center",
                        dataIndex: "d_due_date",
                        width: 100,
                    },
                    {
                        header: "เรื่อง",
                        sortable: false,
//                        align: "center",
                        dataIndex: "c_name",
                        width: 150,
                    },
                    {
                        header: "วิธีดำเนินงาน",
                        sortable: false,
                        align: "center",
                        dataIndex: "c_tor_type",
                        width: 80,
                    },
                    {
                        header: "ขอดำเนินการ",
                        sortable: false,
                        align: "center",
                        dataIndex: "c_purchase",
                        width: 80,
                    },
                    {
                        header: "รหัสเอกสารอ้างอิง",
                        sortable: false,
                        align: "center",
                        dataIndex: "d_doc_ref",
                    },
                    {
                        header: "หน่วยงานเจ้าของเรื่อง",
                        align: "left",
                        dataIndex: "dc_cost_idTxt",
                        width: 120,
                    },
                    {
                        header: "ชื่อผู้สร้างรายการ",
                        sortable: false,
                        align: "center",
                        dataIndex: "dc_user_create_id",
                        hidden: true,
                    },
                    {
                        header: "หน่วยงานผู้สร้าง",
                        sortable: false,
                        align: "center",
                        dataIndex: "dc_user_create_cost_id",
                        hidden: true,
                    },
                    {
                        header: "วันที่สร้างรายการ",
                        sortable: false,
                        align: "center",
                        dataIndex: "d_create",
                        hidden: true,
                        renderer: function (val, metaData, record, rowIndex, colIndex, store) {
                            return shortThaiDate(val);
                        },
                    },
                    {
                        header: "ชื่อผู้แก้ไขรายการ",
                        sortable: false,
                        align: "center",
                        dataIndex: "dc_user_update_id",
                        width: 120,
                    },
                    {
                        header: "หน่วยงานแก้ไขรายการ",
                        sortable: false,
                        align: "center",
                        dataIndex: "dc_user_update_cost_id",
                        width: 120,
                    },
                    {
                        header: "วันที่แก้ไขรายการ",
                        sortable: false,
                        align: "center",
                        dataIndex: "d_update",
                        renderer: function (val, metaData, record, rowIndex, colIndex, store) {
                            return shortThaiDate(val);
                        },
//                    },
//                    {
//                        header: "แก้ไขสถานะสัญญา",
//                        sortable: false,
//                        align: "center",
//                        dataIndex: "id",
//                        id: "editContractID",
//                        width: 120,
//                        renderer: function (value, metaData, record, row, col, store, gridView) {
//                            metaData.attr = "style='cursor:pointer; text-align:center;';";
//                            //...
//                          
//                            return '<img src="../images/icons/page_edit.png"); style="cursor:pointer"/>';
//                           
//                        } 
                    },
                ];

                gridMain.superclass.constructor.call(this, {
                    region: "center",
                    title: "รายขยายสัญญา",
                    xtype: "grid",
                    id: "tabpanel1",
                    border: true,
                    stripeRows: true,
                    loadMask: true,
                    //------------------
                    /*tbar: [
                        {
                            xtype: "button",
                            text: " ค้นหา ",
                            width: 80,
                            iconCls: "icon-application-view-list",
                            handler: function () {
                                if (!Ext.isEmpty(Ext.getCmp("winSearchFrm")))
                                    Ext.getCmp("winSearchFrm").destroy();
                                var s1 = SearchFrm();
                                s1.show();
                            },
                        },
                    ],*/
                    tbar: MenuButton(),
                    layout: "fit",
                    clicksToEdit: 2,
                    viewConfig: {
                        emptyText: "ไม่มีข้อมูล..",
                        deferEmptyText: true,
                    },
                    listeners: {
                        dblclick: function (dataview, index, item, e) {
                            Ext.buAct = "update";
                            Ext.loadStore("edit", true); // app,data.load
                        },
                        viewready: function (g) {
                            //
                        },
                        // Allow rows to be rendered.
                        beforeedit: function (g) {
                            if (g.rowIdx == 1)
                                return false;
                        },
                        // Allow rows to be rendered. console.log(value.format('d-m-Y'));
                        afteredit: function (g) {
                            // console.log(g.record.get('d_inv_date').format('d-m-Y'));
                        },
                        beforerender: function (g) {
                            this.contextMenu = new Ext.menu.Menu({
                                items: [
                                    {
                                        text: "ค้นหาข้อมูล",
                                        icon: "../images/icons/book_magnify.png",
                                        handler: function (e) {
                                           if (!Ext.isEmpty(Ext.getCmp("winSearchFrm")))
                                                Ext.getCmp("winSearchFrm").destroy();
                                            var s1 = SearchFrm();
                                            s1.show();
                                            Ext.getCmp("sc_codeID").focus(false, 20);
                                        },
                                        scope: this,
 
                                    },
                                    {
                                        text: "แก้ไขขยายสัญญา",
                                        icon: "../images/icons/application_edit.png",
                                        id:'updateExtID',
                                        handler: function (e) {
                                            Ext.loadStore("edit", true); // app,data.load
                                        },
                                        scope: this,
                                    },
                                    {
                                        text: "ขยายสัญญา Extend The Contract",
                                        id:'extConID',
                                        icon: "../images/icons/application_form_add.png",
                                        handler: function (e) {
                                             Ext.loadStore("extend", true); // app,data.load
                                         
                                        },
                                        scope: this,
//                                    },
//                                    {
//                                        text: "แก้ไขขยายสัญญารายละเอียด PR",
//                                        id:'extConPrID',
//                                        icon: "../images/icons/application_form_add.png",
//                                        handler: function (e) {
//                                             Ext.loadStore("extConPr", true); // app,data.load 
//                                        },
//                                        scope: this,
                                    }, 
                                    {
                                        text: "ส่งคำขอฝ่ายจัดสรรเงิน ขยายสัญญา Extend The Contract",
                                        id:'extBgID',
                                        icon: "../images/icons/money_add.png",
                                        handler: function (e) {
                                             Ext.loadStore("extendBg", true); // app,data.load
                                         
                                        },
                                        scope: this,
//                                    },
//                                    {
//                                        text: "คัดลอกข้อมูลใน copy data in cell grid",
//                                        icon: "../images/icons/page_copy.png",
//                                        handler: function (e) {
//                                            var arrDataCopy = ["dc_creditor_idTxt", "c_code", "f_total_amt"];
//                                            var rowx = Ext.selectRow;
//
//                                            if (!Ext.isEmpty(rowx) && !Ext.isEmpty(arrDataCopy))
//                                                //if Ctlr+c
//                                                CopyToClipboard(rowx, arrDataCopy);
//                                        },
//                                        scope: this,
                                    },
                                ],
                            });
                        },
                        afterrender: function (g) {
                            //g.getStore().getAt(rowIndex);
                            //  console.log();

                            this.on("cellclick", cellClick, this); //cellClick
                            this.on(
                                    "contextmenu",
                                    function (e, grid, rowIndex, columnIndex) {
                                        e.stopEvent();
                                        if(!Ext.isEmpty(Ext.selectRow))
                                        this.contextMenu.showAt(e.getXY());
                                        else alert('กรุณาเลือกรายการ');
                                    },
                                    this
                                    );
 
                        },
                    },
                    store: Ext.storeDtl,
                    columns: colmnn,
                    bbar: new Ext.PagingToolbar({
                        pageSize: 20,
                        store: Ext.storeDtl,
                        displayInfo: true,
                        displayMsg: "Displaying topics {0} - {1} of {2}",
                    }),
                });
            }),
            Ext.grid.EditorGridPanel,
            {}
    );
    ///////////////// EditorGridPanel
     var MenuButton = function () {
        var menu = new Ext.menu.Menu({
            id: "mainMenu",
            border: false,
            style: {
                overflow: "visible",
            }
        });
        var tb = new Ext.Toolbar({
            text: " รายการเมนู ",
            border: false,
            icon: "../images/icons/text_list_bullets.png",
            iconCls: "menu",
            // <-- icon
            menu: menu,
            // assign menu by instance
        });
        tb.add({
            text: " รายการเมนู ",
            icon: "../images/icons/text_list_bullets.png",
            iconCls: "bmenu",
            // <-- icon
            border: false,
            bodyStyle: "padding:0px 0px 0px 0px !important;",
            menu: menu,
            // assign menu by instance
        });
        menu.addSeparator();
        menu.add({
                    text: "ค้นหาข้อมูล",
                    icon: "../images/icons/book_magnify.png",
                }).on(
                        "click",
                        (click = function () {
                            if (!Ext.isEmpty(Ext.getCmp("winSearchFrm")))
                                Ext.getCmp("winSearchFrm").destroy();
                            var s1 = SearchFrm();
                            s1.show();
                            Ext.getCmp("sc_codeID").focus(false, 20);
                        })
                        );
  
        tb.doLayout();
        return tb;
    }; //MenuButton
    const search = function () {
        var msg = "";
        if (msg == "") {
            Ext.storeDtl.setBaseParam("mode", "SEARCH");
            Ext.storeDtl.setBaseParam("filter", Ext.getCmp("filter-ID").getValue());
            Ext.storeDtl.setBaseParam("value", Ext.getCmp("val-ID").getValue());
            Ext.storeDtl.setBaseParam("userid", Ext.getCmp("userid-ID").getValue());
            Ext.getCmp("tabpanel1").getStore().load();
        } else {
            Ext.Msg.alert("แจ้งเตือน", msg);
        }
    };
    
    function loadWin(){
     var rec = Ext.selectRow; 
            Ext.selectRow = rec; 
            Ext.getCmp("winChequeID").items.items[0].getForm().loadRecord(rec); 
   
            Ext.getCmp("winChequeID").hideTabStripItem(1);
            Ext.getCmp("winChequeID").hideTabStripItem(2); 
            Ext.getCmp("DISPLAY_c_name_hdr_period").setValue(Ext.selectRow.data.c_code);
            Ext.getCmp("DISPLAY_creditor_name_hdr_period").setValue(Ext.selectRow.data.dc_creditor_idTxt);
            Ext.getCmp("DISPLAY_creditor_d_doc_date_hdr_period").setValue(Ext.selectRow.data.d_due_date);
            Ext.getCmp("DISPLAY_creditor_f_total_amt_hdr_period").setValue(Ext.selectRow.data.f_total_amt);
//After Load Trigger
            Ext.getCmp('d_due_dateMianID').fn(); 
            Ext.HDR_ID = Ext.selectRow.data.po_working_hdr_id;
            Ext.DC_CREDITOR_ID = Ext.selectRow.data.dc_creditor_id; ////i_yyyy dc_expense_budget_type_id po_expense_id 

            Ext.store3.load(); 
            Ext.getCmp("DISPLAY_c_name_hdr_period").setValue(Ext.selectRow.data.c_code);
            Ext.getCmp("DISPLAY_creditor_name_hdr_period").setValue(Ext.selectRow.data.dc_creditor_idTxt);
            Ext.getCmp("DISPLAY_creditor_d_doc_date_hdr_period").setValue(Ext.selectRow.data.d_due_date);
            Ext.getCmp("DISPLAY_creditor_f_total_amt_hdr_period").setValue(Ext.selectRow.data.f_total_amt);
 
            if (Ext.selectRow.data.i_is_po == 1) {
                Ext.Msg.alert("แจ้งเตือน", "สัญญาจะซื้อจะขาย " + Ext.selectRow.get('c_code'), function (bu, action) {
//                    Ext.getCmp("winChequeID").hideTabStripItem(1);
                    return true;
                });
            }
  
 //****************     
// alert(rec.get('d_cashiercheque_date'));
           if (Ext.selectRow.get("i_is_warranty") == 1) {
                Ext.getCmp("i_is_bank_warranty0ID").setValue(null);
                Ext.getCmp("i_is_bank_warrantyID").setValue(true);
                Ext.getCmp("i_warranty_typeID").show();
                Ext.getCmp("c_books_receiptID").show();
                Ext.getCmp("c_receipt_noID").show();
                Ext.getCmp("d_book_dateID").show();
                Ext.getCmp("c_commentID").show();
            } else {
                Ext.getCmp("i_is_bank_warranty0ID").setValue(true);
                Ext.getCmp("i_is_bank_warrantyID").setValue(null);
                Ext.getCmp("i_warranty_typeID").hide();
                Ext.getCmp("c_books_receiptID").hide();
                Ext.getCmp("c_receipt_noID").hide();
                Ext.getCmp("d_book_dateID").hide();
                Ext.getCmp("c_commentID").hide();
            }
 
            if (Ext.selectRow.get("c_books_cashiercheque") != null) {
                    Ext.getCmp("i_is_cashiercheque_warrantyID").setValue(true);
                    Ext.getCmp("i_cashiercheque_typeID").show();
                    Ext.getCmp("c_books_cashierchequeID").show();
                    Ext.getCmp("c_receipt_cashierchequeID").show();
                    Ext.getCmp("d_cashiercheque_dateID").show();
                    Ext.getCmp("c_commentID2").show(); 
                    Ext.getCmp("i_is_bank_warranty0ID").setValue(null); 
                
            } else {
                Ext.getCmp("i_is_cashiercheque_warrantyID").setValue(false);
                Ext.getCmp("i_cashiercheque_typeID").hide();
                Ext.getCmp("c_books_cashierchequeID").hide();
                Ext.getCmp("c_receipt_cashierchequeID").hide();
                Ext.getCmp("d_cashiercheque_dateID").hide();
                Ext.getCmp("c_commentID2").hide();
            }

            if (Ext.selectRow.get("i_is_warranty_book") == 1) {
                Ext.getCmp("i_is_bank_warranty1ID").setValue(true);
                Ext.getCmp("i_warranty_type1ID").show();
                Ext.getCmp("c_doc_noID").show();
                Ext.getCmp("d_doc_date1ID").show();
                Ext.getCmp("c_comment1ID").show();
                Ext.getCmp("d_expire_warrantyID").show();
                Ext.getCmp("frmPopBankID").show();
                Ext.getCmp("dc_bank_idID_Name").setValue(Ext.selectRow.get("dc_bank_idID_Name"));
                Ext.getCmp("dc_bank_idID").setValue(Ext.selectRow.get("dc_bank_id"));
            } else {
                Ext.getCmp("i_is_bank_warranty1ID").setValue(null);
                Ext.getCmp("i_warranty_type1ID").hide();
                Ext.getCmp("c_doc_noID").hide();
                Ext.getCmp("d_doc_date1ID").hide();
                Ext.getCmp("c_comment1ID").hide();
                Ext.getCmp("d_expire_warrantyID").hide();
                Ext.getCmp("frmPopBankID").hide();
            }
            
            if(Ext.selectRow.get('i_type_bg')===8){ 
                Ext.getCmp('extConID').hide(); 
//                Ext.getCmp('extConPrID').show(); 
                Ext.getCmp('sentID').show(); 
                Ext.getCmp('updateExtID').show(); 

            }else if(Ext.selectRow.get('i_type_bg')===1){
                Ext.getCmp('extConID').show();
//                Ext.getCmp('extConPrID').hide();
                Ext.getCmp('extBgID').hide();
                Ext.getCmp('updateExtID').hide();
            }else if (columnIndex === grid.getColumnModel().getIndexById("processDueID")) {
                controller(Ext.selectRow); //on
            }else{
                Ext.getCmp('extConID').hide(); 
//                Ext.getCmp('extConPrID').show(); 
                Ext.getCmp('sentID').show(); 
                Ext.getCmp('updateExtID').show(); 
            }
}
    function loadWinPr(){

    }
    Ext.loadStore = function (status, show) {
        var statusx = status;
        var winx = show;
        if (statusx == "edit" && Ext.isEmpty(Ext.selectRow)){
            Ext.Msg.alert("แจ้งเตือน", "กรุณา click เลือกข้อมูลที่จะแก้ไขใน data grid", function (form, action) {
                return false;
            });
        }else if (statusx === "extConPr") { 
     var storeDtl = new Ext.data.JsonStore({
    autoDestroy: false,
    autoLoad: false,
    url: "tor/api/List_TorStep8.php",
    baseParams: {
      type: "sp_tor_dempartment",
      keyData: Ext.keyData,
            i_alarm: Ext.menu_i_alarm,
            i_edit: true,
            id:Ext.selectRow.get('sp_tor_id'),
            i_pa: Ext.menu_i_day,
            tor_status_id: Ext.menu_id,
    },
    root: "data",
    idProperty: "id",
    totalProperty: "totalCount",
    fields: [
      {
        name: "no",
      },
      {
        name: "id",
      },
      {
        name: "i_step",
            },
            {
                name: "i_edit",
            },
      {
        name: "DateAdd1",
      },
      {
        name: "DateAdd2",
      },
      {
        name: "d_tor_date_alert",
      },
      {
        name: "d_tor_date_alert",
      },
      {
        name: "d_tor_date_pa",
      },
      {
        name: "d_tor_date_pa",
      },
      {
        name: "i_forword",
      },
      {
        name: "i_backword",
      },
      {
        name: "c_codeStatus",
      },
      {
        name: "c_code",
      },
      {
        name: "bg_budget_dtl_project_id",
      },
      {
        name: "c_budget_dtl_project",
      },
      {
        name: "c_name", //c_emp_name
      },
      {
        name: "dc_emp_id", //
      },
      {
        name: "dc_emp_name", //
      },
      {
        name: "sp_emp_id", //
      },
      {
        name: "txtsp_emp_idID", //
      },
      {
        name: "c_code_status",
      },
      {
        name: "d_tor_status_date", //
      },
      {
        name: "c_name_status", // d_tor_status_date
      },
      {
        name: "c_tor_type",
      },
      {
        name: "tor_status_id",
      },
      {
        name: "tor_type_id",
      },
      {
        name: "c_purchase",
      },
      {
        name: "i_purchase",
      },
      {
        name: "d_tor_date", //
      },
      {
        name: "i_parent", //d_tor_date
      },
      {
        name: "i_is_more",
      },
      {
        name: "i_is_rename",
      },
      {
        name: "i_is_parent",
      },
      {
        name: "f_total_amt",
      },
      {
        name: "dc_cost_id",
      },
      {
        name: "dc_cost_idTxt",
      },
      {
        name: "dc_cost2_id",
      },
      {
        name: "dc_cost2_idTxt",
      },
      {
        name: "i_year",
      },
      {
        name: "i_yyyy",
      },
      {
        name: "txtdc_department_idID", //
      },
      {
        name: "dc_department_id", //txtdc_department_idID
      },
      {
        name: "c_department",
      },
      {
        name: "d_doc_ref",
      },
      {
        name: "dc_expense_budget_type_id",
      },
      {
        name: "po_expense_id",
      },
      {
        name: "dc_user_create_id",
      },
      {
        name: "dc_user_create_cost_id",
      },
      {
        name: "d_create",
      },
      {
        name: "dc_user_update_id",
      },
      {
        name: "dc_user_update_cost_id",
      },
      {
        name: "d_update",
      },
      {
        name: "i_enabled",
      },
      {
        name: "c_comment",
      },
      {
        name: "c_comment_status",
      },
      {
        name: "c_remake",
      },
      {
        name: "po_creditor_id",
      },
      {
        name: "po_creditor_idTxt",
      },
      {
        name: "start_date",
      },
      {
        name: "end_date",
      },
      {
       name: "i_is_register",
      },
    ],
  });
        storeDtl.load({
        baseParams: {id:Ext.selectRow.get('sp_tor_id')},
        callback: function (record, operation, success) {
                        if (success) { 
                            AppPoStorePR(statusx).show();
                            Ext.getCmp("winCheque2ID").items.items[0].getForm().loadRecord(record[0]); 
                            
                             //Ext.getCmp("winCheque2ID").items.items[0].getForm().loadRecord(record); 
//                             loadWinPr();
                        }
                    } 
        });
            
            
        }else if (statusx === "extendBg") {
            AppPoStore(statusx).show();
            loadWin(); 
            Ext.getCmp("sentID").show(); 
            Ext.getCmp("modesubID").setValue("REQUEST_EXT_CONTRACT");  
        } else if (statusx === "extend") {
            AppPoStore(statusx).show();
            loadWin();
            Ext.getCmp("extID").show(); 
            Ext.getCmp("modesubID").setValue("NEW_EXT_CONTRACT"); 
  //****************    
        } else if (statusx === "edit") {
            AppPoStore(statusx).show();
            loadWin();
            Ext.getCmp("updateID").show(); 
            Ext.getCmp("modesubID").setValue("UPDATE_EXT_CONTRACT");
        } //End Edit 
    };
};

var AppPoStorePR = function (statuss) {
        Ext.tor_type_id = 1; // default start เจาะจงน้อวกว่า 5 แสน
        Ext.i_is_more = 0;
        Ext.tor_type_idTxt = Ext.apply({
          tor_type_id1: {
            0: "แบบมี หัวงาน/ฝ่ายพิจารณาผล(ไม่เกิน 5 แสนบาท)",
            1: "แบบมีคณะกรรมการพิจารณาผล(เกิน 5 แสนบาท)",
          } 
        });
            var comboCost = new Ext.form.ComboBox({
              mode: "local",
              readOnly: true,
              store: Ext.dc_cost,
              anchor: "100%",
              fieldLabel: "หน่วยงานที่รับผิดชอบ",
              valueField: "id",
              displayField: "c_name",
              hiddenName: "dc_cost_id",
              name: "c_cost_name",
              triggerAction: "all",
              forceSelection: true,
              selectOnFocus: true,
              typeAhead: false,
              emptyText: "กรุณาเลือก...",
              validator: function (val) {
                if (!Ext.isEmpty(val)) {
                  return true;
                } else {
                  return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                }
              },
              listeners: {
                afterrender: function () {
                  this.fn = function () {};
                },
                Change: function () {
                  this.fn();
                },
                beforequery: function (q) {
                  if (q.query) {
                    var length = q.query.length;
                    q.query = new RegExp(Ext.escapeRe(q.query));
                    q.query.length = length;
                  }
                },
                blur: function () {
                  this.getStore().clearFilter();
                },
              },
            }); 
            var comboCost2 = new Ext.form.ComboBox({
              mode: "local",
              store: Ext.dc_cost2,
              anchor: "100%",
              readOnly: true,
              value: Ext.costID,
              fieldLabel: "หน่วยงานเจ้าของเรื่อง",
              valueField: "id",
              displayField: "c_name",
              hiddenName: "dc_cost2_id",
              id: "dc_cost2_idID",
              name: "c_cost_name",
              triggerAction: "all",
              forceSelection: true,
              selectOnFocus: true,
              typeAhead: false,
              emptyText: "กรุณาเลือก...",
              validator: function (val) {
                  if (!Ext.isEmpty(val)) {
                      return true;
                  } else {
                      return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                  }
              },
              listeners: {
                  afterrender: function () {
                      this.fn = function () {};
                  },
                  Change: function () {
                      this.fn();
                  },
                  beforequery: function (q) {
                      if (q.query) {
                          var length = q.query.length;
                          q.query = new RegExp(Ext.escapeRe(q.query));
                          q.query.length = length;
                      }
                  },
                  blur: function () {
                      this.getStore().clearFilter();
                  },
              },
          }); 
            var comboTypeBg = new Ext.form.ComboBox({
              mode: "local",
              readOnly: true,
              store: Ext.dc_expense_budget_type,
              fieldLabel: "แหล่งเงิน",
              anchor: "100%",
              submitValue: true,
              name: "dc_expense_budget_type_idTxt",
              hiddenName: "dc_expense_budget_type_id",
              //po_expense_group_id
              valueField: "id",
              displayField: "c_name",
              triggerAction: "all",
              forceSelection: true,
              selectOnFocus: true,
              typeAhead: false,
              emptyText: "กรุณาเลือกแหล่งเงิน...",
              validator: function (val) {
                if (!Ext.isEmpty(val)) {
                  return true;
                } else {
                  return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                }
              },
              listeners: {
                afterrender: function () {
                  this.fn = function () {};
                },
                Change: function () {
                  this.fn();
                },
                beforequery: function (q) {
                  if (q.query) {
                    var length = q.query.length;
                    q.query = new RegExp(Ext.escapeRe(q.query));
                    q.query.length = length;
                  }
                },
                blur: function () {
                  this.getStore().clearFilter();
                },
              },
            });
            var comboUsedBgYear = new Ext.form.ComboBox({
              mode: "local",
              readOnly: true,
              fieldLabel: "ปีงบประมาณ",
              submitValue: true,
              hiddenName: "i_yyyy",
              name: "c_yyyy",
              store: Ext.store_year,
              valueField: "id",
              displayField: "c_name",
              value: Ext.bgYear,
              triggerAction: "all",
              forceSelection: true,
              selectOnFocus: true,
              typeAhead: false,
              emptyText: "กรุณาเลือกปีงบประมาณ...",
              listeners: {
                afterrender: function () {
                  this.fn = function () {};
                },
                Change: function () {
                  this.fn();
                },
                beforequery: function (q) {
                  if (q.query) {
                    var length = q.query.length;
                    q.query = new RegExp(Ext.escapeRe(q.query));
                    q.query.length = length;
                  }
                },
                blur: function () {
                  this.getStore().clearFilter();
                },
              },
            });
            var comboExpense = new Ext.form.ComboBox({
              mode: "local",
              readOnly: true,
              store: Ext.po_expense,
              valueField: "id",
              displayField: "c_name",
              anchor: "100%",
              submitValue: true,
              name: "c_detail",
              hiddenName: "po_expense_id",
              triggerAction: "all",
              allBlank: true,
              forceSelection: true,
              selectOnFocus: true,
              fieldLabel: "รายการย่อย",
              width: 200,
              typeAhead: false,
              emptyText: "กรุณาเลือกใช้จ่าย...",
              validator: function (val) {
                if (!Ext.isEmpty(val)) {
                  return true;
                } else {
                  return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                }
              },
              listeners: {
                afterrender: function () {
                  this.fn = function () {};
                },
                Change: function () {
                  this.fn();
                },
                beforequery: function (q) {
                  if (q.query) {
                    var length = q.query.length;
                    q.query = new RegExp(Ext.escapeRe(q.query));
                    q.query.length = length;
                  }
                },
                blur: function () {
                  this.getStore().clearFilter();
                  console.log(this);
                },
              },
            });
            var columnMini = [
              {
                header: "ID System",
                sortable: true,
                hidden: true,
                dataIndex: "id",
              },
              {
                header: "เลขที่ใบเบิก",
                sortable: true,
                dataIndex: "c_code",
              },
              {
                header: "รายการ­",
                sortable: true,
                id: "c_name",
                dataIndex: "c_name",
                renderer: function (value, metaData, record, rowIndex, colIndex, store) {
                  metaData.attr = "style='cursor:pointer';";
                  return value;
                },
              },
            ];  


    var disp = false ? "displayfield" : "textfield";

    if (!Ext.isEmpty(Ext.getCmp("winCheque2ID"))) {
      Ext.getCmp("winCheque2ID").destroy();
    }
    return new Ext.Window({
      collapsible: true,
      maximizable: true,
      title: Ext.title,
      width: Ext.getCmp("contenterCenter").getWidth() - 5,
      height: Ext.getCmp("contenterCenter").getHeight() - 5,  
      id: "winCheque2ID", 
      layout: "fit",
      modal: true,
      plain: true,
      bodyStyle: "padding:1px;",
      buttonAlign: "center",

      items: [
        new Ext.FormPanel({
          id: 'pr-formID',
          columnWidth: 1,
          url: "tor/api/mnTorController.php",
          frame: true,
          autoScroll: true,
          labelAlign: "left",
          bodyStyle: "padding:1px",
          labelWidth: 120,
          items: [
            {
              layout: "column",
              border: false,
              items: [
                {
                  columnWidth: 0.6,
                  layout: "form",
                  border: true,
                  items: [
                    {
                      xtype: "hidden",
                      name: "id",
                      id: "torHdrID", //i_is_more
                    },
                    {
                      xtype: "hidden",
                      name: "dc_emp_id",
                    },
                    {
                      xtype: "hidden", //textfield
                      name: "sp_emp_id",
                    },
                    {
                      xtype: "hidden", //hidden
                      name: "dc_department_id",
                    },
                    {
                      xtype: disp,
                      readOnly: true,
                      fieldLabel: "รหัส PR",
                      id: "codeHdrID",
                      style: "text-align: center;font-weight:bold;background:#eee;",
                      readOnly: true,
                      name: "c_code",
                    },
                    {
                      xtype: "textarea",
                      width: 500,
                      height : 35 ,
                      readOnly: true,
                      fieldLabel: "เรื่อง/โครงการ",
                      name: "c_name",
                    },
                    comboUsedBgYear, 
                    comboTypeBg,
                    comboExpense,
                    comboCost,
                    comboCost2,
                    {
                      xtype: "buttongroup",
                      fieldLabel: "วันที่",
                      frame: false,
                      border: false,
                      items: [
                        {
                          xtype: "datefield",
                          name: "d_tor_date",
                          readOnly: true,
                          validator: function (val) {
                            if (!Ext.isEmpty(val)) {
                              return true;
                            } else {
                              return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                            }
                          },
                        },
                        {
                          xtype: "tbspacer",
                          width: 18,
                        },
                        {
                          xtype: "label",
                          style: {
                            color: "red",
                            width: "100px",
                          },
                          text: "* วันที่บันทึกรายการ",
                        },
                      ],
                    },
                    {
                      xtype: "combo",
                      readOnly: true,
                      mode: "local",
                      store: Ext.torType,
                      anchor: "40%",
                      fieldLabel: "วิธีดำเนินงาน",
                      submitValue: true,
                      hiddenName: "tor_type_id",
                      name: "c_type_id",
                      id: "tor_type_idID",
                      valueField: "id",
                      displayField: "c_name",
                      triggerAction: "all",
                      forceSelection: false,
                      selectOnFocus: true,
                      typeAhead: false,
                      emptyText: "กรุณาเลือก",
                      validator: function (val) {
                        if (!Ext.isEmpty(val)) {
                          return true;
                        } else {
                          return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                        }
                      },
                      listeners: {
                        afterrender: function () {
                          this.fn = function () {
                            if (this.getValue() == 1) {
                              //tor_type_id === 1 (เจาะจง)
                              Ext.getCmp("lableLessID").show();
                            } else {
                              Ext.getCmp("lableLessID").hide();
                            }
                          };
                        },
                        Change: function () {
                          this.fn();
                        },
                        beforequery: function (q) {
                          if (q.query) {
                            var length = q.query.length;
                            q.query = new RegExp(Ext.escapeRe(q.query));
                            q.query.length = length;
                          }
                        },
                        blur: function () {
                          this.getStore().clearFilter();
                        },
                      },
                    },
                    {
                      xtype: "displayfield",
                      fieldLabel: "แบบ ",
                      name: "lableLess",
                      value: Ext.tor_type_idTxt.tor_type_id1[Ext.i_is_more], //i_is_more
                      id: "lableLessID",
                      listeners: {
                        beforerender: function () {},
                        afterrender: function () {
                          this.fn = function () {
                            var tor_type_idID = Ext.getCmp("tor_type_idID").getValue();
                            if (Ext.getCmp("tor_type_idID").getValue() != 1) {
                              this.hide();
                            } else {
                              this.show();
                            }
                          };
                          this.fn();
                        },
                      },
                    },
                    {
                      xtype: "buttongroup",
                      fieldLabel: "จำนวนเงิน",
                      frame: false,
                      border: false,
                      items: [
                        {
                          xtype: "textfield",
                          readOnly: true,
                          fieldLabel: "จำนวนเงิน",
                          name: "f_total_amt",
                          id: "f_totalID",
                          listeners: {
                            blur: function () {
                              this.fn();
                            },
                            afterrender: function () {
                              this.fn = function () {
                                var val = 0;
                                val = this.getValue();
                                var f_total = parseFloat(val.replace(/,/g, "") / 1);
                                this.setValue(Ext.floatRenderer(f_total));
                              };
                              this.fn();
                            },
                          },
                        },
                      ],
                    },
                    {
                      xtype: "textfield",
                      readOnly: true,
                      fieldLabel: "รหัสเอกสารอ้างอิง",
                      name: "d_doc_ref",
                    },
                    {
                      fieldLabel: "วันที่บันทีกเอกสาร",
                      xtype: "datefield",
                      name: "d_tor_status_date",
                      validator: function (val) {
                        if (!Ext.isEmpty(val)) {
                          return true;
                        } else {
                          return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                        }
                      },
                    }, 
                    {
                      xtype: "buttongroup",
                      fieldLabel: "วันที่บันทีกแจ้งเตือน",
                      frame: false,
                      border: false,
                      items: [
                        {
                          xtype: "datefield",
                          name: "DateAdd1",
                          validator: function (val) {
                            if (!Ext.isEmpty(val)) {
                              return true;
                            } else {
                              return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                            }
                          },
                        },
                        {
                          xtype: "tbspacer",
                          width: 18,
                        },
                        {
                          xtype: "label",
                          style: {
                            color: "red",
                            width: "100px",
                          },
                          text: "* แจ้งเตือน จากวันถัดไป " + Ext.menu_i_alarm + " วัน",
                        },
                      ],
                    },
                    {
                      xtype: "buttongroup",
                      fieldLabel: "วันที่บันทีก PA",
                      frame: false,
                      border: false,
                      items: [
                        {
                          xtype: "datefield",
                          name: "DateAdd2",
                          validator: function (val) {
                            if (!Ext.isEmpty(val)) {
                              return true;
                            } else {
                              return "กรุณาระบุ ข้อมูลให้ถูกต้อง";
                            }
                          },
                        },
                        {
                          xtype: "tbspacer",
                          width: 18,
                        },
                        {
                          xtype: "label",
                          style: {
                            color: "red",
                            width: "100px",
                          },
                          text: "* นับ PA จากวันถัดไป " + Ext.menu_i_day + " วัน",
                        },
                      ],
                    },
                    {
                      xtype: "textarea",
                      width: 400,
                      name: "c_comment",
                      //
                    },
                    {
                      xtype: "radiogroup",
                      columns: [180],
                      fieldLabel: "โหมดการบันทึก",
                      id: "modesubID",
                      style: {
                        "font-weight": "bold",
                      },
                      items: [
                        {
                          name: "mode",
                          checked: true,
                          inputValue: "UPDATEFORMSTSATUS003",
                          boxLabel: "อัพเดทรายการ",
                        },
                      ],
                    },
                  ],
                },
                {
                  columnWidth: 0.4,
                  layout: "table",
                },
              ],
            },
          ],
          buttonAlign: "center",
          buttons: [
            {
              text: "บันทึกรายการ",
              id: "buSaveSubID",
              iconCls: "icon-save",
              handler: function () {
                console.log(Ext.getCmp("sp_emp_idID_Name").getValue());
                var msg = "";
                if (Ext.getCmp("sp_emp_idID_Name").getValue() == "") {
                                    msg += "<span style='white-space: nowrap;'>- กรุณาเลือกผู้ปฎิบัติงาน</span><br>";
                }
                if (msg == "") {
                  var formSubmit = function () {
                    form.submit({
                      waitMsg: "Saving Data...",
                      success: function (form, action) {
                        Ext.Msg.alert("Success", action.result.msg, function (form, action) {
                          Ext.getCmp("tabpanel1").getStore().reload();
                          Ext.selectRow = null;
                          Ext.getCmp("winChequeID").destroy();
                        });
                      },
                      failure: function (form, action) {
                        switch (action.failureType) {
                          case Ext.form.Action.CLIENT_INVALID:
                            Ext.Msg.alert("Failure", "Form fields may not be submitted with invalid values");
                            break;
                          case Ext.form.Action.CONNECT_FAILURE:
                            Ext.Msg.alert("Failure", "พลข้อผิดพลาดในการเชื่อต่อเครือข่าย");
                            break;
                          case Ext.form.Action.SERVER_INVALID:
                            Ext.Msg.alert("Failure", action.result.msg);
                        }
                      },
                    });
                  }; //END

                  var form = Ext.getCmp(Ext.poFormID).getForm();
                  if (form.isValid()) {
                    if (Ext.getCmp("modesubID").getValue().inputValue === "VIEW") {
                    } else if (Ext.getCmp("modesubID").getValue().inputValue === "DELETE") {
                      Ext.MessageBox.show({
                        title: "Icon Support",
                        msg: "คุณต้องการที่จะลบ รายการที่เลือกนี้ใช่ใหม ?",
                        buttons: Ext.MessageBox.OKCANCEL,
                        icon: Ext.MessageBox.WARNING,
                        fn: function (btn) {
                          if (btn === "ok") {
                            formSubmit(form);
                          } else {
                            return;
                          }
                        },
                      });
                    } else {
                      formSubmit(form);
                    }
                  }
                } else {
                  Ext.Msg.alert("แจ้งเตือน", msg);
                }
              },

              //haddler
            },
            {
              text: Ext.GLOBAL_BU_BACK_TH,
              handler: function () {
                Ext.getCmp("winCheque2ID").hide();
                Ext.getCmp("winCheque2ID").destroy();
              },
            },
          ],
        }),
      ],
    });
  };
