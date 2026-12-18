# Data dictionary ภาษาไทย: JSON สรุปรับของยาและเวชภัณฑ์

เอกสารนี้อธิบาย JSON/FormData ที่แสดงหลังเลือกรายการจาก grid ตรวจรับยาและเวชภัณฑ์ โดยอ้างอิงการจับคู่ฟิลด์ใน `public/api-eis/procure/classes/ErpSimulatorLookup.php`

โครงสร้าง JSON เป็น `{ "data": [...] }` แต่ละสมาชิกคือรายการรับของหนึ่งรายการ เลข IR เดียวอาจมีหลายรายการรับของ ชื่อใน FormData ใช้รูปแบบ `data[0][ชื่อฟิลด์]` โดยเลข 0 เป็นลำดับสมาชิก เริ่มนับจากศูนย์

| ฟิลด์ | ความหมายภาษาไทย | ชนิดข้อมูล JSON | แหล่งข้อมูล |
| --- | --- | --- | --- |
| `f_period_amt` | จำนวนเงินของงวดตามใบสั่งซื้อ/สัญญา หน่วยบาท | number หรือ null; จำนวนเงินทศนิยม 2 ตำแหน่ง | `sp_tor_period_bill.f_period_amt` |
| `i_period` | งวดที่ ใช้รวมรายการที่อยู่ในงวดเดียวกัน | integer หรือ null; ตามข้อกำหนดเป็นข้อมูลบังคับ | `sp_tor_period_bill.i_period` |
| `i_period_sub` | เลขงวดหรือเลขอ้างอิงย่อยของงวด เก็บเป็นข้อความเพื่อรักษาเลขศูนย์นำหน้า เช่น `01` | string หรือ null | `sp_tor_period_bill.c_doc_ref` |
| `c_doc_ref` | เลขใบแจ้งหนี้/ใบส่งของของรายการรับของ | string หรือ null | `sp_tor_period_bill_receive.c_receive_code` |
| `c_arrive_code` | เลขรับเข้าคลังที่ส่งมาจาก ERP | string หรือ null | `sp_tor_period_bill_receive.c_erp_stock_code` |
| `date_done` | วันที่รับของ | string วันที่ หรือ null | `sp_tor_period_bill_receive.d_receive_date` |
| `d_checking` | วันที่ตรวจรับที่ได้รับจากข้อมูลนำเข้า | string วันที่ หรือ null | `sp_tor_period_bill_receive.d_checking_import` |
| `pr_id` | รหัส PR ต้นทางของ ERP | string หรือ null | `sp_tor_period_bill.c_ref_pr_id` |
| `po_id` | รหัส PO/สัญญาต้นทางของ ERP | string หรือ null | `sp_tor_period_bill.c_ref_po_id` |
| `chk_id` | รหัสตรวจรับต้นทางของ ERP ของรายการรับของ | string หรือ null | `sp_tor_period_bill_receive.c_ref_chk_id` |
| `c_user_full_name` | ชื่อเต็มของผู้สร้างรายการสัญญา/งวด | string หรือ null | `dc_user.c_full_name` เชื่อมด้วย `sp_tor_period_bill.dc_user_create_id` |
| `contract_code` | เลขที่สัญญา | string หรือ null | `sp_tor_period_bill.c_contract_code` จากสรุประดับ IR |
| `contract_start_date` | วันที่เริ่มสัญญา | string วันที่ หรือ null | `sp_tor_period_bill.d_start_date` จากสรุประดับ IR |
| `ir_code` | เลขรับของ IR | string | `sp_tor_period_bill_receive.c_ir_code` |
| `ir_issue_date` | วันที่ออกเลข IR | string วันที่ หรือ null | `sp_tor_period_bill_receive.d_ir_issue` จากสรุประดับ IR |
| `ap_code` | เลข AP สำหรับตรวจรับ/ตั้งหนี้ | string หรือ null | `sp_tor_period_bill_receive.c_ap_code` จากสรุประดับ IR |
| `ap_issue_date` | วันที่ออกเลข AP | string วันที่ หรือ null | `sp_tor_period_bill_receive.d_ap_issue` จากสรุประดับ IR |
| `po_working_code` | เลขใบเบิก EIS ซึ่งขึ้นต้นด้วย D | string หรือ null | `sp_tor_period_bill_checking.c_code_ref` จากสรุประดับ IR |
| `po_working_created_date` | วันที่สร้างใบเบิกใน EIS | string วันที่ หรือ null | `NMU_EIS.dbo.po_working_hdr.d_create` ของใบเบิกที่พบ |
| `status_text` | คำอธิบายสถานะใบเบิก EIS ณ เวลาที่อ่านข้อมูล | string | คำนวณจาก `po_working_hdr.i_status_last`, `i_sub_status` และชื่อสถานะใน `po_status_hdr.c_name` |

ข้อกำหนดการแสดงข้อมูล:

- วันที่ใช้รูปแบบ `YYYY-MM-DD` ปี ค.ศ. เช่น `2026-12-15`
- รหัส PR/PO/CHK และเลขเอกสารส่งเป็นข้อความ เพื่อรักษาความแม่นยำของรหัสและเลขศูนย์นำหน้า
- `i_period_sub` เป็นข้อความ ส่วน `i_period` เป็นจำนวนเต็ม ตามข้อกำหนดเลขงวดย่อยต่างกันได้ในงวดเดียวกัน และเมื่อรวมข้อมูลเป็นงวดให้ใช้เลขงวดย่อยของแถวแรก
- `i_period_sub` และ `c_doc_ref` เป็นคนละข้อมูล แม้ชื่อคอลัมน์ต้นทางของ `i_period_sub` จะเป็น `c_doc_ref` ก็ตาม
- `f_period_amt` เป็นยอดของงวด ซึ่งอาจปรากฏซ้ำในหลายรายการรับของของงวดเดียวกัน จึงไม่ควรรวมยอดจากทุกแถวเพื่อหายอดสัญญาโดยตรง
- ค่าไม่พบเป็น `null` ใน JSON และแสดงเป็นช่องว่างใน FormData
- `status_text` ที่เป็น `รอออกใบเบิก` เป็นข้อความสำรองเมื่อไม่พบข้อมูลหัวใบเบิกที่เชื่อมได้ แม้ตารางตรวจรับอาจมีเลข D อยู่แล้ว จึงต้องพิจารณาร่วมกับข้อมูลใบเบิกจริง
- `period_id`, `chk_line_id`, `status_code` และ `status_date` ถูกยกเลิกจากชุดข้อมูลนี้แล้ว

ชุดข้อมูลนี้เป็นตัวอย่าง JSON/FormData สำหรับสรุปรับของตามที่หน้าเว็บแสดง ส่วนคำขอส่งสถานะไป `/api/erp/eis_post_update_check_rev_main` ใช้ชุดพารามิเตอร์สถานะของ API นั้นแยกต่างหาก
