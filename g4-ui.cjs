const {chromium}=require('playwright'),fs=require('fs'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync('plugins/mod_kanban/'+f,'utf8');
const labels=Object.fromEntries([...read('lang/vi/kanban.php').matchAll(/\$string\['([^']+)'\]\s*=\s*'([^']*)'/g)].map(m=>[m[1],m[2]]));
const esc=x=>String(x??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;');
function render(s,data){
  return s.replace(/{{#str}}([^,}]+).*?{{\/str}}/g,(_,k)=>labels[k]||k)
    .replace(/{{([#^])(\w+)}}([\s\S]*?){{\/\2}}/g,(_,op,k,body)=>{
       const val=data[k],yes=Array.isArray(val)?val.length:!!val;
       if(op==='^')return yes?'':render(body,data);
       return !yes?'':Array.isArray(val)?val.map(x=>render(body,typeof x==='object'?{...data,...x}:{...data,'.':x})).join(''):render(body,data);
    }).replace(/{{([\w.]+)}}/g,(_,k)=>esc(data[k]));
}
const tpl=read('templates/report.mustache'),sections=JSON.parse(fs.readFileSync('g4-rows.json','utf8'));
const base={id:9,groups:[{name:'Nhóm thử',value:44,selected:true}],people:[{name:'Lê Tâm',value:3}],filters:[{name:'Đạt',value:'done'}],sections,xlsx:'/report.php?export=xlsx',pdf:'/report.php?export=pdf'};
(async()=>{
 const browser=await chromium.launch({headless:true, executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
 try{
 for(const width of [1200,375]){
  const p=await browser.newPage({viewport:{width,height:820}});
  p.setDefaultTimeout(3000);
  const css='<style>.table-responsive{overflow:auto}.d-flex{display:flex;flex-wrap:wrap}</style>';
  await p.setContent(css+render(tpl,base));
  assert.equal(await p.locator('table').count(),3);
  assert.equal(await p.locator('select[name=group]').inputValue(),'44');
  assert.equal(await p.locator('a[href*=export]').count(),2);
  assert.match(await p.locator('table').nth(1).innerText(),/Báo cáo\.pdf/);
  assert.match(await p.locator('table').nth(1).innerText(),/Bài <mới>/);
  assert.match(await p.locator('table').first().innerText(),/100%/);
  assert.equal(await p.locator('a[href*=subtaskid]').count(),1);
  assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  await p.setContent(css+render(tpl,{...base,personal:true,sections:sections.slice(0,2)}));
  assert.equal(await p.locator('a[href*=export],select[name=person],input[name=archive]').count(),0);
  assert.equal(await p.locator('table').count(),2);
  await p.setContent(read('templates/board.mustache').match(/<select[^>]+id="detail-subtask-weight"[^>]*>[\s\S]*?<\/select>/)[0]);
  assert.deepEqual(await p.locator('option').allTextContents(),['1','2','3','5']);
  console.log('PASS '+width+'px report, personal controls, data, file, links, weight options');
  await p.close();
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
