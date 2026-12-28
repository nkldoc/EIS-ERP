/* global Ext, XLSX, user_right_add, user_right_edit, user_right_delete */

// เมนู "นำเข้าสัญญา (เวชภัณฑ์)" (ST00097) - นำเข้าสัญญา/งวดทีละหลายรายการจากไฟล์ Excel
// หน้าหลัก = ประวัติการนำเข้าแต่ละครั้ง (ชื่อรายการ/ไฟล์/จำนวนสัญญา/ยอดรวม/ผู้นำเข้า)
// "นำเข้าใหม่" = กรอกชื่อรายการ (เช่น "นำเข้าสัญญา 100 รายการ") + แนบไฟล์ Excel -> "ตรวจสอบ
// ข้อมูล" แสดงรายละเอียดทุกแถวพร้อมผลตรวจก่อน -> "บันทึกเข้าระบบ" (นำเข้าเฉพาะสัญญาที่ติ๊ก "นำเข้า" - สัญญาที่มีแถวผิดติ๊กไม่ได้)
// ไฟล์อ่านที่เบราว์เซอร์ด้วย SheetJS (bi/lib/xlsx.full.min.js) ตรวจ/บันทึกจริงที่
// tor/api/mnMedSupContractImport.php (ตรวจซ้ำทุกครั้งตอนบันทึก) บันทึกลง sp_tor_period_bill
// ตารางเดียวกับเมนู "บันทึกรายละเอียดในสัญญา (เวชภัณฑ์)" (ST00092)

Ext.MEDSUP_IMPORT_URL = "tor/api/mnMedSupContractImport.php";
Ext.MEDSUP_IMPORT_TEMPLATE = "tor/template/medsup_contract_import_template.xlsx";
// เช็คลิสต์ตรวจข้อมูลส่งมอบงานก่อนส่งเบิก (ติ๊ก checkbox ใน Excel) - ดาวน์โหลดเป็นชื่อไฟล์ภาษาไทย
Ext.MEDSUP_DELIVER_CHECKLIST = "tor/template/medsup_deliver_checklist.xlsx";
Ext.fnMedSupChecklistDownload = function () {
    var a = document.createElement("a");
    a.href = Ext.MEDSUP_DELIVER_CHECKLIST + "?_dc=" + new Date().getTime();
    a.download = "เช็คลิสต์ส่งมอบงาน-เภสัช.xlsx";
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
};

// คอลัมน์ในไฟล์ (แถวที่ 1 = ชื่อคอลัมน์) - ต้องตรงกับแม่แบบ Excel และ key ที่ PHP ใช้
// (* = จำเป็น) จับคู่ด้วยชื่อคอลัมน์ ไม่ใช่ตำแหน่ง (สลับลำดับคอลัมน์ในไฟล์ได้)
Ext.MEDSUP_IMPORT_COLUMNS = [
    {key: "seq", label: "ลำดับสัญญา*"},
    {key: "dept", label: "ประเภท*"},
    {key: "expense_code", label: "รหัสค่าใช้จ่าย*", pad: 12},
    {key: "project", label: "ชื่อโครงการ(ชื่อตามเล่มงบ)", alias: ["ชื่อโครงการ"]},
    {key: "contract_code", label: "เลขที่สัญญา"},
    {key: "contract_type", label: "ประเภทของสัญญา*"},
    {key: "fund1", label: "แหล่งเงินที่ 1*"},
    {key: "amt1", label: "จำนวนเงินแหล่งที่ 1(วงเงินทำสัญญา)*", alias: ["จำนวนเงินแหล่งที่ 1*"]},
    {key: "fund2", label: "แหล่งเงินที่ 2"},
    {key: "amt2", label: "จำนวนเงินแหล่งที่ 2"},
    {key: "fund3", label: "แหล่งเงินที่ 3"},
    {key: "amt3", label: "จำนวนเงินแหล่งที่ 3"},
    {key: "year", label: "ปีงบประมาณ (พ.ศ.)*"},
    {key: "start", label: "วันที่เริ่มสัญญา", date: true},
    {key: "end", label: "วันที่สิ้นสุดสัญญา", date: true},
    {key: "tax", label: "เลขประจำตัวผู้เสียภาษีผู้ขาย", pad: 13},
    {key: "vendor", label: "ผู้ขาย/ผู้รับจ้าง"},
    {key: "period", label: "งวดที่*"},
    {key: "doc_ref", label: "เลขงวด"},
    {key: "due", label: "วันที่ครบกำหนดส่งของ", date: true},
    {key: "detail", label: "ชื่อเรื่อง(EGP)", alias: ["รายละเอียด"]},
    {key: "period_fund", label: "แหล่งเงินของงวดนี้*"},
    {key: "period_amt", label: "จำนวนเงินจากแหล่งเงินนี้(ใบสั่งซื้อ)*", alias: ["จำนวนเงินจากแหล่งเงินนี้*"]},
    // รายการรับของ (dtl ของหน้าส่งมอบงาน ST00095) - ไม่บังคับ 1 แถว = 1 รายการรับของ แถวที่
    // ลำดับสัญญา + งวดที่ เดียวกันคืองวดเดียวกัน (1 งวดมีหลายรายการรับของได้)
    {key: "rc_code", label: "ใบแจ้งหนี้/รับของ"},
    {key: "rc_erp", label: "เลขรับเข้าคลังของ ERP"},
    {key: "rc_date", label: "วันรับของ", alias: ["วันรับของ/วันที่รับเข้าคลัง"], date: true},
    {key: "rc_detail", label: "รายละเอียดรับของ"},
    {key: "rc_amt", label: "จำนวนเงินรับของ(บิลส่งของ)", alias: ["จำนวนเงินรับของ"]},
    // VAT ของรายการรับของ (ตามหน้า "แก้ไข VAT" ที่หน้าส่งมอบงาน) - ไม่บังคับ ว่าง = ค่าเริ่มต้น
    // (VAT 7% / หัก ณ ที่จ่าย 1% / ไม่มีค่าประกันผลงาน) "จำนวนเงินรวม VAT" = จำนวนเงินรับของ
    // [ผู้ใช้ขอ] ตัดคอลัมน์ "(มี/ไม่มี)" ออก - ไม่มี VAT / ไม่หัก ณ ที่จ่าย = กรอก 0 ที่ช่อง (บาท) หรือ (%)
    // ค่าประกันผลงาน = มีเมื่อกรอก (%) มากกว่า 0
    {key: "vat_amt", label: "ภาษีมูลค่าเพิ่ม (บาท)"},
    {key: "vat_pct", label: "ภาษีมูลค่าเพิ่ม (%)"},
    {key: "wht_amt", label: "ภาษีหัก ณ ที่จ่าย (บาท)"},
    {key: "wht_pct", label: "ภาษีหัก ณ ที่จ่าย (%)"},
    {key: "penalty", label: "ค่าปรับ"},
    {key: "guar_pct", label: "ค่าประกันผลงาน (%)"},
    {key: "other", label: "อื่นๆ(ส่วนลด)", alias: ["อื่นๆ"]},
    // [ผู้ใช้ขอ] ต่อท้ายสุดของไฟล์ - pr_id/po_id/chk_id = เลขอ้างอิงจากไฟล์ที่ export มา (เก็บไว้อ้างอิงเท่านั้น)
    // c_overlap = เลขใบกันเหลื่อมของแหล่งเงินที่ 1 (ระดับสัญญา - กรอกที่แถวแรกของสัญญา ว่าง = ปีต่อปี)
    {key: "pr_id", label: "pr_id"},
    {key: "po_id", label: "po_id"},
    {key: "chk_id", label: "chk_id"},
    // alias "เลขที่กันเหลื่อมปี" = หัวคอลัมน์ในไฟล์ของฝ่ายเภสัช (เดิมไม่ตรงชื่อ ระบบข้ามคอลัมน์นี้เงียบๆ เลขใบกันเลยไม่ถูกบันทึก)
    {key: "c_overlap", label: "c_overlap", alias: ["เลขที่กันเหลื่อมปี", "เลขที่ใบกันเหลื่อม"]},
    // เลขคุมตรวจรับ EGP (ไม่บังคับ) เก็บที่รายการรับของ แล้วเติมให้ในช่อง "เลขที่ EGP" ตอนออกเลขตรวจรับ (ST00096)
    // user ไม่ต้องพิมพ์/ก๊อปปี้เอง (ต้องรัน scriptBaseUpdate/sp_tor_period_bill_receive_egp_no.sql ก่อน ไม่งั้นระบบข้ามคอลัมน์นี้)
    {key: "egp_no", label: "เลขคุมตรวจรับ egp", alias: ["เลขคุมตรวจรับ EGP", "เลขคุมตรวจรับ"]},
    // วันที่บันทึกการตรวจรับ (ไม่บังคับ) เก็บที่รายการรับของ แล้วเติมให้ในช่อง "วันที่ตรวจรับ" ของหน้าตรวจรับ (ST00096) ตอนออกเลขตรวจรับอัตโนมัติ
    // (ต้องรัน scriptBaseUpdate/sp_tor_period_bill_receive_d_checking_import.sql ก่อน ไม่งั้นระบบข้ามคอลัมน์นี้)
    {key: "chk_date", label: "วันที่บันทึกการตรวจรับ", alias: ["วันที่บันทึกตรวจรับ"], date: true},
    // รหัสบัญชีตั้งหนี้ของงวด (ไม่บังคับ) ว่าง = ใช้การจับคู่หมวดค่าใช้จ่ายเดิม
    {key: "debt_acc", label: "รหัสบัญชีตั้งหนี้"},
    // โดยมอบให้/ผู้รับเงิน (ไม่บังคับ) เลข id (dc_creditor_transfer_id) ชื่อ หรือเลขผู้เสียภาษีในทะเบียนเจ้าหนี้ ว่าง = จ่ายให้ผู้ขายของสัญญา (ต้องรัน sp_tor_period_bill_creditor_transfer.sql ก่อน)
    {key: "transfer", label: "โดยมอบให้(ผู้รับเงิน)", alias: ["email", "อีเมลผู้รับเงิน", "dc_creditor_transfer_id", "โดยมอบให้", "ผู้รับเงิน", "จ่ายให้"]},
];

// ชื่อคอลัมน์เทียบแบบไม่สนช่องว่าง/เครื่องหมาย * (ผู้ใช้อาจลบ * หรือเว้นวรรคต่างกัน)
Ext.fnImportNormLabel = function (s) {
    return String(s == null ? "" : s).replace(/\*/g, "").replace(/\s+/g, "");
};

// โหลด SheetJS ครั้งแรกที่ต้องใช้ (หน้า loader contract.php ไม่ได้โหลดไว้ให้)
Ext.fnLoadSheetJs = function (cb) {
    if (window.XLSX) {
        cb();
        return;
    }
    var s = document.createElement("script");
    s.src = "../bi/lib/xlsx.full.min.js";
    s.onload = cb;
    s.onerror = function () {
        Ext.Msg.alert("แจ้งเตือน", "โหลดตัวอ่านไฟล์ Excel ไม่สำเร็จ");
    };
    document.getElementsByTagName("head")[0].appendChild(s);
};

// แปลงค่าเซลล์เป็นข้อความที่ PHP อ่านได้ - วันที่ที่ Excel เก็บเป็นตัวเลข serial/Date แปลงเป็น
// วว-ดด-ปปปป (ค.ศ. - PHP แปลงให้ทั้ง พ.ศ./ค.ศ.) รหัสที่ Excel ตัดเลข 0 นำหน้าทิ้ง (เซลล์เป็น
// ตัวเลข) เติม 0 คืนตามความยาว (รหัสค่าใช้จ่าย 12 หลัก / เลขผู้เสียภาษี 13 หลัก)
Ext.fnImportCell = function (v, col) {
    if (v === null || v === undefined || v === "") {
        return "";
    }
    if (col.date) {
        var d = null;
        if (v instanceof Date) {
            d = {d: v.getDate(), m: v.getMonth() + 1, y: v.getFullYear()};
        } else if (typeof v === "number" && XLSX.SSF && XLSX.SSF.parse_date_code) {
            d = XLSX.SSF.parse_date_code(v);
        }
        if (d) {
            return String(d.d).padStart(2, "0") + "-" + String(d.m).padStart(2, "0") + "-" + d.y;
        }
    }
    if (col.pad && typeof v === "number") {
        return String(Math.round(v)).padStart(col.pad, "0");
    }
    return String(v).trim();
};

