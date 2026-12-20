const {chromium}=require('playwright'),fs=require('fs'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync('plugins/mod_kanban/'+f,'utf8');
const labels=Object.fromEntries([...read('lang/vi/kanban.php').matchAll(/\$string\['([^']+)'\]\s*=\s*'([^']*)'/g)].map(m=>[m[1],m[2]]));
function render(s,data){
  return s.replace(/{{#str}}([^,]+).*?{{\/str}}/g,(_,k)=>labels[k]||k)
    .replace(/{{([#^])(\w+)}}([\s\S]*?){{\/\2}}/g,(_,op,k,body)=>{
       const val=data[k],yes=Array.isArray(val)?val.length:!!val;
       if(op==='^')return yes?'':render(body,data);
       return !yes?'':Array.isArray(val)?val.map(x=>render(body,{...data,...x})).join(''):render(body,typeof val==='object'?{...data,...val}:data);
    }).replace(/{{([\w.]+)}}/g,(_,k)=>k.split('.').reduce((o,k)=>o?.[k],data)??'');
}
const board=read('templates/board.mustache');

const tpl=board.slice(board.indexOf('{{#delivery}}'),board.indexOf('{{/has_final_submission_access}}')+31);
(async()=>{
 const browser=await chromium.launch({headless:true, executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
 try{
 for(const width of [1200,375]){
  const p=await browser.newPage({viewport:{width,height:820}});
  p.setDefaultTimeout(6500);
  const errors=[];p.on('pageerror',e=>{errors.push(e.message);console.error(e.message)});
  await p.route('**/*',r=>r.abort());

  const delivery={zone:'Asia/Ho_Chi_Minh',due:'23:59',close:'00:00',registration:'01/09',window:'Open',pending:true,receipt:'Waiting',limit:'8 MB',items:[{title:'Task A',url:'#task',owner:'Teacher'}]};
  const local={delivery,can_submit_final:true,has_final_submission_access:true,final_submission_actions:[{groupid:44,is_complete:true,label:'Send'}]};
  const body=data=>'<style>*{box-sizing:border-box}body{margin:0}.d-none,.modal{display:none}.modal.show{display:block}input,select{max-width:100%}label{display:block}'+read('styles.css')+'</style><body class="path-mod-kanban">'+data+'</body>';
  await p.setContent(body(render(tpl,local)));
  await p.evaluate(labels=>{
    window.M={cfg:{sesskey:'fake',wwwroot:''},util:{get_string:k=>labels[k]||k}};
    window.define=(_,fn)=>window.board=fn({},{},{});
    window.fetch=async(url,opts)=>{window.posted=[opts.body.get('groupid'),opts.body.getAll('finalfiles[]').length];return {ok:false,json:async()=>({status:false,message:'Rejected'})}};
  },labels);
  await p.addScriptTag({content:read('amd/build/board.min.js')});
  await p.evaluate(()=>window.board.init(9,10,0,44));
  assert.match(await p.innerText('body'),/Asia\/Ho_Chi_Minh/);
  assert.equal(await p.getAttribute('a[href="#task"]','href'),'#task');
  await p.click('.btn-open-final-submission');
  assert.match(await p.getAttribute('#final-submission-files','accept'),/\.pdf/);
  await p.setInputFiles('#final-submission-files',[1,2].map(i=>({name:'r'+i+'.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\n%%EOF')})));
  await p.click('#btn-submit-final-files');
  assert.deepEqual(await p.evaluate(()=>posted),['44',2]);
  assert.equal(await p.textContent('#final-submission-message'),'Rejected');
  assert.equal(await p.isEnabled('#btn-submit-final-files'),true);
  const official={officialassignment:true,delivery:{...delivery,assignment:true,destination:{status:'Unconfirmed',url:'/mod/assign/view.php?id=21'}},has_final_submission_files:true,final_submission_files:[{groupname:'Group A',submitted:true,files:[{filename:'old.pdf',url:'#old'}]}]};
  await p.setContent(body(render(tpl,official)));
  assert.equal(await p.locator('.btn-open-final-submission').count(),0);
  assert.equal(await p.locator('a[href="/mod/assign/view.php?id=21"]').count(),1);
  assert.match(await p.innerText('body'),/Unconfirmed/);
  assert.match(await p.innerText('body'),/old.pdf/);
  assert.equal(await p.locator('.kanban-final-submission-files .text-success.ms-2').count(),0);
  const team=read('templates/team.mustache');
  await p.setContent(body(render(team,{id:9,deadline:true,hasgroups:true,version:1,dates:['deadline','registration','due'].map(name=>({name,label:name})),options:[{name:'late',checked:true}],targets:[{id:44,name:'A'}]})));
  assert.equal(await p.locator('form').count(),2);
  assert.equal(await p.locator('input[type=datetime-local]').count(),5);
  assert.equal(await p.locator('input[name=late]').isChecked(),true);
  assert.equal(await p.evaluate(()=>document.querySelector('form:last-of-type').checkValidity()),false);
  assert.deepEqual(errors,[]);
  console.log('PASS '+width+'px: deadlines, extension form, PDF batch, retry and Assignment history');
  await p.close();
 }
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
