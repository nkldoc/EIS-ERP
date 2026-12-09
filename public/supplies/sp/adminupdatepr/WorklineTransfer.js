/* Move an entire workline while retaining the original employee owners. */
function createWorklineTransferTab() {
    var departments=adminStore('departments',['id','c_name','line_name']);
    function line(label) {
        return new Ext.form.ComboBox({fieldLabel:label,store:departments,displayField:'line_name',valueField:'id',
            mode:'local',triggerAction:'all',editable:false,forceSelection:true,width:300,emptyText:'เลือกสายงาน'});
    }
    var source=line('สายงานต้นทาง'),target=line('สายงานปลายทาง');
    var unassigned=new Ext.form.Checkbox({boxLabel:'ย้ายเฉพาะ PR ที่ยังไม่ได้มอบหมายให้สายงาน (ไม่ย้ายพนักงาน)',checked:false});
    var employees=new Ext.data.JsonStore({fields:['id','c_name','emp_code','i_enable']});
    var prs=new Ext.data.JsonStore({fields:['id','c_code','c_name','employee_name','i_enabled','i_pr_year']});
    var encode=Ext.util.Format.htmlEncode;
    var summary=new Ext.BoxComponent({autoEl:{tag:'div',html:'เลือกสายงานต้นทางและปลายทาง แล้วกดตรวจสอบรายการ'},
        style:'padding:10px 14px;background:#eef6ff;border:1px solid #c8dcef;border-radius:5px;color:#284d75;line-height:22px;'});
    var preview=null,busy=false,generation=0;
    function invalidate() {
        generation++;preview=null;saveButton.disable();employees.removeAll();prs.removeAll();
        if(summary.rendered)summary.getEl().update('เลือกสายงานแล้วกดตรวจสอบรายการก่อนย้าย');
    }
    function setBusy(value) {
        busy=value;source.setDisabled(value||unassigned.getValue());target.setDisabled(value);unassigned.setDisabled(value);previewButton.setDisabled(value);
        saveButton.setDisabled(value||!preview);
    }
    function request(action,params,done) {
        params.action=action;setBusy(true);
        Ext.Ajax.request({url:'adminupdatepr/php/WorklineTransfer.php',method:'POST',timeout:120000,params:params,
            success:function(response) {
                var result;try{result=Ext.decode(response.responseText);}catch(e){result={success:false,msg:'คำตอบจากเซิร์ฟเวอร์ไม่ถูกต้อง'};}
                if(!result.success){preview=null;Ext.Msg.alert('ไม่สามารถย้ายสายงาน',result.msg||'กรุณาตรวจสอบรายการใหม่');}
                else done(result);
            },
            failure:function(){preview=null;Ext.Msg.alert('ติดต่อเซิร์ฟเวอร์ไม่สำเร็จ','กรุณาตรวจสอบข้อมูลล่าสุดก่อนย้ายอีกครั้ง');},
            callback:function(){setBusy(false);}
        });
    }
    function loadPreview() {
        if(busy)return;
        invalidate();
        var mode=unassigned.getValue()?'unassigned':'all';
        var from=mode==='unassigned'?0:Number(source.getValue()),to=Number(target.getValue());
        if(!to||(mode==='all'&&(!from||from===to)))return Ext.Msg.alert('ข้อมูลไม่ครบ','เลือกสายงานต้นทางและปลายทางที่แตกต่างกัน หรือเลือกโหมด PR ที่ยังไม่มอบหมายสายงาน');
        var version=generation;
        request('preview',{source:from,target:to,mode:mode},function(result){
            if(version!==generation)return;
            preview={source:from,target:to,mode:mode,token:result.token};
            employees.loadData(result.data.employees);prs.loadData(result.data.prs);
            var fromLabel=mode==='unassigned'?'PR ที่ยังไม่มอบหมายสายงาน':source.getRawValue();
            summary.getEl().update('<b>'+encode(fromLabel)+' → '+encode(target.getRawValue())+'</b><br>พนักงานที่จะย้าย <b>'+employees.getCount()+'</b> คน · PR ที่เกี่ยวข้อง <b>'+prs.getCount()+'</b> รายการ<br>รวมทุกปีและรายการยกเลิก · คงผู้รับผิดชอบ PR คนเดิม · '+(mode==='unassigned'?'เฉพาะสายงานว่างหรือ 0 · ไม่ย้ายพนักงาน':'รวม PR ในสายงานต้นทางและ PR ของพนักงานต้นทาง'));
        });
    }
    function save() {
        if(busy||!preview)return;
        var current=preview,version=generation;
        Ext.Msg.confirm('ยืนยันย้ายสายงาน','จาก '+encode(current.mode==='unassigned'?'PR ที่ยังไม่มอบหมายสายงาน':source.getRawValue())+' ไป '+encode(target.getRawValue())+
            '<br>พนักงาน '+employees.getCount()+' คน และ PR ที่เกี่ยวข้อง '+prs.getCount()+' รายการ'+
            '<br><br>ย้ายทุกปี รวมรายการยกเลิก โดยคงเจ้าของ PR และผู้รับผิดชอบสัญญา/งวด/ตรวจรับคนเดิม<br>ยืนยันการย้ายหรือไม่?',function(answer){
            if(answer!=='yes'||busy||current!==preview||version!==generation)return;
            request('save',current,function(result){
                invalidate();
                summary.getEl().update('<b>ย้ายเรียบร้อยแล้ว</b> · พนักงาน '+Number(result.changed.employees)+' คน · เปลี่ยนสายงาน PR '+Number(result.changed.prs)+' รายการ');
                if(Ext.sp_emp)Ext.sp_emp.reload();
                Ext.each(Ext.adminTransferEmployeeStores||[],function(store){store.reload();});
                Ext.each(Ext.adminWorklineDirectoryStores||[],function(store){store.reload();});
                if(Ext.store)Ext.store.reload();
                Ext.Msg.alert('สำเร็จ',result.msg);
            });
        });
    }
    var previewButton=new Ext.Button({text:'ตรวจสอบรายการก่อนย้าย',iconCls:'icon-search',handler:loadPreview});
    var saveButton=new Ext.Button({text:'ย้ายพนักงานทั้งหมดพร้อม PR',iconCls:'icon-save',disabled:true,handler:save});
    source.on('select',invalidate);target.on('select',invalidate);
    unassigned.on('check',function(){invalidate();source.setDisabled(unassigned.getValue());saveButton.setText(unassigned.getValue()?'ย้าย PR ที่ยังไม่มอบหมายสายงาน':'ย้ายพนักงานทั้งหมดพร้อม PR');});
    var employeeGrid=new Ext.grid.GridPanel({title:'พนักงานทั้งหมด',store:employees,autoExpandColumn:'line_employee_name',
        viewConfig:{emptyText:'ยังไม่มีรายการตรวจสอบ',deferEmptyText:false},
        columns:[{header:'รหัสพนักงาน',dataIndex:'emp_code',width:120,renderer:encode},
            {id:'line_employee_name',header:'ชื่อพนักงาน',dataIndex:'c_name',renderer:encode},
            {header:'สถานะ',dataIndex:'i_enable',width:120,renderer:function(value){return Number(value)===1?'ใช้งาน':'ไม่ใช้งาน';}}]});
    var prGrid=new Ext.grid.GridPanel({title:'PR ที่เกี่ยวข้อง (ทุกปี)',store:prs,autoExpandColumn:'line_pr_name',
        viewConfig:{emptyText:'ยังไม่มีรายการตรวจสอบ',deferEmptyText:false},
        columns:[{header:'เลข PR',dataIndex:'c_code',width:160,renderer:encode},
            {id:'line_pr_name',header:'ชื่อรายการ',dataIndex:'c_name',renderer:encode},
            {header:'ผู้รับผิดชอบเดิม',dataIndex:'employee_name',width:190,renderer:encode},
            {header:'สถานะ',dataIndex:'i_enabled',width:90,renderer:function(value){return Number(value)===2?'ยกเลิก':'ใช้งาน';}}]});
    departments.load();
    return new Ext.Panel({title:'ย้ายทั้งสายงาน',layout:'border',
        items:[{region:'north',height:190,layout:'anchor',border:false,bodyStyle:'padding:12px',items:[unassigned,
            {layout:'column',border:false,items:[{layout:'form',columnWidth:.48,border:false,items:[source]},
                {layout:'form',columnWidth:.52,border:false,items:[target]}]},summary]},
            {xtype:'tabpanel',region:'center',activeTab:0,items:[employeeGrid,prGrid]}],
        bbar:[previewButton,'-',saveButton]});
}
