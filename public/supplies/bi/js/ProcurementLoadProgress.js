(function () {
  "use strict";
  var batch;
  window.procurementLoadProgress = function (title) {
    var started = performance.now(), completed = 0;
    var stages = title === 'Yearly PR'
      ? ['เตรียมตัวกรอง', 'รับข้อมูลจากเซิร์ฟเวอร์', 'ตรวจสอบการตอบกลับ', 'อ่านข้อมูล', 'ตรวจสอบข้อมูลรายปี', 'เตรียมวงเงินแยกแหล่งเงิน', 'เตรียมยอดแยกสถานะ', 'รวมข้อมูลรายเดือน', 'แสดงตารางและกราฟ', 'โหลดเสร็จสมบูรณ์']
      : ['เตรียมรายงาน', 'รับข้อมูลจากเซิร์ฟเวอร์', 'อ่านข้อมูล', 'เตรียมรายการ PR', 'เตรียมแหล่งเงิน', 'เตรียมรายชื่อเจ้าหน้าที่', 'เตรียมตัวกรองเจ้าหน้าที่', 'เตรียมหน่วยงาน', 'เตรียมรายงานส่วนบุคคล', 'แสดงตารางและกราฟ'];
    if (!batch || batch.stores.every(function(store){return store.done;})) {
      if(batch){clearTimeout(batch.closeTimer);batch.panel.remove();}
      var panel=document.createElement('div');
      panel.className='procurement-load-progress';
      panel.innerHTML='<strong></strong><progress max="100" value="1" aria-label="Loading progress"></progress><span></span><div class="load-store-details"></div><small></small>';
      document.body.appendChild(panel);
      batch={panel:panel,started:performance.now(),stores:[],timer:null};
      batch.timer=setInterval(function(){update();},100);
    }
    var current=batch, store={title:title,percent:0,label:'',done:false};
    current.stores.push(store);
    var panel=current.panel;
    panel.querySelector('strong').textContent='\u0e01\u0e33\u0e25\u0e31\u0e07\u0e42\u0e2b\u0e25\u0e14\u0e02\u0e49\u0e2d\u0e21\u0e39\u0e25\u0e23\u0e27\u0e21';
    function update(label) {
      if(label)store.label=label;
      var total=current.stores.reduce(function(sum,item){return sum+item.percent;},0)/current.stores.length;
      var finished=current.stores.every(function(item){return item.done;});
      var failed=current.stores.some(function(item){return item.error;});
      var percentage=Math.max(1,Math.floor(total));
      if(!finished||failed)percentage=Math.min(99,percentage);
      panel.querySelector('progress').value=percentage;
      panel.querySelector('span').textContent=percentage+'%';
      var details=panel.querySelector('.load-store-details');details.textContent='';
      current.stores.forEach(function(item){var row=document.createElement('div');row.textContent=item.title+' ('+(100/current.stores.length).toFixed(0)+'%): '+item.percent+'% ? '+item.label;details.appendChild(row);});
      panel.querySelector('small').textContent='\u0e40\u0e27\u0e25\u0e32\u0e42\u0e2b\u0e25\u0e14\u0e23\u0e27\u0e21 '+((performance.now()-current.started)/1000).toFixed(1)+' \u0e27\u0e34\u0e19\u0e32\u0e17\u0e35';
    }
    update();
    return {
      step: async function (label, work) {
        var result = work ? await work() : undefined;
        completed = Math.min(10, completed + 1);
        store.percent=completed*10;
        update(stages[completed-1] || label);
        await new Promise(function(resolve){requestAnimationFrame(function(){setTimeout(resolve,0);});});
        return result;
      },
      finish: function (error) {
        store.done=true;store.error=error;
        if(!error)store.percent=100;
        update(error ? 'โหลดไม่สำเร็จ: ' + error.message : 'โหลดเสร็จสมบูรณ์');
        if(current.stores.every(function(item){return item.done;})){
          clearInterval(current.timer);
          var failed=current.stores.some(function(item){return item.error;});
          current.closeTimer=setTimeout(function(){panel.remove();},failed?10000:5000);
        }
      }
    };
  };
}());
