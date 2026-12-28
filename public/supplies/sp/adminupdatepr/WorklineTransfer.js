/* Move an entire workline while retaining the original employee owners. */
function createWorklineTransferTab() {
    var departments=adminStore('departments',['id','c_name','line_name']);
    function line(label) {
        return new Ext.form.ComboBox({fieldLabel:label,store:departments,displayField:'line_name',valueField:'id',
            mode:'local',triggerAction:'all',editable:false,forceSelection:true,width:300,emptyText:'เลือกสายงาน'});
    }
    var source=line('สายงานต้นทาง'),target=line('สายงานปลายทาง');
    var unassigned=new Ext.form.Checkbox({boxLabel:'ย้ายเฉพาะ PR ที่ยังไม่มีผู้รับผิดชอบ (ไม่ย้ายพนักงาน)',checked:true});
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
        busy=value;source.setDisabled(value);target.setDisabled(value);unassigned.setDisabled(value);previewButton.setDisabled(value);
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
        var from=Number(source.getValue()),to=Number(target.getValue());
        if(!from||!to||from===to)return Ext.Msg.alert('ข้อมูลไม่ครบ','เลือกสายงานต้นทางและปลายทางที่แตกต่างกัน หรือเลือกโหมด PR ที่ยังไม่มีผู้รับผิดชอบ');
        var version=generation;
        request('preview',{source:from,target:to,mode:mode},function(result){
            if(version!==generation)return;
            preview={source:from,target:to,mode:mode,token:result.token};
            employees.loadData(result.data.employees);prs.loadData(result.data.prs);
            var fromLabel=source.getRawValue();
            summary.getEl().update('<b>'+encode(fromLabel)+' → '+encode(target.getRawValue())+'</b><br>พนักงานที่จะย้าย <b>'+employees.getCount()+'</b> คน · PR ที่เกี่ยวข้อง <b>'+prs.getCount()+'</b> รายการ<br>รวมทุกปีและรายการยกเลิก · คงผู้รับผิดชอบ PR คนเดิม · '+(mode==='unassigned'?'เฉพาะ PR ในสายงานต้นทางที่ผู้รับผิดชอบว่างหรือ 0 · ไม่ย้ายพนักงาน':'รวม PR ในสายงานต้นทางและ PR ของพนักงานต้นทาง'));
        });
    }
    function save() {
        if(busy||!preview)return;
        var current=preview,version=generation;
        Ext.Msg.confirm('ยืนยันย้ายสายงาน','จาก '+encode(source.getRawValue())+' ไป '+encode(target.getRawValue())+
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
    var saveButton=new Ext.Button({text:'ย้าย PR ที่ยังไม่มีผู้รับผิดชอบ',iconCls:'icon-save',disabled:true,handler:save});
    source.on('select',invalidate);target.on('select',invalidate);
    unassigned.on('check',function(){invalidate();saveButton.setText(unassigned.getValue()?'ย้าย PR ที่ยังไม่มีผู้รับผิดชอบ':'ย้ายพนักงานทั้งหมดพร้อม PR');});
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
    function showTransferHistory() {
        var history=new Ext.data.JsonStore({url:'adminupdatepr/php/WorklineTransfer.php',method:'POST',
            baseParams:{action:'history'},root:'data',totalProperty:'total',remoteSort:false,
            fields:['transferred_at','row_id','pr_code','pr_name','pr_year','source_workline_id','target_workline_id','source_name','target_name','current_workline_id','current_workline_name','current_owner_id','current_owner_name','actor_name','user_id','transfer_mode','remarks'],
            listeners:{loadexception:function(){Ext.Msg.alert('โหลดประวัติไม่สำเร็จ','ไม่สามารถอ่านประวัติการย้ายงานได้ กรุณาลองใหม่');}}});
        var grid=new Ext.grid.GridPanel({store:history,autoExpandColumn:'workline_history_name',loadMask:true,
            viewConfig:{emptyText:'ยังไม่มีประวัติการย้าย PR ระหว่างสายงาน',deferEmptyText:false},
            columns:[{header:'วันเวลาย้าย',dataIndex:'transferred_at',width:175,renderer:encode},
                {header:'PR ID',dataIndex:'row_id',width:70,renderer:encode},
                {header:'เลข PR',dataIndex:'pr_code',width:150,renderer:function(value,meta,record){return encode(value||('PR ID '+record.get('row_id')));}},
                {id:'workline_history_name',header:'ชื่อรายการ',dataIndex:'pr_name',width:220,renderer:encode},
                {header:'ปี PR',dataIndex:'pr_year',width:70,renderer:encode},
                {header:'สายงานต้นทาง (รหัส)',dataIndex:'source_name',width:170,renderer:function(value,meta,record){return encode((value||'-')+' ['+record.get('source_workline_id')+']');}},
                {header:'สายงานปลายทาง (รหัส)',dataIndex:'target_name',width:170,renderer:function(value,meta,record){return encode((value||'-')+' ['+record.get('target_workline_id')+']');}},
                {header:'สายงานปัจจุบัน (รหัส)',dataIndex:'current_workline_name',width:170,renderer:function(value,meta,record){var id=record.get('current_workline_id');return encode(id===null||id===undefined?'-':(value||'-')+' ['+id+']');}},
                {header:'ผู้รับผิดชอบปัจจุบัน',dataIndex:'current_owner_name',width:160,renderer:function(value,meta,record){var id=record.get('current_owner_id');return encode(value||(Number(id)>0?'Employee ID '+id:'-'));}},
                {header:'รูปแบบการย้าย',dataIndex:'transfer_mode',width:180,renderer:function(value){return value==='unassigned'?'PR ที่ยังไม่มีผู้รับผิดชอบ':value==='all'?'ย้ายทั้งสายงาน':'ไม่ระบุโหมด (ประวัติเดิม)';}},
                {header:'ผู้ดำเนินการ',dataIndex:'actor_name',width:160,renderer:function(value,meta,record){return encode(value||('User ID '+record.get('user_id')));}},
                {header:'หมายเหตุ',dataIndex:'remarks',width:300,renderer:encode}],
            bbar:new Ext.PagingToolbar({store:history,pageSize:50,displayInfo:true,displayMsg:'รายการ {0} - {1} จาก {2}',emptyMsg:'ไม่มีประวัติ'})});
        var win=new Ext.Window({title:'ประวัติการย้ายงาน PR ระหว่างสายงาน',modal:true,layout:'fit',
            width:Math.min(1250,Ext.getBody().getViewSize().width-30),height:Math.min(600,Ext.getBody().getViewSize().height-30),
            items:[grid],buttons:[{text:'ปิด',handler:function(){win.close();}}]});
        win.show();history.load({params:{start:0,limit:50}});
    }
    departments.load();
    return new Ext.Panel({title:'ย้ายทั้งสายงาน',layout:'border',
        items:[{region:'north',height:190,layout:'anchor',border:false,bodyStyle:'padding:12px',items:[unassigned,
            {layout:'column',border:false,items:[{layout:'form',columnWidth:.48,border:false,items:[source]},
                {layout:'form',columnWidth:.52,border:false,items:[target]}]},summary]},
            {xtype:'tabpanel',region:'center',activeTab:0,items:[employeeGrid,prGrid]}],
        bbar:[previewButton,'-',saveButton,'-',{text:'ประวัติการย้ายงาน',iconCls:'icon-search',handler:showTransferHistory}]});
}
