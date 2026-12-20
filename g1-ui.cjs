const {chromium}=require('playwright'),fs=require('fs'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync('plugins/mod_kanban/'+f,'utf8');
let labels=Object.fromEntries([...read('lang/vi/kanban.php').matchAll(/\$string\['([^']+)'\]\s*=\s*'([^']*)'/g)].map(m=>[m[1],m[2]]));
const esc=x=>String(x??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
function render(s,data){
  return s.replace(/{{#str}}([^,}]+).*?{{\/str}}/g,(_,k)=>labels[k]||k)
    .replace(/{{([#^])(\w+)}}([\s\S]*?){{\/\2}}/g,(_,op,k,body)=>{
       const val=data[k],yes=Array.isArray(val)?val.length:!!val;
       if(op==='^')return yes?'':render(body,data);
       return !yes?'':Array.isArray(val)?val.map(x=>render(body,typeof x==='object'?{...data,...x}:{...data,'.':x})).join(''):render(body,typeof val==='object'?{...data,...val}:data);
    }).replace(/{{([\w.]+)}}/g,(_,k)=>esc(data[k]));
}
const template=read('templates/team.mustache');
(async()=>{
const browser=await chromium.launch({headless:true,executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
try{
for(const lang of ['vi','en']){
 labels=Object.fromEntries([...read('lang/'+lang+'/kanban.php').matchAll(/\$string\['([^']+)'\]\s*=\s*'([^']*)'/g)].map(m=>[m[1],m[2]]));
 for(const width of [375,1200]){
 const p=await browser.newPage({viewport:{width,height:812}});p.setDefaultTimeout(2500);
 const errors=[];p.on('pageerror',e=>errors.push(e.message));
 const d={id:9,groupid:44,version:17,teacher:true,managed:true,cancreate:true,hasexisting:true,existing:[{gid:31,name:'Studio'}],stage:labels.g1recruiting,topic:'A & B',summary:'<test>',minimum:1,limit:2,cantransfer:true,movable:[{uid:3,name:'An'}],destinations:[{gid:45,name:'B'}],people:[{uid:2,name:'Huy',leader:true,member:true},{uid:3,name:'An',member:true},{uid:6,name:'Đào'}]};
 const show=async data=>{
 await p.setContent('<style>*{box-sizing:border-box}.form-control,.form-select{width:100%}.d-block{display:block}table{width:100%}'+read('styles.css')+'</style>'+render(template,data));
 await p.evaluate(()=>window.define=(_,fn)=>window.team=fn());
 await p.addScriptTag({content:read('amd/build/team.min.js')});await p.evaluate(()=>team.init());
 };
 await show(d);
 const params=sel=>p.locator(sel).evaluate(x=>Object.fromEntries(new FormData(x.form)));
 assert.equal((await params('#kb-limit')).groupid,'44');
 assert.equal((await params('#kb-limit')).version,'17');
 assert.equal(await p.inputValue('[name=topic]'),'A & B');
 assert.equal(await p.textContent('#kb-team-count'),'2');
 assert(await p.isDisabled('#kb-member-2'));
 await p.check('#kb-member-6');assert(await p.isVisible('#kb-over-limit'));
 await p.uncheck('#kb-member-3');assert(!await p.isVisible('#kb-over-limit'));
 await p.fill('#kb-team-query','dao');assert.equal(await p.locator('tr[data-student]:visible').count(),1);
 await p.locator('details').last().locator('summary').press('Enter');
 await p.selectOption('[name=student]','3');await p.selectOption('[name=destination]','45');await p.fill('[name=reason]','New project');
 const move=await params('[name=reason]');assert.equal(move.destination,'45');assert.equal(move.groupid,'44');assert.equal(move.version,'17');assert.equal(move.student,'3');
 await show({...d,teacher:false,cantransfer:false,cancreate:false,locked:true});
 assert(await p.isDisabled('#kb-member-6'));assert.equal(await p.locator('[name=leader],[name=topic],[name=transfer],button[type=submit]').count(),0);
 await show({id:9,groupid:0,choosegroup:true,nogroups:true,cancreate:true});assert((await p.innerText('body')).includes(labels.g1none));assert.equal(await p.locator('[name=leader]').count(),0);
 await show({id:9,groupid:44,readonly:true,topic:'Alpha',stage:labels.g1recruiting,count:2,people:d.people.slice(0,2)});
 assert.equal(await p.locator('form').count(),0);assert((await p.innerText('body')).includes('Alpha'));
 assert.deepEqual(errors,[]);console.log('PASS '+lang+' '+width+'px teacher, leader, student, empty, scope, capacity, transfer form');await p.close();
 }
}
}finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});