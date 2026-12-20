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
const nav=JSON.parse(fs.readFileSync('g53-data.json','utf8'));
const lanes=board.slice(board.indexOf('<div class="kanban-board"'),board.indexOf('{{#pickdelivery}}'));
const modal=board.slice(board.indexOf('<div class="modal fade" id="modalColumn"'),board.indexOf('{{/can_manage_columns}}',board.indexOf('id="modalColumn"')));
const cols=[{id:1,allow_add:true,title:'Chưa bắt đầu',edittitle:'To Do',editdescription:'Lớp A & B'},{id:2,title:'Sprint',removable:true},{reviewqueue:true,title:'Review'},{id:3,title:'Done'}];
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
 try{
 for(const lang of ['vi','en']){
 labels=Object.fromEntries([...read('lang/'+lang+'/kanban.php').matchAll(/\$string\['([^']+)'\]\s*=\s*'([^']*)'/g)].map(m=>[m[1],m[2]]));
 for(const width of [1200,375]){
  const p=await browser.newPage({viewport:{width,height:820}});
  p.setDefaultTimeout(3000);
  const errors=[];p.on('pageerror',e=>errors.push(e.message));
  const d={...data,...nav,teamtitle:labels.boardteam,can_assign:true,first_column_id:1,can_manage_columns:true,can_view_dashboard:true,teacher_dashboard_url:'/overview',columnorder:'1,9,2,3',columns:cols};
  const css='<style>*{box-sizing:border-box}.modal,.d-none,[hidden]{display:none!important}.modal.show{display:block!important;position:fixed;inset:0;z-index:1000;background:white}.d-flex{display:flex}.form-control{width:100%}'+read('styles.css')+'</style>';
  const layout=read('templates/navigation.mustache').replace('{{{groupmenu}}}','')+lanes;
  await p.setContent(css+render(layout,d));
  assert(!await p.locator('.kb-rail').isVisible());
  await p.setContent(css+'<body class="path-mod-kanban"><main id="region-main">'+render(layout+modal+tpl,d)+'</main></body>');
  assert.equal(await p.locator('.kb-rail').isVisible(),width>=1100);
  await p.evaluate(labels=>{
   window.M={cfg:{sesskey:'fake',wwwroot:''},util:{get_string:k=>labels[k]||k}};
   window.posted=[];
   window.define=(_,fn)=>window.board=fn({call:([r])=>{posted.push(r);return [{done(){return this},fail(){}}]}},{},{});
  },labels);
  await p.addScriptTag({content:read('amd/build/board.min.js')});
  await p.evaluate(()=>window.board.init(9,10,0,44));
  assert.deepEqual(await p.locator('.kb-tabs a').evaluateAll(nodes=>nodes.map(a=>a.textContent.trim())),[labels.kb_board,labels.boardteam,labels.kb_dashboard,labels.teacher_overview,labels.courseindexlink]);
  assert.equal(await p.locator('#modalAddCard').count(),1);
  assert.equal(await p.locator('.btn-open-modal').count(),2);
  for (const trigger of await p.locator('.btn-open-modal').all()){
    await trigger.click();
    assert.equal(await p.inputValue('#card-column-id'),'1');
    assert(await p.locator('#card-title-input').evaluate(el=>el===document.activeElement));
    await p.keyboard.press('Escape');
    assert(await trigger.evaluate(el=>el===document.activeElement));
  }
  const toggles=p.locator('.kb-column-toggle');
  assert.equal(await toggles.count(),3);
  assert.equal(await p.locator('.kb-review .kb-column-actions').count(),0);
  await toggles.first().press('Enter');
  assert(await p.locator('#kb-actions-1 [data-direction="-1"]').isDisabled());
  assert.equal(await p.locator('#kb-actions-1 .btn-delete-column').count(),0);
  await p.keyboard.press('Tab');
  assert(await p.locator('#kb-actions-1 .btn-edit-column').evaluate(el=>el===document.activeElement));
  await p.keyboard.press('Enter');
  assert.equal(await p.inputValue('#column-title-input'),'To Do');
  assert.equal(await p.inputValue('#column-description-input'),'Lớp A & B');
  await p.keyboard.press('Escape');
  assert(await toggles.first().evaluate(el=>el===document.activeElement));
  await toggles.nth(1).click();
  assert(await p.locator('#kb-actions-2 .btn-delete-column').isVisible());
  await toggles.last().click();
  assert(!await p.locator('#kb-actions-2').isVisible());
  assert(await p.locator('#kb-actions-3 [data-direction="1"]').isDisabled());
  await p.keyboard.press('Escape');
  await toggles.first().click();
  await p.locator('#kb-actions-1 [data-direction="1"]').click();
  assert.deepEqual(await p.evaluate(()=>posted[0].args.columnids),[2,9,1,3]);
  await p.setContent(css+render(layout,{...d,can_view_dashboard:false,can_manage_columns:false,can_assign:false,columns:[{id:1}]}));
  assert.equal(await p.locator('.kb-column-toggle,.btn-open-modal,.kb-tabs a[href*=dashboard],.kb-tabs a[href*=overview]').count(),0);
  assert.equal(await p.locator('.kb-tabs a[href$="/my/courses.php"]').count(),1);
  assert.deepEqual(errors,[]);
  console.log('PASS '+lang+' '+width+'px navigation, shared form, keyboard, edit, order, role restrictions');
  await p.close();
 }
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
