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

const tpl=board.slice(board.indexOf('<div class="modal fade kb-dialog" id="modalCardDetail"'));
const data={can_update_progress:true,can_confirm_any:true,can_view_contribution:true};
(async()=>{
 const browser=await chromium.launch({headless:true, executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
 try{
 for(const width of [1200,375]){
  const p=await browser.newPage({viewport:{width,height:820}});
  p.setDefaultTimeout(6500);
  const errors=[];p.on('pageerror',e=>{errors.push(e.message);console.error(e.message)});
  await p.route('**/*',r=>r.abort());

  await p.setContent('<style>.d-none,[hidden]{display:none!important}</style><article class="kanban-card" data-cardid="3" data-duedate="1893456000" data-next="inprogress" data-workflowstate="notstarted" data-timemodifiedraw="44">Demo</article>'+render(tpl,data));
  await p.evaluate(labels=>{
    window.M={cfg:{sesskey:'fake',wwwroot:''},util:{get_string:k=>labels[k]||k}};
    window.posted=[];
    window.define=(_,fn)=>window.board=fn({call:([req])=>{
      const read=req.methodname.startsWith('mod_kanban_get');
      if(!read)posted.push(req);
      return [{done(cb){if(read)cb({modified:44,comments:[],history:[],files:[],subtasks:[],assignees:[],members:[],activities:[],adjusthistory:[],readyforreview:!window.blocked});return this},fail(cb){if(!read)cb({message:'Conflict'});return this}}]
    }},{exception:e=>{throw e}},{canManageMemberWork:()=>false});
  },labels);
  await p.addScriptTag({content:read('amd/build/board.min.js')});
  await p.evaluate(()=>window.board.init(9,10,3,44));
  const dates=await p.evaluate(()=>{
    const field=document.querySelector('#detail-subtask-duedate');
    field.value=field.max;
    const exact=field.checkValidity()&&new Date(field.value).getTime()===1893456000000;
    field.stepUp();
    field.value='2031-01-01T00:00';
    return [field.type,exact,field.validity.rangeOverflow,!!document.querySelector('[data-kanban-timezone]').textContent];
  });
  assert.deepEqual(dates,['datetime-local',true,true,true]);
  const check=async(state,next,confirm,blocked)=>p.evaluate(({state,next,confirm,blocked})=>{
    const card=document.querySelector('.kanban-card');
    window.blocked=blocked;
    Object.assign(card.dataset,{workflowstate:state,next,confirm:confirm?'1':'',reviewblocked:blocked?'1':'0'});
    card.click();
    const el=id=>document.querySelector('#detail-'+id);
    return [el('workflow-state').value,el('progress-submit').disabled,el('progress-submit').classList.contains('d-none'),el('submission-file-submit').classList.contains('d-none'),document.querySelector('.kb-decision').hidden];
  },{state,next,confirm,blocked});
  assert.deepEqual(await check('notstarted','inprogress',false,false),['inprogress',false,false,true,true]);
  assert.deepEqual(await check('inprogress','review',false,true),['review',true,false,false,true]);
  assert.deepEqual(await check('revision','review',false,false),['review',false,false,false,true]);
  await p.evaluate(()=>document.querySelector('#detail-progress-submit').click());
  assert.equal(await p.evaluate(()=>posted.at(-1).args.expectedmodified),44);
  assert.equal(await p.textContent('#detail-action-message'),'Conflict');
  assert.deepEqual(await check('review','',true,false),['',false,true,true,false]);
  await p.evaluate(()=>document.querySelector('#detail-request-revision').click());
  assert.equal(await p.evaluate(()=>posted.length),1);
  await p.evaluate(()=>{document.querySelector('#kb-review-note').value='Fix';document.querySelector('#detail-request-revision').click()});
  assert.equal(await p.evaluate(()=>posted.at(-1).args.comment),'Fix');
  assert.deepEqual(await check('archived','',false,false),['',false,true,true,true]);
  assert.deepEqual(errors,[]);
  console.log('PASS '+width+'px: start, blocked review, resubmit, conflict, revision reason, archive');
  await p.close();
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
