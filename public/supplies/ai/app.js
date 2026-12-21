(function () {
    'use strict';

    var form = document.getElementById('chat-form');
    var question = document.getElementById('question');
    var consent = document.getElementById('privacy-consent');
    var askButton = document.getElementById('ask');
    var sessionStatus = document.getElementById('session-status');
    var status = document.getElementById('status');
    var answerCard = document.getElementById('answer-card');
    var answerText = document.getElementById('answer-text');
    var keySettings = document.getElementById('key-settings');
    var keyForm = document.getElementById('key-form');
    var apiKeyInput = document.getElementById('api-key');
    var keyStatus = document.getElementById('key-status');
    var keyState = document.getElementById('key-state');
    var csrf = '';
    var ready = false;
    var busy = false;
    var savingKey = false;

    var templates = {
        workflow: 'ช่วยอธิบายวิธีตั้งค่ากลุ่มผู้ลงนามและลำดับ Workflow ตามคู่มือ พร้อมระบุสิ่งที่ควรตรวจสอบก่อนบันทึก',
        template: 'ช่วยสรุปขั้นตอนนำเข้า JSON Template และรายการที่ต้องตรวจสอบก่อนสร้าง PDF ตามคู่มือ',
        pin: 'ช่วยอธิบายวิธีตั้ง PIN ครั้งแรกและแนวทางเมื่อจำ PIN ไม่ได้ตามคู่มือ'
    };

    function updateButton() {
        askButton.disabled = !ready || !consent.checked || !question.value.trim() || busy;
    }

    async function readResponse(response) {
        var data;
        try {
            data = await response.json();
        } catch (error) {
            throw new Error('เซิร์ฟเวอร์ตอบกลับไม่ถูกต้อง กรุณาลองใหม่หรือติดต่อผู้ดูแล');
        }
        if (!response.ok) throw new Error(data.error || 'ไม่สามารถดำเนินการได้ กรุณาลองใหม่');
        return data;
    }

    async function initialize() {
        try {
            var response = await fetch('./api.php', {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json' }
            });
            var data = await readResponse(response);
            csrf = data.csrf;
            ready = data.ready === true;
            keySettings.hidden = data.canManageKey !== true;
            sessionStatus.textContent = data.user && data.user.name
                ? 'เข้าสู่ระบบแล้ว: ' + data.user.name
                : 'เข้าสู่ระบบจัดซื้อแล้ว';
            if (data.canManageKey === true) {
                if (data.keyManagedByEnvironment === true) {
                    keyState.textContent = 'มี API key จาก environment ของเซิร์ฟเวอร์';
                    apiKeyInput.disabled = true;
                    keyForm.querySelector('button[type="submit"]').disabled = true;
                    keyStatus.textContent = 'จัดการ key ผ่าน environment ของเซิร์ฟเวอร์เท่านั้น';
                } else if (data.keyConfigured === true) {
                    keyState.textContent = 'ตั้งค่า API key แล้ว · ไม่แสดง key เพื่อความปลอดภัย';
                } else {
                    keyState.textContent = 'ยังไม่ได้ตั้งค่า API key';
                }
            }
            if (!ready) {
                sessionStatus.textContent += ' · ' + (data.message || 'บริการ AI ยังไม่พร้อมใช้งาน');
            }
        } catch (error) {
            sessionStatus.textContent = error.message;
        }
        updateButton();
    }

    keyForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (savingKey || !csrf || apiKeyInput.disabled || !apiKeyInput.value) return;

        savingKey = true;
        var saveButton = keyForm.querySelector('button[type="submit"]');
        saveButton.disabled = true;
        keyStatus.textContent = 'กำลังบันทึก key บนเซิร์ฟเวอร์…';
        try {
            var response = await fetch('./api.php', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({ action: 'save_key', apiKey: apiKeyInput.value })
            });
            var data = await readResponse(response);
            apiKeyInput.value = '';
            ready = data.ready === true;
            keyState.textContent = data.keyConfigured
                ? 'ตั้งค่า API key แล้ว · ไม่แสดง key เพื่อความปลอดภัย'
                : 'ยังไม่ได้ตั้งค่า API key';
            keyStatus.textContent = data.message || 'บันทึก key แล้ว ลองถามคำถามเพื่อยืนยันว่า key ใช้งานได้';
            if (ready) sessionStatus.textContent = 'เข้าสู่ระบบแล้ว · AI พร้อมใช้งาน';
            updateButton();
        } catch (error) {
            keyStatus.textContent = error.message;
        } finally {
            savingKey = false;
            saveButton.disabled = apiKeyInput.disabled || !apiKeyInput.value;
        }
    });

    document.querySelectorAll('[data-template]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (question.value.trim() && !window.confirm('แทนที่คำถามปัจจุบันด้วยตัวอย่างนี้หรือไม่?')) return;
            question.value = templates[button.getAttribute('data-template')];
            question.focus();
            updateButton();
        });
    });

    question.addEventListener('input', updateButton);
    consent.addEventListener('change', updateButton);
    apiKeyInput.addEventListener('input', function () {
        keyForm.querySelector('button[type="submit"]').disabled = savingKey || apiKeyInput.disabled || !apiKeyInput.value;
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (!ready || !consent.checked || !question.value.trim() || busy) return;

        busy = true;
        updateButton();
        status.textContent = 'กำลังค้นคำตอบจากคู่มือและส่งคำถามไปยัง Gemini…';

        try {
            var response = await fetch('./api.php', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({ question: question.value })
            });
            var data = await readResponse(response);
            answerText.textContent = data.answer;
            answerCard.hidden = false;
            status.textContent = 'ได้รับคำตอบแล้ว โปรดตรวจสอบหัวข้ออ้างอิงและเทียบกับระบบจริง';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            busy = false;
            updateButton();
        }
    });

    document.getElementById('clear').addEventListener('click', function () {
        if ((question.value || answerText.textContent) && !window.confirm('ล้างคำถามและคำตอบในหน้านี้หรือไม่?')) return;
        question.value = '';
        answerText.textContent = '';
        answerCard.hidden = true;
        status.textContent = 'ล้างคำถามและคำตอบแล้ว';
        question.focus();
        updateButton();
    });

    initialize();
}());
