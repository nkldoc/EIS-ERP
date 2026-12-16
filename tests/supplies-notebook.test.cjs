const {test} = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync('public/supplies/js/notebook.js', 'utf8');
// Set TEST_NOTE_DOM to a jsdom module path to run the native DOM/caret regression.
const JSDOM = process.env.TEST_NOTE_DOM ? require(process.env.TEST_NOTE_DOM).JSDOM : null;
function setup(savedBody = 'Saved body') {
    const components = {}, fields = [], calls = [], windows = [], alerts = [];
    let failSave = false;
    function Field(config) {
        Object.assign(this, config); this.value = config.value || ''; this.originalValue = this.value;
        this.getValue = () => this.value;
        this.setValue = value => {this.value = value;};
        this.isDirty = () => String(this.value) !== String(this.originalValue);
        this.isValid = () => config.allowBlank !== false || !!this.value;
        this.clearValue = () => {this.value = '';}; this.focus = () => {};
        fields.push(this); if (config.id) components[config.id] = this;
    }
    const Ext = {
        getCmp: id => components[id], apply: (target, data) => Object.assign(target, data),
        each: (list, fn) => list.forEach(fn), decode: JSON.parse,
        XTemplate: function () {}, form: {TextField: Field, DateField: Field, TextArea: Field, ComboBox: Field},
        data: {ArrayStore: function () { this.loadData = rows => {this.rows = rows;}; }},
        util: {Format: {date: d => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`}},
        getBody: () => ({getViewSize: () => ({width:1200,height:900})}),
        Button: function (config) {Object.assign(this, config); this.setDisabled = value => {this.disabled = value;};},
        Window: function (config) {
            Object.assign(this, config); components[config.id] = this; windows.push(this);
            this.show = () => {}; this.toFront = () => {}; this.hide = () => {};
            for (const item of config.bbar) if (item.id) components[item.id] = {setText: text => {this.status = text;}};
        },
        Msg: {alert: (title, message) => alerts.push(message), confirm: (title, message, cb) => cb('yes')},
        Ajax: {request(options) {
            calls.push(options);
            const mode = options.params.mode;
            let data = mode === 'state' ? {csrf_token:'token', notes:[{note_id:10,title:'First',note_date:'2026-12-09'}], favorites:[]}
                : mode === 'note_get' ? {note_id:10,title:'First',note_date:'2026-12-09',body:savedBody} : {note_id:11};
            const failed = failSave && mode === 'note_save';
            options.callback({}, !failed, {responseText:JSON.stringify(failed ? {success:false,msg:'Save failed'} : {success:true,data})});
        }}
    };
    const imageData = 'data:image/jpeg;base64,aGVsbG8=';
    const dom = JSDOM ? new JSDOM('<div><textarea></textarea></div>') : null;
    if (dom) dom.window.HTMLCanvasElement.prototype.getContext = () => ({fillRect() {}, drawImage() {}});
    if (dom) dom.window.HTMLCanvasElement.prototype.toDataURL = () => imageData;
    vm.runInNewContext(source, {Ext, window:dom ? dom.window : {}, Date, localStorage:{getItem: () => '3'},
        FileReader: function () { this.readAsDataURL = () => {this.result = imageData; this.onload();}; },
        Image: function () {this.width = 2000; this.height = 1000; Object.defineProperty(this, 'src', {set: () => this.onload()});},
        document: dom ? dom.window.document : {createElement: tag => tag === 'canvas'
            ? {getContext: () => ({fillRect() {}, drawImage() {}}), toDataURL: () => imageData}
            : {children: [], setAttribute() {}, appendChild(child) {this.children.push(child);}}}
    });
    return {Ext, fields, calls, windows, alerts, components, dom, fail() {failSave = true;}};
}

test('Clipboard thumbnail stays at the caret between text after saving and reopening', {skip: !JSDOM}, () => {
    const s = setup(); s.Ext.openSuppliesNotebook();
    s.fields[0].setValue('Image note'); s.fields[2].setValue('Caption');
    function mount(state) {
        const input = state.fields[2]; input.el = {dom: state.dom.window.document.querySelector('textarea')};
        input.listeners.afterrender(input);
        return state.dom.window.document.querySelector('[contenteditable], .supplies-notebook-editor');
    }
    const editor = mount(s), selection = s.dom.window.getSelection(), range = s.dom.window.document.createRange();
    range.setStart(editor.firstChild, 3); range.collapse(true); selection.addRange(range);
    const event = new s.dom.window.Event('paste', {cancelable:true});
    Object.defineProperty(event, 'clipboardData', {value: {items: [{kind:'file', type:'image/png', getAsFile: () => ({size:100})}]}});
    editor.dispatchEvent(event);
    assert.equal(event.defaultPrevented, true);
    assert.match(editor.querySelector('img').src, /^data:image\/jpeg/);
    assert.equal(editor.firstChild.nodeValue, 'Cap');
    assert.equal(editor.lastChild.nodeValue, 'tion');
    s.windows[0].bbar[2].handler();
    const body = s.calls.find(c => c.params.mode === 'note_save').params.body;
    const content = JSON.parse(body.split('\n').slice(1).join('\n'));
    assert.equal(content.text, 'Cap\uFFFCtion'); assert.equal(content.images.length, 1);
    assert.equal(content.inline, true);
    const reopened = setup(body); reopened.Ext.openSuppliesNotebook(10);
    const restored = mount(reopened);
    assert.equal(restored.querySelectorAll('img').length, 1);
    assert.equal(reopened.fields[2].getValue(), 'Cap\uFFFCtion');
    reopened.windows[0].bbar[2].handler();
    assert.equal(reopened.calls.find(c => c.params.mode === 'note_save').params.body, body);
    restored.querySelector('img').onclick();
    assert.equal(reopened.windows.length, 2, 'click opens the full image viewer');
    assert.match(reopened.windows[1].items[0].autoEl.src, /^data:image\/jpeg/);
    const caption = reopened.windows[1].bbar[1];
    caption.setValue('Explanation'); reopened.windows[1].listeners.beforeclose();
    reopened.windows[0].bbar[2].handler();
    const withCaption = reopened.calls.filter(c => c.params.mode === 'note_save').at(-1).params.body;
    assert.equal(JSON.parse(withCaption.split('\n').slice(1).join('\n')).images[0].caption, 'Explanation');
    restored.querySelector('img').remove();
    reopened.windows[0].bbar[2].handler();
    assert.equal(reopened.calls.filter(c => c.params.mode === 'note_save').at(-1).params.body, 'Caption', 'deleting thumbnail removes attachment');
    const plainPaste = new reopened.dom.window.Event('paste', {cancelable:true});
    Object.defineProperty(plainPaste, 'clipboardData', {value: {items: [], getData: () => '<img src=x onerror=alert(1)>'}});
    restored.dispatchEvent(plainPaste);
    assert.equal(restored.querySelectorAll('img').length, 0, 'HTML clipboard is inserted as plain text');
});

test('Legacy image notes retain text, image and caption in the inline editor', {skip: !JSDOM}, () => {
    const legacy = 'EIS-NOTE-IMAGES/1\n' + JSON.stringify({text:'Old note', images:[{src:'data:image/png;base64,YQ==',caption:'Old caption'}]});
    const s = setup(legacy); s.Ext.openSuppliesNotebook(10);
    const input = s.fields[2]; input.el = {dom:s.dom.window.document.querySelector('textarea')}; input.listeners.afterrender(input);
    assert.equal(input.getValue(), 'Old note\uFFFC');
    s.windows[0].bbar[2].handler();
    const body = s.calls.find(c => c.params.mode === 'note_save').params.body;
    assert.equal(JSON.parse(body.split('\n').slice(1).join('\n')).images[0].caption, 'Old caption');
});
test('Delete posts owner-scoped ID with CSRF and clears the editor', () => {
    const s = setup(); s.Ext.openSuppliesNotebook(10);
    s.windows[0].bbar[3].handler();
    const request = s.calls.find(c => c.params.mode === 'note_delete');
    assert.equal(request.method, 'POST'); assert.equal(request.params.note_id, 10);
    assert.equal(request.params.csrf_token, 'token'); assert.equal(request.params.user_id, undefined);
    assert.equal(s.fields[2].getValue(), '');
    assert.equal(s.windows[0].bbar[3].disabled, true);
});

test('Save sends a separate named, dated note with CSRF and no posted owner', () => {
    const s = setup(); s.Ext.openSuppliesNotebook();
    s.fields[0].setValue('My note'); s.fields[1].setValue(new Date(2026,11,9)); s.fields[2].setValue('Body');
    s.windows[0].bbar[2].handler();
    const save = s.calls.find(c => c.params.mode === 'note_save');
    assert.equal(save.method, 'POST'); assert.equal(save.params.note_id, 0);
    assert.equal(save.params.title, 'My note'); assert.equal(save.params.note_date, '2026-12-09');
    assert.equal(save.params.csrf_token, 'token'); assert.equal(save.params.user_id, undefined);
    s.windows[0].bbar[2].handler();
    assert.equal(s.calls.filter(c => c.params.mode === 'note_save')[1].params.note_id, 11);
});
test('Selecting a saved item opens its body and reuses the window', () => {
    const s = setup(); s.Ext.openSuppliesNotebook(10);
    assert.equal(s.fields[2].getValue(), 'Saved body');
    s.Ext.openSuppliesNotebook(10); assert.equal(s.windows.length, 1);
    assert.equal(s.calls.filter(c => c.params.mode === 'note_get').length, 1);
});
test('Failed database save keeps the draft and allows retry', () => {
    const s = setup(); s.Ext.openSuppliesNotebook(); s.fail();
    s.fields[0].setValue('Draft'); s.fields[2].setValue('Keep this');
    s.windows[0].bbar[2].handler();
    assert.equal(s.fields[2].getValue(), 'Keep this'); assert.equal(s.windows[0].bbar[2].disabled, false);
    assert.equal(s.alerts[0], 'Save failed');
});
