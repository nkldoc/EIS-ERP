(function () {
  "use strict";
  var months = ["ตุลาคม", "พฤศจิกายน", "ธันวาคม", "มกราคม", "กุมภาพันธ์", "มีนาคม", "เมษายน", "พฤษภาคม", "มิถุนายน", "กรกฎาคม", "สิงหาคม", "กันยายน"];
  var byYear = {}, fundRows = [], chart, loaded = false;
  function el(id) { return document.getElementById(id); }
  function num(value) { return Number(value).toLocaleString("th-TH"); }
  function esc(value) { return String(value).replace(/[&<>"']/g, function(c) { return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]; }); }
  function amount(value) { return Number(value).toLocaleString("th-TH", {minimumFractionDigits:2, maximumFractionDigits:2}); }
  var valueLabels = {id:"yearlyValueLabels", afterDatasetsDraw:function(chart) {
    var ctx=chart.ctx, monetary=el("yearlyChartMetric").value==="amount";
    ctx.save();ctx.font="bold 10px Tahoma, Arial";ctx.textAlign="center";ctx.textBaseline="bottom";
    chart.data.datasets.forEach(function(dataset, datasetIndex) {
      if(!chart.isDatasetVisible(datasetIndex))return;
      chart.getDatasetMeta(datasetIndex).data.forEach(function(bar,index) {
        var value=Number(dataset.data[index]);if(!value)return;
        ctx.fillStyle="#24344d";
        ctx.fillText(monetary?amount(value/1000000):num(value),bar.x,bar.y-5);
      });
    });ctx.restore();
  }};
  function renderChart() {
    var monetary=el("yearlyChartMetric").value==="amount", year=Number(el("compareFiscalYear").value);
    var palette=["#3478d4","#2fb344","#f0a020","#9747e5","#e64398","#64748b"], labels=months.slice(), datasets;
    if(monetary) {
      labels.push("ไม่ระบุเดือน");
      var funds=Object.create(null);
      fundRows.forEach(function(row) {
        if(Number(row.year_th)!==year)return;
        var month=Number(row.month_no), name=String(row.fund_source||"ไม่ระบุแหล่งเงิน");
        if(!Number.isInteger(month)||month<0||month>12)return;
        if(!funds[name])funds[name]=new Array(13).fill(0);
        funds[name][month===0?12:month-1]+=Number(row.amount)||0;
      });
      datasets=Object.keys(funds).sort().map(function(name,index){return {label:name,data:funds[name],backgroundColor:palette[index%palette.length]};});
      el("yearlyChartTitle").textContent="วงเงิน PR รายเดือน แยกตามแหล่งเงิน ปีงบประมาณ "+(year||"—");
      var totals=new Array(13).fill(0);
      var html='<table><thead><tr><th>แหล่งเงิน (บาท)</th>'+labels.map(function(label){return '<th>'+label+'</th>';}).join('')+'<th>รวม</th></tr></thead><tbody>';
      datasets.forEach(function(dataset){
        html+='<tr><th>'+esc(dataset.label)+'</th>'+dataset.data.map(function(value,index){totals[index]+=value;return '<td>'+amount(value)+'</td>';}).join('')+'<td class="dimension-total">'+amount(dataset.data.reduce(function(a,b){return a+b;},0))+'</td></tr>';
      });
      html+='<tr class="dimension-grand-total"><th>รวมทุกแหล่งเงิน</th>'+totals.map(function(value){return '<th>'+amount(value)+'</th>';}).join('')+'<th>'+amount(totals.reduce(function(a,b){return a+b;},0))+'</th></tr></tbody></table>';
      el("yearlyFundingTable").innerHTML=datasets.length?html:'<p class="empty-state">ไม่พบวงเงินตามเงื่อนไข</p>';
    } else {
      el("yearlyChartTitle").textContent="กราฟเปรียบเทียบ PR รายเดือน แยกตามปีงบประมาณ";
      datasets=Object.keys(byYear).sort().map(function(year,index){return {label:year,data:byYear[year].slice(0,12),backgroundColor:palette[index%palette.length]};});
      el("yearlyFundingTable").innerHTML="";
    }
    if(chart)chart.destroy();
    chart=new Chart(el("yearlySummaryChart"), {
      type:"bar", plugins:[valueLabels], data:{labels:labels,datasets:datasets},
      options:{
        responsive:true,maintainAspectRatio:false,layout:{padding:{top:25}},
        plugins:{legend:{position:"bottom"},tooltip:{callbacks:{label:function(c){return c.dataset.label+": "+(monetary?amount(c.raw)+" บาท":num(c.raw)+" รายการ");}}}},
        scales:{y:{beginAtZero:true,grace:"15%",title:{display:true,text:monetary?"ล้านบาท":"จำนวน PR"},ticks:{callback:function(value){return monetary?amount(value/1000000):num(value);}}}}
      }
    });
  }
  function groupRows(rows) {
    var result = {};
    rows.forEach(function (row) {
      var year = Number(row.year_th), month = Number(row.month_no), count = Number(row.total_pr);
      if (!Number.isInteger(year) || year < 2500 || !Number.isInteger(month) || month < 0 || month > 12 || !Number.isFinite(count) || count < 0) return;
      if (!result[year]) result[year] = new Array(13).fill(0);
      result[year][month === 0 ? 12 : month - 1] = count;
    });
    return result;
  }
  function detailLink(year, month, count) {
    var docYear = month <= 3 ? year - 1 : year, docMonth = month === 13 ? 0 : (month <= 3 ? month + 9 : month - 3);
    return '<a target="_blank" rel="noopener" href="Rep_DetailByTypeV7.php?year=' + docYear + '&yearEn=' + (year - 543) + '&monthbg=' + month + '&month=' + docMonth + '&dc_expense_budget_type_id=0&bg_expense_id=0&Performance_Summary=1">' + num(count) + '</a>';
  }
  function growth(current, previous) {
    return previous === 0 ? (current === 0 ? "0%" : "คำนวณ % ไม่ได้ (ปีก่อนเป็น 0)") : ((current - previous) >= 0 ? "+" : "") + ((current - previous) * 100 / previous).toFixed(1) + "%";
  }
  function renderComparison() {
    var year = Number(el("compareFiscalYear").value), month = Number(el("compareFiscalMonth").value);
    if (!byYear[year]) { el("yearlyComparison").textContent = "ไม่พบข้อมูลรายปี"; return; }
    var current = byYear[year][month - 1], previous = byYear[year - 1] ? byYear[year - 1][month - 1] : null;
    var difference = previous === null ? null : current - previous;
    el("yearlyComparison").innerHTML = '<div class="metric-grid"><article class="metric-card"><div><span>' + months[month - 1] + ' ปีงบประมาณ ' + year + '</span><strong>' + detailLink(year, month, current) + '</strong><small>รายการ PR</small></div></article><article class="metric-card"><div><span>เดือนเดียวกัน ปีงบประมาณ ' + (year - 1) + '</span><strong>' + (previous === null ? '—' : detailLink(year - 1, month, previous)) + '</strong><small>' + (previous === null ? 'ไม่มีข้อมูลปีก่อน' : 'รายการ PR') + '</small></div></article><article class="metric-card"><div><span>เปลี่ยนแปลงจากปีก่อน</span><strong>' + (difference === null ? '—' : (difference > 0 ? '+' : '') + num(difference)) + '</strong><small>' + (previous === null ? 'ไม่มีข้อมูลสำหรับเปรียบเทียบ' : growth(current, previous)) + '</small></div></article></div>';
  }
  function render() {
    var years = Object.keys(byYear).map(Number).sort(function (a, b) { return a - b; });
    var selected = el("compareFiscalYear").value, now = new Date(), currentYear = now.getFullYear() + (now.getMonth() >= 9 ? 544 : 543);
    el("compareFiscalYear").innerHTML = years.map(function (year) { return '<option value="' + year + '">' + year + '</option>'; }).join("");
    el("compareFiscalYear").value = byYear[selected] ? selected : String(byYear[currentYear] ? currentYear : years[years.length - 1]);
    var html = '<table><thead><tr><th>ปีงบประมาณ</th>' + months.concat(["ไม่ระบุเดือน"]).map(function (month) { return '<th>' + month + '</th>'; }).join("") + '<th>รวม</th></tr></thead><tbody>';
    years.forEach(function (year) {
      html += '<tr><th>' + year + '</th>' + byYear[year].map(function (value, index) {
        var previous = byYear[year - 1];
        return '<td>' + detailLink(year, index + 1, value) + (previous ? '<small>' + growth(value, previous[index]) + '</small>' : '') + '</td>';
      }).join("") + '<td class="dimension-total">' + num(byYear[year].reduce(function (sum, value) { return sum + value; }, 0)) + '</td></tr>';
    });
    el("yearlySummaryTable").innerHTML = years.length ? html + '</tbody></table>' : '<p class="empty-state">ไม่พบข้อมูลรายปี</p>';
    renderComparison();
    renderChart();
  }
  function load() {
    var button = el("refreshYearlySummary");
    if (button.disabled) return;
    button.disabled = true;
    el("yearlySummaryTable").textContent = "กำลังโหลดข้อมูลรายปี...";
    fetch("../api/List_Rep_Yearly_PR_Performance_Summary.php?fn=List_QueryParam", {credentials: "same-origin"})
      .then(function (response) { if (!response.ok) throw new Error("HTTP " + response.status); return response.json(); })
      .then(function (result) {
        if (!Array.isArray(result.data)) throw new Error("รูปแบบข้อมูลรายปีไม่ถูกต้อง");
        if (!Array.isArray(result.funds)) throw new Error("ไม่พบข้อมูลวงเงินแยกตามแหล่งเงิน");
        fundRows=result.funds; byYear = groupRows(result.data); render(); loaded = true;
      })
      .catch(function (error) { el("yearlySummaryTable").textContent = "โหลดข้อมูลรายปีไม่สำเร็จ: " + error.message; })
      .finally(function () { button.disabled = false; });
  }
  el("compareFiscalMonth").innerHTML = months.map(function (month, index) { return '<option value="' + (index + 1) + '">' + month + '</option>'; }).join("");
  el("compareFiscalMonth").value = String((new Date().getMonth() + 3) % 12 + 1);
  el("compareFiscalMonth").addEventListener("change", renderComparison);
  el("compareFiscalYear").addEventListener("change", function(){renderComparison();renderChart();});
  el("yearlyChartMetric").addEventListener("change", renderChart);
  el("refreshYearlySummary").addEventListener("click", load);
  document.querySelector(".dashboard-tabs").addEventListener("click", function (event) {
    var button = event.target.closest("button");
    if (button && button.getAttribute("data-tab") === "monthly") {
      if (!loaded) load();
      else if (chart) chart.resize();
    }
  });
})();
