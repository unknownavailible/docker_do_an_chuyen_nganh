<?php
// CLI with a fake capability and group model. No Moodle writes.
if (PHP_SAPI !== 'cli') exit;
define('SEPARATEGROUPS', 1);
require __DIR__.'/plugins/mod_kanban/classes/local/board_groups.php';
require __DIR__.'/plugins/mod_kanban/classes/local/task_policy.php';
require __DIR__.'/plugins/mod_kanban/classes/local/setup_guide.php';
use mod_kanban\local\setup_guide;
class context_module {static function instance($id){return $id;}}
class context_course extends context_module {}
class moodle_url {
    function __construct(private $path,private $params,private $fragment){}
    function out($escape){return $this->path.'?'.http_build_query($this->params).'#'.$this->fragment;}
}
function get_string($key,...$args){return $key;}
function userdate($stamp){return gmdate('Y-m-d H:i',$stamp);}
function groups_get_activity_groupmode($cm){return $cm->mode;}
function groups_get_all_groups($course,$uid,$grouping){return $uid===3?[44=>true]:[];}
function has_capability($name,$ctx){global $USER;return $name==='mod/kanban:updateprogress'||$USER->id===1||($USER->id===2&&$name==='mod/kanban:managecards');}
$DB=new class {function get_field(...$args){return 0;}};
$cm=(object)['id'=>9,'course'=>2,'instance'=>10,'groupingid'=>11,'mode'=>1];
$course=(object)['groupmodeforce'=>0,'groupmode'=>0];
$view=['caneditinfo'=>true,'first_column_id'=>3,'teamurl'=>'/mod/kanban/team.php?id=9&groupid=44','deadlineurl'=>'/mod/kanban/team.php?id=9&mode=deadline','assignee_members'=>[['id'=>3]]];
$settings=['registration'=>0];
$batch=['cards'=>[],'assignees'=>[]];
$targets=[];
function guide($uid=1,$group=0){
    global $cm,$course,$view,$settings,$batch,$targets,$USER;
    $USER=(object)['id'=>$uid];
    return setup_guide::build($cm,$course,$group,$view,$batch,$cm->mode?['targets'=>$targets]:null,$settings);
}
function ok($x,$label){static $n=0;if(!$x)throw new Exception($label);echo 'PASS '.++$n.' '.$label.PHP_EOL;}
$initial=guide();
ok(array_column($initial['steps'],'key')===['info','dates','group','leader','assign'],'step order');
ok(str_contains($initial['steps'][2]['url'],'setupcreate=1#kb-roster')&&!$initial['steps'][2]['skip'],'empty grouped board links to create');
ok(!$initial['steps'][4]['assign']&&$initial['steps'][4]['hint']==='setupmembers','blocked empty roster');
$course->groupmodeforce=1;
ok(guide()['steps'][2]['hint']==='teamforcedmode'&&!guide()['steps'][2]['url'],'forced mode');
$course->groupmodeforce=0;
$view['caneditinfo']=false;
$restricted=guide(2);
ok(!$restricted['steps'][2]['url']&&$restricted['steps'][0]['hint']==='setupreadonly','restricted teacher');
$view['caneditinfo']=true;
$student=guide(4);
ok($student['advice']==='setupstudent'&&!isset($student['steps']),'no-group student');
$settings['registration']=time()-50;
ok(guide(4)['advice']==='setupclosed','closed registration');
ok(!guide(3,44)&&!guide(3),'existing student and no arbitrary group');
$cm->mode=0;
ok(!guide(4)&&guide()['steps'][2]['skip']&&guide()['steps'][4]['assign'],'individual board');
$cm->mode=1;
$targets=[['id'=>44,'leader'=>0,'count'=>2],['id'=>45,'leader'=>8,'count'=>3]];
$ready=guide(1,44);
ok($ready['steps'][4]['assign']&&$ready['steps'][3]['hint']==='setuppeople','individual assignment without leader');
ok(str_contains($ready['steps'][3]['url'],'groupid=44#kb-roster'),'scoped leader link');
ok(!guide()['steps'][3]['done']&&guide(1,45)['steps'][3]['done'],'all groups vs selected leader');
$batch['cards'][]=(object)['id'=>1,'groupid'=>45,'workflow_state'=>'inprogress','assigned_to'=>8];
ok(guide(1,44)['expanded']&&!guide(1,45)['expanded'],'other team not counted');
$batch['cards'][0]->groupid=44;
$batch['cards'][0]->workflow_state='archived';
ok(guide(1,44)['expanded'],'archived excluded');
$batch['cards'][0]->workflow_state='notstarted';
$batch['cards'][0]->assigned_to=0;
ok(guide(1,44)['expanded'],'unassigned excluded');
$batch['assignees'][1]=[3];
$targets[0]['leader']=3;
$view['activityfiles']=[['name'=>'brief.pdf']];
$view['infodates']=[['date'=>'tomorrow']];
$done=guide(1,44);
ok(count(array_filter(array_column($done['steps'],'done')))===5&&!$done['expanded'],'all steps complete');
file_put_contents(__DIR__.'/g52-data.json',json_encode(compact('initial','ready','done','student','restricted'),JSON_THROW_ON_ERROR));
