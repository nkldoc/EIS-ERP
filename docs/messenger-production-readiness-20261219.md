# เตรียม Messenger ใช้ร่วมกันบน Production — 19 ธันวาคม 2026

เอกสารนี้เป็นแผนก่อนตั้งค่า อ้างอิง source ใน D:\EIS-ERP และ D:\EIS-DOCS พร้อม IP ที่แจ้ง ยังไม่ได้ตรวจหรือแก้ production จริง สถานะในเอกสารเดือนตุลาคมเป็นประวัติ ไม่ใช่ผลตรวจปัจจุบัน

## โครงสร้างเป้าหมาย

| Server | ระบบตาม inventory ที่แจ้ง | บทบาท Messenger / สิ่งต้องยืนยัน |
|---|---|---|
| 10.10.10.6 | EIS-DOCS | Hub กลาง: IIS HTTPS/WSS, Node presence/chat, ประวัติสนทนา และหน้า Admin/Ticket; ยืนยัน IIS application และ private storage จริง |
| 10.10.10.24 | api-eis, procure | ยืนยันว่า Procure หน้าเว็บและ session อยู่ที่นี่หรือเป็น API เท่านั้น; ตรวจ hostname/URL จริงและ PHP token endpoint |
| 10.10.10.2 | EIS, supplies, procure, nmu, nmu_eis, nmu_permission | ตรวจ IIS mapping ว่าระบบใดเปิดใช้งานจริง ระบบใดเป็นฐานข้อมูล/ระบบสิทธิ์; ห้ามถือว่าทุกชื่อเป็น Messenger client |

```text
Browser ที่ login EIS-DOCS / Supplies / Procure / NMU-EIS
  |-- HTTPS -> เว็บของระบบนั้น -> ตรวจ session -> ออก token
  `-- WSS + token -> doc-eis.nmu.ac.th:443/eis-docs/presence
                      -> IIS บน 10.10.10.6
                      -> HTTP/WS 127.0.0.1:4003/presence
                      -> Node -> private storage เดิม
```

Browser ของผู้ใช้ต้องเข้า Hub พอร์ต 443 ได้ด้วย ไม่ใช่เพียง server ติดต่อกันได้ ไม่จำเป็นต้องเปิด Node 4003 ข้ามเครื่องตามโครงสร้างนี้ ตรวจ binding จริงของ Node/Firewall ก่อนใช้ production

Source รองรับ identity `EIS-DOCS`, `SUPPLIES`, `PROCURE`, `NMU-EIS` ยังไม่มีหลักฐานว่า `api-eis`, `nmu`, `nmu_permission` เป็น identity เพิ่มเติม ชื่อระบบ/ฐานข้อมูลไม่ควรถูกเพิ่มเป็น identity โดยอัตโนมัติ

## ข้อมูลและไฟล์ต้องเตรียม

1. ทำ inventory ต่อ IIS application: IP, hostname HTTPS, physical path, App Pool identity, token URL, รุ่น JS/PHP และผู้ดูแล โดยเฉพาะ Procure ที่มีทั้ง .2 และ .24 ต้องชี้ว่าตัวใด active หรือใช้คู่กัน
2. Hub ใช้ `EIS_PRESENCE_SERVER_CONFIG` หรือ `app/services/presence/server.config.json`: ตรวจ `directory`, `transport=http`, `port=4003`, `origins` ให้ตรง production จริง IIS จบ TLS และ proxy ไป Node
3. แต่ละเว็บตรวจ `EIS_PRESENCE_CONFIG`, `EIS_DOCS_PRESENCE_DIR`, `EIS_PRESENCE_WS_URL` และ config ของระบบนั้น URL เป้าหมายเดิมคือ `wss://doc-eis.nmu.ac.th/eis-docs/presence` ห้ามนำค่า dev มาแทน
4. เตรียม secret แยกตามระบบ: `eis-docs.secret`, `supplies.secret`, `procure.secret`, `nmu-eis.secret` PHP ผู้ออก token และ Node ต้องใช้ค่าตรงกันสำหรับระบบเดียวกัน เก็บนอก web root; แต่ละ app อ่านเฉพาะ secret ที่จำเป็น จัดส่งผ่านช่องทางผู้ดูแลที่ปลอดภัย ห้ามใส่ Git/เอกสาร/console
5. Path `D:\...` บนแต่ละ server เป็นคนละดิสก์ แม้ชื่อเหมือนกัน ต้องเลือกและบันทึกว่าจะใช้สำเนา secret ที่ควบคุมให้ตรงกันหรือ private share ที่กำหนด ACL ชัดเจน ประวัติ chat ให้อยู่ Hub เดิม ไม่สร้าง storage ว่างแทน
6. Backup private storage ทั้งชุด, config และ IIS configuration ก่อนเปลี่ยน รุ่นเก่าอาจอ่าน conversation รุ่นใหม่ไม่ได้ การ rollback ต้องจับคู่ service กับ storage snapshot ที่เข้ากัน
7. ตรวจ DNS/certificate, เวลาทั้งสามเครื่อง, IIS URL Rewrite + ARR + WebSocket Protocol, origin allowlist และสิทธิ์ PHP อ่าน secret / Node อ่านเขียน storage ด้วย service account จริง

Procure/Supplies ใน ERP ใช้ `access/presence-token.php` ส่วน NMU-EIS release มี `access/messenger-token.php` ต้องยืนยัน URL ตาม deployment จริง โดยเฉพาะ redirect และ extensionless route

## Script ตรวจสอบก่อน setting

