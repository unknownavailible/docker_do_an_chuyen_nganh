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
const board=read('templates/board.mustache');
const tpl=board.slice(board.indexOf('<div class="kanban-toolbar-actions">'),board.indexOf('<!-- Hàng các Cột'))+
    board.slice(board.indexOf('<div class="modal fade" id="kb-info"'),board.lastIndexOf('{{#caneditinfo}}'));
const roles=JSON.parse(fs.readFileSync('g51-data.json','utf8'));
(async()=>{
 const browser=await chromium.launch({headless:true, executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
 try{
 for (const lang of ['vi','en']) {
 labels=Object.fromEntries([...read('lang/'+lang+'/kanban.php').matchAll(/\$string\['([^']+)'\]\s*=\s*'([^']*)'/g)].map(m=>[m[1],m[2]]));
 for(const width of [1200,375]){
  const p=await browser.newPage({viewport:{width,height:820}});
  p.setDefaultTimeout(3000);
  for(const [role,context] of Object.entries(roles)){
   const data={...context,kanbanname:'Project',can_manage_columns:role==='teacher'};
   const css='<style>'+read('styles.css')+'</style>';
   await p.setContent(css+render(tpl.replace(/{{{(\w+)}}}/g,'{{raw_$1}}'),{...data,raw_intro:data.intro,raw_kanbanname:'Project'}).replace(esc(data.intro),data.intro));
   const btn=p.locator('.kb-info-button');
   assert.equal(await btn.count(),1);
   assert.equal((await btn.innerText()).trim(),labels.activityinfo);
   await btn.focus();
   assert(await btn.evaluate(e=>e===document.activeElement));
   assert.equal(await p.locator('#kb-edit-info').count(),Number(role==='teacher'));
   assert.equal(await p.locator('.kb-info-button + .btn-add-column').count(),Number(role==='teacher'));
   assert.equal(await p.locator('#kb-info dd').count(),role==='empty'?0:3);
   assert.equal(await p.locator('#kb-info a[href*="assign/view"]').count(),Number(role==='teacher'));
   assert.equal(await p.locator('#kb-info a[href*="pluginfile"]').count(),Number(role!=='empty'));
   assert.equal(await p.locator('#kb-info a[href*="example.org"]').count(),Number(role!=='empty'));
   const text=await p.locator('#kb-info').textContent();
   if(role==='empty')assert(text.includes(labels.emptyactivityintro));
   else assert.equal(text.split('Đề bài A').length,2);
   assert(await btn.evaluate(e=>e.getBoundingClientRect().right<=innerWidth));
  }
  console.log('PASS '+lang+' '+width+'px teacher, learner, empty, links, deadlines, focus');
  await p.close();
 }
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
