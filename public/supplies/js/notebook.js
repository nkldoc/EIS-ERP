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
        var activeId = 0, dirty = false, loading = false, images = [], reading = false;
        var imagePrefix = 'EIS-NOTE-IMAGES/1\n', editor = null;
        var imageMarker = '\uFFFC';
        function readEditor() {
            if (!editor) return field.getValue();
            var ordered = [];
            function read(node) {
                if (node.nodeType === 3) return node.nodeValue;
                if (node.noteImage) { ordered.push(node.noteImage); return imageMarker; }
                if (node.nodeName === 'BR') return '\n';
                var value = '';
                Array.prototype.forEach.call(node.childNodes, function (child) {
                    if ((child.nodeName === 'DIV' || child.nodeName === 'P') && value && value.slice(-1) !== '\n') value += '\n';
                    value += read(child);
                });
                return value;
            }
            var text = read(editor);
            images = ordered;
            return text;
        }
        function bodyValue() {
            var text = readEditor();
            return images.length ? imagePrefix + JSON.stringify({text: text, images: images, inline: true}) : text;
        }
        function imageNode(attachment) {
                var src = attachment.src;
                var img = document.createElement('img');
                img.noteImage = attachment; img.contentEditable = 'false'; img.className = 'supplies-notebook-inline-image';
                img.src = src; img.alt = attachment.caption || 'ภาพบันทึก'; img.title = 'คลิกดูภาพขนาดใหญ่และคำอธิบาย';
                img.tabIndex = 0; img.setAttribute('role', 'button');
                img.onclick = function () {
                    var caption = new Ext.form.TextArea({value: attachment.caption || '', maxLength: 2000, width: 420, height: 48,
                        emptyText: 'คำอธิบายภาพ', listeners: {change: function (input) {
                            attachment.caption = input.getValue(); img.alt = attachment.caption || 'ภาพบันทึก'; dirty = true;
                        }}});
                    var viewer = new Ext.Window({title: 'ภาพบันทึก', width: Math.min(1000, Ext.getBody().getViewSize().width - 24),
                        height: Math.min(760, Ext.getBody().getViewSize().height - 24), modal: true, autoScroll: true,
                        bbar: ['คำอธิบายภาพ', caption], listeners: {beforeclose: function () { attachment.caption = caption.getValue(); dirty = true; }},
                        items: [{xtype: 'box', autoEl: {tag: 'img', src: src, alt: 'ภาพบันทึก', style: 'max-width:100%;height:auto;display:block;margin:auto;'}}]});
                    viewer.show();
                };
                img.onkeydown = function (event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); img.onclick(); } };
                return img;
        }
        function renderEditor(text) {
            if (!editor) return;
            while (editor.firstChild) editor.removeChild(editor.firstChild);
            var index = 0, parts = text.split(imageMarker);
            Ext.each(parts, function (part, position) {
                editor.appendChild(document.createTextNode(part));
                if (position < parts.length - 1 && images[index]) editor.appendChild(imageNode(images[index++]));
            });
            while (index < images.length) editor.appendChild(imageNode(images[index++]));
        }
        function caretRange() {
            var selection = window.getSelection();
            if (selection.rangeCount && editor.contains(selection.getRangeAt(0).commonAncestorContainer)) return selection.getRangeAt(0).cloneRange();
            var range = document.createRange(); range.selectNodeContents(editor); range.collapse(false); return range;
        }
        function insertAt(range, node) {
            range.deleteContents(); range.insertNode(node); range.setStartAfter(node); range.collapse(true);
            var selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);
        }
        function pasteText(event) {
            if (!event.clipboardData) return;
            event.preventDefault();
            if (loading || reading) return;
            insertAt(caretRange(), document.createTextNode(event.clipboardData.getData('text/plain')));
            dirty = true;
        }
        function pasteImage(event) {
            var clipboard = event.clipboardData, files = [];
            if (!clipboard) return;
            Ext.each(Array.prototype.slice.call(clipboard.items || []), function (item) {
                if (item.kind === 'file' && /^image\//.test(item.type)) { var file = item.getAsFile(); if (file) files.push(file); }
            });
            if (!files.length) { pasteText(event); return; }
            event.preventDefault();
            if (loading || reading) return;
            readEditor();
            if (images.length + files.length > 6) { Ext.Msg.alert('ภาพบันทึก', 'แนบภาพได้ไม่เกิน 6 ภาพต่อบันทึก'); return; }
            var range = editor ? caretRange() : null;
            reading = true;
            if (editor) editor.contentEditable = 'false';
            var pending = [], index = 0;
            function fail() { reading = false; if (editor) editor.contentEditable = 'true'; Ext.Msg.alert('ภาพบันทึก', 'อ่านภาพไม่สำเร็จ หรือภาพมีขนาดใหญ่เกินไป'); }
            function next() {
                if (index === files.length) {
                    var combined = images.concat(pending);
                    if (imagePrefix.length + JSON.stringify({text: readEditor(), images: combined}).length > 900000) { fail(); return; }
                    images = combined; dirty = true; reading = false;
                    if (editor) {
                        editor.contentEditable = 'true'; editor.focus();
                        Ext.each(pending, function (image) { insertAt(range, imageNode(image)); });
                    } else field.setValue(field.getValue() + pending.map(function () { return imageMarker; }).join(''));
                    status('วางภาพแล้ว · กดบันทึกเพื่อเก็บภาพ'); return;
                }
                var file = files[index++];
                if (file.size > 15000000) { fail(); return; }
                var reader = new FileReader();
                reader.onerror = fail;
                reader.onload = function () {
                    var image = new Image();
                    image.onerror = fail;
                    image.onload = function () {
                        try {
                            var scale = Math.min(1, 1600 / Math.max(image.width, image.height));
                            var canvas = document.createElement('canvas');
                            canvas.width = Math.max(1, Math.round(image.width * scale)); canvas.height = Math.max(1, Math.round(image.height * scale));
                            var ctx = canvas.getContext('2d');
                            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
                            ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
                            pending.push({src: canvas.toDataURL('image/jpeg', 0.85), caption: ''}); next();
                        } catch (error) { fail(); }
                    };
                    image.src = reader.result;
                };
                reader.readAsDataURL(file);
            }
            next();
        }
        var title = new Ext.form.TextField({fieldLabel: 'ชื่อรายการ', anchor: '100%', allowBlank: false, maxLength: 200,
            listeners: {change: function () { dirty = true; }}});
        var noteDate = new Ext.form.DateField({fieldLabel: 'วันที่', format: 'd-m-Y', allowBlank: false, value: new Date(),
            listeners: {change: function () { dirty = true; }}});
        var field = new Ext.form.TextArea({
            id: 'textMemoriesID', name: 'textMemories',
            cls: 'supplies-notebook-paper', emptyText: 'จดสิ่งที่ต้องทำ หรือบันทึกช่วยจำไว้ที่นี่...',
            listeners: {afterrender: function (input) {
                editor = document.createElement('div'); editor.className = 'supplies-notebook-paper supplies-notebook-editor';
                editor.contentEditable = 'true'; editor.setAttribute('role', 'textbox'); editor.setAttribute('aria-multiline', 'true');
                editor.setAttribute('aria-label', 'เนื้อหาสมุดโน้ต วางภาพตรงเคอร์เซอร์ด้วย Ctrl+V');
                var original = input.el.dom;
                original.style.visibility = 'hidden'; original.parentNode.style.position = 'relative'; original.parentNode.appendChild(editor);
                renderEditor(input.getValue());
                input.getValue = readEditor;
                input.setValue = function (text) { renderEditor(text || ''); return input; };
                input.focus = function () { editor.focus(); };
                editor.addEventListener('input', function () { dirty = true; });
                editor.addEventListener('paste', pasteImage);
                editor.addEventListener('drop', function (event) { event.preventDefault(); });
                editor.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') { event.preventDefault(); insertAt(caretRange(), document.createTextNode('\n')); dirty = true; }
                });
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
            if (reading) return;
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
            var body = note.body || '';
            images = [];
            if (body.indexOf(imagePrefix) === 0) {
                try {
                    var content = JSON.parse(body.substring(imagePrefix.length));
                    if (typeof content.text === 'string' && Array.isArray(content.images)) {
                        body = content.text;
                        images = content.images.map(function (image) {
                            return typeof image === 'string' ? {src: image, caption: ''} : image;
                        }).filter(function (image) {
                            return image && typeof image.src === 'string' && typeof image.caption === 'string'
                                && /^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(image.src);
                        });
                    }
                } catch (ignore) {}
            }
            if (images.length && (!content || content.inline !== true)) body += images.map(function () { return imageMarker; }).join('');
            field.setValue(body);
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
            if (loading || reading || !title.isValid() || !noteDate.isValid()) return;
            if (!personal.token) { personal.refresh(function (data) { if (data) save(); }); return; }
            loading = true; saveButton.setDisabled(true); status('กำลังบันทึก...');
            var snapshot = {title: title.getValue(), note_date: Ext.util.Format.date(noteDate.getValue(), 'Y-m-d'), body: bodyValue()};
            personal.request('note_save', Ext.apply({note_id: activeId}, snapshot), function (data) {
                loading = false; saveButton.setDisabled(false);
                if (!data) { status('บันทึกไม่สำเร็จ · ข้อความยังอยู่ในหน้าต่างนี้'); return; }
                activeId = data.note_id;
                deleteButton.setDisabled(false);
                dirty = title.getValue() !== snapshot.title || bodyValue() !== snapshot.body
                    || Ext.util.Format.date(noteDate.getValue(), 'Y-m-d') !== snapshot.note_date;
                title.originalValue = snapshot.title;
                var dateParts = snapshot.note_date.split('-');
                noteDate.originalValue = new Date(Number(dateParts[0]), Number(dateParts[1])-1, Number(dateParts[2]));
                status(dirty ? 'บันทึกแล้ว · มีการแก้ไขเพิ่มเติมที่ยังไม่ได้บันทึก' : 'บันทึกแล้ว · เฉพาะบัญชีผู้ใช้ของคุณ');
                personal.refresh(function (state) { if (state) updateList(); });
            });
        }
        function removeNote() {
            if (loading || reading || !activeId) return;
            var id = activeId;
            Ext.Msg.confirm('ลบบันทึก', 'ต้องการลบบันทึกนี้หรือไม่? การแก้ไขที่ยังไม่ได้บันทึกจะถูกลบด้วย', function (answer) {
                if (answer !== 'yes' || loading || reading || activeId !== id) return;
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
                if (loading || reading) return false;
                // Hiding preserves the current draft; saving requires the Save button.
            }, show: function () { field.focus(false, 100); }}
        });
        win.openNote = openNote;
        win.show();
        populate({});
        personal.refresh(function (data) { if (data) { updateList(); if (noteId) openNote(noteId); } });
    };
})();
