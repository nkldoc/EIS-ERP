const {test} = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const source = fs.readFileSync('public/supplies/js/notebook.js', 'utf8');
function setup() {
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
                : mode === 'note_get' ? {note_id:10,title:'First',note_date:'2026-12-09',body:'Saved body'} : {note_id:11};
            const failed = failSave && mode === 'note_save';
            options.callback({}, !failed, {responseText:JSON.stringify(failed ? {success:false,msg:'Save failed'} : {success:true,data})});
        }}
    };
    vm.runInNewContext(source, {Ext, window:{}, Date, localStorage:{getItem: () => '3'}});
    return {Ext, fields, calls, windows, alerts, fail() {failSave = true;}};
}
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
