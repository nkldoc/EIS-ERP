(function () {
    'use strict';
    Ext.refreshSuppliesAdminTools = function () {
        var button = Ext.getCmp('supplies-admin-tools');
        if (button) button.setDisabled(window.SUPPLIES_CAN_ADMIN_TOOLS !== true);
    };
    Ext.openSuppliesAdminTools = function () {
        if (window.SUPPLIES_CAN_ADMIN_TOOLS !== true) return;
        var existing = Ext.getCmp('supplies-admin-tools-window');
        if (existing) { existing.show(); existing.toFront(); return; }
        new Ext.Window({
            id: 'supplies-admin-tools-window', title: 'รายละเอียด PR / สัญญา / ตรวจรับ · ADMIN',
            iconCls: 'supplies-admin-tools-icon', cls: 'supplies-admin-tools-window',
            width: Math.min(1160, Ext.getBody().getViewSize().width - 24),
            height: Math.min(780, Ext.getBody().getViewSize().height - 24),
            layout: 'fit', maximizable: true, constrain: true, modal: false,
            items: [{xtype: 'box', autoEl: {
                tag: 'iframe', src: '/supplies/sp/admin-tools.php',
                title: 'ค้นหาและเปิดรายละเอียด PR สัญญา IR AP และเลขเบิก D', frameborder: '0',
                style: 'display:block;width:100%;height:100%;border:0;background:#f4f7fb;'
            }}]
        }).show();
    };
    var personal = Ext.suppliesPersonalItems = {notes: [], favorites: {}, token: null};
    personal.request = function (mode, params, done) {
        params = Ext.apply({}, params || {});
        params.mode = mode;
        params.parent_id = localStorage.getItem('supplies_parentId') || 0;
        if (mode === 'note_save' || mode === 'note_delete' || mode === 'favorite_save') params.csrf_token = personal.token;
        Ext.Ajax.request({url: './api/userMenu/personalItems.php',
            method: mode === 'note_save' || mode === 'note_delete' || mode === 'favorite_save' ? 'POST' : 'GET', params: params,
            callback: function (options, success, response) {
                var result;
                try { result = Ext.decode(response.responseText); } catch (ignore) {}
                if (!success || !result || !result.success) {
                    Ext.Msg.alert('บันทึกส่วนตัว', result && result.msg || 'ติดต่อระบบไม่สำเร็จ กรุณาลองใหม่');
                    if (done) done(null);
                    return;
                }
                if (done) done(result.data);
            }
        });
    };
    personal.refresh = function (done) {
        personal.request('state', {}, function (data) {
            if (data) {
                personal.notes = data.notes;
                personal.favorites = {};
                Ext.each(data.favorites, function (item) { personal.favorites[item.menu_id] = true; });
                personal.token = data.csrf_token;
                if (personal.onchange) personal.onchange();
            }
            if (done) done(data);
        });
    };
    Ext.openSuppliesNotebook = function (noteId) {
        var existing = Ext.getCmp('winMsgID');
        if (existing) { existing.show(); existing.toFront(); if (noteId) existing.openNote(noteId); return; }
        var activeId = 0, dirty = false, loading = false;
        var title = new Ext.form.TextField({fieldLabel: 'ชื่อรายการ', anchor: '100%', allowBlank: false, maxLength: 200,
            listeners: {change: function () { dirty = true; }}});
        var noteDate = new Ext.form.DateField({fieldLabel: 'วันที่', format: 'd-m-Y', allowBlank: false, value: new Date(),
            listeners: {change: function () { dirty = true; }}});
        var field = new Ext.form.TextArea({
            id: 'textMemoriesID', name: 'textMemories',
            cls: 'supplies-notebook-paper', emptyText: 'จดสิ่งที่ต้องทำ หรือบันทึกช่วยจำไว้ที่นี่...',
            listeners: {afterrender: function (input) {
                input.el.dom.setAttribute('aria-label', 'เนื้อหาสมุดโน้ต');
                input.el.on('input', function () { dirty = true; });
            }}
        });
        var selector = new Ext.form.ComboBox({emptyText: 'เลือกบันทึกเพื่อดูรายละเอียด', width: 260, mode: 'local',
            store: new Ext.data.ArrayStore({fields: ['id','label']}), displayField: 'label', valueField: 'id',
            tpl: new Ext.XTemplate('<tpl for="."><div class="x-combo-list-item">{label:htmlEncode}</div></tpl>'),
            triggerAction: 'all', editable: false,
            listeners: {select: function (combo, record) { openNote(record.get('id')); }}});
        function updateList() {
            var rows = [];
            Ext.each(personal.notes, function (note) {
                var parts = note.note_date.split('-');
                rows.push([note.note_id, note.title + ' · ' + parts[2] + '-' + parts[1] + '-' + (Number(parts[0])+543)]);
            });
            selector.store.loadData(rows);
            if (activeId) selector.setValue(activeId);
        }
        function status(text) { Ext.getCmp('supplies-notebook-status').setText(text); }
        function confirmDiscard(action) {
            // Text fields may not have blurred yet when another item is clicked.
            if (title.isDirty() || noteDate.isDirty()) dirty = true;
            if (!dirty) { action(); return; }
            Ext.Msg.confirm('ยังไม่ได้บันทึก', 'มีการแก้ไขที่ยังไม่ได้บันทึก ต้องการละทิ้งการแก้ไขหรือไม่?', function (answer) {
                if (answer === 'yes') action(); else if (activeId) selector.setValue(activeId); else selector.clearValue();
            });
        }
        function populate(note) {
            activeId = note.note_id || 0;
            deleteButton.setDisabled(!activeId);
            title.setValue(note.title || '');
            var parts = (note.note_date || '').split('-');
            noteDate.setValue(parts.length === 3 ? new Date(Number(parts[0]), Number(parts[1])-1, Number(parts[2])) : new Date());
            field.setValue(note.body || '');
            title.originalValue = title.getValue(); noteDate.originalValue = noteDate.getValue();
            dirty = false;
            if (activeId) selector.setValue(activeId); else selector.clearValue();
            status(activeId ? 'เปิดรายละเอียดบันทึกส่วนตัว' : 'รายการใหม่ · ยังไม่ได้บันทึก');
        }
        function openNote(id) {
            if (loading || String(id) === String(activeId)) return;
            confirmDiscard(function () {
                loading = true;
                personal.request('note_get', {note_id: id}, function (data) {
                    loading = false;
                    if (data) populate(data);
                });
            });
        }
        function save() {
            if (loading || !title.isValid() || !noteDate.isValid()) return;
            if (!personal.token) { personal.refresh(function (data) { if (data) save(); }); return; }
            loading = true; saveButton.setDisabled(true); status('กำลังบันทึก...');
            var snapshot = {title: title.getValue(), note_date: Ext.util.Format.date(noteDate.getValue(), 'Y-m-d'), body: field.getValue()};
            personal.request('note_save', Ext.apply({note_id: activeId}, snapshot), function (data) {
                loading = false; saveButton.setDisabled(false);
                if (!data) { status('บันทึกไม่สำเร็จ · ข้อความยังอยู่ในหน้าต่างนี้'); return; }
                activeId = data.note_id;
                deleteButton.setDisabled(false);
                dirty = title.getValue() !== snapshot.title || field.getValue() !== snapshot.body
                    || Ext.util.Format.date(noteDate.getValue(), 'Y-m-d') !== snapshot.note_date;
                title.originalValue = snapshot.title;
                var dateParts = snapshot.note_date.split('-');
                noteDate.originalValue = new Date(Number(dateParts[0]), Number(dateParts[1])-1, Number(dateParts[2]));
                status(dirty ? 'บันทึกแล้ว · มีการแก้ไขเพิ่มเติมที่ยังไม่ได้บันทึก' : 'บันทึกแล้ว · เฉพาะบัญชีผู้ใช้ของคุณ');
                personal.refresh(function (state) { if (state) updateList(); });
            });
        }
        function removeNote() {
            if (loading || !activeId) return;
            var id = activeId;
            Ext.Msg.confirm('ลบบันทึก', 'ต้องการลบบันทึกนี้หรือไม่? การแก้ไขที่ยังไม่ได้บันทึกจะถูกลบด้วย', function (answer) {
                if (answer !== 'yes' || loading || activeId !== id) return;
                if (!personal.token) { personal.refresh(function (data) { if (data) removeNote(); }); return; }
                loading = true; deleteButton.setDisabled(true); saveButton.setDisabled(true);
                personal.request('note_delete', {note_id: id}, function (data) {
                    loading = false; deleteButton.setDisabled(false); saveButton.setDisabled(false);
                    if (!data) return;
                    populate({});
                    personal.notes = personal.notes.filter(function (note) { return String(note.note_id) !== String(id); });
                    updateList();
                    if (personal.onchange) personal.onchange();
                    status('ลบบันทึกแล้ว');
                    personal.refresh(function (state) { if (state) updateList(); });
                });
            });
        }
        var deleteButton = new Ext.Button({text: 'ลบบันทึก', icon: './images/icons/delete.png', disabled: true, handler: removeNote});
        var saveButton = new Ext.Button({text: 'บันทึก', icon: './images/icons/disk.png', handler: save});
        var win = new Ext.Window({
            id: 'winMsgID', title: 'สมุดโน้ต · Text Memories',
            iconCls: 'supplies-notebook-icon', cls: 'supplies-notebook-window',
            width: Math.min(860, Ext.getBody().getViewSize().width - 24),
            height: Math.min(540, Ext.getBody().getViewSize().height - 24),
            minWidth: 280, minHeight: 240, constrain: true,
            layout: 'border', closeAction: 'hide', maximizable: true, modal: false,
            tbar: [selector, {text: 'สร้างรายการใหม่', handler: function () { if (!loading) confirmDiscard(function () { populate({}); }); }},
                {text: 'นำเข้าข้อความเดิม', handler: function () {
                    if (loading) return;
                    confirmDiscard(function () {
                        var legacy = '';
                        try { legacy = localStorage.getItem('textMemories') || ''; } catch (ignore) {}
                        if (!legacy || legacy === '[object Object]') { Ext.Msg.alert('สมุดโน้ต', 'ไม่พบข้อความเดิมในเครื่องนี้'); return; }
                        populate({title: 'บันทึกเดิม', body: legacy}); dirty = true;
                        status('นำเข้าข้อความเดิมแล้ว · กดบันทึกเพื่อเก็บในบัญชีของคุณ');
                    });
                }}],
            items: [{xtype: 'form', region: 'north', height: 88, padding: 10, labelWidth: 70, border: false, items: [title,noteDate]},
                {xtype: 'panel', region: 'center', layout: 'fit', border: false, items: [field]}],
            bbar: [{xtype: 'tbtext', id: 'supplies-notebook-status', text: 'พร้อมจดบันทึก · บันทึกเฉพาะบัญชีผู้ใช้ของคุณ'}, '->', saveButton, deleteButton,
                {text: 'ปิด', handler: function () { win.hide(); }}],
            listeners: {beforehide: function () {
                if (loading) return false;
                // Hiding preserves the current draft; saving requires the Save button.
            }, show: function () { field.focus(false, 100); }}
        });
        win.openNote = openNote;
        win.show();
        populate({});
        personal.refresh(function (data) { if (data) { updateList(); if (noteId) openNote(noteId); } });
    };
})();
