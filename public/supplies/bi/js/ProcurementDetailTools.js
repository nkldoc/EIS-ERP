(function(){
  "use strict";
  var states=new Map();
  var headers=['เลขสัญญา / ใบสั่ง','เลขงวด / รหัสงวด','เลขรับของ','เลขตรวจรับ / AP'];
  function unique(values){return Array.from(new Set(values.map(function(v){return String(v==null?'':v).trim();}).filter(Boolean)));}
  function values(row,contractId){
    var docs=(row.document_records||[]).filter(function(d){return !contractId||Number(d.sp_tor_contract_id)===Number(contractId);});
    var contracts=docs.map(function(d){return d.contract_code;});
    if(!contractId&&row.contract_code)contracts.push(row.contract_code);
    return [unique(contracts).join('\n'),unique(docs.filter(function(d){return d.sp_tor_hdr_period_id;}).map(function(d){return (d.contract_code||'สัญญา #'+d.sp_tor_contract_id)+' · งวด '+(d.i_period||'ไม่ระบุ')+' (#'+d.sp_tor_hdr_period_id+')';})).join('\n'),unique(docs.map(function(d){return d.arrival_code;})).join('\n'),unique(docs.reduce(function(a,d){return a.concat([d.inspection_code,d.debt_code]);},[])).join('\n')];
  }
  function normalize(value){return String(value==null?'':value).normalize('NFC').toLocaleLowerCase('th-TH').trim();}
  function matches(cells,query,columns){
    var text=cells.map(normalize);
    return (!normalize(query)||text.join(' ').includes(normalize(query)))&&Object.keys(columns).every(function(key){return !normalize(columns[key])||(text[Number(key)]||'').includes(normalize(columns[key]));});
  }
  function attach(bodyId,rows,onFilter,paired){
    var body=document.getElementById(bodyId);if(!body)return;
    rows.forEach(function(item,index){
      var row=item.row||(item.contract&&item.contract.row)||item;
      if(Number(row.i_enabled)!==2)return;
      var tr=body.children[paired?index*2:index],code=String(row.pr_code||row.c_code||'');
      if(!tr||!code)return;
      Array.from(tr.cells).forEach(function(cell){
        if(cell.textContent.trim()===code){cell.classList.add('pr-cancelled-code');cell.title='ยกเลิก';}
      });
    });
    var table=body.closest('table'),state=states.get(bodyId);
    // Keep document numbers beside the PR/project instead of at the far right.
    if(body.querySelector&&body.querySelector('.document-code-cell')){
      if(!table.dataset.documentOrder){
        var head=table.tHead.rows[0],anchor=head.cells[3];
        Array.from(head.cells).filter(function(cell){return headers.indexOf(cell.textContent.trim())>=0;}).forEach(function(cell){head.insertBefore(cell,anchor);});
        table.dataset.documentOrder='1';
      }
      Array.from(body.children).forEach(function(tr){
        var cells=Array.from(tr.cells).filter(function(td){return td.classList.contains('document-code-cell');});
        if(cells.length===4&&!tr.dataset.documentOrder){var anchor=tr.cells[3];cells.forEach(function(td){tr.insertBefore(td,anchor);});tr.dataset.documentOrder='1';}
      });
    }
    var shared=window.procurementReportFilters,hasMetadata=shared&&rows.some(function(item){var row=shared.source(item);return row.workline_id!=null||row.method_id!=null;});
    if(hasMetadata){
      var header=table.tHead.rows[0];
      ['สายงาน','วิธีการดำเนินงาน'].forEach(function(label){if(!Array.from(header.cells).some(function(th){return th.textContent.trim()===label;})){var th=document.createElement('th');th.textContent=label;header.append(th);}});
      rows.forEach(function(row,index){var tr=body.children[paired?index*2:index];if(tr&&tr.cells.length===header.cells.length-2)shared.metadata(row).forEach(function(value){var td=document.createElement('td');td.textContent=value;tr.append(td);});});
    }
    if(!state){
      var toolbar=document.createElement('div');toolbar.className='detail-search-tools';
      var search=document.createElement('input');search.type='search';search.placeholder='ค้นหาทุกหัวข้อ: PR / โครงการ / เจ้าหน้าที่ / เลขเอกสาร';search.setAttribute('aria-label','ค้นหาทุกหัวข้อ');
      var clear=document.createElement('button');clear.type='button';clear.textContent='ล้างตัวค้นหา';
      var count=document.createElement('span');count.setAttribute('role','status');
      var advanced=document.createElement('details'),summary=document.createElement('summary'),grid=document.createElement('div');
      summary.textContent='ค้นหาแยกตามหัวข้อ';grid.className='detail-search-fields';advanced.append(summary,grid);toolbar.append(search,clear,count,advanced);
      var wrapper=table.closest('.table-scroll')||table.closest('.table-responsive')||table;
      wrapper.before(toolbar);
      state={search:search,count:count,grid:grid,fields:[],items:[],query:'',onFilter:onFilter};states.set(bodyId,state);
      var scopeFilters=document.createElement('div');scopeFilters.className='detail-scope-filters';state.scopeFilters=scopeFilters;
      ['workline','method'].forEach(function(key){var label=document.createElement('label'),span=document.createElement('span'),select=document.createElement('select');span.textContent=key==='workline'?'สายงาน':'วิธีการดำเนินงาน';select.setAttribute('aria-label',span.textContent);label.append(span,select);scopeFilters.append(label);state[key]=select;select.addEventListener('change',function(){apply(state);});});toolbar.prepend(scopeFilters);
      search.addEventListener('input',function(){apply(state);});
      clear.addEventListener('click',function(){search.value='';state.workline.value='';state.method.value='';state.fields.forEach(function(f){f.value='';});apply(state);});
      Array.from(table.tHead.rows[0].cells).forEach(function(th,index){
        var label=document.createElement('label'),title=document.createElement('span'),input=document.createElement('input');
        title.textContent=th.textContent.trim();input.type='search';input.placeholder=title.textContent;input.setAttribute('aria-label','ค้นหา '+title.textContent);input.dataset.column=index;
        input.addEventListener('input',function(){apply(state);});label.append(title,input);grid.append(label);state.fields.push(input);
      });
    }
    state.onFilter=onFilter;state.search.value='';state.fields.forEach(function(f){f.value='';});
    state.scopeFilters.hidden=!hasMetadata;state.workline.value='';state.method.value='';
    if(hasMetadata){shared.fill(state.workline,shared.options(rows,'workline'),'รวมทุกสายงาน');shared.fill(state.method,shared.options(rows,'method'),'รวมทุกวิธีดำเนินงาน');}
    var trs=Array.from(body.children);
    state.items=rows.map(function(row,index){var tr=trs[paired?index*2:index];return {row:row,tr:tr,extra:paired?trs[index*2+1]:null,cells:tr?Array.from(tr.cells).map(function(td){return td.textContent;}):[]};});
    apply(state);
  }
  function apply(state){
    var columns={};state.fields.forEach(function(field){columns[field.dataset.column]=field.value;});
    var visible=[];
    state.items.forEach(function(item){var shared=window.procurementReportFilters,scopeMatch=!shared||state.scopeFilters.hidden||shared.matches(item.row,state.workline.value,state.method.value);var show=scopeMatch&&matches(item.cells,state.search.value,columns);if(item.tr)item.tr.hidden=!show;if(!show&&item.extra)item.extra.hidden=true;if(show)visible.push(item.row);});
    state.count.textContent='แสดง '+visible.length.toLocaleString('th-TH')+' / '+state.items.length.toLocaleString('th-TH')+' รายการ';
    state.visible=visible;if(state.onFilter)state.onFilter(visible);
  }
  function visible(bodyId,fallback){var state=states.get(bodyId);return state?state.visible:fallback;}
  function appendDocuments(bodyId,rows){
    var body=document.getElementById(bodyId);if(!body)return;
    var table=body.closest('table');
    headers.forEach(function(label){var th=document.createElement('th');th.textContent=label;table.tHead.rows[0].append(th);});
    rows.forEach(function(row,index){var tr=body.children[index];if(!tr)return;values(row).forEach(function(value){var td=document.createElement('td');td.className='document-code-cell';td.style.whiteSpace='pre-line';td.textContent=value||'—';tr.append(td);});});
  }
  function exportVisible(bodyId){
    var state=states.get(bodyId),body=document.getElementById(bodyId);if(!state||!body||!state.visible.length)return;
    var head=Array.from(body.closest('table').tHead.rows[0].cells).map(function(th){return th.textContent.trim();});
    var data=state.items.filter(function(item){return !item.tr.hidden;}).map(function(item){return item.cells;});
    var workbook=XLSX.utils.book_new(),sheet=XLSX.utils.aoa_to_sheet([head].concat(data));
    sheet['!cols']=head.map(function(){return {wch:30};});sheet['!autofilter']={ref:sheet['!ref']};
    XLSX.utils.book_append_sheet(workbook,sheet,'รายละเอียด');XLSX.writeFile(workbook,'PR_Details_'+new Date().toISOString().slice(0,10)+'.xlsx');
  }
  window.procurementDetailTools={headers:headers,values:values,matches:matches,attach:attach,visible:visible,appendDocuments:appendDocuments,exportVisible:exportVisible};
}());