// ตารางกว้างหลายคอลัมน์ (ตรวจสอบก่อนบันทึก 31 คอลัมน์ / รายละเอียดที่นำเข้า) ใช้ตาราง HTML
// ธรรมดาแทน Ext grid - grid ของ ExtJS 3 วาดหัวคอลัมน์กับข้อมูลเป็นคนละตารางแล้วซิงก์
// ตำแหน่งเลื่อนเอา บน Chrome พอเลื่อนขวาข้อมูลเหลื่อมไม่ตรงหัวคอลัมน์ (ผู้ใช้แจ้ง ลองแก้
// ความกว้างแล้วไม่หาย) ตาราง HTML หัว+ข้อมูลอยู่ตารางเดียวกันจึงตรงกันเสมอ หัวตาราง sticky
// cols: [{header, key, align, render(v, row)}], rowCls(row) = class ของแถว ("err"/"warn")

// ERP keys map to the same validated import rows used by Excel.
Ext.MEDSUP_API_IMPORT_KEYS = {
    "dept": "type_eis",
    "expense_code": "expenses_category_code",
    "project": "expenses_category_name",
    "contract_code": "po_id_name",
    "contract_type": "contract_type",
    "fund1": "dc_expense_budget_type_name",
    "amt1": "f_po_amt",
    "fund2": "dc_expense_budget_type_name_2",
    "amt2": "f_po2_amt",
    "fund3": "dc_expense_budget_type_name_3",
    "amt3": "f_po3_amt",
    "year": "i_budget_year",
    "start": "d_start_date",
    "end": "d_end_date",
    "tax": "vat",
    "vendor": "partner_name",
    "period": "i_period",
    "doc_ref": "i_period_sub",
    "due": "date_planned",
    "detail": "plan_name",
    "period_fund": "dc_expense_budget_type_name_sub",
    "period_amt": "f_period_amt",
    "rc_code": "c_doc_ref",
    "rc_erp": "c_arrive_code",
    "rc_date": "date_done",
    "rc_detail": "c_arrive_detail",
    "rc_amt": "c_arrive_amt",
    "vat_amt": "c_arrive_vat_amt",
    "vat_pct": "c_arrive_vat",
    "wht_amt": "c_arrive_wht_amt",
    "wht_pct": "c_arrive_wht",
    "penalty": "c_arrive_fine",
    "guar_pct": "guarantee_percentage",
    "other": "discount",
    "pr_id": "pr_id",
    "po_id": "po_id",
    "chk_id": "chk_id",
    "c_overlap": "c_overlap",
    "egp_no": "c_egp_code",
    "chk_date": "d_checking",
    "debt_acc": "debt_acc",
    "transfer": "dc_creditor_transfer_id"
};
Ext.medSupApiImportRows = function (items) {
    if (!Array.isArray(items) || !items.length || items.length > 1000) throw new Error('Invalid API rows');
    return items.map(function (item, index) {
        if (!item || typeof item !== 'object' || Array.isArray(item)) throw new Error('Invalid API item');
        var row = {_row: index + 2};
        Ext.MEDSUP_IMPORT_COLUMNS.forEach(function (col) {
            var key = Ext.MEDSUP_API_IMPORT_KEYS[col.key];
            var value = key ? item[key] : '';
            if (col.key === 'debt_acc' && (value === undefined || value === '')) value = item.debt_acc_code;
            if (value !== undefined && value !== null && typeof value !== 'string' && typeof value !== 'number') throw new Error('Invalid API field: ' + key);
            row[col.key] = Ext.fnImportCell(value, col);
        });
        var email = String(item.responsible_email || '').replace(/^\s+|\s+$/g, '');
        var legacyEmail = String(item.c_user_full_name || '').replace(/^\s+|\s+$/g, '');
        row.responsible_email = (email || (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(legacyEmail) ? legacyEmail : '')).toLowerCase();
        return row;
    });
};
// API timestamps are stored as UTC; render Bangkok independently of the browser timezone.
Ext.medSupApiBangkokTime = function (value) {
    if (!value) return '';
    var parts = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})(?:\.\d+)?Z?$/.exec(String(value));
    if (!parts) return Ext.util.Format.htmlEncode(String(value));
    var time = new Date(Date.UTC(Number(parts[1]), Number(parts[2])-1, Number(parts[3]),
        Number(parts[4])+7, Number(parts[5]), Number(parts[6])));
    function pad(number) {return String(number).padStart(2, '0');}
    return pad(time.getUTCDate()) + '-' + pad(time.getUTCMonth()+1) + '-' + time.getUTCFullYear()
        + ' ' + pad(time.getUTCHours()) + ':' + pad(time.getUTCMinutes()) + ':' + pad(time.getUTCSeconds());
};
Ext.fnImportCss = function () {
    if (document.getElementById("medsupImportCss")) {
        return;
    }
    var css = ".medsup-imp-tbl{border-collapse:separate;border-spacing:0;font-size:12px;font-family:tahoma,arial,sans-serif;}"
        + ".medsup-imp-tbl th,.medsup-imp-tbl td{border-right:1px solid #d0d0d0;border-bottom:1px solid #e4e4e4;padding:3px 6px;white-space:nowrap;}"
        + ".medsup-imp-tbl th{position:sticky;top:0;z-index:1;background:#eef3fa;font-weight:normal;text-align:left;border-bottom:1px solid #99bbe8;}"
        + ".medsup-imp-tbl tr:nth-child(even) td{background:#f7f7f7;}"
        + ".medsup-imp-tbl tr.err td{background:#fdecea;}"
        + ".medsup-imp-tbl tr.warn td{background:#fff7e0;}"
        + ".medsup-imp-empty{padding:12px;color:#888;}";
    var s = document.createElement("style");
    s.id = "medsupImportCss";
    s.appendChild(document.createTextNode(css));
    document.getElementsByTagName("head")[0].appendChild(s);
};
Ext.fnImportHtmlTable = function (cols, rows, rowCls) {
    var enc = Ext.util.Format.htmlEncode;
    if (!rows.length) {
        return "<div class=\"medsup-imp-empty\">ไม่มีรายการ..</div>";
    }
    var h = ["<table class=\"medsup-imp-tbl\"><thead><tr>"];
    cols.forEach(function (c) {
        h.push("<th style=\"text-align:" + (c.align || "left") + ";\">" + enc(c.header) + "</th>");
    });
    h.push("</tr></thead><tbody>");
    rows.forEach(function (r) {
        h.push("<tr class=\"" + (rowCls ? rowCls(r) : "") + "\">");
        cols.forEach(function (c) {
            var v = r[c.key];
            var html = c.render ? c.render(v, r) : enc(v == null ? "" : v);
            h.push("<td style=\"text-align:" + (c.align || "left") + ";\">" + html + "</td>");
        });
        h.push("</tr>");
    });
    h.push("</tbody></table>");
    return h.join("");
};
// สถานะจองเงินในระบบงบ (ข้อความจาก imp_reserve_status ฝั่ง PHP): จองแล้ว = เขียว / อื่นๆ = ส้ม
// ไม่พบการจอง = ตัวแดง + บอกเลข pr_id/po_id ของแถวนั้นว่ายังไม่ได้จองเงินมา [ผู้ใช้ขอ]
Ext.fnImportRsvNotFound = function (v) {
    return /^ไม่พบการจอง/.test(v || "");
};
Ext.fnImportRsvNotFoundText = function (r) {
    var simPo = /^\d+$/.test(String(r.po_id || "")) && parseInt(r.po_id, 10) >= 99990000; // po_id 9999xxxx = สัญญาจำลอง ไม่มีใน sp_tor_contract
    // แยกข้อความตามชนิดสัญญา [ผู้ใช้ขอ]: po_id 9999 = สัญญาจำลองที่ผู้ใช้จองซ้ำ/สัญญาปีต่อปี, มี po_id จริง = สัญญาหลายปี (3C/4C)
    // สัญญาหลายปี = 3C/4C/5C (po_id จริง) [ผู้ใช้ขอ] เพิ่ม 5C
    var kind = simPo ? " - สัญญาจำลองที่จองซ้ำ / สัญญาปีต่อปี" : (r.po_id ? " - สัญญาหลายปี (3C/4C/5C)" : "");
    return "เลข pr_id " + (r.pr_id || "-") + " และเลข po_id " + (r.po_id || "-") + (simPo ? " (สัญญาจำลอง)" : "") + " นี้ยังไม่ได้จองเงินมา" + kind
        // มีเลขใบกันเหลื่อม = ตัดเงินได้ แม้ยังไม่มีการจองในระบบงบ [ผู้ใช้ขอ]
        + (r.c_overlap ? " สามารถตัดเงินได้เพราะมีเลขใบกันเหลื่อม" : "");
};
// โหลด xlsx-js-style (ใส่สี/ตัวหนาได้) - ใช้ตอนสร้างไฟล์ส่งคืนผู้ใช้ ; ตัวนี้แทน window.XLSX เดิมได้ (API เดียวกัน)
Ext.fnLoadSheetJsStyled = function (cb) {
    if (window.XLSX && window.XLSX.style_version) {
        cb();
        return;
    }
    var s = document.createElement("script");
    s.src = "../lib/xlsx-js-style.min.js";
    s.onload = cb;
    s.onerror = function () {
        Ext.Msg.alert("แจ้งเตือน", "โหลดตัวสร้างไฟล์ Excel ไม่สำเร็จ");
    };
    document.getElementsByTagName("head")[0].appendChild(s);
};

// ข้อความว่า "ถ้าจองแล้ว สถานะจะเปลี่ยนเป็นอะไร" ใส่ในไฟล์ส่งคืนผู้ใช้ - สัญญาจำลอง (po_id 9999xxxx) ตรวจแค่ขั้น PR
Ext.fnImportRsvAfterText = function (r) {
    var sim = /^\d+$/.test(String(r.po_id || "")) && parseInt(r.po_id, 10) >= 99990000;
    return sim
        ? "จองขั้น PR แล้ว [ยอดที่จอง] (สัญญาจำลอง - ไม่มีขั้นสัญญาให้จอง) = ถือว่าจองแล้ว"
        : "จองขั้นสัญญาแล้ว [ยอดที่จอง] (ถ้าจองเฉพาะ PR จะขึ้น \"จองขั้น PR แล้ว … (ยังไม่จองขั้นสัญญา)\")";
};

// หมายเหตุอธิบายข้อความ "ไม่พบการจองในระบบงบ" (แสดงในหน้าตรวจสอบ ตอนกดดาวน์โหลด และเป็นชีต "หมายเหตุ" ในไฟล์ส่งคืนผู้ใช้)
Ext.fnImportRsvNoteLines = [
    "\"ไม่พบการจองในระบบงบ\" หมายถึง PR (pr_id) ของรายการนั้นยังไม่ได้จองเงินเข้าระบบงบ ไม่ใช่ข้อผิดพลาดของไฟล์ และไม่ทำให้นำเข้าไม่ได้ - ให้ผู้ดูแล ERP เวชภัณฑ์ส่งการจองของ pr_id นั้นเข้าระบบงบ",
    "ชนิดสัญญาที่ระบบระบุในข้อความ: po_id ขึ้นต้น 9999 = สัญญาจำลองที่ผู้ใช้จองซ้ำ / สัญญาปีต่อปี ; มี po_id จริง = สัญญาหลายปี (3C = 3 ปี, 4C = 4 ปี)",
    "po_id ขึ้นต้น 9999 คือสัญญาจำลอง (ไม่มีสัญญาจริงใน sp_tor_contract) ระบบจึงตรวจเฉพาะการจองขั้น PR: ถ้าจอง PR แล้วจะขึ้น \"จองขั้น PR แล้ว\" แต่ถ้ายังไม่มีการจอง PR จะขึ้น \"ไม่พบการจองในระบบงบ\"",
];
Ext.fnImportRsvNoteHtml = "<b>หมายเหตุ:</b> " + Ext.fnImportRsvNoteLines.join("<br>");
Ext.fnImportRsvStatus = function (v, r) {
    if (!v) {
        return "";
    }
    if (Ext.fnImportRsvNotFound(v)) {
        return "<span style=\"color:#c00;font-weight:bold;\">" + Ext.util.Format.htmlEncode(v + " - " + Ext.fnImportRsvNotFoundText(r || {})) + "</span>";
    }
    var color = /^จองขั้นสัญญาแล้ว/.test(v) ? "#080" : "#c60";
    return "<span style=\"color:" + color + ";\">" + Ext.util.Format.htmlEncode(v) + "</span>";
};
Ext.fnImportMoney = function (v) {
    var n = parseFloat(String(v == null ? "" : v).replace(/,/g, ""));
    return v === "" || v == null || isNaN(n) ? Ext.util.Format.htmlEncode(v == null ? "" : v) : Ext.util.Format.number(n, "0,000.00");
};

