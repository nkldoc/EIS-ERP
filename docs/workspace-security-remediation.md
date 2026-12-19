# สรุปการแก้ไขช่องโหว่ supplies และ procure
checklist document : https://drive.google.com/drive/folders/1QYSEFKzEiyBJiwL4orZosg9LeJClZsPS
ดำเนินการแก้ไขในเครื่องเมื่อวันที่ 19 ธันวาคม 2026 ระหว่างตรวจสอบไม่ได้ทำ deployment
แก้ไขข้อมูลในฐานข้อมูล ส่งอีเมล หรือส่งข้อความผ่าน Webhook

## รายการแก้ไข

| ช่องโหว่ | วิธีแก้ไข |
| --- | --- |
| procure C1 | การเข้าสู่ระบบผ่าน Portal ตรวจสอบ Session ของ NMU_permission สิทธิ์เข้า procure สถานะบัญชีกลาง และ username ที่ตรงกัน โดยรับเฉพาะบัญชีปลายทางที่เปิดใช้งาน จุดรับ Session เดิมเรียกใช้ตัวตรวจสอบเดียวกัน การสลับผู้ใช้โดยแอดมินต้องผ่าน endpoint ที่ตรวจตัวตนแล้ว ใช้ POST และตรวจ CSRF พร้อมนำส่วนแสดงรายละเอียด config ต่อบุคคลทั่วไปออก |
| procure C3 | config ในเครื่องเรียก Guard กลางหลังตรวจ Session หมดอายุ เปิดให้เข้าถึงโดยไม่มี Session เฉพาะหน้าเข้าสู่ระบบและ login endpoint ที่มีการตรวจตัวตนตามรายการที่กำหนด จุดอื่นที่ใช้ config จะตอบ JSON พร้อม HTTP 401 หากไม่มี Session ผู้ใช้ |
| ทั้งสองระบบ C4 | ลบโฟลเดอร์ SQL Console และไฟล์ภายในของทั้งสองระบบ |
| procure C5 | การนำเข้าข้อมูลธนาคารรับ CSV ขนาดไม่เกิน 10 MiB ตรวจสอบสถานะอัปโหลด เนื้อหา ชื่อไฟล์ และจำนวนคอลัมน์ จากนั้นอ่านไฟล์ชั่วคราวของ PHP โดยไม่บันทึกลงโฟลเดอร์อัปโหลดที่เข้าถึงผ่านเว็บได้ |
| procure H1 | ย้ายรหัสผ่าน SMTP ไปยัง config ส่วนตัวสำหรับ runtime และรองรับการกำหนดค่าทับผ่าน environment variable ลบตัวอย่าง OAuth และแก้การอ้างอิง Composer autoloader ที่ไม่มีอยู่ โดยใช้ PHPMailer classes ที่มีในโครงการ |
| procure H2 | ลบโฟลเดอร์ Java bridge/debugger ส่วนหน้าตัวอย่าง Session เดิมตอบ HTTP 410 |
| procure M8 | จำกัด PDF วางบิลที่ 50 MiB และ multipart request ที่ 51 MiB กำหนด input/execution timeout เป็น 120 วินาที โดยปรับ PHP ข้อจำกัดของ IIS endpoint และ JavaScript ให้ตรงกัน |
| supplies C1 | บังคับตรวจ SSO แม้ปิด Presence โดยทั้งสองระบบใช้ตัวตรวจสอบร่วมกัน |
| supplies C5 | การอัปโหลดเอกสารต้องเข้าสู่ระบบ ใช้ POST และตรวจ CSRF รับเฉพาะ PDF ไม่เกิน 50 MiB ตรวจส่วนประกอบชื่อโฟลเดอร์ PR ตรวจเอกสารกับ PR และสิทธิ์ของเจ้าของ หน่วยงาน หรือแอดมินกลางผ่าน SQL ตรวจว่า Path อยู่ภายในโฟลเดอร์ที่กำหนด สร้างไฟล์โดยไม่เขียนทับไฟล์เดิม และลบไฟล์ที่บันทึกไม่สำเร็จ |
| supplies H1 | นำข้อมูลลับ Google Chat/LINE ที่ฝังในโค้ดและ wildcard CORS ออก อ่านข้อมูลลับสำหรับการแจ้งเตือนจากพื้นที่ส่วนตัว โดยยังไม่ได้เพิกถอน Token กับผู้ให้บริการ |
| supplies H4 | ระบุคอลัมน์ผู้ใช้ใน SELECT และ JSON อย่างชัดเจน โดยไม่มี c_password และบังคับเข้าสู่ระบบก่อนเรียกใช้ |
| supplies H5 | นำการสร้างรหัสแอดมินชั่วคราวแบบเดิมและการเปิดเผยรหัสในหน้าเว็บออก การทำงานสำคัญที่ใช้ OTP ต้องตรวจสิทธิ์แอดมินฝั่งเซิร์ฟเวอร์ ใช้ POST และตรวจ CSRF ใน Controller ทั้งสองไฟล์ ใช้ random_int กำหนดอายุ OTP ใน Session เป็น 5 นาที และยกเลิกรหัสเมื่อกรอกผิด |

## การตั้งค่าในเครื่องและการนำขึ้นใช้งาน

