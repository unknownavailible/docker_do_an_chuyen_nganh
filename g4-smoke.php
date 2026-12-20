<?php
namespace mod_kanban\external {function kanban_notify_contribution_adjustment(...$args){}}
namespace {
define('G4_FIXTURE',true);
require __DIR__.'/g3-smoke.php';
use mod_kanban\external\card_api as API;
use mod_kanban\local\contribution\ledger as Ledger;
use mod_kanban\local\contribution\report_table as Report;
use mod_kanban\local\contribution\exporter as Export;
class core_text {
    static function strlen($s){return mb_strlen($s);}
    static function substr(...$args){return mb_substr(...$args);}
}
foreach(['ledger','report_table','exporter'] as $class)require "$dir/classes/local/contribution/$class.php";
foreach(explode(' ','firstname lastname middlename firstnamephonetic lastnamephonetic alternatename') as $field)$DB->exec("ALTER TABLE user ADD COLUMN $field TEXT");
$DB->exec("INSERT INTO user(id,deleted,name) VALUES(1,0,'Teacher'),(3,0,'Lê Tâm'),(4,0,'Other'),(5,0,'Last');
    UPDATE user SET firstname=name;
    CREATE TABLE files(id INTEGER PRIMARY KEY,contextid INT,component TEXT,filearea TEXT,itemid INT,filename TEXT)");
foreach(file("$dir/lang/vi/kanban.php") as $line){
    if(preg_match("/^\\x24string\\['(g4[a-z]+)'\\] = '(.*)';/",trim($line),$matches))$GLOBALS['g4strings'][$matches[1]]=$matches[2];
}
function data($actor=1,$group=44,$personal=false,$archive=false){global $cm;actor($actor);return Ledger::load($cm,board(),$group,$personal,$archive);}
class block_base {}
class html_writer {
    static function link($url,$label){return '<a href="'.(is_string($url)?$url:$url->out()).'">'.$label.'</a>';}
    static function div($label,...$args){return '<div>'.$label.'</div>';}
    static function tag($tag,$label,...$args){return "<$tag>$label</$tag>";}
}
function s($v){return htmlspecialchars($v);}
require __DIR__.'/plugins/block_buttonkb/block_buttonkb.php';
function panel($id){
    actor($id);
    $method=new ReflectionMethod(block_buttonkb::class,'personal_work');
    return $method->invoke(new block_buttonkb,[(object)['id'=>2,'fullname'=>'Khóa học']]);
}
$DB->set_field('kanban','name','Hoạt động',['id'=>10]);
$rows=[];
foreach([[5,5],[5,2],[5],[3]] as $u=>$weights)foreach($weights as $val){
    $rows[]=['gid'=>44,'uid'=>$u+2,'done'=>true,'weight'=>$val,'cardid'=>2,'childid'=>count($rows)+1,
      'sent'=>100,'due'=>100,'returns'=>0,'state'=>'accepted'];
}
$rows[]=$rows[0];
ok(array_column(Ledger::totals($rows)[44],'share')===[40.0,28.0,20.0,12.0],'10/7/5/3 and duplicate');
ok(data()['stats'][44][2]['share']===null,'no denominator');
$r=task(1);actor(2);
API::move_card($r,2,9,0,card($r)->timemodified);
denied(fn()=>API::save_subtask($r,9,0,'Bad',3,'',0,0,4),'invalid weight');
$s=API::save_subtask($r,9,0,'=Bài <mới>',3,'',0,0,2)['id'];
API::save_subtask($r,9,$s,'=Bài <mới>',3,'',0,0,5);
$own=API::save_subtask($r,9,0,'Leader',2,'',0,0,3)['id'];
ok(!data()['rows'],'private teacher pending hidden');
ok(count(data(3,44,true)['rows'])===1,'personal own only');
ok(!data(4,44,true)['rows'],'different group');
denied(fn()=>data(3),'staff access');
actor(3); API::submit_member_work($s,9,'First');
$queue=data(2,44,true);
ok(count(array_filter($queue['rows'],fn($x)=>$x['queue']))===1 && $queue['stats'][44][2]['count']===1,'review queue excluded from count');
[$n,$html]=panel(3);
ok($n===1&&str_contains($html,'boardleader')&&str_contains($html,'subtaskid='.$s)&&!str_contains($html,' / Leader'),'ButtonKB owner and reviewer');
ok(panel(4)[0]===0&&panel(4)[1]===''&&panel(1)[0]===0,'ButtonKB cross-group and teacher isolation');
[$n,$html]=panel(2);
ok($n===1&&str_contains($html,get_string('g4reviewer'))&&str_contains($html,'&lt;mới&gt;'),'ButtonKB leader queue and escaping');
denied(fn()=>API::save_subtask($r,9,$s,'Edit',3,'',0,0,1),'locked weight');
API::review_member_work($s,9,'revision','Chi tiết');
ok(str_contains(panel(3)[1],get_string('g4revision')),'ButtonKB revisions');
actor(3); API::submit_member_work($s,9,'Second');
actor(2); API::review_member_work($s,9,'accepted','Tốt',0,'Đủ minh chứng');
$DB->insert_record('files',['contextid'=>99,'component'=>'mod_kanban','filearea'=>'member_work_submission','itemid'=>$s,'filename'=>'Báo cáo.pdf']);
$DB->set_field('kanban','sharedwork',1,['id'=>10]);
$data=data();$row=$data['rows'][0];$stats=$data['stats'][44][3];
ok($row['weight']===5 && str_contains($row['changes'],'2 → 5'),'weight history');
ok($row['returns']===1&&$row['attempts']===2&&$stats['count']===1&&$stats['done']===1,'resubmission, no parent duplication');
ok($row['feedback']==='Chi tiết · Tốt'&&$row['quality']==='Đủ minh chứng'&&$row['files']==='Báo cáo.pdf','feedback assessment and file');
ok($stats['share']===100.0&&$stats['ontime']===1,'approved and timely');
$values=[['userid'=>2,'percent'=>40],['userid'=>3,'percent'=>60],['userid'=>5,'percent'=>0]];
actor(2);denied(fn()=>API::set_contribution_adjust($r,9,$values,'Reason'),'leader cannot adjust');
actor(1);denied(fn()=>API::set_contribution_adjust($r,9,$values,' '),'reason required');
API::set_contribution_adjust($r,9,$values,'Lần một');
API::set_contribution_adjust($r,9,[['userid'=>2,'percent'=>30],['userid'=>3,'percent'=>70],['userid'=>5,'percent'=>0]],'Bổ sung');
$data=data();$change=$data['history'][4];
ok($change->before==60&&$change->percent==70&&$change->note==='Bổ sung'&&$change->setby==1,'audit before after reason actor');
ok($data['stats'][44][3]['share']===100.0,'separate adjustments');
$sections=Report::build($data,3,'done',false);
ok(count($sections[0]['rows'])===1&&count($sections[1]['rows'])===1&&count($sections[2]['rows'])===2,'person and state filter');
ok(count(Report::build(data(3,44,true),0,'all',true))===2,'no personal audit');
file_put_contents(__DIR__.'/g4-rows.json',json_encode($sections,JSON_THROW_ON_ERROR));
$html=Export::html(['Tiếng Việt'],$sections[1]);
ok($sections[1]['title']==='Minh chứng','Vietnamese labels');
ok(str_contains($html,'Bài &lt;mới&gt;')&&str_contains($html,'Báo cáo.pdf'),'PDF input escaped');
$path=__DIR__.'/g4-test.xlsx';Export::xlsx($path,['Tiếng Việt'],$sections);
$z=new ZipArchive();$z->open($path);
for($i=0;$i<$z->numFiles;$i++)if(!simplexml_load_string($z->getFromIndex($i)))throw new Exception('xml');
$xml=$z->getFromName('xl/worksheets/sheet2.xml');
ok(str_contains($xml,'Báo cáo.pdf')&&str_contains($xml,'=Bài &lt;mới&gt;')&&!str_contains($xml,'<f>'),'Excel XML, Unicode and formula safety');$z->close();
$DB->exec("UPDATE groups_members SET groupid=45 WHERE userid=3");
ok(data()['stats'][44][3]['earned']===5&&data(1,45)['stats'][45][3]['earned']===0,'former member keeps credit in original group');
$DB->exec("UPDATE kanban_card_subtasks SET status='revision' WHERE id=$s");
ok(data()['stats'][44][3]['share']===null,'reopened item removes points');
$DB->exec("UPDATE kanban_cards SET workflow_state='archived' WHERE id=$r");
ok(!data()['rows']&&count(data(1,44,false,true)['rows'])===2,'archive isolated');
ok(Ledger::due_state('review',1,2)===''&&Ledger::due_state('revision',1,2)==='late'&&Ledger::due_state('inprogress',2,1)==='soon','deadline states');
}
