<?php
include("../../conf/config.php");
if (empty($_SESSION['user_id'])) {
    echo '<script>window.top.location.href="../../access/signin.php";</script>';
    exit;
}
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Dashboard ติดตามงานจัดซื้อจัดจ้าง</title>
    <link rel="stylesheet" href="../css/ProcurementProgressDashboard.css?v=20261208-workline">
    <link rel="stylesheet" href="../css/ProcurementDetailTools.css?v=20261208-workline">
    <link rel="stylesheet" href="../css/ProcurementFinancialReports.css?v=20261204-1">
    <link rel="stylesheet" href="../css/ProcurementYearlyDrilldown.css?v=20261208-workline">
    <script src="../lib/xlsx.full.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/d3@7/dist/d3.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/d3-sankey@0.12.3/dist/d3-sankey.min.js"></script>
</head>
<body>
<main class="dashboard-shell">
    <header class="dashboard-header">
        <div class="dashboard-brand"><h1><span class="title-icon">▧</span> Dashboard ติดตามงานจัดซื้อจัดจ้าง</h1><p>นับ PR ภายในปี ไม่ซ้ำ · ตัดรายการยกมาจากปีก่อน โครงการต่อเนื่องหลัก และรายการไม่มี TOR</p></div>
        <div id="reportContext" class="report-context" aria-live="polite"><strong>รายงานปีงบประมาณ</strong><span>กำลังโหลดข้อมูล...</span></div>
        <div class="header-actions">
            <label>ปีงบประมาณเริ่มต้น <select id="yearFromFilter"></select></label>
            <label>ถึงปีงบประมาณ <select id="yearToFilter"></select></label>
            <label>แหล่งเงิน <select id="fundFilter"><option value="">รวมทั้งหมด</option></select></label>
            <button id="refreshButton" class="primary-button">↻ ดึงข้อมูลใหม่</button>
        </div>
    </header>
    <nav class="dashboard-tabs" aria-label="เมนูรายงาน">
        <button type="button" class="active" data-tab="overview" aria-current="page"><span class="dashboard-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg></span><span class="dashboard-tab-copy"><strong>ภาพรวมจัดซื้อ</strong><small>PR และเส้นทางดำเนินงาน</small></span></button>
        <button type="button" data-tab="contract"><span class="dashboard-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 3H5v18h14V8zM14 3v5h5M8 12h8M8 16h5"/></svg></span><span class="dashboard-tab-copy"><strong>สัญญาและเบิกจ่าย</strong><small>สัญญา · งวด · ตรวจรับ</small></span></button>
        <button type="button" data-tab="monthly"><span class="dashboard-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 3v17h17M8 16v-4M13 16V8M18 16V5"/></svg></span><span class="dashboard-tab-copy"><strong>รายเดือน / รายปี</strong><small>เปรียบเทียบยอดจัดซื้อจัดจ้าง</small></span></button>
        <button type="button" data-tab="kpi"><span class="dashboard-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><path d="m9 12 2 2 5-5"/></svg></span><span class="dashboard-tab-copy"><strong>รายงาน KPI</strong><small>ประเมินผลทุกประเภทงาน</small></span></button>
        <button type="button" data-tab="calendar"><span class="dashboard-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 11h18M8 15h2M14 15h2M8 18h2"/></svg></span><span class="dashboard-tab-copy"><strong>ปฏิทิน KPI</strong><small>เฝ้าระวังงานและกำหนดเวลา</small></span></button>
        <button type="button" data-tab="personal"><span class="dashboard-tab-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2M9 17l3 3 3-3"/></svg></span><span class="dashboard-tab-copy"><strong>รายงานส่วนบุคคล</strong><small>ภาระงานและผลการดำเนินงาน</small></span></button>
    </nav>
    <section id="overviewSection">
        <div class="report-scope-bar"><div><strong>ตัวกรองภาพรวมจัดซื้อ</strong><small>กรองข้อมูลที่โหลดแล้ว โดยคงปีงบประมาณและแหล่งเงินเดิม</small></div><label>สายงาน<select id="overviewWorklineFilter"><option value="">รวมทุกสายงาน</option></select></label></div>
        <div class="metric-grid">
            <article class="metric-card"><div><span>PR ทั้งหมด — การมอบหมายเจ้าหน้าที่</span><strong id="totalJobs">0</strong><small>PR ที่อยู่ระหว่างการมอบหมายเจ้าหน้าที่: <b id="unassignedJobs">0</b> รายการ</small><small>PR ที่มอบหมายเจ้าหน้าที่แล้ว: <b id="assignedJobs">0</b> รายการ</small></div><i class="blue">▧</i></article>
            <article class="metric-card"><div><span>PR ตามแผน</span><strong id="plannedJobs">0</strong><small class="purple-text">รายการที่ระบุสถานะตามแผน</small></div><i class="purple">◎</i></article>
            <article class="metric-card"><div><span>PR กันเหลื่อมปี</span><strong id="overlapJobs">0</strong><small id="overlapPercent" class="green-text">0% ของ PR ทั้งหมด</small></div><i class="green">◴</i></article>
        </div>
        <article class="panel pr-flow-panel" aria-labelledby="prFlowTitle">
            <div class="panel-heading"><div><h2 id="prFlowTitle">เส้นทาง PR จากแผนสู่การดำเนินงาน</h2><p class="muted">คลิกจำนวนเพื่อดู PR และเลขใบกัน · เลือกขั้นตอนถัดไปเพื่อเจาะตามเส้นทาง</p></div><div class="report-scope-controls"><label>สายงาน<select id="prFlowWorklineFilter"><option value="">รวมทุกสายงาน</option></select></label><label>วิธีการดำเนินงาน<select id="prFlowMethodFilter"><option value="">รวมทุกวิธีดำเนินงาน</option></select></label><button id="resetPrFlow" type="button" class="swap-button" disabled>↺ แสดงทุกเส้นทาง</button></div></div>
            <p id="prFlowPath" class="pr-flow-path" aria-live="polite">PR ทั้งหมด</p>
            <div id="prFlowBoard" class="pr-flow-board" aria-label="ผังเส้นทาง PR"></div>
            <p class="pr-flow-note">แต่ละ PR อยู่หนึ่งกลุ่ม: หากเป็นกันเหลื่อมปีจัดในกลุ่มกันเหลื่อมปีก่อนตามแผน/นอกแผน · ผลรวมแต่ละขั้นเท่ากับจำนวน PR ของเส้นทางที่เลือก · ประเภทงานใต้สถานะคลิกดูรายละเอียดได้</p>
        </article>
        <article class="panel chart-panel" hidden aria-hidden="true">
            <div class="panel-heading"><h2>♧ ภาระงานแยกตามเจ้าหน้าที่</h2><div class="workload-controls"><div class="segmented" id="groupButtons"><button class="active" data-group="procurement_type">แยกตามประเภท</button><button data-group="method_name">แยกตามวิธีจัดหา</button><button data-group="fund_source">แยกตามแหล่งเงิน</button></div><select id="workloadMethodFilter" aria-label="กรองวิธีจัดหา"><option value="">รวมทุกวิธีจัดหา</option><option value="ebidding">E-Bidding</option><option value="selection">คัดเลือก</option><option value="specific_over">เฉพาะเจาะจง (&gt; 5 แสน)</option><option value="specific_under">เฉพาะเจาะจง (≤ 5 แสน)</option></select></div></div>
            <div class="chart-holder"><canvas id="workloadChart"></canvas></div>
        </article>
        <article class="panel chart-panel dimension-panel">
            <section class="dimension-table-block"><div class="dimension-table-heading"><div><h3>ตารางสรุปจำนวนงาน: สถานะ × ประเภทงาน</h3><p>แถวเรียงตามลำดับสถานะมาตรฐาน คลิกชื่อสถานะเพื่อดูคำอธิบาย</p></div><div class="dimension-table-controls"><label><span>คอลัมน์แนวนอน</span><select id="dimensionTableColumns"><option value="procurement_type">ประเภทงาน</option><option value="method_name">วิธีจัดหา</option><option value="fund_source">แหล่งเงิน</option><option value="owner_name">เจ้าหน้าที่</option></select></label><div class="metric-toggle" id="dimensionTableMetric"><button class="active" data-metric="count" type="button">จำนวนงาน</button><button data-metric="amount" type="button">วงเงิน (ลบ.)</button><button data-metric="both" type="button">จำนวน + วงเงิน</button></div></div></div><div id="dimensionSummaryTable" class="table-scroll dimension-summary-table"></div></section>
            <div class="panel-heading dimension-heading"><div><h2>ปริมาณงานตามสถานะ แยกสีตามประเภทงาน</h2><p class="muted">กราฟมิติเพิ่มเติม เลือกแกน กลุ่มสี หรือสลับมิติได้โดยไม่กระทบตัวกรองเดิม</p></div><div class="dimension-controls"><label><span>แกน (แกน X)</span><select id="workloadAxis"><option value="status">สถานะ</option><option value="owner_name">เจ้าหน้าที่</option><option value="procurement_type">ประเภทงาน</option><option value="method_name">วิธีจัดหา</option><option value="fund_source">แหล่งเงิน</option></select></label><button id="swapDimensions" class="swap-button" type="button">⇆ สลับ</button><label><span>สีของกราฟ</span><select id="workloadColor"><option value="procurement_type">ประเภทงาน</option><option value="status">สถานะ</option><option value="owner_name">เจ้าหน้าที่</option><option value="method_name">วิธีจัดหา</option><option value="fund_source">แหล่งเงิน</option></select></label><div class="metric-toggle" id="workloadMetric"><button class="active" data-metric="count" type="button">จำนวนงาน</button><button data-metric="amount" type="button">วงเงิน (ลบ.)</button></div></div></div>
            <div class="chart-holder dimension-chart-holder"><canvas id="dimensionChart"></canvas></div>
        </article>
        <article class="panel sankey-panel">
            <div class="panel-heading sankey-heading"><div><h2><i></i> Sankey Flow: เส้นทางปริมาณงาน (ประเภทงาน ➔ วิธีจัดหา ➔ สถานะ)</h2><p class="muted">ความหนาของเส้นแสดงสัดส่วนงาน วางเมาส์บนเส้นหรือกล่องเพื่อดูรายละเอียด</p></div><div class="sankey-controls"><label for="sankeyMethodFilter">วิธีจัดหา <select id="sankeyMethodFilter"><option value="">รวมทุกวิธีจัดหา</option><option value="ebidding">E-Bidding</option><option value="selection">คัดเลือก</option><option value="specific_over">เฉพาะเจาะจง (&gt; 5 แสน)</option><option value="specific_under">เฉพาะเจาะจง (≤ 5 แสน)</option><option value="other">วิธีอื่น ๆ</option></select></label><div class="metric-toggle" id="sankeyMetric"><button class="active" data-metric="count" type="button">ตามจำนวนงาน (รายการ)</button><button data-metric="amount" type="button">ตามวงเงิน (บาท)</button></div></div></div>
            <div class="sankey-stage-labels"><b>1. ประเภทงาน</b><b>2. วิธีจัดหา</b><b>3. สถานะ</b></div>
            <div id="sankeyChart" class="sankey-chart" aria-label="กราฟเส้นทางปริมาณงาน"></div>
        </article>
    </section>
    <section id="issueSection" class="issue-grid overview-extra">
        <article class="issue-card normal"><div><b>◴ ปกติ</b><small>ดำเนินการตามแผน</small></div><strong id="issue0">0</strong></article>
        <article class="issue-card warning"><div><b>◎ มีปัญหาเล็กน้อย /<br>ดำเนินการต่อได้</b></div><strong id="issue1">0</strong></article>
        <article class="issue-card danger"><div><b>✕ มีปัญหา / ไม่สามารถ<br>ดำเนินการต่อได้</b></div><strong id="issue2">0</strong></article>
    </section>

    <section class="status-grid overview-extra">
        <article class="panel"><div class="panel-heading"><h2>สัดส่วนสถานะงาน</h2><select id="statusOwnerFilter"><option value="">รวมทุกเจ้าหน้าที่</option></select></div><div class="donut-holder"><canvas id="statusChart"></canvas></div><p class="chart-note">สถานะคำนวณจากขั้นตอนล่าสุดของแต่ละ PR</p></article>
        <article class="panel status-table-panel">
            <div class="panel-heading"><div><h2>ตารางสรุปสถานะและใบกันเหลื่อม</h2><p class="muted">นับ PR ไม่ซ้ำ · คลิกจำนวนเพื่อดูใบกัน การจอง สัญญา และตรวจรับ</p></div></div>
            <div class="table-scroll"><table><thead><tr><th>สถานะ</th><th class="overlap-head no-debt">ยังไม่ก่อหนี้<br><small>PR / ใบกันยังไม่ผูกสัญญา</small></th><th class="overlap-head debt">ก่อหนี้แล้ว<br><small>สัญญา / po_id</small></th><th class="overlap-head reserved">จองใช้ใบกัน<br><small>NMU_EIS</small></th><th class="overlap-head saved">บันทึกใช้ใบกันแล้ว<br><small>Supplies</small></th><th id="overlapReviewHeader"></th><th id="overlapOutsideHeader"></th><th>รวม</th></tr></thead><tbody id="statusRows"></tbody></table></div>
            <p class="overlap-method-note">นับ PR ครั้งเดียวตามลำดับ: ต้องตรวจสอบ → บันทึกใช้แล้ว → จองใช้ → ยังไม่ก่อหนี้ / ก่อหนี้แล้ว · ใบกันใช้ po_id ในทะเบียนแยกการก่อหนี้ หากยังไม่มีทะเบียนใช้การมีสัญญาของ PR · กรณีหลายใบกันมี po_id อย่างน้อยหนึ่งใบจัดเป็นก่อหนี้แล้ว · การพบทะเบียนเพียงอย่างเดียวยังไม่ถือว่าบันทึกใช้ · สถานะสัญญาของ PR แสดงแยกในรายละเอียด</p>
        </article>
    </section>
    <section class="panel status-guide overview-extra">
        <div class="panel-heading"><div><h2>คำอธิบายเกณฑ์สถานะงาน</h2><p class="muted">ระบบแสดงสถานะจากขั้นตอนล่าสุดที่พบของแต่ละ PR</p></div></div>
        <div class="status-guide-grid">
            <article><b>รอดำเนินการ</b><span>เริ่มจากเมนูจัดทำ PR แต่ยังไม่เข้าสู่ขั้นตอนดำเนินการจัดซื้อ และยังไม่มีสัญญาหรืองวดงาน</span></article>
            <article><b>อยู่ระหว่างดำเนินการ</b><span>ตั้งแต่เมนูดำเนินการจัดซื้อ/จัดจ้าง จนถึงก่อนบันทึกสัญญาหรือใบสั่งซื้อ</span></article>
            <article><b>บริหารสัญญา</b><span>มีสัญญาหรือใบสั่งซื้อแล้ว รวมทั้งที่ยังไม่จัดทำงวดและจัดทำงวดแล้ว ก่อนเข้าสู่ขั้นรับของหรือตรวจรับ</span></article>
            <article><b>รับของ</b><span>เริ่มจากเมนูรับของ เมื่อมีวันที่รับของหรือเลขที่รับของของงวด</span></article>
            <article><b>ตรวจรับ</b><span>เริ่มจากเมนูตรวจรับ เมื่อมีเลขที่ตรวจรับ (check_id) และวันที่หรือเลขที่ตรวจรับ</span></article>
            <article><b>ขอเบิกจ่าย</b><span>เอกสารเบิกจ่ายที่ใช้งานมีสถานะตั้งแต่ 2 ขึ้นไป (ส่งตรวจรับ) และยังไม่ครบเงื่อนไขเบิกจ่ายสมบูรณ์</span></article>
            <article><b>เบิกจ่ายสมบูรณ์</b><span>เมื่อทุกงวดมีรายการเบิกจ่ายและสถานะเบิกจ่ายจริงตั้งแต่ระดับ 11 ขึ้นไป</span></article>
        </div>
        <p class="status-guide-note">หมายเหตุ: หากมีการบันทึกเหตุการณ์ติดตามงาน ระบบจะแสดงชื่อเหตุการณ์ล่าสุดเป็นสถานะของ PR นั้น</p>
    </section>
    <section class="panel overview-extra cross-panel">
        <div class="panel-heading"><h2>⌁ สัดส่วนสถานะงาน (แยกตามเจ้าหน้าที่)</h2><div class="status-filter-group"><select id="ownerTypeFilter" aria-label="กรองประเภทงาน"><option value="">รวมทุกประเภท</option><option value="durable">ครุภัณฑ์</option><option value="material">วัสดุ</option><option value="service">จ้าง</option></select><select id="ownerMatrixFilter"><option value="">รวมทุกเจ้าหน้าที่</option></select></div></div>
        <div class="cross-chart"><canvas id="ownerStatusChart"></canvas></div><p class="chart-note">คลิกที่กราฟเพื่อกรองรายละเอียดในตาราง</p>
        <div id="ownerStatusMatrix" class="table-scroll cross-table"></div>
    </section>
    <section class="panel overview-extra cross-panel">
        <div class="panel-heading"><h2>⌁ สัดส่วนสถานะงาน (แยกตามหน่วยงาน)</h2><select id="departmentMatrixFilter"><option value="">รวมทุกหน่วยงาน</option></select></div>
        <div class="cross-chart"><canvas id="departmentStatusChart"></canvas></div><p class="chart-note">คลิกที่กราฟเพื่อกรองรายละเอียดในตาราง</p>
        <div id="departmentStatusMatrix" class="table-scroll cross-table"></div>
    </section>
    <section class="panel overview-extra relation-panel">
        <div class="panel-heading"><h2>♧ ความสัมพันธ์สถานะกับเจ้าหน้าที่</h2></div>
        <div id="relationOwnerButtons" class="relation-buttons"></div><p class="chart-note">เลือกเจ้าหน้าที่เพื่อแสดงเส้นเปรียบเทียบ หรือเลือกรวมทั้งหมด</p>
        <div class="relation-chart"><canvas id="ownerRelationChart"></canvas></div>
        <div id="ownerRelationMatrix" class="table-scroll cross-table"></div>
    </section>
    <section id="detailSection" class="panel overview-extra">
        <div class="panel-heading detail-heading"><div><h2>ตารางสรุปภาพรวมทั้งหมด</h2><p class="muted">แสดงสถานะล่าสุดและกระบวนการเบิกจ่ายของแต่ละ PR</p></div><div class="detail-actions"><button id="exportDetailsButton" class="primary-button" type="button">Export Excel ทั้งหมด</button><input id="keywordFilter" placeholder="ค้นหาเลข PR / โครงการ / เจ้าหน้าที่"></div></div>
        <div class="table-scroll detail-table"><table><thead><tr><th>เลข PR</th><th>โครงการ/รายการ</th><th>เจ้าหน้าที่</th><th>แหล่งเงิน</th><th>ประเภท</th><th>ตามแผน/นอกแผน</th><th>กันเหลื่อมปี</th><th>สถานะล่าสุด PR</th><th>สถานะใบกันเหลื่อม</th><th>ระดับปัญหา</th><th>งวด</th><th>รับของ</th><th>ตรวจรับ</th><th>เบิกสมบูรณ์</th><th>เลขใบกันเหลื่อมปี</th><th>เลขสัญญา / ใบสั่ง</th><th>เลขงวด / รหัสงวด</th><th>เลขรับของ</th><th>เลขตรวจรับ / AP</th><th>สายงาน</th><th>วิธีการดำเนินงาน</th></tr></thead><tbody id="detailRows"></tbody></table></div>
        <div id="detailSummary" class="detail-summary" aria-live="polite"></div>
    </section>
    <section id="monthlyTab" class="tab-pane">
        <div class="tab-title"><div><h2>สรุปข้อมูลรายปี — ภาพรวมการจัดซื้อจัดจ้างรายเดือน/ปี</h2><p>ใช้ PR ชุดเดียวกับภาพรวม · ปีงบประมาณต้องตรงกับปีจากเลข PR · ตัดโครงการต่อเนื่องหลัก รายการยกมาจากปีก่อน และรายการไม่มี TOR · PR ย่อยที่เริ่มภายในปีนับหนึ่งครั้ง</p><small id="yearlyWorklineContext"></small></div><div class="report-scope-controls"><label>สายงาน<select id="yearlyWorklineFilter"><option value="">รวมทุกสายงาน</option></select><small>เลือกแล้วกดดึงข้อมูลรายปีใหม่</small></label><button id="refreshYearlySummary" class="primary-button" type="button">ดึงข้อมูลรายปีใหม่</button></div></div>
        <article class="panel"><div class="panel-heading"><h2>เปรียบเทียบช่วงเดือนที่เลือกกับปีก่อน</h2><div class="header-actions"><label>ปีงบประมาณ<select id="compareFiscalYear"></select></label><div class="month-filter-control"><span>เดือน</span><details class="month-multiselect"><summary id="selectedMonthsLabel">เลือกเดือน</summary><div class="month-select-popup"><div class="month-select-actions"><button type="button" id="selectAllFiscalMonths">Select all</button><button type="button" id="deselectAllFiscalMonths">Deselect all</button></div><div id="compareFiscalMonth" role="group" aria-label="เลือกเดือน"></div></div></details></div></div></div><div id="yearlyComparison" aria-live="polite"></div><p class="muted">ค่าเริ่มต้นเลือกตั้งแต่ตุลาคมถึงเดือนปัจจุบัน · เปรียบเทียบเดือนชุดเดียวกันกับปีก่อน</p></article>
        <article class="panel" id="yearlyStatusSummaryPanel"><div class="yearly-table-heading"><h2>สรุปจำนวน PR แยกตามสถานะ</h2><div id="yearlyStatusFilters" class="yearly-status-filters" role="group" aria-label="สถานะการจ่ายงาน"><label><input type="checkbox" value="unassigned" checked> ยังไม่จ่ายงาน (ปกติ)</label><label><input type="checkbox" value="assigned" checked> จ่ายงานแล้ว (ปกติ)</label><label><input type="checkbox" value="continuing" checked> โครงการต่อเนื่อง</label><label><input type="checkbox" value="other" checked> อื่น ๆ</label></div></div><p class="muted">สรุปตามปีและเดือนที่เลือก · เลือกทุกเดือนจะรวมรายการไม่ระบุเดือนด้วย · คลิกจำนวนเพื่อดูรายละเอียด PR</p><div id="yearlyStatusTotals" aria-live="polite"></div></article>
        <article class="panel" id="yearlyTablePanel"><div class="panel-heading"><h2>ตารางข้อมูลรายปี (จำนวน PR)</h2></div><p class="muted">เปรียบเทียบจำนวนรายเดือนของแต่ละปีงบประมาณ · คลิกจำนวนเพื่อดูรายละเอียด PR</p><div id="yearlySummaryTable" class="table-scroll dimension-summary-table" aria-live="polite"></div></article>
        <article class="panel"><div class="panel-heading"><h2 id="yearlyChartTitle">วงเงิน PR รายเดือน แยกตามแหล่งเงิน</h2><label>มุมมอง <select id="yearlyChartMetric"><option value="amount">วงเงินตามแหล่งเงิน (ปีที่เลือกด้านบน)</option><option value="count" selected>จำนวน PR เปรียบเทียบทุกปี</option></select></label></div><p class="muted">วงเงินจาก PR ไม่ใช่ยอดเบิกจ่าย · ตัวเลขบนกราฟหน่วยล้านบาท · ตารางด้านล่างแสดงจำนวนเงินเต็มหน่วยบาท</p><div class="chart-holder"><canvas id="yearlySummaryChart"></canvas></div><div id="yearlyFundingTable" class="table-scroll dimension-summary-table"></div></article>
    </section>
    <section id="contractTab" class="tab-pane">
        <div class="tab-title"><div><h2>ภาพรวมการบริหารสัญญาและการเบิกจ่าย</h2><p>สรุปสัญญา งวดงาน การรับของ ตรวจรับ และการเบิกจ่ายตามตัวกรองรายงาน</p></div></div>
        <div class="ratio-grid">
            <article class="panel ratio-card"><div><b>▧ สัดส่วนการบริหารสัญญา (ภาพรวม)</b><strong id="contractPercent">0%</strong></div><div class="progress purple-bar"><span id="contractBar"></span></div><footer><span>บริหารสัญญา: <b id="contractJobs">0</b> รายการ</span><span>งานทั้งหมด: <b id="ratioTotal">0</b> รายการ</span></footer></article>
            <article class="panel ratio-card"><div><b>◴ ความคืบหน้าการเบิกจ่าย (ภาพรวม)</b><strong class="green-text" id="paymentPercent">0%</strong></div><div class="progress green-bar"><span id="paymentBar"></span></div><footer><span>เบิกจ่ายสมบูรณ์: <b id="paidJobs">0</b> รายการ</span><span>รวมที่ต้องจัดการ: <b id="managedJobs">0</b> รายการ</span></footer></article>
        </div>
    <section id="pipelineSection" class="panel">
        <div class="panel-heading"><h2>ความคืบหน้าจาก งวด → รับของ → ตรวจรับ → เบิกจ่ายสมบูรณ์</h2><span class="muted">เฉพาะงวดใช้งาน · สัญญาเดียวกัน เลขงวดเดียวกันนับหนึ่งงวด · งวดแยกเงิน/งานต้องครบทุกส่วนจึงถือว่าเสร็จ</span></div><div class="pipeline-grid" id="pipelineGrid"></div>
    </section>
        <article class="panel"><div class="panel-heading"><div><h2>ชุดที่ 2 สัญญาและงวดงาน แยกตามแหล่งเงิน</h2><p class="muted">เฉพาะสัญญาที่จัดทำงวด · คลิกจำนวนเพื่อดูรายละเอียดสัญญา</p></div><label>แสดงตาม <select id="contractFundMode"><option value="contract">สัญญา / วงเงินสัญญา</option><option value="installment">งวด / วงเงินงวด</option></select></label></div><div id="contractFundTable" class="table-scroll"></div></article>
        <article class="panel"><div class="panel-heading"><div><h2>ชุดที่ 3 สัญญารายเดือน แยกตามประเภท</h2><p class="muted">ใช้เดือนจากวันที่สัญญา · คลิกแท่งกราฟหรือจำนวนในตารางเพื่อดูรายละเอียด</p></div><label>แสดง <select id="contractMonthMetric"><option value="count">จำนวนสัญญา</option><option value="amount">วงเงินสัญญา (บาท)</option></select></label></div><div class="chart-holder"><canvas id="contractMonthChart"></canvas></div><div id="contractMonthTable" class="table-scroll"></div></article>
        <section id="executiveFinancialReports" aria-label="รายงานสรุปการเงินและกำหนดงวดสัญญา"></section>
    </section>
    <section id="kpiTab" class="tab-pane">
        <article class="panel kpi-chart-panel"><div class="panel-heading"><h2>◎ สัดส่วนสถานะ KPI (แบ่งตามประเภท 60, 75, 100 วัน)</h2></div><div class="kpi-donut-grid">
            <div><h3>ทั่วไป (ไม่เกิน 5 แสน)</h3><p>เป้าหมาย 60 วัน</p><div class="kpi-canvas"><canvas id="kpiChart60"></canvas></div></div>
            <div><h3>วิธีเฉพาะเจาะจง (เกิน 5 แสน)</h3><p>เป้าหมาย 75 วัน</p><div class="kpi-canvas"><canvas id="kpiChart75"></canvas></div></div>
            <div><h3>วิธี E-Bidding</h3><p>เป้าหมาย 100 วัน</p><div class="kpi-canvas"><canvas id="kpiChart100"></canvas></div></div>
        </div><div class="kpi-legend"><span class="kpi-pass">● ☑ ผ่าน KPI</span><span class="kpi-fail">● ✕ ไม่ผ่าน KPI</span><span class="kpi-progress">● ⌛ กำลังดำเนินการ</span><span class="kpi-none">● ยังไม่เริ่มคำนวณ</span></div></article>
        <article class="panel"><div class="panel-heading"><h2>◎ สรุปสถานะ KPI แยกตามเจ้าหน้าที่</h2></div><div class="table-scroll detail-table"><table class="kpi-owner-table"><thead><tr><th>เจ้าหน้าที่</th><th>เข้าเกณฑ์ประเมิน KPI</th><th>☑ ผ่าน KPI</th><th>✕ ไม่ผ่าน KPI</th><th>⌛ กำลังดำเนินการ</th><th>ยังไม่เริ่มคำนวณ</th></tr></thead><tbody id="kpiRows"></tbody></table></div></article>
    </section>
    <section id="calendarTab" class="tab-pane">
        <div class="tab-title"><div><h2>▧ ปฏิทินเฝ้าระวัง KPI (Warning Calendar)</h2><p>แสดงงานที่ใช้เวลาเกิน 50%, 75% หรือเกินกำหนด โดยไม่นับรายการที่เบิกจ่ายสมบูรณ์แล้ว</p></div><select id="warningFilter"><option value="">แสดงรายการทั้งหมด</option><option value="1">ระดับ 1 (&gt;50%)</option><option value="2">ระดับ 2 (&gt;75%)</option><option value="3">เกิน KPI (&gt;100%)</option></select></div>
        <div class="warning-legend"><span class="warning-dot level-one"></span> ระดับ 1 (&gt;50%) <span class="warning-dot level-two"></span> ระดับ 2 (&gt;75%) <span class="warning-dot overdue"></span> เกิน KPI (&gt;100%)</div>
        <div id="warningCards" class="warning-grid"></div>
    </section>
    <section id="personalTab" class="tab-pane">
        <section class="personal-hero">
            <div class="personal-identity"><span class="personal-avatar">♧</span><div><h2 id="personalOwnerName">กรุณาเลือกเจ้าหน้าที่</h2><p>เจ้าหน้าที่พัสดุ</p></div></div>
            <select id="personalOwnerFilter"><option value="">เลือกเจ้าหน้าที่</option></select>
        </section>
        <div id="personalSummary" class="personal-summary"></div>
        <div class="ratio-grid personal-ratios">
            <article class="panel ratio-card"><div><b>▣ สัดส่วนการบริหารสัญญา (เทียบกับงานทั้งหมด)</b><strong id="personalContractPercent">0%</strong></div><div class="progress purple-bar"><span id="personalContractBar"></span></div><footer><span>บริหารสัญญา: <b id="personalContractJobs">0</b> รายการ</span><span>งานทั้งหมด: <b id="personalTotalJobs">0</b> รายการ</span></footer></article>
            <article class="panel ratio-card"><div><b>◉ ความคืบหน้าการเบิกจ่าย (เทียบกับงานบริหารสัญญา)</b><strong class="green-text" id="personalPaymentPercent">0%</strong></div><div class="progress green-bar"><span id="personalPaymentBar"></span></div><footer><span>เบิกจ่ายแล้ว: <b id="personalPaidJobs">0</b> รายการ</span><span>บริหารสัญญา: <b id="personalManagedJobs">0</b> รายการ</span></footer></article>
        </div>
        <div id="personalIssues" class="issue-grid personal-issues"></div>
        <div class="personal-chart-grid">
            <article class="panel"><div class="panel-heading"><h2>⌁ สัดส่วนสถานะงานของ <span id="personalStatusOwner">-</span></h2></div><div class="personal-chart"><canvas id="personalStatusChart"></canvas></div><div id="personalStatusTable" class="personal-mini-table"></div></article>
            <article class="panel"><div class="panel-heading"><h2>⌁ ความสัมพันธ์สถานะของ <span id="personalRadarOwner">-</span> (Radar Chart)</h2></div><div class="personal-chart"><canvas id="personalRadarChart"></canvas></div><div id="personalRadarTable" class="personal-mini-table"></div></article>
        </div>
        <article class="panel personal-duration-panel"><div class="panel-heading"><h2>◷ ค่าเฉลี่ยระยะเวลาการดำเนินงานของ <span id="personalDurationOwner">-</span></h2></div><div id="personalDurations" class="personal-duration-grid"></div></article>
        <section class="personal-kpi-section"><h2>◎ สรุปสถานะการประเมิน KPI</h2><div id="personalKpiSummary" class="personal-kpi-grid"></div></section>
        <section class="personal-work-section"><h2>⌁ ตารางติดตามสถานะการดำเนินงาน (Gantt Chart)</h2><div id="personalMethodGroups" class="personal-accordions"></div></section>
        <section class="personal-work-section"><h2>☷ รายการงานทั้งหมดของ <span id="personalListOwner">-</span></h2><div id="personalTypeGroups" class="personal-accordions"></div></section>
    </section>
