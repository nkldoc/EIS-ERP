/* global Ext */
Ext.openPRLifecycle = function (record, button) {
    var id = record.get('id');
    button.disable();
    var request = function (params, callback, done) {
        Ext.Ajax.request({
            url: 'adminupdatepr/php/PRLifecycle.php', method: 'POST', params: params,
            success: function (response) {
                var result;
                try { result = Ext.decode(response.responseText); }
                catch (e) { Ext.Msg.alert('ข้อผิดพลาด', 'อ่านผลตอบกลับไม่ได้ กรุณาเข้าสู่ระบบใหม่'); button.enable(); if (done) done(); return; }
                if (!result.success) { Ext.Msg.alert('ข้อผิดพลาด', result.msg); button.enable(); if (done) done(); return; }
                callback(result);
            },
            failure: function () { button.enable(); if (done) done(); Ext.Msg.alert('ข้อผิดพลาด', 'ไม่สามารถติดต่อระบบได้'); }
        });
    };
    request({action: 'load', id: id}, function (data) {
        button.enable();
        var actionText = data.state === 2 ? 'ยกเลิก PR ทั้งชุด' : 'ใช้งาน PR ทั้งชุด';
        button.setText(actionText);
        if (data.blocked) { Ext.Msg.alert('ไม่สามารถเปลี่ยนสถานะ', 'มีเอกสารเบิกจ่ายแล้ว กรุณาจัดการเอกสารเบิกจ่ายก่อน'); return; }
        var summary = '<b>' + Ext.util.Format.htmlEncode(actionText) + '</b><br>PR: ' + Ext.util.Format.htmlEncode(record.get('c_code') || String(id)) + '<br>';
        Ext.each(data.counts, function (item) {
            summary += Ext.util.Format.htmlEncode(item.label) + ': ' + item.count + ' รายการ';
            if (item.reservation) {
                summary += ' / ' + Ext.util.Format.number(Number(item.amount) || 0, '0,000.00') + ' บาท';
                if (item.ids && item.ids.length) summary += ' (ID: ' + Ext.util.Format.htmlEncode(item.ids.join(', ')) + ')';
            }
            summary += '<br>';
        });
        summary += '<br>เปลี่ยนสถานะทุกรายการใน PR นี้ รวมรายการที่เคยยกเลิกไว้ด้วยเมื่อเลือกใช้งาน';
        summary += data.state === 2
            ? '<br><b>ยกเลิกการจองเงินและจองใช้ใบกันที่ยังใช้งานอยู่ของ PR นี้ด้วย</b>'
            : '<br><b>ยกเลิกการจองเงินและจองใช้ใบกันที่ยังค้างอยู่ เปิดใช้งาน PR แล้วต้องจองใหม่ตามขั้นตอน</b>';
        var reason = new Ext.form.TextArea({fieldLabel: 'เหตุผล', allowBlank: false, maxLength: 150, anchor: '98%'});
        var win = new Ext.Window({
            title: 'ช่องทางยกเลิก / ใช้งาน PR เฉพาะผู้ดูแลระบบ', modal: true, width: 500,
            autoHeight: true, layout: 'form', bodyStyle: 'padding:12px', labelWidth: 55,
            items: [{xtype: 'box', autoEl: {tag: 'div', html: summary}, style: 'margin-bottom:12px'}, reason],
            buttons: [{text: actionText, handler: function () {
                if (!reason.isValid() || !String(reason.getValue()).replace(/\s/g, '')) return;
                var saveButton = this;
                saveButton.disable();
                request({action: 'save', id: id, state: data.state, reason: reason.getValue(),
                    csrf_token: data.csrf_token, fingerprint: data.fingerprint}, function (result) {
                    record.set('i_enabled', result.state); record.commit();
                    button.setText(result.state === 2 ? 'ใช้งาน PR ทั้งชุด' : 'ยกเลิก PR ทั้งชุด');
                    if (Ext.store) Ext.store.reload();
                    win.close(); button.enable(); Ext.Msg.alert('สำเร็จ', result.msg);
                }, function () { saveButton.enable(); });
            }}, {text: 'ปิด', handler: function () { win.close(); }}]
        });
        win.show();
    });
};