Ext.storeMedSupImportList = new Ext.data.JsonStore({
    autoDestroy: false,
    autoLoad: true,
    url: Ext.MEDSUP_IMPORT_URL,
    baseParams: {mode: "LIST"},
    root: "data",
    idProperty: "id",
    totalProperty: "totalCount",
    fields: ["id", "c_import_name", "c_file_name", "i_contract_count", "i_row_count", "i_receive_count", "i_ir_count", "i_ap_count", "i_chk_count", "f_total_amt", "d_create", "c_user_name"],
});

// รายละเอียดสัญญา/งวดที่นำเข้าในครั้งนั้น (ดับเบิลคลิกแถวประวัติ)
function winMedSupImportRows(rec) {
    Ext.fnImportCss();
    var cols = [
        // ติ๊กเลือกสัญญาที่จะยกเลิก (ช่องติ๊กอยู่ที่แถวแรกของแต่ละสัญญา - 1 สัญญามีหลายแถว/งวด)
        {
            header: "เลือก", key: "hdr_id", align: "center",
            render: function (v, r) {
                return r._first ? "<input type=\"checkbox\" class=\"medsup-imp-chk\" value=\"" + parseInt(v, 10) + "\">" : "";
            }
        },
        {header: "ที่", key: "_no", align: "center"},
        {header: "เลขที่สัญญา", key: "c_contract_code"},
        {header: "ประเภท", key: "c_ap_dept_type", align: "center"},
        {header: "ชื่อโครงการ", key: "c_project_name"},
        {header: "ประเภทของสัญญา", key: "c_contract_type"},
        {header: "ผู้ขาย/ผู้รับจ้าง", key: "c_creditor_name"},
        {header: "ปีงบประมาณ", key: "i_budget_year", align: "center"},
        {header: "งวดที่", key: "i_period", align: "center"},
        {header: "เลขงวด", key: "c_doc_ref"},
        {header: "วันที่ครบกำหนดส่งของ", key: "d_doc_dateSub", align: "center"},
        {header: "ชื่อเรื่อง(EGP)", key: "c_detail"},
        {header: "แหล่งเงินของงวดนี้", key: "c_fund_source_dtl"},
        {header: "จำนวนเงิน(ใบสั่งซื้อ)", key: "f_fund_amt_dtl", align: "right"},
        {header: "ใบแจ้งหนี้/รับของ", key: "c_receive_code"},
        {header: "เลขรับเข้าคลังของ ERP", key: "c_erp_stock_code"},
        {header: "วันรับของ", key: "d_receive_date", align: "center"},
        {header: "รายละเอียดรับของ", key: "rc_detail"},
        {header: "จำนวนเงินรับของ(บิลส่งของ)", key: "rc_amt", align: "right"},
        {header: "pr_id", key: "pr_id"},
        {header: "po_id", key: "po_id"},
        {header: "chk_id", key: "chk_id"},
        {header: "c_overlap", key: "c_overlap"},
        {header: "เลขคุมตรวจรับ egp", key: "egp_no"},
        {header: "วันที่บันทึกการตรวจรับ", key: "chk_date"},
        {header: "สถานะจองเงิน (ระบบงบ)", key: "rsv_status", render: Ext.fnImportRsvStatus},
    ];
    var tablePanel = new Ext.Panel({border: false, autoScroll: true, html: "<div class=\"medsup-imp-empty\">กำลังโหลด..</div>"});
    var curRows = [];   // แถวที่แสดงอยู่ (ลำดับเดียวกับ <tr> ในตาราง)
    var searchFld = new Ext.form.TextField({
        width: 280, emptyText: "เลขที่สัญญา / โครงการ / ผู้ขาย / รายละเอียด ..", enableKeyEvents: true,
        listeners: {
            keyup: function (f, e) {
                if (e.getKey() === e.ENTER) {
                    applySearch();
                }
            }
        },
    });
    var countTxt = new Ext.Toolbar.TextItem({text: ""});
    var win = new Ext.Window({
        title: "รายการที่นำเข้า - " + Ext.util.Format.htmlEncode(rec.get("c_import_name")),
        width: 1150, height: 480, modal: true, maximizable: true, layout: "fit", closeAction: "destroy",
        items: [tablePanel],
        tbar: [
            {xtype: "tbtext", text: "ค้นหา:"},
            " ",
            searchFld,
            {text: "ค้นหา", icon: "../images/icons/book_magnify.png", handler: applySearch},
            {text: "ล้าง", handler: function () { searchFld.setValue(""); applySearch(); }},
            "-",
            countTxt,
        ],
        buttonAlign: "left",
        buttons: [
            {
                // เลือก/ไม่เลือก เฉพาะสัญญาที่แสดงอยู่ (ตามผลค้นหา)
                text: "เลือกทั้งหมด / ไม่เลือก", handler: function () {
                    var boxes = visibleBoxes();
                    var all = boxes.length > 0 && boxes.every(function (b) { return b.checked; });
                    boxes.forEach(function (b) { b.checked = !all; });
                }
            },
            {
                text: "ยกเลิกสัญญาที่เลือก", iconCls: "icon-clear", handler: function () {
                    var ids = Array.prototype.map.call(
                        tablePanel.body.dom.querySelectorAll("input.medsup-imp-chk:checked"), function (b) { return b.value; });
                    if (!ids.length) {
                        Ext.Msg.alert("แจ้งเตือน", "กรุณาติ๊กเลือกสัญญาที่ต้องการยกเลิก");
                        return;
                    }
                    // เลขที่สัญญาที่ติ๊กไว้ทั้งหมด (รวมที่ถูกซ่อนจากผลค้นหา) แสดงให้ยืนยันก่อนยกเลิก
                    var codes = [];
                    curRows.forEach(function (r) {
                        if (r._first && ids.indexOf(String(r.hdr_id)) >= 0) {
                            codes.push(r.c_contract_code);
                        }
                    });
                    medSupImportCancel(rec, ids, function () {
                        Ext.storeMedSupImportList.reload();
                        loadRows();
                    }, codes);
                }
            },
            "->",
            {text: "ปิด", iconCls: "icon-clear", handler: function () { win.destroy(); }},
        ],
    });
    win.show();
    // ช่องติ๊กของสัญญาที่แสดงอยู่ (แถวไม่ถูกซ่อนจากผลค้นหา)
    function visibleBoxes() {
        return Array.prototype.filter.call(tablePanel.body.dom.querySelectorAll("input.medsup-imp-chk"), function (b) {
            return b.parentNode.parentNode.style.display !== "none";
        });
    }
    // ค้นหาในทุกช่องของตาราง (เลขที่สัญญา/โครงการ/ผู้ขาย/เลขงวด/รายละเอียด/ใบแจ้งหนี้ ฯลฯ) หลายคำเว้นวรรค = ต้องเจอทุกคำ
    // สัญญาที่มีแถวใดแถวหนึ่งตรง แสดงทุกแถวของสัญญานั้น (ช่องติ๊กอยู่ที่แถวแรก) ซ่อนแถวด้วย CSS ค่าที่ติ๊กไว้ไม่หาย
    function applySearch() {
        var words = String(searchFld.getValue() || "").toLowerCase().split(/\s+/).filter(function (w) { return w !== ""; });
        var match = {};
        var total = {};
        curRows.forEach(function (r) {
            total[r.hdr_id] = 1;
            if (match[r.hdr_id]) {
                return;
            }
            var text = cols.map(function (c) { return c.key === "hdr_id" || c.key === "_no" ? "" : String(r[c.key] == null ? "" : r[c.key]); })
                .join(" ").toLowerCase();
            if (words.every(function (w) { return text.indexOf(w) >= 0; })) {
                match[r.hdr_id] = 1;
            }
        });
        var trs = tablePanel.body.dom.querySelectorAll("table.medsup-imp-tbl tbody tr");
        Array.prototype.forEach.call(trs, function (tr, i) {
            tr.style.display = curRows[i] && match[curRows[i].hdr_id] ? "" : "none";
        });
        var nAll = Object.keys(total).length, nShow = Object.keys(match).length;
        countTxt.setText(words.length ? "พบ " + nShow + " จาก " + nAll + " สัญญา" : "ทั้งหมด " + nAll + " สัญญา");
    }
    function loadRows() {
        Ext.Ajax.request({
            url: Ext.MEDSUP_IMPORT_URL,
            method: "GET",
            params: {mode: "LIST_ROWS", import_id: rec.get("id")},
            success: function (response) {
                var res = Ext.decode(response.responseText);
                var prev = null;
                curRows = (res.data || []).map(function (r, i) {
                    var first = r.hdr_id !== prev;
                    prev = r.hdr_id;
                    return Ext.apply({_no: i + 1, _first: first}, r);
                });
                tablePanel.update(Ext.fnImportHtmlTable(cols, curRows));
                applySearch();
            },
            failure: function () {
                tablePanel.update("<div class=\"medsup-imp-empty\">โหลดข้อมูลไม่สำเร็จ</div>");
            }
        });
    }
    loadRows();
}

// ยกเลิกทั้งชุดนำเข้า (ข้อมูลในไฟล์ผิด ต้องการแก้ไฟล์แล้วนำเข้าใหม่) - เซิร์ฟเวอร์ตรวจให้เองทั้งชุดว่ามี
// สัญญาใดถูกทำงานต่อไปแล้ว (จองเงิน/ออกเลข IR/ออกเลขตรวจรับ) ผู้ใช้ไม่ต้องไล่ดูทีละสัญญา:
// ไม่มี -> ถามเหตุผลแล้วยกเลิกทั้งชุด / มี -> ไม่ยกเลิกเลย แสดงเลขที่สัญญาที่ติดพร้อมสาเหตุ
// hdrIds = ยกเลิกเฉพาะสัญญาที่ติ๊กเลือก (จากหน้าต่างรายการที่นำเข้า) ไม่ส่ง = ยกเลิกทั้งชุด
// codes = เลขที่สัญญาที่ติ๊กไว้ (แสดงให้ยืนยันก่อนยกเลิก กันยกเลิกผิดใบ)
function medSupImportCancel(rec, hdrIds, onDone, codes) {
    var enc = Ext.util.Format.htmlEncode;
    var name = enc(rec.get("c_import_name"));
    var partial = !!(hdrIds && hdrIds.length);
    var mask = new Ext.LoadMask(Ext.getBody(), {msg: "กำลังตรวจสอบ..."});
    var call = function (params, done) {
        mask.show();
        Ext.Ajax.request({
            url: Ext.MEDSUP_IMPORT_URL,
            method: "POST",
            timeout: 300000,
            params: Ext.apply({import_id: rec.get("id"), hdr_ids: partial ? hdrIds.join(",") : ""}, params),
            success: function (response) {
                mask.hide();
                var res;
                try {
                    res = Ext.decode(response.responseText);
                } catch (e) {
                    res = {success: false, msg: "รูปแบบข้อมูลตอบกลับจาก Server ไม่ถูกต้อง"};
                }
                done(res);
            },
            failure: function () {
                mask.hide();
                Ext.Msg.alert("แจ้งเตือน", "ทำรายการไม่สำเร็จ");
            }
        });
    };
    var showBlocked = function (res) {
        var list = (res.blocked || []).slice(0, 30).map(function (b) {
            return "- " + enc(b.c_contract_code) + " : " + enc(b.reason);
        }).join("<br>");
        var more = (res.blocked || []).length > 30 ? "<br>... และอีก " + (res.blocked.length - 30) + " รายการ" : "";
        Ext.Msg.alert("ยกเลิกไม่ได้", enc(res.msg || "ยกเลิกไม่สำเร็จ") + (list ? "<br><br>" + list + more
            + "<br><br>ต้องยกเลิกการจองเงิน / เลข IR ของสัญญาเหล่านี้ก่อน"
            + (partial ? " หรือเอาติ๊กสัญญาเหล่านี้ออกแล้วยกเลิกเฉพาะที่เหลือ" : " แล้วจึงยกเลิกชุดนำเข้า (หรือดับเบิลคลิกรายการเพื่อเลือกยกเลิกบางสัญญา)") : ""));
    };
    call({mode: "CANCEL_CHECK"}, function (chk) {
        if (!chk.success) {
            showBlocked(chk);
            return;
        }
        Ext.Msg.show({
            title: partial ? "ยกเลิกสัญญาที่เลือก" : "ยกเลิกชุดนำเข้า",
            msg: (partial
                ? "ยกเลิกสัญญาที่เลือก " + chk.contract_count + " รายการ ของ \"" + name + "\" (พร้อมงวดและรายการรับของ)<br>"
                    + (codes && codes.length
                        ? "<div style=\"max-height:120px;overflow:auto;margin:6px 0;padding:4px 6px;border:1px solid #ccc;background:#fff;\">"
                            + codes.map(enc).join("<br>") + "</div>"
                        : "")
                    + "สัญญาที่เลือกจะหายจากทุกเมนู สัญญาอื่นในชุดนี้ยังอยู่ตามเดิม"
                : "ยกเลิก \"" + name + "\" ทั้งชุด (สัญญา " + chk.contract_count + " รายการ พร้อมงวดและรายการรับของ)<br>"
                    + "สัญญาทั้งหมดของชุดนี้จะหายจากทุกเมนู แก้ไฟล์แล้วนำเข้าใหม่ได้")
                + "<br><br>เหตุผลที่ยกเลิก:",
            width: 460,
            prompt: true,
            multiline: true,
            buttons: Ext.Msg.OKCANCEL,
            fn: function (btn, text) {
                if (btn !== "ok") {
                    return;
                }
                if (!String(text || "").trim()) {
                    Ext.Msg.alert("แจ้งเตือน", "กรุณากรอกเหตุผลที่ยกเลิก");
                    return;
                }
                call({mode: "CANCEL", c_reason: String(text).trim()}, function (res) {
                    if (!res.success) {
                        showBlocked(res);
                        return;
                    }
                    if (onDone) {
                        onDone(res);
                    } else {
                        Ext.storeMedSupImportList.reload();
                    }
                    Ext.Msg.alert("สำเร็จ", partial
                        ? "ยกเลิกสัญญาที่เลือกแล้ว " + res.contract_count + " รายการ"
                        : "ยกเลิก \"" + name + "\" แล้ว (สัญญา " + res.contract_count + " รายการ)");
                });
            }
        });
    });
}

