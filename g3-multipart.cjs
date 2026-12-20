// Real multipart parsing and is_uploaded_file, with an isolated Moodle fixture.
const fs=require('fs'),os=require('os'),path=require('path'),cp=require('child_process'),assert=require('assert/strict');
const root=fs.mkdtempSync(path.join(os.tmpdir(),'kanban-g3-')),dir=path.join(root,'mod','kanban');
fs.mkdirSync(dir,{recursive:true});
const plugin=path.resolve('plugins/mod_kanban').replaceAll('\\','/');
const read=p=>fs.readFileSync(p,'utf8').replaceAll('\r\n','\n');
const base=read('g2-workflow-smoke.php').replace("if(PHP_SAPI!=='cli')exit;","if(PHP_SAPI!=='cgi-fcgi')exit;")
.replace("__DIR__.'/plugins/mod_kanban'","'"+plugin+"'")
.replace('class moodle_exception extends Exception {function __construct($key,...$a){','class moodle_exception extends Exception {public $errorcode;function __construct($key,...$a){$this->errorcode=$key;');
const smoke=read('g3-smoke.php');
fs.writeFileSync(path.join(root,'fixture.php'),base);
fs.writeFileSync(path.join(root,'config.php'),smoke.slice(0,smoke.indexOf('actor(1);')).replace("if (PHP_SAPI !== 'cli') exit;","if (PHP_SAPI !== 'cgi-fcgi') exit;").replace('/g2-workflow-smoke.php','/fixture.php')+
"define('PARAM_FILE',1);function required_param($name,$type){return $_POST[$name];}function clean_param($value,$type){return $value;}function require_sesskey(){}function get_max_upload_file_size(...$a){return 120;}"+
"$CFG=(object)['maxbytes'=>120];$scenario=getenv('CASE_ID');$storage=new FakeFiles;"+
"$id=task(1);$DB->set_field('kanban_cards','workflow_state',$scenario==='waiting'?'review':'completed',['id'=>$id]);"+
"$DB->set_field('kanban_cards','submittedtime',time()-30,['id'=>$id]);"+
"$config['schedule_10']=json_encode(['pending'=>true,'assignment'=>$scenario==='assignment']);"+
"if($scenario==='closed')$DB->set_field('kanban','boarddeadline',time()-1,['id'=>10]);actor($scenario==='member'?3:2);");
fs.writeFileSync(path.join(dir,'lib.php'),"<?php require_once '"+plugin+"/lib.php';");
const endpoint=path.join(dir,'upload_final_submission.php');
fs.copyFileSync(plugin+'/upload_final_submission.php',endpoint);
const pdf='%PDF-1.7\nContent\n%%EOF';
for(const [id,group,files,expected] of [
 ['multi',44,[pdf,pdf],'finalsubmission_success'],['waiting',44,[pdf],'finalpendingupload'],
 ['wrong',44,[pdf,'fake pdf'],'finalsubmission_invalidtype'],['large',44,[pdf,pdf+' '.repeat(90)],'finaltoolarge'],
 ['closed',44,[pdf],'boardclosed'],['member',44,[pdf],'finalsubmission_denied'],
 ['cross',45,[pdf],'finalsubmission_denied'],['assignment',44,[pdf],'finalsubmission_denied']]){
 const boundary='kanbanfixture';
 const field=(name,v)=>'--'+boundary+'\r\nContent-Disposition: form-data; name="'+name+'"\r\n\r\n'+v+'\r\n';
 const input=field('cmid',9)+field('groupid',group)+files.map(d=>'--'+boundary+'\r\nContent-Disposition: form-data; name="finalfiles[]"; filename="report.pdf"\r\nContent-Type: application/pdf\r\n\r\n'+d+'\r\n').join('')+'--'+boundary+'--\r\n';
 const response=cp.spawnSync('php-cgi.exe',['-d','extension=php_pdo_sqlite.dll','-d','display_errors=1'],{input,encoding:'utf8',windowsHide:true,env:{...process.env,CASE_ID:id,REQUEST_METHOD:'POST',REDIRECT_STATUS:'200',SCRIPT_FILENAME:endpoint,SCRIPT_NAME:'/mod/kanban/upload_final_submission.php',CONTENT_TYPE:'multipart/form-data; boundary='+boundary,CONTENT_LENGTH:String(Buffer.byteLength(input))}});
 try{
 const data=JSON.parse(response.stdout.split(/\r?\n\r?\n/).slice(1).join('\n'));
 assert.equal(data.message,expected);
 assert.equal(data.status,['multi','waiting'].includes(id));
 if(data.status)assert.equal(data.count,files.length);
 console.log('PASS multipart '+id);
 }catch(e){console.error(response.stderr,response.stdout);throw e;}
}
