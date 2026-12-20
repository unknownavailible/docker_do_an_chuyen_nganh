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
const demo=JSON.parse(read('tests/fixtures/demo56.json'));
const person=id=>demo.users.find(u=>u.id===id).name;
const people=demo.teams.slice(0,2).flatMap(t=>t.members.map(id=>({id,fullname:person(id),picker_groups:t.id})));
const targets=demo.teams.slice(0,2).map(t=>({...t,count:2,leadername:person(t.leader),version:'v'+t.id}));
const tpl=board.slice(0,board.indexOf('<div class="modal fade" id="kb-info"')).replace(/{{> mod_kanban\/(\w+)}}/g,(_,k)=>k==='setup_guide'?'':read('templates/'+k+'.mustache'));
const base='<style>*{box-sizing:border-box}body{margin:0;font:15px Arial}.modal,.d-none,[hidden]{display:none!important}.modal.show{display:block!important;position:fixed;inset:0;overflow:auto;z-index:1050}.modal-content{display:flex;flex-direction:column;background:white}.modal-header,.modal-footer{display:flex;flex-wrap:wrap;justify-content:space-between}.btn{padding:6px}.form-control,.form-select{width:100%}.d-flex{display:flex}.d-block{display:block}.mb-3{margin-bottom:1rem}.form-label{display:block}.text-truncate{overflow:hidden}.badge{white-space:nowrap}'+read('styles.css')+'</style>';
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
 try{
 for(const lang of ['vi','en']){
 labels=Object.fromEntries([...read('lang/'+lang+'/kanban.php').matchAll(/\$string\['([^']+)'\]\s*=\s*'([^']*)'/g)].map(m=>[m[1],m[2]]));
 for(const width of [1200,375,320]){
  const p=await browser.newPage({viewport:{width,height:width===320?568:820}});
  p.setDefaultTimeout(3000);
  const errors=[];p.on('pageerror',e=>errors.push(e.message));
  await p.route('**/*',r=>r.abort());
  const cards=demo.cards.filter(x=>x.board===10).map(x=>({...x,title:(lang==='vi'?x.title:x.en)+' '+ 'W'.repeat(145),title_raw:x.title,groupid:x.group,assignee_names:person(x.owner),assignee_ids:x.owner,workflow_state:x.state,filterstate:x.state,can_edit_task:true,is_revision:x.state==='revision',is_overdue:x.hours<0,priority:'high',priority_high:true,duedate_raw:1893456000,timemodified_raw:44}));
  const columns=['notstarted','inprogress','review','completed'].map((key,i)=>{
    const list=cards.filter(c=>(c.state==='revision'?'inprogress':c.state)===key);
    return {id:i+1,title:labels['workflow_'+key],statekey:key,allow_add:!i,reviewqueue:i===2,cards:list,has_cards:!!list.length};
  });
  const d={columns,createpicker:true,targets,bulk:true,assignee_members:people,can_manage:true,can_update_progress:true,can_view_contribution:true,can_confirm_any:true,show_group_members:true,has_group_members:true,groupmembers:[{fullname:'A'.repeat(180)}],currentgroupname:'Mây',has_final_submission_access:true,can_submit_final:true,final_submission_actions:[{groupid:45,is_complete:true,label:labels.finalsubmission_submit}],has_final_submission_files:true,final_submission_files:[{groupname:'Sóng',submitted:true,files:[{filename:demo.receipt.filename}]}]};
  const page=render(tpl,d);
  await p.setContent(base+'<body class="path-mod-kanban"><main id="region-main">'+page+'</main></body>');
  await p.evaluate(labels=>{
    window.M={cfg:{sesskey:'fake',wwwroot:''},util:{get_string:(k,c,a)=>(labels[k]||k).replace('{$a}',a)}};
    window.posted=[];
    window.define=(_,fn)=>window.board=fn({call:()=>[{done(cb){cb({modified:44,comments:[],history:[],files:[],subtasks:[],assignees:[],members:[],activities:[],adjusthistory:[],readyforreview:true});return this},fail(){return this}}]},{exception:e=>{throw e}},{canManageMemberWork:()=>false});
    window.fetch=async(url,opts)=>{posted.push(Object.fromEntries(opts.body));throw new TypeError('offline')};
  },labels);
  await p.addScriptTag({content:read('amd/build/board.min.js')});
  await p.evaluate(()=>window.board.init(9,10,0,0));
  const active=async sel=>assert(await p.locator(sel).first().evaluate(el=>el===document.activeElement),sel+' actual '+await p.evaluate(()=>document.activeElement.outerHTML.slice(0,100)));
  const fits=async sel=>assert(await p.locator(sel).evaluateAll(ns=>ns.length>0&&ns.every(n=>n.scrollWidth<=n.clientWidth+2)),sel+' overflow '+width);
  assert.equal(await p.locator('.kanban-card').count(),4);
  await fits('.kanban-card');
  assert.match(await p.innerText('.kanban-final-submission-files'),/Song-report.pdf/);
  await p.fill('#kanban-search-input','not-found-1000');assert.equal(await p.locator('.kanban-card:visible').count(),0);
  await p.click('#kb-clear-filters');assert.equal(await p.locator('.kanban-card:visible').count(),4);
  for(const [trigger,focus,dialog] of [['.btn-view-group-members','#group-members-modal .btn-close','#group-members-modal'],['.btn-open-final-submission','#final-submission-files','#modalFinalSubmission'],['.btn-edit-card','#edit-card-title-input','#modalEditCard'],['.kanban-card','#modalCardDetail .btn-close','#modalCardDetail'],['.btn-open-modal','#card-title-input','#modalAddCard']]){
   const button=p.locator(trigger).first();
   await button.press('Enter');await active(focus);
   if(dialog==='#group-members-modal')await fits(dialog+' .list-group-item');
   const start=p.locator(dialog+' .btn-close').first();await start.focus();await p.keyboard.press('Shift+Tab');
   assert(await p.locator(dialog).evaluate(el=>el.contains(document.activeElement)&&!document.activeElement.matches('.btn-close')),dialog+' reverse tab');
   await p.keyboard.press('Tab');await active(dialog+' .btn-close');
   await p.keyboard.press('Escape');await active(trigger);
   assert.equal(await p.getAttribute(dialog,'aria-hidden'),'true');
  }
  await p.locator('.btn-open-modal').first().press('Enter');
  await p.fill('#card-title-input','Demo');await p.fill('#card-duedate-input','2035-05-02T12:00');
  await p.selectOption('#kb-assign-group','44');await p.click('label[for="assignee-3"]');
  await fits('#modalAddCard .modal-footer');
  for(let i=0;i<2;i++){
    await p.locator('#btn-submit-card').press('Enter');
    await p.waitForSelector('#card-error-alert:visible');
    await active('#card-error-alert');
    assert.equal(await p.innerText('#card-error-alert'),labels.retryconnection);
    assert.equal(await p.inputValue('#card-title-input'),'Demo');
    assert(await p.isChecked('#assignee-3'));assert(await p.isEnabled('#btn-submit-card'));
  }
  const sent=await p.evaluate(()=>posted);assert.equal(sent.length,2);assert(sent[0].requestid);assert.equal(sent[0].requestid,sent[1].requestid);
  assert.deepEqual(errors,[]);
  console.log('PASS '+lang+' '+width+'px: 5 dialogs, keyboard, focus, long names, empty results, final receipt, offline retry');
  await p.close();
 }
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});