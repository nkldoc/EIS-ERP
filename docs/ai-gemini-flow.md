# AI ถามตอบจากคู่มือ EIS-DOCS

หน้า `/supplies/ai/index.html` ตอบคำถามในระบบจัดซื้อ โดยใช้บัญชี Supplies ที่เข้าสู่ระบบอยู่และเรียก Gemini API จาก PHP ฝั่งเซิร์ฟเวอร์

```mermaid
flowchart TD
    A[เข้าสู่ระบบจัดซื้อ] --> B[เปิด AI ถามตอบ]
    B --> C[ตรวจ session และรับ CSRF token]
    C --> D[พิมพ์คำถามและยินยอมส่งข้อมูล]
    D --> E[ส่งคำถามกับคู่มือไป Gemini API ผ่าน PHP]
    E --> F[แสดงคำตอบและคำเตือนให้ตรวจสอบ]
```

## การยืนยันตัวตนและข้อมูล

- API ตรวจ session `NMU_SUPPLIES_SESSID` ผ่าน `public/supplies/conf/config.php` และปฏิเสธคำขอที่ไม่มีผู้ใช้ล็อกอิน
- ผู้ใช้เลือกใช้ session เดิมโดยไม่ส่ง OTP ระบบจึง **ไม่ได้ยืนยันความเป็นเจ้าของกล่องอีเมล** และไม่แสดงสถานะว่า email verified
- คำถามส่งได้เมื่อยินยอมในหน้าเว็บ มี CSRF token จำกัดคำถามไม่เกิน 2,000 ตัวอักษร และจำกัด 6 คำถามต่อนาทีต่อ session
- คำถามและคำตอบไม่ถูกบันทึกในฐานข้อมูล, session หรือ localStorage; แสดงผลในหน้านั้นจนกว่าจะล้างหรือปิดหน้า
- ก่อนส่ง ระบบแจ้งว่าคำถามและข้อความคู่มือจะถูกส่งไปยัง Google Gemini ห้ามใส่ PIN, รหัสผ่าน, ข้อมูลส่วนบุคคล หรือข้อมูลจัดซื้อที่เป็นความลับ
- AI เป็นผู้ช่วยอธิบายคู่มือเท่านั้น ไม่อนุมัติเอกสาร ไม่แก้ไขข้อมูล และไม่เปลี่ยน Workflow

## คู่มือฐานความรู้

แหล่งข้อมูลคือ `D:\EIS-DOCS\docs\manual-production\EIS-DOCS_Production_User_Manual_TH.docx` โดยนำข้อความและตารางเข้าไฟล์ `app/knowledge/supplies-production-user-manual.md` ซึ่งอยู่นอก web root

เมื่อต้องปรับปรุงเนื้อหา ให้รันจาก root ของ EIS-ERP:

```powershell
python scripts\build_supplies_ai_knowledge.py "D:\EIS-DOCS\docs\manual-production\EIS-DOCS_Production_User_Manual_TH.docx"
```

หากคู่มือไม่มีคำตอบ ระบบกำชับให้ Gemini ระบุว่าไม่พบข้อมูลและห้ามเดา โดยให้ผู้ใช้ตรวจคำตอบกับระบบจริงก่อนดำเนินงาน

## ตั้งค่า Gemini API

- ผู้ดูแล Supplies (บัญชี `user_id=1` หรือ `i_type_user=2`) ใส่ key ที่ช่อง **ตั้งค่า Gemini API** ในหน้า AI แล้วกด **บันทึก key บนเซิร์ฟเวอร์** ผู้ใช้ทั่วไปจะไม่เห็นช่องนี้และไม่มีสิทธิ์เปลี่ยน key
- ระบบเก็บ key ใน `storage/security/integration-secrets.json` นอก web root โดยไม่ส่ง key กลับหน้าเว็บ และไม่เก็บใน browser, session, URL หรือ log โฟลเดอร์นี้ไม่ได้เข้ารหัส key: ผู้ดูแลระบบต้องจำกัด NTFS ACL ให้อ่าน/เขียนได้เฉพาะ IIS App Pool identity และผู้ดูแลระบบ ห้ามนำไฟล์นี้เข้า source control หรือสำรองไว้ในที่ไม่ปลอดภัย
- หาก `GEMINI_API_KEY` ถูกกำหนดใน environment ของ PHP/IIS จะเป็นค่าหลักและแก้ไขจากหน้าเว็บไม่ได้; อัปเดตค่าจาก environment แทน
- สร้าง key ใน Google AI Studio แล้วบันทึกผ่านหน้าเว็บขณะล็อกอินเป็นผู้ดูแล ระบบตรวจรูปแบบก่อนบันทึก แต่ยังไม่ตรวจ quota หรือสิทธิ์ของ key; ทดลองถามคำถามหลังบันทึก
- ห้ามใส่ key ใน JavaScript, URL, source control, screenshot หรือแชต
- โมเดลเริ่มต้นคือ `gemini-3.8-flash`; ตั้ง `GEMINI_MODEL` เพื่อเลือกโมเดลอื่นที่เปิดใช้กับ API key นั้น
- IIS/PHP ต้องมี cURL ที่เปิด HTTPS/TLS ได้ และเซิร์ฟเวอร์ต้องเชื่อม `generativelanguage.googleapis.com` ผ่าน HTTPS
- หากยังไม่มี API key, คู่มือ หรือ cURL หน้าเว็บจะแจ้งว่ายังไม่พร้อม และ API จะไม่ส่งคำถาม; ข้อผิดพลาดจาก Google จะแสดงโดยไม่เปิดเผย key
- API key, quota, billing และการอนุญาตส่งข้อมูลให้ Google ต้องจัดการโดยผู้ดูแลระบบของหน่วยงาน
