(function(){
  'use strict';
  var palette=['#3156a0','#078571','#8a4bb3','#ba7425','#426a96','#a44870'];
  var activeRows=[];
  function text(v){return String(v==null?'':v).normalize('NFC').toLocaleLowerCase('th-TH').trim();}
  function esc(v){return String(v==null?'':v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
  function count(v){return Number(v||0).toLocaleString('th-TH');}
  function money(v){return Number(v||0).toLocaleString('th-TH',{minimumFractionDigits:2,maximumFractionDigits:2});}
  function id(row){return String(row.tor_id||row.sp_tor_id||row.c_code||'');}
  function distinct(rows){var seen=new Set();return rows.filter(function(row){var key=id(row);if(seen.has(key))return false;seen.add(key);return true;});}
  function matches(row,filters){
    if(filters.workline!=null&&filters.workline!==''&&String(row.workline_id||0)!==String(filters.workline))return false;
    if(filters.method!=null&&filters.method!==''&&String(row.method_id||0)!==String(filters.method))return false;
    var docs=(row.document_records||[]).map(function(d){return [d.contract_code,d.i_period,d.arrival_code,d.inspection_code,d.debt_code].join(' ');}).join(' ');
    var values={pr:row.c_code,title:row.c_name,item:(row.item_names||[]).join(' '),employee:row.sp_emp,all:[row.c_code,row.c_name,(row.item_names||[]).join(' '),row.sp_emp,row.dc_department,row.method_name,row.workline_head,row.contract_code,docs].join(' ')};
    return Object.keys(values).every(function(key){return !text(filters[key])||text(values[key]).includes(text(filters[key]));});
  }
  function inScope(row,scope){return !scope||((scope.workline==null||String(row.workline_id||0)===String(scope.workline))&&(scope.method==null||String(row.method_id||0)===String(scope.method)));}
  function model(rows,filters){
    rows=distinct(rows).filter(function(row){return matches(row,filters||{});});
    var groups=new Map();
    rows.forEach(function(row){var key=String(row.workline_id||0);if(!groups.has(key))groups.set(key,{key:key,name:row.dc_department||'ยังไม่ระบุสายงาน',heads:new Set(),rows:[],methods:new Map()});
      var group=groups.get(key);group.rows.push(row);if(row.workline_head)group.heads.add(row.workline_head);
      var method=String(row.method_id||0);if(!group.methods.has(method))group.methods.set(method,{key:method,name:row.method_name||'ไม่ระบุวิธีดำเนินงาน',rows:[]});group.methods.get(method).rows.push(row);
    });
    return {rows:rows,amount:rows.reduce(function(sum,row){return sum+Number(row.f_amt||0);},0),groups:Array.from(groups.values()).sort(function(a,b){return (a.key==='0'?999:Number(a.key))-(b.key==='0'?999:Number(b.key));})};
  }
  function mount(input,initialFilters){
    var holder=document.getElementById('yearlyWorklineSummary');if(!holder)return;
    var body=document.getElementById('prTableBody'),panel=document.getElementById('yearlyPrDetailPanel'),records=Array.from(body.children),rows=distinct(input),selection=null,scopes=[],filters={},timer;
    var allInputs=Array.from(document.querySelectorAll('[data-yearly-filter]'));
    if(window.procurementReportFilters)allInputs.forEach(function(input){var key=input.getAttribute('data-yearly-filter');if(key==='workline'||key==='method')window.procurementReportFilters.fill(input,window.procurementReportFilters.options(rows,key),key==='workline'?'รวมทุกสายงาน':'รวมทุกวิธีดำเนินงาน');});
    if(initialFilters)allInputs.forEach(function(input){var value=initialFilters[input.getAttribute('data-yearly-filter')];if(value!=null)input.value=String(value);});
    function detail(scope,title){selection=scope;draw();document.getElementById('yearlySelectedScope').textContent=title;panel.scrollIntoView({behavior:'smooth',block:'start'});}
    function button(scope,title,n,css){var index=scopes.push({scope:scope,title:title})-1;return '<button type="button" class="'+(css||'workline-count')+'" data-workline-detail="'+index+'"'+(n?'':' disabled')+' aria-label="ดูรายละเอียด PR '+esc(title)+' '+count(n)+' รายการ">'+count(n)+' <small>PR ↗</small></button>';}
    function draw(){
      allInputs.forEach(function(input){filters[input.getAttribute('data-yearly-filter')]=input.value;});
      var data=model(rows,filters);scopes=[];
      document.getElementById('yearlyDrilldownCount').textContent='พบ '+count(data.rows.length)+' / '+count(rows.length)+' PR · '+money(data.amount)+' บาท';
      document.getElementById('yearlyDetailTotalCount').textContent=count(data.rows.length);
      document.getElementById('yearlyDetailTotalAmount').textContent=money(data.amount);
      holder.innerHTML=data.groups.map(function(group,index){
        var title=group.name,methods=Array.from(group.methods.values()).sort(function(a,b){return a.name.localeCompare(b.name,'th');});
        return '<article class="workline-card" style="--workline-color:'+palette[(Number(group.key)||0)%palette.length]+'"><header><div><span class="workline-eyebrow">สายงาน</span><h3>'+esc(group.name)+'</h3><p>หัวหน้าปัจจุบัน: '+esc(Array.from(group.heads).join(' / ')||'ยังไม่ระบุ')+'</p></div>'+button({workline:group.key},title,group.rows.length)+'</header><div class="workline-methods"><table><thead><tr><th>วิธีการดำเนินงาน</th><th>จำนวน PR</th><th>วงเงิน (บาท)</th></tr></thead><tbody>'+methods.map(function(method){return '<tr><td>'+esc(method.name)+'</td><td>'+button({workline:group.key,method:method.key},title+' → '+method.name,method.rows.length,'workline-method-count')+'</td><td>'+money(method.rows.reduce(function(sum,row){return sum+Number(row.f_amt||0);},0))+'</td></tr>';}).join('')+'</tbody></table></div></article>';
      }).join('')||'<p class="yearly-drilldown-empty">ไม่พบ PR ตามตัวกรอง ลองล้างหรือปรับคำค้นหา</p>';
      var shown=data.rows.filter(function(row){return inScope(row,selection);}),visibleIds=new Set(shown.map(id)),first=new Set();
      activeRows=shown;
      input.forEach(function(row,index){var key=id(row),visible=visibleIds.has(key)&&!first.has(key);if(records[index])records[index].hidden=!visible;if(visible)first.add(key);});
      panel.hidden=selection===null;
      document.getElementById('yearlyPrResultCount').textContent='แสดง '+count(shown.length)+' PR · '+money(shown.reduce(function(sum,row){return sum+Number(row.f_amt||0);},0))+' บาท';
      document.getElementById('exportYearlyPrDetails').disabled=!shown.length;
      document.getElementById('showAllYearlyPrs').disabled=!data.rows.length;
      document.getElementById('yearlyPrNoResults').hidden=!!shown.length;
    }
    holder.addEventListener('click',function(event){var target=event.target.closest('[data-workline-detail]');if(!target)return;var scope=scopes[Number(target.getAttribute('data-workline-detail'))];if(scope)detail(scope.scope,scope.title);});
    allInputs.forEach(function(input){function update(){clearTimeout(timer);timer=setTimeout(draw,120);}input.addEventListener('input',update);if(input.tagName==='SELECT')input.addEventListener('change',update);});
    document.getElementById('showAllYearlyPrs').addEventListener('click',function(){detail({},'PR ทั้งหมดตามตัวกรอง');});
    document.getElementById('resetYearlyPrFilters').addEventListener('click',function(){clearTimeout(timer);allInputs.forEach(function(input){input.value='';});selection=null;draw();});
    document.getElementById('backToYearlyWorklines').addEventListener('click',function(){selection=null;draw();document.getElementById('yearlyDrilldown').scrollIntoView({behavior:'smooth',block:'start'});});
    var legacy=document.getElementById('searchInput');if(legacy&&legacy.closest('.search-box'))legacy.closest('.search-box').hidden=true;
    draw();
  }
  function exportVisible(){
    if(!activeRows.length)return;
    var headers=['เลข PR','ชื่อเรื่อง / โครงการ','รายการพัสดุ / งาน','เจ้าหน้าที่','สายงาน','หัวหน้าสายงานปัจจุบัน','วิธีการดำเนินงาน','หน่วยงาน','สถานะ','แหล่งเงิน','วงเงิน PR (บาท)','เลขสัญญา','เลขงวด / รหัสงวด','เลขรับของ','เลขตรวจรับ / AP'];
    var data=activeRows.map(function(row){var docs=window.procurementDetailTools?window.procurementDetailTools.values(row):['','','',''];return [row.c_code||'',row.c_name||'',(row.item_names||[]).join('\n'),row.sp_emp||'',row.dc_department||'ยังไม่ระบุสายงาน',row.workline_head||'',row.method_name||'ไม่ระบุวิธีดำเนินงาน',row.dc_cost_id2||'',row.sp_status_hdr||'',row.dc_expense_budget_type||'',Number(row.f_amt)||0].concat(docs);});
    var book=XLSX.utils.book_new(),sheet=XLSX.utils.aoa_to_sheet([headers].concat(data));sheet['!cols']=[24,55,65,30,24,30,35,35,28,30,24,30,40,30,35].map(function(w){return {wch:w};});sheet['!autofilter']={ref:sheet['!ref']};
    data.forEach(function(_,index){var cell=sheet[XLSX.utils.encode_cell({r:index+1,c:10})];if(cell)cell.z='#,##0.00';});
    XLSX.utils.book_append_sheet(book,sheet,'รายละเอียด PR');XLSX.writeFile(book,'Yearly_PR_Details_'+new Date().toISOString().slice(0,10)+'.xlsx');
  }
  window.procurementYearlyDrilldown={mount:mount,model:model,matches:matches,inScope:inScope,exportVisible:exportVisible};
}());
