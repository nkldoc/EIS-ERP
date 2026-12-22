(function(){
  'use strict';
  window.openSuppliesProfile=function(){
    var config=window.EISProfileLaunch;
    if(!config||!config.csrf){Ext.Msg.alert('โปรไฟล์','กรุณาโหลดหน้า Supplies ใหม่');return;}
    var name='supplies-profile-'+Date.now(),frame=document.createElement('iframe');
    frame.name=name;frame.title='โปรไฟล์ผู้ใช้ Supplies และ EIS-DOCS';frame.style.cssText='width:100%;height:100%;border:0;display:block;';
    frame.referrerPolicy='strict-origin';
    var win=new Ext.Window({title:'โปรไฟล์ผู้ใช้',width:Math.min(530,window.innerWidth-24),height:Math.min(1040,window.innerHeight-32),modal:true,resizable:true,layout:'fit',closeAction:'close',html:'<div class="supplies-profile-host" style="height:100%"></div>'});
    var receive=function(event){if(event.origin===config.docsOrigin&&event.source===frame.contentWindow&&event.data&&event.data.type==='EIS_PROFILE_CLOSE')win.close();};
    win.on('destroy',function(){window.removeEventListener('message',receive);});win.show();
    win.body.dom.querySelector('.supplies-profile-host').appendChild(frame);
    window.addEventListener('message',receive);
    var form=document.createElement('form');form.method='POST';form.action='/supplies/access/profile-settings.php';form.target=name;form.hidden=true;
    var csrf=document.createElement('input');csrf.type='hidden';csrf.name='csrf';csrf.value=config.csrf;form.appendChild(csrf);document.body.appendChild(form);form.submit();form.remove();
  };
})();