</main>
<dialog id="contractDetailsDialog" class="overlap-dialog" aria-labelledby="contractDetailsTitle">
    <header><div><h2 id="contractDetailsTitle">รายละเอียดสัญญาที่จัดทำงวด</h2><p class="muted">นับสัญญาที่ใช้งานแบบไม่ซ้ำ · วงเงินเต็มตามสัญญา · ตามตัวกรองรายงานปัจจุบัน</p></div><button id="closeContractDetails" type="button">ปิด</button></header>
    <div id="contractTypeSummary" class="table-scroll"></div>
    <div class="panel-heading"><h3 id="contractListTitle">รายการสัญญาทั้งหมด</h3><div class="detail-actions"><button id="exportContractDetails" type="button" class="primary-button">Export Excel</button></div></div>
    <div class="table-scroll overlap-dialog-table"><table><thead><tr><th>ประเภท</th><th>เลขสัญญา/ใบสั่ง</th><th>เลข PR</th><th>โครงการ/รายการ</th><th>แหล่งเงิน</th><th>วันที่สัญญา</th><th>จำนวนงวด</th><th>วงเงินงวด (บาท)</th><th>วงเงินสัญญา (บาท)</th><th>เลขสัญญา / ใบสั่ง</th><th>เลขงวด / รหัสงวด</th><th>เลขรับของ</th><th>เลขตรวจรับ / AP</th><th>สายงาน</th><th>วิธีการดำเนินงาน</th></tr></thead><tbody id="contractDetailRows"></tbody></table></div>
