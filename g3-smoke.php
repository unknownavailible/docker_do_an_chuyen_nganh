<?php
// CLI only. Reuse the isolated plugin schema and Moodle stubs from G2.
if (PHP_SAPI !== 'cli') exit;
define('G3_FIXTURE', true);
require __DIR__.'/g2-workflow-smoke.php';
use mod_kanban\local\project_schedule as Schedule;
use mod_kanban\local\final_work as Work;
use mod_kanban\local\board_team as Team;
use mod_kanban\external\card_api as API;
require "$dir/classes/local/final_work.php";
function set_config($key,$value,$component){$GLOBALS['config'][$key]=$value;return true;}
function userdate($stamp){return gmdate('Y-m-d H:i',$stamp);}
function fullname($person){return $person->name??$person->firstname;}
class moodle_url {
    function __construct(private $path, private $params){}
    function out(...$a){return $this->path.'?'.http_build_query($this->params);}
    static function make_pluginfile_url(...$a){return new self('/pluginfile',[]);}
}
class FakeFile {
    function __construct(public $fields){}
    function get_source(){return $this->fields['source'];}
    function get_userid(){return $this->fields['userid'];}
    function get_timecreated(){return $this->fields['timecreated'];}
    function get_itemid(){return $this->fields['itemid'];}
    function get_filename(){return $this->fields['filename'];}
    function get_filepath(){return '/';}
}
class FakeFiles {
    public $all=[];
    function get_area_files($c,$m,$a,$g,...$args){return array_reverse(array_values($this->all[$g]??[]));}
    function file_exists($c,$m,$a,$g,$p,$name){return isset($this->all[$g][$name]);}
    function create_file_from_pathname($fields,$path){return $this->all[$fields['itemid']][$fields['filename']]=new FakeFile($fields);}
}
define('IGNORE_MISSING',0);
function get_coursemodule_from_instance(...$args){return (object)['id'=>21];}
function get_fast_modinfo($course){return new class{
    function get_instances_of($name){return [(object)['id'=>9,'instance'=>10,'course'=>2,'groupingid'=>11,'uservisible'=>true]];}
    function get_cm($id){return (object)['id'=>$id,'groupingid'=>11,'uservisible'=>true];}
};}
$DB->exec("CREATE TABLE groups(id INTEGER PRIMARY KEY,courseid INT);
    INSERT INTO groups VALUES (44,2),(45,2),(46,3);
    CREATE TABLE groupings_groups(id INTEGER PRIMARY KEY,groupingid INT, groupid INT);
    INSERT INTO groupings_groups VALUES(1,11,44),(2,11,45);
    CREATE TABLE user(id INTEGER PRIMARY KEY,deleted INT,name TEXT);
    INSERT INTO user VALUES(2,0,'Leader');
    CREATE TABLE assign(id INTEGER PRIMARY KEY,course INT,teamsubmission INT,teamsubmissiongroupingid INT,duedate INT,cutoffdate INT);
    CREATE TABLE assign_submission(id INTEGER PRIMARY KEY,assignment INT,groupid INT,userid INT,latest INT,status TEXT,timemodified INT)");
$cm=get_coursemodule_from_id();$ctx=new context_module;
function board(){return $GLOBALS['DB']->get_record('kanban',['id'=>10]);}
if(defined('G4_FIXTURE'))return;
actor(1);
$zone=new DateTimeZone('Asia/Ho_Chi_Minh');
$day=(new DateTimeImmutable('tomorrow',$zone))->format('Y-m-d');
$due=Schedule::parse($day.'T23:59',$zone);
$submit=Schedule::parse($day.'T21:00',$zone);$morning=$due+8*3600;
ok($due-$submit===10740,'21:00 to 23:59 local');
ok(Schedule::parse('',$zone)===0,'unset date');
denied(fn()=>Schedule::parse('2030-02-30T23:59',$zone),'impossible date','teamtimeerror');
denied(fn()=>Schedule::save($cm,['due'=>$due,'close'=>$submit]),'due after close','scheduleorder');
Schedule::save($cm,['due'=>$due,'registration'=>time()-1,'close'=>$due+60,'pending'=>true]);
$settings=Schedule::read(board());
ok($settings['version']===1,'saved dates');
denied(fn()=>Schedule::save($cm,['due'=>0],0),'stale schedule','error_conflict');
actor(2);
ok(Team::locked(board(),$ctx,44,true)&&!Team::locked(board(),$ctx,44),'registration independent');
denied(fn()=>Schedule::save($cm,['due'=>0]),'student edits dates');
function gate($now,$group=44){return Work::gate(board(),$group,Schedule::read(board()),$now);}
ok(!gate($submit)['allowed'],'empty group');
$i=task(2,[3]);ok(!gate($submit)['allowed'],'internal only');
$r=task(1);
ok(!gate($submit)['allowed']&&gate($submit)['items'][0]['owner']==='finalteam','unsubmitted blocker');
denied(fn()=>Schedule::save($cm,['due'=>time()+200]),'cannot shorten past task','scheduleconflict');
denied(fn()=>Schedule::save($cm,['due'=>$due+100,'close'=>$due+200],1,44,' '),'reason required','extensioninvalid');
denied(fn()=>Schedule::save($cm,['due'=>$due+100,'close'=>$due+200],1,46,'Test'),'outside course','teamdenied');
actor(2);API::update_progress($r,9,'inprogress');API::update_progress($r,9,'review','https://example.test/project');
$DB->set_field('kanban_cards','submittedtime',$submit,['id'=>$r]);
$gate=gate($submit);
ok($gate['allowed']&&$gate['pending']&&$gate['items'][0]['owner']==='finalteacher','on-time waiting');
ok(!Work::gate(board(),44,array_replace($settings,['pending'=>false]),$submit)['allowed'],'pending disabled');
ok(gate($due)['allowed']&&!gate($due+1)['allowed'],'due boundary');
ok(Work::gate(board(),44,array_replace($settings,['late'=>true]),$due+1)['allowed'],'late allowed');
ok(!Work::gate(board(),44,array_replace($settings,['late'=>true]),$due+60)['allowed'],'close boundary');
$DB->set_field('kanban_cards','submittedtime',$due+1,['id'=>$r]);
ok(!gate($due+1)['ready'],'late pending review cannot bypass');
$DB->set_field('kanban_cards','submittedtime',$submit,['id'=>$r]);
ok(kanban_can_submit_final_work(board(),$cm,44),'appointed leader');
actor(3);$DB->set_field('kanban_cards','group_leaderid',3,['id'=>$r]);
ok(!kanban_can_submit_final_work(board(),$cm,44),'representative is not leader');
$members=board();$members->finalsubmissionpolicy='members';
ok(kanban_can_submit_final_work($members,$cm,44),'members policy');
ok(!kanban_can_submit_final_work($members,$cm,45),'other group denied');
actor(2);
$storage=new FakeFiles;
$file=['name'=>'report.pdf','tmpname'=>'fixture'];
$receipt=['pending'=>true,'required'=>$gate['required'],'time'=>$submit,'late'=>false];
ok(kanban_store_final_files($ctx,44,[$file,$file],$receipt)===2,'multi-file attempt');
$first=kanban_final_file_rows($cm,44)[0];
ok($first['latest']['kanbanversion']===1&&isset($storage->all[44]['report (1).pdf']),'unique names');
ok(Work::status($gate,$first['latest'],true)==='finalpending','no premature approval');
actor(4);ok(!kanban_get_accessible_card_attachment(get_course(2),$cm,$ctx,'final_submissions',[44,'report.pdf']),'download denied');
actor(1);unset($storage);
API::transition_card($r,9,'completed');
$DB->set_field('kanban_cards','reviewedtime',$morning,['id'=>$r]);
$after=gate($morning);
ok($after['closed']&&Work::status($after,$first['latest'],true)==='finalconfirmed'&&$first['latest']['time']===$submit,'next morning approval retains 21:00');
ok(kanban_group_work_is_complete(10,44),'unfinished internal ignored');
ok(!kanban_can_submit_final_work(board(),$cm,44),'staff cannot submit as leader');
Schedule::save($cm,['due'=>$morning+3600,'close'=>$morning+7200],1,44,'Revise');
ok(gate($morning)['allowed']&&!gate($morning,45)['extended']&&gate($morning,45)['closed'],'extension scoped');
ok(Schedule::read(board())['log'][0]['reason']==='Revise','extension audit');
API::transition_card($r,9,'inprogress');
ok(Work::status(gate($morning),$receipt,true)==='finalneedsupdate','reopened task');
actor(2);$storage=new FakeFiles;$storage->all[44]['report.pdf']=new FakeFile(['source'=>json_encode(['kanbanversion'=>1])]);
kanban_store_final_files($ctx,44,[$file],$receipt);
ok(json_decode($storage->all[44]['report (1).pdf']->get_source(),true)['kanbanversion']===2,'new version preserves old file');
$tmp=tempnam(sys_get_temp_dir(),'g3');
try {
 file_put_contents($tmp,"%PDF-1.7\nfixture\n%%EOF\n");
 ok(Work::valid_file('REPORT.PDF',$tmp),'PDF signature');
 ok(!Work::valid_file('report.php',$tmp),'unsupported extension');
 file_put_contents($tmp,'not a PDF');
 ok(!Work::valid_file('report.pdf',$tmp),'fake PDF');
 $zip=new ZipArchive();$zip->open($tmp,ZipArchive::OVERWRITE);$zip->addFromString('demo.txt','demo');$zip->close();
 ok(Work::valid_file('report.zip',$tmp)&&!Work::valid_file('report.docx',$tmp),'ZIP versus Office');
} finally {unlink($tmp);}
actor(1);
denied(fn()=>Schedule::save($cm,['assignment'=>true]),'unlinked Assignment','assignmismatch');
$DB->set_field('kanban','assignmentid',18,['id'=>10]);
$DB->exec("INSERT INTO assign VALUES(18,2,1,11,$due,0)");
Schedule::save($cm,['assignment'=>true]);
actor(2);ok(!kanban_can_submit_final_work(board(),$cm,44),'disable local upload in Assignment mode');
actor(1);
function destination(){global $cm,$due;return Work::destination(board(),$cm,44,gate($due));}
ok(destination()['status']==='assignunconfirmed','Kanban file is not an Assignment submission');
$DB->exec("INSERT INTO assign_submission VALUES(1,18,45,0,1,'submitted',$submit),(2,18,44,0,1,'draft',$submit)");
ok(destination()['status']==='assignunconfirmed','other groups and drafts ignored');
$DB->exec("UPDATE assign_submission SET status='submitted' WHERE id=2");
ok(destination()['status']==='assignconfirmed'&&destination()['url']==='/mod/assign/view.php?id=21','actual Assignment confirmation');
ok(destination()['issue']==='assigndates','extension not silently transferred to Assignment');
$CFG=(object)['dirroot'=>sys_get_temp_dir().'/g3-assign-'.bin2hex(random_bytes(8))];
mkdir($CFG->dirroot.'/mod/assign',0700,true);
$mock=$CFG->dirroot.'/mod/assign/locallib.php';
file_put_contents($mock,'<?php class assign {
    function get_submission_group($uid){return (object)["id"=>$GLOBALS["assignmentgroup"]];}
    function get_instance(){return $GLOBALS["DB"]->get_record("assign",["id"=>18]);}
}');
try {
    $assignmentgroup=44;
    $DB->exec("CREATE TABLE assign_user_flags(id INTEGER PRIMARY KEY,assignment INT,userid INT,extensionduedate INT);
        INSERT INTO assign_user_flags VALUES(1,18,2,".($morning+3600).")");
    actor(2);
    ok(destination()['status']==='assignconfirmed','student reads official group record');
    ok(destination()['due']===userdate($morning+3600),'Assignment student extension');
    $assignmentgroup=45;
    ok(destination()['issue']==='assignmismatch','different Assignment group');
    actor(4);
    ok(destination()['issue']==='assignunavailable','other group cannot inspect Assignment');
    actor(1);
} finally {
    unlink($mock);rmdir(dirname($mock));rmdir($CFG->dirroot.'/mod');rmdir($CFG->dirroot);
}
$DB->exec('UPDATE assign SET teamsubmissiongroupingid=22');
ok(destination()['issue']==='assignmismatch','wrong grouping');
$DB->exec('UPDATE assign SET teamsubmissiongroupingid=11,teamsubmission=0');
ok(destination()['issue']==='assignmismatch','individual assignment mismatch');
$DB->set_field('kanban','boarddeadline',time()-5,['id'=>10]);
$config['schedule_10']=json_encode(['due'=>time()-30,'pending'=>true]);
$DB->set_field('kanban_cards','duedate',time()-90,['kanbanid'=>10]);
actor(2);
denied(fn()=>API::update_progress($r,9,'review','https://example.test/v2'),'closed before extension','boardclosed');
actor(1);
Schedule::save($cm,['due'=>time()+300,'close'=>time()+600],0,44,'Reopen after closing');
actor(2);
ok(!Team::locked(board(),$ctx,44)&&Team::locked(board(),$ctx,45),'only extended team unlocked');
API::update_progress($r,9,'review','https://example.test/v2');
ok(gate(time())['pending'],'submit revision after extension');
ok(!\core\lock\lock_config::$held,'locks released');
