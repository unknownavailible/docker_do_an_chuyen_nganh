<?php
// In-memory Moodle group adapter, real plugin services.
if(PHP_SAPI!=='cli')exit;
use mod_kanban\local\board_groups as Groups;
use mod_kanban\local\board_team as Team;
use mod_kanban\local\team_profile as Profile;
require __DIR__.'/g1-fixture.php';
require "$dir/classes/local/team_profile.php";
$CFG=(object)['dirroot'=>__DIR__.'/g1-mock'];
class core_text{static function strlen($s){return strlen($s);}}
function clean_param($x,...$args){return $x;}
function set_config($k,$v,$c){$GLOBALS['config'][$k]=$v;return true;}
function groups_get_group_by_name($c,$name){return $GLOBALS['DB']->get_record('groups',['courseid'=>$c,'name'=>$name]);}
function groups_create_grouping($row){return $GLOBALS['DB']->insert_record('groupings',$row);}
function groups_create_group($row){return $GLOBALS['DB']->insert_record('groups',$row);}
function groups_update_group($row){$GLOBALS['DB']->update_record('groups',$row);return true;}
function groups_assign_grouping($set,$group){return $GLOBALS['DB']->insert_record('groupings_groups',['groupingid'=>$set,'groupid'=>$group]);}
function groups_add_member($g,$u){if(($GLOBALS['reject']??0)===$g)return false;return $GLOBALS['DB']->insert_record('groups_members',['groupid'=>$g,'userid'=>$u]);}
function groups_remove_member_allowed($g,$u){return true;}
function groups_remove_member($g,$u){$GLOBALS['DB']->delete_records('groups_members',['groupid'=>$g,'userid'=>$u]);return true;}
function set_coursemodule_groupmode($id,$mode){$GLOBALS['mode']=$mode;}
function rebuild_course_cache(...$a){}
define('SEPARATEGROUPS',1);
$DB->exec("DELETE FROM kanban_members;DELETE FROM groups_members;
CREATE TABLE groups(id INTEGER PRIMARY KEY,courseid INT,name TEXT,idnumber TEXT DEFAULT '');
CREATE TABLE groupings(id INTEGER PRIMARY KEY,courseid INT,name TEXT,idnumber TEXT);
CREATE TABLE groupings_groups(id INTEGER PRIMARY KEY,groupingid INT,groupid INT);
CREATE TABLE course_modules(id INTEGER PRIMARY KEY,course INT,instance INT,groupingid INT);
CREATE TABLE files(id INTEGER PRIMARY KEY,component TEXT,filearea TEXT,contextid INT,itemid INT);
INSERT INTO course_modules VALUES(9,2,10,0);
INSERT INTO groups VALUES(30,2,'Class',''),(31,2,'Existing',''),(32,2,'Other','kanban-cm-80-32'),(33,3,'Other course','');
INSERT INTO groups_members(groupid,userid) VALUES(30,2),(30,3),(31,7)");
$mode=1; actor(1);$cm=get_coursemodule_from_id();
$forced=true;denied(fn()=>Groups::create($cm,'A'),'E11 forced','teamforcedmode');$forced=false;
$ga=Groups::create($cm,'A');$cm=get_coursemodule_from_id();
ok(array_keys(Groups::visible($cm))===[$ga],'E01 first managed excludes class');
ok(Team::resolve_group($cm,0)===$ga,'E01 single group');
denied(fn()=>Groups::create($cm,'A'),'E01 duplicate','teamnameinvalid');
$gb=Groups::create($cm,'B');
ok(Team::resolve_group($cm,0)===0&&Team::resolve_group($cm,$gb)===$gb,'E01 explicit group after reload');
denied(fn()=>Groups::create($cm,'',32),'E11 foreign board','teamdenied');
denied(fn()=>Groups::create($cm,'',33),'E11 foreign course','teamdenied');
ok(Groups::create($cm,'',31)===31&&!Groups::managed($cm,31),'E11 link external');
Team::save($cm,31,7,[]);
ok(groups_is_member(31,7)&&!groups_is_member($ga,7),'E11 external roster unchanged');
Team::save($cm,$ga,2,[],3,['minimum'=>1,'topic'=>'Alpha','summary'=>'A']);
Team::save($cm,$gb,4,[],2);
ok(groups_is_member($ga,2)&&groups_is_member($gb,4),'E01 teacher appointment sync');
denied(fn()=>Groups::create($cm,'',30),'E11 conflicting enrolment','g1overlap');
denied(fn()=>Team::save($cm,$ga,0,[2]),'G1.4 no active team without leader','g1leader');
denied(fn()=>Team::save($cm,$ga,2,[],1,['minimum'=>2]),'min over max','g1size');
denied(fn()=>Team::save($cm,$ga,2,[],3,['minimum'=>2,'sealed'=>true]),'cannot seal below min','g1size');
actor(2);ok(Team::is_leader($cm,$ga)&&!Team::is_leader($cm,$gb),'E03 scoped');
denied(fn()=>Team::save($cm,$ga,3,[2]),'leader cannot appoint','teamdenied');
$lock=\core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock('team:10',0);
denied(fn()=>Team::save($cm,$ga,2,[3]),'E02 busy lock','error_conflict');$lock->release();
Team::save($cm,$ga,2,[3],999,['version'=>1,'minimum'=>0,'topic'=>'wrong']);
ok(Profile::read(10,$ga)['topic']==='Alpha','teacher settings protected');
actor(4);denied(fn()=>Team::save($cm,$gb,4,[3],null,['version'=>1]),'E02 second roster stale','g1stale');
ok(!isset(Team::roster($cm,$gb)[3]),'E02 refreshed candidates');
denied(fn()=>Team::save($cm,$gb,4,[5,6],999),'leader counts toward maximum','teamfull');
actor(1);Team::save($cm,$ga,2,[3],3,['sealed'=>true,'minimum'=>2]);
actor(2);denied(fn()=>Team::save($cm,$ga,2,[3,6]),'sealed','boardclosed');
actor(1);
denied(fn()=>Team::save($cm,$ga,2,[3,6],3,['sealed'=>true]),'sealed teacher must reopen','g1reopen');
denied(fn()=>Team::save($cm,$ga,2,[3],3,['version'=>1]),'stale version','g1stale');
Team::save($cm,$ga,2,[3],3,['sealed'=>false,'minimum'=>1]);
actor(2);Team::save($cm,$ga,2,[3,6]);
ok(groups_is_member($ga,6),'teacher reopens');
$config['schedule_10']=json_encode(['registration'=>time()-1]);
denied(fn()=>Team::save($cm,$ga,2,[3]),'registration deadline','boardclosed');unset($config['schedule_10']);
actor(1);
ok(Team::assignment($cm,0,[2,3,6])===[$ga,2],'E04 exactly one common group');
denied(fn()=>Team::assignment($cm,0,[2,4]),'E04 no common group','assignmentgrouprequired');
groups_add_member($gb,2);groups_add_member($gb,3);
denied(fn()=>Team::assignment($cm,0,[2,3]),'E04 ambiguous','assignmentgrouprequired');
ok(Team::assignment($cm,$ga,[2,3])===[$ga,2],'E04 chosen common group');
groups_remove_member($gb,2);groups_remove_member($gb,3);
foreach(['notstarted','inprogress','completed'] as $i=>$state){
 $id=$DB->insert_record('kanban_cards',['id'=>101+$i,'kanbanid'=>10,'groupid'=>$ga,'workflow_state'=>$state,'group_leaderid'=>2,'creatorid'=>3,'timemodified'=>100]);
 kanban_set_card_assignees($id,[3]);
}
foreach(['inprogress','submitted','accepted','revision'] as $i=>$state)$DB->insert_record('kanban_card_subtasks',['id'=>201+$i,'cardid'=>102,'assigneeid'=>3,'status'=>$state,'submittedbyid'=>3,'submissioncontent'=>'original','reviewedbyid'=>2]);
$DB->insert_record('kanban_member_work_messages',['subtaskid'=>204,'userid'=>3,'message'=>'history']);
denied(fn()=>Team::save($cm,$ga,2,[6]),'E07 prevent orphaning','g1handover');
Team::save($cm,$ga,6,[2,3],3);
actor(2);ok(!Team::is_leader($cm,$ga),'E07 previous leader revoked');
actor(6);ok(Team::is_leader($cm,$ga)&&card(102)->group_leaderid===6,'E07 new leader');
$ver=Profile::read(10,$ga)['version'];
denied(fn()=>Profile::transfer($cm,$ga,$gb,3,'reason',$ver),'E07 only teacher');
actor(1);
denied(fn()=>Profile::transfer($cm,$ga,$gb,6,'reason',$ver),'E07 replace leader first','g1transferinvalid');
denied(fn()=>Profile::transfer($cm,$ga,$gb,3,' ',$ver),'E07 reason required','g1transferinvalid');
Team::save($cm,$gb,4,[],1);
denied(fn()=>Profile::transfer($cm,$ga,$gb,3,'reason',$ver),'destination full','teamfull');
Team::save($cm,$gb,4,[],2,['sealed'=>true]);
denied(fn()=>Profile::transfer($cm,$ga,$gb,3,'reason',$ver),'destination closed','g1reopen');
Team::save($cm,$gb,4,[],2,['sealed'=>false]);
$reject=$gb;
denied(fn()=>Profile::transfer($cm,$ga,$gb,3,'reason',$ver),'E07 sync fails','teamdenied');
ok(groups_is_member($ga,3)&&!groups_is_member($gb,3)&&card(102)->assigned_to===3,'E07 rollback all');
$reject=0;
Profile::transfer($cm,$ga,$gb,3,'new project',$ver);
ok(!groups_is_member($ga,3)&&groups_is_member($gb,3),'E07 move');
ok(card(101)->assigned_to===6&&card(102)->assigned_to===6&&card(103)->assigned_to===3,'E07 active only');
ok(array_values($DB->get_records_menu('kanban_card_subtasks',[],'id','id,assigneeid'))===[6,3,3,6],'E07 preserve submitted and approved');
ok($DB->count_records('kanban_card_subtasks',['submittedbyid'=>3,'submissioncontent'=>'original','reviewedbyid'=>2])===4&&$DB->count_records('kanban_member_work_messages',['userid'=>3])===1,'E07 evidence and reviewer retained');
ok(end($audit)['other']['reason']==='new project','E07 reason logged');
actor(3);denied(fn()=>kanban_validate_and_get_card(102,$cm,(object)['id'=>10],'mod/kanban:view'),'E12 old link revoked','nopermissions');
ok(kanban_user_has_group_access($cm,$gb),'E12 new team access');
foreach([[0,false,0,'','g1setup'],[0,true,0,'','g1recruiting'],[1,true,0,'','workflow_inprogress'],[1,true,1,'','workflow_review'],[1,true,0,'finalpending','g1submitted'],[1,true,0,'finalconfirmed','workflow_completed']] as [$total,$leader,$waiting,$receipt,$stage])ok(Profile::stage(['total'=>$total,'done'=>1,'waiting'=>$waiting],$leader,false,$receipt)===$stage,$stage);
actor(6);
\mod_kanban\external\card_api::review_member_work(202,9,'revision','fix');
$work=$DB->get_record('kanban_card_subtasks',['id'=>202]);
ok($work->assigneeid===6&&$work->submittedbyid===3,'E07 revision after transfer retains author');
actor(1);
$mode=0;
$DB->exec("UPDATE course_modules SET groupingid=0;INSERT INTO kanban_members(kanbanid,groupid,userid,student_role) VALUES(10,0,5,'leader')");
$legacy=get_coursemodule_from_id();
ok(Team::resolve_group($legacy,0)===0,'E11 individual board');
denied(fn()=>Groups::create($legacy,'',31),'E11 protect ungrouped work','g1legacy');
ok(!\core\lock\lock_config::$held,'locks released');
