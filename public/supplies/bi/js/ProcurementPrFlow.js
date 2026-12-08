(function () {
  "use strict";
  var groups = [
    {key:"planned", label:"ตามแผน", color:"purple"},
    {key:"unplanned", label:"นอกแผน", color:"orange"},
    {key:"overlap", label:"กันเหลื่อมปี", color:"green"},
    {key:"unknown", label:"ยังไม่ระบุแผน", color:"gray"}
  ];
  var owners = [{key:"assigned",label:"มอบหมายเจ้าหน้าที่แล้ว"},{key:"unassigned",label:"ยังไม่มอบหมายเจ้าหน้าที่"}];
  var statusOrder = ["รอดำเนินการ","อยู่ระหว่างดำเนินการ","บริหารสัญญา","รับของ","ตรวจรับ","ขอเบิกจ่าย","เบิกจ่ายสมบูรณ์"];
  var selectedGroup = "", selectedOwner = "", currentRows = [], getStage, getType, openDetails, scopes = [];
  function esc(value) { return String(value == null ? "" : value).replace(/[&<>"']/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c];}); }
  function num(value) { return Number(value || 0).toLocaleString("th-TH"); }
  function category(row) {
    if (Number(row.i_type_bg)===4 || (row.overlap_status && row.overlap_status!=="ไม่เข้าข่ายกันเหลื่อม")) return "overlap";
    return Number(row.plan_status)===1 ? "planned" : (Number(row.plan_status)===2 ? "unplanned" : "unknown");
  }
  function owner(row) { return Number(row.assigned_owner_id)>0 ? "assigned" : "unassigned"; }
  function uniqueRows(rows) {
    var seen = new Set();
    return rows.filter(function(row){var id=String(row.tor_id);if(seen.has(id))return false;seen.add(id);return true;});
  }
  function model(rows, group, assigned, stage) {
    var rawStage=stage;
    stage=function(row){var value=String(rawStage(row)||'').trim();return /^(?:จัดทำสัญญา\s*\(\s*ยังไม่จัดทำงวด\s*\)|บริหารสัญญา\s*\/\s*งวด)$/.test(value)?'บริหารสัญญา':value;};
    rows=uniqueRows(rows);
    var categoryRows=rows.filter(function(row){return !group || category(row)===group;});
    var statusRows=categoryRows.filter(function(row){return !assigned || owner(row)===assigned;});
    var statuses=Array.from(new Set(statusRows.map(stage))).sort(function(a,b){
      var ai=statusOrder.indexOf(a),bi=statusOrder.indexOf(b);
      return (ai<0?99:ai)-(bi<0?99:bi)||a.localeCompare(b,"th");
    });
    return {rows:rows,
      groups:groups.map(function(g){return {key:g.key,label:g.label,color:g.color,rows:rows.filter(function(row){return category(row)===g.key;})};}),
      owners:owners.map(function(g){return {key:g.key,label:g.label,rows:categoryRows.filter(function(row){return owner(row)===g.key;})};}),
      statuses:statuses.map(function(label){return {label:label,rows:statusRows.filter(function(row){return stage(row)===label;})};})};
  }
  function detailButton(rows,title,label,css) {
    var index=scopes.push({rows:rows,title:title})-1;
    return '<button type="button" class="'+(css||'pr-flow-count')+'" data-pr-flow-detail="'+index+'"'+(rows.length?'':' disabled')+' aria-label="'+esc(title)+' '+num(rows.length)+' PR ดูรายละเอียด">'+label+'</button>';
  }
  function card(item,level,title) {
    var active=level==='group'?selectedGroup===item.key:selectedOwner===item.key;
    return '<article class="pr-flow-card '+(item.color||'blue')+(active?' is-selected':'')+'"><div class="pr-flow-card-main"><span>'+esc(item.label)+'</span>'+detailButton(item.rows,title,num(item.rows.length)+' <small>PR ↗</small>')+'</div><div class="pr-flow-card-footer"><span>คลิกจำนวนเพื่อดูรายละเอียด</span><button type="button" data-pr-flow-select="'+level+'" data-pr-flow-key="'+item.key+'" aria-pressed="'+active+'"'+(item.rows.length?'':' disabled')+'>'+(active?'เลือกอยู่ ✓':'ดูขั้นตอนถัดไป →')+'</button></div></article>';
  }
  function draw() {
    var holder=document.getElementById('prFlowBoard');if(!holder)return;
    var shared=window.procurementReportFilters,line=document.getElementById('prFlowWorklineFilter'),method=document.getElementById('prFlowMethodFilter'),workline=line?line.value:'',methodId=method?method.value:'';
    var scoped=shared?currentRows.filter(function(row){return shared.matches(row,workline,methodId);}):currentRows;
    var data=model(scoped,selectedGroup,selectedOwner,getStage);scopes=[];
    var group=groups.find(function(g){return g.key===selectedGroup;}),assigned=owners.find(function(g){return g.key===selectedOwner;});
    var basePath=['PR ทั้งหมด'].concat(workline&&line.selectedOptions?[line.selectedOptions[0].textContent]:[],methodId&&method.selectedOptions?[method.selectedOptions[0].textContent]:[]).join(' → ');
    var path=[basePath].concat(group?[group.label]:[],assigned?[assigned.label]:[]).join(' → ');
    document.getElementById('prFlowPath').textContent=path;
    document.getElementById('resetPrFlow').disabled=!selectedGroup&&!selectedOwner&&!workline&&!methodId;
    var root='<div class="pr-flow-root"><span>ใบขอซื้อ / ขอจ้าง</span><strong>PR</strong>'+detailButton(data.rows,basePath,num(data.rows.length)+' <small>รายการ ↗</small>')+'<p>นับ PR ไม่ซ้ำ</p></div>';
    var categories=data.groups.map(function(g){return card(g,'group',basePath+' → '+g.label);}).join('');
    var assignments=data.owners.map(function(g){return card(g,'owner',basePath+(group?' → '+group.label:'')+' → '+g.label);}).join('');
    var statuses=data.statuses.map(function(g){
      var types=Array.from(new Set(g.rows.map(getType))).sort();
      return '<article class="pr-flow-status"><div class="pr-flow-card-main"><span>'+esc(g.label)+'</span>'+detailButton(g.rows,path+' → '+g.label,num(g.rows.length)+' <small>PR ↗</small>')+'</div><div class="pr-flow-type-list">'+types.map(function(type){var rows=g.rows.filter(function(row){return getType(row)===type;});return detailButton(rows,path+' → '+g.label+' → '+type,esc(type)+' <b>'+num(rows.length)+'</b>','pr-flow-type');}).join('')+'</div></article>';
    }).join('')||'<p class="pr-flow-empty">ไม่พบ PR ในเส้นทางที่เลือก</p>';
    holder.innerHTML='<section class="pr-flow-column root-column"><h3>1. PR ทั้งหมด</h3>'+root+'</section><section class="pr-flow-column"><h3>2. แผน / กันเหลื่อมปี</h3>'+categories+'</section><section class="pr-flow-column"><h3>3. การมอบหมายเจ้าหน้าที่</h3>'+assignments+'</section><section class="pr-flow-column"><h3>4. สถานะล่าสุด / ประเภทงาน</h3>'+statuses+'</section>';
  }
  function render(rows,stage,type,details) {
    var holder=document.getElementById('prFlowBoard');if(!holder)return;
    currentRows=rows;getStage=stage;getType=type;openDetails=details;
    var shared=window.procurementReportFilters;
    if(shared){shared.fill(document.getElementById('prFlowWorklineFilter'),shared.options(rows,'workline'),'รวมทุกสายงาน');shared.fill(document.getElementById('prFlowMethodFilter'),shared.options(rows,'method'),'รวมทุกวิธีดำเนินงาน');}
    if(!holder.dataset.bound) {
      holder.dataset.bound='1';
      holder.addEventListener('click',function(event){
        var detail=event.target.closest('[data-pr-flow-detail]');
        if(detail) {var scope=scopes[Number(detail.getAttribute('data-pr-flow-detail'))];if(scope&&scope.rows.length)openDetails('','',scope.rows,scope.title);return;}
        var select=event.target.closest('[data-pr-flow-select]');if(!select)return;
        var key=select.getAttribute('data-pr-flow-key');
        if(select.getAttribute('data-pr-flow-select')==='group'){selectedGroup=selectedGroup===key?'':key;selectedOwner='';}
        else selectedOwner=selectedOwner===key?'':key;
        draw();
      });
      ['prFlowWorklineFilter','prFlowMethodFilter'].forEach(function(id){var select=document.getElementById(id);if(select)select.addEventListener('change',function(){selectedGroup='';selectedOwner='';draw();});});
      document.getElementById('resetPrFlow').addEventListener('click',function(){selectedGroup='';selectedOwner='';['prFlowWorklineFilter','prFlowMethodFilter'].forEach(function(id){var select=document.getElementById(id);if(select)select.value='';});draw();});
    }
    draw();
  }
  window.procurementPrFlow={render:render,model:model,category:category};
}());