ไฟล์ `scripts/Test-MessengerReadiness.ps1` อ่านอย่างเดียว ตรวจ TCP 443 ทั้งสาม IP, DNS Hub, WSS upgrade แยกแต่ละ Origin และตรวจ local backend เมื่อเลือก Hub ไม่ส่ง token หรือแสดง secret Exit 1 เมื่อมี FAIL; INFO/SKIP ยังไม่ถือว่าระบบพร้อมทั้งหมด TCP ที่ fail อาจเป็นเพราะเครื่องนั้นไม่ได้ให้บริการ HTTPS ต้องเทียบ inventory ก่อนตัดสิน

รันจากเครื่องผู้ใช้และ application servers โดยเปลี่ยน path ตามที่คัดลอกจริง:

```powershell
& 'D:\EIS-ERP\scripts\Test-MessengerReadiness.ps1' -Role Client

# บน .6 เท่านั้น: ใช้ private path จริง และระบุเฉพาะระบบที่จะเปิดใช้
& 'D:\EIS-ERP\scripts\Test-MessengerReadiness.ps1' -Role Hub -PrivateDirectory '<PRIVATE_DIRECTORY>' -Systems eis-docs,supplies,procure,nmu-eis

# บน .2 / .24: ตรวจ secret ของแอปที่เครื่องนั้นออก token จริง
& 'D:\EIS-ERP\scripts\Test-MessengerReadiness.ps1' -Role Application -PrivateDirectory '<PRIVATE_DIRECTORY>' -Systems procure
```

เพิ่ม `-Origins` ตาม origin หน้าเว็บจริง เช่น `-Origins 'https://doc-eis.nmu.ac.th','https://eis.nmu.ac.th','https://<API_EIS_HOST>'` ต้องแทน placeholder ก่อนรัน การผ่าน upgrade ไม่ได้ยืนยันการออก token/สิทธิ์/การส่งข้อความ และการเปิดไฟล์ได้จากบัญชีผู้รันไม่ยืนยันว่า App Pool อ่านได้

## ลำดับแก้ไขหลังได้ผลตรวจ

| อาการ | ขั้นตอนแก้ที่เตรียมไว้ |
|---|---|
| DNS/TCP/TLS ไม่ผ่าน | แก้ hostname, routing, certificate chain/expiry หรือ firewall ตามจุดที่ล้มเหลวก่อน |
| Local health ไม่ผ่าน | ตรวจ process/task, Node config, transport, port, storage ACL/log ก่อนแตะ IIS |
| Local health ผ่าน แต่ WSS 404 | ตรวจ application/path และ rewrite proxy ไป `/presence`; มีสคริปต์ repair เดิมด้านล่าง |
| WSS 502/503 หรือ Origin ไม่ผ่าน | ตรวจ backend/ARR/WebSocket และ allowlist ของ hostname หน้าเว็บจริง |
| WSS ผ่านแต่ authentication ไม่ผ่าน | ตรวจ token ขณะ login, identity, secret ที่ตรงกัน, clock และ session หมดอายุ; ห้ามบันทึก token ลงรายงาน |
| ต่อได้แต่ข้อความ/ประวัติผิด | ตรวจ client/server version และ private storage เดิมก่อน restart/rollback |

สคริปต์เดิมใน D:\EIS-DOCS:

- `scripts/Test-ProductionMessenger.ps1`: ตรวจ local backend + WSS + IIS บน Hub
- `scripts/Repair-ProductionMessengerProxy.ps1`: **เปลี่ยน IIS/เว็บจริง** มี backup และตรวจ backend ก่อนแก้ ต้องตรวจ ApplicationName และ physical path ให้ตรงก่อนรัน ใช้ Administrator บน .6
- `app/services/presence/production-control.ps1` และ `run-production.ps1`: ตรวจวิธีควบคุม service เดิมก่อนใช้ ห้ามเริ่ม Node ซ้ำหรือเรียก setup สร้าง secret ใหม่ทับชุดเดิม

คำสั่ง repair สำหรับขั้น setting ภายหลัง ไม่ได้รันในงานเตรียมนี้:

```powershell
& 'D:\EIS-DOCS\scripts\Repair-ProductionMessengerProxy.ps1' -ApplicationName 'doc-eis.nmu.ac.th/eis-docs'
& 'D:\EIS-DOCS\scripts\Test-ProductionMessenger.ps1' -ApplicationName 'doc-eis.nmu.ac.th/eis-docs'
```

Repair เดิมเปลี่ยน ARR proxy ระดับ server และ WebSocket ของ application; ถ้าล้มเหลวจะคืน web.config แต่ไม่คืน IIS ระดับ server โดยอัตโนมัติ ต้องเก็บชื่อ IIS backup และประเมินผลต่อเว็บร่วมก่อนใช้งาน

## เกณฑ์จบ setting

- Local health เป็น ok; WSS upgrade ผ่านจากทุก origin ที่ใช้งานจริง
- Login แต่ละระบบแล้วได้รับ authenticated; ผู้ใช้ทั่วไปไม่ได้สิทธิ์ Admin
- ทดสอบส่ง/รับข้อความและรูป, Ticket ข้ามระบบ, Admin ตอบ, offline/reconnect และ unread
- Logout/หมด session แล้ว Messenger สิ้นสิทธิ์; restart ผ่าน service เดิมแล้วประวัติยังอยู่
- บันทึก IP/hostname/path/version/account ที่ยืนยันแล้วและผลตรวจ ไม่แนบ secret/token

ขั้นถัดไปคือรัน diagnostics บน .6, .24, .2 และเครื่องผู้ใช้ แล้วเติม inventory URL/physical path/role ที่ยังไม่ยืนยัน ก่อนเริ่ม setting ไม่ต้องรัน SQL migration สำหรับแผน reconnect นี้
