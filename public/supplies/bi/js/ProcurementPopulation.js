(function () {
  'use strict';
  var labels = ['ยกเลิก / ไม่ใช้งาน', 'PR ก่อนปีงบประมาณ', 'โครงการต่อเนื่องหลัก', '', 'ประเภทอื่น วันที่เริ่มก่อนปีงบประมาณหรือไม่ระบุวันที่', 'รายการที่ผ่านเงื่อนไขเดิม'];
  function group(row) {
    if (Number(row.i_type_bg) === 10 || Number(row.i_is_notor) > 0) return -1;
    if (Number(row.i_enabled) !== 1) return 0;
    var type = Number(row.i_type_bg);
    if (type === 12) return 1;
    if ([2, 3, 8].indexOf(type) >= 0) return 2;
    var code = String(row.pr_code), year = Number(code.slice(2, 6)) - 543 + (Number(code.slice(6, 8)) >= 10 ? 1 : 0);
    var date = String(row.procurement_start_date || '').slice(0, 10);
    return !date || date < (year - 1) + '-10-01' || date >= year + '-10-01' ? 4 : 5;
  }
  function render(rows, openDetails) {
    var host = document.getElementById('prPopulationExplanation');
    if (!host) {
      host = document.createElement('article'); host.id = 'prPopulationExplanation'; host.className = 'panel';
      var anchor = document.querySelector('.report-scope-bar');
      if (!anchor) return;
      anchor.insertAdjacentElement('afterend', host);
    }
    rows = rows.filter(function (row) { return group(row) >= 0; });
    var selected = host.dataset.month || '';
    var months = Array.from(new Set(rows.map(function (row) { return String(row.pr_code).slice(2, 8); }))).sort();
    var allRows = rows;
    rows = rows.filter(function (row) { return !selected || String(row.pr_code).slice(2, 8) === selected; });
    var groups = labels.map(function () { return []; });
    rows.forEach(function (row) { groups[group(row)].push(row); });
    var previousExcluded = rows.length - groups[5].length;
    var percent = rows.length ? groups[5].length / rows.length * 100 : 0;
    host.innerHTML = '<div class="population-heading"><h2>คำอธิบายจำนวน PR</h2></div><p class="muted">นับตามเดือนของเลข PR · คลิกจำนวนเพื่อดูรายการในแต่ละกลุ่ม</p><div class="population-card pipeline-step"><header><b>PR ทั้งหมดตามเลขเอกสาร</b><button type="button" class="population-total" data-population="all">' + rows.length.toLocaleString('th-TH') + '</button></header><div class="pipeline-amount"><span>จำนวนรวม</span><b>' + rows.length.toLocaleString('th-TH') + ' PR</b></div><div class="pipeline-funds population-groups">' + labels.map(function (label, index) {
      if (index === 3) return '';
      var text = index === 5 ? 'เริ่มภายในปีงบประมาณ (ผ่านเงื่อนไขเดิม)' : index === 4 ? 'เริ่มก่อนปีงบประมาณ / ไม่ระบุวันที่' : label;
      return '<div><span>' + text + '</span><button type="button" data-population="' + index + '">' + groups[index].length.toLocaleString('th-TH') + ' PR</button></div>';
    }).join('') + '</div><div class="population-subtotal"><span>กลุ่มที่เคยตัดออกตามเงื่อนไขเดิม</span><b>' + previousExcluded.toLocaleString('th-TH') + ' PR</b></div><div class="progress green-bar"><span style="width:' + percent.toFixed(1) + '%"></span></div><small>' + percent.toFixed(1) + '% เริ่มภายในปีงบประมาณตามเงื่อนไขเดิม</small></div><p class="population-note muted">แต่ละกลุ่มนับไม่ซ้ำกัน · วันที่เริ่มจริงอาจอยู่ก่อนเดือนของเลข PR · ไม่รวมรายการไม่มี TOR และเลขต่อท้าย /ปี พ.ศ.</p>';
    host.querySelectorAll('[data-population]').forEach(function (button) {
      button.onclick = function () { var key = button.dataset.population; openDetails('', '', key === 'all' ? rows : groups[Number(key)], key === 'all' ? 'PR ทั้งหมดตามเลขเอกสาร' : labels[Number(key)]); };
    });
    var select = document.createElement('select');
    select.setAttribute('aria-label', 'เดือนจากเลข PR สำหรับคำอธิบายจำนวน');
    select.innerHTML = '<option value="">รวมทุกเดือนที่เลือก</option>' + months.map(function (month) { return '<option value="' + month + '">' + month.slice(4) + '/' + month.slice(0, 4) + '</option>'; }).join('');
    select.value = selected;
    select.onchange = function () { host.dataset.month = select.value; render(allRows, openDetails); };
    host.querySelector('.population-heading').appendChild(select);
  }
  window.procurementPopulation = { group: group, render: render };
}());
