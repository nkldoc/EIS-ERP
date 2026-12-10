/* Overview and authorized period status actions for the selected contract. */
(function () {
    function encode(value) {
        return Ext.util.Format.htmlEncode(value === null || value === undefined || value === '' ? '-' : String(value));
    }
    function table(rows, columns) {
        if (!rows.length) return '<p style="padding:10px;color:#666">ยังไม่มีข้อมูล</p>';
        var html = '<table style="border-collapse:collapse;width:100%;background:white"><thead><tr>';
        Ext.each(columns, function (c) {
            html += '<th style="border:1px solid #c5d4e5;padding:8px;text-align:left;background:#eaf1f9">' + encode(c[1]) + '</th>';
        });
        html += '</tr></thead><tbody>';
        Ext.each(rows, function (row) {
            html += '<tr>';
            Ext.each(columns, function (c) {
                var value = row[c[0]];
                if (c[2] === 'money' && value !== null && value !== undefined && value !== '') {
                    value = Ext.util.Format.number(Number(value), '0,000.00');
                }
                if (c[2] === 'winner') value = Number(value) === 1 ? 'ผู้ชนะ' : 'ผู้เสนอราคา';
                if (c[2] === 'date' || c[2] === 'year') value = display(value, c[2]);
                html += '<td style="border:1px solid #c5d4e5;padding:8px;vertical-align:top;white-space:pre-wrap;word-break:break-word">' + encode(value) + '</td>';
            });
            html += '</tr>';
        });
        return html + '</tbody></table>';
    }
    function section(title, content) {
        return '<fieldset style="border:1px solid #bacce0;padding:12px;margin:12px 0"><legend style="font-weight:bold;color:#15428b;padding:0 6px">' + encode(title) + '</legend>' + content + '</fieldset>';
    }
    function children(rows, field, id) {
        var result = [];
        Ext.each(rows, function (row) { if (String(row[field]) === String(id)) result.push(row); });
        return result;
    }
    function display(value, type) {
        if (value === null || value === undefined || value === '') return '-';
        if (type === 'money') return Ext.util.Format.number(Number(value), '0,000.00');
        if (type === 'yesno') return Number(value) === 1 ? 'ใช่' : 'ไม่ใช่';
        if (type === 'year') return Number(value) > 0 ? String(Number(value) < 2400 ? Number(value) + 543 : Number(value)) : '-';
        if (type === 'date') {
            var match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value));
            if (match) return match[3] + '-' + match[2] + '-' + (Number(match[1]) < 2400 ? Number(match[1]) + 543 : match[1]);
        }
        return value;
    }
    function details(rows) {
        var html = '<table style="border-collapse:collapse;width:100%;background:white">';
        Ext.each(rows, function (row) {
            html += '<tr><th style="width:44%;text-align:left;vertical-align:top;background:#eaf1f9;border:1px solid #c5d4e5;padding:8px">' + encode(row[0]) +
                '</th><td style="border:1px solid #c5d4e5;padding:8px;white-space:pre-wrap;overflow-wrap:anywhere">' + encode(display(row[1], row[2])) + '</td></tr>';
        });
        return html + '</table>';
    }
    function bookingType(value) {
        return Number(value) === 1 ? '1 - เงินแผน' : (Number(value) === 2 ? '2 - เงินงวด' : '-');
    }
    function fundStatus(row, fallback) {
        row = row || {};
        fallback = fallback || {};
        var overlap = Number(row.i_overlap || fallback.i_overlap || 0),
            code = row.resolved_overlap_code || row.c_overlap || fallback.c_overlap,
            year = row.resolved_overlap_year || row.i_yyyy_overlap || fallback.i_yyyy_overlap,
            reserved = overlap > 0 || Number(row.i_type_bg) === 4 || Number(fallback.i_type_bg) === 4 || (code && String(code) !== '0');
        if (code && fallback.c_overlap2 && String(code) === String(fallback.c_overlap2)
                && (!year || !fallback.i_yyyy_overlap2 || Number(year) === Number(fallback.i_yyyy_overlap2))) {
            overlap = Number(row.i_overlap || fallback.i_overlap2 || overlap);
            year = row.resolved_overlap_year || row.i_yyyy_overlap || fallback.i_yyyy_overlap2;
        }
        return {kind: reserved ? (overlap === 3 ? 'debt' : 'reserve') : 'current',
            text: reserved ? (overlap === 3 ? 'ใช้ใบกันที่ก่อหนี้แล้ว' : 'ใช้ใบกันที่ยังไม่ก่อหนี้') : 'ใช้เงินปีงบประมาณปัจจุบัน',
            code: code && String(code) !== '0' ? code : '', year: reserved ? year : row.i_yyyy || fallback.i_yyyy,
            booking: overlap === 1 ? 'ยังไม่จองใบกัน' : (overlap === 2 ? 'จองใบกันแล้ว' : '')};
    }
    function fundBadge(label, row, fallback) {
        var status = fundStatus(row, fallback),
            colors = {current: ['#ecfdf5', '#065f46'], reserve: ['#fffbeb', '#92400e'], debt: ['#eff6ff', '#1e40af']},
            color = colors[status.kind];
        return '<div role="note" style="margin:8px 0;padding:12px 14px;border:2px solid ' + color[1]
            + ';border-left-width:7px;border-radius:5px;background:' + color[0] + ';color:' + color[1]
            + ';font-size:14px;line-height:1.7;font-weight:bold">' + encode(label) + ': ' + encode(status.text)
            + (status.code ? ' | เลขใบกัน: ' + encode(status.code) : '')
            + (status.year ? ' | ปีงบประมาณ: ' + encode(display(status.year, 'year')) : '')
            + (status.booking ? ' | ' + encode(status.booking) : '')
            + (fallback && !row.i_overlap && !row.c_overlap && !row.resolved_overlap_code ? ' | อ้างอิงการใช้เงินจากสัญญา/PR' : '') + '</div>';
    }
    function fundingOverview(data) {
        var html = fundBadge('การใช้เงิน PR ' + ((data.pr[0] || {}).c_code || ''), data.pr[0]);
        Ext.each(data.contracts, function (contract) {
            html += fundBadge('การใช้เงินสัญญา ' + (contract.c_code || ''), contract, data.pr[0]);
        });
        return html;
    }
    function prYearDetails(pr) {
        var type = Number(pr.i_type_year);
        var timing = type === 1 ? 'ภายในปีงบประมาณ' : (type === 2 ? 'ก่อนปีงบประมาณ' : null);
        var month = Number(pr.mm_start);
        var monthText = null;
        if (type === 2 && month >= 1 && month <= 12) {
            var names = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
            var year = Number(pr.i_yyyy);
            monthText = names[month - 1];
            if (year > 0) {
                year = year < 2400 ? year + 543 : year;
                monthText += ' ' + (month >= 10 ? year - 1 : year);
            }
        }
        return details([['ประเภท PR', pr.pr_type_name], ['ปีงบประมาณ', pr.i_yyyy, 'year'],
            ['ช่วงปีงบประมาณ', timing], ['เดือน (ก่อนปีงบประมาณ)', monthText]]);
    }
    function guaranteeDetails(rows) {
        var items = [];
        Ext.each(rows, function (row) {
            items.push({creditor_name: row.creditor_name,
                guarantee_type: row.i_is_guarantee !== null && row.i_is_guarantee !== undefined && Number(row.i_is_guarantee) === 0
                    ? 'ไม่มีการค้ำประกัน' : row.guarantee_type,
                document_number: row.d_doc_guarantee_ref,
                document_date: display(row.d_guarantee_date, 'date'), bank_name: row.bank_name,
                amount: row.f_total_guarantee});
        });
        return section('หลักประกันซอง', table(items, [['creditor_name', 'ผู้เสนอราคา'], ['guarantee_type', 'ประเภทหลักค้ำ'],
            ['document_number', 'เลขที่แคชเชียร์ / เอกสาร'], ['document_date', 'วันที่แคชเชียร์ / เอกสาร'],
            ['bank_name', 'ธนาคาร'], ['amount', 'จำนวนเงินหลักประกัน', 'money']]));
    }
    function contractBookingDetails(rows) {
        var items = [];
        Ext.each(rows, function (row) {
            items.push({contract_code: row.contract_code, source_no: row.source_no, source_name: row.source_name, amount: row.amount,
                booking_type: Number(row.booking_type) === 1 ? 'จองแบบแผน' : (Number(row.booking_type) === 2 ? 'จองแบบงวด' : null),
                reservation_id: row.reservation_id, booking_status: row.booking_status});
        });
        return section('รายละเอียดการจองเงินตามสัญญา', table(items, [['contract_code', 'เลขสัญญา'], ['source_no', 'แหล่งเงินที่'], ['source_name', 'แหล่งเงิน'],
            ['amount', 'จำนวนเงินจากแหล่งเงิน', 'money'], ['booking_type', 'ขอดำเนินการ'],
            ['reservation_id', 'รหัสการจองเงิน'], ['booking_status', 'สถานะการจองเงิน']]));
    }
    function contractTerms(contract) {
        var fineType = null;
        if (contract.i_type_fine !== null && contract.i_type_fine !== undefined && contract.i_type_fine !== '') {
            fineType = Number(contract.i_type_fine) === 0 ? 'ปรับตามความสำเร็จของงานพร้อมกันทั้งหมด' :
                (Number(contract.i_type_fine) === 1 ? 'ปรับแยกตามรายงวด' : null);
        }
        var dates = details([
            ['วันที่ออกเลขสัญญา', contract.d_doc_date, 'date'],
            ['วันที่มารับสัญญา', contract.d_contract_receiving_date, 'date'],
            ['วันที่สัญญามีผล / วันที่เข้าพื้นที่', contract.d_contract_start_date, 'date'],
            ['กำหนดส่งภายใน (วัน)', contract.i_delivery],
            ['นับตามวันทำการ', contract.i_working_day, 'yesno'],
            ['วันที่สิ้นสุดสัญญา', contract.d_due_date, 'date']
        ]);
        var terms = details([
            ['การคิดค่าปรับแบบ', fineType],
            ['ค่าปรับจากวงเงินในสัญญา (บาท/วัน)', contract.f_fine, 'money'],
            ['กิจการค้าร่วม — มีผู้ขาย/ผู้รับจ้างในสัญญามากกว่า 1', contract.i_is_join_venture, 'yesno'],
            ['จำนวนเงินในสัญญา', contract.f_total_amt, 'money']
        ]);
        return '<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">' +
            '<div style="flex:1 1 360px;min-width:0">' + dates + '</div>' +
            '<div style="flex:1 1 360px;min-width:0">' + terms + '</div></div>';
    }
    function periodDetails(period, rows) {
        var expenses = [], products = [], hasItem = null;
        var productNames = {0: 'ไม่มีของ', 1: 'วัสดุทั่วไป', 2: 'ครุภัณฑ์', 3: 'เช่า', 4: 'จ้างออกแบบ',
            5: 'ที่ดิน', 6: 'ปรับปรุงอาคาร - ได้ของ', 7: 'ปรับปรุงอาคาร - ไม่ได้ของ', 8: 'สิ่งก่อสร้าง'};
        Ext.each(rows, function (row) {
            var expense = [row.expense_code, row.expense_name].filter(function (v) { return !!v; }).join(' : ');
            if (expense && expenses.indexOf(expense) === -1) expenses.push(expense);
            var product = row.i_product_type === null || row.i_product_type === undefined || row.i_product_type === '' ? null : productNames[Number(row.i_product_type)];
            if (product && products.indexOf(product) === -1) products.push(product);
            if (row.i_is_item !== null && row.i_is_item !== undefined && row.i_is_item !== '') {
                if (Number(row.i_is_item) === 1) hasItem = 1;
                else if (hasItem === null) hasItem = 0;
            }
        });
        var department = [period.receiving_department_code, period.receiving_department_name].filter(function (v) { return !!v; }).join(' : ');
        var left = details([
            ['งวดตามสัญญา', period.i_period_contract], ['งวดเงิน', period.i_period],
            ['ได้ของ', hasItem, 'yesno'], ['งวดสุดท้าย', period.i_is_last, 'yesno'],
            ['แหล่งเงิน', period.budget_name], ['รายการย่อย', expenses.join('\n')],
            ['หน่วยงานที่รับของ', department], ['ของที่ได้มา', products.join('\n')]
        ]);
        var right = details([
            ['วันที่เริ่มนับการส่งของในงวด', period.d_doc_date, 'date'],
            ['วันที่กำหนดส่งในงวดงาน', period.d_period_date, 'date'],
            ['จำนวนวันที่กำหนดส่งในงวดงาน', period.i_day],
            ['จำนวนวันที่แจ้งเตือน', period.i_alert],
            ['จำนวนเงินในงวด', period.f_total_amt, 'money'],
            ['ประเภทการจองเงิน', bookingType(period.i_pr_type1)],
            ['รหัสการจองเงิน', Number(period.bg_reserve_money_id) > 0 ? period.bg_reserve_money_id : null],
            ['รายละเอียด', period.c_discription]
        ]);
        return '<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">' +
            '<div style="flex:1 1 360px;min-width:0">' + left + '</div>' +
            '<div style="flex:1 1 360px;min-width:0">' + right + '</div></div>';
    }
    function periodStatus(value) {
        return Number(value) === 1 ? 'ใช้งาน' : (Number(value) === 2 ? 'ไม่ใช้งาน' : 'ไม่ระบุ');
    }
    function renderPeriods(data, filter) {
        var html = '<style>.contract-period-detail .period-hide-label{display:none}.contract-period-detail[open] .period-show-label{display:none}.contract-period-detail[open] .period-hide-label{display:inline}</style>' +
            '<div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:12px 0">' +
            '<label>แสดงงวด: <select class="contract-period-filter" aria-label="สถานะงวด" style="padding:5px">';
        Ext.each([['1', 'ใช้งาน'], ['2', 'ไม่ใช้งาน'], ['all', 'ทั้งหมด']], function (option) {
            html += '<option value="' + option[0] + '"' + (filter === option[0] ? ' selected' : '') + '>' + option[1] + '</option>';
        });
        html += '</select></label><button type="button" class="contract-period-toggle" data-expand="true">แสดงรายละเอียดทุกงวด</button>' +
            '<button type="button" class="contract-period-toggle" data-expand="false">ซ่อนรายละเอียดทุกงวด</button></div>';
        var count = 0;
        Ext.each(data.periods, function (period) {
            if (filter !== 'all' && Number(period.i_enabled) !== Number(filter)) return;
            count++;
            var rows = children(data.periodItems, 'sp_tor_hdr_period_id', period.sp_tor_hdr_period_id);
            // Active view omits retired detail rows; historical views retain their status.
            if (filter === '1') rows = rows.filter(function (row) { return Number(row.i_enabled) === 1; });
            var items = [];
            Ext.each(rows, function (row) {
                items.push({c_name: row.c_name, i_qty: row.i_qty, f_net_unit_price: row.f_net_unit_price,
                    f_net_total_price: row.f_net_total_price, status_name: periodStatus(row.i_enabled)});
            });
            var isLast = Number(period.i_is_last) === 1;
            var linkedContract = children(data.contracts, 'sp_tor_contract_id', period.sp_tor_contract_id)[0] || {};
            var periodFunding = fundStatus(period, linkedContract);
            html += '<details class="contract-period-detail" style="border:1px solid ' + (isLast ? '#b9770e' : '#bacce0') + ';margin:12px 0;background:#fff">' +
                '<summary style="cursor:pointer;padding:12px;background:' + (isLast ? '#fff3cd' : '#eaf1f9') + ';color:' + (isLast ? '#744600' : '#15428b') + ';font-weight:bold">' +
                (data.contracts.length > 1 ? 'สัญญา ' + encode(period.contract_code) + ' / ' : '') + 'งวดที่ ' + encode(period.i_period) + (isLast ? ' <span style="display:inline-block;background:#8a5100;color:#fff;border-radius:3px;padding:2px 7px">งวดสุดท้าย</span>' : '') +
                ' — ' + encode(period.c_contract_code) + ' | ' + encode(periodStatus(period.i_enabled)) +
                ' | ' + encode(display(period.f_total_amt, 'money')) + ' บาท | ' + encode(periodFunding.text) + ' <span class="period-show-label">(แสดงรายละเอียด)</span>' +
                '<span class="period-hide-label">(ซ่อนรายละเอียด)</span></summary><div style="padding:12px">' +
                '<button type="button" class="contract-period-checks" data-period-id="' + encode(period.sp_tor_hdr_period_id)
                + '" style="padding:7px 14px;margin-bottom:8px;border:1px solid #15428b;background:#eaf1f9;color:#15428b;font-weight:bold;cursor:pointer">ดูตรวจรับของงวดนี้</button>' +
                (data.can_admin_edit && Number(period.i_enabled) === 2
                    ? '<button type="button" class="contract-period-reactivate" data-period-id="' + encode(period.sp_tor_hdr_period_id) + '" style="padding:7px 14px;margin:0 0 8px 8px;border:1px solid #065f46;background:#ecfdf5;color:#065f46;font-weight:bold;cursor:pointer">กลับมาใช้งาน</button>' : '') +
                fundBadge('การใช้เงินงวดที่ ' + period.i_period, period, linkedContract) +
                details([['เลขอ้างอิงงวด', period.c_contract_code], ['สถานะงวด', periodStatus(period.i_enabled)],
                    ['หน่วยงานเจ้าของเรื่อง', period.owner_department_name || period.receiving_department_name]]) + periodDetails(period, rows) +
                section('รายการในงวด', table(items, [['c_name', 'ชื่อรายการ'], ['i_qty', 'จำนวน'], ['f_net_unit_price', 'ราคาต่อหน่วย', 'money'],
                    ['f_net_total_price', 'จำนวนเงิน', 'money'], ['status_name', 'สถานะ']])) + '</div></details>';
        });
        return section('งวดสัญญา', html + (!count ? '<p style="padding:10px;color:#666">ไม่มีงวดตามสถานะที่เลือก</p>' : ''));
    }
    function debtDetails(check, rows) {
        if (!rows.length) return section('รายการตั้งหนี้', '<p style="padding:10px;color:#666">ยังไม่มีรายการตั้งหนี้</p>');
        var total = 0, vatTotal = 0, items = [];
        Ext.each(rows, function (row) {
            total += Math.round(Number(row.total_amount || 0) * 100);
            vatTotal += Math.round(Number(row.vat_amount || 0) * 100);
            items.push({
                description: row.c_name,
                category: [row.asset_category, row.inventory_category].filter(function (v) { return !!v; }).join(' / '),
                account: [row.account_code, row.account_name].filter(function (v) { return !!v; }).join(' : '),
                work_type: Number(row.i_workin_process) > 0 ? 'งานระหว่างดำเนินการ' : (Number(row.i_is_under) === 1 ? 'ต่ำกว่าเกณฑ์' : 'ปกติ'),
                vat_amount: row.vat_amount,
                total_amount: row.total_amount
            });
        });
        return section('รายการตั้งหนี้', details([['เลขที่ตั้งหนี้ / เลขตรวจรับ', check.c_code_debt || check.c_code]]) +
            table(items, [['description', 'รายละเอียด ซื้อ/จ้าง'], ['category', 'หมวดย่อย'], ['account', 'ผังบัญชี'],
                ['work_type', 'ประเภทรายการ'], ['vat_amount', 'มูลค่าภาษี (+/-)', 'money'], ['total_amount', 'จำนวนเงินรวม', 'money']]) +
            details([['รวมมูลค่าภาษีที่บันทึก', vatTotal / 100, 'money'], ['รวมเงินตั้งหนี้', total / 100, 'money']]));
    }
    function warrantyDetails(check) {
        var type = check.i_is_warranty === null || check.i_is_warranty === undefined || check.i_is_warranty === '' ? null : Number(check.i_is_warranty);
        var names = {0: 'ไม่มีการรับประกัน', 1: 'มีการรับประกัน (จำนวนเดือน)', 2: 'แยกการรับประกันในงวด', 3: 'มีการรับประกัน (จำนวนวัน)'};
        var rows = [['ประกันของ', type === null ? null : names[type]]];
        if (type === 1 || type === 3) {
            rows.push([type === 1 ? 'ระยะเวลารับประกัน (เดือน)' : 'ระยะเวลารับประกัน (วัน)', type === 1 ? check.i_warranty_age : check.i_warranty_day]);
            rows.push(['วันที่หมดรับประกัน', check.d_warranty_date, 'date']);
            rows.push(['แจ้งเตือนก่อน (วัน)', check.i_before]);
            rows.push(['วันที่แจ้งเตือนก่อนหมดรับประกัน', check.warranty_notification_date, 'date']);
        }
        return section('รายละเอียดการรับประกัน', details(rows));
    }
    function preflightControls(checks, canManageEdit, employeeId) {
        if(!checks.length)return '<p style="padding:16px;color:#64748b">ยังไม่มีใบตรวจรับสำหรับวิเคราะห์ก่อนส่งเบิก</p>';
        var html='<div style="padding:16px;border:1px solid #c5d4e5;background:#f5f9ff;border-radius:8px"><b style="color:#15428b;font-size:14px">ตรวจสอบความถูกต้องก่อนส่งเบิก</b>'+
            '<p style="margin:8px 0;color:#52647b">วิเคราะห์ 5 เงื่อนไขจากข้อมูลล่าสุด พร้อมเหตุผลและแนวทางแก้ไขทีละข้อ</p>'+
            '<label>ใบตรวจรับ <select class="checking-preflight-select" style="padding:6px;max-width:100%">';
        Ext.each(checks,function(check){html+='<option value="'+encode(check.sp_check_period_hdr_id)+'">งวดเงินที่ '+encode(check.payment_period)+' — '+encode(check.c_code||check.ir_code)+'</option>';});
        return html+'</select></label> <button type="button" class="checking-preflight-run" style="padding:7px 14px;border:1px solid #93b5e2;border-radius:6px;background:#eaf2ff;color:#15428b;cursor:pointer">วิเคราะห์ก่อนส่งเบิก</button>'+
            '<div class="checking-edit-actions" style="display:inline-flex;gap:8px;align-items:center;margin-left:12px"></div>'+
            '<div class="checking-accounting-status" aria-live="polite" style="display:inline-flex;flex-wrap:wrap;gap:6px;align-items:center;margin:8px 0 0 12px"></div></div>'+
            '<div class="checking-preflight-results" aria-live="polite" style="margin-top:16px"><p style="color:#64748b">กดปุ่มเพื่อเริ่มตรวจสอบรายการที่เลือก</p></div>';
    }
    function preflightRule(rule,index) {
        var colors={pass:['#edf9f1','#22673b','ผ่าน'],block:['#fff1f1','#a12828','ต้องแก้ไข'],warning:['#fff8e5','#855a10','ตรวจสอบเพิ่ม']};
        var style=colors[rule.status]||colors.warning,html='<section style="margin:10px 0;padding:14px;border:1px solid '+style[1]+'33;border-left:4px solid '+style[1]+';border-radius:6px;background:'+style[0]+'">'+
            '<b style="color:'+style[1]+'">'+(index+1)+'. '+encode(rule.title)+' · '+style[2]+'</b><p style="margin:8px 0">'+encode(rule.message)+'</p>';
        Ext.each(rule.evidence||[],function(value){html+='<div style="color:#52647b;margin:3px 0">'+encode(value)+'</div>';});
        if(rule.action)html+='<p style="margin-top:8px;font-weight:bold;color:'+style[1]+'">แนวทางแก้ไข: '+encode(rule.action)+'</p>';
        return html+'</section>';
    }
    function checkDetails(check, rows) {
        var names = [], funds = [], expenses = [], bookings = [];
        function unique(list, value) { if (value && list.indexOf(value) === -1) list.push(value); }
        Ext.each(rows, function (row) {
            unique(names, row.c_name);
            unique(funds, row.budget_name);
            unique(expenses, [row.expense_code, row.expense_name].filter(function (v) { return !!v; }).join(' : '));
            var type = bookingType(row.period_booking_type);
            if (type !== '-') unique(bookings, type);
        });
        var bank = [check.bank_account_number, check.bank_account_name, check.bank_name].filter(function (v) { return !!v; }).join(' | ');
        var document = details([
            ['วันที่รับของเอกสารสมบูรณ์', check.d_arrive_date, 'date'],
            ['วันที่บันทึกการตรวจรับ', check.d_checking_date, 'date'],
            ['เลขที่ EGP', check.c_egp_no],
            ['หน่วยงานเจ้าของเรื่อง', check.owner_department_name],
            ['รายการส่งเบิก', names.join('\n')],
            ['การใช้เงิน', check.fund_usage],
            ['ออกเลขตรวจรับโดยไม่เช็คเงิน', check.i_skip_bg_check, 'yesno'],
            ['ปีงบประมาณ', check.i_yyyy, 'year'],
            ['ใช้เงินปีงบประมาณ', check.resolved_overlap_year !== null && check.resolved_overlap_year !== undefined ? check.resolved_overlap_year : check.i_yyyy_overlap, 'year'],
            ['ใช้ใบกันใบที่ 2 ของสัญญา', check.uses_second_overlap, 'yesno'],
            ['เลขที่ใบกันเงินเหลื่อมปี', check.resolved_overlap_code || check.c_overlap || 'ไม่ระบุ'],
            ['ใบเบิกแบบคู่', check.i_doc_duo, 'yesno'],
            ['โอนสิทธิ์', check.i_transfer_of_rights, 'yesno'],
            ['ผู้ทดรองจ่าย', check.i_reserve_pay, 'yesno'],
            ['จ่ายให้', check.payee_name],
            ['รูปแบบการจ่าย', Number(check.i_type_transfer) === 1 ? 'โอนจ่าย' : (Number(check.i_type_transfer) === 2 ? 'เช็คจ่าย' : null)],
            ['โดยมอบให้', check.transfer_name],
            ['บัญชีธนาคาร', bank],
            ['แหล่งเงิน', funds.join('\n')],
            ['ประเภทการจองเงิน', bookingType(check.i_pr_type1) !== '-' ? bookingType(check.i_pr_type1) : bookings.join('\n')],
            ['รายการย่อย', expenses.join('\n')]
        ]);
        var money = details([
            ['จำนวนเงินรวม VAT', check.f_total, 'money'],
            ['จำนวนเงินก่อน VAT', check.f_total_add_vat_amt, 'money'],
            ['คิดภาษีมูลค่าเพิ่ม', check.i_vat_amt, 'yesno'],
            ['ภาษีมูลค่าเพิ่ม', check.f_vat_amt, 'money'],
            ['อัตรา VAT (%)', check.f_rate_vat, 'money'],
            ['จำนวนเงินขอเบิก', check.f_inv_vat, 'money'],
            ['หักภาษี ณ ที่จ่าย', check.i_tax_personal, 'yesno'],
            ['ภาษีหัก ณ ที่จ่าย', check.f_tax_personal, 'money'],
            ['อัตราภาษีหัก ณ ที่จ่าย (%)', check.f_tax_personal_rate, 'money'],
            ['ค่าปรับ', check.f_fine_amt, 'money'],
            ['หักค่าประกันผลงาน', check.i_rate, 'yesno'],
            ['ค่าประกันผลงาน', check.f_warranty, 'money'],
            ['อัตราค่าประกันผลงาน (%)', check.f_tax_warranty_rate, 'money'],
            ['อื่นๆ', check.f_other, 'money'],
            ['จำนวนเงินที่จ่าย', check.f_pay, 'money']
        ]);
        return '<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">' +
            '<div style="flex:1 1 480px;min-width:0">' + section('รายละเอียดเอกสาร / การเบิกจ่าย', document) + '</div>' +
            '<div style="flex:1 1 330px;min-width:0">' + section('รายละเอียดเงิน', money) + '</div></div>' + warrantyDetails(check);
    }
    var itemColumns = [['c_name', 'ชื่อรายการ'], ['i_qty', 'จำนวน'], ['f_unit_price', 'ราคาต่อหน่วย', 'money'], ['f_net_total_price', 'จำนวนเงิน', 'money']];
    Ext.showContractDetails = function (record, options) {
        options = options || {};
        var id = options.sp_tor_id ? 0 : Number(record.get('sp_tor_contract_id') || 0);
        var torId = Number(options.sp_tor_id || record.get('sp_tor_id') || 0);
        if (!id && !torId) return Ext.Msg.alert('ดูรายละเอียดทั้งหมด', 'กรุณาเลือก PR หรือสัญญา');
        var requestParams = id ? {sp_tor_contract_id: id} : {sp_tor_id: torId};
        if (options.adminPrManagement) requestParams.admin_pr_management = 1;
        if (Number(options.sp_check_period_hdr_id) > 0) requestParams.sp_check_period_hdr_id = Number(options.sp_check_period_hdr_id);
        var detailTabItems = [
            {title: 'PR / แหล่งเงิน / รายการ', autoScroll: true, bodyStyle: 'padding:12px', html: 'กำลังโหลดข้อมูล...'},
            {title: 'ผู้เสนอราคา / ผู้ชนะ', autoScroll: true, bodyStyle: 'padding:12px'},
            {title: 'สัญญา / งวด', autoScroll: true, bodyStyle: 'padding:12px'},
            {title: 'ตรวจรับ / เลขเบิก', autoScroll: true, bodyStyle: 'padding:12px'},
            {title: 'ตรวจสอบก่อนส่งเบิก', autoScroll: true, bodyStyle: 'padding:12px'}
        ];
        var adminTabTitles = ['ข้อมูลตรวจรับพัสดุ/ครุภัณฑ์', 'แหล่งเงิน/ประเภทงบและค่าใช้จ่าย/รายการย่อย', 'การจองงบประมาณ ปีปัจจุบัน/กันเหลื่อม'];
        if (options.allowAdminEdit) Ext.each(adminTabTitles, function (title) {
            detailTabItems.push({title: title, autoScroll: false, bodyStyle: 'padding:0', html: 'กำลังโหลดข้อมูล...'});
        });
        var tabs = new Ext.TabPanel({activeTab: options.initialTab || 0, border: false, deferredRender: false,
            enableTabScroll: true, items: detailTabItems});
        function renderAdminTabs(data) {
            if (!options.allowAdminEdit) return;
            Ext.each(adminTabTitles, function (title, index) {
                var panel = tabs.items.get(5 + index);
                if (!data.can_admin_edit || !data.checks.length) {
                    panel.update('<p style="padding:12px">' + (data.can_admin_edit ? 'ยังไม่มีใบตรวจรับสำหรับ PR/สัญญานี้' : 'เฉพาะ Admin เท่านั้น') + '</p>');
                    return;
                }
                var selectedId = Number(panel.adminCheckId || options.sp_check_period_hdr_id || 0);
                var found = false, choices = '';
                Ext.each(data.checks, function (check) { if (Number(check.sp_check_period_hdr_id) === selectedId) found = true; });
                if (!found) selectedId = Number(data.checks[0].sp_check_period_hdr_id);
                Ext.each(data.checks, function (check) {
                    var checkId = Number(check.sp_check_period_hdr_id);
                    choices += '<option value="' + checkId + '"' + (checkId === selectedId ? ' selected' : '') + '>' +
                        encode((check.c_code || check.c_arrive_code || ('ตรวจรับ ID ' + checkId)) + ' / งวดที่ ' + (check.payment_period || check.i_period || '-')) + '</option>';
                });
                panel.adminCheckId = selectedId;
                panel.update('<div style="height:100%"><div style="padding:8px;box-sizing:border-box;height:42px;background:#f4f7fb">ใบตรวจรับ ' +
                    '<select class="admin-custom-check" style="max-width:65%">' + choices + '</select> ' +
                    '<button type="button" class="admin-custom-refresh">โหลดข้อมูลใหม่</button></div>' +
                    '<iframe class="admin-custom-frame" title="' + encode(title) + '" style="display:block;width:100%;height:calc(100% - 42px);border:0"></iframe></div>');
                function loadEditor(force) {
                    var frame = panel.body.dom.querySelector('.admin-custom-frame');
                    if (!frame || (!force && frame.getAttribute('src'))) return;
                    frame.src = '/supplies/sp/checking.php?admin_detail_check_id=' + panel.adminCheckId + '&admin_detail_tab=' + index;
                }
                panel.loadAdminEditor = loadEditor;
                if (!panel.adminEventsBound) {
                    panel.adminEventsBound = true;
                    panel.on('activate', function () { if (panel.loadAdminEditor) panel.loadAdminEditor(false); });
                    panel.body.on('change', function (event, select) {
                        panel.adminCheckId = Number(select.value);
                        panel.loadAdminEditor(true);
                    }, null, {delegate: '.admin-custom-check'});
                    panel.body.on('click', function (event) {
                        event.stopEvent(); panel.loadAdminEditor(true);
                    }, null, {delegate: '.admin-custom-refresh'});
                }
                if (tabs.getActiveTab() === panel) loadEditor(false);
            });
        }
        var analysisRun = 0;
        var amountTorId = 0;
        function editAmounts() {
            if (!amountTorId) return;
            Ext.Ajax.request({url: 'tor/api/prContractAmountAdmin.php', method: 'GET',
                params: {sp_tor_id: amountTorId, sp_tor_contract_id: id},
                callback: function (request, success, response) {
                    if (win.isDestroyed) return;
                    var data;
                    try { data = Ext.decode(response.responseText); } catch (ignore) { data = null; }
                    if (!success || !data || !data.success) return Ext.Msg.alert('แก้ไขวงเงิน', data && data.msg ? data.msg : 'โหลดข้อมูลไม่สำเร็จ');
                    var prAmount = new Ext.form.NumberField({fieldLabel: 'วงเงิน PR', value: data.pr.f_total_amt,
                        allowBlank: false, allowNegative: false, decimalPrecision: 2, width: 230});
                    var fields = [{xtype: 'box', autoEl: {tag: 'p', html: encode(data.pr.c_code)}, style: 'margin-bottom:12px'}, prAmount];
                    var contractFields = [];
                    Ext.each(data.contracts, function (contract) {
                        var field = new Ext.form.NumberField({fieldLabel: 'วงเงินสัญญา', value: contract.f_total_amt,
                            allowBlank: false, allowNegative: false, decimalPrecision: 2, width: 230});
                        fields.push({xtype: 'box', autoEl: {tag: 'p', html: encode(contract.c_code)}, style: 'margin:12px 0'});
                        fields.push(field);
                        contractFields.push({id: contract.sp_tor_contract_id, field: field});
                    });
                    fields.push({xtype: 'box', autoEl: {tag: 'p', html: 'ปรับยอดจอง PR/สัญญาที่มีอยู่ให้ตรงกับวงเงิน หากมีหลายยอดจองให้แบ่งยอดรวมให้ตรงกัน ยอดจองตรวจรับและยอดงวดคงเดิม'}, style: 'margin:12px 0;color:#555'});
                    var bookingFields = [], bookingGroups = {};
                    Ext.each(data.bookings || [], function (booking) {
                        var poId = Number(booking.po_id || 0);
                        if (!bookingGroups[poId]) bookingGroups[poId] = [];
                        bookingGroups[poId].push(booking);
                    });
                    Ext.each(data.bookings || [], function (booking) {
                        var poId = Number(booking.po_id || 0), source = prAmount;
                        Ext.each(contractFields, function (item) { if (Number(item.id) === poId) source = item.field; });
                        var single = bookingGroups[poId].length === 1;
                        var field = new Ext.form.NumberField({fieldLabel: poId ? 'ยอดจองสัญญา' : 'ยอดจอง PR',
                            value: single ? source.getValue() : booking.f_amt, readOnly: single,
                            allowBlank: false, allowNegative: false, decimalPrecision: 2, width: 230});
                        fields.push({xtype: 'box', autoEl: {tag: 'p', html: encode('รหัสจอง ' + booking.bg_reserve_money_id + ' / ปี ' + booking.i_year + ' / ประเภทงบ ' + booking.dc_budget_type_id + ' / ยอดเดิม ' + booking.f_amt)}, style: 'margin:10px 0'});
                        fields.push(field);
                        bookingFields.push({id: booking.bg_reserve_money_id, field: field, source: source, single: single});
                        if (single) source.on('change', function () { field.setValue(source.getValue()); });
                    });
                    var reason = new Ext.form.TextArea({fieldLabel: 'เหตุผล', allowBlank: false, maxLength: 1000, width: 350, height: 65});
                    fields.push(reason);
                    var form = new Ext.form.FormPanel({border: false, bodyStyle: 'padding:12px', labelWidth: 110, autoScroll: true, items: fields});
                    var saveButton = new Ext.Button({text: 'บันทึก', handler: function () {
                        if (!form.getForm().isValid() || !String(reason.getValue()).replace(/\s/g, '')) return;
                        var contracts = {};
                        Ext.each(contractFields, function (item) { contracts[item.id] = item.field.getValue(); });
                        var bookings = {};
                        Ext.each(bookingFields, function (item) { bookings[item.id] = item.single ? item.source.getValue() : item.field.getValue(); });
                        saveButton.setDisabled(true);
                        editor.getEl().mask('กำลังบันทึก...');
                        Ext.Ajax.request({url: 'tor/api/prContractAmountAdmin.php', method: 'POST', params: {
                            mode: 'save', sp_tor_id: data.pr.tor_id, sp_tor_contract_id: id,
                            csrf_token: data.csrf_token, snapshot: data.snapshot,
                            pr_amount: prAmount.getValue(), contracts: Ext.encode(contracts), bookings: Ext.encode(bookings), reason: reason.getValue()
                        }, callback: function (request, success, response) {
                            if (editor.isDestroyed) return;
                            editor.getEl().unmask(); saveButton.setDisabled(false);
                            var result;
                            try { result = Ext.decode(response.responseText); } catch (ignore) { result = null; }
                            if (!success || !result || !result.success) return Ext.Msg.alert('แก้ไขวงเงิน', result && result.msg ? result.msg : 'บันทึกไม่สำเร็จ');
                            editor.close(); reloadOverview();
                            Ext.Msg.alert('แก้ไขวงเงิน', result.msg);
                        }});
                    }});
                    var editor = new Ext.Window({title: 'แก้ไขเงิน PR และ สัญญา', width: 560,
                        height: Math.min(600, Ext.getBody().getViewSize().height - 40), layout: 'fit', modal: true,
                        items: form, buttons: [saveButton, {text: 'ปิด', handler: function () { editor.close(); }}]});
                    editor.show();
                }});
        }
        var amountButton = new Ext.Button({text: 'แก้ไขเงิน PR และ สัญญา', hidden: true, disabled: true, handler: editAmounts});
        var win = new Ext.Window({title: 'ดูรายละเอียดทั้งหมด — ' + encode(record.get('c_code')), width: Math.min(1150, Ext.getBody().getViewSize().width - 30),
            height: Math.min(740, Ext.getBody().getViewSize().height - 30), layout: 'fit', modal: true, maximizable: true,
            items: tabs, buttons: [amountButton, {text: 'ปิด', handler: function () { win.close(); }}]});
        win.show();
        if (options.maximized) win.maximize();
        function reloadOverview() {
        analysisRun++;
        Ext.Ajax.request({url: 'tor/api/contractDetails.php', method: 'GET', params: requestParams,
            callback: function (requestOptions, success, response) {
                if (win.isDestroyed) return;
                var data;
                try { data = Ext.decode(response.responseText); } catch (ignore) { data = null; }
                if (!success || !data || !data.success) {
                    tabs.items.get(0).update('<p>' + encode(data && data.msg ? data.msg : 'โหลดข้อมูลไม่สำเร็จ กรุณาลองอีกครั้ง') + '</p>');
                    tabs.setActiveTab(0);
                    return;
                }
                amountTorId = data.pr.length ? Number(data.pr[0].tor_id) : 0;
                amountButton.setVisible(!!data.can_admin_edit);
                amountButton.setDisabled(!data.can_admin_edit || !amountTorId);
                renderAdminTabs(data);
                var overviewFunding = fundingOverview(data);
                var parentHtml = '';
                if (data.parentPr && data.parentPr.length) {
                    parentHtml += section('PR โครงการต่อเนื่อง', table(data.parentPr,
                        [['c_code', 'เลข PR ต้นทาง'], ['c_name', 'ชื่อโครงการ'], ['owner_department_name', 'หน่วยงานเจ้าของเรื่อง'], ['expense_code', 'รหัสค่าใช้จ่าย'], ['expense_name', 'ค่าใช้จ่าย'],
                         ['i_yyyy', 'ปีงบประมาณ', 'year'], ['f_total_amt', 'วงเงิน PR ต้นทาง', 'money']]));
                    Ext.each(data.parentPr, function (parent) {
                        parentHtml += section('รายละเอียด PR ต้นทาง — ' + parent.c_code,
                            fundBadge('การใช้เงิน PR โครงการต่อเนื่อง', parent) + prYearDetails(parent) + details([
                                ['วันที่เอกสาร PR', parent.d_doc_date, 'date'],
                                ['รหัสเอกสารอ้างอิง', parent.c_doc_ref], ['หมายเหตุ', parent.c_remark]
                            ]));
                        parentHtml += section('แหล่งเงิน PR ต้นทาง — ' + parent.c_code,
                            table(parent.funds || [], [['source', 'แหล่งเงิน'], ['amount', 'จำนวนเงิน', 'money']]));
                        parentHtml += section('รายการย่อย PR ต้นทาง — ' + parent.c_code,
                            table(parent.items || [], itemColumns));
                    });
                }
                if (data.parentContracts && data.parentContracts.length) {
                    parentHtml += section('สัญญาต้นทาง (Parent) — โครงการต่อเนื่อง', table(data.parentContracts,
                        [['c_code', 'เลขสัญญาต้นทาง'], ['c_name', 'เรื่อง / โครงการ'], ['creditor_name', 'คู่สัญญา'], ['owner_department_name', 'หน่วยงานเจ้าของเรื่อง'],
                         ['d_doc_date', 'วันที่เริ่มสัญญา', 'date'], ['d_due_date', 'วันที่สิ้นสุดสัญญา', 'date'],
                         ['f_total_amt', 'วงเงินสัญญา', 'money']]));
                    Ext.each(data.parentContracts, function (parent) {
                        parentHtml += section('รายละเอียดสัญญาต้นทาง — ' + parent.c_code,
                            fundBadge('การใช้เงินสัญญาต้นทาง', parent) + contractTerms(parent) + details([['รหัสเอกสารอ้างอิง', parent.c_doc_ref],
                                ['หมายเหตุ', parent.c_remark]]));
                    });
                }
                tabs.items.get(0).update(parentHtml + overviewFunding + section('PR master', table(data.pr, [['c_code', 'เลข PR'], ['c_name', 'ชื่อรายการ'], ['owner_department_name', 'หน่วยงานเจ้าของเรื่อง'], ['expense_code', 'รหัสค่าใช้จ่าย'], ['expense_name', 'ค่าใช้จ่าย'], ['f_total_amt', 'วงเงิน PR', 'money']]) + prYearDetails(data.pr[0] || {})) +
                    section('แหล่งเงินที่ใช้ทั้งหมด', table(data.funds, [['source', 'แหล่งเงิน'], ['amount', 'จำนวนเงิน', 'money']])) + section('PR detail — รายการ', table(data.items, itemColumns)));
                var winners = [];
                Ext.each(data.bidders, function (row) { if (Number(row.is_winner) === 1) winners.push(row); });
                var bidderColumns = [['item_name', 'ชื่อรายการ'], ['creditor_name', 'ผู้เสนอราคา'], ['f_unit_price', 'ราคาที่เสนอ/หน่วย', 'money'], ['f_total_add_vat_amt', 'รวมภาษี', 'money'], ['is_winner', 'ผลการพิจารณา', 'winner']];
                var parentCreditorRows = [];
                Ext.each(data.parentContracts || [], function (contract) {
                    if (contract.creditor_name) {
                        parentCreditorRows.push({creditor_name: contract.creditor_name, contract_code: contract.c_code});
                    }
                });
                var parentCreditorHtml = parentCreditorRows.length
                    ? '<p>โครงการต่อเนื่อง: แสดงคู่สัญญาจากสัญญาต้นทาง เนื่องจากไม่มีข้อมูลการเสนอราคาใน PR นี้</p>'
                        + table(parentCreditorRows, [['creditor_name', 'คู่สัญญา'], ['contract_code', 'เลขสัญญาต้นทาง']])
                    : '';
                tabs.items.get(1).update(overviewFunding + section('ผู้เสนอราคา', data.bidders.length || !parentCreditorHtml
                        ? table(data.bidders, bidderColumns) : parentCreditorHtml) +
                    guaranteeDetails(data.bidderGuarantees || []) + section('ผู้ชนะการเสนอราคา', winners.length || !parentCreditorHtml
                        ? table(winners, bidderColumns) : parentCreditorHtml));
                var contractHtml = overviewFunding;
                Ext.each(data.contracts, function (contract) {
                    var contractEdit = data.can_admin_edit
                        ? '<div style="text-align:right;margin:6px 0"><button type="button" class="contract-period-edit" data-contract-id="' + String(contract.sp_tor_contract_id || contract.id || '') + '">แก้ไขสัญญา / งวด (Admin)</button></div>'
                        : '';
                    contractHtml += section('รายละเอียดสัญญา', contractEdit + fundBadge('การใช้เงินสัญญา', contract, data.pr[0]) + table([contract], [['c_code', 'เลขสัญญา'], ['creditor_name', 'คู่สัญญา'], ['owner_department_name', 'หน่วยงานเจ้าของเรื่อง']]) + contractTerms(contract));
                });
                if (!data.contracts.length) contractHtml += section('รายละเอียดสัญญา', '<p style="padding:10px;color:#666">PR นี้ยังไม่มีสัญญา</p>');
                contractHtml += contractBookingDetails(data.contractFunds || []);
                var contractPanel = tabs.items.get(2);
                contractPanel.overviewData = data;
                contractPanel.overviewHtml = contractHtml;
                contractPanel.periodFilter = contractPanel.periodFilter || '1';
                contractPanel.update(contractHtml + renderPeriods(data, contractPanel.periodFilter));
                if (!contractPanel.overviewEventsBound) {
                contractPanel.overviewEventsBound = true;
                contractPanel.body.on('change', function (event, select) {
                    contractPanel.periodFilter = select.value;
                    contractPanel.update(contractPanel.overviewHtml + renderPeriods(contractPanel.overviewData, select.value));
                }, null, {delegate: '.contract-period-filter'});
                contractPanel.body.on('click', function (event, button) {
                    event.stopEvent();
                    if (!contractPanel.overviewData.can_admin_edit) return;
                    var contractId = String(button.getAttribute('data-contract-id') || '');
                    var contract = children(contractPanel.overviewData.contracts, 'sp_tor_contract_id', contractId)[0] || {};
                    var period = children(contractPanel.overviewData.periods, 'sp_tor_contract_id', contractId)[0] || {};
                    var check = children(contractPanel.overviewData.checks, 'linked_contract_id', contractId)[0] || contractPanel.overviewData.checks[0] || {};
                    if (typeof win_edir_alldata !== 'function') {
                        Ext.Msg.alert('แก้ไขข้อมูล', 'ไม่พบเครื่องมือแก้ไขสัญญา/งวดสำหรับรายการนี้');
                        return;
                    }
                    var record = { get: function (name) {
                        if (name === 'sp_tor_contract_id') return contract.sp_tor_contract_id || contract.id || contractId;
                        if (name === 'sp_tor_id') return (contractPanel.overviewData.pr[0] || {}).tor_id || contractPanel.overviewData.sp_tor_id;
                        return typeof check[name] !== 'undefined' ? check[name] : period[name];
                    }};
                    win_edir_alldata(record, {use_selected: true, search_code: ''});
                }, null, {delegate: '.contract-period-edit'});
                contractPanel.body.on('click', function (event, button) {
                    event.stopEvent();
                    if (!contractPanel.overviewData.can_admin_edit || button.disabled) return;
                    var periodId = Number(button.getAttribute('data-period-id'));
                    var period = children(contractPanel.overviewData.periods, 'sp_tor_hdr_period_id', periodId)[0];
                    if (!period || Number(period.i_enabled) !== 2) return;
                    Ext.Msg.prompt('กลับมาใช้งานงวดที่ ' + period.i_period, 'ระบุเหตุผลในการกลับมาใช้งานงวดนี้', function (answer, reason) {
                        if (answer !== 'ok' || win.isDestroyed) return;
                        reason = String(reason || '').replace(/^\s+|\s+$/g, '');
                        if (!reason) return Ext.Msg.alert('แจ้งเตือน', 'กรุณาระบุเหตุผลในการแก้ไข');
                        button.disabled = true;
                        win.getEl().mask('กำลังบันทึกสถานะงวด...');
                        Ext.Ajax.request({url: 'tor/api/mnCheckingController.php', method: 'POST', params: {
                            mode: 'UPDATE_CHECKING_RELATIONS', remarks: reason,
                            jsonData: Ext.encode([{table_name: 'sp_tor_hdr_period', row_id: periodId,
                                field_name: 'i_enabled', old_value: 2, new_value: 1}])
                        }, callback: function (request, success, response) {
                            if (win.isDestroyed) return;
                            win.getEl().unmask();
                            button.disabled = false;
                            var result;
                            try { result = Ext.decode(response.responseText); } catch (ignore) { result = null; }
                            if (!success || !result || !result.success) {
                                Ext.Msg.alert('บันทึกไม่สำเร็จ', result && result.msg ? result.msg : 'เกิดข้อผิดพลาด กรุณาลองอีกครั้ง');
                                return;
                            }
                            contractPanel.periodFilter = '1';
                            reloadOverview();
                            if (options.onUpdated) options.onUpdated();
                            Ext.Msg.alert('บันทึกสำเร็จ', result.msg || 'เปลี่ยนสถานะงวดกลับมาใช้งานแล้ว');
                        }});
                    });
                }, null, {delegate: '.contract-period-reactivate'});
                contractPanel.body.on('click', function (event, button) {
                    var expand = button.getAttribute('data-expand') === 'true';
                    var nodes = contractPanel.body.dom.querySelectorAll('.contract-period-detail');
                    for (var i = 0; i < nodes.length; i++) nodes[i].open = expand;
                }, null, {delegate: '.contract-period-toggle'});
                contractPanel.body.on('click', function (event, button) {
                    event.stopEvent();
                    var panel = tabs.items.get(3);
                    panel.renderFilteredChecks(Number(button.getAttribute('data-period-id')));
                    tabs.setActiveTab(3);
                    if (panel.body) panel.body.dom.scrollTop = 0;
                }, null, {delegate: '.contract-period-checks'});
                }
                var checksPanel = tabs.items.get(3);
                checksPanel.renderFilteredChecks = function (periodId) {
                checksPanel.selectedPeriodId = Number(periodId) || 0;
                var checkHtml = '';
                Ext.each(data.checks, function (check) {
                    if (checksPanel.selectedPeriodId && Number(check.sp_tor_hdr_period_id) !== checksPanel.selectedPeriodId) return;
                    var rows = children(data.checkItems, 'sp_check_period_hdr_id', check.sp_check_period_hdr_id);
                    var summary = {ir_code: check.ir_code, c_code: check.c_code, payment_code: check.payment_code,
                        checking_date: display(check.d_checking_date, 'date'), request_amount: check.f_inv_vat};
                    var checkTitle = (data.contracts.length > 1 ? 'สัญญา ' + check.contract_code + ' / ' : '') +
                        (check.payment_period !== null && check.payment_period !== undefined ? 'งวดเงินที่ ' + check.payment_period + ' / ' : '') + 'ตรวจรับ ' + (check.c_code || '');
                    var checkContract = children(data.contracts, 'sp_tor_contract_id', check.linked_contract_id)[0] || {};
                    checkHtml += section(checkTitle, fundBadge('การใช้เงินตรวจรับ / งวดเงินที่ ' + check.payment_period, check, checkContract) + details([['งวดตามสัญญา', check.contract_period], ['งวดเงิน', check.payment_period], ['เลขอ้างอิงงวด', check.period_reference]]) +
                        table([summary], [['ir_code', 'เลข IR'], ['c_code', 'เลขตรวจรับ'], ['payment_code', 'เลขเบิก'], ['checking_date', 'วันที่ตรวจรับ'], ['request_amount', 'จำนวนเงินขอเบิก', 'money']]) +
                        section('รายการตรวจรับ', table(rows, [['c_name', 'ชื่อรายการ'], ['i_qty', 'จำนวน'], ['f_net_total_price', 'จำนวนเงิน', 'money']])) +
                        debtDetails(check, children(data.debtItems || [], 'sp_check_period_hdr_id', check.sp_check_period_hdr_id)) +
                        checkDetails(check, rows));
                });
                var filterHtml = '';
                if (checksPanel.selectedPeriodId) {
                    var period = children(data.periods, 'sp_tor_hdr_period_id', checksPanel.selectedPeriodId)[0] || {};
                    filterHtml = '<div role="status" style="padding:14px;margin:10px 0;background:#eaf1f9;border:2px solid #15428b;color:#15428b;font-weight:bold">'
                        + 'แสดงเฉพาะตรวจรับ: งวดที่ ' + encode(period.i_period) + ' — ' + encode(period.c_contract_code)
                        + ' <button type="button" class="contract-checks-clear-filter" style="margin-left:12px;padding:5px 10px;cursor:pointer">แสดงตรวจรับทั้งหมด</button></div>';
                }
                checksPanel.update(filterHtml + overviewFunding + (checkHtml || section('ตรวจรับ', checksPanel.selectedPeriodId
                    ? '<p style="padding:12px;font-weight:bold">งวดนี้ยังไม่มีรายการตรวจรับ</p>' : table([], []))));
                };
                checksPanel.renderFilteredChecks(checksPanel.selectedPeriodId);
                if (!checksPanel.filterEventsBound) {
                    checksPanel.filterEventsBound = true;
                    checksPanel.body.on('click', function (event) {
                        event.stopEvent();
                        checksPanel.renderFilteredChecks(0);
                    }, null, {delegate: '.contract-checks-clear-filter'});
                }
                var preflightPanel=tabs.items.get(4);
                var preflightFunding = overviewFunding;
                Ext.each(data.checks, function (check) {
                    preflightFunding += fundBadge('ตรวจรับ ' + (check.c_code || check.ir_code || '') + ' / งวดเงินที่ ' + check.payment_period,
                        check, children(data.contracts, 'sp_tor_contract_id', check.linked_contract_id)[0]);
                });
                preflightPanel.update(preflightFunding + preflightControls(data.checks, data.can_manage_edit));
                preflightPanel.overviewData = data;
                function renderEditActions(checkId) {
                    var host = preflightPanel.body.dom.querySelector('.checking-edit-actions');
                    if (!host) return;
                    var currentData = preflightPanel.overviewData || data;
                    var selectedCheck = null;
                    Ext.each(currentData.checks, function (check) {
                        if (Number(check.sp_check_period_hdr_id) === Number(checkId)) selectedCheck = check;
                    });
                    if (!selectedCheck) { host.innerHTML = ''; return; }
                    host.innerHTML = currentData.can_manage_edit && Ext.editCheckingOverview
                        ? '<button type="button" class="checking-edit-action checking-edit-open" style="padding:7px 12px;border:1px solid #93b5e2;border-radius:6px;background:#fff;color:#15428b;cursor:pointer">แก้ไขข้อมูลตรวจรับ</button>'
                        : '';
                    var statusHost = preflightPanel.body.dom.querySelector('.checking-accounting-status');
                    if (statusHost) {
                        var badges = [];
                        function badge(text, bg, color) { badges.push('<span style="display:inline-block;padding:5px 9px;border-radius:5px;background:'+bg+';color:'+color+';font-weight:bold">'+encode(text)+'</span>'); }
                        if (Number(selectedCheck.payment_enabled) === 2) badge('ยกเลิกเบิก', '#fff1f1', '#a12828');
                        else if (Number(selectedCheck.payment_enabled) === 1 && Number(selectedCheck.payment_status_last) === 3) badge('ทักท้วง', '#fff1e5', '#a14a00');
                        else if (Number(selectedCheck.payment_enabled) === 1 && Number(selectedCheck.payment_status_last) === 11) badge('จ่ายแล้ว', '#edf9f1', '#22673b');
                        var labels = {3:'ดึงไปรอลงบัญชี', 4:'บันทึกบัญชีแล้ว · รอยืนยัน GX', 5:'ลงบัญชี GX', 6:'ลงบัญชี GL', 9:'ยกเลิกบันทึกบัญชี'};
                        Ext.each(selectedCheck.accounting_statuses || [], function (status) {
                            if (labels[Number(status)]) badge(labels[Number(status)], '#edf2ff', '#2946a6');
                        });
                        if (Number(selectedCheck.accounting_cancel_status) === 1) badge('ส่งคำร้องยกเลิกบัญชีแล้ว', '#fff8e5', '#855a10');
                        statusHost.innerHTML = badges.length ? badges.join('') : '<span style="color:#64748b">ยังไม่มีสถานะบัญชี</span>';
                    }
                }
                var preflightSelect = preflightPanel.body.dom.querySelector('.checking-preflight-select');
                if (preflightSelect) renderEditActions(preflightSelect.value);
                if(!preflightPanel.preflightBound){
                    preflightPanel.preflightBound=true;
                    preflightPanel.body.on('change', function (event, select) {
                        if (select && select.className.indexOf('checking-preflight-select') !== -1) {
                            analysisRun++;
                            var runButton = preflightPanel.body.dom.querySelector('.checking-preflight-run');
                            var results = preflightPanel.body.dom.querySelector('.checking-preflight-results');
                            if (runButton) { runButton.disabled = false; runButton.textContent = 'วิเคราะห์ก่อนส่งเบิก'; }
                            if (results) results.innerHTML = '<p style="color:#64748b">กดปุ่มเพื่อเริ่มตรวจสอบรายการที่เลือก</p>';
                            renderEditActions(select.value);
                        }
                    }, null, {delegate: '.checking-preflight-select'});
                    preflightPanel.body.on('click', function (event, button) {
                        event.stopEvent();
                        var currentData = preflightPanel.overviewData || data;
                        var select = preflightPanel.body.dom.querySelector('.checking-preflight-select');
                        var selectedCheck = null;
                        Ext.each(currentData.checks, function (check) { if (select && Number(check.sp_check_period_hdr_id) === Number(select.value)) selectedCheck = check; });
                        if (!selectedCheck) return;
                        if (button.className.indexOf('checking-edit-open') !== -1) {
                            if (!currentData.can_manage_edit || !Ext.editCheckingOverview) return;
                            Ext.editCheckingOverview(Number(selectedCheck.sp_check_period_hdr_id), function () {
                                reloadOverview();
                                if (options.onUpdated) options.onUpdated();
                            });
                        }
                    }, null, {delegate: '.checking-edit-action'});
                    preflightPanel.body.on('click',function(event,button){
                        var select=preflightPanel.body.dom.querySelector('.checking-preflight-select');
                        var output=preflightPanel.body.dom.querySelector('.checking-preflight-results');
                        if(!select||!output)return;
                        var params={};for(var key in requestParams)if(Object.prototype.hasOwnProperty.call(requestParams,key))params[key]=requestParams[key];
                        params.sp_check_period_hdr_id=Number(select.value);params.preflight=1;
                        var run=++analysisRun;button.disabled=true;button.textContent='กำลังตรวจสอบ...';
                        output.innerHTML='<p style="color:#15428b">กำลังอ่านข้อมูลล่าสุดและตรวจสอบเงื่อนไข...</p>';
                        Ext.Ajax.request({url:'tor/api/contractDetails.php',method:'GET',params:params,callback:function(request,success,response){
                            if(win.isDestroyed||run!==analysisRun)return;
                            var result;try{result=Ext.decode(response.responseText);}catch(ignore){result=null;}
                            if(!success||!result||!result.success){button.disabled=false;button.textContent='วิเคราะห์ก่อนส่งเบิก';output.innerHTML='<p style="color:#a12828">'+encode(result&&result.msg?result.msg:'วิเคราะห์ไม่สำเร็จ กรุณาลองอีกครั้ง')+'</p>';return;}
                            if (result.check) {
                                Ext.each(preflightPanel.overviewData.checks, function (item, index) {
                                    if (Number(item.sp_check_period_hdr_id) === Number(result.check.sp_check_period_hdr_id)) preflightPanel.overviewData.checks[index] = result.check;
                                });
                                renderEditActions(result.check.sp_check_period_hdr_id);
                            }
                            var analysis=result.analysis,html='<p style="color:#52647b">ใบตรวจรับ '+encode(analysis.check_code)+' · งวดเงินที่ '+encode(analysis.payment_period)+' · ตรวจสอบเมื่อ '+encode(analysis.analyzed_at)+'</p>';
                            var step=0;
                            function showStep(){
                                if(win.isDestroyed||run!==analysisRun)return;
                                if(step<analysis.rules.length){html+=preflightRule(analysis.rules[step],step);step++;output.innerHTML=html+'<p style="color:#52647b">ตรวจแล้ว '+step+'/'+analysis.rules.length+' ข้อ</p>';setTimeout(showStep,180);return;}
                                var label=analysis.ready?'ผ่านครบ 5 เงื่อนไขที่ตรวจสอบ':('พบ '+analysis.blocked+' ข้อที่ต้องแก้ไข และ '+analysis.warnings+' ข้อที่ต้องตรวจสอบเพิ่ม');
                                output.innerHTML=html+'<div style="padding:14px;background:'+(analysis.ready?'#edf9f1':'#fff8e5')+';border-radius:6px;font-weight:bold">'+encode(label)+'</div>';
                                button.disabled=false;button.textContent='วิเคราะห์อีกครั้ง';
                            }
                            showStep();
                        }});
                    },null,{delegate:'.checking-preflight-run'});
                }
            }
        });
        }
        reloadOverview();
    };
}());
