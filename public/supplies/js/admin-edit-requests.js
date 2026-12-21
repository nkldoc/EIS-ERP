(function () {
    var endpoint = '/supplies/sp/tor/api/adminEditRequests', token = '', busy = false, win;
    var labels = {pending: 'รอดำเนินการ', completed: 'ดำเนินการแล้ว', rejected: 'ไม่ดำเนินการ'};
    function encode(v) { return Ext.util.Format.htmlEncode(String(v == null ? '' : v)); }
    function call(params, done, quiet) {
        params.csrf = token;
        Ext.Ajax.request({url: endpoint, method: 'POST', params: params, callback: function (options, ok, response) {
            var result;
            try { result = Ext.decode(response.responseText); } catch (ignore) {}
            if (!ok || !result || !result.success) {
                if (!quiet) Ext.Msg.alert('คำขอแก้ไข', result && result.msg || 'ติดต่อระบบไม่สำเร็จ');
                done(null); return;
            }
            if (result.csrf) token = result.csrf;
            var button = Ext.getCmp('admin-edit-request-notification');
            if (button && typeof result.pending_count === 'number') {
                button.setText('🔔 คำขอแก้ไข (' + result.pending_count + ')');
                button.setTooltip((result.is_admin ? 'คำขอทั้งหมด' : 'คำขอของฉัน') + ' ที่รอดำเนินการ ' + result.pending_count + ' รายการ');
            }
            done(result);
        }});
    }
    Ext.refreshAdminEditBadge = function () {
        if (busy) return;
        busy = true;
        call({mode: 'COUNT'}, function (result) {
            busy = false;
            if (!result) {
                var button = Ext.getCmp('admin-edit-request-notification');
                if (button) { button.setText('🔔 คำขอแก้ไข (!)' ); button.setTooltip('ระบบคำขอแก้ไขไม่พร้อมใช้งาน กดเพื่อตรวจสอบ'); }
            }
        }, true);
    };
    Ext.openAdminEditRequests = function () {
        if (win && !win.isDestroyed) { win.toFront(); return; }
        call({mode: 'LIST'}, function (result) {
            if (!result) return;
            var store = new Ext.data.JsonStore({fields: ['request_id','document_type','document_code','reason','status','created_at','requester_name','requester_id','result_note','resolved_by','resolved_at'], data: result.data});
            function reload() { call({mode: 'LIST'}, function (r) { if (r) store.loadData(r.data); }); }
            function create() {
                var form = new Ext.form.FormPanel({padding: 15, labelWidth: 95, defaults: {anchor: '98%', allowBlank: false}, items: [
                    {xtype: 'combo', hiddenName: 'document_type', fieldLabel: 'ประเภท', mode: 'local', triggerAction: 'all', editable: false,
                        store: [['PR','PR'],['PO','PO'],['IR','IR'],['AP','AP'],['D','D'],['VAT','VAT'],['OTHER','อื่นๆ']], value: 'PR'},
                    {xtype: 'textfield', name: 'document_code', fieldLabel: 'เลขเอกสาร/อ้างอิง', maxLength: 150},
                    {xtype: 'textarea', name: 'reason', fieldLabel: 'เรื่องที่ขอแก้ไข', maxLength: 2000, height: 140}
                ]});
                var dialog = new Ext.Window({title: 'ส่งคำขอแก้ไขให้แอดมิน', modal: true, width: Math.min(580, Ext.getBody().getViewSize().width - 20), autoHeight: true, items: form,
                    buttons: [{text: 'ส่งคำขอ', handler: function (button) {
                        if (!form.getForm().isValid()) return;
                        var values = form.getForm().getValues(); values.mode = 'CREATE'; button.disable();
                        call(values, function (r) { if (r) { dialog.close(); reload(); } else button.enable(); });
                    }}, {text: 'ปิด', handler: function () { dialog.close(); }}]});
                dialog.show();
            }
            function details() {
                var record = grid.getSelectionModel().getSelected();
                if (!record) { Ext.Msg.alert('คำขอแก้ไข', 'กรุณาเลือกรายการ'); return; }
                var r = record.data, buttons = [], dialog;
                var note = new Ext.form.TextArea({fieldLabel: 'ผลดำเนินการ', anchor: '98%', maxLength: 2000, height: 90});
                function resolve(status, button) {
                    if (!note.getValue().replace(/\s/g, '') || !note.isValid()) { Ext.Msg.alert('คำขอแก้ไข', 'กรุณาระบุผลดำเนินการ'); return; }
                    Ext.Msg.confirm('ยืนยันบันทึกผล', 'บันทึกสถานะ “' + labels[status] + '” ใช่หรือไม่?', function (answer) {
                        if (answer !== 'yes') return;
                        button.disable();
                        call({mode: 'RESOLVE', request_id: r.request_id, status: status, result_note: note.getValue()}, function (response) {
                            if (response) { dialog.close(); reload(); } else button.enable();
                        });
                    });
                }
                if (result.is_admin && r.status === 'pending') {
                    buttons.push({text: 'ดำเนินการแล้ว', handler: function (b) { resolve('completed', b); }});
                    buttons.push({text: 'ไม่ดำเนินการ', handler: function (b) { resolve('rejected', b); }});
                }
                buttons.push({text: 'ปิด', handler: function () { dialog.close(); }});
                dialog = new Ext.Window({title: 'คำขอแก้ไข #' + r.request_id, modal: true, width: Math.min(650, Ext.getBody().getViewSize().width - 20), height: 490, layout: 'fit', buttons: buttons,
                    items: [{xtype: 'form', padding: 15, autoScroll: true, labelWidth: 90, items: [
                        {xtype: 'box', autoEl: {tag: 'div', html: '<p>' + encode(r.document_type === 'OTHER' ? 'อื่นๆ' : r.document_type) + ' : ' + encode(r.document_code) + '</p><p>ผู้ขอ: ' + encode(r.requester_name || r.requester_id) + ' | ' + encode(r.created_at) + '</p><p>สถานะ: ' + encode(labels[r.status]) + '</p><p style="white-space:pre-wrap;word-break:break-word">' + encode(r.reason) + '</p><p style="white-space:pre-wrap;word-break:break-word">ผลดำเนินการ: ' + encode(r.result_note) + '</p><p>ผู้ดำเนินการ: ' + encode(r.resolved_by) + ' | ' + encode(r.resolved_at) + '</p>'}},
                        {xtype: 'box', autoEl: {tag: 'p', html: 'การบันทึกผลคำขอไม่ได้แก้ไขข้อมูลเอกสาร กรุณาดำเนินการผ่านหน้าจัดการเอกสารก่อนปิดเรื่อง'}},
                        note
                    ]}]});
                note.setVisible(result.is_admin && r.status === 'pending'); dialog.show();
            }
            var grid = new Ext.grid.GridPanel({store: store, border: false, autoExpandColumn: 'edit-request-reason', sm: new Ext.grid.RowSelectionModel({singleSelect: true}),
                columns: [{header: 'ประเภท', dataIndex: 'document_type', width: 65, renderer: function (v) { return v === 'OTHER' ? 'อื่นๆ' : encode(v); }},
                    {header: 'เลขเอกสาร', dataIndex: 'document_code', width: 165, renderer: encode},
                    {header: 'ผู้ขอ', dataIndex: 'requester_name', width: 140, renderer: encode},
                    {header: 'วันที่ขอ', dataIndex: 'created_at', width: 135, renderer: encode},
                    {header: 'สถานะ', dataIndex: 'status', width: 110, renderer: function (v) { return encode(labels[v]); }},
                    {id: 'edit-request-reason', header: 'เรื่องที่ขอแก้ไข', dataIndex: 'reason', renderer: encode}],
                listeners: {rowdblclick: details}, tbar: [{text: 'ส่งคำขอแก้ไข', handler: create}, {text: 'รายละเอียด / บันทึกผล', handler: details}, {text: 'รีเฟรช', handler: reload}]});
            win = new Ext.Window({title: result.is_admin ? 'คำขอแก้ไข — ADMIN (รอดำเนินการก่อน / สูงสุด 300 รายการ)' : 'คำขอแก้ไขของฉัน (สูงสุด 300 รายการ)', modal: true,
                width: Math.min(1100, Ext.getBody().getViewSize().width - 20), height: Math.min(620, Ext.getBody().getViewSize().height - 20), layout: 'fit', items: grid,
                listeners: {destroy: function () { win = null; Ext.refreshAdminEditBadge(); }}});
            win.show();
        });
    };
    Ext.onReady(function () {
        Ext.refreshAdminEditBadge();
        Ext.TaskMgr.start({run: Ext.refreshAdminEditBadge, interval: 60000});
    });
})();