</dialog>
<dialog id="overlapDialog" class="overlap-dialog" aria-labelledby="overlapDialogTitle">
    <header><div><h2 id="overlapDialogTitle">รายละเอียดใบกันเหลื่อม</h2><p id="overlapDialogCount" class="muted"></p></div><div class="detail-actions"><button id="exportOverlapDetails" type="button" class="primary-button">Export Excel</button><button id="closeOverlapDialog" type="button" aria-label="ปิดรายละเอียด">✕ ปิด</button></div></header>
    <p class="overlap-explanation">แสดงเลขใบกันทั้งหมดที่เชื่อมกับ PR สัญญา การจองใช้ และตรวจรับ · การพบทะเบียนใบกันยังไม่ยืนยันว่าบันทึกใช้หรือเบิกจ่ายแล้ว · คลิกเลข PR เพื่อดูแหล่งข้อมูลและปีของใบกัน · รายการที่มีคำเตือนควรตรวจสอบหลักฐานเพิ่มเติม</p>
    <div class="table-scroll overlap-dialog-table"><table><thead><tr><th>เลข PR / ดูรายละเอียด</th><th>โครงการ/รายการ</th><th>เลขสัญญา (PO)</th><th>เลขใบกันทั้งหมด</th><th>กลุ่มใบกัน</th><th>การก่อหนี้</th><th>ผลตรวจสอบ</th><th>เลขสัญญา / ใบสั่ง</th><th>เลขงวด / รหัสงวด</th><th>เลขรับของ</th><th>เลขตรวจรับ / AP</th><th>สายงาน</th><th>วิธีการดำเนินงาน</th></tr></thead><tbody id="overlapDialogRows"></tbody></table></div>
