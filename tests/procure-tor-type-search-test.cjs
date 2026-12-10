const fs=require('fs'),path=require('path'),vm=require('vm'),assert=require('assert');
const dir='public/procure/sp/tor';
let checked=0;
for(const file of fs.readdirSync(dir).filter(x=>x.endsWith('.js'))){
 const source=fs.readFileSync(path.join(dir,file),'utf8');
 for(const line of source.split(/\r?\n/)){
  if(line.trimStart().startsWith('//'))continue;
  if(/stor_type_idID.*setValue\(this\.data\.items\[0\]\.get\(/.test(line)){
   assert.match(line,/\.get\(["']id["']\)/,file);checked++;
  }
  if(/setBaseParam\(["']tor_type_id["'].*stor_type_idID/.test(line)){
   assert.match(line,/== 0 \? "" :/,file);
   const value=line.slice(line.indexOf(',')+1,line.lastIndexOf(')')).trim();
   for(const [input,expected] of [['0',''],['',''],['3','3']]){
    const result=vm.runInNewContext(value,{Ext:{getCmp:()=>({getValue:()=>input})}});
    assert.strictEqual(result,expected,file);
   }
  }
 }
}
assert(checked>30);
console.log('PASS: '+checked+' lookup defaults use IDs and search submits blank for all');