ไฟล์ `public/procure/conf/config.php` และ `public/supplies/conf/config.php`
ถูกกำหนดให้ Git ไม่ติดตามผ่าน .gitignore ทั้งสองไฟล์ได้รับการแก้ไขในเครื่องแล้ว
แต่การทำ deployment ผ่าน Git เพียงอย่างเดียวจะไม่นำการแก้ไขสองไฟล์นี้ไปด้วย

ใน config ของ procure หลังตรวจ Session timeout และต่ออายุ Cookie ให้เรียก:

```php
require_once dirname(__DIR__, 3) . '/app/WorkspaceSecurity.php';
WorkspaceSecurity::guardProcure((string)($_SERVER['SCRIPT_FILENAME'] ?? ''), dirname(__DIR__));
```

Path เก็บ Session ของ procure รองรับ `EIS_PROCURE_SESSION_DIR` โดยมีค่าเริ่มต้นเป็น
`storage/sessions/procure` และเปิด strict session mode ก่อนเรียก session_start
ส่วน config ของ supplies ให้นำบล็อก `MY_SECRET_SALT` และการสร้างรหัสตามช่วงเวลาออกทั้งหมด
แล้วเรียก `app/WorkspaceSecurity.php` แทน นำ Helper ที่ Git ติดตามและไฟล์ที่เรียกใช้ซึ่งแก้ไขแล้ว
ขึ้นใช้งานพร้อมกัน โดยคงค่า config อื่นของเว็บไซต์ไว้

ข้อมูลลับเดิมสำหรับเชื่อมต่อบริการภายนอกถูกคัดลอกในเครื่องไปยังไฟล์ส่วนตัว
`storage/security/integration-secrets.json` ซึ่งอยู่นอก public และ Git ไม่ติดตาม
โดยไม่ได้แสดงค่าข้อมูลลับ ต้องจำกัดสิทธิ์เข้าถึงไฟล์นี้และจัดเตรียมแยกต่างหากเมื่อนำไปใช้บนเซิร์ฟเวอร์อื่น
สามารถกำหนดค่าทับด้วย environment variable ต่อไปนี้:

- `EIS_SMTP_PASSWORD`
- `EIS_GOOGLE_CHAT_TEST_WEBHOOK`
- `EIS_GOOGLE_CHAT_FINANCE_WEBHOOK`
- `EIS_GOOGLE_CHAT_ACCOUNTING_WEBHOOK`
- `EIS_GOOGLE_CHAT_PO_APPROVE_WEBHOOK`

ข้อมูลลับที่เคย commit ต้องเปลี่ยนหรือเพิกถอนกับผู้ให้บริการ การย้ายค่าปัจจุบันไปเก็บที่อื่น
ไม่ได้ทำให้สำเนาในประวัติ Git ใช้งานไม่ได้ ระบบส่งข้อความเฉพาะ Google Chat Webhook URL
ที่ตั้งค่าไว้และใช้ HTTPS โดยไม่นำ LINE Token เดิมมาใช้เป็น Google Chat URL
หากไม่มี config ที่จำเป็น ระบบจะปฏิเสธการทำงานนั้นตามหลัก fail closed

เมื่อนำขึ้นใช้งาน ต้องนำรายการลบไฟล์ไปด้วย เพื่อให้ไฟล์เดิมถูกลบออกจากเซิร์ฟเวอร์ปลายทาง
PHP อาจเก็บ Cache ของ .user.ini จึงต้องตรวจค่าที่ IIS ใช้งานจริงหลังนำขึ้นระบบ
ไฟล์ PDF วางบิลที่ใหญ่กว่า 50 MiB ต้องแบ่งไฟล์หรือบีบอัดก่อนอัปโหลด

## ผลการทดสอบ

- ตรวจ PHP lint และ JavaScript syntax ของโค้ดที่แก้ไข ผ่านทั้งหมด 34 ไฟล์
- `php -n tests/supplies-sso-test.php`: ผ่าน 61 กรณี ครอบคลุมสิทธิ์ supplies/procure
  ตัวตนไม่ตรงกัน ไม่มี Cookie และการรักษา Session เดิม
- `node tests/workspace-security-http-test.cjs`: ผ่าน 56 กรณี HTTP โดยส่ง multipart request จริง
  และใช้โค้ด login/upload/import จริงร่วมกับ Database Fixture ที่แยกจากฐานข้อมูลจริง
  รวมถึงทดสอบ Guard ใน config ของ procure ที่อยู่ในเครื่องและ idle timeout
  โดยไม่ใช้ฐานข้อมูลจริงหรือข้อมูลลับสำหรับบริการภายนอก
- Regression Script เดิมสำหรับ portal-entry, dashboard-session, session-activity,
  checking-session renewal, billing-upload, admin UI และ admin-save ที่แยกสภาพแวดล้อม ผ่านทั้งหมด

ยังต้องตรวจสอบการเชื่อมต่อ SQL Server จริง ขั้นตอนใช้งานผ่าน Browser หลังเข้าสู่ระบบ
ข้อจำกัดที่ IIS ใช้งานจริง สิทธิ์เข้าถึงไฟล์บน Production และการส่งข้อความแจ้งเตือนภายนอก
บนเซิร์ฟเวอร์ปลายทาง การผ่านการทดสอบแบบแยกสภาพแวดล้อมไม่ได้ยืนยันว่าทดสอบครบทุกขั้นตอนบนระบบจริงแล้ว