</dialog>
<dialog id="dimensionDetailsDialog" class="overlap-dialog" aria-labelledby="dimensionDetailsTitle">
    <header><div><h2 id="dimensionDetailsTitle">รายละเอียด PR ตามกลุ่มงาน</h2><p id="dimensionDetailsCount"></p></div><div class="detail-actions"><button id="exportDimensionDetails" type="button" class="primary-button" disabled><svg class="excel-button-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false"><path d="M14 3H5v18h14V8zM14 3v5h5M8 11l6 7m0-7-6 7"/></svg><span>Export Excel</span></button><button id="closeDimensionDetails" type="button" aria-label="ปิดรายละเอียด">✕ ปิด</button></div></header>
    <div class="table-scroll"><table><thead><tr><th>เลข PR / สัญญา</th><th>เจ้าหน้าที่</th><th>โครงการ/รายการ</th><th>ประเภทงาน</th><th>สถานะ</th><th>รหัสแผน (01–06)</th><th>เลขแผน</th><th>ลำดับแผน</th><th>หน่วยงาน</th><th>แหล่งเงิน</th><th>วงเงิน PR (บาท)</th><th>งวด</th><th>รับของ</th><th>ตรวจรับ</th><th>เบิกสมบูรณ์</th><th>เลขใบกันเหลื่อมปี</th><th>เลขสัญญา / ใบสั่ง</th><th>เลขงวด / รหัสงวด</th><th>เลขรับของ</th><th>เลขตรวจรับ / AP</th><th>สายงาน</th><th>วิธีการดำเนินงาน</th></tr></thead><tbody id="dimensionDetailsRows"></tbody></table></div>
