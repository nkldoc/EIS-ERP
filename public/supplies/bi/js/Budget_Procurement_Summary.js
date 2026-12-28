/* สรุปรายงานยอดปริมาณการจัดซื้อจัดจ้าง
 * ข้อมูลงบประมาณ/ยอดจอง : ../api/List_Rep_Budget_Monitoring_Dashboard.php  (ชุดเดียวกับ Dashboard งบประมาณ)
 * จำนวนเรื่อง/ตามแผน-นอกแผน : ../api/List_DetailBgV5.php (PR/PO รายเรื่อง, plan_status 1=ตามแผน 2=นอกแผน)
 * ยอดทำสัญญา = การ์ด "จองสัญญา (PO)" ของ Dashboard (ผลรวม f_amt ของ PR ที่ has_po > 0)
 */
(function () {
  "use strict";

  const API_BUDGET = "../api/List_Rep_Budget_Monitoring_Dashboard.php";
  const API_DETAIL = "../api/List_DetailBgV5.php";
  const API_PLANS = "../api/List_Budget_Procurement_ByAsset.php";
  const API_PRSTATUS = "../api/List_Budget_Procurement_PrStatus.php";
  const EPS = 0.005;
  const COLORS = ["#ea4335", "#fbbc04", "#34a853", "#ff6d01", "#46bdc6", "#7baaf7", "#f07b72", "#9b59b6"];

  const num = (v) => Number(v) || 0;
  const fmt = (n) => "฿" + num(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const pct = (n) => num(n).toFixed(2) + "%";
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const ratio = (a, b) => (b > 0 ? (a / b) * 100 : 0);

  const qs = new URL(window.location.href).searchParams;
  const yearTh = Number(qs.get("year_th")) || new Date().getFullYear() + 543;
  const yearEn = Number(qs.get("year_en")) || yearTh - 543;
  // ตรงกับ Dashboard: ศูนย์ต้นทุนเริ่มต้น 38 (รับจาก URL ได้) และนับเฉพาะ 4 แหล่งเงินหลัก (all_funds=1 เพื่อดูทุกแหล่ง)
  const dcCostId = qs.get("dc_cost_id") || "38";
  const allFunds = qs.get("all_funds") === "1";
  // ข้อมูลงบเหมือนหน้า Budget_Procurement_ByAsset (งบตามแผน 05/06, ค่าเริ่มต้น 06; เปลี่ยนด้วย ?asset_plan=05)
  let ASSET_PLAN = ["05", "06", "all"].includes(qs.get("asset_plan")) ? qs.get("asset_plan") : "all"; // all = รวม 05+06
  // [ผู้ใช้สั่ง] แผน 06 ทำงานเหมือนแผน 05: ตัวเลขคิดจากระบบ (สถานะ "จองเงินแล้ว") ไม่ใช้ยอดจากไฟล์ Excel ที่นำเข้า
  const USE_EXCEL_BOXES = false;
  const isSysPlan = () => ASSET_PLAN === "05" || ASSET_PLAN === "06";
  // เพิ่ม "เงินบริจาค" (แผน 05 ประเภท 09) เพื่อให้ยอดรวมตรงกับชีตแผน 05 (221,808,986 บาท)
  const CANONICAL_FUNDS = ["เงินรายได้ส่วนงาน", "เงินอุดหนุนรัฐบาล", "เงินอุดหนุนกทม.", "เงินสะสมส่วนงาน", "เงินบริจาค"];

  const charts = [];
  let SEL_FUND = null; // แหล่งเงินที่เลือกจากกราฟโดนัท (กราฟประเภทค่าใช้จ่ายจะกรองตามนี้)
  let TYPE_SEL = null; // ประเภทค่าใช้จ่ายที่คลิกจากกราฟประเภท (แสดงรายการแผนในป๊อปอัป)
  let CAT_SEL = null; // หมวดเงินที่คลิกจากตารางหมวดเงิน (แสดงรายการแผนในป๊อปอัป)
  // แผน 05: หมวดเงินตามชีต / แผน 06: ชีตไม่มีหมวดเงิน จึงแยกตามประเภทค่าใช้จ่าย (ตัดรหัสบัญชีหน้าชื่อ ให้ชื่อเดียวกันรวมเป็นหมวดเดียว)
  const catOf = (r) => r.category || (String(r.plan_code || "").indexOf("06-") === 0 ? nameOfExpense(r.bg_expense) : "ไม่ระบุหมวด");
  let TYPE_STATUS = 0; // สถานะที่เลือกในป๊อปอัปหมวดเงิน (0 = ทั้งหมด)
  const STC = { 1: ["#e6f4ea", "#1e7e34", "จองเงินแล้ว"], 2: ["#fdecea", "#c62828", "ยังไม่ได้รับเรื่อง"], 3: ["#fff4e0", "#b26a00", "รอการจองเงิน"], 4: ["#eceff1", "#546e7a", "ยกเลิก"] };
  const stBadge = (s) => { const c = STC[Number(s)] || ["#eee", "#555", "-"]; return `<td style="white-space:nowrap"><span style="background:${c[0]};color:${c[1]};border-radius:10px;padding:2px 8px;font-size:11px;font-weight:600">${c[2]}</span></td>`; };
  function chartOf(id) {
    const old = echarts.getInstanceByDom(document.getElementById(id));
    if (old) old.dispose();
    const c = echarts.init(document.getElementById(id));
    charts.push(c);
    return c;
  }

  function fetchJson(url, params) {
    return $.ajax({ url, method: "GET", data: params, dataType: "text" }).then((t) => JSON.parse(t || "{}"));
  }

  function initYear() {
    const sel = document.getElementById("psYear");
    const cur = new Date().getFullYear() + 543;
    for (let y = cur + 1; y >= cur - 6; y--) sel.add(new Option("พ.ศ. " + y, y));
    sel.value = String(yearTh);
    sel.addEventListener("change", function () {
      window.location.search = "?year_th=" + this.value + "&year_en=" + (Number(this.value) - 543);
    });
    document.getElementById("psYearLabel").textContent = yearTh;
  }

  function initPlanButtons() {
    const box = document.getElementById("psPlanBar");
    if (!box) return;
    const items = [["all", "รวม"], ["05", "05"], ["06", "06"]];
    box.innerHTML = items.map(([v, t]) => `<button type="button" class="ps-chip${v === ASSET_PLAN ? " active" : ""}" data-plan="${v}">${t}</button>`).join("");
    box.addEventListener("click", (e) => {
      const b = e.target.closest("[data-plan]");
      if (!b || b.dataset.plan === ASSET_PLAN) return;
      ASSET_PLAN = b.dataset.plan;
      box.querySelectorAll("[data-plan]").forEach((x) => x.classList.toggle("active", x === b));
      const u = new URL(window.location.href);
      u.searchParams.set("asset_plan", ASSET_PLAN);
      window.history.replaceState(null, "", u);
      document.getElementById("psBody").style.display = "none";
      document.getElementById("psLoading").style.display = "";
      load();
    });
  }

  /* ชื่อสถานะที่ 3 ตามแผนที่ดู: แผน 06 = "อยู่ระหว่างดำเนินการ" (ตาม Excel: จองเงินแล้วบางส่วน) / อื่น ๆ = "รอการจองเงิน" */
  function setWaitName() {
    const is06 = false; // [ผู้ใช้สั่ง] แผน 06 ใช้ชื่อสถานะเหมือนแผน 05 (ไม่ตาม Excel)
    const name = is06 ? "อยู่ระหว่างดำเนินการ" : "รอการจองเงิน";
    STC[3][2] = name;
    ST_NAME[3] = name;
    const card = document.querySelector('.ps-st[data-st="3"]');
    if (card) {
      card.querySelector(".ps-kpi-t").textContent = "3 " + (is06 ? "คงเหลือ" : "") + name;
      card.querySelector(".ps-kpi-s").textContent = is06 ? "จองเงินไปแล้วบางส่วน ยังมีงบเหลือให้ซื้อต่อ" : "สถานะ: รอการจองเงิน";
    }
  }

  function load() {
    setWaitName();
    Promise.all([
      fetchJson(API_BUDGET, { fn: "List_QueryParam", year_th: yearTh, year_en: yearEn, dc_cost_id: dcCostId, asset_only: 1, asset_plan: ASSET_PLAN }),
      fetchJson(API_DETAIL, { fn: "List_QueryParam", year_th: yearTh, year_en: yearEn, dc_cost_id: dcCostId, asset_plan: ASSET_PLAN }),
      fetchJson(API_PLANS, { fn: "List_ByAsset", year_th: yearTh, year_en: yearEn }).catch(() => ({ data: [] })),
    ])
      .then(([b, d, pl]) => {
        const budget = (Array.isArray(b.data) ? b.data : []).filter((r) => String(r.budget_year) === String(yearTh))
          .filter((r) => allFunds || CANONICAL_FUNDS.concat(["ไม่ระบุแหล่งเงิน"]).includes(String(r.c_name || "").trim()));
        const fundIds = new Set(budget.map((r) => String(r.dc_expense_budget_type_id)));
        const prs = (Array.isArray(d.data) ? d.data : []).filter((r) => num(r.f_amt) > EPS && fundIds.has(String(r.dc_expense_budget_type_id)));
        RAW.budget = budget;
        RAW.prs = prs;
        RAW.plans = Array.isArray(pl.data) ? pl.data : [];
        RAW.xl = pl && pl.xl_totals ? pl.xl_totals : null;
        selectedFunds = parseFundParam(qs.get("fund_id"));
        buildFundButtons();
        document.getElementById("psLoading").style.display = "none";
        document.getElementById("psBody").style.display = "";
        // กราฟต้อง init หลังแสดง container แล้ว
        applyFund();
      })
      .catch((e) => {
        console.error(e);
        document.getElementById("psLoading").textContent = "ดึงข้อมูลไม่สำเร็จ";
      });
  }

  /* ---------- ปุ่มเลือกแหล่งเงิน ---------- */
  const RAW = { budget: [], prs: [], plans: [], xl: null };
  // แหล่งเงินที่เลือกได้หลายแหล่ง (ว่าง = ทุกแหล่งเงิน)
  let selectedFunds = new Set();
  const isAllFunds = () => selectedFunds.size === 0;
  const fundMatch = (id) => isAllFunds() || selectedFunds.has(String(id));
  // นับยอดตามแผน (ยอดจองรายแผน) : แผน 05 เมื่อเลือกทุกแหล่งเงิน / แผน 06 ทั้งทุกแหล่งเงินและเมื่อเลือกแหล่งเงิน (ให้กล่อง ตาราง กราฟ ตรงกัน)
  const planBasedBoxes = () => ASSET_PLAN === "all" || (isSysPlan() && (isAllFunds() || ASSET_PLAN === "06"));
  // แผน 06 นับแผนสถานะ 3 (อยู่ระหว่างดำเนินการที่จองบางส่วน) เป็นยอดใช้ด้วย / แผน 05 นับเฉพาะสถานะ 1 / รวม = 05 บวก 06 ตามกฎของแต่ละแผน
  const is06Row = (r) => String(r.plan_code || "").indexOf("06-") === 0;
  const wipCounts = (r) => Number(r.status) === 3 && (ASSET_PLAN === "06" || (ASSET_PLAN === "all" && is06Row(r)));
  const usedRow = (r) => Number(r.status) === 1 || wipCounts(r);
  const parseFundParam = (v) => new Set((v || "").split(",").map((s) => s.trim()).filter((s) => s && s !== "all"));

  function buildFundButtons() {
    const m = new Map();
    RAW.budget.forEach((r) => {
      const id = String(r.dc_expense_budget_type_id);
      if (!m.has(id)) m.set(id, { id, name: r.dc_expense_budget_type || r.c_name || "ไม่ทราบแหล่งเงิน", budget: 0 });
      m.get(id).budget += num(r.f_budget_real);
    });
    RAW.prs.forEach((r) => {
      const id = String(r.dc_expense_budget_type_id);
      if (!m.has(id)) m.set(id, { id, name: r.dc_expense_budget_type || "ไม่ทราบแหล่งเงิน", budget: 0 });
    });
    // แผน 06: ถ้าแผนที่ไม่มีแหล่งเงิน (fund 0) ทั้งหมดเป็นแถว "คงเหลือยังไม่ได้จอง" ของแผนที่แบ่งแหล่งเงิน ไม่ใช่แหล่งเงินจริง -> ไม่แสดงปุ่ม
    // (ยอดนี้ยังรวมใน "รวมทุกแหล่งเงิน" กล่อง 6 และรายการแผน)
    const zeroRows = ASSET_PLAN === "06" ? RAW.plans.filter((r) => String(r.plan_code).indexOf("06-") === 0 && r.fund_id === 0) : [];
    const hideZeroFund = zeroRows.length > 0 && zeroRows.every(isUnreservedRow);
    const list = Array.from(m.values()).filter((f) => !(hideZeroFund && f.id === "0")).sort((a, b) => b.budget - a.budget);
    selectedFunds = new Set([...selectedFunds].filter((id) => m.has(id)));
    const isActive = (id) => (id === "all" ? isAllFunds() : selectedFunds.has(id));
    const btn = (id, name) => `<button type="button" class="ps-chip${isActive(id) ? " active" : ""}" data-id="${esc(id)}">${esc(name)}</button>`;
    $("#psFundBar").html('<span class="ps-chip-label">แหล่งเงิน:</span>' + btn("all", "รวมทุกแหล่งเงิน") + list.map((f) => btn(f.id, f.name)).join(""));
    const refreshFundUi = () => {
      $("#psFundBar .ps-chip").each(function () { $(this).toggleClass("active", isActive(String($(this).data("id")))); });
      const u = new URL(window.location.href);
      if (isAllFunds()) u.searchParams.delete("fund_id"); else u.searchParams.set("fund_id", [...selectedFunds].join(","));
      window.history.replaceState(null, "", u);
      applyFund();
    };
    // คลิกชิ้นในกราฟโดนัท = เลือกแหล่งเงินเดียวกับปุ่มด้านบน (กล่อง ตาราง กราฟ เปลี่ยนตาม) คลิกซ้ำเพื่อกลับไปทุกแหล่งเงิน
    state.pickFundByName = (name) => {
      let id = null;
      $("#psFundBar .ps-chip").each(function () { if ($(this).text().trim() === String(name).trim() && String($(this).data("id")) !== "all") id = String($(this).data("id")); });
      if (id === null) return;
      selectedFunds = (selectedFunds.size === 1 && selectedFunds.has(id)) ? new Set() : new Set([id]);
      refreshFundUi();
    };
    $("#psFundBar").off("click").on("click", ".ps-chip", function () {
      const id = String($(this).data("id"));
      if (id === "all") selectedFunds = new Set();
      else if (selectedFunds.has(id)) selectedFunds.delete(id);
      else selectedFunds.add(id);
      refreshFundUi();
    });
  }

  // แผน 06: ยังไม่นับ PR ที่ระบุว่าตามแผน แต่เลข PR ไม่อยู่ในช่องเลข PR ของแผนใดเลย (เช่น PR25691000071 รหัสแผนไม่มีจริง รอ user ยืนยัน)
  // มีผลทุกกล่อง/ตาราง/ป๊อปอัป ; ตั้งเป็น false เพื่อกลับไปนับ
  const HIDE_UNMATCHED_PLAN_PR = false; // PR25691000071 แก้รหัสแผนเป็น 06-MSD-000-001-2570 แล้ว (2569-12-21) จึงเลิกซ่อน
  function unmatchedPlanPrFilter() {
    if (!HIDE_UNMATCHED_PLAN_PR || ASSET_PLAN !== "06") return () => true;
    const codes = new Set();
    RAW.plans.forEach((p) => { if (String(p.plan_code).indexOf("06-") === 0) String(p.pr_code || "").split(",").forEach((c) => { c = c.trim(); if (c) codes.add(c); }); });
    if (!codes.size) return () => true; // โหลดข้อมูลแผนไม่ได้: ไม่กรอง
    return (r) => num(r.plan_status) !== 1 || codes.has(String(r.c_code || "").trim());
  }

  function applyFund() {
    const ok = (r) => fundMatch(r.dc_expense_budget_type_id);
    const keep = unmatchedPlanPrFilter();
    render(RAW.budget.filter(ok), RAW.prs.filter((r) => ok(r) && keep(r)));
    renderCharts();
  }

  /* ---------- aggregate ---------- */
  const state = {};

  function nameOfExpense(s) {
    const t = String(s || "");
    const i = t.indexOf(" : ");
    return (i >= 0 ? t.slice(i + 3) : t).trim() || "ไม่ระบุ";
  }

  function render(budget, prs) {
    const funds = new Map();
    const types = new Map();
    let totBudget = 0, totContract = 0;

    budget.forEach((r) => {
      const bud = num(r.f_budget_real);
      if (Math.abs(bud) < EPS) return;
      totBudget += bud;

      const fid = String(r.dc_expense_budget_type_id);
      const f = funds.get(fid) || { name: r.dc_expense_budget_type || r.c_name || "ไม่ทราบแหล่งเงิน", budget: 0, contract: 0, ids: new Set() };
      f.budget += bud;
      funds.set(fid, f);

      const tn = nameOfExpense(r.bg_expense);
      const t = types.get(tn) || { name: tn, budget: 0, contract: 0, ids: new Set() };
      t.budget += bud;
      types.set(tn, t);
    });

    // จำนวนรายการ = PR ทั้งหมด (นับแถวเหมือนการ์ด "PR ตามแผน / นอกแผน" ใน Dashboard)
    // ยอดทำสัญญา = "จองสัญญา (PO)" = ผลรวม f_amt ของ PR ที่มี PO แล้ว (has_po > 0)
    const plan = { 1: { amt: 0, ids: new Set(), po: 0 }, 2: { amt: 0, ids: new Set(), po: 0 }, 0: { amt: 0, ids: new Set(), po: 0 } };
    const allIds = new Set();
    let poCount = 0;
    const planReserved = { 1: 0, 2: 0, 0: 0 };
    const usedRows = []; // ยอดจองแล้วแยกแหล่งเงิน x ประเภทค่าใช้จ่าย (ใช้กับกราฟ)
    const getF = (r) => {
      const fid = String(r.dc_expense_budget_type_id);
      if (!funds.has(fid)) funds.set(fid, { name: r.dc_expense_budget_type || "ไม่ทราบแหล่งเงิน", budget: 0, contract: 0, ids: new Set() });
      return funds.get(fid);
    };
    const getT = (r) => {
      const tn = nameOfExpense(r.bg_expense);
      if (!types.has(tn)) types.set(tn, { name: tn, budget: 0, contract: 0, ids: new Set() });
      return types.get(tn);
    };
    const code06 = new Set();
    if (ASSET_PLAN === "all") RAW.plans.forEach((p) => { if (is06Row(p)) String(p.pr_code || "").split(",").forEach((c) => { c = c.trim(); if (c) code06.add(c); }); });
    let totPoReserve06 = 0; // รวม: ยอดจองเงินของ PR ที่มี PO ของแผน 06 (ใช้คิดกล่อง 5 ส่วนแผน 06)
    let totPoReserve = 0; // ยอดจองเงิน (ขั้น PR) ของ PR ที่มี PO แล้ว ใช้คิดกล่อง 5 ของแผน 06
    prs.forEach((r, idx) => {
      const ps = num(r.plan_status) === 1 ? 1 : num(r.plan_status) === 2 ? 2 : 0;
      const amt = num(r.f_amt);
      planReserved[ps] += amt;
      // นับตาม PR (tor_id) ไม่ใช่ตามแถว: PR ที่จองหลายแหล่งเงินจะนับเป็น 1 รายการ
      const key = r.tor_id != null ? String(r.tor_id) : "row" + idx;
      plan[ps].ids.add(key);
      allIds.add(key);
      const f = getF(r), t = getT(r);
      f.ids.add(key); t.ids.add(key);
      f.reserve = (f.reserve || 0) + amt;
      usedRows.push({ fund: f.name, type: t.name, amt });
      if (num(r.has_po) > 0) {
        plan[ps].amt += amt; plan[ps].po++;
        poCount++;
        totPoReserve += num(r.f_pr_reserve);
        f.poReserve = (f.poReserve || 0) + num(r.f_pr_reserve);
        if (ASSET_PLAN === "all" && code06.has(String(r.c_code || "").trim())) { totPoReserve06 += num(r.f_pr_reserve); f.poReserve06 = (f.poReserve06 || 0) + num(r.f_pr_reserve); }
        totContract += amt;
        f.contract += amt; t.contract += amt;
      }
    });

    const fundList = Array.from(funds.values()).sort((a, b) => b.contract - a.contract);
    const typeList = Array.from(types.values()).sort((a, b) => b.contract - a.contract);
    // ยอดที่ใช้ตามแหล่งเงิน x ประเภท: แผน 05 (ทุกแหล่งเงิน) ใช้ยอดจองจริงของแผนที่จองเงินแล้ว ให้ตรงกับการ์ดและตาราง
    // แผน 06: รวมแผนอยู่ระหว่างดำเนินการที่จองแล้วด้วย ให้ตรงกับกล่อง 2 (444,295,519.89)
    state.usedRows = (planBasedBoxes())
      ? planRowsInView().filter((r) => usedRow(r)).map((r) => ({ fund: r.fund_name || "ไม่ระบุแหล่งเงิน", type: ASSET_PLAN === "06" ? catOf(r) : nameOfExpense(r.bg_expense), amt: Number(r.amount) || 0 }))
      : usedRows;
    Object.assign(state, { fundList, typeList, plan, planReserved, totBudget, totContract, prsView: prs });

    // ยอดการจองเงิน = ผลรวมเงินจองของ PR ทุกรายการ (ตามแผนที่เลือก)
    // แผน 05 (ทุกแหล่งเงิน): ยอดการจองเงิน = ยอดจองจริงของแผนสถานะ "จองเงินแล้ว" (ไม่ใช่วงเงินแผน)
    const recvPlans = (planBasedBoxes()) ? planRowsInView().filter((r) => Number(r.status) === 1) : null;
    const planReceivedAmt = recvPlans ? recvPlans.reduce((a, r) => a + (Number(r.amount) || 0), 0) : null;
    // แผน 06: ยอดการจองเงิน (กล่อง 2) รวมแผนอยู่ระหว่างดำเนินการ (สถานะ 3) ที่จองไปบางส่วนแล้วด้วย ให้ตรงกับยอดรวมของชีต
    // ส่วนกล่อง 3 ยังคิดจากแผนที่ได้รับเรื่องแล้ว (สถานะ 1) เท่านั้น
    const wipReservedAmt = (recvPlans && (ASSET_PLAN === "06" || ASSET_PLAN === "all"))
      ? planRowsInView().filter(wipCounts).reduce((a, r) => a + (Number(r.amount) || 0), 0) : 0;
    const totReserve = planReceivedAmt !== null ? planReceivedAmt + wipReservedAmt : planReserved[1] + planReserved[2] + planReserved[0];
    // แผน 05: คงเหลือ = วงเงินของแผนที่จองเงินแล้ว − ยอดที่จองจริง (ไม่รวมแผนที่ยังไม่จอง)
    const recvLimit = recvPlans ? recvPlans.reduce((a, r) => a + (Number(r.budget) || 0), 0) : null;
    const afterReserve = (recvPlans ? recvLimit : totBudget) - (totReserve - wipReservedAmt);
    // แผน 05: คงเหลือหลังทำสัญญา = วงเงินของแผนที่ PR มี PO แล้ว − ยอดทำสัญญา (ยังไม่มีสัญญา = 0)
    const poCodes = new Set(prs.filter((r) => num(r.has_po) > 0).map((r) => String(r.c_code || "").trim()));
    const poPlanRows = recvPlans
      ? planRowsInView().filter((r) => String(r.pr_code || "").split(",").some((c) => poCodes.has(c.trim())))
      : null;
    // แผน 06: กล่อง 5 = ยอดจองเงินของ PR ที่ทำสัญญาแล้ว − ยอดทำสัญญา (นับรายสัญญา ไม่ซ้อนกับกล่อง 3 และ 6)
    const is06Save = recvPlans !== null && ASSET_PLAN === "06";
    state.is06Save = is06Save;
    // รวม: แผน 06 = ยอดจองเงินของ PR ที่ทำสัญญาแล้ว (เหมือนหน้า 06) + แผน 05 = วงเงินแผนที่ PR มี PO แล้ว (เหมือนหน้า 05)
    const isAllMode = recvPlans !== null && ASSET_PLAN === "all";
    const contractLimit = is06Save ? totPoReserve
      : isAllMode ? totPoReserve06 + poPlanRows.filter((r) => !is06Row(r)).reduce((a, r) => a + (Number(r.budget) || 0), 0)
      : poPlanRows ? poPlanRows.reduce((a, r) => a + (Number(r.budget) || 0), 0) : totBudget;
    state.isAllMode = isAllMode;
    state.poPlanRows = poPlanRows;
    state.contractLimit = contractLimit;
    const save = contractLimit - totContract;
    const planLabel = ASSET_PLAN === "all" ? "แผน 05 + 06" : "แผน " + ASSET_PLAN;
    $("#kpiBudget").text(fmt(totBudget));
    $("#kpiBudgetSub").text("กรอบวงเงิน " + planLabel + " ปีงบประมาณ " + yearTh);
    $("#kpiReserve").text(fmt(totReserve));
    $("#kpiReserveSub").text(recvPlans
      ? "แผนจองเงินแล้ว " + uniqPlans(recvPlans).toLocaleString("en-US") + " แผน · " + pct(ratio(totReserve, totBudget)) + " ของงบจัดสรร"
      : "PR " + allIds.size.toLocaleString("en-US") + " รายการ · " + pct(ratio(totReserve, totBudget)) + " ของงบจัดสรร");
    $("#kpiAfterReserve").text(fmt(afterReserve));
    $("#kpiAfterReserveSub").text(recvPlans ? "วงเงินแผนที่จองแล้ว " + fmt(recvLimit) + " − ยอดการจองเงิน" : "งบจัดสรร − ยอดการจองเงิน");
    $("#kpiContract").text(fmt(totContract));
    $("#kpiContractSub").text("เฉพาะ จองสัญญา (PO) · มี PO แล้ว " + poCount + " รายการ");
    $("#kpiSave").text(fmt(save));
    $("#kpiSaveSub").text(recvPlans
      ? (is06Save ? "ยอดจองเงินของ PR ที่ทำสัญญาแล้ว " + fmt(contractLimit) + " − ยอดทำสัญญา" : "วงเงินแผนที่ทำสัญญาแล้ว " + fmt(contractLimit) + " − ยอดทำสัญญา")
      : "งบจัดสรร − ยอดทำสัญญา · " + pct(ratio(save, totBudget)) + " ของงบจัดสรร");
    setKpiTips(recvPlans !== null);
    // ถ้านำเข้าไฟล์ Excel แล้ว: กล่อง 1-5 แสดงตามคอลัมน์ L-P ของ Excel แทน (ยอดรวมทั้งสิ้น)
    applyExcelBoxes(totBudget);

    renderPlanBoxes();
    renderPlanTable(totBudget, totContract);
    // ยอดที่ใช้ตามแหล่งเงิน: แผน 05 (ทุกแหล่งเงิน) = ยอดจองจริงของแผนที่จองเงินแล้วในแหล่งนั้น (ตรงกับการ์ด)
    // กรณีอื่น = ยอดจองของ PR ในแหล่งนั้น
    const recvMode = planBasedBoxes();
    const recvByFund = {};
    const limitByFund = {};
    if (recvMode) {
      planRowsInView().filter((r) => usedRow(r)).forEach((r) => {
        const k = r.fund_name || "ไม่ระบุแหล่งเงิน";
        recvByFund[k] = (recvByFund[k] || 0) + (Number(r.amount) || 0);
        if (Number(r.status) === 1) limitByFund[k] = (limitByFund[k] || 0) + (Number(r.budget) || 0);
      });
    }
    const conLimitByFund = {};
    if (recvMode && state.poPlanRows) state.poPlanRows.filter((r) => !(ASSET_PLAN === "all" && is06Row(r))).forEach((r) => { const k = r.fund_name || "ไม่ระบุแหล่งเงิน"; conLimitByFund[k] = (conLimitByFund[k] || 0) + (Number(r.budget) || 0); });
    fundList.forEach((f) => { f.conLimit = state.is06Save ? (f.poReserve || 0) : state.isAllMode ? (f.poReserve06 || 0) + (conLimitByFund[f.name] || 0) : recvMode ? (conLimitByFund[f.name] || 0) : f.budget; });
    fundList.forEach((f) => { f.used = recvMode ? (recvByFund[f.name] || 0) : (f.reserve || 0); f.limit = recvMode ? (limitByFund[f.name] || 0) : f.budget; });
    const totUsedFund = recvMode ? Object.values(recvByFund).reduce((a, b) => a + b, 0) : fundList.reduce((a, f) => a + f.used, 0);
    renderFundTable(fundList, totBudget, totContract, totUsedFund);
    renderTypeTable(typeList, totBudget, totContract, allIds.size);
  }

  /* ---------- คลิกกล่องสถานะ: แสดงรายการแผนในสถานะนั้น ---------- */
  let PLAN_LISTS = { 0: [], 1: [], 2: [], 3: [], 4: [] };
  let SEL_ST = null; // null = ปิดรายการ
  const ST_NAME = { 0: "ทั้งหมด", 1: "จองเงินแล้ว", 2: "ยังไม่ได้รับเรื่อง", 3: "รอการจองเงิน", 4: "ยกเลิก" };

  // แผนที่จองหลายแหล่งเงินถูกแยกเป็นหลายแถว (รหัสแผนเดิม) ต้องนับเป็น 1 แผน
  const uniqPlans = (list) => new Set(list.map((r) => String(r.plan_code))).size;

  /* นิยามของการ์ดสรุป (แสดงเมื่อเอาเมาส์ชี้) */
  function setKpiTips(isPlanReceived) {
    const tips = {
      kpiBudget: "ที่มา: งบจัดสรรของปีงบ ทุกแหล่งเงินที่แสดงในหน้านี้\nสูตร: รวมงบจัดสรรของทุกแหล่งเงิน",
      kpiReserve: isPlanReceived
        ? "ที่มา: แผนที่สถานะ \"จองเงินแล้ว\" (แผน 06 รวมแผนอยู่ระหว่างดำเนินการ)\nสูตร: รวมยอดจองเงินจริงของแผนเหล่านั้น"
        : "ที่มา: ยอดจองเงินของ PR ที่ผูกกับแผนที่เลือก\nสูตร: รวมยอดจองเงินของ PR ทั้งหมด",
      kpiAfterReserve: isPlanReceived
        ? "ที่มา: แผน 05 ที่สถานะ \"จองเงินแล้ว\"\nสูตร: วงเงินของแผนที่จองแล้ว − ยอดการจองเงิน"
        : "ที่มา: จากยอดงบจัดสรรและยอดการจองเงิน\nสูตร: งบจัดสรร − ยอดการจองเงิน",
      kpiContract: "ที่มา: PR ที่มีใบจองสัญญา (PO) แล้ว\nสูตร: รวมยอดของ PR ที่มี PO",
      kpiSave: isPlanReceived
        ? (ASSET_PLAN === "06"
          ? "ที่มา: PR ที่มีใบจองสัญญา (PO) แล้ว\nสูตร: ยอดจองเงินของ PR เหล่านั้น − ยอดทำสัญญา (เงินที่จองไว้แต่ไม่ได้ใช้ตามสัญญา) · คลิกเพื่อดูรายการ"
          : "ที่มา: แผน 05 ที่ PR มีใบจองสัญญา (PO) แล้ว\nสูตร: วงเงินของแผนที่ทำสัญญาแล้ว − ยอดทำสัญญา")
        : "ที่มา: จากยอดงบจัดสรรและยอดทำสัญญา\nสูตร: งบจัดสรร − ยอดทำสัญญา",
    };
    Object.entries(tips).forEach(([id, text]) => {
      const card = document.getElementById(id) && document.getElementById(id).closest(".ps-kpi");
      if (card) card.dataset.tip = text;
    });
    bindKpiTips();
  }

  /* กล่องคำอธิบายทันทีเมื่อเอาเมาส์ชี้ (ไม่รอ title) */
  function bindKpiTips() {
    if (bindKpiTips.done) return;
    bindKpiTips.done = true;
    const tip = document.createElement("div");
    tip.style.cssText = "position:fixed;z-index:9999;display:none;max-width:320px;background:#1f2d3d;color:#fff;font-size:12px;line-height:1.5;padding:8px 10px;border-radius:6px;white-space:pre-line;pointer-events:none;box-shadow:0 4px 12px rgba(0,0,0,.25)";
    document.body.appendChild(tip);
    document.addEventListener("mouseover", (e) => {
      const card = e.target.closest && e.target.closest(".ps-kpi[data-tip]");
      if (!card) return;
      tip.textContent = card.dataset.tip;
      tip.style.display = "block";
    });
    document.addEventListener("mousemove", (e) => {
      if (tip.style.display !== "block") return;
      tip.style.left = Math.min(e.clientX + 14, window.innerWidth - 340) + "px";
      tip.style.top = (e.clientY + 16) + "px";
    });
    document.addEventListener("mouseout", (e) => {
      const card = e.target.closest && e.target.closest(".ps-kpi[data-tip]");
      if (card) tip.style.display = "none";
    });
  }
  const fundNote = (r) => (r.fund_note ? ' <span style="color:#d32f2f;font-weight:bold;white-space:nowrap">' + esc(r.fund_note) + "</span>" : "");
  /* แผนที่มีหลาย PR: ช่องเลข PR ของแถวแผนบอกจำนวนใบ แล้วแสดงแต่ละใบเป็นแถวย่อยข้างใต้ */
  const hasItems = (r) => Array.isArray(r.pr_items) && r.pr_items.length > 0;
  const prCell = (r) => (hasItems(r) ? r.pr_items.length + " ใบ" : r.pr_code || "-");
  /* แถวย่อยพับไว้ก่อน กดปุ่ม "▶ N ใบ" เพื่อเปิด/ปิด (จำสถานะไว้ตอนตารางวาดใหม่) */
  const OPEN_SUB = new Set();
  const subKey = (r) => r.plan_code + "|" + (r.fund_id == null ? "" : r.fund_id);
  const subAttr = (r) => `data-sub="${esc(subKey(r))}"${OPEN_SUB.has(subKey(r)) ? "" : ' style="display:none"'}`;
  const prToggle = (r) => (hasItems(r)
    ? `<button type="button" data-toggle="${esc(subKey(r))}" title="กดเพื่อดู/ซ่อนรายการ PR" style="cursor:pointer;border:1px solid #1a56b0;background:#fff;color:#1a56b0;border-radius:12px;padding:2px 10px;font-size:12px;white-space:nowrap">${OPEN_SUB.has(subKey(r)) ? "▼" : "▶"} ${r.pr_items.length} ใบ</button>`
    : esc(r.pr_code || "-"));
  // ดักก่อน (capture) เพื่อไม่ให้การกดปุ่มไปเปิดหน้าต่างสถานะของแถว
  document.addEventListener("click", (e) => {
    const btn = e.target.closest && e.target.closest("[data-toggle]");
    if (!btn) return;
    e.stopPropagation();
    const key = btn.dataset.toggle;
    const open = !OPEN_SUB.has(key);
    if (open) OPEN_SUB.add(key); else OPEN_SUB.delete(key);
    btn.textContent = (open ? "▼" : "▶") + btn.textContent.slice(1);
    btn.closest("tbody").querySelectorAll("tr[data-sub]").forEach((tr) => {
      if (tr.dataset.sub === key) tr.style.display = open ? "" : "none";
    });
  }, true);
  // PR ที่ถูกยกเลิก: แสดง "ยกเลิก" สีแดง และหมายเหตุวันที่/ผู้ยกเลิกต่อท้ายชื่อรายการ
  const itemAmt = (it) => (it.cancelled ? '<span style="color:#c62828;font-weight:bold">ยกเลิก</span>' : it.amount == null ? "ยังไม่จองเงิน" : num(it.amount).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
  const cancelNote = (it) => (it.cancelled ? " (" + (it.cancel_note || "ยกเลิก PR") + ")" : "");
  const itemName = (it) => esc(it.name) + (it.cancelled ? ` <span style="color:#c62828">${esc(cancelNote(it))}</span>` : "");
  const SUB_TD = "background:#f7f9fc;color:#52627a;font-size:12px";

  /* แผน 06 ที่แยกหลายแหล่งเงิน: รวมแถวของแหล่งที่อยู่ในรายการ (ตามตัวกรอง) เป็น 1 แผน 1 แถว
     แหล่งเงินของแต่ละ PR ย้ายไปแสดงที่แถวย่อย / เลือกแหล่งเดียว = มีแถวเดียวอยู่แล้ว ไม่ถูกรวม */
  function mergeFunds(list) {
    const byPlan = new Map();
    list.forEach((r) => {
      if (!byPlan.has(r.plan_code)) byPlan.set(r.plan_code, []);
      byPlan.get(r.plan_code).push(r);
    });
    const out = [];
    byPlan.forEach((rows) => {
      if (rows.length === 1 || !String(rows[0].plan_code).startsWith("06-")) { out.push(...rows); return; }
      const sum = (k) => rows.reduce((a, r) => a + num(r[k]), 0);
      const items = new Map();
      const prs = new Set();
      rows.forEach((r) => {
        String(r.pr_code || "").split(/,\s*/).filter(Boolean).forEach((c) => prs.add(c));
        (r.pr_items || []).forEach((it) => {
          let m = items.get(it.pr);
          if (!m) { m = { ...it, amount: null, funds: [] }; items.set(it.pr, m); }
          if (it.amount != null) { m.amount = num(m.amount) + num(it.amount); m.funds.push(r.fund_name || "ไม่ระบุแหล่งเงิน"); }
        });
      });
      out.push({
        ...rows[0],
        budget: sum("budget"), amount: sum("amount"), remain: sum("remain"),
        // แถว "คงเหลือยังไม่ได้จอง" ไม่ใช่แหล่งเงิน: ไม่ใส่ในชื่อแหล่งเงิน (ยอดคงเหลืออยู่ในช่องคงเหลือ + แถวย่อย "คงเหลือรอดำเนินการ")
        fund_name: [...new Set(rows.filter((r) => !isUnreservedRow(r)).map((r) => r.fund_name || "ไม่ระบุแหล่งเงิน"))].join(" + ") || rows[0].fund_name || "ไม่ระบุแหล่งเงิน",
        fund_split: 1, fund_note: "",
        pr_code: [...prs].join(", ") || null,
        pr_items: items.size ? [...items.values()].sort((a, b) => a.pr.localeCompare(b.pr)) : undefined,
      });
    });
    return out;
  }
  const itemFund = (it) => esc((it.funds || []).join(" + "));

  /* ส่งออก Excel ที่ตกแต่งแล้ว (สี ตัวหนา รูปแบบตัวเลข หัวตาราง) — เปิดด้วย Excel ได้โดยตรง */
  let EXPORT = { title: "", rows: [] };
  function exportPlanXls() {
    // รวมแถวที่แยกหลายแหล่งเงินให้เป็น 1 แผน 1 แถว (วงเงินและยอดที่ใช้รวมกัน แหล่งเงินต่อด้วย " + ")
    const grouped = [];
    const byPlan = new Map();
    (EXPORT.rows || []).forEach((r) => {
      let g = byPlan.get(r.plan_code);
      if (!g) { g = { ...r, budget: 0, amount: 0, _funds: [], pr_items: [], _prs: [] }; byPlan.set(r.plan_code, g); grouped.push(g); }
      (r.pr_items || []).forEach((it) => g.pr_items.push(it));
      String(r.pr_code || "").split(/,\s*/).filter(Boolean).forEach((c) => { if (!g._prs.includes(c)) g._prs.push(c); });
      g.pr_code = g._prs.join(", ") || null;
      g.budget += Number(r.budget) || 0;
      g.amount += Number(r.amount) || 0;
      const fn = r.fund_name || "ไม่ระบุแหล่งเงิน";
      if (!g._funds.includes(fn)) g._funds.push(fn);
    });
    const rows = grouped;
    const cols = ["#", "รหัสแผน", "รายการ", "หน่วยงาน", "สถานะ", "แหล่งเงิน", "วงเงิน", "ยอดที่ใช้", "คงเหลือ", "วันที่จองเงิน", "หมายเหตุ", "เลข PR"];
    const widths = [5, 22, 60, 30, 22, 34, 24, 24, 24, 16, 40, 18];
    const n0 = (v) => Number(v) || 0;
    const sumBud = rows.reduce((a, r) => a + n0(r.budget), 0);
    const sumUsed = rows.reduce((a, r) => a + n0(r.amount), 0);
    const stFill = { 1: "#e6f4ea", 2: "#fdecea", 3: "#fff4e0", 4: "#eceff1" };
    const stFont = { 1: "#1e7e34", 2: "#c62828", 3: "#b26a00", 4: "#546e7a" };
    const td = (v, extra) => `<td style="border:1px solid #d0d7e2;padding:4px 6px;vertical-align:top;${extra || ""}">${v}</td>`;
    // ตัวเลขต้องใส่ x:num และรูปแบบแบบ escape (ห้ามมีเครื่องหมายคำพูดใน style เพราะจะทำให้ HTML พัง)
    const numTd = (v) => `<td x:num="${n0(v)}" style="border:1px solid #d0d7e2;padding:4px 6px;vertical-align:top;mso-number-format:\\#\\,\\#\\#0\\.00;text-align:right">${n0(v).toFixed(2)}</td>`;
    const head = '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40"><head><meta charset="utf-8"></head><body>';
    let html = head + '<table style="border-collapse:collapse;font-family:Tahoma,Arial;font-size:11pt">';
    html += "<colgroup>" + widths.map((w) => `<col style="width:${w * 7}px">`).join("") + "</colgroup>";
    html += `<tr><td colspan="${cols.length}" style="font-size:16pt;font-weight:bold;color:#1a56b0;padding:6px 4px">${esc(EXPORT.title)}</td></tr>`;
    const planText = ASSET_PLAN === "all" ? "05+06" : ASSET_PLAN;
    html += `<tr><td colspan="${cols.length}" style="color:#6c757d;padding:0 4px 8px">ปีงบประมาณ 2570 · แผน ${planText} · ออกรายงานเมื่อ ${esc(new Date().toLocaleString("th-TH"))} · ${rows.length} แผน</td></tr>`;
    html += "<tr>" + cols.map((c) => `<th style="background:#1a56b0;color:#ffffff;font-weight:bold;border:1px solid #1a56b0;padding:6px;text-align:center;height:28px">${esc(c)}</th>`).join("") + "</tr>";
    rows.forEach((r, i) => {
      const s = Number(r.status);
      const bg = i % 2 ? "#f7f9fc" : "#ffffff";
      html += `<tr style="background:${bg}">` +
        td(i + 1, "text-align:center") + td(esc(r.plan_code)) + td(esc(r.plan_name)) + td(esc(r.group_name)) +
        td(esc(STC[s] ? STC[s][2] : "-"), `background:${stFill[s] || "#ffffff"};color:${stFont[s] || "#333333"};font-weight:bold;text-align:center`) +
        td(esc(r._funds.join(" + ") || "-")) + numTd(r.budget) + numTd(r.amount) + numTd(n0(r.budget) - n0(r.amount)) +
        td(esc(dateOrWait(r)), "text-align:center") + td(esc(r.sheet_remark || "-")) + td(esc(prCell(r))) + "</tr>";
      (r.pr_items || []).forEach((it) => {
        const c = "color:#52627a;background:#f7f9fc";
        html += "<tr>" + td("", c) + td("↳", c + ";text-align:right") + td(esc(it.name + cancelNote(it)), c) + td("", c) + td("", c) + td(itemFund(it), c) + td("", c) +
          (it.cancelled ? td("ยกเลิก", c + ";color:#c62828;font-weight:bold") : it.amount == null ? td("ยังไม่จองเงิน", c) : numTd(it.amount)) + td("", c) + td(esc(it.date || "-"), c + ";text-align:center") + td("", c) + td(esc(it.pr), c) + "</tr>";
      });
    });
    html += '<tr style="font-weight:bold;background:#e9f0fb">' + td("รวม", "text-align:center") + td("") + td("") + td("") + td("") + td("") +
      numTd(sumBud) + numTd(sumUsed) + numTd(sumBud - sumUsed) + td("") + td("") + td("") + "</tr>";
    html += "</table></body></html>";
    const blob = new Blob(["﻿" + html], { type: "application/vnd.ms-excel;charset=utf-8" });
    const a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = "แผน" + planText + "_" + EXPORT.title.replace(/[\\/:*?"<>|]/g, "_") + ".xls";
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }

  /* วันที่จองเงิน: ไม่มีวันที่ให้แสดง "-" (เหตุผลดูที่คอลัมน์หมายเหตุ) */
  const dateOrWait = (r) => r.sheet_reserve_date || "-";

  /* แหล่งเงินอีกแห่งของแผนที่จองหลายแหล่ง แสดงเป็นตัวแดงเล็กในวงเล็บ (ใช้ข้อมูลทั้งหมด ไม่กรองตามแหล่งที่เลือก) */
  // แผน 06 ที่แบ่งแหล่งเงิน: แถวยอดคงเหลือที่ยังไม่ได้จอง (ไม่มีแหล่งเงิน ยอดใช้ 0) แสดงเป็น "คงเหลือ (ยังไม่ได้จอง)" ไม่ใช่ "ไม่ระบุแหล่งเงิน"
  const UNRESERVED_LABEL = "คงเหลือ (ยังไม่ได้จอง)";
  const isUnreservedRow = (r) => String(r.plan_code || "").indexOf("06-") === 0 && Number(r.fund_split) > 1 && r.fund_id === 0 && !(Number(r.amount) > 0);
  const fundLabel = (r) => (isUnreservedRow(r) ? UNRESERVED_LABEL : (r.fund_name || "-"));
  function splitOther(r) {
    if (!(Number(r.fund_split) > 1)) return "";
    const names = [...new Set(RAW.plans
      .filter((x) => x.plan_code === r.plan_code && (x.fund_name || "") !== (r.fund_name || "") && !isUnreservedRow(x))
      .map((x) => x.fund_name || "ไม่ระบุแหล่งเงิน"))];
    return names.length ? ' <span style="color:#d32f2f;font-size:11px;white-space:nowrap">(อีกแหล่ง: ' + esc(names.join(", ")) + ")</span>" : "";
  }

  function renderPlanDetail() {
    const box = document.getElementById("stDetail");
    if (!box) return;
    document.querySelectorAll(".ps-st").forEach((el) => el.classList.toggle("sel", SEL_ST !== null && Number(el.dataset.st) === SEL_ST));
    if (SEL_ST === null) { box.style.display = "none"; box.innerHTML = ""; return; }
    const list = mergeFunds(PLAN_LISTS[SEL_ST] || []);
    EXPORT = { title: "รายการแผน " + ST_NAME[SEL_ST], rows: list };
    const fm = (n) => (n == null ? "-" : num(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    const subRows = (r) => (r.pr_items || []).map((it) =>
      `<tr ${subAttr(r)}><td style="${SUB_TD}"></td><td style="${SUB_TD};text-align:right">↳</td><td style="${SUB_TD}">${itemName(it)}</td><td style="${SUB_TD}"></td><td style="${SUB_TD}">${itemFund(it)}</td>` +
      `<td style="${SUB_TD}"></td><td class="n" style="${SUB_TD}">${itemAmt(it)}</td><td style="${SUB_TD}"></td><td style="${SUB_TD};white-space:nowrap">${esc(it.date || "-")}</td><td style="${SUB_TD}"></td><td style="${SUB_TD}">${esc(it.pr)}</td></tr>`
    ).join("") + (hasItems(r) && Number(r.status) === 3 && num(r.remain) > 0.005
      ? `<tr ${subAttr(r)}><td style="${SUB_TD}"></td><td style="${SUB_TD};text-align:right">↳</td><td style="${SUB_TD};font-weight:bold;color:#b26a00">คงเหลือรอดำเนินการ (ยังไม่ได้จอง)</td><td style="${SUB_TD}"></td><td style="${SUB_TD}"></td>` +
        `<td style="${SUB_TD}"></td><td class="n" style="${SUB_TD};font-weight:bold;color:#b26a00">${fm(r.remain)}</td><td style="${SUB_TD}"></td><td style="${SUB_TD}"></td><td style="${SUB_TD}"></td><td style="${SUB_TD}"></td></tr>`
      : "");
    const body = list.map((r, i) =>
      `<tr><td>${i + 1}</td><td style="white-space:nowrap">${esc(r.plan_code)}</td><td>${esc(r.plan_name)}</td><td>${esc(r.group_name)}</td><td>${esc(fundLabel(r))}${fundNote(r)}${splitOther(r)}</td>` +
      `<td class="n">${fm(r.budget)}</td><td class="n">${fm(r.amount)}</td><td class="n">${fm(r.remain)}</td><td style="white-space:nowrap">${esc(dateOrWait(r))}</td><td>${esc(r.sheet_remark || "-")}</td><td>${prToggle(r)}</td></tr>` + subRows(r)
    ).join("") || '<tr><td colspan="11" style="text-align:center;color:#6c757d">ไม่มีรายการ</td></tr>';
    box.innerHTML =
      `<div class="sd-head"><span>รายการแผน: ${ST_NAME[SEL_ST]} (${uniqPlans(list).toLocaleString("en-US")} แผน)</span><span><span class="sd-close" data-xls="1" style="margin-right:12px">⬇ Excel</span><span class="sd-close" id="sdClose">ปิด ✕</span></span></div>` +
      (USE_EXCEL_BOXES && ASSET_PLAN === "06" && SEL_ST === 3
        ? '<div style="padding:8px 12px;background:#fff4e0;color:#8a4b00;font-size:12px">แผนในกลุ่มนี้มี PR และจองเงินไปแล้วบางส่วน แต่ยังใช้งบไม่หมด · <b>ยอดที่ใช้</b> = เงินที่จองแล้ว · <b>คงเหลือ</b> = งบที่ยังซื้อต่อได้</div>'
        : "") +
      `<div class="sd-wrap"><table><thead><tr><th>#</th><th>รหัสแผน</th><th>รายการ</th><th>หน่วยงาน</th><th>แหล่งเงิน</th><th>วงเงิน</th><th>ยอดที่ใช้</th><th>คงเหลือ</th><th>วันที่จองเงิน</th><th>หมายเหตุ</th><th>เลข PR</th></tr></thead><tbody>${body}</tbody></table></div>`;
    box.style.display = "";
    const c = document.getElementById("sdClose");
    if (c) c.onclick = () => { SEL_ST = null; renderPlanDetail(); };
  }

  /* ป๊อปอัปรายการแผนของประเภทค่าใช้จ่ายที่คลิก (กรองตามแหล่งเงินที่เลือกในกราฟโดนัทด้วย) */
  function openTypeModal(name, isCat) {
    REMAIN_SEL = name === "__REMAIN__";
    RESERVE_SEL = name === "__RESERVE__";
    PRL = String(name).indexOf("__PRLIST") === 0;
    PRL_GRP = PRL && /^s[0-9]$/.test(String(name).slice(8)) ? Number(String(name).slice(9)) : 0;
    PRL_PS = PRL && !PRL_GRP ? Number(String(name).slice(8)) : 0;
    PO_SAVE = name === "__POSAVE__";
    PO_SEL = name === "__PO__" || PO_SAVE;
    if (isCat) { CAT_SEL = name; TYPE_SEL = null; TYPE_STATUS = 0; } else { TYPE_SEL = name; CAT_SEL = null; }
    let ov = document.getElementById("typeModal");
    if (!ov) {
      ov = document.createElement("div");
      ov.id = "typeModal";
      ov.style.cssText = "position:fixed;inset:0;background:rgba(15,25,40,.45);display:none;z-index:9998;align-items:center;justify-content:center;padding:20px";
      ov.innerHTML = '<div id="typeModalBox" style="background:#fff;max-width:1100px;width:100%;max-height:88vh;overflow:auto;border-radius:12px;padding:18px 20px;box-shadow:0 12px 32px rgba(0,0,0,.25);font-family:inherit"></div>';
      ov.addEventListener("click", (e) => {
        if (e.target === ov || (e.target.closest && e.target.closest("#typeModalClose"))) { closeTypeModal(); return; }
        const more = e.target.closest && e.target.closest("[data-more]");
        if (more) {
          e.preventDefault();
          const boxEl = more.parentElement.querySelector("[data-more-box]"); // span รายการแผนที่ซ่อนอยู่
          const open = boxEl.style.display === "none";
          boxEl.style.display = open ? "" : "none";
          more.textContent = open ? "ซ่อน" : "และอีก " + more.dataset.more + " แผน (คลิกเพื่อดูทั้งหมด)";
          return;
        }
        const tab = e.target.closest && e.target.closest("[data-st]");
        if (tab && ov.contains(tab)) { TYPE_STATUS = Number(tab.dataset.st); renderTypeDetail(document.getElementById("typeModalBox")); }
      });
      document.body.appendChild(ov);
      // กด Esc เพื่อปิดป๊อปอัป
      document.addEventListener("keydown", (e) => {
        const m = document.getElementById("typeModal");
        if (e.key === "Escape" && m && m.style.display !== "none") closeTypeModal();
      });
    }
    if (PRL) renderPrListDetail(document.getElementById("typeModalBox")); else if (PO_SEL) renderPoDetail(document.getElementById("typeModalBox")); else renderTypeDetail(document.getElementById("typeModalBox"));
    const c = document.getElementById("typeModalClose");
    if (c) c.onclick = closeTypeModal;
    ov.style.display = "flex";
  }
  function closeTypeModal() {
    REMAIN_SEL = false;
    RESERVE_SEL = false;
    PO_SEL = false;
    PO_SAVE = false;
    PRL = false;
    TYPE_SEL = null;
    CAT_SEL = null;
    const ov = document.getElementById("typeModal");
    if (ov) ov.style.display = "none";
  }

  /* รายการแผนของประเภทค่าใช้จ่ายที่คลิก (กรองตามแหล่งเงินที่เลือกในกราฟโดนัทด้วย) */
  let PRL = false; // true = ป๊อปอัปรายการ PR ของแถวในตาราง สรุปตามแผน/นอกแผน
  let PRL_GRP = 0; // สถานะแผน (1 จองเงินแล้ว, 3 อยู่ระหว่างดำเนินการ, 2 ยังไม่ได้รับเรื่อง, 4 ยกเลิก) ของแถวที่คลิก ในตารางแผน 06
  let PRL_PS = 0; // plan_status ของแถวที่คลิก (1 ตามแผน, 2 นอกแผน, 0 ไม่ระบุแผน)
  let PO_SAVE = false; // true = ป๊อปอัปกล่อง 5 (ยอดจอง − ยอดทำสัญญา รายสัญญา)
  let PO_SEL = false; // true = ป๊อปอัปรายการสัญญา (PO) ของกล่อง 4
  let RESERVE_SEL = false; // true = ป๊อปอัปรายการแผนที่นับในกล่อง 2 ยอดการจองเงิน
  let REMAIN_SEL = false; // true = ป๊อปอัปรายการแผนที่ยังมียอดคงเหลือ (กล่อง 3)
  // ป้ายสีแดงใต้ยอดเงิน กำกับ PR ของบเพิ่มเติม (ชื่อ PR มีคำว่า "ของบเพิ่ม")
  function extraBudgetTag(name) {
    return String(name || "").indexOf("ของบเพิ่ม") >= 0 ? '<br><span style="color:#d93025;font-weight:700;font-size:12px">ของบเพิ่มเติม</span>' : "";
  }

  // รหัสแผนของ PR (อาจมีหลายแผน): บรรทัดละแผน สูงสุด 3 แผน ที่เหลือคลิกขยายดู
  function planCellOf(pc) {
    const parts = String(pc || "").split(",").map((x) => x.trim()).filter(Boolean);
    if (!parts.length) return "-";
    const shown = parts.slice(0, 3).map((x) => esc(x)).join("<br>");
    if (parts.length <= 3) return shown;
    const rest = parts.slice(3).map((x) => esc(x)).join("<br>");
    return shown + `<span data-more-box style="display:none"><br>${rest}</span><br><a href="#" data-more="${parts.length - 3}" style="color:#1a56b0;text-decoration:underline">และอีก ${parts.length - 3} แผน (คลิกเพื่อดูทั้งหมด)</a>`;
  }

  /* คลิกแถวในตาราง สรุปเปรียบเทียบตามแผนและนอกแผน: รายการ PR ของแถวนั้น + ที่มาของจำนวน */
  function renderPrListDetail(box) {
    const fm = (n) => num(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const grp = PRL_GRP;
    const gInfo = grp && state.planGroups ? state.planGroups[grp] : null;
    const ps = PRL_PS;
    let list, extraRows = [], noPrRows = [], extraPrs = [], label, note = "";
    // PR ใบเดียวที่จองหลายแหล่งเงินมีหลายแถว: รวมเป็นแถวเดียวต่อ PR
    const SHOW_EXTRA_PRS = false; // ซ่อนตาราง PR ที่ระบุรหัสแผนแต่แผนแสดงเลข PR อื่น ไว้ก่อน (รอ user ยืนยัน เช่น PR25691000071) เปิดโดยตั้งเป็น true
    const mergePr = (arr) => {
      const m = new Map();
      arr.forEach((r) => {
        const k = String(r.c_code || "").trim();
        if (!m.has(k)) m.set(k, Object.assign({}, r, { f_amt: 0, f_pr_reserve: 0, has_po: 0 }));
        const t = m.get(k);
        t.f_amt += num(r.f_amt); t.f_pr_reserve += num(r.f_pr_reserve); t.has_po = Math.max(num(t.has_po), num(r.has_po));
      });
      // แสดงยอดจองต่อ PR ไม่เกินยอดของ PR (กรณีมีใบจองเงินซ้ำในฐานข้อมูล จะไม่แสดงยอดเบิ้ล)
      return [...m.values()].map((t) => { const cap = num(t.f_pr_total_amt); if (cap > 0 && num(t.f_amt) > cap + 0.005) t.f_amt = cap; return t; });
    };
    if (gInfo) {
      list = mergePr((state.prsView || []).filter((r) => num(r.plan_status) === 1 && state.prGroupOf(r.c_code) === grp));
      const have = new Set(list.map((r) => String(r.c_code || "").trim()));
      const missing = [...gInfo.prSet].filter((c) => !have.has(c));
      // PR ของแผนที่ไม่อยู่ในรายการหลัก (โครงการหลายปี จองข้ามปีงบ ไม่จองเงิน ยกเลิก): ดึงสถานะจริงรายใบมาแสดง
      state.prInfo = state.prInfo || {};
      const needInfo = missing.filter((c) => !state.prInfo[c]);
      if (needInfo.length && !state.prInfoLoading) {
        state.prInfoLoading = true;
        fetchJson(API_DETAIL, { fn: "List_PrInfo", codes: needInfo.join(",") }).then((j) => {
          (Array.isArray(j.data) ? j.data : []).forEach((x) => { state.prInfo[x.c_code] = x; });
          needInfo.forEach((c) => { if (!state.prInfo[c]) state.prInfo[c] = { none: true }; });
        }).catch(() => { needInfo.forEach((c) => { state.prInfo[c] = { none: true }; }); }).always(() => {
          state.prInfoLoading = false;
          if (PRL && PRL_GRP === grp) renderPrListDetail(document.getElementById("typeModalBox"));
        });
      }
      const reasonOf = (x) => {
        if (!x) return "กำลังโหลด…";
        if (x.none) return "-";
        if (Number(x.i_enabled) === 2) return "ยกเลิก";
        if (Number(x.reserved) > 0) {
          const yrBe = x.i_year ? Number(x.i_year) + 543 : null;
          return yrBe && yrBe !== Number(yearTh) ? "จองปีงบ " + yrBe : "";
        }
        if (Number(x.i_type_bg) === 2) return "PR ไม่จองเงิน (PR หลักโครงการต่อเนื่อง)";
        return "ไม่มียอดจองเงิน";
      };
      state.prReasonCount = { reserved: 0, nomoney: 0, cancel: 0 };
      missing.forEach((c) => {
        const pr = planRowsInView().find((r) => Number(r.status) === grp && String(r.pr_code || "").split(",").map((x) => x.trim()).includes(c));
        const x = state.prInfo[c];
        const reserved = x && !x.none && Number(x.i_enabled) !== 2 ? Number(x.reserved) || 0 : 0;
        if (x && !x.none) { if (Number(x.i_enabled) === 2) state.prReasonCount.cancel++; else if (reserved > 0) state.prReasonCount.reserved++; else state.prReasonCount.nomoney++; }
        extraRows.push({ c_code: c, c_name: x && !x.none && x.c_name ? x.c_name : (pr ? pr.plan_name : "-"), dc_department: pr ? pr.group_name : "-", dc_expense_budget_type: pr ? pr.fund_name : "-", plan_code: pr ? pr.plan_code : "", f_amt: reserved, pr_amt: x && !x.none ? Number(x.f_total_amt) || 0 : 0, has_po: 0, noRes: true, reason: reasonOf(x) });
      });
      label = "ตามแผน · " + gInfo.name;
      // แผนในสถานะนี้ที่ยังไม่มี PR เลย: แสดงท้ายรายการให้ครบทุกแผน
      const seenNoPr = new Set();
      const budOf = {}; // วงเงินรวมของแผน (แผนเดียวอาจมีหลายแถวตามแหล่งเงิน)
      planRowsInView().filter((r) => Number(r.status) === grp).forEach((r) => { budOf[r.plan_code] = (budOf[r.plan_code] || 0) + (Number(r.budget) || 0); });
      planRowsInView().filter((r) => Number(r.status) === grp).forEach((r) => {
        const codes = String(r.pr_code || "").split(",").map((x) => x.trim()).filter((x) => x && x !== "-");
        if (!codes.length && !seenNoPr.has(r.plan_code)) {
          seenNoPr.add(r.plan_code);
          noPrRows.push({ c_code: "-", c_name: r.plan_name, dc_department: r.group_name, dc_expense_budget_type: r.fund_name, plan_code: r.plan_code, f_amt: 0, plan_bud: budOf[r.plan_code] || 0, has_po: 0, noPr: true });
        }
      });
      extraPrs = list.filter((r) => !gInfo.prSet.has(String(r.c_code || "").trim()));
      list = list.filter((r) => gInfo.prSet.has(String(r.c_code || "").trim()));
      const added = extraPrs.length;
      const nb = (x) => "<b>" + x.toLocaleString("en-US") + "</b>";
      const withPr = gInfo.plans - noPrRows.length;
      note = `<div style="margin:-2px 0 12px;padding:10px 14px;background:#f4f7fb;border:1px solid #d6e0ef;border-radius:8px;font-size:13px;line-height:1.8;color:#1f2d3d">${nb(gInfo.plans)} แผน = แผนที่มี PR ${nb(withPr)} แผน + แผนที่ยังไม่มี PR ${nb(noPrRows.length)} แผน<br>PR ของแผนเหล่านี้ ${nb(gInfo.prSet.size)} ใบ${grp === 1 ? " (ตรงกับกล่อง 1)" : ""}${missing.length && state.prReasonCount && state.prReasonCount.nomoney ? "<br>• " + nb(state.prReasonCount.nomoney) + " ใบ เป็นประเภท PR ไม่จองเงิน" : ""}${missing.length && state.prReasonCount && state.prReasonCount.cancel ? "<br>• " + nb(state.prReasonCount.cancel) + " ใบ ยกเลิกแล้ว" : ""}${noPrRows.length ? "<br>• ท้ายรายการมีแผนที่ยังไม่มี PR " + nb(noPrRows.length) + " แผน" : ""}${SHOW_EXTRA_PRS && added ? "<br>• อีก " + nb(added) + " ใบ ระบุรหัสแผนไว้แต่แผนแสดงเลข PR เป็นใบอื่น แสดงแยกใต้ตาราง (ไม่รวมใน " + gInfo.prSet.size.toLocaleString("en-US") + " ใบ)" : ""}</div>`;
    } else {
      list = mergePr((state.prsView || []).filter((r) => (num(r.plan_status) === 1 ? 1 : num(r.plan_status) === 2 ? 2 : 0) === ps));
      label = ps === 2 ? "นอกแผน" : "ไม่ระบุแผน";
      if (ps === 2) note = `<div style="margin:-2px 0 12px;padding:10px 14px;background:#f4f7fb;border:1px solid #d6e0ef;border-radius:8px;font-size:13px;line-height:1.8;color:#1f2d3d">PR ที่ระบุว่านอกแผน ไม่ผูกรหัสแผนใด ยอดจองเหล่านี้ไม่นับรวมในกล่อง 2 (กล่อง 2 นับเฉพาะแผนที่มีรหัสแผน 06)</div>`;
    }
    list = list.slice().sort((a, b) => num(b.f_amt) - num(a.f_amt)).concat(extraRows).concat(noPrRows);
    const sumRes = list.reduce((a, r) => a + num(r.f_amt), 0);
    const poList = list.filter((r) => num(r.has_po) > 0);
    const sumPo = poList.reduce((a, r) => a + num(r.f_amt), 0);
    const nPr = new Set(list.filter((r) => !r.noPr).map((r) => String(r.c_code || "").trim())).size;
    const chip = (t, v) => `<div style="flex:1;min-width:150px;background:#f4f7fb;border-radius:8px;padding:8px 12px"><div style="font-size:11px;color:#6c757d">${t}</div><div style="font-size:15px;font-weight:700;color:#1f2d3d">${v}</div></div>`;
    const rowsOf = (arr) => arr.map((r, i) => `<tr><td>${i + 1}</td><td style="white-space:nowrap">${esc(r.c_code)}</td><td style="min-width:200px">${esc(r.c_name)}</td><td style="min-width:120px">${esc(r.dc_department || "-")}</td><td style="min-width:110px">${esc(r.dc_expense_budget_type || "-")}</td><td style="font-size:12px;line-height:1.5;min-width:150px" title="${esc(r.plan_code || "")}">${planCellOf(r.plan_code)}</td><td class="n"${(r.noPr && !(num(r.plan_bud) > 0)) || (r.noRes && !(num(r.f_amt) > 0) && !(num(r.pr_amt) > 0)) ? ' style="white-space:normal;color:#6c757d"' : ""}>${r.noPr ? (num(r.plan_bud) > 0 ? fm(r.plan_bud) + '<br><small style="color:#6c757d">(วงเงินแผน · ยังไม่มี PR)</small>' : "ยังไม่มี PR") : r.noRes && !(num(r.f_amt) > 0) ? (num(r.pr_amt) > 0 ? fm(r.pr_amt) + `<br><small style="color:#6c757d">(${esc(r.reason || "-")})</small>` : esc(r.reason || "-")) : fm(r.f_amt) + (r.noRes && r.reason ? `<br><small style="color:#6c757d">(${esc(r.reason)})</small>` : "") + extraBudgetTag(r.c_name)}</td><td style="white-space:nowrap">${num(r.has_po) > 0 ? "มี PO" : "-"}</td></tr>`).join("");
    const body = rowsOf(list) || '<tr><td colspan="8" style="text-align:center;color:#6c757d">ไม่มีรายการ</td></tr>';
    const thead = '<thead style="position:sticky;top:0;background:#1a56b0;color:#fff"><tr><th>#</th><th style="white-space:nowrap">เลข PR</th><th>รายการ</th><th>หน่วยงาน</th><th>แหล่งเงิน</th><th>รหัสแผน</th><th class="n">ยอดจองเงิน (PR)</th><th>PO</th></tr></thead>';
    const extraHtml = SHOW_EXTRA_PRS && extraPrs.length
      ? `<div style="margin-top:14px;font-size:13px;font-weight:700;color:#1a56b0">PR ที่ระบุรหัสแผนไว้ แต่แผนแสดงเลข PR เป็นใบอื่น (${extraPrs.length} ใบ · ยอดจอง ${fm(extraPrs.reduce((a, r) => a + num(r.f_amt), 0))})</div><div style="margin-top:6px;border:1px solid #eef1f6;border-radius:8px;overflow:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">${thead.replace("position:sticky;top:0;", "")}<tbody>${rowsOf(extraPrs)}</tbody></table></div>`
      : "";
    box.innerHTML =
      `<style>#typeModalBox td,#typeModalBox th{padding:7px 8px;border-bottom:1px solid #eef1f6;text-align:left;vertical-align:top}#typeModalBox td.n,#typeModalBox th.n{text-align:right;white-space:nowrap}#typeModalBox tbody tr:hover{background:#f0f6ff}</style>` +
      `<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px"><div><div style="font-size:16px;font-weight:700;color:#1a56b0">รายการ PR — ${label}</div><div style="font-size:12px;color:#6c757d;margin-top:2px">${SEL_FUND ? "แหล่งเงิน: " + esc(SEL_FUND) : "ทุกแหล่งเงิน"}</div></div><button id="typeModalClose" title="ปิด" style="border:none;background:#eef1f6;border-radius:50%;width:30px;height:30px;font-size:14px;cursor:pointer;flex:none">✕</button></div>` +
      `<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">${chip("จำนวน PR", nPr.toLocaleString("en-US") + " PR")}${chip("ยอดจองเงินรวม", fm(gInfo ? gInfo.used : sumRes))}${chip("PR ที่มี PO", (gInfo ? gInfo.po : poList.length).toLocaleString("en-US") + " PR")}${chip("ยอดทำสัญญา", fm(gInfo ? gInfo.con : sumPo))}</div>` + (gInfo ? "" : note) + // ป๊อปอัปกลุ่มสถานะแผน: ไม่แสดงกรอบอธิบาย (ตัวเลขในช่องสรุปตรงกับตารางแล้ว)
     
      `<div style="max-height:50vh;overflow:auto;border:1px solid #eef1f6;border-radius:8px"><table style="width:100%;border-collapse:collapse;font-size:13px"><thead style="position:sticky;top:0;background:#1a56b0;color:#fff"><tr><th>#</th><th style="white-space:nowrap">เลข PR</th><th>รายการ</th><th>หน่วยงาน</th><th>แหล่งเงิน</th><th>รหัสแผน</th><th class="n">ยอดจองเงิน (PR)</th><th>PO</th></tr></thead><tbody>${body}</tbody></table></div>` + extraHtml;
    box.style.display = "";
  }

  /* กล่อง 4 ยอดทำสัญญา: รายการ PR ที่มีใบจองสัญญา (PO) แล้ว */
  function renderPoDetail(box) {
    const fm = (n) => num(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const list = (state.prsView || []).filter((r) => num(r.has_po) > 0).sort((a, b) => PO_SAVE ? (num(b.f_pr_reserve) - num(b.f_amt)) - (num(a.f_pr_reserve) - num(a.f_amt)) : num(b.f_amt) - num(a.f_amt));
    const sumRes = list.reduce((a, r) => a + num(r.f_pr_reserve), 0);
    const sum = list.reduce((a, r) => a + num(r.f_amt), 0);
    const nPr = new Set(list.map((r) => String(r.c_code || "").trim())).size;
    const chip = (label, val) => `<div style="flex:1;min-width:150px;background:#f4f7fb;border-radius:8px;padding:8px 12px"><div style="font-size:11px;color:#6c757d">${label}</div><div style="font-size:15px;font-weight:700;color:#1f2d3d">${val}</div></div>`;
    // รหัสแผนของ PR (อาจมีหลายแผน คั่นด้วยจุลภาค): แสดงบรรทัดละแผน สูงสุด 3 แผน ที่เหลือสรุปเป็น "และอีก N แผน" (เอาเมาส์ชี้เพื่อดูทั้งหมด)
    const planCell = (pc) => {
      const parts = String(pc || "").split(",").map((x) => x.trim()).filter(Boolean);
      if (!parts.length) return "-";
      const shown = parts.slice(0, 3).map((x) => esc(x)).join("<br>");
      if (parts.length <= 3) return shown;
      const rest = parts.slice(3).map((x) => esc(x)).join("<br>");
      return shown + `<span data-more-box style="display:none"><br>${rest}</span><br><a href="#" data-more="${parts.length - 3}" style="color:#1a56b0;text-decoration:underline">และอีก ${parts.length - 3} แผน (คลิกเพื่อดูทั้งหมด)</a>`;
    };
    const body = list.map((r, i) => `<tr><td>${i + 1}</td><td style="white-space:nowrap">${esc(r.c_code)}</td><td style="min-width:200px">${esc(r.c_name)}</td><td style="min-width:120px">${esc(r.dc_department || "-")}</td><td style="min-width:110px">${esc(r.dc_expense_budget_type || "-")}</td><td style="font-size:12px;line-height:1.5;min-width:150px" title="${esc(r.plan_code || "")}">${planCell(r.plan_code)}</td><td class="n">${fm(r.f_pr_reserve)}${extraBudgetTag(r.c_name)}</td><td class="n">${fm(r.f_amt)}</td>${PO_SAVE ? `<td class="n">${fm(num(r.f_pr_reserve) - num(r.f_amt))}</td>` : ""}</tr>`).join("") || '<tr><td colspan="9" style="text-align:center;color:#6c757d">ไม่มีรายการ</td></tr>';
    box.innerHTML =
      `<style>#typeModalBox td,#typeModalBox th{padding:7px 8px;border-bottom:1px solid #eef1f6;text-align:left;vertical-align:top}#typeModalBox td.n,#typeModalBox th.n{text-align:right;white-space:nowrap}#typeModalBox tbody tr:hover{background:#f0f6ff}</style>` +
      `<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px"><div><div style="font-size:16px;font-weight:700;color:#1a56b0">${PO_SAVE ? "คงเหลือหลังการทำสัญญา — ยอดจองเงิน − ยอดทำสัญญา รายสัญญา" : "ยอดทำสัญญา — PR ที่มีใบจองสัญญา (PO) แล้ว"}</div><div style="font-size:12px;color:#6c757d;margin-top:2px">${SEL_FUND ? "แหล่งเงิน: " + esc(SEL_FUND) : "ทุกแหล่งเงิน"}</div></div><button id="typeModalClose" title="ปิด" style="border:none;background:#eef1f6;border-radius:50%;width:30px;height:30px;font-size:14px;cursor:pointer;flex:none">✕</button></div>` +
      `<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">${chip("จำนวน PR ที่มี PO", nPr.toLocaleString("en-US") + " รายการ")}${PO_SAVE ? chip("ยอดจองเงินของ PR", fm(sumRes)) + chip("ยอดทำสัญญา (กล่อง 4)", fm(sum)) + chip("ยอดคงเหลือหลังการทำสัญญา (กล่อง 5)", fm(sumRes - sum)) : chip("ยอดทำสัญญา (กล่อง 4)", fm(sum))}</div>` +
      // กล่อง 5: ไม่แสดงกรอบอธิบาย (ช่องสรุปและคอลัมน์ขวาสุดอธิบายอยู่แล้ว)
      `<div style="max-height:55vh;overflow:auto;border:1px solid #eef1f6;border-radius:8px"><table style="width:100%;border-collapse:collapse;font-size:13px;table-layout:auto"><thead style="position:sticky;top:0;background:#1a56b0;color:#fff"><tr><th>#</th><th style="white-space:nowrap">เลข PR</th><th>รายการ</th><th>หน่วยงาน</th><th>แหล่งเงิน</th><th>รหัสแผน</th><th class="n">ยอดจองเงิน (PR)</th><th class="n">ยอดทำสัญญา (PO)</th>${PO_SAVE ? '<th class="n">ยอดคงเหลือหลังการทำสัญญา</th>' : ""}</tr></thead><tbody>${body}</tbody></table></div>`;
    box.style.display = "";
  }

  function renderTypeDetail(box) {
    const recvMode = planBasedBoxes();
    const resStatus = (r) => usedRow(r);
    const list = mergeFunds(planRowsInView().filter((r) => RESERVE_SEL
      ? (resStatus(r) && (!SEL_FUND || (r.fund_name || "ไม่ระบุแหล่งเงิน") === SEL_FUND) && (Number(r.amount) || 0) > 0.005)
      : REMAIN_SEL
      ? ((!recvMode || Number(r.status) === 1) && (!SEL_FUND || (r.fund_name || "ไม่ระบุแหล่งเงิน") === SEL_FUND) && Math.abs((Number(r.budget) || 0) - (Number(r.amount) || 0)) > 0.005)
      : ((CAT_SEL ? catOf(r) === CAT_SEL : (ASSET_PLAN === "06" ? catOf(r) : nameOfExpense(r.bg_expense)) === TYPE_SEL) &&
      (!SEL_FUND || (r.fund_name || "ไม่ระบุแหล่งเงิน") === SEL_FUND) &&
      (CAT_SEL ? (TYPE_STATUS === 0 || Number(r.status) === TYPE_STATUS) : (!recvMode || Number(r.status) === 1)))));
    if (RESERVE_SEL) list.sort((a, b) => (Number(a.status) - Number(b.status)) || ((Number(b.amount) || 0) - (Number(a.amount) || 0)));
    if (REMAIN_SEL) list.sort((a, b) => ((Number(b.budget) || 0) - (Number(b.amount) || 0)) - ((Number(a.budget) || 0) - (Number(a.amount) || 0)));
    const fm = (n) => (n == null ? "-" : num(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    // แหล่งเงินอื่นของแผนเดียวกัน (กรณีจองหลายแหล่งเงิน) แสดงเป็นตัวแดงเล็กในวงเล็บ
    // ใช้ข้อมูลทั้งหมด (ไม่กรองตามแหล่งเงินที่เลือกบนหน้า) เพื่อให้เห็นแหล่งเงินที่สองเสมอ
    const otherFunds = (r) => RAW.plans
      .filter((x) => x.plan_code === r.plan_code && (x.fund_name || "") !== (r.fund_name || ""))
      .map((x) => x.fund_name || "ไม่ระบุแหล่งเงิน");
    EXPORT = { title: RESERVE_SEL ? "ยอดการจองเงิน" : REMAIN_SEL ? "ยอดคงเหลือหลังขออนุมัติ" : CAT_SEL ? "หมวดเงิน " + CAT_SEL + (TYPE_STATUS && STC[TYPE_STATUS] ? " - " + STC[TYPE_STATUS][2] : "") : "ประเภท " + TYPE_SEL, rows: list };
    // ลำดับนับตามแผน (แผนที่แยกหลายแหล่งเงินจะมีหลายแถวแต่เลขเดียวกัน)
    const planNo = new Map();
    list.forEach((r) => { if (!planNo.has(r.plan_code)) planNo.set(r.plan_code, planNo.size + 1); });
    const body = list.map((r) => {
      const no = planNo.get(r.plan_code);
      const rem = (Number(r.budget) || 0) - (Number(r.amount) || 0);
      const extra = Number(r.fund_split) > 1 ? ` <span style="color:#d32f2f;font-size:11px;white-space:nowrap">(อีกแหล่ง: ${esc([...new Set(otherFunds(r))].join(", "))})</span>` : "";
      const click = CAT_SEL ? ` data-plan="${esc(r.plan_code)}" title="คลิกเพื่อดูสถานะจัดซื้อ"` : "";
      const subs = (r.pr_items || []).map((it) =>
        `<tr${click} ${subAttr(r)}><td style="${SUB_TD}"></td><td style="${SUB_TD};text-align:right">↳</td><td style="${SUB_TD}">${itemName(it)}</td><td style="${SUB_TD}"></td><td style="${SUB_TD}"></td><td style="${SUB_TD}">${itemFund(it)}</td>` +
        `<td style="${SUB_TD}"></td><td class="n" style="${SUB_TD}">${itemAmt(it)}</td><td style="${SUB_TD}"></td><td style="${SUB_TD}">${esc(it.pr)}</td></tr>`
      ).join("");
      return `<tr${click}><td>${no}</td><td style="white-space:nowrap">${esc(r.plan_code)}</td><td>${esc(r.plan_name)}</td><td>${esc(r.group_name)}</td>${stBadge(r.status)}<td>${esc(r.fund_name || "-")}${extra}</td>` +
        `<td class="n">${fm(r.budget)}</td><td class="n">${fm(r.amount)}</td><td class="n"${REMAIN_SEL && rem < -0.005 ? ' style="color:#c62828;font-weight:600"' : ""}>${fm(rem)}</td><td>${prToggle(r)}</td></tr>` + subs;
    }).join("") || '<tr><td colspan="10" style="text-align:center;color:#6c757d">ไม่มีรายการ</td></tr>';
    const sumBud = list.reduce((a, r) => a + (Number(r.budget) || 0), 0);
    const sumUsed = list.reduce((a, r) => a + (Number(r.amount) || 0), 0);
    const sumRem = sumBud - sumUsed;
    // กล่อง 3: แยกแผนที่ยังมีเงินเหลือ กับแผนที่ใช้เกินวงเงิน (ติดลบ) เพื่อให้ยอดรวมตรงกับตัวเลขในกล่อง 3
    const remOf = (r) => (Number(r.budget) || 0) - (Number(r.amount) || 0);
    const overList = REMAIN_SEL ? list.filter((r) => remOf(r) < -0.005) : [];
    const sumOver = overList.reduce((a, r) => a + remOf(r), 0);
    const resSum = (st) => list.filter((r) => Number(r.status) === st).reduce((a, r) => a + (Number(r.amount) || 0), 0);
    const resBud1 = list.filter((r) => Number(r.status) === 1).reduce((a, r) => a + (Number(r.budget) || 0), 0);
    const resNote = RESERVE_SEL
      ? `<div style="margin:-2px 0 12px;padding:10px 14px;background:#f4f7fb;border:1px solid #d6e0ef;border-radius:8px;font-size:13px;line-height:1.8;color:#1f2d3d"><b>กล่อง 2 ยอดการจองเงิน ${fm(sumUsed)}</b> มาจาก<br>• แผนได้รับเรื่องแล้ว ${uniqPlans(list.filter((r) => Number(r.status) === 1)).toLocaleString("en-US")} แผน จองไป <b>${fm(resSum(1))}</b><br>${resSum(3) ? `• แผนอยู่ระหว่างดำเนินการ ${uniqPlans(list.filter((r) => Number(r.status) === 3)).toLocaleString("en-US")} แผน จองไป <b>${fm(resSum(3))}</b><br>` : ""}<b>กล่อง 3 คงเหลือ ${fm(resBud1 - resSum(1))}</b> = วงเงินแผนได้รับเรื่องแล้ว ${fm(resBud1)} − จองไป ${fm(resSum(1))} (ไม่รวมแผนอยู่ระหว่างดำเนินการ)<br>เงินที่ยังไม่ได้จองของแผนอยู่ระหว่างดำเนินการ ดูที่กล่อง 6</div>`
      : "";
    const remNote = (REMAIN_SEL && overList.length)
      ? `<div style="margin:-2px 0 12px;padding:8px 12px;background:#fff6f6;border:1px solid #f1c6c6;border-radius:8px;font-size:13px;color:#1f2d3d">คงเหลือก่อนหัก <b>${fm(sumRem - sumOver)}</b> · หัก แผนที่ใช้เกินวงเงิน ${uniqPlans(overList).toLocaleString("en-US")} แผน (แถวสีแดงด้านล่าง) <b style="color:#c62828">${fm(sumOver)}</b> = คงเหลือสุทธิ <b>${fm(sumRem)}</b></div>`
      : "";
    // แท็บสถานะ (เฉพาะป๊อปอัปหมวดเงิน): กดเพื่อดูเฉพาะสถานะนั้น
    const tabDefs = [[0, "ทั้งหมด", "#1a56b0"], [1, "จองเงินแล้ว", "#1e7e34"], [3, ST_NAME[3], "#b26a00"], [2, "ยังไม่ได้รับเรื่อง", "#c62828"]];
    const tabsHtml = `<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">` + tabDefs.map(([v, t, col]) =>
      `<button type="button" data-st="${v}" style="cursor:pointer;border-radius:16px;padding:5px 12px;font-size:12px;border:1.5px solid ${col};background:${TYPE_STATUS === v ? col : "#fff"};color:${TYPE_STATUS === v ? "#fff" : col}">${t}</button>`
    ).join("") + `</div>`;
    const chip = (label, val) => `<div style="flex:1;min-width:150px;background:#f4f7fb;border-radius:8px;padding:8px 12px"><div style="font-size:11px;color:#6c757d">${label}</div><div style="font-size:15px;font-weight:700;color:#1f2d3d">${val}</div></div>`;
    const resPlans = (st) => uniqPlans(list.filter((r) => Number(r.status) === st)).toLocaleString("en-US");
    const resChips = RESERVE_SEL
      ? chip("ยอดการจองเงิน (กล่อง 2)", fm(sumUsed) + " · " + uniqPlans(list).toLocaleString("en-US") + " แผน")
        + chip("ยอดที่จองแล้ว · แผนได้รับเรื่องแล้ว", fm(resSum(1)) + " · " + resPlans(1) + " แผน")
        + (resSum(3) ? chip("ยอดที่จองแล้ว · แผนอยู่ระหว่างดำเนินการ", fm(resSum(3)) + " · " + resPlans(3) + " แผน") : "")
      : "";
    box.innerHTML =
      `<style>#typeModalBox td,#typeModalBox th{padding:7px 8px;border-bottom:1px solid #eef1f6;text-align:left;vertical-align:top}#typeModalBox td.n{text-align:right;white-space:nowrap}#typeModalBox tbody tr:hover{background:#f0f6ff}#typeModalBox tbody tr[data-plan]{cursor:pointer}</style>` +
      `<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px">` +
        `<div><div style="font-size:16px;font-weight:700;color:#1a56b0">${CAT_SEL ? "หมวดเงิน: " : ""}${RESERVE_SEL ? "ยอดการจองเงิน — แผนที่จองเงินแล้วและแผนอยู่ระหว่างดำเนินการ" : REMAIN_SEL ? "ยอดคงเหลือหลังขออนุมัติ — แผนที่มีเงินเหลือและแผนที่ใช้เกินวงเงิน" : esc(CAT_SEL || TYPE_SEL)}</div>` +
        `<div style="font-size:12px;color:#6c757d;margin-top:2px">${SEL_FUND ? "แหล่งเงิน: " + esc(SEL_FUND) : "ทุกแหล่งเงิน"}${RESERVE_SEL ? " · แผนที่มียอดจองเงิน" : recvMode ? " · เฉพาะแผนที่จองเงินแล้ว" : ""}</div></div>` +
        `<span><button type="button" data-xls="1" style="cursor:pointer;border:1px solid #1e7e34;background:#fff;color:#1e7e34;border-radius:16px;padding:5px 12px;font-size:12px;margin-right:8px">⬇ Excel</button>` +
        `<button id="typeModalClose" title="ปิด" style="border:none;background:#eef1f6;border-radius:50%;width:30px;height:30px;font-size:14px;cursor:pointer;flex:none">✕</button></span>` +
      `</div>` +
      (CAT_SEL ? tabsHtml : "") +
      `<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">${RESERVE_SEL ? resChips : chip("จำนวนแผน", uniqPlans(list).toLocaleString("en-US") + " แผน") + chip("วงเงินรวม", fm(sumBud)) + chip("ยอดที่ใช้รวม", fm(sumUsed)) + chip(REMAIN_SEL ? "คงเหลือสุทธิ" : "คงเหลือรวม", fm(sumRem))}</div>` + remNote + resNote +
      `<div style="max-height:55vh;overflow:auto;border:1px solid #eef1f6;border-radius:8px"><table style="width:100%;border-collapse:collapse;font-size:13px"><thead style="position:sticky;top:0;background:#1a56b0;color:#fff"><tr><th>#</th><th>รหัสแผน</th><th>รายการ</th><th>หน่วยงาน</th><th>สถานะ</th><th>แหล่งเงิน</th><th class="n">วงเงิน</th><th class="n">ยอดที่ใช้</th><th class="n">คงเหลือ</th><th>เลข PR</th></tr></thead><tbody>${body}</tbody></table></div>`;
    box.style.display = "";
  }

  /* ---------- คลิกรายการแผน: ดูว่าอยู่ขั้นไหนในจัดซื้อจัดจ้าง ---------- */
  let PR_REQ = 0; // กันคำตอบของรายการเก่ามาทับรายการที่คลิกล่าสุด
  function closePrModal() {
    PR_REQ++;
    const ov = document.getElementById("prModal");
    if (ov) ov.style.display = "none";
  }
  function openPrModal(planCode) {
    const rows = RAW.plans.filter((r) => String(r.plan_code) === planCode);
    if (!rows.length) return;
    let ov = document.getElementById("prModal");
    if (!ov) {
      ov = document.createElement("div");
      ov.id = "prModal";
      ov.style.cssText = "position:fixed;inset:0;background:rgba(15,25,40,.5);display:none;z-index:9999;align-items:center;justify-content:center;padding:20px";
      ov.innerHTML = '<div id="prModalBox" style="background:#fff;max-width:900px;width:100%;max-height:90vh;overflow:auto;border-radius:12px;padding:18px 20px;box-shadow:0 12px 32px rgba(0,0,0,.3)"></div>';
      ov.addEventListener("click", (e) => {
        if (e.target === ov || (e.target.closest && e.target.closest("#prModalClose"))) closePrModal();
      });
      document.body.appendChild(ov);
      // Esc ปิดเฉพาะหน้าต่างสถานะก่อน (ไม่ปิดป๊อปอัปรายการที่อยู่ข้างหลัง)
      document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && ov.style.display !== "none") { e.stopImmediatePropagation(); closePrModal(); }
      }, true);
    }
    const r = rows[0];
    const prs = [...new Set(rows.map((x) => x.pr_code).filter(Boolean))].join(", ");
    const remark = r.sheet_remark ? `<div style="background:#fff8e1;border-radius:8px;padding:8px 12px;font-size:12px;margin-bottom:12px"><b>หมายเหตุ:</b> ${esc(r.sheet_remark)}</div>` : "";
    const head = `<div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:12px">` +
      `<div><div style="font-size:16px;font-weight:700;color:#1a56b0">สถานะจัดซื้อ: ${esc(planCode)}</div>` +
      `<div style="font-size:13px;color:#1f2d3d;margin-top:2px">${esc(r.plan_name)}</div>` +
      `<div style="font-size:12px;color:#6c757d;margin-top:2px">${esc(r.group_name || "")}</div></div>` +
      `<button id="prModalClose" type="button" title="ปิด" style="border:none;background:#eef1f6;border-radius:50%;width:30px;height:30px;cursor:pointer;flex:none">✕</button></div>` + remark;
    const box = document.getElementById("prModalBox");
    box.innerHTML = head + '<div style="padding:24px;text-align:center;color:#6c757d">กำลังโหลดสถานะ...</div>';
    ov.style.display = "flex";
    const req = ++PR_REQ;
    fetchJson(API_PRSTATUS, { fn: "PrStatus", plan_code: planCode, pr: prs })
      .then((res) => {
        if (req !== PR_REQ) return;
        if (!res.success) throw new Error(res.message);
        let html = (res.data || []).map(prCard).join("");
        if (!html) html = '<div style="padding:18px;text-align:center;background:#f4f7fb;border-radius:8px;color:#6c757d">ยังไม่มีเลข PR ของแผนนี้ในระบบจัดซื้อ</div>';
        if (res.missing && res.missing.length) html += `<div style="font-size:12px;color:#c62828;margin-top:8px">ไม่พบเลข PR ในระบบ: ${esc(res.missing.join(", "))}</div>`;
        box.innerHTML = head + html;
      })
      .catch(() => {
        if (req === PR_REQ) box.innerHTML = head + '<div style="padding:18px;text-align:center;color:#c62828">โหลดสถานะไม่สำเร็จ กรุณาลองใหม่</div>';
      });
  }
  function prCard(p) {
    const money = (n) => (n == null ? "-" : num(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    const tag = (t, bg, col) => `<span style="background:${bg};color:${col};border-radius:10px;padding:2px 8px;font-size:11px;font-weight:600;margin-left:6px">${t}</span>`;
    const steps = p.steps.map((s) => {
      const c = s.state === "done" ? ["#1e7e34", "#e6f4ea", "✓"] : s.state === "part" ? ["#b26a00", "#fff4e0", "◐"] : ["#9aa5b1", "#f1f3f5", "○"];
      return `<div style="flex:1;min-width:105px;background:${c[1]};border-radius:8px;padding:7px 6px;text-align:center;border-bottom:3px solid ${c[0]}">` +
        `<div style="font-size:12px;font-weight:700;color:${c[0]}">${c[2]} ${esc(s.name)}</div><div style="font-size:11px;color:#6c757d">${esc(s.note || "-")}</div></div>`;
    }).join("");
    const info = (label, val) => `<span style="margin-right:16px;white-space:nowrap"><span style="color:#6c757d">${label}:</span> ${esc(val || "-")}</span>`;
    const table = (heads, body) => `<table style="width:100%;border-collapse:collapse;font-size:12px;margin-top:4px"><thead><tr style="background:#eef3fb">${heads.map((h) => `<th style="padding:5px 8px;text-align:left">${h}</th>`).join("")}</tr></thead><tbody>${body}</tbody></table>`;
    const td = (v) => `<td style="padding:5px 8px;border-bottom:1px solid #eef1f6;vertical-align:top">${v}</td>`;
    const title = (t) => `<div style="font-size:12px;font-weight:700;color:#1a56b0;margin-top:12px">${t}</div>`;
    const contracts = p.contracts.length ? title("สัญญา / ใบสั่ง") + table(["เลขที่", "วันที่", "จำนวนเงิน", "งวด", "ตรวจรับ", "ขอเบิก", "เบิกจ่ายแล้ว"],
      p.contracts.map((c) => `<tr>${td(esc(c.code || "-"))}${td(esc(c.date || "-"))}${td(money(c.amount))}${td(c.period)}${td(c.check)}${td(c.withdraw)}${td(c.paid)}</tr>`).join("")) : "";
    // ประวัติขั้นตอน (ระบบบันทึก) + บันทึกที่เจ้าหน้าที่กรอกเอง รวมเป็นกลุ่มตามวันที่ ล่าสุดอยู่บน
    const groups = new Map();
    const groupOf = (x) => {
      const k = x.ymd || "";
      if (!groups.has(k)) groups.set(k, { ymd: k, date: x.date, steps: [], notes: [] });
      return groups.get(k);
    };
    p.history.slice().reverse().forEach((h) => groupOf(h).steps.push(h));
    p.events.forEach((e) => groupOf(e).notes.push(e));
    const noteText = (e) => [e.title, e.detail].filter(Boolean).join(" - ") || "-";
    const daysText = (d) => (d == null ? "" : d + " วัน");
    const lastStep = p.history.length ? p.history[p.history.length - 1] : null;
    const timeline = [...groups.values()].sort((x, y) => y.ymd.localeCompare(x.ymd)).map((g, i) => {
      const top = g.steps[0];
      const count = [g.steps.length ? g.steps.length + " ขั้นตอน" : "", g.notes.length ? "📝 " + g.notes.length + " บันทึก" : ""].filter(Boolean).join(" · ");
      const used = top && top.days != null ? "ใช้เวลา " + daysText(top.days) + (top === lastStep ? " (ถึงวันนี้)" : "") : "";
      const stepRows = g.steps.map((h) => `<tr>${td(esc(h.name) + (h.back ? tag("ส่งกลับ", "#fdecea", "#c62828") : ""))}${td(daysText(h.days) || "-")}</tr>`).join("");
      const noteRows = g.notes.map((e) => `<tr style="background:#fffbea"><td colspan="2" style="padding:5px 8px;border-bottom:1px solid #eef1f6">📝 <span style="color:#8a6d00">บันทึกจากเจ้าหน้าที่:</span> ${esc(noteText(e))}</td></tr>`).join("");
      return `<details${i === 0 ? " open" : ""} style="border:1px solid #e3e8f2;border-radius:8px;margin-top:6px;overflow:hidden">` +
        `<summary style="cursor:pointer;background:#eef3fb;padding:7px 10px;font-size:12px"><b>${esc(g.date || "ไม่ระบุวันที่")}</b> · ` +
        `<b style="color:#1a56b0">${esc(top ? top.name : noteText(g.notes[0]))}</b>` +
        `<span style="color:#6c757d"> · ${count}${used ? " · " + used : ""}</span></summary>` +
        `<table style="width:100%;border-collapse:collapse;font-size:12px"><colgroup><col><col style="width:110px"></colgroup><tbody>${stepRows}${noteRows}</tbody></table></details>`;
    }).join("");
    const history = timeline ? title('ประวัติขั้นตอน <span style="font-weight:400;color:#6c757d">(จัดกลุ่มตามวันที่ ล่าสุดอยู่บน · คลิกเพื่อเปิด/ปิด)</span>') + timeline : "";

    return `<div style="border:1px solid #dde3ee;border-radius:10px;padding:12px 14px;margin-bottom:12px">` +
      `<div style="font-size:14px;font-weight:700">${esc(p.pr_code)}${p.cancelled ? tag("PR ยกเลิก", "#fdecea", "#c62828") : ""}${p.linked ? "" : tag("ไม่ได้ผูกกับแผนนี้ในระบบ", "#fff4e0", "#b26a00")}</div>` +
      `<div style="font-size:12px;color:#495057;margin:2px 0 8px">${esc(p.subject || "")}</div>` +
      `<div style="background:#e8edfb;border-radius:8px;padding:8px 12px;margin-bottom:8px"><span style="font-size:12px;color:#6c757d">สถานะปัจจุบันในจัดซื้อ</span>` +
      `<div style="font-size:15px;font-weight:700;color:#1a56b0">${esc(p.status_name || "-")}</div>` +
      `<div style="font-size:12px;color:#6c757d">ตั้งแต่ ${esc(p.status_date || "-")}${p.status_days == null ? "" : " · " + p.status_days + " วันแล้ว"}</div></div>` +
      `<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px">${steps}</div>` +
      `<div style="font-size:12px">${info("วิธีดำเนินงาน", p.method)}${info("ผู้รับผิดชอบ", p.emp)}${info("ยอด PR", money(p.amount))}${info("ยอดจองเงิน", money(p.reserve_amt))}</div>` +
      contracts + history + `</div>`;
  }

  function bindPlanBoxClick() {
    document.addEventListener("click", (e) => {
      const tr = e.target.closest && e.target.closest("#typeModal tr[data-plan]");
      if (tr) openPrModal(tr.dataset.plan);
    });
    // ปุ่ม "⬇ Excel" ทั้งในรายการสถานะและป๊อปอัปหมวดเงิน/ประเภท
    document.addEventListener("click", (e) => {
      if (e.target.closest && e.target.closest("[data-xls]")) exportPlanXls();
    });
    // กล่อง 3 "ยอดคงเหลือหลังขออนุมัติ": คลิกแล้วเด้งป๊อปอัปรายการแผนที่ยังมียอดคงเหลือ (วงเงิน − ยอดที่ใช้ > 0)
    const kpi3 = document.getElementById("kpiAfterReserve");
    const kpi3Card = kpi3 && kpi3.closest(".ps-kpi");
    if (kpi3Card) {
      kpi3Card.style.cursor = "pointer";
      kpi3Card.addEventListener("click", () => openTypeModal("__REMAIN__", false));
    }
    // กล่อง 2 "ยอดการจองเงิน": คลิกแล้วเด้งป๊อปอัปรายการแผนที่นับในยอดนี้ พร้อมคำอธิบายความสัมพันธ์กับกล่อง 3
    const kpi2 = document.getElementById("kpiReserve");
    const kpi2Card = kpi2 && kpi2.closest(".ps-kpi");
    if (kpi2Card) {
      kpi2Card.style.cursor = "pointer";
      kpi2Card.addEventListener("click", () => { if (planBasedBoxes()) openTypeModal("__RESERVE__", false); });
    }
    // กล่อง 4 "ยอดทำสัญญา": คลิกแล้วเด้งป๊อปอัปรายการ PR ที่มี PO
    const kpi4 = document.getElementById("kpiContract");
    const kpi4Card = kpi4 && kpi4.closest(".ps-kpi");
    if (kpi4Card) {
      kpi4Card.style.cursor = "pointer";
      kpi4Card.addEventListener("click", () => openTypeModal("__PO__", false));
    }
    // กล่อง 5 "คงเหลือหลังการทำสัญญา" (แผน 06): คลิกดูรายสัญญา
    const kpi5 = document.getElementById("kpiSave");
    const kpi5Card = kpi5 && kpi5.closest(".ps-kpi");
    if (kpi5Card) {
      kpi5Card.style.cursor = "pointer";
      kpi5Card.addEventListener("click", () => { if (state.is06Save) openTypeModal("__POSAVE__", false); });
    }
    document.querySelectorAll(".ps-st").forEach((el) => {
      el.addEventListener("click", () => {
        const st = Number(el.dataset.st);
        TYPE_SEL = null;
        SEL_ST = SEL_ST === st ? null : st;
        renderPlanDetail();
        if (SEL_ST !== null) document.getElementById("stDetail").scrollIntoView({ behavior: "smooth", block: "nearest" });
      });
    });
  }

  /* ---------- แถวแผนตามมุมมอง (แผน 05/06 + แหล่งเงินที่เลือก) และยอดจากไฟล์ Excel ที่นำเข้า ---------- */
  function planRowsInView() {
    const prefix = ASSET_PLAN === "all" ? ["05-", "06-"] : [ASSET_PLAN + "-"];
    return RAW.plans.filter((r) => prefix.some((p) => String(r.plan_code).startsWith(p)) &&
      fundMatch(r.fund_id == null ? 0 : r.fund_id));
  }
  /* กล่อง 1-5 ตามคอลัมน์ L-P ของ Excel ทะเบียนคุมการใช้จ่าย (เฉพาะแผน 06 ที่นำเข้าไฟล์แล้ว)
     - ไม่เลือกแหล่งเงิน: ใช้ยอดแถว "รวมทั้งสิ้น" ของ Excel ตรง ๆ (รวมรายการที่ยอดอยู่แต่ไม่มีรหัสแผนด้วย)
     - เลือกแหล่งเงิน: รวมจากแถวแผนที่ตรงแหล่งเงินนั้น (ไม่รวมรายการที่ไม่มีรหัสแผน เพราะไม่มีแหล่งเงิน) */
  const BOX_ORIG = {};
  function excelBoxes() {
    if (!USE_EXCEL_BOXES || ASSET_PLAN !== "06") return null;
    const xt = RAW.xl;
    // ยังไม่เคยนำเข้าไฟล์ Excel (ไม่มียอดรวมทั้งสิ้น) -> แสดงกล่องเดิม ไม่เอายอดรายแผนเก่ามาแสดงปนกัน
    if (!xt) return null;
    if (isAllFunds() && xt) {
      return { i: xt.i || xt.d, l: xt.l, m: xt.m, n: xt.n, o: xt.o, p: xt.p, note: "ตาม Excel แถว รวมทั้งสิ้น · ไฟล์ " + xt.file + " · ชีต " + xt.sheet + " · นำเข้า " + xt.d_import };
    }
    const rows = planRowsInView();
    if (!rows.some((r) => r.approve != null)) return null;
    const sm = (k) => rows.reduce((a, r) => a + num(r[k]), 0);
    return { i: sm("budget"), l: sm("approve"), m: sm("xl_remain"), n: sm("remain_wip"), o: sm("remain_notstart"), p: sm("cancel_amt"),
      note: "ตาม Excel เฉพาะแหล่งเงินที่เลือก (รวมจากแถวที่มีรหัสแผน ไม่รวมรายการที่ไม่มีรหัสแผน)" };
  }
  function applyExcelBoxes(totBudget) {
    const ids = [["kpiBudget", "kpiBudgetSub"], ["kpiReserve", "kpiReserveSub"], ["kpiAfterReserve", "kpiAfterReserveSub"], ["kpiContract", "kpiContractSub"], ["kpiSave", "kpiSaveSub"], ["kpiExtra", "kpiExtraSub"], ["kpiExtra2", "kpiExtra2Sub"], ["kpiExtra3", "kpiExtra3Sub"]];
    const boxEls = ids.map(([v]) => $("#" + v).closest(".ps-kpi"));
    const titleEls = boxEls.map((b) => b.find(".ps-kpi-t")[0]);
    if (!BOX_ORIG.t) { BOX_ORIG.t = titleEls.map((e) => e.textContent); BOX_ORIG.cls = boxEls.map((b) => b.attr("class")); BOX_ORIG.valCls = ids.map(([v]) => $("#" + v).attr("class")); }
    const x = excelBoxes();
    const note = document.getElementById("psXlNote");
    const grid = boxEls[0].parent();
    if (!x) {
      titleEls.slice(0, 5).forEach((e, i) => { e.textContent = BOX_ORIG.t[i]; boxEls[i].attr("class", BOX_ORIG.cls[i]); $("#" + ids[i][0]).attr("class", BOX_ORIG.valCls[i]); });
      if (isSysPlan() || ASSET_PLAN === "all") {
        const planTxt = ASSET_PLAN === "all" ? "แผน 05 + 06" : "แผน " + ASSET_PLAN;
        // กล่อง 6-8 แสดงทุกมุมมอง (05 / 06 / รวม) เหมือนแผน 06: กล่อง 6 = ยอดคงเหลือของแผนที่ "อยู่ระหว่างดำเนินการ" (วงเงิน − ยอดที่จองไปแล้ว) เงินที่ยังรอ PR/จองเพิ่ม ไม่อยู่ในกล่อง 3
        const wip = planRowsInView().filter((r) => Number(r.status) === 3);
        // แผนที่มีเลข PR แต่ยังไม่มีการจองเงินในระบบ (has_reserve = 0, เช่น 05-DEN-000-001 รอวาระเงินบริจาค) ยอด PR ไม่ถือเป็นยอดจอง ต้องนับเป็นงบคงเหลือเต็มวงเงิน
        const wipRemain = wip.reduce((a, r) => a + Math.max(0, (Number(r.budget) || 0) - (Number(r.has_reserve) ? (Number(r.amount) || 0) : 0)), 0);
        titleEls[5].textContent = "6. คงเหลืออยู่ระหว่างดำเนินการ";
        boxEls[5].attr("class", "ps-kpi ps-kpi-green").attr("data-tip", "ที่มา: " + planTxt + " ที่สถานะ \"อยู่ระหว่างดำเนินการ\"\nสูตร: วงเงินของแผน − ยอดที่จองไปแล้ว").css({ display: "", cursor: "default" });
        $("#" + ids[5][0]).attr("class", "ps-kpi-v ps-green").text(fmt(wipRemain));
        $("#" + ids[5][1]).text("อยู่ระหว่างดำเนินการ/รอจอง " + uniqPlans(wip).toLocaleString("en-US") + " แผน · วงเงิน − ยอดจอง");
        boxEls[5].show().css("display", "");
        // กล่อง 7 = คงเหลือยังไม่ดำเนินการ: วงเงินของแผนที่ ยังไม่ได้รับเรื่อง (ยังไม่มี PR/ยังไม่จอง) ทั้งหมดยังไม่ถูกใช้
        const notStart = planRowsInView().filter((r) => Number(r.status) === 2);
        const notStartRemain = notStart.reduce((a, r) => a + Math.max(0, (Number(r.budget) || 0) - (Number(r.amount) || 0)), 0);
        titleEls[6].textContent = "7. คงเหลือยังไม่ดำเนินการ";
        boxEls[6].attr("class", "ps-kpi").attr("data-tip", "ที่มา: " + planTxt + " ที่สถานะ ยังไม่ได้รับเรื่อง\nสูตร: วงเงินของแผน − ยอดที่ใช้ (ยังไม่มี PR จึงเท่ากับวงเงินเต็ม)").show().css("display", "");
        $("#" + ids[6][0]).attr("class", "ps-kpi-v").text(fmt(notStartRemain));
        $("#" + ids[6][1]).text("ยังไม่ได้รับเรื่อง " + uniqPlans(notStart).toLocaleString("en-US") + " แผน · วงเงิน − ยอดที่ใช้");
        // กล่อง 8 = ยกเลิกไม่ดำเนินการ: วงเงินของแผนที่ยกเลิก
        const cancelled = planRowsInView().filter((r) => Number(r.status) === 4);
        const cancelAmt = cancelled.reduce((a, r) => a + (Number(r.budget) || 0), 0);
        titleEls[7].textContent = "8. ยกเลิกไม่ดำเนินการ";
        boxEls[7].attr("class", "ps-kpi ps-kpi-red").attr("data-tip", "ที่มา: " + planTxt + " ที่สถานะ ยกเลิก\nสูตร: วงเงินของแผนที่ยกเลิก").show().css({ display: "", cursor: "default" });
        $("#" + ids[7][0]).attr("class", "ps-kpi-v ps-red").text(fmt(cancelAmt));
        $("#" + ids[7][1]).text("ยกเลิก " + uniqPlans(cancelled).toLocaleString("en-US") + " แผน");
        grid.removeClass("ps-kpis6 ps-kpis7").addClass("ps-kpis8");
      } else {
        boxEls[5].hide();
        boxEls[6].hide();
        boxEls[7].hide();
        grid.removeClass("ps-kpis6 ps-kpis7 ps-kpis8");
      }
      if (note) note.style.display = "none";
      return;
    }
    // 6 กล่อง ตามคอลัมน์ I, L, M, N, O, P ของ Excel
    const defs = [
      ["1. ยอดงบประมาณที่ได้รับจัดสรร", x.i, "", "ps-kpi", "ps-kpi-v"],
      ["2. ยอดการจองเงิน", x.l, pct(ratio(x.l, x.i)) + " ของงบจัดสรร", "ps-kpi", "ps-kpi-v"],
      ["3. ยอดคงเหลือหลังขออนุมัติ", x.m, "", "ps-kpi ps-kpi-green", "ps-kpi-v ps-green"],
      ["4. คงเหลืออยู่ระหว่างดำเนินการ", x.n, "", "ps-kpi", "ps-kpi-v"],
      ["5. คงเหลือยังไม่ดำเนินการ", x.o, "", "ps-kpi", "ps-kpi-v"],
      ["6. ยกเลิกไม่ดำเนินการ", x.p, "", "ps-kpi ps-kpi-red", "ps-kpi-v ps-red"],
    ];
    grid.removeClass("ps-kpis7 ps-kpis8").addClass("ps-kpis6");
    boxEls[6].hide();
    boxEls[7].hide();
    boxEls[5].show();
    defs.forEach((d, i) => {
      titleEls[i].textContent = d[0];
      boxEls[i].attr("class", d[3]);
      $("#" + ids[i][0]).attr("class", d[4]).text(fmt(d[1]));
      $("#" + ids[i][1]).text(d[2]);
    });
    boxEls[5].css("display", "");
    // [ผู้ใช้สั่ง] ไม่แสดงบรรทัดที่มาของไฟล์ Excel ใต้กล่อง (ตาม Excel แถว รวมทั้งสิ้น · ไฟล์ ... · นำเข้า ...)
    if (note) { note.style.display = "none"; note.textContent = ""; }
  }

  /* ---------- กล่องสถานะรหัสแผน: จำนวน PR / จำนวนแผน (ข้อมูลจากรายการแผนของหน้า ByAsset) ---------- */
  function renderPlanBoxes() {
    const prefix = ASSET_PLAN === "all" ? ["05-", "06-"] : [ASSET_PLAN + "-"];
    const rows = RAW.plans.filter((r) => prefix.some((p) => String(r.plan_code).startsWith(p)) &&
      fundMatch(r.fund_id == null ? 0 : r.fund_id));
    // เหมือนปุ่มสถานะของหน้า ByAsset: จำนวนแผน · วงเงิน (เพิ่มจำนวน PR ที่ไม่ซ้ำเป็นบรรทัดเล็ก)
    const box = (list, withUsed) => {
      const prs = new Set();
      list.forEach((r) => String(r.pr_code || "").split(/,\s*/).map((c) => c.trim()).filter((c) => c && c !== "-").forEach((c) => prs.add(c)));
      const bud = list.reduce((a, r) => a + (Number(r.budget) || 0), 0);
      const used = list.reduce((a, r) => a + (Number(r.amount) || 0), 0);
      const fm = (n) => n.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      return uniqPlans(list).toLocaleString("en-US") + " แผน" +
        '<div style="font-size:12px;font-weight:normal;margin-top:4px">วงเงิน ' + fm(bud) + "</div>" +
        (withUsed ? '<div style="font-size:12px;font-weight:normal">จองแล้ว ' + fm(used) + " · เหลือ " + fm(bud - used) + "</div>" : "") +
        '<div style="font-size:11px;font-weight:normal;color:#6c757d">PR ' + prs.size.toLocaleString("en-US") + " รายการ</div>";
    };
    const lists = { 0: rows, 1: rows.filter((r) => r.status === 1), 2: rows.filter((r) => r.status === 2), 3: rows.filter((r) => r.status === 3), 4: rows.filter((r) => r.status === 4) };
    PLAN_LISTS = lists;
    const seqMax = rows.reduce((a, r) => Math.max(a, num(r.seq)), 0);
    $("#stAll").html(box(lists[0]) + (seqMax > 0 ? '<div style="font-size:11px;font-weight:normal;color:#3a57c4;margin-top:2px">ลำดับแผน ' + seqMax.toLocaleString("en-US") + " รายการ คิดเป็น " + uniqPlans(lists[0]).toLocaleString("en-US") + " แผน</div>" : ""));
    $("#stRecv").html(box(lists[1], ASSET_PLAN === "06"));
    $("#stNone").html(box(lists[2]));
    $("#stWait").html(box(lists[3], ASSET_PLAN === "06"));
    $("#stCancel").html(box(lists[4]));
    renderPlanDetail();
  }

  /* ---------- tables ---------- */
  /* ตารางสรุปของแผน 06: แยกตามสถานะแผน ให้ตรงกับกล่องสถานะ (จำนวนแผน · จำนวน PR ของแต่ละสถานะ) */
  function renderPlanTable06(totBudget) {
    const pv = planRowsInView();
    const defs = [[1, "จองเงินแล้ว"], [3, "อยู่ระหว่างดำเนินการ"], [2, "ยังไม่ได้รับเรื่อง"], [4, "ยกเลิก"]];
    const groups = {};
    defs.forEach(([st, name]) => {
      const rows = pv.filter((r) => Number(r.status) === st);
      const prSet = new Set();
      rows.forEach((r) => String(r.pr_code || "").split(",").map((c) => c.trim()).filter((c) => c && c !== "-").forEach((c) => prSet.add(c)));
      groups[st] = { st, name, plans: uniqPlans(rows), prSet, bud: rows.reduce((a, r) => a + (Number(r.budget) || 0), 0), used: rows.reduce((a, r) => a + (Number(r.amount) || 0), 0), po: 0, con: 0, res: 0 };
    });
    // PR -> กลุ่มสถานะแผน (PR ที่ไม่มีในรายการ PR ของแผนใด แต่ระบุว่าอยู่ในแผน นับเข้ากลุ่มจองเงินแล้ว)
    const grpOf = (code) => { const c = String(code || "").trim(); for (const [st] of defs) { if (groups[st].prSet.has(c)) return st; } return 1; };
    state.prGroupOf = grpOf;
    state.planGroups = groups;
    (state.prsView || []).filter((r) => num(r.plan_status) === 1 && num(r.has_po) > 0).forEach((r) => {
      const g = groups[grpOf(r.c_code)];
      // นับเฉพาะ PR ที่อยู่ในรายการ PR ของแผนกลุ่มนั้น (PR ที่ระบุรหัสแผนไม่ตรงแผนใด เช่น PR25691000071 ยังไม่นับ รอ user ยืนยัน)
      if (!g.prSet.has(String(r.c_code || "").trim())) return;
      g.po++; g.con += num(r.f_amt); g.res += num(r.f_pr_reserve);
    });
    const out = state.plan[2];
    let h = "<tr><th>แผนงานการจัดซื้อ</th><th>งบประมาณจัดสรร (บาท)</th><th>ยอดที่ใช้ (จองแล้ว, บาท)</th><th>ยอดทำสัญญา (บาท)</th><th>ส่วนต่างประหยัดได้ (บาท)</th><th>อัตราประหยัด (%)</th></tr>";
    let tb = 0, tu = 0, tc = 0, ts = 0;
    defs.forEach(([st]) => {
      const g = groups[st];
      const sv = g.res - g.con;
      tb += g.bud; tu += g.used; tc += g.con; ts += sv;
      const prTxt = g.prSet.size ? g.prSet.size.toLocaleString("en-US") + " PR" : "ยังไม่มี PR";
      const poTxt = g.po ? " · มี PO " + g.po : "";
      h += `<tr data-grp="${st}" style="cursor:pointer" title="คลิกเพื่อดูรายการ PR"><td>ตามแผน · ${g.name} <span style="color:#1a56b0;font-size:11px">▸</span> <small class="text-muted">(${g.plans.toLocaleString("en-US")} แผน · ${prTxt}${poTxt})</small></td><td class="n">${fmt(g.bud)}</td><td class="n">${fmt(g.used)}</td><td class="n">${fmt(g.con)}</td><td class="n">${g.con ? fmt(sv) : "-"}</td><td class="n">${g.con && g.bud > 0 ? pct(ratio(sv, g.bud)) : "-"}</td></tr>`;
    });
    if (out.ids.size) {
      tu += state.planReserved[2];
      h += `<tr data-ps="2" style="cursor:pointer" title="คลิกเพื่อดูรายการ PR"><td>นอกแผน <span style="color:#1a56b0;font-size:11px">▸</span> <small class="text-muted">(${out.ids.size} PR · มี PO ${out.po})</small></td><td class="n">-</td><td class="n">${fmt(state.planReserved[2])}</td><td class="n">${fmt(out.amt || 0)}</td><td class="n">-</td><td class="n">-</td></tr>`;
      tc += out.amt || 0;
    }
    if (state.plan[0].ids.size) {
      tu += state.planReserved[0];
      h += `<tr data-ps="0" style="cursor:pointer" title="คลิกเพื่อดูรายการ PR"><td>ไม่ระบุแผน <span style="color:#1a56b0;font-size:11px">▸</span> <small class="text-muted">(${state.plan[0].ids.size} PR)</small></td><td class="n">-</td><td class="n">${fmt(state.planReserved[0])}</td><td class="n">${fmt(state.plan[0].amt || 0)}</td><td class="n">-</td><td class="n">-</td></tr>`;
      tc += state.plan[0].amt || 0;
    }
    h += `<tr class="tot"><td>รวมทั้งสิ้น</td><td class="n">${fmt(tb)}</td><td class="n">${fmt(tu)}</td><td class="n">${fmt(tc)}</td><td class="n">${fmt(ts)}</td><td class="n">${pct(ratio(ts, tb))}</td></tr>`;
    h += `<tr><td colspan="6" style="font-size:12px;color:#6c757d;text-align:left">คลิกแถวเพื่อดูรายการ PR · จำนวนแผนและจำนวน PR ของแต่ละสถานะตรงกับกล่องสถานะด้านบน${out.ids.size ? " · ยอดที่ใช้ของ นอกแผน " + fmt(state.planReserved[2]) + " ไม่นับในกล่อง 2" : ""}</td></tr>`;
    $("#tblPlan").html(h);
    $("#tblPlan").off("click").on("click", "tr[data-grp],tr[data-ps]", function () {
      const g = $(this).attr("data-grp");
      openTypeModal(g ? "__PRLISTs" + g : "__PRLIST" + String($(this).attr("data-ps")), false);
    });
  }

  function renderPlanTable(totBudget, totContract) {
    const p = state.plan;
    const rows = [["ตามแผน", p[1]], ["นอกแผน", p[2]]];
    if (p[0].ids.size) rows.push(["ไม่ระบุแผน", p[0]]);
    // งบตามแผน = ผลรวมวงเงินของแผนในหน้านี้ (ตามตัวกรองแหล่งเงิน) / งบนอกแผน = งบจัดสรรรวม − งบตามแผน
    const planBudget = planRowsInView().reduce((a, r) => a + (Number(r.budget) || 0), 0);
    const budgetOf = { "ตามแผน": planBudget, "นอกแผน": Math.max(0, totBudget - planBudget), "ไม่ระบุแผน": 0 };
    // ส่วนต่างประหยัดได้ = งบประมาณ − ยอดที่ใช้ / แผน 05 (ทุกแหล่งเงิน) = วงเงินของแผนที่จองเงินแล้ว − ยอดที่ใช้
    // ให้ตรงกับการ์ด "ยอดการจองเงิน": แผน 05 (ทุกแหล่งเงิน) ใช้ยอดจองจริงของแผนที่จองเงินแล้ว
    const recvUsed = (planBasedBoxes())
      ? planRowsInView().filter((r) => usedRow(r)).reduce((a, r) => a + (Number(r.amount) || 0), 0)
      : null;
    const recvLimit = recvUsed !== null
      ? planRowsInView().filter((r) => Number(r.status) === 1).reduce((a, r) => a + (Number(r.budget) || 0), 0)
      : null;
    // ส่วนต่างประหยัดได้ = คงเหลือหลังทำสัญญา = วงเงินของแผนที่ทำสัญญาแล้ว − ยอดทำสัญญา (ให้ตรงกับกล่อง 5) ยังไม่มีสัญญา = 0
    const limitOf = state.poPlanRows ? { "ตามแผน": state.contractLimit, "นอกแผน": 0, "ไม่ระบุแผน": 0 } : budgetOf;
    const usedOf = recvUsed !== null
      ? { "ตามแผน": recvUsed, "นอกแผน": (ASSET_PLAN === "06" || ASSET_PLAN === "all") ? state.planReserved[2] : 0, "ไม่ระบุแผน": 0 }
      : { "ตามแผน": state.planReserved[1], "นอกแผน": state.planReserved[2], "ไม่ระบุแผน": state.planReserved[0] };
    if (recvUsed !== null && ASSET_PLAN === "06") { renderPlanTable06(totBudget); return; }
    let h = "<tr><th>แผนงานการจัดซื้อ</th><th>งบประมาณจัดสรร (บาท)</th><th>ยอดที่ใช้ (จองแล้ว, บาท)</th><th>ยอดทำสัญญา (บาท)</th><th>ส่วนต่างประหยัดได้ (บาท)</th><th>อัตราประหยัด (%)</th></tr>";
    rows.forEach(([n, v]) => {
      const bud = budgetOf[n] || 0;
      const used = usedOf[n] || 0;
      const sv = (limitOf[n] || 0) - (v.amt || 0);
      const rate = bud > 0 ? pct(ratio(sv, bud)) : "-";
      const psOf = n === "ตามแผน" ? 1 : n === "นอกแผน" ? 2 : 0;
      h += `<tr data-ps="${psOf}" style="cursor:pointer" title="คลิกเพื่อดูรายการ PR"><td>${n} <span style="color:#1a56b0;font-size:11px">▸</span> <small class="text-muted">(${v.ids.size} PR · มี PO ${v.po})</small></td><td class="n">${bud > 0 ? fmt(bud) : "-"}</td><td class="n">${fmt(used)}</td><td class="n">${fmt(v.amt)}</td><td class="n">${bud > 0 ? fmt(sv) : "-"}</td><td class="n">${rate}</td></tr>`;
    });
    const totUsed = usedOf["ตามแผน"] + usedOf["นอกแผน"] + usedOf["ไม่ระบุแผน"];
    const save = state.contractLimit - totContract;
    h += `<tr class="tot"><td>รวมทั้งสิ้น</td><td class="n">${fmt(totBudget)}</td><td class="n">${fmt(totUsed)}</td><td class="n">${fmt(totContract)}</td><td class="n">${fmt(save)}</td><td class="n">${pct(ratio(save, totBudget))}</td></tr>`;
    h += `<tr><td colspan="6" style="font-size:12px;color:#6c757d;text-align:left">คลิกแถว ตามแผน / นอกแผน / ไม่ระบุแผน เพื่อดูรายการ PR และที่มาของจำนวน (หน่วยเป็น PR ไม่ใช่จำนวนแผน)</td></tr>`;
    // แผน 06: ยอดจองของ PR นอกแผนรวมอยู่ในตารางนี้ แต่ไม่นับในกล่อง 2 (กล่อง 2 นับเฉพาะแผนที่มีรหัสแผน 06)
    if (recvUsed !== null && (ASSET_PLAN === "06" || ASSET_PLAN === "all") && state.planReserved[2] > 0) {
      h += `<tr><td colspan="6" style="font-size:12px;color:#6c757d;text-align:left">หมายเหตุ: ยอดที่ใช้ของ "นอกแผน" ${fmt(state.planReserved[2])} (${state.plan[2].ids.size} PR) ไม่นับรวมในกล่อง 2 เพราะกล่อง 2 นับเฉพาะแผนที่มีรหัสแผน (05/06)</td></tr>`;
    }
    $("#tblPlan").html(h);
    $("#tblPlan").off("click").on("click", "tr[data-ps]", function () { openTypeModal("__PRLIST" + String($(this).attr("data-ps")), false); });
  }

  function renderFundTable(list, totBudget, totContract, totUsed) {
    let h = "<tr><th>แหล่งเงิน</th><th>งบประมาณจัดสรร (บาท)</th><th>ยอดที่ใช้ (จองแล้ว, บาท)</th><th>ยอดทำสัญญา (บาท)</th><th>ส่วนต่างประหยัดได้ (บาท)</th><th>สัดส่วนยอดสัญญา (%)</th></tr>";
    list.forEach((f) => {
      const sv = f.conLimit - f.contract;
      h += `<tr><td>${esc(f.name)}</td><td class="n">${fmt(f.budget)}</td><td class="n">${fmt(f.used)}</td><td class="n">${fmt(f.contract)}</td><td class="n">${fmt(sv)}</td><td class="n">${pct(ratio(f.contract, totContract))}</td></tr>`;
    });
    h += `<tr class="tot"><td>รวมทั้งสิ้น</td><td class="n">${fmt(totBudget)}</td><td class="n">${fmt(totUsed)}</td><td class="n">${fmt(totContract)}</td><td class="n">${fmt(list.reduce((a, f) => a + f.conLimit, 0) - totContract)}</td><td class="n">100.00%</td></tr>`;
    $("#tblFund").html(h);
  }

  /* สรุปตามหมวดเงิน (ตามชีต) — คลิกหมวดเพื่อดูรายการแผนในหมวดนั้นในป๊อปอัป */
  function renderTypeTable(list, totBudget, totContract, totCount) {
    const recvMode = planBasedBoxes();
    // งบประมาณนับทุกแผนในหมวด (ทุกสถานะ) ส่วนยอดที่ใช้นับเฉพาะแผนที่ได้รับเรื่องแล้วในโหมดแผน 05
    const rowsP = planRowsInView();
    const STN = { 1: "จองเงินแล้ว", 2: "ยังไม่ได้รับเรื่อง", 3: ST_NAME[3], 4: "ยกเลิก" };
    const cats = {};
    rowsP.forEach((r) => {
      const k = catOf(r);
      const c = cats[k] || (cats[k] = { name: k, plans: new Set(), st: { 1: new Set(), 2: new Set(), 3: new Set(), 4: new Set() }, budget: 0, limit: 0, used: 0 });
      c.plans.add(r.plan_code);
      if (c.st[Number(r.status)]) c.st[Number(r.status)].add(r.plan_code);
      c.budget += Number(r.budget) || 0;
      c.limit += (!recvMode || Number(r.status) === 1) ? Number(r.budget) || 0 : 0;
      const is06 = ASSET_PLAN === "06" && recvMode;
      c.used += recvMode ? (usedRow(r) ? Number(r.amount) || 0 : 0) : (Number(r.amount) || 0);
      if (is06 && Number(r.status) === 1) c.used1 = (c.used1 || 0) + (Number(r.amount) || 0); // ยอดจองของแผนจองเงินแล้ว (ไว้คิดส่วนต่างให้ตรงกล่อง 3)
    });
    const catList = Object.values(cats);
    catList.forEach((c) => { c.sv = c.limit - (ASSET_PLAN === "06" && recvMode ? (c.used1 || 0) : c.used); });
    state.typeCats = catList;
    state.typeStText = (c) => [1, 3, 2, 4].filter((s) => c.st[s].size > 0).map((s) => `${STN[s]} <b>${c.st[s].size}</b>`).join(" · ");
    drawTypeTable();
  }

  /* ตารางหมวด: ช่องค้นหา + กดหัวคอลัมน์เรียงลำดับ + เลื่อนดูในกรอบ (หัวตารางและแถวรวมค้างไว้) แทนการแสดงยาวทั้งหน้า */
  let TYPE_SORT = { k: "budget", d: -1 };
  let TYPE_Q = "";
  function drawTypeTable() {
    const all = state.typeCats || [];
    const tbl = document.getElementById("tblType");
    if (!tbl) return;
    // กรอบเลื่อน + แถบเครื่องมือ (สร้างครั้งเดียว)
    if (!document.getElementById("psTypeWrap")) {
      const wrap = document.createElement("div");
      wrap.id = "psTypeWrap";
      wrap.style.cssText = "max-height:430px;overflow:auto;border:1px solid #dfe3ea;border-radius:6px";
      tbl.parentNode.insertBefore(wrap, tbl);
      wrap.appendChild(tbl);
      const tools = document.createElement("div");
      tools.id = "psTypeTools";
      tools.style.cssText = "display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 0 6px";
      tools.innerHTML = '<input id="psTypeQ" type="search" placeholder="ค้นหาประเภท/หมวด..." style="flex:0 1 240px;padding:4px 10px;border:1px solid #c9d3e3;border-radius:14px;font-size:12px;outline:none"><span id="psTypeCnt" style="font-size:12px;color:#6c757d"></span>';
      wrap.parentNode.insertBefore(tools, wrap);
      $("#psTypeQ").on("input", function () { TYPE_Q = String(this.value || "").trim().toLowerCase(); drawTypeTable(); });
    }
    const rows = all.filter((c) => !TYPE_Q || c.name.toLowerCase().indexOf(TYPE_Q) >= 0);
    const key = { name: (c) => c.name, plans: (c) => c.plans.size, budget: (c) => c.budget, used: (c) => c.used, sv: (c) => c.sv, rate: (c) => (c.budget > 0 ? c.sv / c.budget : -1) }[TYPE_SORT.k];
    rows.sort((a, b) => {
      const x = key(a), y = key(b);
      return (typeof x === "string" ? String(x).localeCompare(String(y), "th") : x - y) * TYPE_SORT.d;
    });
    let tb = 0, tu = 0, tp = 0, ts = 0;
    rows.forEach((c) => { tb += c.budget; tu += c.used; tp += c.plans.size; ts += c.sv; });
    const arrow = (k) => (TYPE_SORT.k === k ? (TYPE_SORT.d > 0 ? " ▲" : " ▼") : "");
    const th = (k, t, st) => `<th data-sort="${k}" style="cursor:pointer;position:sticky;top:0;z-index:2;white-space:nowrap${st || ""}">${t}${arrow(k)}</th>`;
    let h = "<thead><tr>" + th("name", ASSET_PLAN === "06" ? "ประเภทรายจ่าย" : "หมวดเงิน") + th("plans", "จำนวนแผน") + '<th style="position:sticky;top:0;z-index:2">สถานะ (จำนวนแผน)</th>' + th("budget", "งบประมาณจัดสรร (บาท)") + th("used", "ยอดที่ใช้ (บาท)") + th("sv", "ส่วนต่างประหยัดได้ (บาท)") + th("rate", "อัตราประหยัด (%)") + "</tr></thead><tbody>";
    rows.forEach((c) => {
      h += `<tr data-cat="${esc(c.name)}" style="cursor:pointer" title="คลิกเพื่อดูรายการในหมวดนี้"><td>${esc(c.name)} <span style="color:#1a56b0;font-size:11px">▸ ดูรายการ</span></td><td class="c">${c.plans.size}</td><td style="font-size:12px;line-height:1.7">${state.typeStText(c)}</td><td class="n">${fmt(c.budget)}</td><td class="n">${fmt(c.used)}</td><td class="n">${fmt(c.sv)}</td><td class="n">${c.budget > 0 ? pct(ratio(c.sv, c.budget)) : "-"}</td></tr>`;
    });
    if (!rows.length) h += '<tr><td colspan="7" style="text-align:center;color:#6c757d;padding:14px">ไม่พบหมวดที่ค้นหา</td></tr>';
    h += "</tbody><tfoot>" + `<tr class="tot"><td style="position:sticky;bottom:0">${TYPE_Q ? "รวมที่แสดง" : "รวมทั้งสิ้น"} (${rows.length} หมวด)</td><td class="c" style="position:sticky;bottom:0">${tp}</td><td style="position:sticky;bottom:0"></td><td class="n" style="position:sticky;bottom:0">${fmt(tb)}</td><td class="n" style="position:sticky;bottom:0">${fmt(tu)}</td><td class="n" style="position:sticky;bottom:0">${fmt(ts)}</td><td class="n" style="position:sticky;bottom:0">${pct(ratio(ts, tb))}</td></tr>` + "</tfoot>";
    tbl.innerHTML = h;
    $("#psTypeCnt").text(TYPE_Q ? "แสดง " + rows.length + " จาก " + all.length + " หมวด" : "ทั้งหมด " + all.length + " หมวด · กดหัวคอลัมน์เพื่อเรียงลำดับ");
    $("#tblType").off("click").on("click", "tr[data-cat]", function () { openTypeModal(String($(this).attr("data-cat")), true); });
    $("#tblType").on("click", "th[data-sort]", function () {
      const k = String($(this).attr("data-sort"));
      TYPE_SORT = TYPE_SORT.k === k ? { k, d: -TYPE_SORT.d } : { k, d: k === "name" ? 1 : -1 };
      drawTypeTable();
    });
  }

  /* ---------- charts ---------- */
  function renderCharts() {
    const money = (v) => num(v).toLocaleString("en-US", { maximumFractionDigits: 0 });

    // 1) งบประมาณจัดสรร (สีน้ำเงิน) vs ยอดทำสัญญา = จองสัญญา (PO) (สีเขียว)
    // งบจัดสรรในระบบไม่ได้แยกตามแผน/นอกแผน จึงเทียบรายแหล่งเงิน (ปุ่มกรองแหล่งเงินด้านบนใช้ได้)
    const lab = { show: true, position: "top", fontSize: 10, formatter: (p) => (Math.abs(p.value) > EPS ? fmt(p.value) : "") };
    chartOf("chartPlan").setOption({
      title: { text: "เปรียบเทียบงบประมาณจัดสรรกับยอดทำสัญญา (แยกตามแหล่งเงิน)", left: "center", textStyle: { fontSize: 13, color: "#555" } },
      tooltip: { trigger: "axis", axisPointer: { type: "shadow" }, valueFormatter: (v) => fmt(v) },
      legend: { bottom: 0, data: ["งบประมาณจัดสรร (บาท)", "ยอดทำสัญญา (บาท)"] },
      grid: { left: 130, right: 20, top: 45, bottom: 75 },
      xAxis: { type: "category", name: "แหล่งเงิน", nameLocation: "middle", nameGap: 30, data: state.fundList.map((f) => f.name) },
      yAxis: { type: "value", name: "จำนวนเงิน (บาท)", nameLocation: "middle", nameGap: 105, axisLabel: { formatter: (v) => fmt(v) } },
      series: [
        { name: "งบประมาณจัดสรร (บาท)", type: "bar", data: state.fundList.map((f) => f.budget), itemStyle: { color: "#3d5a99" }, label: lab },
        { name: "ยอดทำสัญญา (บาท)", type: "bar", data: state.fundList.map((f) => f.contract), itemStyle: { color: "#3dbf8f" }, label: lab },
      ],
    });

    // 2) สัดส่วนยอดที่ใช้ (จองแล้ว) ตามแหล่งเงิน — คลิกแหล่งเงินเพื่อกรองกราฟประเภทค่าใช้จ่าย (คลิกซ้ำเพื่อยกเลิก)
    const rowsU = state.usedRows || [];
    const fundUsed = {};
    rowsU.forEach((r) => { fundUsed[r.fund] = (fundUsed[r.fund] || 0) + r.amt; });
    const fundData = Object.entries(fundUsed).filter(([, v]) => v > EPS).map(([name, value]) => ({ name, value }));
    const fundChart = chartOf("chartFund");
    fundChart.setOption({
      title: { text: "สัดส่วนยอดที่ใช้ (จองแล้ว) แยกตามแหล่งเงิน", left: "center", textStyle: { fontSize: 13, color: "#555" } },
      tooltip: { trigger: "item", formatter: (p) => `${esc(p.name)}<br>${fmt(p.value)} (${p.percent}%)` },
      legend: { orient: "vertical", right: 10, top: "middle" },
      color: COLORS,
      series: [{ type: "pie", radius: ["40%", "70%"], center: ["40%", "55%"], label: { show: false }, data: fundData, selectedMode: "single", selectedOffset: 8 }],
    });
    fundChart.off("click");
    fundChart.on("click", (p) => {
      SEL_FUND = null; // กรองระดับหน้า (selectedFunds) แทน
      if (state.pickFundByName) state.pickFundByName(p.name);
    });

    // 3) ยอดที่ใช้ตามประเภทค่าใช้จ่าย (แนวนอน มากไปน้อย) — กรองตามแหล่งเงินที่เลือกในกราฟโดนัท
    const typeUsed = {};
    rowsU.forEach((r) => {
      if (SEL_FUND && r.fund !== SEL_FUND) return;
      typeUsed[r.type] = (typeUsed[r.type] || 0) + r.amt;
    });
    const typeData = Object.entries(typeUsed).filter(([, v]) => v > EPS).sort((a, b) => a[1] - b[1]);
    const typeChart = chartOf("chartType");
    typeChart.on("click", (p) => openTypeModal(p.name));
    typeChart.setOption({
      title: { text: SEL_FUND ? "ยอดที่ใช้แยกตามประเภทค่าใช้จ่าย: " + SEL_FUND : "ยอดที่ใช้แยกตามประเภทค่าใช้จ่าย (ทุกแหล่งเงิน)", left: "center", textStyle: { fontSize: 13, color: "#555" } },
      tooltip: { trigger: "axis", axisPointer: { type: "shadow" }, valueFormatter: (v) => fmt(v) },
      grid: { left: 180, right: 30, top: 40, bottom: 30 },
      xAxis: { type: "value", axisLabel: { formatter: (v) => money(v / 1e6) + " ล." } },
      yAxis: { type: "category", data: typeData.map(([n]) => n), axisLabel: { fontSize: 10, width: 165, overflow: "truncate" } },
      series: [{ type: "bar", data: typeData.map(([, v]) => v), itemStyle: { color: "#1a56b0" } }],
    });
  }

  window.addEventListener("resize", () => charts.forEach((c) => c.resize()));
  initYear();
  initPlanButtons();
  bindPlanBoxClick();
  load();
})();
