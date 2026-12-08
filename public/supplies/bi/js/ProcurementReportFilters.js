(function(){
  'use strict';
  function source(item){return item&&item.row?item.row:item&&item.contract&&item.contract.row?item.contract.row:item||{};}
  function key(item,dimension){var row=source(item);return String((dimension==='workline'?row.workline_id:row.method_id)||0);}
  function label(item,dimension){var row=source(item);return dimension==='workline'?(row.workline_name||row.dc_department||'ยังไม่ระบุสายงาน'):(row.method_name||'ไม่ระบุวิธีดำเนินงาน');}
  function matches(item,workline,method){return (workline==null||workline===''||key(item,'workline')===String(workline))&&(method==null||method===''||key(item,'method')===String(method));}
  function options(rows,dimension){var map=new Map();rows.forEach(function(item){map.set(key(item,dimension),label(item,dimension));});return Array.from(map,function(entry){return {id:entry[0],label:entry[1]};}).sort(function(a,b){return a.id==='0'?1:b.id==='0'?-1:a.label.localeCompare(b.label,'th');});}
  function esc(v){return String(v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
  function fill(select,values,allLabel){if(!select)return;var value=select.value||'',old=select.selectedOptions&&select.selectedOptions[0]?select.selectedOptions[0].textContent:value,items=values.slice();if(value&&!items.some(function(o){return o.id===value;}))items.push({id:value,label:old});select.innerHTML='<option value="">'+esc(allLabel)+'</option>'+items.map(function(o){return '<option value="'+esc(o.id)+'">'+esc(o.label)+'</option>';}).join('');select.value=value;}
  function metadata(item){return [label(item,'workline'),label(item,'method')];}
  window.procurementReportFilters={source:source,key:key,label:label,matches:matches,options:options,fill:fill,metadata:metadata};
}());
