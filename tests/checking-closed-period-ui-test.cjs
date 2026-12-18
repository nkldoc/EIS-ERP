const assert = require('node:assert/strict'), fs = require('node:fs'), vm = require('node:vm');
for (const workspace of ['supplies', 'procure']) {
    let request, field, buttonText='', summaryHtml='', popup;
    const Ext = {
        getCmp: id => id==='d_checking_dateID' ? field : id==='checkingClosedPeriodButton' ?
            {setText: v=>buttonText=v} : {rendered:true,update:v=>summaryHtml=v},
        Ajax:{request:c=>request=c},decode:JSON.parse,util:{Format:{htmlEncode:String}},
        each:(rows,fn)=>rows.forEach(fn),getBody:()=>({getViewSize:()=>({width:1000,height:800})}),
        Window:function(c){popup=c;this.show=()=>{};},Msg:{alert(){}}
    };
    vm.runInNewContext(fs.readFileSync('public/'+workspace+'/sp/tor/checkingClosedPeriod.js','utf8'),{Ext,Date});
    const boundary={closed_month:'09/2569',closed_date:'2026-09-30',min_date:'2026-10-01'};
    const reply=value=>request.success({responseText:JSON.stringify(value)});
    const makeField=issued=>({existingCheckingCode:issued,setMinValue(v){this.minValue=v;},validate(){this.validated=true;}});
    for(const issued of ['', 'AP-ISSUED']){
        field=makeField(issued);
        Ext.loadCheckingClosedPeriod(field);
        assert.equal(field.closedPeriodPending,!issued);
        assert.equal(request.url,'tor/api/checkingClosedPeriod.php');
        reply({success:true,data:boundary,periods:[boundary]});
        assert.equal(field.closedPeriodPending,false);
        if(!issued) {
            assert.equal(field.minValue.getFullYear(),2026);
            assert.equal(field.minValue.getMonth(),9);
            assert.equal(field.minValue.getDate(),1);
        } else assert.equal(field.minValue,null);
        assert(buttonText.includes('30-09-2569'));
        assert(summaryHtml.includes('01-10-2569'));
        Ext.showCheckingClosedPeriods();
        assert(popup.items[0].html.includes('30-09-2569'));
        assert(popup.items[0].html.includes('01-10-2569'));
        Ext.loadCheckingClosedPeriod(field);request.failure();
        assert.equal(field.closedPeriodPending,!issued);
        assert(field.closedPeriodError);
    }
    field=makeField('');
    Ext.loadCheckingClosedPeriod(field);reply({success:true,data:null,periods:[]});
    assert.equal(field.minValue,null);assert.equal(field.closedPeriodPending,false);
    Ext.loadCheckingClosedPeriod(field);const old=request;
    Ext.loadCheckingClosedPeriod(field);reply({success:true,data:boundary,periods:[boundary]});
    old.failure();assert.equal(field.closedPeriodError,'');
    console.log('PASS '+workspace+': summary/list, minimum date, issued exemption, empty/error handling, stale responses');
}
