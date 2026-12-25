const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
for (const workspace of ['procure','supplies']) {
  const source=fs.readFileSync(`public/${workspace}/sp/tor/project.js`,'utf8');
  let mode=3, annualVisible, overlapVisible, disabled;
  const combo={setVisible:value=>{overlapVisible=value;},setDisabled:value=>{disabled=value;},ownerCt:{doLayout(){}}};
  const Ext={getCmp:id=>({
    project_overlap_codeID:combo,
    project_overlap_amountID:{setVisible(){}},
    i_booking_bgID:{getValue:()=>({inputValue:mode})},
    txt_project_remainID:{setVisible:value=>{annualVisible=value;}}
  }[id])};
  vm.runInNewContext(source.slice(source.indexOf('Ext.updateProjectOverlap ='),source.indexOf('Ext.showProjectOverlapAmount =')),{Ext});
  Ext.updateProjectOverlap();
  assert.equal(annualVisible,true);assert.equal(overlapVisible,true);assert.equal(disabled,false);
  mode=2;Ext.updateProjectOverlap();assert.equal(annualVisible,false);assert.equal(overlapVisible,true);
  mode=1;Ext.updateProjectOverlap();assert.equal(annualVisible,true);assert.equal(overlapVisible,false);
  const radioStart=source.indexOf('id: "i_booking_bgID"');
  const radio=source.slice(radioStart,source.indexOf('listeners:',radioStart));
  assert(radio.includes('inputValue: 3'));
  const clickStart=source.indexOf('if (Number(record.get("i_booking_bg")) === 3) {',source.indexOf('getIndexById("hdrProjectBooking"))'));
  const clickEnd=source.indexOf('if (record.get("bg_reserve_money1_id") > 0 ||',clickStart);
  let opened=0;
  vm.runInNewContext('(function(){'+source.slice(clickStart,clickEnd)+'})()',{
    record:{get:key=>key==='i_booking_bg'?3:0},
    Ext:{selectRow:{},Msg:{alert(){throw new Error('Unexpected alert');}}},
    bgBagedType:()=>({items:{items:[{getForm:()=>({loadRecord(){}})}]},show(){opened++;}})
  });
  assert.equal(opened,1,'Mixed funding can reach annual booking independently of overlap status');
}
console.log('PASS: mixed option, annual/overlap visibility and annual reservation action');