// หน้าต่างนำเข้าใหม่: ชื่อรายการ + ไฟล์ -> ตรวจสอบ (แสดงรายละเอียด) -> บันทึก
function winMedSupImportNew(options) {
    var parsedRows = null;   // แถวจากไฟล์ (ส่งให้ PHP) ของรอบตรวจสอบล่าสุด
    var previewRows = [];    // แถวที่แสดงในตารางก่อนบันทึก (ค่าจากไฟล์ + ผลตรวจ + _chk = ติ๊กเลือกไว้)
    var fileName = "";
    var inputType = 2;

    var nameFld = new Ext.form.TextField({
        fieldLabel: "ชื่อรายการ", width: 420, allowBlank: false, emptyText: "เช่น นำเข้าสัญญา 100 รายการ",
    });
    var fileFld = new Ext.form.TextField({fieldLabel: "ไฟล์ Excel", width: 420, inputType: "file"});
    // [ผู้ใช้ขอ] ไฟล์ที่มีหลายชีต (แท็บ) ให้เลือกได้ว่าจะนำเข้าชีตไหน - รายชื่อชีตโหลดตอนเลือกไฟล์ (ดู loadSheetOptions)
    // ค่าเริ่มต้น = ชีต "ข้อมูล" (แม่แบบ) ถ้าไม่มีใช้ชีตแรก ไม่ได้เลือก = ทำงานเหมือนเดิม
    var sheetCombo = new Ext.form.ComboBox({
        fieldLabel: "ชีตที่นำเข้า", width: 420, mode: "local", triggerAction: "all", forceSelection: true, editable: false,
        store: new Ext.data.ArrayStore({fields: ["v", "t"], data: []}),
        valueField: "v", displayField: "t", emptyText: "เลือกไฟล์ก่อน (ถ้าไฟล์มีหลายชีตเลือกชีตที่จะนำเข้าได้)",
    });
    sheetCombo.on("select", resetPreview);
    var summaryFld = new Ext.form.DisplayField({hideLabel: true, value: "", style: "font-weight:bold;"});

    // [ผู้ใช้ขอ] ตารางก่อนบันทึกแสดง "ตาม Excel" - คอลัมน์/ชื่อ/ลำดับเดียวกับไฟล์ทุกช่อง (ค่าที่
    // อ่านจากไฟล์ตรงๆ) นำหน้าด้วย แถว/สถานะ/สาเหตุ จากผลตรวจของเซิร์ฟเวอร์ - ตาราง HTML (ดู
    // Ext.fnImportHtmlTable) หัวคอลัมน์กับข้อมูลตรงกันเสมอ
    Ext.fnImportCss();
    var enc = Ext.util.Format.htmlEncode;
    var moneyKeys = {amt1: 1, amt2: 1, amt3: 1, period_amt: 1, rc_amt: 1, vat_amt: 1, wht_amt: 1, penalty: 1, other: 1};
    // ยอดที่เซิร์ฟเวอร์คำนวณจากช่อง VAT (ต่อท้ายคอลัมน์ Excel พื้นสีฟ้าอ่อน) - เทียบกับหน้า "แก้ไข VAT"
    var calcRender = function (v) {
        return v === null || v === undefined || v === "" ? ""
            : "<span style=\"color:#036;\">" + Ext.util.Format.number(v, "0,000.00") + "</span>";
    };
    var calcCols = [
        {header: "(คำนวณ) จำนวนเงินก่อน VAT", key: "calc_before", align: "right", render: calcRender},
        {header: "(คำนวณ) ภาษีมูลค่าเพิ่ม", key: "calc_vat", align: "right", render: calcRender},
        {header: "(คำนวณ) ภาษีหัก ณ ที่จ่าย", key: "calc_wht", align: "right", render: calcRender},
        {header: "(คำนวณ) ค่าปรับ", key: "calc_penalty", align: "right", render: calcRender},
        {header: "(คำนวณ) ค่าประกันผลงาน", key: "calc_guar", align: "right", render: calcRender},
        {header: "(คำนวณ) จำนวนเงินที่จ่าย", key: "calc_pay", align: "right", render: function (v) {
            return calcRender(v) ? "<b>" + calcRender(v) + "</b>" : "";
        }},
    ];
    var previewCols = [
        // [ผู้ใช้ขอ] เลือกนำเข้าเฉพาะบางรายการได้ - ติ๊กอัตโนมัติทุกสัญญาที่ถูกต้อง, สัญญา (ลำดับสัญญา)
        // ที่มีแถวผิดติ๊กไม่ได้, ติ๊ก/เอาติ๊กออกแถวใดแถวหนึ่ง = ทั้งสัญญา (ทุกแถวของลำดับสัญญาเดียวกัน)
        {
            header: "นำเข้า", key: "_imp", align: "center",
            render: function (v, r) {
                return "<input type=\"checkbox\" class=\"medsup-imp-sel\" data-i=\"" + r._i + "\" data-seq=\"" + enc(r.seq) + "\""
                    + (v ? " checked" : "") + (r._bad ? " disabled" : "") + ">";
            }
        },
        // [ผู้ใช้ขอ] ติ๊กอัตโนมัติที่รายการ "ไม่พบการจองในระบบงบ" - ใช้เลือกแถวที่จะดาวน์โหลด Excel ส่งคืนผู้ใช้
        {
            header: "เลือก (ดาวน์โหลด)", key: "_chk", align: "center",
            render: function (v, r) {
                return "<input type=\"checkbox\" class=\"medsup-imp-chk\" data-i=\"" + r._i + "\"" + (v ? " checked" : "") + ">";
            }
        },
        {header: "แถว", key: "row_no", align: "center"},
        {
            header: "สถานะ", key: "status", align: "center",
            render: function (v, r) {
                if (v === "ERROR") {
                    return "<span title=\"" + enc(r.message) + "\" style=\"color:#c00;font-weight:bold;\">&#10008; ผิด</span>";
                }
                if (v === "WARN") {
                    return "<span title=\"" + enc(r.message) + "\" style=\"color:#c60;font-weight:bold;\">! เตือน</span>";
                }
                return "<span style=\"color:#080;\">&#10004; ถูกต้อง</span>";
            }
        },
        {
            header: "สาเหตุ / หมายเหตุ", key: "message",
            render: function (v, r) {
                return v ? "<span style=\"color:" + (r.status === "ERROR" ? "#c00" : "#c60") + ";\">" + enc(v) + "</span>" : "";
            }
        },
        // สถานะจองเงินในระบบงบของฝั่ง ERP เวชภัณฑ์ (ค้นจาก pr_id/po_id/chk_id ในไฟล์ - แสดงให้ดูเท่านั้น)
        {header: "สถานะจองเงิน (ระบบงบ)", key: "rsv_status", render: Ext.fnImportRsvStatus},
    ].concat(Ext.MEDSUP_IMPORT_COLUMNS.map(function (c) {
        var col = {header: c.label, key: c.key};
        if (moneyKeys[c.key]) {
            col.align = "right";
            col.render = Ext.fnImportMoney;
        } else if (c.date || /^(seq|period|dept|year|vat_flag|wht_flag|guar_flag|vat_pct|wht_pct|guar_pct)$/.test(c.key)) {
            col.align = "center";
        }
        return col;
    })).concat(calcCols);
    var previewPanel = new Ext.Panel({
        region: "center", title: "รายละเอียดก่อนบันทึก (ชี้ที่สถานะเพื่อดูสาเหตุ)", border: true, autoScroll: true,
        html: "<div class=\"medsup-imp-empty\">เลือกไฟล์แล้วกด \"ตรวจสอบข้อมูล\"..</div>",
        // [ผู้ใช้ขอ] ไฟล์มี 500+ รายการ - เลือก/ล้างทั้งหมด และนำเข้าเฉพาะสัญญาที่ระบุได้ (ลองนำเข้า 1 สัญญาก่อน)
        tbar: [
            "นำเข้า:",
            {text: "ติ๊กทั้งหมด", handler: function () { setAllImport(true); }},
            {text: "ล้างทั้งหมด", handler: function () { setAllImport(false); }},
            "-",
            "นำเข้าเฉพาะลำดับสัญญา:",
            {xtype: "numberfield", id: "medsupImpOnlySeq", width: 70, allowDecimals: false, allowNegative: false, emptyText: "เลข"},
            {text: "ติ๊กเฉพาะสัญญานี้", handler: function () { setOnlyImportSeq(Ext.getCmp("medsupImpOnlySeq").getValue()); }},
            "-",
            "ดาวน์โหลด:",
            {text: "ติ๊กทั้งหมด", handler: function () { setAllChk(true); }},
            {text: "ล้างทั้งหมด", handler: function () { setAllChk(false); }},
        ],
    });
    var saveBtn = new Ext.Button({text: "บันทึกเข้าระบบ", iconCls: "icon-save", disabled: true});
    // [ผู้ใช้ขอ] ดาวน์โหลดแถวที่ติ๊กไว้ (ค่าเริ่มต้น = รายการที่ไม่พบการจองในระบบงบ) เป็น Excel ส่งคืนผู้ใช้
    var exportBtn = new Ext.Button({
        text: "ดาวน์โหลด Excel รายการที่เลือก", icon: "../images/icons/page_excel.png", disabled: true, handler: exportChecked,
    });

    function checkedRows() {
        return previewRows.filter(function (r) { return r._chk; });
    }
    function importRows() {
        return previewRows.filter(function (r) { return r._imp; });
    }
    function updateSaveBtn() {
        var n = importRows().length;
        saveBtn.setText("บันทึกเข้าระบบ" + (n ? " (" + n + " แถว)" : ""));
        saveBtn.setDisabled(!n);
    }
    // ซิงค์ช่องติ๊กในตารางให้ตรงกับ previewRows (ตารางเป็น HTML ที่สร้างครั้งเดียวตอนตรวจสอบ)
    function syncChecks() {
        if (!previewPanel.body) {
            return;
        }
        Ext.each(previewPanel.body.dom.querySelectorAll("input.medsup-imp-sel"), function (el) {
            var r = previewRows[el.getAttribute("data-i")];
            if (r && !el.disabled) {
                el.checked = !!r._imp;
            }
        });
        Ext.each(previewPanel.body.dom.querySelectorAll("input.medsup-imp-chk"), function (el) {
            var r = previewRows[el.getAttribute("data-i")];
            if (r) {
                el.checked = !!r._chk;
            }
        });
        updateSaveBtn();
        updateExportBtn();
    }
    // สัญญาที่มีแถวผิด (_bad) นำเข้าไม่ได้ จึงไม่ติ๊กให้
    function setAllImport(flag) {
        previewRows.forEach(function (r) { r._imp = flag && !r._bad; });
        syncChecks();
    }
    function setOnlyImportSeq(seq) {
        var s = String(seq === null || seq === undefined ? "" : seq).trim();
        if (s === "") {
            Ext.Msg.alert("แจ้งเตือน", "กรุณากรอกลำดับสัญญาที่ต้องการนำเข้า");
            return;
        }
        var found = previewRows.some(function (r) { return String(r.seq) === s; });
        if (!found) {
            Ext.Msg.alert("แจ้งเตือน", "ไม่พบลำดับสัญญา " + enc(s) + " ในไฟล์");
            return;
        }
        var bad = previewRows.some(function (r) { return String(r.seq) === s && r._bad; });
        if (bad) {
            Ext.Msg.alert("แจ้งเตือน", "ลำดับสัญญา " + enc(s) + " มีแถวผิดพลาด นำเข้าไม่ได้ - แก้ไฟล์แล้วตรวจสอบใหม่");
            return;
        }
        previewRows.forEach(function (r) { r._imp = String(r.seq) === s; });
        syncChecks();
    }
    function setAllChk(flag) {
        previewRows.forEach(function (r) { r._chk = flag; });
        syncChecks();
    }
    function updateExportBtn() {
        var n = checkedRows().length;
        exportBtn.setText("ดาวน์โหลด Excel รายการที่เลือก" + (n ? " (" + n + " แถว)" : ""));
        exportBtn.setDisabled(!n);
    }
    // ไฟล์ส่งคืน: คอลัมน์/ชื่อ/ลำดับเดียวกับแม่แบบ (แก้แล้วนำเข้าใหม่ได้เลย) + 2 คอลัมน์ท้าย = สถานะจองเงิน/หมายเหตุ
    function exportChecked() {
        var rows = checkedRows();
        if (!rows.length) {
            Ext.Msg.alert("แจ้งเตือน", "กรุณาติ๊กเลือกรายการที่ต้องการดาวน์โหลด");
            return;
        }
        // แจ้งหมายเหตุก่อนดาวน์โหลด (ไฟล์นี้ส่งต่อให้ผู้ใช้ ชีต "หมายเหตุ" ในไฟล์มีข้อความเดียวกัน)
        Ext.Msg.show({
            title: "ดาวน์โหลดรายการส่งคืนผู้ใช้", icon: Ext.Msg.INFO, buttons: Ext.Msg.OKCANCEL, minWidth: 480,
            msg: "จะดาวน์โหลด " + rows.length + " แถว<br><br><span style=\"color:#555;\">" + Ext.fnImportRsvNoteHtml + "</span>",
            fn: function (btn) {
                if (btn === "ok") {
                    doExportChecked(rows);
                }
            },
        });
    }
    function doExportChecked(rows) {
        // ใช้ xlsx-js-style (API เดียวกับ SheetJS แต่ใส่สีตัวอักษรได้) เพื่อให้ข้อความ "ยังไม่ได้จองเงิน" เป็นตัวแดงในไฟล์ส่งคืน
        Ext.fnLoadSheetJsStyled(function () {
            var nCol = Ext.MEDSUP_IMPORT_COLUMNS.length;
            var RED = {font: {bold: true, color: {rgb: "FFFF0000"}}};
            var GREEN = {font: {color: {rgb: "FF008000"}}};
            var HEAD = {font: {bold: true}};
            var aoa = [Ext.MEDSUP_IMPORT_COLUMNS.map(function (c) { return c.label; })
                .concat(["สถานะจองเงิน (ระบบงบ)", "หมายเหตุ", "เมื่อจองแล้ว สถานะจะเปลี่ยนเป็น"])];
            var notFound = [];   // index แถวใน aoa ที่ยังไม่ได้จอง (ระบายสีแดง)
            rows.forEach(function (r) {
                var line = Ext.MEDSUP_IMPORT_COLUMNS.map(function (c) {
                    var v = r[c.key] == null ? "" : r[c.key];
                    var n = parseFloat(String(v).replace(/,/g, ""));
                    return moneyKeys[c.key] && v !== "" && !isNaN(n) ? n : String(v);
                });
                var notes = [];
                var after = "";
                var nf = Ext.fnImportRsvNotFound(r.rsv_status);
                if (nf) {
                    notes.push(Ext.fnImportRsvNotFoundText(r));
                    after = Ext.fnImportRsvAfterText(r);
                }
                if (r.message) {
                    notes.push(r.message);
                }
                if (nf) {
                    notFound.push(aoa.length);
                }
                aoa.push(line.concat([r.rsv_status || "", notes.join(" / "), after]));
            });
            var ws = XLSX.utils.aoa_to_sheet(aoa);
            ws["!cols"] = aoa[0].map(function (h, i) { return {wch: i >= nCol ? 55 : 18}; });
            // หัวตารางตัวหนา ; แถวที่ยังไม่ได้จอง: สถานะ+หมายเหตุเป็นตัวแดง, ช่อง "เมื่อจองแล้ว" เป็นตัวเขียว
            for (var c = 0; c < nCol + 3; c++) {
                var h = ws[XLSX.utils.encode_cell({r: 0, c: c})];
                if (h) { h.s = HEAD; }
            }
            notFound.forEach(function (ri) {
                [nCol, nCol + 1].forEach(function (c) {
                    var cell = ws[XLSX.utils.encode_cell({r: ri, c: c})];
                    if (cell) { cell.s = RED; }
                });
                var ok = ws[XLSX.utils.encode_cell({r: ri, c: nCol + 2})];
                if (ok) { ok.s = GREEN; }
            });
            var wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, "ข้อมูล");
            // ชีต "หมายเหตุ" อยู่หลังชีต "ข้อมูล" - ตอนนำเข้าซ้ำระบบอ่านเฉพาะชีต "ข้อมูล" จึงไม่กระทบ
            var noteWs = XLSX.utils.aoa_to_sheet([["หมายเหตุ"]].concat(Ext.fnImportRsvNoteLines.map(function (t) { return [t]; })));
            noteWs["!cols"] = [{wch: 130}];
            XLSX.utils.book_append_sheet(wb, noteWs, "หมายเหตุ");
            XLSX.writeFile(wb, "รายการส่งคืน_" + String(fileName || "import").replace(/\.[^.]*$/, "") + ".xlsx");
        });
    }

    // ไฟล์ถูกเปลี่ยน = ผลตรวจเดิมใช้ไม่ได้ ต้องตรวจสอบใหม่ก่อนบันทึก
    function resetPreview() {
        parsedRows = null;
        previewRows = [];
        previewPanel.update("<div class=\"medsup-imp-empty\">เลือกไฟล์แล้วกด \"ตรวจสอบข้อมูล\"..</div>");
        summaryFld.setValue("");
        updateSaveBtn();
        updateExportBtn();
    }

    // อ่านรายชื่อชีตของไฟล์ที่เลือกมาใส่ sheetCombo (แสดงจำนวนแถวด้วย) ค่าเริ่มต้น: ชีต "ข้อมูล" ถ้าไม่มี = ชีตที่หัวคอลัมน์
    // ตรงกับแม่แบบมากที่สุด (เท่ากันเอาชีตแรก)
    function loadSheetOptions() {
        var input = fileFld.getEl() && fileFld.getEl().dom;
        var file = input && input.files && input.files[0];
        sheetCombo.clearValue();
        sheetCombo.getStore().loadData([]);
        if (!file) {
            return;
        }
        Ext.fnLoadSheetJs(function () {
            var reader = new FileReader();
            reader.onload = function (e) {
                try {
                    var wb = XLSX.read(new Uint8Array(e.target.result), {type: "array"});
                    var labels = Ext.MEDSUP_IMPORT_COLUMNS.map(function (c) { return Ext.fnImportNormLabel(c.label); });
                    var data = [];
                    var bestName = null, bestScore = -1;
                    wb.SheetNames.forEach(function (name) {
                        var ws = wb.Sheets[name];
                        var rows = XLSX.utils.sheet_to_json(ws, {header: 1, raw: true, defval: ""});
                        var head = (rows[0] || []).map(Ext.fnImportNormLabel);
                        var score = labels.filter(function (l) { return head.indexOf(l) >= 0; }).length;
                        data.push([name, name + "  (" + Math.max(rows.length - 1, 0) + " แถว" + (score >= 10 ? "" : " - หัวคอลัมน์ไม่ตรงแม่แบบ") + ")"]);
                        if (name === "ข้อมูล") {
                            bestName = name;
                            bestScore = 9999;
                        } else if (score > bestScore) {
                            bestName = name;
                            bestScore = score;
                        }
                    });
                    sheetCombo.getStore().loadData(data);
                    if (bestName) {
                        sheetCombo.setValue(bestName);
                    }
                } catch (err) {
                    // อ่านไม่ได้ปล่อยให้ readFile แจ้งเตือนตอนกดตรวจสอบ
                }
            };
            reader.readAsArrayBuffer(file);
        });
    }

    function readFile() {
        var input = fileFld.getEl() && fileFld.getEl().dom;
        var file = input && input.files && input.files[0];
        if (!file) {
            Ext.Msg.alert("แจ้งเตือน", "กรุณาเลือกไฟล์ Excel");
            return;
        }
        fileName = file.name;
        inputType = 2;
        Ext.fnLoadSheetJs(function () {
            var reader = new FileReader();
            reader.onload = function (e) {
                var rows;
                try {
                    var wb = XLSX.read(new Uint8Array(e.target.result), {type: "array"});
                    // ชีตที่ผู้ใช้เลือก (ดู sheetCombo) ไม่ได้เลือก/ไม่พบ = ชีต "ข้อมูล" ของแม่แบบ ไม่มีก็ใช้ชีตแรก
                    var pickedSheet = sheetCombo.getValue();
                    var ws = (pickedSheet && wb.Sheets[pickedSheet]) || wb.Sheets["ข้อมูล"] || wb.Sheets[wb.SheetNames[0]];
                    rows = XLSX.utils.sheet_to_json(ws, {header: 1, raw: true, defval: ""});
                } catch (err) {
                    Ext.Msg.alert("แจ้งเตือน", "อ่านไฟล์ไม่สำเร็จ (ต้องเป็นไฟล์ .xlsx / .xls)");
                    return;
                }
                if (!rows.length) {
                    Ext.Msg.alert("แจ้งเตือน", "ไฟล์ไม่มีข้อมูล");
                    return;
                }
                // แถวที่ 1 = ชื่อคอลัมน์ -> หาตำแหน่งของแต่ละคอลัมน์
                var header = rows[0].map(Ext.fnImportNormLabel);
                var colIdx = {};
                var missing = [];
                Ext.MEDSUP_IMPORT_COLUMNS.forEach(function (c) {
                    var idx = header.indexOf(Ext.fnImportNormLabel(c.label));
                    // ชื่อคอลัมน์เดิมก่อนเปลี่ยนชื่อ (ไฟล์ที่ทำจากแม่แบบรุ่นเก่ายังนำเข้าได้)
                    (c.alias || []).forEach(function (a) {
                        if (idx < 0) {
                            idx = header.indexOf(Ext.fnImportNormLabel(a));
                        }
                    });
                    colIdx[c.key] = idx;
                    // ไฟล์ปี 2570 ที่ export จาก EIS ไม่มีคอลัมน์ "ลำดับสัญญา" - ไม่ถือว่าขาด ระบบรันลำดับให้เองด้านล่าง
                    if (idx < 0 && /\*$/.test(c.label) && c.key !== "seq") {
                        missing.push(c.label);
                    }
                });
                if (missing.length) {
                    Ext.Msg.alert("แจ้งเตือน", "ไม่พบคอลัมน์ในแถวที่ 1 ของไฟล์:<br>- " + missing.join("<br>- ")
                        + "<br><br>กรุณาใช้แม่แบบ Excel (ปุ่ม \"ดาวน์โหลดแม่แบบ Excel\")");
                    return;
                }
                var out = [];
                for (var r = 1; r < rows.length; r++) {
                    var obj = {_row: r + 1};
                    var hasValue = false;
                    Ext.MEDSUP_IMPORT_COLUMNS.forEach(function (c) {
                        var v = colIdx[c.key] >= 0 ? Ext.fnImportCell(rows[r][colIdx[c.key]], c) : "";
                        // ไฟล์ที่ export มาบางไฟล์มีหัวคอลัมน์ชื่อซ้ำ (เช่น c_overlap 2 คอลัมน์ ตัวแรกว่าง
                        // ตัวหลังมีเลข) - ช่องแรกว่างให้ใช้ค่าจากคอลัมน์ชื่อเดียวกันที่ตามมาแทน
                        if (v === "" && colIdx[c.key] >= 0) {
                            for (var di = colIdx[c.key] + 1; di < header.length && v === ""; di++) {
                                if (header[di] === Ext.fnImportNormLabel(c.label)) {
                                    v = Ext.fnImportCell(rows[r][di], c);
                                }
                            }
                        }
                        obj[c.key] = v;
                        if (v !== "") {
                            hasValue = true;
                        }
                    });
                    if (hasValue) {
                        out.push(obj);
                    }
                }
                if (!out.length) {
                    Ext.Msg.alert("แจ้งเตือน", "ไฟล์ไม่มีข้อมูล (มีแต่แถวชื่อคอลัมน์)");
                    return;
                }
                // [ผู้ใช้ขอ] เลขที่สัญญาที่ต่อท้ายด้วยครั้งที่รับของ เช่น 343/69(ค.1), 343/69(ค.2), 343/69 (ค1) =
                // สัญญาเดียวกัน (343/69) ที่รับของหลายครั้ง - ตัดส่วนท้ายออกให้อัตโนมัติ (ผู้ใช้ไม่ต้องแก้ไฟล์) แล้วให้ขั้นตอน
                // รวมสัญญาด้านล่างรวมเป็นสัญญาเดียว ระบบไม่มีช่อง "ครั้งที่" แยก จึงใส่ "ครั้งที่ N" นำหน้า "รายละเอียดรับของ"
                // ของแถวนั้นให้ (เฉพาะแถวที่มีรายการรับของ และยังไม่มีคำว่า ครั้งที่ N อยู่แล้ว)
                prepareRows(out, colIdx.seq < 0);
                preview(out);
            };
            reader.readAsArrayBuffer(file);
        });
    }

    // แถวซ้ำทุกช่อง (ยกเว้นเลขแถว/ลำดับสัญญา) ที่ตัดออกจากไฟล์รอบล่าสุด - แสดงในผลตรวจสอบ
    var lastDupRemoved = [];

    function prepareRows(out, autoSequence) {
        // [ผู้ใช้ขอ] แถวที่ซ้ำกันทุกช่อง = ตัดออกอัตโนมัติ เก็บแถวแรกไว้ (กันยอดรับของนับซ้ำ)
        lastDupRemoved = [];
        var dupSeen = {};
        for (var di = 0; di < out.length; di++) {
            var dupRow = out[di];
            var dupKey = JSON.stringify(Object.keys(dupRow).sort().filter(function (k) {
                return k !== "_row" && k !== "seq";
            }).map(function (k) {
                return [k, String(dupRow[k] == null ? "" : dupRow[k]).replace(/\s+/g, " ").replace(/^ | $/g, "")];
            }));
            // รายการรับของเดียวกัน (สัญญา+งวด+ปี+ใบแจ้งหนี้+ยอด+วันรับ+รายละเอียด) แต่ข้อมูลหัวสัญญาเพี้ยนเล็กน้อย (เช่น วันเริ่มสัญญาต่างกัน 1 วัน)
            // ก็ถือเป็นแถวซ้ำ ใช้ข้อมูลของแถวแรก
            var rcKey = "";
            if (String(dupRow.rc_code == null ? "" : dupRow.rc_code).replace(/\s+/g, "") !== "" || String(dupRow.rc_amt == null ? "" : dupRow.rc_amt) !== "") {
                rcKey = "RC" + JSON.stringify(["contract_code", "period", "year", "rc_code", "rc_erp", "rc_amt", "rc_date", "rc_detail", "chk_id"].map(function (k) {
                    return String(dupRow[k] == null ? "" : dupRow[k]).replace(/\s+/g, " ").replace(/^ | $/g, "");
                }));
            }
            var dupAt = dupSeen[dupKey] !== undefined ? dupSeen[dupKey] : (rcKey !== "" ? dupSeen[rcKey] : undefined);
            if (dupAt !== undefined) {
                lastDupRemoved.push({row: dupRow._row, same: dupAt, partial: dupSeen[dupKey] === undefined});
                out.splice(di, 1);
                di--;
            } else {
                dupSeen[dupKey] = dupRow._row;
                if (rcKey !== "") {
                    dupSeen[rcKey] = dupRow._row;
                }
            }
        }
                var roundSuffix = /\s*[(\[（]\s*ค\.?\s*(\d+)\s*[)\]）]\s*$/;
                var roundGroups = {};
                var numOf = function (v) { return parseFloat(String(v == null ? "" : v).replace(/,/g, "")); };
                out.forEach(function (o) {
                    var m = roundSuffix.exec(String(o.contract_code == null ? "" : o.contract_code));
                    if (!m) {
                        return;
                    }
                    var roundTag = "ครั้งที่ " + m[1];
                    o.contract_code = String(o.contract_code).replace(roundSuffix, "");
                    (roundGroups[o.contract_code] = roundGroups[o.contract_code] || []).push(o);
                    if (o.rc_code !== "" || o.rc_amt !== "") {
                        var detail = String(o.rc_detail == null ? "" : o.rc_detail).trim();
                        if (detail === "-" || detail === "–" || detail === "—") {
                            detail = "";
                        }
                        if (detail.indexOf(roundTag) < 0) {
                            o.rc_detail = detail !== "" ? roundTag + " - " + detail : roundTag;
                        }
                    }
                });
                // แต่ละแถว (ค.N) ในไฟล์ใส่ "จำนวนเงินจากแหล่งเงินนี้" เป็นยอดของรับของครั้งนั้นๆ (รวมกัน = ยอดทั้งงวด) แต่ระบบรวมเป็น
                // งวดเดียวที่มีรายการรับของหลายรายการ - ถ้ายอดงวดของแถวต่างกัน ให้แถวแรกเป็นยอดรวมและแถวถัดไปเว้นว่าง
                // (ไม่งั้นจะขึ้น "ข้อมูลงวดไม่ตรงกับแถวแรก"/"ยอดรับของเกินยอดงวด") ถ้ายอดงวดทุกแถวเท่ากันอยู่แล้ว ไม่แตะ
                Object.keys(roundGroups).forEach(function (code) {
                    var g = roundGroups[code];
                    if (g.length < 2) {
                        return;
                    }
                    var amts = g.map(function (o) { return numOf(o.period_amt); });
                    if (amts.some(function (v) { return isNaN(v); })) {
                        return;
                    }
                    var min = Math.min.apply(null, amts), max = Math.max.apply(null, amts);
                    if (max - min <= 0.005) {
                        return;
                    }
                    var sum = amts.reduce(function (t, v) { return t + v; }, 0);
                    g.forEach(function (o, i) {
                        o.period_amt = i === 0 ? Math.round(sum * 100) / 100 : "";
                    });
                });
                // [ผู้ใช้ขอ] เลขที่สัญญาเดียวกันที่รับของหลายรอบ (คนละใบแจ้งหนี้/เลขรับเข้าคลัง ERP) ไฟล์ที่ export มา
                // แยกลำดับสัญญาต่างกัน = รวมเป็นสัญญาเดียวกัน (ใช้ลำดับของแถวแรก) 1 สัญญามีรายการรับของหลายแถวได้
                // ถ้าข้อมูลหัวสัญญา/งวดของแถวไม่ตรงกับแถวแรก เซิร์ฟเวอร์จะแจ้งผิดตามเดิม
                // ไฟล์ไม่มีคอลัมน์ "ลำดับสัญญา": รันลำดับให้ตามเลขที่สัญญา (เลขที่สัญญาเดียวกัน = ลำดับเดียวกัน
                // ตามลำดับที่เจอก่อนหลัง) แถวที่ไม่มีเลขที่สัญญาได้ลำดับของตัวเอง
                if (autoSequence) {
                    var autoSeq = {}, autoN = 0;
                    out.forEach(function (o) {
                        var code = o.contract_code == null ? "" : String(o.contract_code);
                        if (code === "") {
                            o.seq = String(++autoN);
                        } else {
                            if (autoSeq[code] === undefined) {
                                autoSeq[code] = String(++autoN);
                            }
                            o.seq = autoSeq[code];
                        }
                    });
                }
                var codeSeq = {};
                out.forEach(function (o) {
                    var code = o.contract_code;
                    if (code === "" || code == null) {
                        return;
                    }
                    if (codeSeq[code] === undefined) {
                        codeSeq[code] = o.seq;
                    } else {
                        o.seq = codeSeq[code];
                    }
                });
    }

    function chooseApiRequest() {
        var page = 1, total = 0, loading = false, csrfToken = '';
        var store = new Ext.data.JsonStore({fields: ['request_id', 'received_at', 'username', 'responsible_name', 'responsible_email', 'row_count',
            'is_active', 'is_imported', 'status_reason', 'status_changed_name', 'status_changed_at', 'can_manage_status']});
        var pager = new Ext.Toolbar.TextItem('');
        var filterEnabled = new Ext.form.Checkbox({boxLabel: 'เฉพาะที่ยังไม่นำเข้า', checked: true,
            listeners: {check: function (field, checked) {
                statusFilter.setDisabled(!checked); page = 1;
                if (picker && picker.rendered) load();
            }}});
        var statusFilter = new Ext.form.ComboBox({width: 115, mode: 'local', triggerAction: 'all',
            editable: false, forceSelection: true, value: '1',
            store: new Ext.data.ArrayStore({fields: ['value', 'label'], data: [['1','รอนำเข้า'],['0','ยกเลิก']]}),
            valueField: 'value', displayField: 'label',
            listeners: {select: function () {page = 1; load();}}});
        function active(record) {return record && Number(record.get('is_active')) === 1 && Number(record.get('is_imported')) !== 1;}
        function canManageStatus(record) {return record && Number(record.get('can_manage_status')) === 1;}
        function syncSelection() {
            var record = grid.getSelectionModel().getSelected();
            select.setDisabled(loading || !active(record));
            statusBtn.setDisabled(loading || !canManageStatus(record) || !csrfToken);
        }
        var statusBtn = new Ext.Button({text: 'ปรับสถานะ', disabled: true, handler: function () {
            var record = grid.getSelectionModel().getSelected();
            if (!canManageStatus(record) || loading || !csrfToken) return;
            var previous = active(record) ? 1 : 0, next = previous ? 0 : 1;
            Ext.Msg.prompt('ปรับสถานะเป็น ' + (next ? 'รอนำเข้า' : 'ยกเลิก'),
                'กรุณาระบุเหตุผล (ไม่เกิน 1,000 ตัวอักษร)', function (button, reason) {
                    if (button !== 'ok' || picker.destroyed || picker.isDestroyed) return;
                    reason = String(reason || '').replace(/^\s+|\s+$/g, '');
                    if (!reason || reason.length > 1000) {
                        Ext.Msg.alert('แจ้งเตือน', 'กรุณาระบุเหตุผล 1–1,000 ตัวอักษร'); return;
                    }
                    loading = true; syncSelection();
                    Ext.Ajax.request({url: Ext.MEDSUP_IMPORT_URL, method: 'POST',
                        params: {mode: 'API_STATUS', request_id: record.get('request_id'), is_active: next,
                            responsible_email: record.get('responsible_email'),
                            expected_is_active: previous, reason: reason, csrf_token: csrfToken},
                        callback: function (options, success, response) {
                            if (picker.destroyed || picker.isDestroyed) return;
                            loading = false;
                            try {
                                var result = Ext.decode(response.responseText);
                                if (!success || !result.success) throw new Error(result.msg || 'บันทึกสถานะไม่สำเร็จ');
                                load();
                            } catch (e) {syncSelection(); Ext.Msg.alert('แจ้งเตือน', Ext.util.Format.htmlEncode(e.message));}
                        }
                    });
                }, null, true);
        }});
        var select = new Ext.Button({text: 'เลือกรายการ API', disabled: true, handler: function () {
            var record = grid.getSelectionModel().getSelected();
            if (!active(record) || loading) return;
            loading = true; syncSelection();
            Ext.Ajax.request({url: Ext.MEDSUP_IMPORT_URL, method: 'GET',
                params: {mode: 'API_ROWS', request_id: record.get('request_id'), responsible_email: record.get('responsible_email')},
                callback: function (options, success, response) {
                    if (picker.destroyed || picker.isDestroyed || win.destroyed || win.isDestroyed) return;
                    loading = false; syncSelection();
                    var result;
                    try {
                        result = Ext.decode(response.responseText);
                        if (!success || !result.success) throw new Error(result.msg || 'อ่านรายการ API ไม่สำเร็จ');
                        var rows = Ext.medSupApiImportRows(result.data);
                        prepareRows(rows, true);
                        resetPreview();
                        fileName = 'irV1-' + result.request_id + '.json';
                        inputType = 1;
                        nameFld.setValue('API irV1 ' + result.request_id);
                        picker.destroy();
                        preview(rows);
                    } catch (e) {
                        Ext.Msg.alert('แจ้งเตือน', Ext.util.Format.htmlEncode(e.message));
                    }
                }
            });
        }});
        var selectionModel = new Ext.grid.CheckboxSelectionModel({singleSelect: true,
            listeners: {selectionchange: syncSelection}});
        var grid = new Ext.grid.GridPanel({store: store, border: false,
            tbar: [filterEnabled, ' ', statusFilter, '-', 'เลือกรายการด้านหน้าก่อนกดปรับสถานะหรือเลือกนำเข้า'],
            viewConfig: {emptyText: 'ไม่มีรายการ API irV1 ที่รอรับ', deferEmptyText: false},
            sm: selectionModel,
            columns: [selectionModel,
                {header: 'Request ID', dataIndex: 'request_id', width: 260, renderer: Ext.util.Format.htmlEncode},
                {header: 'เวลารับ (Bangkok)', dataIndex: 'received_at', width: 165, renderer: Ext.medSupApiBangkokTime},
                {header: 'สถานะ', dataIndex: 'is_active', width: 100, renderer: function (value, meta, record) {
                    if (Number(record.get('is_imported')) === 1) return '<span style="color:#15803d;font-weight:bold">นำเข้าแล้ว</span>';
                    if (Number(value) === 0) return '<span style="color:#dc2626;font-weight:bold">ยกเลิก</span>';
                    return 'รอนำเข้า';
                }},
                {header: 'เหตุผล', dataIndex: 'status_reason', width: 220, renderer: Ext.util.Format.htmlEncode},
                {header: 'ผู้ปรับสถานะ', dataIndex: 'status_changed_name', width: 160, renderer: Ext.util.Format.htmlEncode},
                {header: 'วันที่ปรับ (Bangkok)', dataIndex: 'status_changed_at', width: 165, renderer: Ext.medSupApiBangkokTime},
                {header: 'ผู้ส่ง API', dataIndex: 'username', width: 180, renderer: Ext.util.Format.htmlEncode},
                {header: 'ผู้รับผิดชอบ', dataIndex: 'responsible_name', width: 180, renderer: Ext.util.Format.htmlEncode},
                {header: 'อีเมลผู้รับผิดชอบ', dataIndex: 'responsible_email', width: 210, renderer: Ext.util.Format.htmlEncode},
                {header: 'จำนวนแถว', dataIndex: 'row_count', width: 90}
            ],
            listeners: {rowdblclick: function () {select.handler();}},
            bbar: [{text: 'ก่อนหน้า', handler: function () {if (page > 1 && !loading) {page--; load();}}},
                {text: 'ถัดไป', handler: function () {if (page * 25 < total && !loading) {page++; load();}}},
                '-', pager, '->', {text: 'รีเฟรช', handler: function () {if (!loading) load();}}]
        });
        var picker = new Ext.Window({title: 'รายการ API irV1 ที่รอนำเข้า', width: 1000, height: 430,
            modal: true, layout: 'fit', items: [grid],
            buttons: [statusBtn, select, {text: 'ปิด', handler: function () {picker.destroy();}}]});
        function load() {
            var filter = filterEnabled.getValue() ? statusFilter.getValue() : 'all';
            var version = ++loadVersion;
            loading = true; syncSelection();
            Ext.Ajax.request({url: Ext.MEDSUP_IMPORT_URL, method: 'GET', params: {mode: 'API_LIST', page: page, status_filter: filter},
                callback: function (options, success, response) {
                    if (picker.destroyed || picker.isDestroyed || version !== loadVersion) return;
                    loading = false;
                    try {
                        var result = Ext.decode(response.responseText);
                        if (!success || !result.success) throw new Error(result.msg || 'โหลดคิว API ไม่สำเร็จ');
                        total = Number(result.total);
                        csrfToken = result.csrf_token || '';
                        if (picker.setTitle) picker.setTitle(result.is_admin ? 'รายการ API irV1 ของผู้ใช้ทั้งหมด' : 'รายการ API irV1 ของฉันที่รอนำเข้า');
                        store.loadData(result.data);
                        syncSelection();
                        pager.setText('หน้า ' + page + ' / ' + Math.max(1, Math.ceil(total / 25)) + ' — ' + total + ' Request');
                    } catch (e) {
                        store.removeAll();
                        Ext.Msg.alert('แจ้งเตือน', Ext.util.Format.htmlEncode(e.message));
                    }
                }
            });
        }
        var loadVersion = 0;
        picker.show(); load();
    }

    function preview(rows) {
        var mask = new Ext.LoadMask(win.body, {msg: "กำลังตรวจสอบข้อมูล..."});
        mask.show();
        Ext.Ajax.request({
            url: Ext.MEDSUP_IMPORT_URL,
            method: "POST",
            timeout: 300000,
            params: {mode: "PREVIEW", rows: Ext.encode(rows)},
            success: function (response) {
                mask.hide();
                var res = Ext.decode(response.responseText);
                if (!res.success) {
                    Ext.Msg.alert("แจ้งเตือน", res.msg || "ตรวจสอบไม่สำเร็จ");
                    return;
                }
                parsedRows = rows;
                // ผลตรวจ (res.data) เรียงตามแถวที่ส่งไปเสมอ (1:1) - จับคู่กับค่าที่อ่านจากไฟล์
                previewRows = rows.map(function (raw, i) {
                    var r = res.data[i] || {};
                    return Ext.apply({
                        _i: i, row_no: raw._row, status: r.status || "", message: r.message || "", rsv_status: r.rsv_status || "",
                        calc_before: r.calc_before, calc_vat: r.calc_vat, calc_wht: r.calc_wht,
                        calc_guar: r.calc_guar, calc_penalty: r.calc_penalty, calc_pay: r.calc_pay,
                    }, raw);
                });
                // ติ๊กอัตโนมัติ: ทุกแถวของสัญญา (ลำดับสัญญาเดียวกัน) ที่มีแถวไม่พบการจองในระบบงบ - ไฟล์ส่งคืนจะได้ครบทั้งสัญญา
                var noRsv = previewRows.filter(function (r) { return Ext.fnImportRsvNotFound(r.rsv_status); });
                var noRsvSeq = {};
                noRsv.forEach(function (r) { noRsvSeq[String(r.seq)] = true; });
                // สัญญา (ลำดับสัญญา) ที่มีแถวผิดอย่างน้อย 1 แถว = นำเข้าไม่ได้ทั้งสัญญา
                var badSeq = {};
                previewRows.forEach(function (r) {
                    if (r.status === "ERROR") {
                        badSeq[String(r.seq)] = true;
                    }
                });
                previewRows.forEach(function (r) {
                    r._bad = badSeq[String(r.seq)] === true;
                    r._imp = !r._bad;
                    // [ผู้ใช้ขอ] แถวผิด (สีแดง) ติ๊กดาวน์โหลดให้อัตโนมัติ - ส่งไฟล์คืนผู้ใช้ไปแก้ได้เลย
                    r._chk = r._bad || Ext.fnImportRsvNotFound(r.rsv_status) || (String(r.seq) !== "" && noRsvSeq[String(r.seq)] === true);
                });
                previewPanel.update(Ext.fnImportHtmlTable(previewCols, previewRows, function (r) {
                    return r.status === "ERROR" ? "err" : (r.status === "WARN" || Ext.fnImportRsvNotFound(r.rsv_status) ? "warn" : "");
                }));
                updateExportBtn();
                updateSaveBtn();
                var ok = res.error_rows === 0;
                summaryFld.setValue(
                    "สัญญา " + res.contract_count + " รายการ / " + res.row_count + " งวด / รับของ "
                    + res.receive_count + " รายการ / ยอดรวม "
                    + Ext.util.Format.number(res.total, "0,000.00") + " บาท - "
                    + (ok ? "<span style=\"color:#080;\">&#10004; ข้อมูลถูกต้อง พร้อมบันทึก</span>"
                        : "<span style=\"color:#c00;\">ผิดพลาด " + res.error_rows + " แถว (ตัวแดง) - แก้ไฟล์แล้วตรวจสอบใหม่ หรือติ๊ก \"นำเข้า\" เฉพาะสัญญาที่ถูกต้อง</span>")
                );
                if (lastDupRemoved.length) {
                    summaryFld.setValue(summaryFld.getValue() + "<br><span style=\"color:#c60;\">ตัดแถวซ้ำออกอัตโนมัติ " + lastDupRemoved.length
                        + " แถว (ข้อมูลเหมือนแถวก่อนหน้าทุกช่อง): " + lastDupRemoved.slice(0, 15).map(function (d) {
                            return "แถว " + d.row + " ซ้ำแถว " + d.same + (d.partial ? " (รายการรับของเดียวกัน แต่ข้อมูลหัวสัญญาต่างกัน ใช้ของแถวแรก)" : "");
                        }).join(", ") + (lastDupRemoved.length > 15 ? " ..." : "") + "</span>");
                }
                if (noRsv.length) {
                    var noRsvMsg = "ไม่พบการจองในระบบงบ " + noRsv.length + " รายการ (ติ๊กเลือกให้แล้ว)";
                    // หมายเหตุให้ผู้ใช้เข้าใจความหมายของข้อความ "ไม่พบการจองในระบบงบ"
                    var noRsvNote = Ext.fnImportRsvNoteHtml;
                    summaryFld.setValue(summaryFld.getValue() + "<br><span style=\"color:#c00;\">" + noRsvMsg
                        + " - กด \"ดาวน์โหลด Excel รายการที่เลือก\" เพื่อส่งคืนผู้ใช้</span>"
                        + "<br><span style=\"color:#555;font-size:12px;\">" + noRsvNote + "</span>");
                    Ext.Msg.show({
                        title: "แจ้งเตือน", icon: Ext.Msg.WARNING, buttons: Ext.Msg.OK, minWidth: 460,
                        msg: "<span style=\"color:#c00;font-weight:bold;\">" + noRsvMsg + "</span><br><br>"
                            + noRsv.slice(0, 5).map(function (r) {
                                return "<span style=\"color:#c00;\">แถว " + r.row_no + ": " + enc(Ext.fnImportRsvNotFoundText(r)) + "</span>";
                            }).join("<br>")
                            + (noRsv.length > 5 ? "<br>... และอีก " + (noRsv.length - 5) + " รายการ" : "")
                            + "<br><br>กดปุ่ม \"ดาวน์โหลด Excel รายการที่เลือก\" เพื่อโหลดไฟล์ส่งคืนผู้ใช้"
                            + "<br><br><span style=\"color:#555;\">" + noRsvNote + "</span>",
                    });
                }
            },
            failure: function () {
                mask.hide();
                Ext.Msg.alert("แจ้งเตือน", "ตรวจสอบไม่สำเร็จ");
            }
        });
    }

    function save() {
        if (!nameFld.isValid() || !String(nameFld.getValue()).trim()) {
            Ext.Msg.alert("แจ้งเตือน", "กรุณากรอกชื่อรายการ");
            return;
        }
        if (!parsedRows) {
            return;
        }
        // ส่งเฉพาะแถวที่ติ๊ก "นำเข้า" (เซิร์ฟเวอร์ตรวจซ้ำกับชุดที่ส่งไป)
        var sel = importRows();
        if (!sel.length) {
            Ext.Msg.alert("แจ้งเตือน", "กรุณาติ๊กเลือกรายการที่ต้องการนำเข้า");
            return;
        }
        var selRows = sel.map(function (r) { return parsedRows[r._i]; });
        Ext.Msg.confirm("ยืนยัน", "บันทึก \"" + Ext.util.Format.htmlEncode(nameFld.getValue()) + "\"<br>"
            + "นำเข้า " + sel.length + " แถว จากทั้งหมด " + previewRows.length + " แถวในไฟล์"
            + "<br><br>เข้าระบบใช่หรือไม่?", function (btn) {
            if (btn !== "yes") {
                return;
            }
            var mask = new Ext.LoadMask(win.body, {msg: "กำลังบันทึก..."});
            mask.show();
            Ext.Ajax.request({
                url: Ext.MEDSUP_IMPORT_URL,
                method: "POST",
                timeout: 300000,
                params: {mode: "SAVE", i_input_type: inputType, c_import_name: nameFld.getValue(), c_file_name: fileName, rows: Ext.encode(selRows)},
                success: function (response) {
                    mask.hide();
                    var res = Ext.decode(response.responseText);
                    if (!res.success) {
                        Ext.Msg.alert("แจ้งเตือน", res.msg || "บันทึกไม่สำเร็จ");
                        return;
                    }
                    Ext.storeMedSupImportList.reload();
                    win.destroy();
                    // สรุปผลการนำเข้า: ตัวเลขเด่น ๆ + รายการเลขที่สัญญาอยู่ในกล่องเลื่อนได้ (ไฟล์หลายร้อยสัญญาไม่ล้นจอ)
                    var chips = res.codes.map(function (c) {
                        return "<span style=\"display:inline-block;margin:2px 3px;padding:1px 8px;border-radius:10px;background:#ffebee;border:1px solid #c62828;color:#c62828;font-size:12px;white-space:nowrap\">"
                            + Ext.util.Format.htmlEncode(c) + "</span>";
                    }).join("");
                    var stat = function (n, label, color) {
                        return "<td style=\"text-align:center;padding:6px 14px\"><div style=\"font-size:26px;font-weight:bold;color:" + color + "\">" + n
                            + "</div><div style=\"font-size:12px;color:#555\">" + label + "</div></td>";
                    };
                    Ext.Msg.show({
                        title: "นำเข้าสำเร็จ",
                        width: 640,
                        buttons: Ext.Msg.OK,
                        icon: Ext.Msg.INFO,
                        msg: "<div style=\"font-weight:bold;margin-bottom:6px\">นำเข้าเรียบร้อยแล้ว</div>"
                            + "<table style=\"border-collapse:collapse;margin:0 auto 8px\"><tr>"
                            + stat(res.contract_count, "สัญญา", "#2e7d32") + stat(res.receive_count, "รายการรับของ", "#1565c0")
                            + "</tr></table>"
                            + "<div style=\"font-size:12px;color:#555;margin-bottom:4px\">ขั้นต่อไป: ไปที่เมนู ส่งมอบงาน (ST00095) เพื่อออกเลข IR ของรายการที่ตัวเองรับผิดชอบ</div>"
                            + "<div style=\"font-size:12px;font-weight:bold;margin:6px 0 2px\">เลขที่สัญญาที่นำเข้า (" + res.codes.length + ")</div>"
                            + "<div style=\"max-height:220px;overflow:auto;border:1px solid #ccc;border-radius:4px;padding:4px;background:#fff\">" + chips + "</div>"
                    });
                },
                failure: function () {
                    mask.hide();
                    Ext.Msg.alert("แจ้งเตือน", "บันทึกไม่สำเร็จ");
                }
            });
        });
    }
    saveBtn.setHandler(save);

    var win = new Ext.Window({
        title: "นำเข้าสัญญา (เวชภัณฑ์) จาก Excel / API",
        width: 1250, height: 620, modal: true, maximizable: true, layout: "border", closeAction: "destroy",
        items: [
            {
                region: "north", xtype: "form", height: 185, border: false, bodyStyle: "padding:10px;", labelWidth: 90,
                items: [
                    nameFld,
                    {
                        xtype: "compositefield", fieldLabel: "ไฟล์ Excel",
                        items: [
                            fileFld,
                            {xtype: "button", text: "ตรวจสอบข้อมูล", icon: "../images/icons/book_magnify.png", handler: readFile},
                            {xtype: "button", text: "รับรายการ API (irV1)", iconCls: "icon-add", handler: chooseApiRequest},
                            {
                                xtype: "button", text: "ดาวน์โหลดแม่แบบ Excel", icon: "../images/icons/page_excel.png",
                                handler: function () { window.open(Ext.MEDSUP_IMPORT_TEMPLATE, "_blank"); }
                            },
                            {
                                xtype: "button", text: "ดาวน์โหลดเช็คลิสต์ส่งมอบงาน", icon: "../images/icons/page_excel.png",
                                handler: Ext.fnMedSupChecklistDownload
                            },
                        ],
                    },
                    sheetCombo,
                    summaryFld,
                ],
            },
            previewPanel,
        ],
        buttons: [exportBtn, saveBtn, {text: "ปิด", iconCls: "icon-clear", handler: function () { win.destroy(); }}],
    });
    win.show();
    // เลือกไฟล์ใหม่ = ล้างผลตรวจเดิม (ต้องกดตรวจสอบใหม่ก่อนบันทึก)
    fileFld.getEl().on("change", function () {
        resetPreview();
        loadSheetOptions();
    });
    // ติ๊ก/เอาติ๊กออกในตารางก่อนบันทึก (ตารางถูกสร้างใหม่ทุกครั้งที่ตรวจสอบ จึงดักที่ตัวพาเนล)
    previewPanel.body.on("click", function (e, t) {
        // ติ๊ก "นำเข้า" = ทั้งสัญญา (ทุกแถวของลำดับสัญญาเดียวกัน)
        if (t && t.className === "medsup-imp-sel" && previewRows[t.getAttribute("data-i")]) {
            var seq = String(previewRows[t.getAttribute("data-i")].seq);
            previewRows.forEach(function (r) {
                if (String(r.seq) === seq && !r._bad) {
                    r._imp = t.checked;
                }
            });
            Ext.each(previewPanel.body.dom.querySelectorAll(".medsup-imp-sel"), function (el) {
                if (String(previewRows[el.getAttribute("data-i")].seq) === seq && !el.disabled) {
                    el.checked = t.checked;
                }
            });
            updateSaveBtn();
            return;
        }
        if (t && t.className === "medsup-imp-chk" && previewRows[t.getAttribute("data-i")]) {
            previewRows[t.getAttribute("data-i")]._chk = t.checked;
            updateExportBtn();
        }
    });
    if (options && options.openApi === true) {
        chooseApiRequest();
    }
}

