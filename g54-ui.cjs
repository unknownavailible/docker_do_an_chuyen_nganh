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
  const people=[{id:7,name:'Đỗ An'},{id:17,name:'Đỗ An'},{id:8,name:'Hà'}];
  const cards=[
   {id:1,title_raw:'Đề án',assignee_ids:'8,7',assignee_names:'Hà, Đỗ An',priority:'high',filterstate:'revision',due_day:'2026-12-20',is_mine:true,is_due_soon:true},
   {id:2,title_raw:'Essay',assignee_ids:'17',assignee_names:'Đỗ An',priority:'low',filterstate:'review',due_day:'2026-12-21'},
   {id:3,title_raw:'Plan',description_raw:'Lập trình',filterstate:'inprogress',priority:'medium',is_unassigned:true,is_overdue:true,due_day:'2026-12-19'},
   {id:4,title_raw:'Later',filterstate:'notstarted',is_unassigned:true}
  ];
  Object.assign(d,{can_manage:true,showfilterscope:true,currentgroupname:'Alpha',filterpeople:people,columns:cards.map((c,i)=>({id:i+1,title:c.filterstate,cards:[c]}))});
  const layout=read('templates/navigation.mustache').replace('{{{groupmenu}}}','<select id="scope"><option value="44">Alpha</option></select>')+board.slice(0,board.indexOf('{{#pickdelivery}}'))+'</div>';
  await p.setContent(css+'<body class="path-mod-kanban"><main id="region-main">'+render(layout,d)+'</main></body>');
  await p.evaluate(labels=>{
   window.M={cfg:{sesskey:'fake',wwwroot:''},util:{get_string:(k,m,a)=>(labels[k]||k).replace('{$a}',String(a))}};
   window.posted=[];
   window.define=(_,fn)=>window.board=fn({call:([r])=>{posted.push(r);return [{done(){return this},fail(){}}]}},{},{});
  },labels);
  await p.addScriptTag({content:read('amd/build/board.min.js')});
  await p.evaluate(()=>window.board.init(9,10,0,44));
  const check=async ids=>{
    assert.deepEqual(await p.locator('.kanban-card:visible').evaluateAll(ns=>ns.map(n=>Number(n.dataset.cardid))),ids);
    assert.equal(await p.textContent('#kanban-filter-status'),labels.visiblecards.replace('{$a}',String(ids.length)));
  };
  const field=k=>p.locator('[data-kb-filter="'+k+'"]'),search=p.locator('#kanban-search-input'),quick=k=>p.click('[data-kanban-filter="'+k+'"]');
  await check([1,2,3,4]);
  await search.fill('  DO AN ');await check([1,2]);
  await search.fill('lap trinh');await check([3]);
  await search.fill('de an');await check([1]);
  await search.fill('');await p.click('.kb-advanced summary');
  assert(await p.evaluate(()=>document.querySelector('.kanban-toolbar').scrollWidth<=document.querySelector('.kanban-toolbar').clientWidth+1));
  await field('person').selectOption('7');await check([1]);
  await field('state').selectOption('review');await check([]);
  await field('state').selectOption('revision');await field('priority').selectOption('low');await check([]);
  await field('priority').selectOption('high');await check([1]);
  await field('from').fill('2026-12-20');await field('to').fill('2026-12-20');await check([1]);
  assert.equal(await p.textContent('#kb-filter-count'),'(5)');
  await quick('overdue');await check([]);
  await quick('mine');await check([1]);
  await field('to').fill('2026-12-18');await check([]);
  assert(await p.isVisible('#kb-date-error'));
  await p.click('#kb-clear-filters');await check([1,2,3,4]);
  assert(!await p.isVisible('#kb-date-error'));assert.equal(await p.inputValue('#scope'),'44');
  assert(await search.evaluate(e=>document.activeElement===e));
  await field('to').fill('2026-12-20');await check([1,3]);
  await field('to').fill('');await field('from').fill('2026-12-20');await check([1,2]);
  await p.click('#kb-clear-filters');
  await quick('unassigned');await check([3,4]);await quick('soon');await check([1]);await quick('overdue');await check([3]);
  assert.deepEqual(errors,[]);assert.equal(await p.evaluate(()=>posted.length),0);
  console.log('PASS '+lang+' '+width+'px combined filters, dates, search, scope, reset, count');
  await p.close();
 }
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
