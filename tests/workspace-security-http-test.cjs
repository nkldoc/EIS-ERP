// Real multipart HTTP tests; fixture DB only, no external connections or mail.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const {spawn} = require('node:child_process');
const root = fs.mkdtempSync(path.join(os.tmpdir(), 'eis-workspace-security-'));
fs.mkdirSync(path.join(root, 'sessions'));
fs.mkdirSync(path.join(root, 'portal'));
let child, cookie = '', checks = 0, logs = '';
async function main() {
    const port = await new Promise(resolve => { const server = net.createServer(); server.listen(0, '127.0.0.1', () => { const p = server.address().port; server.close(() => resolve(p)); }); });
    const base = `http://127.0.0.1:${port}`;
    child = spawn(process.env.PHP_BINARY || 'php', ['-S', `127.0.0.1:${port}`, path.join(__dirname, 'fixtures/workspace-security-router.php')], {
        cwd: path.dirname(__dirname), windowsHide: true,
        env: {...process.env, EIS_WORKSPACE_SECURITY_TEST_ROOT: root, EIS_PERMISSION_SESSION_DIR: path.join(root,'portal'), EIS_PROCURE_SESSION_DIR:path.join(root,'sessions')}
    });
    child.stderr.on('data', chunk => logs += chunk);
    for (let i=0;i<50;i++) { try { await fetch(base+'/state'); break; } catch { await new Promise(r=>setTimeout(r,100)); } }
    async function request(url, status, options={}) {
        const response = await fetch(base+url, {...options, headers: {cookie,...options.headers}});
        const value = response.headers.get('set-cookie');
        if (value) cookie = value.split(';')[0];
        const body = await response.text();
        assert.equal(response.status, status, url+': '+body);
        assert(!/Warning:|Fatal error:|Deprecated:|Notice:/.test(body), body);
        checks++;
        try { return JSON.parse(body); } catch { throw new Error(url+': invalid JSON: '+body); }
    }
    await request('/state',200);
    await request('/users?type=sp_emp',401);
    await request('/guard',401);
    await request('/guard?script=access/login.php',200);
    await request('/guard?script=cm/api/login.php',401);
    await request('/admin',401,{method:'POST'});
    await request('/state?user=2',200);
    const users=await request('/users?type=sp_emp',200);
    assert(!JSON.stringify(users).includes('c_password') && !JSON.stringify(users).includes('MUST_NOT_LEAK'));
    await request('/guard',200);
    await request('/admin',403,{method:'POST'});
    const admin = await request('/state?user=1&admin=1',200);
    await request('/admin',405);
    await request('/admin',403,{method:'POST'});
    await request('/admin',403,{method:'POST',body:new URLSearchParams({csrf_token:'wrong'})});
    await request('/admin',200,{method:'POST',body:new URLSearchParams({csrf_token:admin.csrf})});
    for (const mode of ['generateOnetimeOTP','updateOnetimeRemoveChecking']) await request('/admin?mode='+mode,200,{method:'POST',body:new URLSearchParams({csrf_token:admin.csrf})});
    function upload(file, name, fields={}) {
        const data = new FormData(); data.append('file',new Blob([file]),name);
        for (const [key,value] of Object.entries(fields)) data.append(key,value);
        return {method:'POST',body:data};
    }
    await request('/upload',200,upload('%PDF-1.4\nvalid','test.pdf'));
    for (const [content,name] of [['<?php echo 1;?>','evil.pdf'],['%PDF-1.4','evil.php'],['%PDF-1.4','evil.pdf:stream'],['%PDF-1.4','evil.pdf '],['','empty.pdf'],['%PDF-'+ 'x'.repeat(101),'large.pdf']]) await request('/upload',400,upload(content,name));
    await request('/upload',400,upload('%PDF-1.4','good.pdf',{pr:'../outside'}));
    await request('/upload',400,upload('%PDF-1.4','CON.pdf'));
    await request('/upload',400,upload('%PDF-1.4','good.pdf',{pr:'NUL'}));
    await request('/upload?type=csv',200,upload('a,b,c\n1,2,3','bank.csv'));
    await request('/upload?type=csv',400,upload('<?php echo 1;?>,x','bank.csv'));
    const csv = 'date,teller,code,description,cheque,amount,balance,branch\n2026-12-01,T,C,Payment,,100,200,B';
    const bank = new FormData();bank.append('dtl_import',new Blob([csv]),'bank.csv');bank.append('mode','IMPORT_EXCEL');
    const imported = await request('/bank',200,{method:'POST',body:bank});
    assert.equal(imported.totalCount,1);assert.equal(imported.sum_amount,100);assert.equal(imported.sum_balance,200);
    const badBank=new FormData();badBank.append('dtl_import',new Blob(['a,b\n1,2']),'bank.csv');badBank.append('mode','IMPORT_EXCEL');
    await request('/bank',400,{method:'POST',body:badBank});
    function document(name='sign.pdf', fields={}) {
        const data=new FormData();data.append('myfile',new Blob(['%PDF-1.4\nvalid']),name);
        for(const [k,v] of Object.entries({mypr:'PR123',document_id:'7',csrf_token:admin.csrf,...fields}))data.append(k,v);
        return {method:'POST',body:data};
    }
    await request('/supplies-upload',403,document('sign.pdf',{csrf_token:'wrong'}));
    await request('/supplies-upload',400,document('sign.pdf',{mypr:'../outside'}));
    await request('/supplies-upload',403,document('sign.pdf',{document_id:'8'}));
    await request('/supplies-upload',200,document());
    await request('/supplies-upload',409,document());
    assert.equal(fs.readFileSync(path.join(root,'documents/2027/PR123/input/sign.pdf'),'utf8'),'%PDF-1.4\nvalid');
    await request('/state',200);
    await request('/supplies-upload',401,document());
    await request('/procure-login?ss_user_id=1234',401);
    await request('/procure-login?ss_user_id[]=1234',400);
    let portal = await request('/portal?permit=0',200);
    cookie += '; PHPSESSID='+portal.portal;
    await request('/procure-login?ss_user_id=1234',401);
    portal = await request('/portal',200);
    cookie = cookie.split(';')[0]+'; PHPSESSID='+portal.portal;
    await request('/procure-login?ss_user_id=1234',200);
    assert.equal((await request('/identity',200)).user,1234);
    cookie='';
    await request('/config-guard',401);
    await request('/config-state',200);
    await request('/config-guard',200);
    await request('/config-state?age=7201',200);
    await request('/config-guard',401);
    const ordinary = await request('/state?user=2',200);
    await request('/procure-switch?ss_user_id=1234',403,{method:'POST',body:new URLSearchParams({csrf_token:ordinary.csrf})});
    const switchAdmin = await request('/state?user=1&admin=1',200);
    await request('/procure-switch?ss_user_id=1234',403,{method:'POST',body:new URLSearchParams({csrf_token:'wrong'})});
    await request('/procure-switch?ss_user_id=1234',200,{method:'POST',body:new URLSearchParams({csrf_token:switchAdmin.csrf})});
    assert.equal((await request('/identity',200)).user,1234);
    assert(!/PHP (Warning|Fatal|Deprecated|Notice)/.test(logs),logs);
    console.log(`PASS: ${checks} HTTP checks: session guard, admin/CSRF, PDF/CSV validation, bank import, document scope, traversal, duplicate prevention and saved bytes`);
}
main().catch(error=>{console.error(error);process.exitCode=1;}).finally(async()=>{
    if(child) {child.kill();await new Promise(resolve=>child.once('exit',resolve));}
    assert(root.startsWith(path.join(os.tmpdir(),'eis-workspace-security-')));
    fs.rmSync(root,{recursive:true,force:true});
});