Ext.util.CSS.createStyleSheet(
    "#tabpanel1 .medsup-imp-done, #tabpanel1 .medsup-imp-done td {background-color:#ffebee !important;}"
    + "#tabpanel1 .x-grid3-row-over.medsup-imp-done, #tabpanel1 .x-grid3-row-over.medsup-imp-done td {background-color:#ffcdd2 !important;}"
    + "#tabpanel1 .x-grid3-row-selected.medsup-imp-done, #tabpanel1 .x-grid3-row-selected.medsup-imp-done td {background-color:#ef9a9a !important;}",
    "medsup-imp-done-css"
);

Ext.AppUx = function (app, menu) {
    Ext.user_right_add = user_right_add;
    Ext.user_right_edit = user_right_edit;
    Ext.user_right_delete = user_right_delete;
    Ext.title = Ext.menu_name + " " + Ext.menu_code;
    Ext.selectRow = [];

    Ext.loadStore = function () {};

    Ext.extend(
        (gridMain = function () {
            gridMain.superclass.constructor.call(this, {
                region: "center",
                title: Ext.title,
                xtype: "grid",
                id: "tabpanel1",
                border: true,
                stripeRows: true,
                loadMask: true,
                layout: "fit",
                // [ผู้ใช้ขอ] ชุดที่นำเข้าแล้วทั้งแถวเป็นสีแดง (กันนำเข้า/ออกเลขซ้ำ) - แถวที่เลือกเป็นแดงเข้มขึ้น
                viewConfig: {emptyText: "ยังไม่มีประวัติการนำเข้า..", deferEmptyText: true, getRowClass: function () { return "medsup-imp-done"; }},
                listeners: {
                    afterrender: function () {
                        this.on("rowdblclick", function (grid, rowIndex) {
                            winMedSupImportRows(grid.getStore().getAt(rowIndex));
                        });
                    },
                },
                store: Ext.storeMedSupImportList,
                tbar: [
                    {text: "นำเข้าใหม่", iconCls: "icon-add", handler: winMedSupImportNew},
                    {text: "นำเข้า API", iconCls: "icon-add", handler: function () { winMedSupImportNew({openApi: true}); }},
                    "-",
                    {
                        text: "ยกเลิกชุดนำเข้า", iconCls: "icon-clear",
                        handler: function () {
                            var rec = Ext.getCmp("tabpanel1").getSelectionModel().getSelected();
                            if (!rec) {
                                Ext.Msg.alert("แจ้งเตือน", "กรุณาเลือกรายการนำเข้าที่ต้องการยกเลิก");
                                return;
                            }
                            medSupImportCancel(rec);
                        }
                    },
                    "-",
                    {
                        text: "ดาวน์โหลดแม่แบบ Excel", icon: "../images/icons/page_excel.png",
                        handler: function () { window.open(Ext.MEDSUP_IMPORT_TEMPLATE, "_blank"); }
                    },
                    {
                        text: "ดาวน์โหลดเช็คลิสต์ส่งมอบงาน", icon: "../images/icons/page_excel.png",
                        handler: Ext.fnMedSupChecklistDownload
                    },
                    "->",
                    {xtype: "tbtext", text: "ดับเบิลคลิกรายการเพื่อดูสัญญาที่นำเข้า"},
                ],
                columns: [
                    new Ext.grid.RowNumberer({header: "ที่", width: 40}),
                    {header: "ชื่อรายการ", dataIndex: "c_import_name", width: 260},
                    {
                        // [ผู้ใช้ขอ] สีบอกว่าชุดนี้นำเข้าแล้ว และทำไปถึงขั้นไหนแล้ว (กันนำเข้า/ออกเลขซ้ำ) - นับเป็นจำนวน "รายการรับของ"
                        header: "สถานะ / ความคืบหน้า", dataIndex: "i_receive_count", width: 330,
                        renderer: function (v, meta, rec) {
                            var n = parseInt(rec.get("i_receive_count"), 10) || 0, ir = parseInt(rec.get("i_ir_count"), 10) || 0,
                                ap = parseInt(rec.get("i_ap_count"), 10) || 0, chk = parseInt(rec.get("i_chk_count"), 10) || 0;
                            var color = "#1565c0", bg = "#e3f2fd", label;
                            if (n === 0) {
                                color = "#616161"; bg = "#eeeeee"; label = "นำเข้าแล้ว · ยังไม่มีรายการรับของ";
                            } else if (ap >= n) {
                                color = "#c62828"; bg = "#ffebee"; label = "ออกเลข AP ครบแล้ว - ห้ามทำซ้ำ (" + ap + "/" + n + ")";
                            } else if (ap > 0) {
                                color = "#e65100"; bg = "#fff3e0"; label = "ออกเลข AP แล้ว " + ap + "/" + n + " · ที่เหลือรอตรวจรับ";
                            } else if (ir > 0) {
                                color = "#ef6c00"; bg = "#fff8e1"; label = "ออกเลข IR แล้ว " + ir + "/" + n + (chk > 0 ? " · ตรวจรับแล้ว " + chk : " · รอตรวจรับ");
                            } else {
                                label = "นำเข้าแล้ว · รอออกเลข IR (0/" + n + ")";
                            }
                            return "<span style=\"display:inline-block;padding:1px 8px;border-radius:10px;white-space:nowrap;font-size:12px;color:" + color
                                + ";background:" + bg + ";border:1px solid " + color + "\">" + label + "</span>";
                        }
                    },
                    {header: "ไฟล์", dataIndex: "c_file_name", width: 220},
                    {header: "จำนวนสัญญา", dataIndex: "i_contract_count", width: 90, align: "right"},
                    {header: "จำนวนงวด", dataIndex: "i_row_count", width: 80, align: "right"},
                    {header: "รายการรับของ", dataIndex: "i_receive_count", width: 90, align: "right"},
                    {header: "ยอดเงินรวม", dataIndex: "f_total_amt", width: 120, align: "right"},
                    {header: "ผู้นำเข้า", dataIndex: "c_user_name", width: 180},
                    {header: "วันที่นำเข้า", dataIndex: "d_create", width: 140, align: "center"},
                ],
            });
        }),
        Ext.grid.GridPanel,
        {}
    );
};