</dialog>
<dialog id="financialDetailsDialog" class="overlap-dialog" aria-labelledby="financialDetailsTitle">
    <header><div><h2 id="financialDetailsTitle">รายละเอียดสัญญาและงวด</h2><p id="financialDetailsCount" class="muted"></p></div><div class="detail-actions"><button type="button" id="exportFinancialDetails" class="primary-button">Export Excel</button><button type="button" id="closeFinancialDetails">✕ ปิด</button></div></header>
    <div class="table-scroll"><table><thead><tr><th>เลขสัญญา</th><th>เลข PR</th><th>โครงการ/รายการ</th><th>เจ้าหน้าที่</th><th>แหล่งเงินตาม PR</th><th>ประเภทสัญญา</th><th>งวด</th><th>วันครบกำหนด</th><th>วงเงิน (บาท)</th><th>เบิกแล้ว (บาท)</th><th>คงเหลือ (บาท)</th><th>สถานะการเบิกจ่าย</th><th>เลขรับของ</th><th>เลขตรวจรับ / AP</th><th>สายงาน</th><th>วิธีการดำเนินงาน</th></tr></thead><tbody id="financialDetailsRows"></tbody></table></div>
</dialog>
<dialog id="problemDetailsDialog" class="overlap-dialog" aria-labelledby="problemDetailsTitle">
    <header><div><h2 id="problemDetailsTitle">รายละเอียดปัญหา PR</h2><p id="problemDetailsProject"></p></div><button id="closeProblemDetails" type="button" aria-label="ปิดรายละเอียด">✕ ปิด</button></header>
    <div class="problem-details-layout"><div id="problemDetailsContent"></div><section class="problem-history-section"><h3>ประวัติการติดตามทั้งหมด</h3><div id="problemDetailsHistory" class="table-scroll" aria-live="polite"></div></section></div>
</dialog>
<div id="loading" class="loading"><div class="spinner"></div><span>กำลังโหลดข้อมูล...</span></div>
<script src="../js/ProcurementLoadProgress.js?v=20261201-2"></script>
<script src="../js/ProcurementReportFilters.js?v=20261208-1"></script>
<script src="../js/ProcurementDetailTools.js?v=20261208-1"></script>
<script src="../js/ProcurementFinancialReports.js?v=20261208-workline"></script>
<script src="../js/ProcurementPrFlow.js?v=20261208-workline"></script>
<script src="../js/ProcurementProgressDashboard.js?v=20261208-workline"></script>
<script src="../js/ProcurementYearlySummary.js?v=20261208-workline"></script>
</body></html>
