(function () {
  'use strict';
  var states={};
  var tabs={overview:['overviewSection','ภาพรวมจัดซื้อ'],contract:['contractTab','สัญญาและเบิกจ่าย'],monthly:['monthlyTab','รายเดือน / รายปี'],kpi:['kpiTab','รายงาน KPI'],calendar:['calendarTab','ปฏิทิน KPI'],personal:['personalTab','รายงานส่วนบุคคล']};
  var defaultStages=['เตรียมรายงาน','รับข้อมูลจากเซิร์ฟเวอร์','อ่านข้อมูล','เตรียมรายการ PR','เตรียมแหล่งเงิน','เตรียมรายชื่อเจ้าหน้าที่','เตรียมตัวกรองเจ้าหน้าที่','เตรียมหน่วยงาน','เตรียมตารางและกราฟ','แสดงผลเสร็จสมบูรณ์'];
  var yearlyStages=['เตรียมตัวกรอง','รับข้อมูลจากเซิร์ฟเวอร์','ตรวจสอบการตอบกลับ','อ่านข้อมูล','ตรวจสอบข้อมูลรายปี','เตรียมวงเงินแยกแหล่งเงิน','เตรียมยอดแยกสถานะ','รวมข้อมูลรายเดือน','แสดงตารางและกราฟ','โหลดเสร็จสมบูรณ์'];
  function frame(){return new Promise(function(resolve){requestAnimationFrame(function(){setTimeout(resolve,0);});});}
  function surface(tab){
    var root=document.getElementById(tabs[tab][0]);if(!root)return null;
    var panel=document.getElementById('tabPreload-'+tab);
    if(!panel){
      panel=document.createElement('div');panel.id='tabPreload-'+tab;panel.className='tab-preload tab-preload-'+tab;panel.hidden=true;
      panel.innerHTML='<div class="tab-preload-heading"><span class="tab-preload-spinner" aria-hidden="true"></span><strong></strong><b></b></div><progress max="100"></progress><div class="tab-preload-footer"><span role="status" aria-live="polite"></span><small></small></div><button type="button" hidden>ลองอีกครั้ง</button>';
      root.prepend(panel);
    }
    return {root:root,panel:panel,button:document.querySelector('.dashboard-tabs button[data-tab="'+tab+'"]')};
  }
  function begin(tab,stages){
    var previous=states[tab];
    if(previous&&previous.timer!=null)clearInterval(previous.timer);
    var ui=surface(tab),start=previous&&previous.running?previous.started:performance.now(),completed=0;
    var state={percent:0,started:start,running:true,timer:null};states[tab]=state;
    function current(){return states[tab]===state;}
    function updateElapsed(){
      if(current()&&ui)ui.panel.querySelector('small').textContent=((performance.now()-start)/1000).toFixed(1)+' วินาที';
    }
    function stopClock(){
      if(state.timer!=null)clearInterval(state.timer);
      state.timer=null;state.running=false;
    }
    function badge(text,busy,error){
      if(!ui||!ui.button)return;
      var label=ui.button.querySelector('.tab-load-badge');
      if(!label){label=document.createElement('span');label.className='tab-load-badge';ui.button.appendChild(label);}
      label.textContent=text;label.classList.toggle('is-error',!!error);label.classList.toggle('is-loading',!!busy);
      ui.button.setAttribute('aria-busy',busy?'true':'false');
    }
    function set(value,label,waiting){
      if(!current()||!ui)return;
      state.percent=Math.max(state.percent,Math.min(99,value));
      ui.panel.hidden=false;ui.panel.classList.remove('is-error','is-complete');ui.root.setAttribute('aria-busy','true');
      var bar=ui.panel.querySelector('progress');bar.setAttribute('aria-label','ความคืบหน้า '+tabs[tab][1]);
      if(waiting)bar.removeAttribute('value');else bar.value=state.percent;
      ui.panel.querySelector('strong').textContent='กำลังโหลด '+tabs[tab][1];
      ui.panel.querySelector('b').textContent=waiting?'กำลังประมวลผล':state.percent+'%';
      ui.panel.querySelector('[role="status"]').textContent=label;
      updateElapsed();
      ui.panel.querySelector('button').hidden=true;badge('กำลังโหลด',true,false);
    }
    function finish(error){
      if(!current()||!ui)return;
      stopClock();
      ui.root.setAttribute('aria-busy','false');
      ui.panel.classList.toggle('is-error',!!error);ui.panel.classList.toggle('is-complete',!error);
      ui.panel.querySelector('progress').value=error?state.percent:100;
      ui.panel.querySelector('strong').textContent=error?'โหลด '+tabs[tab][1]+' ไม่สำเร็จ':tabs[tab][1]+' พร้อมแสดงผล';
      ui.panel.querySelector('b').textContent=error?'ไม่สำเร็จ':'100%';
      ui.panel.querySelector('[role="status"]').textContent=error?error.message:'โหลดเสร็จสมบูรณ์';
      updateElapsed();
      var retry=ui.panel.querySelector('button');retry.hidden=!error;
      retry.onclick=function(){var target=document.getElementById(tab==='monthly'?'refreshYearlySummary':tab==='contract'?'retryContractLoad':'refreshButton');if(target)target.click();};
      badge(error?'โหลดไม่สำเร็จ':'พร้อม',false,!!error);
      if(!error)setTimeout(function(){if(current())ui.panel.hidden=true;},1200);
    }
    set(0,'เตรียมข้อมูล',true);
    if(ui)state.timer=setInterval(updateElapsed,100);
    return {set:set,finish:finish,isCurrent:current,cancel:function(){stopClock();if(current()&&ui){ui.panel.hidden=true;ui.root.setAttribute('aria-busy','false');badge('',false,false);}},
      step:async function(label,work){
        var next=completed+1;set(state.percent,stages[completed]||label,!!work);
        var result=work?await work():undefined;
        completed=Math.min(stages.length,next);set(completed/stages.length*100,stages[completed-1]||label,false);
        await frame();return result;
      }};
  }
  window.procurementLoadProgress=function(title){
    var tab=title==='Yearly PR'?'monthly':title==='Contract PR'?'contract':'overview';
    return begin(tab,tab==='monthly'?yearlyStages:defaultStages);
  };
  window.procurementTabPreload={
    wait:function(tab,label){if(!tabs[tab])return;var task=begin(tab,defaultStages);task.set(0,label,true);},
    run:function(tab,work){
      var task=begin(tab,['เตรียมแสดงผล','แสดงตารางและกราฟ']);
      return frame().then(function(){if(!task.isCurrent())return;task.set(50,'แสดงตารางและกราฟ',false);return frame();})
        .then(function(){if(!task.isCurrent())return;if(work()===false){task.cancel();return;}task.finish();})
        .catch(function(error){task.finish(error);console.error(error);});
    }
  };
}());
