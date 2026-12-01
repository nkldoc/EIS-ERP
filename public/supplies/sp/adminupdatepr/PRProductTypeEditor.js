(function () {
    Ext.editPrProductType = function (prId, detailId) {
        if (!prId || !detailId) { Ext.Msg.alert('แจ้งเตือน', 'กรุณาเลือกรายการ PR'); return; }
        Ext.Ajax.request({
            url: 'adminupdatepr/php/PRProductType.php',
            params: {action: 'product_type_info', id: prId, detail_id: detailId},
            success: function (response) {
                var result;
                try { result = Ext.decode(response.responseText); }
                catch (error) { Ext.Msg.alert('แจ้งเตือน', 'อ่านข้อมูลประเภทไม่สำเร็จ'); return; }
                if (!result.success) { Ext.Msg.alert('แจ้งเตือน', result.msg); return; }
                var initialType = Number(result.data.detail_type);
                if (initialType === 3) initialType = 1;
                var combo = new Ext.form.ComboBox({
                    fieldLabel: 'ของที่ได้มา', mode: 'local', triggerAction: 'all', editable: false,
                    store: new Ext.data.ArrayStore({fields: ['id','text'], data: [[0,'ไม่มีของ'],[1,'วัสดุ'],[2,'ครุภัณฑ์']]}),
                    valueField: 'id', displayField: 'text', value: initialType, width: 230
                });
                var win = new Ext.Window({
                    title: 'แก้ไขประเภทของที่ได้มา · PR ' + prId, width: 470, autoHeight: true, modal: true,
                    layout: 'form', labelWidth: 100, bodyStyle: 'padding:16px',
                    items: [{xtype:'displayfield',value:'รายการย่อย ' + detailId + ' · ใช้ได้ก่อนสร้างสัญญา'}, combo,
                        {xtype:'displayfield',value:'เลือกตามเอกสารต้นทาง ระบบจะปรับประเภทที่หัว PR ตามรายการย่อย'}],
                    buttons: [{text:'บันทึก',handler:function(button){
                        var selected = combo.getValue();
                        if ([0,1,2].indexOf(Number(selected))<0 || selected==='') { Ext.Msg.alert('แจ้งเตือน','กรุณาเลือกประเภท'); return; }
                        button.disable();
                        Ext.Ajax.request({url:'adminupdatepr/php/PRProductType.php',method:'POST',
                            params:{action:'save_product_type',id:prId,detail_id:detailId,product_type:selected},
                            callback:function(){button.enable();},
                            success:function(savedResponse){
                                var saved;
                                try { saved=Ext.decode(savedResponse.responseText); }
                                catch(error){Ext.Msg.alert('แจ้งเตือน','อ่านผลการบันทึกไม่สำเร็จ');return;}
                                Ext.Msg.alert(saved.success?'สำเร็จ':'แจ้งเตือน',saved.msg);
                                if(saved.success){win.close();if(Ext.store)Ext.store.reload();}
                            },failure:function(){Ext.Msg.alert('แจ้งเตือน','เชื่อมต่อเพื่อบันทึกไม่สำเร็จ');}
                        });
                    }},{text:'ปิด',handler:function(){win.close();}}]
                });
                win.show();
            },failure:function(){Ext.Msg.alert('แจ้งเตือน','โหลดข้อมูลประเภทไม่สำเร็จ');}
        });
    };
}());
