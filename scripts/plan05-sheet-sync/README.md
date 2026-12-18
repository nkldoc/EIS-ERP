# ซิงก์สถานะแผน 05 ไปชีต Google

ซิงก์คอลัมน์ "ฝ่ายพัสดุรับเรื่อง" ของแผน 05 ในชีตให้ตรงกับระบบ (จองเงินแล้ว = ได้รับเรื่องแล้ว) ครอบคลุมเฉพาะแผน 05

## ติดตั้ง (ครั้งเดียว)
1. เปิดชีต > ส่วนขยาย > Apps Script วางโค้ดจาก `Plan05SheetSync.gs`
2. Project Settings > Script properties เพิ่ม `SYNC_SECRET` (ยาวอย่างน้อย 16 ตัว)
3. Deploy > New deployment > Web app (Execute as: Me, Access: Anyone) แล้วคัดลอก URL `/exec`
4. สร้าง `storage/secrets/plan05-sheet-sync.json` (ไม่อยู่ใน git) ตามตัวอย่างหัวไฟล์ `sync_plan05_status.php`

## ใช้
- ดูผลต่าง: `php scripts/plan05-sheet-sync/sync_plan05_status.php`
- เขียนชีตจริง: เติม `--apply`
- ตั้งเวลา: Windows Task Scheduler รัน `--apply` ทุก 10 นาที
- ใกล้เรียลไทม์ (~5-10 วินาที): `--watch-api` ถาม `bi/api/List_Plan05Fingerprint` (คิวรีเบา) ทุก `watch_interval` วินาที แล้วซิงก์เต็มเฉพาะตอนข้อมูลเปลี่ยน + เทียบเต็มทุก 10 นาที ไม่ต้องต่อฐานข้อมูลตรง (ต้องขึ้นไฟล์ API นี้บน server ก่อน)
- `--watch` แบบเดิมต่อฐานข้อมูลตรง (ต้องตั้ง `db` ในไฟล์ตั้งค่า) ใช้เฉพาะเครื่องที่ต่อฐานของ server ได้ ห้ามชี้ฐาน dev กับชีตจริง

## กติกาและความปลอดภัย
- เขียนเฉพาะ "ยังไม่ได้รับเรื่อง" <-> "ได้รับเรื่องแล้ว" ของแผนที่มี PR ใช้งานอยู่ ตามผลจองเงิน
- ไม่แตะ "อยู่ระหว่างดำเนินการ", ยกเลิก หรือแผนที่ไม่มี PR
- Apps Script เขียนเมื่อค่าปัจจุบันตรงกับที่ฝั่ง EIS อ่านไว้เท่านั้น (กันทับการแก้ด้วยมือ)
- ส่งออกแค่รหัสแผนกับสถานะ ไม่มียอดเงิน

## ชีตแผน 06 (ซิงก์สถานะเหมือนแผน 05)
กติกาเดียวกับ 05 ทุกข้อ ต่างที่ชีตและคอลัมน์: อ่านรหัสแผนจากคอลัมน์ "รหัสหน่วยงาน" (06-xxx-...) และเขียนเฉพาะคอลัมน์ "สถานะการดำเนินงาน"
1. เปิดชีต 06 > ส่วนขยาย > Apps Script วางโค้ดจาก `Plan06SheetSync.gs` (ถ้าแท็บไม่ใช่ gid=0 แก้ `SHEET_GID`)
2. Script properties เพิ่ม `SYNC_SECRET` (ยาวอย่างน้อย 16 ตัว) > Deploy > Web app (Execute as: Me, Access: Anyone) คัดลอก URL `/exec`
   (ต้อง deploy ด้วยบัญชีที่เป็นเจ้าของ/มีสิทธิ์แก้ชีต และบัญชี @nmu.ac.th ตามที่ทำกับชีต 05)
3. สร้าง `storage/secrets/plan06-sheet-sync.json` (ไม่อยู่ใน git) เหมือนไฟล์ของ 05 แต่เพิ่ม
   `"plan_prefix": "06-"` และ `"not_received_text": "ยังไม่ได้รับเรื่อง"` (ตัวสะกดที่ชีต 06 ใช้) ชี้ api_url ไป server จริง
4. ดูผลต่างก่อน: `php scripts/plan05-sheet-sync/sync_plan05_status.php --config=storage/secrets/plan06-sheet-sync.json`
   เขียนจริง: เติม `--apply`; ใกล้เรียลไทม์: `--watch-api` (log: storage/logs/plan06-sheet-sync.log)
5. ต้องให้ server มีโค้ดใหม่ก่อน (List_Budget_Procurement_ByAsset รองรับ `plan_prefix=06-` และ List_Plan05Fingerprint รองรับ `plan_prefix=06-`)
