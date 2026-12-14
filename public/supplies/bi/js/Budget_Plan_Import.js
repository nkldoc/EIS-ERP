/* หน้านำเข้าไฟล์แผนงบประมาณ (Excel) -> sp_plan_budget ผ่าน ../api/mnBudgetPlanImport.php */
(function () {
  "use strict";
  const API = "../api/mnBudgetPlanImport.php";
  const $ = (id) => document.getElementById(id);
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const fm = (n) => (n == null || n === "" ? "-" : Number(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
  const fi = (n) => Number(n || 0).toLocaleString("en-US");

  function say(el, html, cls) {
    el.innerHTML = '<div class="alert alert-' + (cls || "info") + ' py-2 mb-0" style="font-size:13px">' + html + "</div>";
  }

  async function call(params, file) {
    const fd = new FormData();
    Object.keys(params).forEach((k) => fd.append(k, params[k]));
    if (file) fd.append("file", file);
    const r = await fetch(API, { method: "POST", body: fd, credentials: "same-origin", cache: "no-store" });
    if (r.status === 401) throw new Error("Session หมดอายุ กรุณาเข้าสู่ระบบใหม่");
    return r.json();
  }

  /* ---------- 1) อัปโหลด ---------- */
  $("piUpload").onclick = async function () {
    const f = $("piFile").files[0];
    if (!f) { say($("piMsg"), "กรุณาเลือกไฟล์ .xlsx ก่อน", "warning"); return; }
    say($("piMsg"), "กำลังอัปโหลดและอ่านไฟล์ ... (ไฟล์ใหญ่ใช้เวลาสักครู่)");
    $("piPreviewBox").style.display = "none";
    try {
      const res = await call({ mode: "UPLOAD" }, f);
      if (!res.success) { say($("piMsg"), esc(res.msg), "danger"); return; }
      const sel = $("piSheet");
      sel.innerHTML = res.sheets.map((s) =>
        '<option value="' + s.index + '"' + (s.index === res.default ? " selected" : "") + ">" + esc(s.name) + (s.hidden ? " (ซ่อนอยู่)" : "") + "</option>").join("");
      $("piStep2").style.display = "";
      renderCandidates(res.candidates || []);
      say($("piMsg"), "อัปโหลดแล้ว: <b>" + esc(res.file) + "</b> — พบ " + res.sheets.length + " ชีต (เลือกชีต \"(สำหรับ EIS)\" ให้อัตโนมัติ ถ้ามี)", "success");
    } catch (e) { say($("piMsg"), esc(e.message), "danger"); }
  };

  function renderCandidates(list) {
    const box = $("piCand");
    if (!list.length) { box.innerHTML = ""; return; }
    box.innerHTML = '<div style="font-size:13px"><b>ยอด "รวมทั้งสิ้น" ของแต่ละชีต</b> — เทียบกับ Excel ที่คุณเห็น แล้วกด "ใช้ชีตนี้"</div>' +
      '<table class="pi-t"><thead><tr><th>ชีต</th><th class="pi-n">แผน</th><th class="pi-n">ลำดับสูงสุด</th><th class="pi-n">L ขออนุมัติ</th><th class="pi-n">M คงเหลือหลังขออนุมัติ</th><th class="pi-n">N อยู่ระหว่างดำเนินการ</th><th class="pi-n">O ยังไม่ดำเนินการ</th><th class="pi-n">P ยกเลิก</th><th></th></tr></thead><tbody>' +
      list.map((c) => { const g = c.grand || {}; return "<tr><td>" + esc(c.name) + '</td><td class="pi-n">' + fi(c.n_plans) + '</td><td class="pi-n">' + fi(c.seq_max) + '</td><td class="pi-n">' + fm(g.l) + '</td><td class="pi-n">' + fm(g.m) + '</td><td class="pi-n">' + fm(g.n) + '</td><td class="pi-n">' + fm(g.o) + '</td><td class="pi-n">' + fm(g.p) +
        '</td><td><button type="button" class="btn btn-outline-primary btn-sm" data-sheet="' + c.index + '">ใช้ชีตนี้</button></td></tr>'; }).join("") + "</tbody></table>";
    box.querySelectorAll("button[data-sheet]").forEach((b) => { b.onclick = () => { $("piSheet").value = b.dataset.sheet; $("piPreview").click(); }; });
  }

  /* ---------- 2) ตัวอย่าง ---------- */
  let LAST = null;
  $("piPreview").onclick = async function () {
    say($("piSummary"), "กำลังอ่านชีตและเทียบกับระบบ ...");
    $("piPreviewBox").style.display = "";
    $("piApplyMsg").innerHTML = "";
    try {
      const res = await call({ mode: "PREVIEW", sheet: $("piSheet").value, year: $("piYear").value });
      if (!res.success) { say($("piSummary"), esc(res.msg), "danger"); $("piDiff").innerHTML = ""; return; }
      LAST = res.summary;
      renderSummary(res.summary);
    } catch (e) { say($("piSummary"), esc(e.message), "danger"); }
  };

  function renderSummary(s) {
    const k = (t, v, sub) => '<div class="pi-k"><small>' + t + "</small><b>" + v + "</b>" + (sub ? "<small>" + sub + "</small>" : "") + "</div>";
    const ft = s.file_totals, dt = s.db_totals;
    let h = k("ชีตที่เลือก", esc(s.sheet), "ไฟล์ " + esc(s.file)) +
      k("จำนวนแผนในไฟล์", fi(s.n_plans) + " แผน", "ลำดับรวมสูงสุด " + fi(s.seq_max) + " (ลำดับแผน " + fi(s.seq_max) + " รายการ คิดเป็น " + fi(s.n_plans) + " แผน)") +
      k("แผนในระบบตอนนี้", fi(dt.n_plans) + " แผน", "ปี " + s.year);
    h += '<table class="pi-t mt-3"><thead><tr><th></th><th class="pi-n">งบประมาณ</th><th class="pi-n">จำนวนเงินขออนุมัติ (L)</th><th class="pi-n">คงเหลือหลังขออนุมัติ (M)</th></tr></thead><tbody>' +
      "<tr><td>ในไฟล์ Excel</td><td class=\"pi-n\">" + fm(ft.budget) + '</td><td class="pi-n">' + fm(ft.approve) + '</td><td class="pi-n">' + fm(ft.remain) + "</td></tr>" +
      "<tr><td>ในระบบ (ก่อนนำเข้า)</td><td class=\"pi-n\">" + fm(dt.budget) + '</td><td class="pi-n">' + fm(dt.approve) + '</td><td class="pi-n">' + fm(dt.remain) + "</td></tr></tbody></table>";
    if (s.grand) h += '<div class="mt-2" style="font-size:13px"><b>ยอด "รวมทั้งสิ้น" ของ Excel (แสดงเป็นกล่อง 1-6 บนแดชบอร์ด):</b> I ยอดงบประมาณที่ได้รับจัดสรร ' + fm(s.grand.i) + " · L ยอดการจองเงิน " + fm(s.grand.l) + " · M ยอดคงเหลือหลังขออนุมัติ " + fm(s.grand.m) + " · N คงเหลืออยู่ระหว่างดำเนินการ " + fm(s.grand.n) + " · O คงเหลือยังไม่ดำเนินการ " + fm(s.grand.o) + " · P ยกเลิกไม่ดำเนินการ " + fm(s.grand.p) + "</div>";
    h += '<div class="mt-2" style="font-size:13px">ยอดรวมเฉพาะแถวที่มีรหัสแผน: คงเหลืออยู่ระหว่างดำเนินการ (N) ' + fm(ft.remain_wip) + " · คงเหลือยังไม่ดำเนินการ (O) " + fm(ft.remain_notstart) + " · ยกเลิกไม่ดำเนินการ (P) " + fm(ft.cancel) + "</div>";
    h += '<div class="mt-2" style="font-size:13px"><b>สถานะในไฟล์:</b> ' +
      Object.keys(s.status).map((n) => esc(n) + " " + fi(s.status[n])).join(" · ") + "</div>";
    const c = s.changes;
    h += '<div class="mt-2" style="font-size:13px"><b>แผนที่ข้อมูลต่างจากระบบ:</b> สถานะ ' + fi(c.status) + " · ขออนุมัติ " + fi(c.approve) + " · คงเหลือ " + fi(c.remain) +
      " · เลขหนังสือ " + fi(c.doc) + " · เลข PR " + fi(c.pr) + " · งบ " + fi(c.budget) + "</div>";
    if (s.n_new) h += '<div class="mt-2" style="font-size:13px">แผนใหม่ที่ไม่มีในระบบ (จะเพิ่มให้) <b>' + fi(s.n_new) + "</b> แผน: " + s.new_codes.map(esc).join(", ") + (s.n_new > s.new_codes.length ? " ..." : "") + "</div>";
    if (s.n_only_db) h += '<div class="mt-2 pi-warn" style="font-size:13px">แผนที่มีในระบบแต่ไม่อยู่ในไฟล์ <b>' + fi(s.n_only_db) + "</b> แผน (ไม่แตะต้อง): " + s.only_db.map(esc).join(", ") + (s.n_only_db > s.only_db.length ? " ..." : "") + "</div>";
    $("piSummary").innerHTML = h;

    if (!s.samples.length) { $("piDiff").innerHTML = '<span class="text-muted">ไม่มีความต่าง (ข้อมูลในระบบตรงกับไฟล์แล้ว)</span>'; return; }
    $("piDiff").innerHTML = '<table class="pi-t"><thead><tr><th>รหัสแผน</th><th>ฟิลด์</th><th>ในระบบ</th><th>ในไฟล์</th></tr></thead><tbody>' +
      s.samples.map((x) => x.diff.map((d, i) =>
        "<tr>" + (i === 0 ? '<td rowspan="' + x.diff.length + '" style="white-space:nowrap">' + esc(x.plan_code) + "</td>" : "") +
        "<td>" + esc(d[0]) + "</td><td>" + esc(d[1]) + "</td><td>" + esc(d[2]) + "</td></tr>").join("")).join("") + "</tbody></table>";
  }

  /* ---------- 3) นำเข้า ---------- */
  $("piApply").onclick = async function () {
    if (!LAST) return;
    if (!confirm("ยืนยันนำเข้า " + LAST.n_plans + " แผน ปี " + LAST.year + " จากชีต\n\"" + LAST.sheet + "\" ?\n(ระบบสำรองข้อมูลเดิมให้ก่อนนำเข้า)")) return;
    say($("piApplyMsg"), "กำลังนำเข้า ...");
    try {
      const res = await call({ mode: "APPLY", sheet: $("piSheet").value, year: $("piYear").value, confirm: 1 });
      if (!res.success) { say($("piApplyMsg"), esc(res.msg), "danger"); return; }
      say($("piApplyMsg"), "✔ " + esc(res.msg) + " — อัปเดต " + fi(res.updated) + " แผน เพิ่มใหม่ " + fi(res.inserted) + " แผน · สำรองข้อมูลเดิมที่ตาราง <b>" + esc(res.backup) + "</b>", "success");
      renderSummary(Object.assign({}, res.summary, { db_totals: res.summary.file_totals && { n_plans: res.summary.n_plans, budget: res.summary.file_totals.budget, approve: res.summary.file_totals.approve, remain: res.summary.file_totals.remain } }));
      loadLog();
    } catch (e) { say($("piApplyMsg"), esc(e.message), "danger"); }
  };

  /* ---------- ประวัติ ---------- */
  async function loadLog() {
    try {
      const res = await call({ mode: "LOG" });
      if (!res.success) { $("piLog").innerHTML = '<span class="pi-warn">' + esc(res.msg) + "</span>"; return; }
      if (!res.data.length) { $("piLog").innerHTML = '<span class="text-muted">ยังไม่มีประวัติการนำเข้า</span>'; return; }
      $("piLog").innerHTML = '<table class="pi-t"><thead><tr><th>วันที่</th><th>ปี</th><th>ไฟล์ / ชีต</th><th class="pi-n">แผน</th><th class="pi-n">ลำดับสูงสุด</th><th class="pi-n">อัปเดต</th><th class="pi-n">เพิ่ม</th><th class="pi-n">ขออนุมัติรวม</th></tr></thead><tbody>' +
        res.data.map((r) => "<tr><td>" + esc(r.d_import) + "</td><td>" + esc(r.i_year) + "</td><td>" + esc(r.c_file_name) + "<br><small>" + esc(r.c_sheet_name) + '</small></td><td class="pi-n">' + fi(r.n_rows) +
          '</td><td class="pi-n">' + fi(r.n_seq_max) + '</td><td class="pi-n">' + fi(r.n_updated) + '</td><td class="pi-n">' + fi(r.n_inserted) + '</td><td class="pi-n">' + fm(r.f_approve_total) + "</td></tr>").join("") + "</tbody></table>";
    } catch (e) { $("piLog").innerHTML = '<span class="pi-warn">' + esc(e.message) + "</span>"; }
  }
  loadLog();
})();
