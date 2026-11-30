/* Shared editor for actual-amount contract flags. */
Ext.loadContractActualFlag = function(config) {
  var checkbox=Ext.getCmp(config.checkboxId),button=config.buttonId&&Ext.getCmp(config.buttonId);
  if(!checkbox)return;
  checkbox.actualFlagLoaded=false;checkbox.setDisabled(true);if(button)button.setDisabled(true);
  Ext.Ajax.request({url:"tor/api/mnContractProject.php",params:{mode:"PARENT_NONE_FIX",sp_tor_contract_id:config.contractId||0,sp_tor_id:config.prId||0},
    success:function(response){
      var result;try{result=Ext.decode(response.responseText);}catch(error){result={success:false};}
      if(checkbox.destroyed)return;
      if(!result.success){Ext.Msg.alert("แจ้งเตือน","โหลดเงื่อนไขเบิกจ่ายตามจริงไม่สำเร็จ กรุณาเปิดรายการใหม่");return;}
      checkbox.actualFlagLoaded=true;checkbox.savedActualFlag=Number(result.i_none_fix)||0;checkbox.setValue(checkbox.savedActualFlag===1);
      var editable=result.can_update===true;
      checkbox.setDisabled(!editable);if(button)button.setDisabled(!editable);
      if(config.onLoad)config.onLoad();
    },failure:function(){if(!checkbox.destroyed)Ext.Msg.alert("แจ้งเตือน","โหลดเงื่อนไขเบิกจ่ายตามจริงไม่สำเร็จ");}
  });
};
Ext.saveContractActualFlag = function(config) {
  var checkbox=Ext.getCmp(config.checkboxId),button=Ext.getCmp(config.buttonId);
  if(!checkbox||checkbox.disabled||!checkbox.actualFlagLoaded)return;
  checkbox.setDisabled(true);button.setDisabled(true);
  Ext.Ajax.request({url:"tor/api/mnContractProject.php",params:{mode:config.mode||"UPDATE_PARENT_NONE_FIX",sp_tor_contract_id:config.contractId||0,sp_tor_id:config.prId||0,sale_selected:config.saleSelected||0,i_none_fix:checkbox.getValue()?1:0},
    success:function(response){
      var result;try{result=Ext.decode(response.responseText);}catch(error){result={success:false};}
      if(checkbox.destroyed)return;
      checkbox.setDisabled(false);button.setDisabled(false);
      if(!result.success){Ext.Msg.alert("แจ้งเตือน",result.msg||"บันทึกไม่สำเร็จ");return;}
      checkbox.savedActualFlag=Number(result.i_none_fix)||0;checkbox.setValue(checkbox.savedActualFlag===1);
      Ext.Msg.alert("บันทึกสำเร็จ",result.msg);
    },failure:function(){if(!checkbox.destroyed){checkbox.setDisabled(false);button.setDisabled(false);Ext.Msg.alert("แจ้งเตือน","บันทึกไม่สำเร็จ กรุณาลองใหม่");}}
  });
};
