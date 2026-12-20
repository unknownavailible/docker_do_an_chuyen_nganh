<?php
namespace core\message {class message extends \stdClass {}}
namespace core\task {class scheduled_task {}}
namespace {
require __DIR__.'/g55-fixture.php';
require "$dir/classes/local/notices.php";
require "$dir/classes/task/deadline_notifications.php";
use mod_kanban\local\notices as N;
use mod_kanban\external\card_api as API;
define('FORMAT_PLAIN',1);define('HOURSECS',3600);
class core_user {
    static function get_noreply_user(){return (object)['id'=>0];}
    static function get_user($id){return $GLOBALS['DB']->get_record('user',['id'=>$id]);}
}
class moodle_url {
    function __construct(public $path, public $params){}
    function get_param($k){return $this->params[$k];}
    function out(...$a){return $this->path.'?'.http_build_query($this->params);}
}
function groups_get_group_name($id){return "group$id";}
function get_string_manager(){return new class{function get_string($k,...$a){return $k;}};}
function get_fast_modinfo($course,$user){return new class($user){
    function __construct(private $u){}
    function get_cm($id){return (object)['uservisible'=>empty($GLOBALS['hidden'][$id][$this->u])];}
};}
function get_coursemodule_from_instance($name,...$a){return $name==='kanban'?$GLOBALS['cm']:(object)['id'=>100,'course'=>2];}
function message_send($m){
    if(!empty($GLOBALS['fail'][$m->userto->id]))return false;
    $GLOBALS['mail'][]=$m;return 1;
}
function userdate($ts,...$a){return (string)$ts;}
function format_time($ts){return 'duration';}
function set_config($k,$v,$m){$GLOBALS['config'][$k]=$v;return true;}
function get_user_preferences($k,$default,$uid){return $GLOBALS['preferences'][$uid][$k]??$default;}
function set_user_preference($k,$value,$uid){$GLOBALS['preferences'][$uid][$k]=$value;}
class grade_item {static function fetch($a){return new self;} public $id=9,$needsupdate=false;function is_hidden(){return !empty($GLOBALS['itemhidden']);}}
class grade_grade {static function fetch($a){return $a['userid']===3?new self:false;} public $id=8,$timemodified=9,$finalgrade=83;function is_hidden(){return !empty($GLOBALS['gradehidden']);}}
function received($ids,$label,$fragment=''){
    global $mail;
    $actual=array_map(fn($m)=>(int)$m->userto->id,$mail);sort($actual);
    ok($actual===$ids && !array_filter($mail,fn($m)=>!str_contains($m->contexturl,$fragment)),$label.' '.json_encode($actual));
    $mail=[];
}
$DB->exec("CREATE TABLE user(id INTEGER, deleted INTEGER DEFAULT 0, suspended INTEGER DEFAULT 0, lang TEXT DEFAULT 'vi', timezone TEXT DEFAULT 'UTC');
INSERT INTO user(id) VALUES(1),(2),(3),(4),(5);
UPDATE kanban SET name='Board';
CREATE TABLE assign(id INTEGER, course INTEGER,name TEXT,markingworkflow INTEGER);
INSERT INTO assign VALUES(71,2,'Essay',1);
CREATE TABLE assign_user_flags(assignment INTEGER,userid INTEGER,workflowstate TEXT);
INSERT INTO assign_user_flags VALUES(71,3,'readyfordisplay');");
$CFG=(object)['libdir'=>__DIR__.'/g55-mock'];
$cm=get_coursemodule_from_id();
$board=$DB->get_record('kanban',['id'=>10]);
$job=new \mod_kanban\task\deadline_notifications;
$mail=[];
$id=task(1);
$card=card($id);
$job->execute();received([],'disabled');
$lock=\core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock('notification-cron',0);
$config['enablenotifications']=1;
$job->execute();received([],'parallel cron skipped');$lock->release();
$config['enablenotifications']=1;
$fail[3]=true;$job->execute();received([2],'partial','group=44');
unset($fail[3]);$job->execute();received([3],'retry only failed','cardid='.$id);
$job->execute();received([],'repeat');
API::update_card($id,9,'Project','',time()+5500,'',[2,3],2,'');
received([2,3],'deadline changed');
$job->execute();received([2,3],'new date');
$job->execute();received([],'same date');
kanban_notify_card_assignees($card,$cm,'assigned',[3]);received([3],'new assignee only','group=44');
$DB->exec('UPDATE user SET suspended=1 WHERE id=3');
kanban_notify_card_assignees($card,$cm,'assigned',[3]);received([],'suspended');
$DB->exec('UPDATE user SET suspended=0 WHERE id=3');
$DB->insert_record('kanban_card_assignees',['cardid'=>$id,'userid'=>4]);
kanban_notify_card_assignees($card,$cm,'assigned',[4]);received([],'other group blocked');
$DB->delete_records('kanban_card_assignees',['cardid'=>$id,'userid'=>4]);
$DB->set_field('kanban_cards','duedate',time()-10,['id'=>$id]);
$DB->set_field('kanban_cards','workflow_state','review',['id'=>$id]);
$job->execute();received([],'review ignored');
$DB->set_field('kanban_cards','workflow_state','inprogress',['id'=>$id]);
$job->execute();received([2,3],'late');
$DB->set_field('kanban_cards','duedate',time()+100,['id'=>$id]);
$DB->set_field('kanban_cards','timecreated',time()-1500,['id'=>$id]);
$DB->set_field('kanban_cards','columnid',2,['id'=>$id]);
$job->execute();received([2,2,2,3,3,3,5,5],'midpoint and urgent only team','group=44');
$job->execute();received([],'no duplicate group');
$child=(object)['cardid'=>$id,'title'=>'Draft','duedate'=>time()+30,'assigneeid'=>3,'status'=>'inprogress'];
$child->id=$DB->insert_record('kanban_card_subtasks',$child);
$job->execute();received([3],'child due','subtaskid='.$child->id);
$job->execute();received([],'child dedup');
kanban_notify_member_work_assignee($card,$cm,$child,3,true);received([3],'child due change','subtaskid=');
$DB->exec("UPDATE kanban_members SET student_role='member' WHERE userid=2");
actor(3);$child->submittedbyid=3;$child->submittedtime=time()-10;
kanban_notify_member_work_status($card,$cm,$child,'submitted');received([1],'no leader fallback');
$DB->exec("UPDATE kanban_members SET student_role='leader' WHERE userid=2");
$child->submittedbyid=3;$child->submittedtime=time();
actor(3);kanban_notify_member_work_status($card,$cm,$child,'submitted');
received([2],'leader reviews','subtaskid=');
kanban_notify_member_work_status($card,$cm,$child,'submitted');received([],'reviewer dedup');
$child->assigneeid=2;$child->submittedbyid=2;
actor(2);kanban_notify_member_work_status($card,$cm,$child,'submitted');received([1],'independent teacher','group=44');
N::board($cm,$board,'final',44);received([1],'final only teacher','group=44');
actor(3);$child->assigneeid=3;
N::conversation($cm,$board,$card,$child,82);received([2],'private message to leader','subtaskid=');
actor(2);N::conversation($cm,$board,$card,$child,83);received([3],'private response','subtaskid=');
actor(1);
N::membership($cm,$board,44,[5=>'member'],[2=>'leader',3=>'member']);received([2,3,5],'membership changes');
N::membership($cm,$board,44,[3=>'member'],[3=>'member']);received([],'unchanged team');
N::membership($cm,$board,44,[3=>'member'],[]);ok(!str_contains($mail[0]->contexturl,'group='),'no former group link');received([3],'removed member');
N::membership($cm,$board,45,[],[4=>'member']);received([4],'new group','group=45');
$before=N::brief($cm);ok(N::brief($cm)===$before,'same brief');
$DB->exec("UPDATE kanban SET intro='Updated'");ok(N::brief($cm)!==$before,'brief changed');
N::board($cm,$board,'schedule',44);received([2,3,5],'extension only group','group=44');
$hidden[9][3]=true;
N::board($cm,$board,'brief');received([2,4,5],'brief visible');
N::feedback($cm,$card,81);received([2],'hidden user blocked','commentid=81');
$hidden=[];
N::feedback($cm,$card,81);received([3],'feedback retry');
kanban_notify_group_work_transition($card,$cm,'revision',90,83);received([2,3],'revision','commentid=83');
actor(2);kanban_notify_group_work_transition($card,$cm,'review',91);received([1],'teacher review');
$DB->exec("UPDATE kanban SET assignmentid=71; UPDATE kanban_cards SET workflow_state='completed'");
$job->execute();received([],'unreleased');
$DB->exec("UPDATE assign_user_flags SET workflowstate='released'");
$itemhidden=true;$job->execute();received([],'hidden item');
$itemhidden=false;$gradehidden=true;$job->execute();received([],'hidden personal grade');
$gradehidden=false;$hidden[100][3]=true;$job->execute();received([],'inaccessible assignment');
$hidden=[];$job->execute();ok(!str_contains($mail[0]->fullmessage,'83'),'no score');received([3],'published','/mod/assign/view.php?id=100');
$job->execute();received([],'published once');
$DB->exec('UPDATE kanban SET assignmentid=0');
$job->execute();received([],'unlinked board');
$DB->exec('UPDATE kanban SET assignmentid=71');
$preferences=[];unset($config['release_baseline_9']);
$job->execute();$job->execute();received([],'no historical grade burst');
ok(!empty($preferences[3]),'published baseline saved');
ok(!\core\lock\lock_config::$held,'all locks released');
}
