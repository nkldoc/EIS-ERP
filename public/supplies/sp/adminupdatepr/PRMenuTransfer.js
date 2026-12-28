/* Search a complete result set before selecting PRs for an administrative menu correction. */
function createPrMenuTransferTab() {
    var url='adminupdatepr/php/PRMenuTransfer.php',encode=Ext.util.Format.htmlEncode;
    function local(fields) {return new Ext.data.JsonStore({fields:fields,idProperty:'id'});}
    var departments=local(['id','label']),employees=local(['id','label','dc_department_id']),statuses=local(['id','label']);
    var targetStatuses=local(['id','label','code']),allEmployees=[],menuOptions=[];
    function combo(label,store,empty) {
        return new Ext.form.ComboBox({fieldLabel:label,store:store,displayField:'label',valueField:'id',
            mode:'local',triggerAction:'all',editable:true,forceSelection:true,typeAhead:false,width:280,listWidth:450,emptyText:empty});
    }
    var department=combo('สายงาน',departments,'ทุกสายงาน'),employee=combo('พนักงาน',employees,'ทุกคน');
    var status=combo('สถานะเมนูเดิม',statuses,'ทุกสถานะ'),target=combo('ย้ายไปเมนู',targetStatuses,'เลือกสถานะเมนูปลายทาง');
    var query=new Ext.form.TextField({fieldLabel:'ค้นหา PR',width:280,emptyText:'เลข PR หรือชื่อรายการ',enableKeyEvents:true});
    var reason=new Ext.form.TextField({fieldLabel:'เหตุผล',width:370,maxLength:100,allowBlank:false,emptyText:'ระบุเหตุผลการย้าย ไม่เกิน 100 ตัวอักษร'});
    var clearDepartment=new Ext.form.Checkbox({boxLabel:'ล้างสายงานเป็นค่าว่าง (ไม่เปลี่ยนผู้รับผิดชอบ)',checked:false});
    var all=new Ext.form.Checkbox({boxLabel:'เลือก PR ทั้งหมดจากผลค้นหา',checked:false});
    var store=local(['id','c_code','c_name','i_pr_year','dc_department_id','department_name','sp_emp_id','employee_name','tor_status_id','menu_code','menu_name']);
    var selection=new Ext.grid.CheckboxSelectionModel(),token=null,busy=false,generation=0,syncingSelection=false;
    var summary=new Ext.BoxComponent({autoEl:{tag:'div',html:'ระบุเงื่อนไขแล้วกดค้นหา PR (รวมทุกปี เฉพาะ PR ที่ใช้งาน)'},style:'padding:8px;background:#eef6ff;color:#284d75;'});
    function textSummary(message) {if(summary.rendered)summary.getEl().update(message);}
    function selectedCount() {return all.getValue()?store.getCount():selection.getSelections().length;}
    function updateSelection() {
        saveButton.setDisabled(busy||!token||selectedCount()===0);
        if(token)textSummary('พบ <b>'+store.getCount()+'</b> PR · เลือก <b>'+selectedCount()+'</b> รายการ · รวมทุกปี');
    }
    function invalidate() {
        generation++;token=null;all.setValue(false);selection.clearSelections();store.removeAll();
        saveButton.disable();textSummary('เงื่อนไขเปลี่ยนแล้ว กรุณาค้นหา PR ใหม่');
    }
    var controls=[department,employee,status,query,target,reason,clearDepartment,all];
    function targetRequiresClear() {
        var required=false;
        Ext.each(menuOptions,function(option){if(String(option.id)===String(value(target))&&option.code==='ST0003')required=true;});
        return required;
    }
    function updateClearDepartment() {
        var required=targetRequiresClear();
        if(required)clearDepartment.setValue(true);
        clearDepartment.setDisabled(busy||required);
    }
    function setBusy(value) {
        busy=value;Ext.each(controls,function(control){control.setDisabled(value);});
        updateClearDepartment();
        searchButton.setDisabled(value);grid.setDisabled(value);saveButton.setDisabled(value||!token||selectedCount()===0);
    }
    function request(action,params,done,onFailure) {
        params.action=action;setBusy(true);
        Ext.Ajax.request({url:url,method:'POST',timeout:120000,params:params,
            success:function(response){
                var result;try{result=Ext.decode(response.responseText);}catch(e){result={success:false,msg:'คำตอบจากเซิร์ฟเวอร์ไม่ถูกต้อง'};}
                if(!result.success){if(onFailure)onFailure();Ext.Msg.alert('ไม่สำเร็จ',result.msg||'กรุณาลองใหม่');}
                else done(result);
            },failure:function(){if(onFailure)onFailure();Ext.Msg.alert('ไม่สำเร็จ','ไม่สามารถติดต่อเซิร์ฟเวอร์ กรุณาค้นหาใหม่ก่อนทำรายการอีกครั้ง');},
            callback:function(){setBusy(false);}
        });
    }
    function value(control) {var v=control.getValue();return v===undefined||v===null?'':v;}
    function search() {
        if(busy)return;
        if(!department.isValid()||!employee.isValid()||!status.isValid())return;
        invalidate();
        request('search',{department:value(department),employee:value(employee),status:value(status),q:value(query)},function(result){
            store.loadData(result.data);token=result.token;generation++;updateSelection();
        });
    }
    function saveParams() {
        var ids=[];Ext.each(selection.getSelections(),function(record){ids.push(record.get('id'));});
        ids.sort(function(a,b){return a-b;});
        return {token:token,selection:all.getValue()?'all':'custom',ids:Ext.encode(ids),target:value(target),
            clear_department:(targetRequiresClear()||clearDepartment.getValue())?'1':'0',reason:String(value(reason)).replace(/^\s+|\s+$/g,''),csrf_token:Ext.checkingAdminCsrf};
    }
    function save() {
        if(busy||!token||!selectedCount())return;
        if(!target.isValid()||!Number(value(target)))return Ext.Msg.alert('ข้อมูลไม่ครบ','เลือกสถานะเมนูปลายทาง');
        if(!reason.isValid()||!String(value(reason)).replace(/\s/g,''))return Ext.Msg.alert('ข้อมูลไม่ครบ','ระบุเหตุผลการย้าย');
        var params=saveParams(),version=generation,count=selectedCount();
        Ext.Msg.confirm('ยืนยันย้ายสถานะเมนู PR','เลือก <b>'+count+'</b> PR → <b>'+encode(target.getRawValue())+'</b><br>'+
            (params.clear_department==='1'?'ล้างสายงานเป็นค่าว่าง':'คงสายงานปัจจุบัน')+' · คงผู้รับผิดชอบเดิม<br>เหตุผล: '+encode(params.reason)+
            '<br>เป็นการแก้สถานะเมนูปัจจุบัน เอกสารและประวัติขั้นตอนเดิมยังคงอยู่<br><br>ยืนยันบันทึกหรือไม่?',function(answer){
            if(answer!=='yes'||busy||version!==generation||Ext.encode(params)!==Ext.encode(saveParams()))return;
            request('save',params,function(result){
                invalidate();
                textSummary('บันทึกแล้ว <b>'+Number(result.changed)+'</b> PR · ค่าเดิมตรงปลายทาง <b>'+Number(result.unchanged)+'</b> PR · เลขชุด <b>'+encode(result.batch)+'</b>');
                if(Ext.store)Ext.store.reload();
                Ext.Msg.alert('สำเร็จ',result.msg+'<br>เปลี่ยน '+Number(result.changed)+' PR · เลขชุด '+encode(result.batch));
            },invalidate);
        });
    }
    function showHistory() {
        var history=new Ext.data.JsonStore({url:url,method:'POST',baseParams:{action:'history'},root:'data',totalProperty:'total',
            fields:['moved_at','row_id','pr_code','pr_name','i_pr_year','field_name','old_value','new_value','old_label','new_label','actor_name','user_id','remarks']});
        history.on('loadexception',function(){Ext.Msg.alert('ไม่สำเร็จ','โหลดประวัติไม่ได้ กรุณาลองใหม่');});
        var historyQuery=new Ext.form.TextField({width:260,emptyText:'ค้นประวัติด้วยเลข PR หรือชื่อรายการ'});
        function loadHistory(){history.baseParams.q=historyQuery.getValue();history.load({params:{start:0,limit:50}});}
        function label(v,meta,record,prefix){var id=record.get(prefix+'_value');return encode(id===null||id===undefined?'ค่าว่าง':(v&&v!==' - '?v+' ':'')+'['+id+']');}
        var historyGrid=new Ext.grid.GridPanel({store:history,loadMask:true,autoExpandColumn:'menu_transfer_history_name',
            viewConfig:{emptyText:'ไม่มีประวัติ',deferEmptyText:false},
            columns:[{header:'วันเวลา',dataIndex:'moved_at',width:175,renderer:encode},
                {header:'PR ID',dataIndex:'row_id',width:70,renderer:encode},
                {header:'เลข PR',dataIndex:'pr_code',width:150,renderer:encode},
                {id:'menu_transfer_history_name',header:'ชื่อรายการ',dataIndex:'pr_name',width:240,renderer:encode},
                {header:'ปี PR',dataIndex:'i_pr_year',width:65,renderer:encode},
                {header:'ข้อมูลที่เปลี่ยน',dataIndex:'field_name',width:110,renderer:function(v){return v==='tor_status_id'?'สถานะเมนู':'สายงาน';}},
                {header:'ค่าเดิม',dataIndex:'old_label',width:220,renderer:function(v,m,r){return label(v,m,r,'old');}},
                {header:'ค่าใหม่',dataIndex:'new_label',width:220,renderer:function(v,m,r){return label(v,m,r,'new');}},
                {header:'ผู้ทำรายการ',dataIndex:'actor_name',width:160,renderer:function(v,m,r){return encode(v||('User ID '+r.get('user_id')));}},
                {header:'เลขชุด / เหตุผล',dataIndex:'remarks',width:380,renderer:encode}],
            tbar:[historyQuery,{text:'ค้นหาประวัติ',handler:loadHistory}],
            bbar:new Ext.PagingToolbar({store:history,pageSize:50,displayInfo:true,displayMsg:'รายการ {0} - {1} จาก {2}',emptyMsg:'ไม่มีประวัติ'})});
        var win=new Ext.Window({title:'ประวัติการย้ายสถานะเมนู / สายงาน PR',modal:true,layout:'fit',
            width:Math.min(1400,Ext.getBody().getViewSize().width-30),height:Math.min(650,Ext.getBody().getViewSize().height-30),
            items:[historyGrid],buttons:[{text:'ปิด',handler:function(){win.close();}}]});
        win.show();loadHistory();
    }
    var searchButton=new Ext.Button({text:'ค้นหา PR',iconCls:'icon-search',handler:search});
    var saveButton=new Ext.Button({text:'ย้ายสถานะเมนู PR ที่เลือก',iconCls:'icon-save',disabled:true,handler:save});
    var grid=new Ext.grid.GridPanel({store:store,sm:selection,autoExpandColumn:'menu_transfer_pr_name',
        viewConfig:{emptyText:'ระบุเงื่อนไขแล้วกดค้นหา PR',deferEmptyText:false},
        columns:[selection,{header:'PR ID',dataIndex:'id',width:70,renderer:encode},
            {header:'เลข PR',dataIndex:'c_code',width:155,renderer:encode},
            {id:'menu_transfer_pr_name',header:'ชื่อรายการ',dataIndex:'c_name',width:300,renderer:encode},
            {header:'ปี PR',dataIndex:'i_pr_year',width:65,renderer:encode},
            {header:'สายงาน',dataIndex:'department_name',width:160,renderer:function(v){return encode(v||'ยังไม่มีสายงาน');}},
            {header:'พนักงาน',dataIndex:'employee_name',width:180,renderer:function(v){return encode(v||'ยังไม่มีผู้รับผิดชอบ');}},
            {header:'สถานะเมนูปัจจุบัน',dataIndex:'menu_name',width:230,renderer:function(v,m,r){return encode((r.get('menu_code')||'')+' '+(v||'ยังไม่บันทึก'));}}],
        tbar:[all,'-',{text:'ล้างการเลือก',handler:function(){all.setValue(false);selection.clearSelections();updateSelection();}}]});
    selection.on('selectionchange',function(){
        if(syncingSelection)return;
        generation++;
        if(all.getValue()&&selection.getSelections().length!==store.getCount()){
            syncingSelection=true;all.setValue(false);syncingSelection=false;
        }
        updateSelection();
    });
    all.on('check',function(box,checked){
        if(syncingSelection)return;
        generation++;syncingSelection=true;
        if(checked)selection.selectAll();else selection.clearSelections();
        syncingSelection=false;updateSelection();
    });
    function changed(){if(!busy)invalidate();}
    function departmentChanged(){
        if(busy)return;
        employee.clearValue();var id=value(department),data=[{id:'',label:'ทุกคน'},{id:0,label:'ยังไม่มีผู้รับผิดชอบ'}];
        Ext.each(allEmployees,function(row){if(id===''||String(row.dc_department_id)===String(id))data.push(row);});
        employees.loadData(data);changed();
    }
    department.on('select',departmentChanged);department.on('change',departmentChanged);
    Ext.each([employee,status],function(field){field.on('change',changed);});
    employee.on('select',changed);status.on('select',changed);
    target.on('select',updateClearDepartment);target.on('change',updateClearDepartment);
    query.on('change',changed);query.on('keyup',changed);
    query.on('specialkey',function(field,event){if(event.getKey()===event.ENTER)search();});
    Ext.Ajax.request({url:url,method:'POST',params:{action:'options'},success:function(response){
        var result;try{result=Ext.decode(response.responseText);}catch(e){result={success:false};}
        if(!result.success)return Ext.Msg.alert('ไม่สำเร็จ',result.msg||'โหลดตัวเลือกไม่ได้ กรุณาเปิดหน้าใหม่');
        departments.loadData([{id:'',label:'ทุกสายงาน'},{id:0,label:'ยังไม่มีสายงาน'}].concat(result.departments));
        allEmployees=result.employees;employees.loadData([{id:'',label:'ทุกคน'},{id:0,label:'ยังไม่มีผู้รับผิดชอบ'}].concat(allEmployees));
        menuOptions=result.statuses;
        statuses.loadData([{id:'',label:'ทุกสถานะ'},{id:0,label:'ยังไม่บันทึกสถานะ'}].concat(result.statuses));targetStatuses.loadData(result.statuses);updateClearDepartment();
    },failure:function(){Ext.Msg.alert('ไม่สำเร็จ','โหลดตัวเลือกไม่ได้ กรุณาเปิดหน้าใหม่');}});
    function form(items){return {layout:'form',columnWidth:.5,border:false,labelWidth:105,items:items};}
    var guideButton=new Ext.Button({text:'คู่มือ PR ย้ายเมนู / ดูประวัติ (PDF)',iconCls:'icon-pdf',
        cls:'employee-action employee-action-secondary',tooltip:'เปิดคู่มือการใช้งาน PDF ในแท็บใหม่',
        handler:function(){window.open(Ext.prMenuTransferGuideUrl||'manual/pr-menu-transfer-user-guide-th.pdf','_blank','noopener');}});
    return new Ext.Panel({title:'ย้ายสถานะเมนู PR',layout:'border',
        items:[{region:'north',height:235,layout:'anchor',border:false,bodyStyle:'padding:10px',items:[
            {layout:'column',border:false,items:[form([department,employee]),form([status,query])]},
            {layout:'column',border:false,items:[form([target]),form([reason])]},clearDepartment,summary,
            {xtype:'container',autoHeight:true,style:'padding-top:24px',items:[guideButton]}]},
            {region:'center',layout:'fit',items:[grid]}],
        bbar:[searchButton,'-',saveButton,'-',{text:'ประวัติการทำรายการ',iconCls:'icon-search',handler:showHistory}]});
}
