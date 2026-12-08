(function () {
  "use strict";
  var months = ["ตุลาคม", "พฤศจิกายน", "ธันวาคม", "มกราคม", "กุมภาพันธ์", "มีนาคม", "เมษายน", "พฤษภาคม", "มิถุนายน", "กรกฎาคม", "สิงหาคม", "กันยายน"];
  var statusRows = [], byYear = {}, fundRows = [], chart, loaded = false, appliedStatuses = "unassigned,assigned,continuing,other";
  var appliedWorkline='',worklineOptions=[];
  function el(id) { return document.getElementById(id); }
  function bangkokNow() {
    var parts=new Intl.DateTimeFormat('en-US',{timeZone:'Asia/Bangkok',year:'numeric',month:'numeric'}).formatToParts(new Date());
    var values={};parts.forEach(function(part){values[part.type]=Number(part.value);});
    return {year:values.year,month:values.month};
  }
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
        if(year && Number(row.year_th)!==year)return;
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
    if(!Number(count))return '<span class="yearly-zero">0</span>';
    if(Array.isArray(month)||!month)return '<a target="_blank" rel="noopener" href="Rep_DetailByTypeV7.php?view=workline&Performance_Summary=1'+periodQuery(year,month)+'&assignment_status='+encodeURIComponent(appliedStatuses)+'">'+num(count)+'</a>';
    var docYear = month <= 3 ? year - 1 : year, docMonth = month === 13 ? 0 : (month <= 3 ? month + 9 : month - 3);
    return '<a target="_blank" rel="noopener" href="Rep_DetailByTypeV7.php?view=workline&year=' + docYear + '&yearEn=' + (year - 543) + '&monthbg=' + month + '&month=' + docMonth + '&dc_expense_budget_type_id=0&bg_expense_id=0&Performance_Summary=1&assignment_status=' + encodeURIComponent(appliedStatuses) + worklineSuffix() + '">' + num(count) + '</a>';
  }
  function worklineSuffix(){return typeof appliedWorkline!=='undefined'&&appliedWorkline!==''?'&workline_id='+encodeURIComponent(appliedWorkline):'';}
  function periodQuery(year, month) {
    if(Array.isArray(month))return (year ? '&yearEn='+(year-543) : '&all_summary_years=1')+(month.length===12 ? '&all_months=1' : '&fiscal_months='+encodeURIComponent(month.join(',')))+worklineSuffix();
    return (year ? '&yearEn=' + (year-543) : '&all_summary_years=1') + (month ? '&month=' + (month<=3 ? month+9 : month-3) : '&all_months=1')+worklineSuffix();
  }
  function periodCount(values, month) {
    if(Array.isArray(month))return month.length===12 ? values.reduce(function(a,b){return a+b;},0) : month.reduce(function(sum,m){return sum+values[m-1];},0);
    return month ? values[month-1] : values.reduce(function(a,b){return a+b;},0);
  }
  function statusGroups() {
    return [['unassigned','\u0e22\u0e31\u0e07\u0e44\u0e21\u0e48\u0e08\u0e48\u0e32\u0e22\u0e07\u0e32\u0e19 (\u0e1b\u0e01\u0e15\u0e34)'],['assigned','\u0e08\u0e48\u0e32\u0e22\u0e07\u0e32\u0e19\u0e41\u0e25\u0e49\u0e27 (\u0e1b\u0e01\u0e15\u0e34)'],['continuing','\u0e42\u0e04\u0e23\u0e07\u0e01\u0e32\u0e23\u0e15\u0e48\u0e2d\u0e40\u0e19\u0e37\u0e48\u0e2d\u0e07'],['other','\u0e2d\u0e37\u0e48\u0e19 \u0e46']];
  }
  function renderStatusTotals() {
    var year=Number(el('compareFiscalYear').value), month=selectedFiscalMonths();
    var totals={unassigned:0,assigned:0,continuing:0,other:0};
    statusRows.forEach(function(row){if((!year||Number(row.year_th)===year)&&(month.length===12||month.indexOf(Number(row.month_no))>=0)&&appliedStatuses.split(',').indexOf(row.assignment_status)>=0)totals[row.assignment_status]+=Number(row.total_pr);});
    var groups = statusGroups();
    var periodLabel = 'แสดงข้อมูล: ' + selectedMonthsText() + ' · ' + (year ? 'ปีงบประมาณ ' + year : 'ทุกปีงบประมาณ (ตั้งแต่ 2566)');
    var accumulatedTotal = groups.reduce(function(sum, group){return sum + totals[group[0]];}, 0);
    var accumulatedLink = '<a class="yearly-accumulated-total" target="_blank" rel="noopener" href="Rep_DetailByTypeV7.php?view=workline&Performance_Summary=1'+periodQuery(year,month)+'&assignment_status='+encodeURIComponent(appliedStatuses)+'">ยอดสะสมรวม '+num(accumulatedTotal)+' รายการ</a>';
    el('yearlyStatusTotals').innerHTML='<p class="yearly-selected-period"><strong>'+esc(periodLabel)+'</strong></p><div class="metric-grid">'+groups.map(function(group){return '<article class="metric-card"><div><span>'+group[1]+'</span><strong><a target="_blank" rel="noopener" href="Rep_DetailByTypeV7.php?view=workline&Performance_Summary=1'+periodQuery(year,month)+'&assignment_status='+(appliedStatuses.split(',').indexOf(group[0])>=0?group[0]:'')+'">'+num(totals[group[0]])+'</a></strong><small>PR</small></div></article>';}).join('')+'</div>';
    el('yearlyStatusTotals').querySelector('.yearly-selected-period').insertAdjacentHTML('beforeend', ' · '+accumulatedLink);
  }
  function growth(current, previous) {
    return previous === 0 ? (current === 0 ? "0%" : "คำนวณ % ไม่ได้ (ปีก่อนเป็น 0)") : ((current - previous) >= 0 ? "+" : "") + ((current - previous) * 100 / previous).toFixed(1) + "%";
  }
  function renderComparison() {
    var year = Number(el("compareFiscalYear").value), month = selectedFiscalMonths();
    renderStatusTotals();
    if (!year) {
      var total=Object.keys(byYear).reduce(function(sum,y){return sum+periodCount(byYear[y],month);},0);
      el("yearlyComparison").innerHTML='<div class="metric-card"><div><span>'+el('compareFiscalYear').selectedOptions[0].textContent+' / '+selectedMonthsText()+'</span><strong><a target="_blank" rel="noopener" href="Rep_DetailByTypeV7.php?view=workline&Performance_Summary=1'+periodQuery(0,month)+'&assignment_status='+encodeURIComponent(appliedStatuses)+'">'+num(total)+'</a></strong><small>PR</small></div></div>';return;
    }
    if (!byYear[year]) { el("yearlyComparison").textContent = "ไม่พบข้อมูลรายปี"; return; }
    var current = periodCount(byYear[year],month), previous = byYear[year - 1] ? periodCount(byYear[year - 1],month) : null;
    var difference = previous === null ? null : current - previous;
    el("yearlyComparison").innerHTML = '<div class="metric-grid"><article class="metric-card"><div><span>' + selectedMonthsText() + ' ปีงบประมาณ ' + year + '</span><strong>' + detailLink(year, month, current) + '</strong><small>รายการ PR</small></div></article><article class="metric-card"><div><span>เดือนเดียวกัน ปีงบประมาณ ' + (year - 1) + '</span><strong>' + (previous === null ? '—' : detailLink(year - 1, month, previous)) + '</strong><small>' + (previous === null ? 'ไม่มีข้อมูลปีก่อน' : 'รายการ PR') + '</small></div></article><article class="metric-card"><div><span>เปลี่ยนแปลงจากปีก่อน</span><strong>' + (difference === null ? '—' : (difference > 0 ? '+' : '') + num(difference)) + '</strong><small>' + (previous === null ? 'ไม่มีข้อมูลสำหรับเปรียบเทียบ' : growth(current, previous)) + '</small></div></article></div>';
  }
  function render() {
    var years = Object.keys(byYear).map(Number).sort(function (a, b) { return a - b; });
    var selected = el("compareFiscalYear").value, now = bangkokNow(), currentYear = now.year + (now.month >= 10 ? 544 : 543);
    if(years.indexOf(currentYear)<0)years.push(currentYear);
    years.sort(function(a,b){return a-b;});
    el("compareFiscalYear").innerHTML = '<option value="0">\u0e17\u0e38\u0e01\u0e1b\u0e35</option>' + years.map(function (year) { return '<option value="' + year + '">' + year + '</option>'; }).join("");
    el("compareFiscalYear").value = selected === "0" || years.indexOf(Number(selected))>=0 ? selected : String(currentYear);
    var html = '<table><thead><tr><th>ปีงบประมาณ</th>' + months.concat(["ไม่ระบุเดือน"]).map(function (month) { return '<th class="yearly-month-head" scope="col">' + month + '</th>'; }).join("") + statusGroups().map(function(group){return '<th class="yearly-status-head status-'+group[0]+'" scope="col">'+group[1]+'</th>';}).join('') + '<th>รวม</th></tr></thead><tbody>';
    years.forEach(function (year) {
      if(!byYear[year])byYear[year]=new Array(13).fill(0);
      html += '<tr class="'+(year===currentYear?'yearly-current-year':'')+'"><th class="yearly-year-cell" scope="row">' + year + '</th>' + byYear[year].map(function (value, index) {
        var previous = byYear[year - 1];
        return '<td class="yearly-month-cell">' + detailLink(year, index + 1, value) + (previous ? '<small>' + growth(value, previous[index]) + '</small>' : '') + '</td>';
      }).join("") + statusGroups().map(function(group){
        var count=statusRows.reduce(function(sum,row){return sum+(Number(row.year_th)===year && row.assignment_status===group[0] && appliedStatuses.split(',').indexOf(group[0])>=0 ? Number(row.total_pr):0);},0);
        return '<td class="yearly-status-cell status-'+group[0]+'"><a target="_blank" rel="noopener" href="Rep_DetailByTypeV7.php?view=workline&Performance_Summary=1'+periodQuery(year,0)+'&assignment_status='+(appliedStatuses.split(',').indexOf(group[0])>=0?group[0]:'')+'">'+num(count)+'</a></td>';
      }).join('') + '<td class="dimension-total yearly-total-cell">' + '<a target="_blank" rel="noopener" href="Rep_DetailByTypeV7.php?view=workline&Performance_Summary=1&yearEn=' + (year-543) + '&all_months=1&assignment_status=' + encodeURIComponent(appliedStatuses) + worklineSuffix() + '">' + num(byYear[year].reduce(function (sum, value) { return sum + value; }, 0)) + '</a>' + '</td></tr>';
    });
    el("yearlySummaryTable").innerHTML = years.length ? html + '</tbody></table>' : '<p class="empty-state">ไม่พบข้อมูลรายปี</p>';
    el("yearlySummaryTable").querySelectorAll('a').forEach(function(link){if(link.textContent.trim()==='0'){link.removeAttribute('href');link.setAttribute('aria-disabled','true');link.classList.add('yearly-zero');}});
    renderComparison();
    renderChart();
  }
  async function load() {
    var button=el('refreshYearlySummary');
    if(button.disabled)return;
    button.disabled=true;
    var lineFilter=el('yearlyWorklineFilter'),requestedWorkline=lineFilter.value;lineFilter.disabled=true;
    var filters=el('yearlyStatusFilters').querySelectorAll('input');
    var progress=window.procurementLoadProgress('Yearly PR'), failure;
    try {
      var statuses=await progress.step('1/10',function(){return Array.prototype.filter.call(filters,function(input){return input.checked;}).map(function(input){return input.value;}).join(',');});
      Array.prototype.forEach.call(filters,function(input){input.disabled=true;});
      var response=await progress.step('2/10',function(){return fetch('../api/List_Rep_Yearly_PR_Performance_Summary.php?fn=List_QueryParam&assignment_status='+encodeURIComponent(statuses)+'&workline_id='+encodeURIComponent(requestedWorkline),{credentials:'same-origin'});});
      await progress.step('3/10',function(){if(!response.ok)throw new Error('HTTP '+response.status);});
      var result=await progress.step('4/10',function(){return response.json();});
      await progress.step('5/10',function(){if(!Array.isArray(result.data))throw new Error('Invalid yearly data');});
      await progress.step('6/10',function(){if(!Array.isArray(result.funds))throw new Error('Invalid funding data');});
      await progress.step('7/10',function(){if(!Array.isArray(result.status_totals))throw new Error('Invalid status totals');});
      await progress.step('8/10',function(){fundRows=result.funds;statusRows=result.status_totals;byYear=groupRows(result.data);appliedStatuses=statuses;appliedWorkline=requestedWorkline;worklineOptions=[{id:'0',label:'ยังไม่ระบุสายงาน'}].concat((result.worklines||[]).map(function(row){return {id:String(row.id),label:row.label};}));if(window.procurementReportFilters)window.procurementReportFilters.fill(lineFilter,worklineOptions,'รวมทุกสายงาน');el('yearlyWorklineContext').textContent='สายงาน: '+(appliedWorkline?((worklineOptions.find(function(row){return row.id===appliedWorkline;})||{}).label||'ไม่ระบุ'):'รวมทุกสายงาน');});
      await progress.step('9/10',render);
      await progress.step('10/10',function(){loaded=true;});
    } catch(error) {
      failure=error;el('yearlySummaryTable').textContent=error.message;
    } finally {
      progress.finish(failure);button.disabled=false;
      lineFilter.disabled=false;
      Array.prototype.forEach.call(filters,function(input){input.disabled=false;});
    }
  }
  var currentFiscalMonth=(bangkokNow().month+2)%12+1;
  el('compareFiscalMonth').innerHTML=months.map(function(month,index){return '<label><input type="checkbox" value="'+(index+1)+'"'+(index<currentFiscalMonth?' checked':'')+'> '+esc(month)+'</label>';}).join('');
  function selectedFiscalMonths() {
    return Array.prototype.filter.call(el('compareFiscalMonth').querySelectorAll('input'),function(input){return input.checked;}).map(function(input){return Number(input.value);});
  }
  function selectedMonthsText() {
    var selected=selectedFiscalMonths();
    return selected.length===12 ? '\u0e17\u0e38\u0e01\u0e40\u0e14\u0e37\u0e2d\u0e19' : selected.length ? selected.map(function(m){return months[m-1];}).join(', ') : '\u0e22\u0e31\u0e07\u0e44\u0e21\u0e48\u0e40\u0e25\u0e37\u0e2d\u0e01\u0e40\u0e14\u0e37\u0e2d\u0e19';
  }
  function updateMonths() {
    el('selectedMonthsLabel').textContent=selectedMonthsText();
    if(loaded)renderComparison();
  }
  el('compareFiscalMonth').addEventListener('change',updateMonths);
  [['selectAllFiscalMonths',true],['deselectAllFiscalMonths',false]].forEach(function(action){el(action[0]).addEventListener('click',function(){Array.prototype.forEach.call(el('compareFiscalMonth').querySelectorAll('input'),function(input){input.checked=action[1];});updateMonths();});});
  updateMonths();
  el("compareFiscalYear").addEventListener("change", function(){renderComparison();renderChart();});
  el("yearlyChartMetric").addEventListener("change", renderChart);
  el("yearlyStatusFilters").addEventListener("change", load);
  el("refreshYearlySummary").addEventListener("click", load);
  document.querySelector(".dashboard-tabs").addEventListener("click", function (event) {
    var button = event.target.closest("button");
    if (button && button.getAttribute("data-tab") === "monthly") {
      if (!loaded) load();
      else if (chart) chart.resize();
    }
  });
  load();
})();
