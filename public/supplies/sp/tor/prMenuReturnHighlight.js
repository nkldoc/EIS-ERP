/* Shared by pageStatus menus; preserves each menu's existing PR renderer. */
Ext.prMenuReturnHighlight={
    attach:function(grid){
        if(!grid||grid.prMenuReturnHighlightAttached)return;
        var model=grid.getColumnModel(),column=model.findColumnIndex('c_codeStatus');
        if(column<0)return;
        grid.prMenuReturnHighlightAttached=true;
        var original=model.getRenderer(column);
        model.setRenderer(column,function(value,meta,record){
            if(typeof value==='string'&&value.indexOf('data-pr-menu-transfer="1"')!==-1)return value;
            return original?original.apply(this,arguments):value;
        });
        var toolbar=grid.getTopToolbar();
        if(toolbar){
            toolbar.add('-', {xtype:'tbtext',text:'<span style="color:#111">ดำ: งานปกติ</span> &nbsp; | &nbsp; '+
                '<span style="color:#7c3aed;font-weight:bold" title="PR ที่ย้าย/ย้อนเมนู แสดงป้ายย้ายจาก ST... ชี้ที่รหัส PR เพื่อดูเมนูต้นทาง วันที่ ผู้ทำรายการ และเหตุผล">ม่วง: ย้าย/ย้อนเมนู (ชี้ดูต้นทาง)</span> &nbsp; | &nbsp; '+
                '<span style="color:#F43217">แดง: ส่งแก้ไขตามสถานะเดิม</span>'});
            toolbar.doLayout();
        }
        grid.getView().refresh();
    }
};
