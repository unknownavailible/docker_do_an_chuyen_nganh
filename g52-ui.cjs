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
const dialog=board.slice(board.indexOf('<div class="modal fade kb-dialog" id="modalAddCard"'),board.indexOf('</div>',board.indexOf('id="btn-submit-card"'))+6)+'</div></div></div>';
const tpl=dialog.replaceAll('{{> mod_kanban/assignment_targets}}',read('templates/assignment_targets.mustache')).replaceAll('{{> mod_kanban/assignee_picker}}',read('templates/assignee_picker.mustache'));
const targets=[44,45,46].map((id,i)=>({id,name:['Alpha','Beta','Gamma'][i],leader:i===2?0:7+i*2,leadername:i===2?'Missing':'User '+(7+i*2),count:i===2?1:2,version:'v'+id}));
const data={createpicker:true,targets,bulk:true,assignee_members:[7,8,9,10,11].map(id=>({id,fullname:'User '+id,picker_groups:44+Math.floor((id-7)/2)}))};
const forms=JSON.parse(fs.readFileSync('g52-data.json'));
const guide=read('templates/setup_guide.mustache');
(async()=>{
 const browser=await chromium.launch({headless:true, executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
 try{
 for (const lang of ['vi','en']) {
 labels=Object.fromEntries([...read('lang/'+lang+'/kanban.php').matchAll(/\$string\['([^']+)'\]\s*=\s*'([^']*)'/g)].map(m=>[m[1],m[2]]));
 for(const width of [1200,375]){
  const p=await browser.newPage({viewport:{width,height:820}});
  p.setDefaultTimeout(3500);
  const errors=[];p.on('pageerror',e=>errors.push(e.message));
  await p.route('**/*',r=>r.fulfill({contentType:'text/html',body:'<body></body>'}));
  await p.goto('https://fixture.test/mod/kanban/view.php?id=9');
  async function show(role,user=1){
    const setupguide=JSON.parse(JSON.stringify(forms[role]),(k,v)=>['label','hint','advice'].includes(k)&&v?labels[v]||v:v);
    const page=render(guide,{setupguide,currentuserid:user,first_column_id:3});
    await p.setContent('<style>*{box-sizing:border-box}.modal,.d-none,.sr-only{display:none}.modal.show{display:block}'+read('styles.css')+'</style><body class="path-mod-kanban">'+page+render(tpl,data)+'</body>');
    await p.evaluate(labels=>{
      window.M={cfg:{sesskey:'fake',wwwroot:''},util:{get_string:k=>labels[k]||k}};
      window.define=(_,fn)=>window.board=fn({},{},{});
    },labels);
    await p.addScriptTag({content:read('amd/build/board.min.js')});
    await p.evaluate(()=>window.board.init(9,10,0,44));
  }
  await show('initial');
  assert.equal(await p.locator('li[data-step]').count(),5);
  assert.equal(await p.locator('[data-setup-assign]').count(),0);
  assert.match(await p.locator('[data-step=group] a').getAttribute('href'),/setupcreate=1/);
  await show('ready');
  const skip=p.locator('[data-step=leader] [data-setup-skip]');
  await skip.press('Enter');
  assert.equal(await skip.getAttribute('aria-pressed'),'true');
  await p.locator('[data-setup-hide]').click();
  assert(await p.locator('[data-setup-show]').evaluate(x=>x===document.activeElement));
  await show('ready',2);
  assert(await skip.isVisible());
  assert.equal(await skip.getAttribute('aria-pressed'),'false');
  await show('ready');
  assert(!await skip.isVisible());
  await p.locator('[data-setup-show]').press('Enter');
  assert(await p.locator('summary').evaluate(x=>x===document.activeElement));
  await p.locator('summary').press('Enter');
  assert(!await skip.isVisible());
  await p.locator('summary').press('Enter');
  assert.equal(await skip.getAttribute('aria-pressed'),'true');
  await skip.click();
  assert(await p.locator('[data-step=leader] a').isVisible());
  assert(await p.locator('.kb-setup').evaluate(el=>el.scrollWidth<=el.clientWidth));
  await p.locator('[data-setup-assign]').click();
  assert(await p.locator('#modalAddCard').isVisible());
  assert.equal(await p.locator('#card-column-id').inputValue(),'3');
  await show('student',4);
  assert.equal(await p.locator('.kb-setup').count(),0);
  assert((await p.locator('aside').innerText()).includes(labels.setupstudent));
  assert.equal(await p.locator('aside a').count(),0);
  assert.deepEqual(errors,[]);
  console.log('PASS '+lang+' '+width+'px: create, skip, hide, restore, account isolation, first task, learner');
  await p.close();
 }
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
