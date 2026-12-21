'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/supplies/ai/app.js', 'utf8');
const elements = new Map();
const calls = [];

function element(id) {
    if (!elements.has(id)) {
        elements.set(id, {
            disabled: false,
            checked: false,
            hidden: false,
            value: '',
            textContent: '',
            listeners: {},
            addEventListener(name, callback) {
                this.listeners[name] = callback;
            },
            querySelector(selector) {
                return selector === 'button[type="submit"]' ? element('save-key') : null;
            },
            focus() {},
        });
    }
    return elements.get(id);
}

const document = {
    getElementById: element,
    querySelectorAll: () => [],
};
const fetch = async (url, options) => {
    calls.push({ url, options });
    return {
        ok: true,
        json: async () => options.method === 'GET'
            ? {
                ready: false,
                message: 'ผู้ดูแลระบบยังไม่ได้ตั้งค่า Gemini API',
                csrf: 'test-token',
                user: { name: 'ผู้ใช้ทดสอบ' },
                canManageKey: true,
                keyConfigured: false,
                keyManagedByEnvironment: false,
            }
            : options.body.includes('"action":"save_key"')
                ? { saved: true, ready: true, keyConfigured: true }
            : { answer: 'อ้างอิงหัวข้อ Workflow ในคู่มือ' },
    };
};

async function run() {
    vm.runInNewContext(source, { document, fetch, window: { confirm: () => true } });
    await new Promise(resolve => setImmediate(resolve));

    assert.equal(calls.length, 1, 'initialization must only load session status');
    assert.equal(calls[0].options.method, 'GET');
    assert.match(element('session-status').textContent, /ผู้ใช้ทดสอบ/);
    assert.equal(element('key-settings').hidden, false);
    assert.match(element('key-state').textContent, /ยังไม่ได้ตั้งค่า/);

    element('api-key').value = 'test-gemini-api-key-0123456789';
    element('api-key').listeners.input();
    assert.equal(element('save-key').disabled, false);
    await element('key-form').listeners.submit({ preventDefault() {} });
    assert.equal(calls.length, 2, 'saving a key must use the authenticated server API');
    assert.equal(calls[1].options.headers['X-CSRF-Token'], 'test-token');
    assert.deepEqual(JSON.parse(calls[1].options.body), {
        action: 'save_key',
        apiKey: 'test-gemini-api-key-0123456789',
    });
    assert.equal(element('api-key').value, '', 'the key must be cleared from the input after saving');
    assert.match(element('key-state').textContent, /ตั้งค่า API key แล้ว/);
    assert.equal(element('ask').disabled, true, 'sending still requires a question and consent');

    element('question').value = 'อธิบาย Workflow';
    element('question').listeners.input();
    assert.equal(element('ask').disabled, true, 'sending requires consent');
    await element('chat-form').listeners.submit({ preventDefault() {} });
    assert.equal(calls.length, 2, 'submitting without consent must not call the API');

    element('privacy-consent').checked = true;
    element('privacy-consent').listeners.change();
    assert.equal(element('ask').disabled, false);

    await element('chat-form').listeners.submit({ preventDefault() {} });
    assert.equal(calls.length, 3, 'one consented question must make one request');
    assert.equal(calls[2].options.method, 'POST');
    assert.equal(calls[2].options.headers['X-CSRF-Token'], 'test-token');
    assert.deepEqual(JSON.parse(calls[2].options.body), { question: 'อธิบาย Workflow' });
    assert.equal(element('answer-text').textContent, 'อ้างอิงหัวข้อ Workflow ในคู่มือ');
    assert.equal(element('answer-card').hidden, false);

    console.log('PASS: supplies AI UI consent and response checks');
}

run().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
