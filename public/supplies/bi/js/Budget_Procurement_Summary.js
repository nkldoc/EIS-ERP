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
  const catOf = (r) => r.category || "ไม่ระบุหมวด";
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
    $("#psFundBar").off("click").on("click", ".ps-chip", function () {
      const id = String($(this).data("id"));
      if (id === "all") selectedFunds = new Set();
      else if (selectedFunds.has(id)) selectedFunds.delete(id);
      else selectedFunds.add(id);
      $("#psFundBar .ps-chip").each(function () { $(this).toggleClass("active", isActive(String($(this).data("id")))); });
      const u = new URL(window.location.href);
      if (isAllFunds()) u.searchParams.delete("fund_id"); else u.searchParams.set("fund_id", [...selectedFunds].join(","));
      window.history.replaceState(null, "", u);
      applyFund();
    });
  }

  function applyFund() {
    const ok = (r) => fundMatch(r.dc_expense_budget_type_id);
    render(RAW.budget.filter(ok), RAW.prs.filter(ok));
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
        totContract += amt;
        f.contract += amt; t.contract += amt;
      }
    });

    const fundList = Array.from(funds.values()).sort((a, b) => b.contract - a.contract);
    const typeList = Array.from(types.values()).sort((a, b) => b.contract - a.contract);
    // ยอดที่ใช้ตามแหล่งเงิน x ประเภท: แผน 05 (ทุกแหล่งเงิน) ใช้ยอดจองจริงของแผนที่จองเงินแล้ว ให้ตรงกับการ์ดและตาราง
    state.usedRows = (isSysPlan() && isAllFunds())
      ? planRowsInView().filter((r) => Number(r.status) === 1).map((r) => ({ fund: r.fund_name || "ไม่ระบุแหล่งเงิน", type: nameOfExpense(r.bg_expense), amt: Number(r.amount) || 0 }))
      : usedRows;
    Object.assign(state, { fundList, typeList, plan, planReserved, totBudget, totContract });

    // ยอดการจองเงิน = ผลรวมเงินจองของ PR ทุกรายการ (ตามแผนที่เลือก)
    // แผน 05 (ทุกแหล่งเงิน): ยอดการจองเงิน = ยอดจองจริงของแผนสถานะ "จองเงินแล้ว" (ไม่ใช่วงเงินแผน)
    const recvPlans = (isSysPlan() && isAllFunds()) ? planRowsInView().filter((r) => Number(r.status) === 1) : null;
    const planReceivedAmt = recvPlans ? recvPlans.reduce((a, r) => a + (Number(r.amount) || 0), 0) : null;
    const totReserve = planReceivedAmt !== null ? planReceivedAmt : planReserved[1] + planReserved[2] + planReserved[0];
    // แผน 05: คงเหลือ = วงเงินของแผนที่จองเงินแล้ว − ยอดที่จองจริง (ไม่รวมแผนที่ยังไม่จอง)
    const recvLimit = recvPlans ? recvPlans.reduce((a, r) => a + (Number(r.budget) || 0), 0) : null;
    const afterReserve = (recvPlans ? recvLimit : totBudget) - totReserve;
    // แผน 05: คงเหลือหลังทำสัญญา = วงเงินของแผนที่ PR มี PO แล้ว − ยอดทำสัญญา (ยังไม่มีสัญญา = 0)
    const poCodes = new Set(prs.filter((r) => num(r.has_po) > 0).map((r) => String(r.c_code || "").trim()));
    const poPlanRows = recvPlans
      ? planRowsInView().filter((r) => String(r.pr_code || "").split(",").some((c) => poCodes.has(c.trim())))
      : null;
    const contractLimit = poPlanRows ? poPlanRows.reduce((a, r) => a + (Number(r.budget) || 0), 0) : totBudget;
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
      ? "วงเงินแผนที่ทำสัญญาแล้ว " + fmt(contractLimit) + " − ยอดทำสัญญา"
      : "งบจัดสรร − ยอดทำสัญญา · " + pct(ratio(save, totBudget)) + " ของงบจัดสรร");
    setKpiTips(recvPlans !== null);
    // ถ้านำเข้าไฟล์ Excel แล้ว: กล่อง 1-5 แสดงตามคอลัมน์ L-P ของ Excel แทน (ยอดรวมทั้งสิ้น)
    applyExcelBoxes(totBudget);

    renderPlanBoxes();
    renderPlanTable(totBudget, totContract);
    // ยอดที่ใช้ตามแหล่งเงิน: แผน 05 (ทุกแหล่งเงิน) = ยอดจองจริงของแผนที่จองเงินแล้วในแหล่งนั้น (ตรงกับการ์ด)
    // กรณีอื่น = ยอดจองของ PR ในแหล่งนั้น
    const recvMode = isSysPlan() && isAllFunds();
    const recvByFund = {};
    const limitByFund = {};
    if (recvMode) {
      planRowsInView().filter((r) => Number(r.status) === 1).forEach((r) => {
        const k = r.fund_name || "ไม่ระบุแหล่งเงิน";
        recvByFund[k] = (recvByFund[k] || 0) + (Number(r.amount) || 0);
        limitByFund[k] = (limitByFund[k] || 0) + (Number(r.budget) || 0);
      });
    }
    const conLimitByFund = {};
    if (recvMode && state.poPlanRows) state.poPlanRows.forEach((r) => { const k = r.fund_name || "ไม่ระบุแหล่งเงิน"; conLimitByFund[k] = (conLimitByFund[k] || 0) + (Number(r.budget) || 0); });
    fundList.forEach((f) => { f.conLimit = recvMode ? (conLimitByFund[f.name] || 0) : f.budget; });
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
        ? "ที่มา: แผน 05 ที่สถานะ \"จองเงินแล้ว\"\nสูตร: รวมยอดจองเงินจริงของแผนที่จองเงินแล้ว"
        : "ที่มา: ยอดจองเงินของ PR ที่ผูกกับแผนที่เลือก\nสูตร: รวมยอดจองเงินของ PR ทั้งหมด",
      kpiAfterReserve: isPlanReceived
        ? "ที่มา: แผน 05 ที่สถานะ \"จองเงินแล้ว\"\nสูตร: วงเงินของแผนที่จองแล้ว − ยอดการจองเงิน"
        : "ที่มา: จากยอดงบจัดสรรและยอดการจองเงิน\nสูตร: งบจัดสรร − ยอดการจองเงิน",
      kpiContract: "ที่มา: PR ที่มีใบจองสัญญา (PO) แล้ว\nสูตร: รวมยอดของ PR ที่มี PO",
      kpiSave: isPlanReceived
        ? "ที่มา: แผน 05 ที่ PR มีใบจองสัญญา (PO) แล้ว\nสูตร: วงเงินของแผนที่ทำสัญญาแล้ว − ยอดทำสัญญา"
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
  const itemAmt = (it) => (it.amount == null ? "ยังไม่จองเงิน" : num(it.amount).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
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
        html += "<tr>" + td("", c) + td("↳", c + ";text-align:right") + td(esc(it.name), c) + td("", c) + td("", c) + td(itemFund(it), c) + td("", c) +
          (it.amount == null ? td("ยังไม่จองเงิน", c) : numTd(it.amount)) + td("", c) + td(esc(it.date || "-"), c + ";text-align:center") + td("", c) + td(esc(it.pr), c) + "</tr>";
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
      `<tr ${subAttr(r)}><td style="${SUB_TD}"></td><td style="${SUB_TD};text-align:right">↳</td><td style="${SUB_TD}">${esc(it.name)}</td><td style="${SUB_TD}"></td><td style="${SUB_TD}">${itemFund(it)}</td>` +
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
    if (isCat) { CAT_SEL = name; TYPE_SEL = null; TYPE_STATUS = 0; } else { TYPE_SEL = name; CAT_SEL = null; }
    let ov = document.getElementById("typeModal");
    if (!ov) {
      ov = document.createElement("div");
      ov.id = "typeModal";
      ov.style.cssText = "position:fixed;inset:0;background:rgba(15,25,40,.45);display:none;z-index:9998;align-items:center;justify-content:center;padding:20px";
      ov.innerHTML = '<div id="typeModalBox" style="background:#fff;max-width:1100px;width:100%;max-height:88vh;overflow:auto;border-radius:12px;padding:18px 20px;box-shadow:0 12px 32px rgba(0,0,0,.25);font-family:inherit"></div>';
      ov.addEventListener("click", (e) => {
        if (e.target === ov || (e.target.closest && e.target.closest("#typeModalClose"))) { closeTypeModal(); return; }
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
    renderTypeDetail(document.getElementById("typeModalBox"));
    const c = document.getElementById("typeModalClose");
    if (c) c.onclick = closeTypeModal;
    ov.style.display = "flex";
  }
  function closeTypeModal() {
    REMAIN_SEL = false;
    TYPE_SEL = null;
    CAT_SEL = null;
    const ov = document.getElementById("typeModal");
    if (ov) ov.style.display = "none";
  }

  /* รายการแผนของประเภทค่าใช้จ่ายที่คลิก (กรองตามแหล่งเงินที่เลือกในกราฟโดนัทด้วย) */
  let REMAIN_SEL = false; // true = ป๊อปอัปรายการแผนที่ยังมียอดคงเหลือ (กล่อง 3)
  function renderTypeDetail(box) {
    const recvMode = isSysPlan() && isAllFunds();
    const list = mergeFunds(planRowsInView().filter((r) => REMAIN_SEL
      ? ((!recvMode || Number(r.status) === 1) && (!SEL_FUND || (r.fund_name || "ไม่ระบุแหล่งเงิน") === SEL_FUND) && (Number(r.budget) || 0) - (Number(r.amount) || 0) > 0.005)
      : ((CAT_SEL ? catOf(r) === CAT_SEL : nameOfExpense(r.bg_expense) === TYPE_SEL) &&
      (!SEL_FUND || (r.fund_name || "ไม่ระบุแหล่งเงิน") === SEL_FUND) &&
      (CAT_SEL ? (TYPE_STATUS === 0 || Number(r.status) === TYPE_STATUS) : (!recvMode || Number(r.status) === 1)))));
    if (REMAIN_SEL) list.sort((a, b) => ((Number(b.budget) || 0) - (Number(b.amount) || 0)) - ((Number(a.budget) || 0) - (Number(a.amount) || 0)));
    const fm = (n) => (n == null ? "-" : num(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    // แหล่งเงินอื่นของแผนเดียวกัน (กรณีจองหลายแหล่งเงิน) แสดงเป็นตัวแดงเล็กในวงเล็บ
    // ใช้ข้อมูลทั้งหมด (ไม่กรองตามแหล่งเงินที่เลือกบนหน้า) เพื่อให้เห็นแหล่งเงินที่สองเสมอ
    const otherFunds = (r) => RAW.plans
      .filter((x) => x.plan_code === r.plan_code && (x.fund_name || "") !== (r.fund_name || ""))
      .map((x) => x.fund_name || "ไม่ระบุแหล่งเงิน");
    EXPORT = { title: REMAIN_SEL ? "ยอดคงเหลือหลังขออนุมัติ" : CAT_SEL ? "หมวดเงิน " + CAT_SEL + (TYPE_STATUS && STC[TYPE_STATUS] ? " - " + STC[TYPE_STATUS][2] : "") : "ประเภท " + TYPE_SEL, rows: list };
    // ลำดับนับตามแผน (แผนที่แยกหลายแหล่งเงินจะมีหลายแถวแต่เลขเดียวกัน)
    const planNo = new Map();
    list.forEach((r) => { if (!planNo.has(r.plan_code)) planNo.set(r.plan_code, planNo.size + 1); });
    const body = list.map((r) => {
      const no = planNo.get(r.plan_code);
      const rem = (Number(r.budget) || 0) - (Number(r.amount) || 0);
      const extra = Number(r.fund_split) > 1 ? ` <span style="color:#d32f2f;font-size:11px;white-space:nowrap">(อีกแหล่ง: ${esc([...new Set(otherFunds(r))].join(", "))})</span>` : "";
      const click = CAT_SEL ? ` data-plan="${esc(r.plan_code)}" title="คลิกเพื่อดูสถานะจัดซื้อ"` : "";
      const subs = (r.pr_items || []).map((it) =>
        `<tr${click} ${subAttr(r)}><td style="${SUB_TD}"></td><td style="${SUB_TD};text-align:right">↳</td><td style="${SUB_TD}">${esc(it.name)}</td><td style="${SUB_TD}"></td><td style="${SUB_TD}"></td><td style="${SUB_TD}">${itemFund(it)}</td>` +
        `<td style="${SUB_TD}"></td><td class="n" style="${SUB_TD}">${itemAmt(it)}</td><td style="${SUB_TD}"></td><td style="${SUB_TD}">${esc(it.pr)}</td></tr>`
      ).join("");
      return `<tr${click}><td>${no}</td><td style="white-space:nowrap">${esc(r.plan_code)}</td><td>${esc(r.plan_name)}</td><td>${esc(r.group_name)}</td>${stBadge(r.status)}<td>${esc(r.fund_name || "-")}${extra}</td>` +
        `<td class="n">${fm(r.budget)}</td><td class="n">${fm(r.amount)}</td><td class="n">${fm(rem)}</td><td>${prToggle(r)}</td></tr>` + subs;
    }).join("") || '<tr><td colspan="10" style="text-align:center;color:#6c757d">ไม่มีรายการ</td></tr>';
    const sumBud = list.reduce((a, r) => a + (Number(r.budget) || 0), 0);
    const sumUsed = list.reduce((a, r) => a + (Number(r.amount) || 0), 0);
    const sumRem = sumBud - sumUsed;
    // แท็บสถานะ (เฉพาะป๊อปอัปหมวดเงิน): กดเพื่อดูเฉพาะสถานะนั้น
    const tabDefs = [[0, "ทั้งหมด", "#1a56b0"], [1, "จองเงินแล้ว", "#1e7e34"], [3, ST_NAME[3], "#b26a00"], [2, "ยังไม่ได้รับเรื่อง", "#c62828"]];
    const tabsHtml = `<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">` + tabDefs.map(([v, t, col]) =>
      `<button type="button" data-st="${v}" style="cursor:pointer;border-radius:16px;padding:5px 12px;font-size:12px;border:1.5px solid ${col};background:${TYPE_STATUS === v ? col : "#fff"};color:${TYPE_STATUS === v ? "#fff" : col}">${t}</button>`
    ).join("") + `</div>`;
    const chip = (label, val) => `<div style="flex:1;min-width:150px;background:#f4f7fb;border-radius:8px;padding:8px 12px"><div style="font-size:11px;color:#6c757d">${label}</div><div style="font-size:15px;font-weight:700;color:#1f2d3d">${val}</div></div>`;
    box.innerHTML =
      `<style>#typeModalBox td,#typeModalBox th{padding:7px 8px;border-bottom:1px solid #eef1f6;text-align:left;vertical-align:top}#typeModalBox td.n{text-align:right;white-space:nowrap}#typeModalBox tbody tr:hover{background:#f0f6ff}#typeModalBox tbody tr[data-plan]{cursor:pointer}</style>` +
      `<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px">` +
        `<div><div style="font-size:16px;font-weight:700;color:#1a56b0">${CAT_SEL ? "หมวดเงิน: " : ""}${REMAIN_SEL ? "ยอดคงเหลือหลังขออนุมัติ — แผนที่ยังมีเงินเหลือ" : esc(CAT_SEL || TYPE_SEL)}</div>` +
        `<div style="font-size:12px;color:#6c757d;margin-top:2px">${SEL_FUND ? "แหล่งเงิน: " + esc(SEL_FUND) : "ทุกแหล่งเงิน"}${recvMode ? " · เฉพาะแผนที่จองเงินแล้ว" : ""}</div></div>` +
        `<span><button type="button" data-xls="1" style="cursor:pointer;border:1px solid #1e7e34;background:#fff;color:#1e7e34;border-radius:16px;padding:5px 12px;font-size:12px;margin-right:8px">⬇ Excel</button>` +
        `<button id="typeModalClose" title="ปิด" style="border:none;background:#eef1f6;border-radius:50%;width:30px;height:30px;font-size:14px;cursor:pointer;flex:none">✕</button></span>` +
      `</div>` +
      (CAT_SEL ? tabsHtml : "") +
      `<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">${chip("จำนวนแผน", uniqPlans(list).toLocaleString("en-US") + " แผน")}${chip("วงเงินรวม", fm(sumBud))}${chip("ยอดที่ใช้รวม", fm(sumUsed))}${chip("คงเหลือรวม", fm(sumRem))}</div>` +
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
    const ids = [["kpiBudget", "kpiBudgetSub"], ["kpiReserve", "kpiReserveSub"], ["kpiAfterReserve", "kpiAfterReserveSub"], ["kpiContract", "kpiContractSub"], ["kpiSave", "kpiSaveSub"], ["kpiExtra", "kpiExtraSub"]];
    const boxEls = ids.map(([v]) => $("#" + v).closest(".ps-kpi"));
    const titleEls = boxEls.map((b) => b.find(".ps-kpi-t")[0]);
    if (!BOX_ORIG.t) { BOX_ORIG.t = titleEls.map((e) => e.textContent); BOX_ORIG.cls = boxEls.map((b) => b.attr("class")); BOX_ORIG.valCls = ids.map(([v]) => $("#" + v).attr("class")); }
    const x = excelBoxes();
    const note = document.getElementById("psXlNote");
    const grid = boxEls[0].parent();
    if (!x) {
      titleEls.slice(0, 5).forEach((e, i) => { e.textContent = BOX_ORIG.t[i]; boxEls[i].attr("class", BOX_ORIG.cls[i]); $("#" + ids[i][0]).attr("class", BOX_ORIG.valCls[i]); });
      if (ASSET_PLAN === "06") {
        // แผน 06: กล่อง 6 = ยอดคงเหลือของแผนที่ "อยู่ระหว่างดำเนินการ" (วงเงิน − ยอดที่จองไปแล้ว) เงินที่ยังรอ PR/จองเพิ่ม ไม่อยู่ในกล่อง 3
        const wip = planRowsInView().filter((r) => Number(r.status) === 3);
        const wipRemain = wip.reduce((a, r) => a + Math.max(0, (Number(r.budget) || 0) - (Number(r.amount) || 0)), 0);
        titleEls[5].textContent = "6. ยอดคงเหลือแผนอยู่ระหว่างดำเนินการ";
        boxEls[5].attr("class", "ps-kpi ps-kpi-green").attr("data-tip", "ที่มา: แผน 06 ที่สถานะ \"อยู่ระหว่างดำเนินการ\"\nสูตร: วงเงินของแผน − ยอดที่จองไปแล้ว\n(คลิกเพื่อดูรายการแผน)").css({ display: "", cursor: "pointer" });
        $("#" + ids[5][0]).attr("class", "ps-kpi-v ps-green").text(fmt(wipRemain));
        $("#" + ids[5][1]).text("อยู่ระหว่างดำเนินการ " + uniqPlans(wip).toLocaleString("en-US") + " แผน · วงเงิน − ยอดจอง");
        if (!boxEls[5][0].dataset.wipBound) {
          boxEls[5][0].dataset.wipBound = "1";
          boxEls[5][0].addEventListener("click", () => {
            if (ASSET_PLAN !== "06") return;
            TYPE_SEL = null; SEL_ST = 3; renderPlanDetail();
            document.getElementById("stDetail").scrollIntoView({ behavior: "smooth", block: "nearest" });
          });
        }
        grid.addClass("ps-kpis6");
      } else {
        boxEls[5].hide();
        grid.removeClass("ps-kpis6");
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
    grid.addClass("ps-kpis6");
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
    const box = (list) => {
      const prs = new Set();
      list.forEach((r) => String(r.pr_code || "").split(/,\s*/).map((c) => c.trim()).filter((c) => c && c !== "-").forEach((c) => prs.add(c)));
      const bud = list.reduce((a, r) => a + (Number(r.budget) || 0), 0);
      const fm = (n) => n.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      return uniqPlans(list).toLocaleString("en-US") + " แผน" +
        '<div style="font-size:12px;font-weight:normal;margin-top:4px">วงเงิน ' + fm(bud) + "</div>" +
        '<div style="font-size:11px;font-weight:normal;color:#6c757d">PR ' + prs.size.toLocaleString("en-US") + " รายการ</div>";
    };
    const lists = { 0: rows, 1: rows.filter((r) => r.status === 1), 2: rows.filter((r) => r.status === 2), 3: rows.filter((r) => r.status === 3), 4: rows.filter((r) => r.status === 4) };
    PLAN_LISTS = lists;
    const seqMax = rows.reduce((a, r) => Math.max(a, num(r.seq)), 0);
    $("#stAll").html(box(lists[0]) + (seqMax > 0 ? '<div style="font-size:11px;font-weight:normal;color:#3a57c4;margin-top:2px">ลำดับแผน ' + seqMax.toLocaleString("en-US") + " รายการ คิดเป็น " + uniqPlans(lists[0]).toLocaleString("en-US") + " แผน</div>" : ""));
    $("#stRecv").html(box(lists[1]));
    $("#stNone").html(box(lists[2]));
    $("#stWait").html(box(lists[3]));
    $("#stCancel").html(box(lists[4]));
    renderPlanDetail();
  }

  /* ---------- tables ---------- */
  function renderPlanTable(totBudget, totContract) {
    const p = state.plan;
    const rows = [["ตามแผน", p[1]], ["นอกแผน", p[2]]];
    if (p[0].ids.size) rows.push(["ไม่ระบุแผน", p[0]]);
    // งบตามแผน = ผลรวมวงเงินของแผนในหน้านี้ (ตามตัวกรองแหล่งเงิน) / งบนอกแผน = งบจัดสรรรวม − งบตามแผน
    const planBudget = planRowsInView().reduce((a, r) => a + (Number(r.budget) || 0), 0);
    const budgetOf = { "ตามแผน": planBudget, "นอกแผน": Math.max(0, totBudget - planBudget), "ไม่ระบุแผน": 0 };
    // ส่วนต่างประหยัดได้ = งบประมาณ − ยอดที่ใช้ / แผน 05 (ทุกแหล่งเงิน) = วงเงินของแผนที่จองเงินแล้ว − ยอดที่ใช้
    // ให้ตรงกับการ์ด "ยอดการจองเงิน": แผน 05 (ทุกแหล่งเงิน) ใช้ยอดจองจริงของแผนที่จองเงินแล้ว
    const recvUsed = (isSysPlan() && isAllFunds())
      ? planRowsInView().filter((r) => Number(r.status) === 1).reduce((a, r) => a + (Number(r.amount) || 0), 0)
      : null;
    const recvLimit = recvUsed !== null
      ? planRowsInView().filter((r) => Number(r.status) === 1).reduce((a, r) => a + (Number(r.budget) || 0), 0)
      : null;
    // ส่วนต่างประหยัดได้ = คงเหลือหลังทำสัญญา = วงเงินของแผนที่ทำสัญญาแล้ว − ยอดทำสัญญา (ให้ตรงกับกล่อง 5) ยังไม่มีสัญญา = 0
    const limitOf = state.poPlanRows ? { "ตามแผน": state.contractLimit, "นอกแผน": 0, "ไม่ระบุแผน": 0 } : budgetOf;
    const usedOf = recvUsed !== null
      ? { "ตามแผน": recvUsed, "นอกแผน": 0, "ไม่ระบุแผน": 0 }
      : { "ตามแผน": state.planReserved[1], "นอกแผน": state.planReserved[2], "ไม่ระบุแผน": state.planReserved[0] };
    let h = "<tr><th>แผนงานการจัดซื้อ</th><th>งบประมาณจัดสรร (บาท)</th><th>ยอดที่ใช้ (จองแล้ว, บาท)</th><th>ยอดทำสัญญา (บาท)</th><th>ส่วนต่างประหยัดได้ (บาท)</th><th>อัตราประหยัด (%)</th></tr>";
    rows.forEach(([n, v]) => {
      const bud = budgetOf[n] || 0;
      const used = usedOf[n] || 0;
      const sv = (limitOf[n] || 0) - (v.amt || 0);
      const rate = bud > 0 ? pct(ratio(sv, bud)) : "-";
      h += `<tr><td>${n} <small class="text-muted">(${v.ids.size} รายการ · มี PO ${v.po})</small></td><td class="n">${bud > 0 ? fmt(bud) : "-"}</td><td class="n">${fmt(used)}</td><td class="n">${fmt(v.amt)}</td><td class="n">${bud > 0 ? fmt(sv) : "-"}</td><td class="n">${rate}</td></tr>`;
    });
    const totUsed = usedOf["ตามแผน"] + usedOf["นอกแผน"] + usedOf["ไม่ระบุแผน"];
    const save = state.contractLimit - totContract;
    h += `<tr class="tot"><td>รวมทั้งสิ้น</td><td class="n">${fmt(totBudget)}</td><td class="n">${fmt(totUsed)}</td><td class="n">${fmt(totContract)}</td><td class="n">${fmt(save)}</td><td class="n">${pct(ratio(save, totBudget))}</td></tr>`;
    $("#tblPlan").html(h);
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
    const recvMode = isSysPlan() && isAllFunds();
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
      c.used += recvMode ? (Number(r.status) === 1 ? Number(r.amount) || 0 : 0) : (Number(r.amount) || 0);
    });
    const catList = Object.values(cats).sort((a, b) => b.budget - a.budget);
    const stText = (c) => [1, 3, 2, 4].filter((s) => c.st[s].size > 0)
      .map((s) => `${STN[s]} <b>${c.st[s].size}</b>`).join(" · ");
    let h = "<tr><th>หมวดเงิน</th><th>จำนวนแผน</th><th>สถานะ (จำนวนแผน)</th><th>งบประมาณจัดสรร (บาท)</th><th>ยอดที่ใช้ (บาท)</th><th>ส่วนต่างประหยัดได้ (บาท)</th><th>อัตราประหยัด (%)</th></tr>";
    let tb = 0, tl = 0, tu = 0, tp = 0;
    catList.forEach((c) => {
      const sv = c.limit - c.used;
      tb += c.budget; tl += c.limit; tu += c.used; tp += c.plans.size;
      h += `<tr data-cat="${esc(c.name)}" style="cursor:pointer" title="คลิกเพื่อดูรายการในหมวดนี้"><td>${esc(c.name)} <span style="color:#1a56b0;font-size:11px">▸ ดูรายการ</span></td><td class="c">${c.plans.size}</td><td style="font-size:12px;line-height:1.7">${stText(c)}</td><td class="n">${fmt(c.budget)}</td><td class="n">${fmt(c.used)}</td><td class="n">${fmt(sv)}</td><td class="n">${c.budget > 0 ? pct(ratio(sv, c.budget)) : "-"}</td></tr>`;
    });
    h += `<tr class="tot"><td>รวมทั้งสิ้น (${catList.length} หมวด)</td><td class="c">${tp}</td><td></td><td class="n">${fmt(tb)}</td><td class="n">${fmt(tu)}</td><td class="n">${fmt(tl - tu)}</td><td class="n">${pct(ratio(tl - tu, tb))}</td></tr>`;
    $("#tblType").html(h);
    $("#tblType").off("click").on("click", "tr[data-cat]", function () { openTypeModal(String($(this).attr("data-cat")), true); });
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
    fundChart.on("click", (p) => {
      SEL_FUND = SEL_FUND === p.name ? null : p.name;
      renderCharts();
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
