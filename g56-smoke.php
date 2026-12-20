<?php
// Use the existing isolated SQLite schema. No Moodle config, import or network.
if (PHP_SAPI !== 'cli') exit;
define('G4_FIXTURE',true);
require __DIR__.'/g56-base.php';
use mod_kanban\local\board_team as Team;
use mod_kanban\local\final_work as Work;
use mod_kanban\local\project_schedule as Schedule;
use mod_kanban\local\contribution\ledger as Ledger;
require "$dir/classes/local/contribution/ledger.php";
$data=json_decode(file_get_contents("$dir/tests/fixtures/demo56.json"),true,512,JSON_THROW_ON_ERROR);
ok($DB->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite' && !$DB->query('PRAGMA database_list')->fetchObject()->file,'in-memory only');
$now=time();
$DB->exec('DELETE FROM groups_members; DELETE FROM kanban_members; DELETE FROM user; UPDATE kanban SET boarddeadline=0');
foreach($data['users'] as $u)$DB->insert_record('user',['id'=>$u['id'],'name'=>$u['name'],'deleted'=>0]);
$DB->insert_record('kanban',['id'=>20,'course'=>2,'name'=>$data['boards'][1]['name']]);
$DB->insert_record('kanban_columns',['id'=>5,'kanbanid'=>20,'statekey'=>'notstarted','title'=>'Start']);
foreach($data['teams'] as $team)foreach($team['members'] as $uid){
    if($team['id'])$DB->insert_record('groups_members',['groupid'=>$team['id'],'userid'=>$uid]);
    $DB->insert_record('kanban_members',['kanbanid'=>$team['board'],'groupid'=>$team['id'],'userid'=>$uid,'student_role'=>$uid===$team['leader']?'leader':'member']);
}
foreach($data['cards'] as $row){
    $id=$row['id'];$state=$row['state'];
    $DB->insert_record('kanban_cards',['id'=>$id,'kanbanid'=>$row['board'],'groupid'=>$row['group'],'assigned_to'=>$row['owner'],
        'title'=>$row['title'],'workflow_state'=>$state,'columnid'=>['inprogress'=>2,'review'=>2,'revision'=>2,'completed'=>3,'notstarted'=>5][$state],
        'duedate'=>$now+3600*$row['hours'],'submittedtime'=>in_array($state,['review','completed','revision'])?$now-600:0,
        'revisioncount'=>(int)($state==='revision'),'creatorid'=>1,'timecreated'=>$now-86400]);
    kanban_set_card_assignees($id,[$row['owner']]);
    actor(1);kanban_log_card_change($id,'created_required');
}
$other=(object)['id'=>19,'instance'=>20,'course'=>2,'groupingid'=>0];
actor(2);
ok(Team::is_leader($cm,44)&&!Team::is_leader($cm,45),'leader A scoped');
ok(!Team::is_leader($other,0)&&Team::roles($other,0)[2]==='member','E03 member on board B');
ok(kanban_user_has_group_access($cm,44)&&!kanban_user_has_group_access($cm,45),'A cannot open B');
actor(6);ok(!kanban_user_has_group_access($cm,44)&&!kanban_user_has_group_access($cm,45)&&!kanban_user_has_group_access($cm,0),'ungrouped learner');
actor(4);ok(Team::is_leader($cm,45)&&!Team::is_leader($cm,44),'leader B scoped');
ok(Ledger::due_state('inprogress',card(101)->duedate,$now)==='late','late');
ok(card(102)->workflow_state==='review'&&card(102)->submittedtime,'awaiting approval');
ok(card(103)->revisioncount===1&&card(103)->workflow_state==='revision','returned');
$settings=Schedule::read(board());
$gate=Work::gate(board(),45,$settings,$now);
ok($gate['allowed']&&!Work::gate(board(),44,$settings,$now)['allowed'],'separate delivery gates');
ok(kanban_can_submit_final_work(board(),$cm,45),'appointed leader can submit');
$storage=new FakeFiles;
$name=$data['receipt']['filename'];
ok(kanban_store_final_files($ctx,45,[['name'=>$name,'tmpname'=>'fixture']],['time'=>$now,'late'=>false,'pending'=>false,'required'=>$gate['required']])===1,'isolated final receipt');
$latest=kanban_final_file_rows($cm,45)[0]['latest'];
ok(Work::status($gate,$latest,true)==='finalconfirmed','confirmed');
actor(5);ok(!kanban_can_submit_final_work(board(),$cm,45),'member cannot replace final file');
actor(2);ok(!kanban_get_accessible_card_attachment(get_course(2),$cm,$ctx,'final_submissions',[45,$name]),'cross-group link denied');
$DB->delete_records('groups_members',['groupid'=>44,'userid'=>2]);
ok(!Team::is_leader($cm,44)&&!kanban_user_has_group_access($cm,44),'E12 role revoked on reopening link');
ok(!\core\lock\lock_config::$held,'locks released');
