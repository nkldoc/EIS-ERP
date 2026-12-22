const fs=require('fs'),vm=require('vm'),assert=require('assert');
const source=fs.readFileSync(__dirname+'/../public/supplies/js/profile-launcher.js','utf8');
let created,listener,submitted,removed=false;
function element(tag){return {tag,children:[],style:{},contentWindow:{},appendChild(child){this.children.push(child);},submit(){submitted=this;},remove(){removed=true;}};}
const host=element('div'),body=element('body');
const window={innerWidth:1200,innerHeight:900,EISProfileLaunch:{csrf:'session-csrf',docsOrigin:'https://doc-eis.nmu.ac.th'},addEventListener(name,fn){listener=fn;},removeEventListener(){listener=null;}};
const Ext={Msg:{alert(){throw Error('Unexpected alert');}},Window:function(config){created=this;this.config=config;this.body={dom:{querySelector:()=>host}};this.events={};this.on=(name,fn)=>this.events[name]=fn;this.show=()=>{};this.close=()=>{this.closed=true;this.events.destroy();};}};
vm.runInNewContext(source,{window,Ext,document:{createElement:element,body},Date});window.openSuppliesProfile();
assert(created.config.modal);assert.equal(submitted.method,'POST');assert.equal(submitted.action,'/supplies/access/profile-settings.php');assert.equal(submitted.children[0].value,'session-csrf');assert(removed);
const frame=host.children[0];assert.equal(submitted.target,frame.name);
listener({origin:'https://other.example',source:frame.contentWindow,data:{type:'EIS_PROFILE_CLOSE'}});assert(!created.closed);
listener({origin:'https://doc-eis.nmu.ac.th',source:{},data:{type:'EIS_PROFILE_CLOSE'}});assert(!created.closed);
listener({origin:'https://doc-eis.nmu.ac.th',source:frame.contentWindow,data:{type:'EIS_PROFILE_CLOSE'}});assert(created.closed&&listener===null);
console.log('PASS Supplies profile UI: modal iframe, POST/CSRF, named target and verified close origin/window');
