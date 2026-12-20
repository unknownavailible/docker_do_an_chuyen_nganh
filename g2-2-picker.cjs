const {chromium}=require('playwright'),fs=require('fs'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync('plugins/mod_kanban/'+f,'utf8');
const labels=Object.fromEntries([...read('lang/vi/kanban.php').matchAll(/\$string\['([^']+)'\]\s*=\s*'([^']*)'/g)].map(m=>[m[1],m[2]]));
function render(s,data){
  return s.replace(/{{#str}}([^,]+).*?{{\/str}}/g,(_,k)=>labels[k]||k)
    .replace(/{{([#^])(\w+)}}([\s\S]*?){{\/\2}}/g,(_,op,k,body)=>{
       const val=data[k],yes=Array.isArray(val)?val.length:!!val;
       if(op==='^')return yes?'':render(body,data);
       return !yes?'':Array.isArray(val)?val.map(x=>render(body,{...data,...x})).join(''):render(body,data);
    }).replace(/{{(\w+)}}/g,(_,k)=>data[k]??'');
}
const board=read('templates/board.mustache');
const dialog=board.slice(board.indexOf('<div class="modal fade kb-dialog" id="modalAddCard"'),board.indexOf('</div>',board.indexOf('id="btn-submit-card"'))+6)+'</div></div></div>';
const tpl=dialog.replaceAll('{{> mod_kanban/assignment_targets}}',read('templates/assignment_targets.mustache')).replaceAll('{{> mod_kanban/assignee_picker}}',read('templates/assignee_picker.mustache'));
const targets=[44,45,46].map((id,i)=>({id,name:['Alpha','Beta','Gamma'][i],leader:i===2?0:7+i*2,leadername:i===2?'Missing':'User '+(7+i*2),count:i===2?1:2,version:'v'+id}));
const data={createpicker:true,targets,bulk:true,assignee_members:[7,8,9,10,11].map(id=>({id,fullname:'User '+id,picker_groups:44+Math.floor((id-7)/2)}))};
(async()=>{
 const browser=await chromium.launch({headless:true, executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
 try{
 for(const width of [1200,375]){
  const p=await browser.newPage({viewport:{width,height:820}});
  p.setDefaultTimeout(6500);
  const errors=[];p.on('pageerror',e=>{errors.push(e.message);console.error(e.message)});
  await p.route('**/*',r=>r.abort());
  await p.setContent('<style>*{box-sizing:border-box}body{margin:0;font:15px Arial}.d-none,.modal{display:none}.modal.show{position:fixed;inset:0}.modal-content{background:white;display:flex;flex-direction:column}.form-control,.form-select{width:100%}.d-flex{display:flex}.d-block{display:block}.mb-3{margin-bottom:1rem}.form-label{display:block}'+read('styles.css')+'</style><body class="path-mod-kanban"><button class="btn-open-modal" data-columnid="3">open</button>'+render(tpl,data)+'</body>');
  await p.evaluate(labels=>{
   window.M={cfg:{sesskey:'fake',wwwroot:''},util:{get_string:(k,c,a)=>(labels[k]||k).replace('{$a}',a)}};
   window.define=(_,fn)=>window.board=fn({},{},{});
   window.posted=[];
   window.fetch=async(url,opts)=>{posted.push([...opts.body]);return {ok:true,text:async()=>JSON.stringify({status:false,message:'retry'})}};
  },labels);
  await p.addScriptTag({content:read('amd/build/board.min.js')});
  await p.evaluate(()=>window.board.init(9,10,0,0));
  await p.evaluate(()=>document.querySelector('.btn-open-modal').click());
  assert.equal(await p.isVisible('#kb-create-people'),false);
  await p.fill('#card-title-input','Test');await p.fill('#card-duedate-input','2035-05-02T12:00');
  await p.selectOption('#kb-assign-group','44');
  assert.match(await p.innerText('[data-summary="44"]'),/User 7/);
  assert.equal(await p.locator('[data-groups]:visible').count(),2);
  await p.check('[data-all]');
  assert.equal(await p.innerText('[data-tally]'),'2/2');
  await p.selectOption('#kb-assign-group','45');
  assert.equal(await p.locator('[data-groups] input:checked').count(),0);
  assert.ok(await p.innerText('[data-cleared]'));
  await p.click('label[for="assignee-9"]');
  await p.click('#btn-submit-card');
  const first=await p.evaluate(()=>Object.fromEntries(posted[0]));
  assert.equal(first['targets[45]'],'v45');assert.equal(first['assignees[]'],'9');
  assert.equal(first.assignmentmode,'people');
  await p.selectOption('#kb-assign-mode','whole');
  await p.selectOption('#kb-assign-group','46');
  await p.click('#btn-submit-card');assert.equal(await p.evaluate(()=>posted.length),1);
  await p.selectOption('#kb-assign-group','44');await p.click('#btn-submit-card');
  assert.equal(await p.evaluate(()=>Object.fromEntries(posted[1]).assignmentmode),'whole');
  await p.selectOption('#kb-assign-mode','bulk');await p.check('[data-select-all]');
  assert.equal(await p.locator('input[data-version]:checked').count(),2);
  assert.match(await p.innerText('[data-preview]'),/2/);
  assert.equal(await p.evaluate(()=>document.querySelector('#kb-targets').scrollWidth<=document.querySelector('#kb-targets').clientWidth+1),true);
  await p.evaluate(()=>{const b=document.querySelector('#btn-submit-card');b.click();b.click()});
  assert.equal(await p.evaluate(()=>posted.length),3);
  await p.click('#btn-submit-card');
  const posts=await p.evaluate(()=>posted.map(v=>Object.fromEntries(v)));
  assert.equal(posts[2].targetcount,'2');assert.equal(posts[2].assignmentmode,'bulk');assert.equal(posts[2]['targets[44]'],'v44');
  assert.equal(posts[2]['targets[45]'],'v45');assert.equal(posts[2]['assignees[]'],undefined);
  assert.match(posts[2].requestid,/^[a-f0-9]{24}$/);assert.equal(posts[2].requestid,posts[3].requestid);
  assert.deepEqual(errors,[]);
  console.log('PASS '+width+'px: picker, reset, individual, whole, no leader, bulk preview, payload, double-click and retry');
  await p.close();
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1})
