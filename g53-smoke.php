<?php
define('G4_FIXTURE',true);
require __DIR__.'/g3-smoke.php';
require "$dir/classes/local/contribution/ledger.php";
use mod_kanban\local\board_team;
use mod_kanban\external\column_api;
use mod_kanban\local\contribution\ledger;
actor(1);
$nav=board_team::navigation($cm,44);
ok($nav['taskboardurl']==='/mod/kanban/view.php?id=9&group=44','board group');
ok($nav['dashboard_url']==='/mod/kanban/dashboard.php?id=9&group=44','dashboard group');
ok($nav['teamurl']==='/mod/kanban/team.php?id=9&groupid=44','team group');
ok($nav['teamtitle']==='boardteam','teacher label');
actor(2);
ok(board_team::navigation($cm,44)['teamtitle']==='managemine','leader label');
actor(3);
ok(board_team::navigation($cm,44)['teamtitle']==='myteam','member label');
denied(fn()=>column_api::reorder_columns(10,9,[3,1,4,2]),'member reorder blocked');
actor(1);
column_api::reorder_columns(10,9,[3,1,4,2]);
ok(kanban_is_done_column((object)['id'=>3],10),'done remains done in first position');
ok(!kanban_is_done_column((object)['id'=>2],10),'last column not automatically done');
ok(kanban_get_workflow_column_ids(10)['todo']===1,'creation target unchanged');
foreach(['To Do'=>'notstarted','Đang làm'=>'inprogress','In Progress'=>'inprogress','Done'=>'completed'] as $name=>$key){
    $col=(object)['title'=>$name,'statekey'=>$key];
    ok(kanban_column_label($col)==='workflow_'.$key&&$col->title===$name,'display only '.$key);
}
ok(kanban_column_label((object)['title'=>'Sprint 1','statekey'=>'inprogress'])==='Sprint 1','custom name retained');
ok(kanban_column_label((object)['title'=>'Done','statekey'=>''])==='Done','custom column retained');
ok(ledger::due_state('review',10,20)===''&&ledger::due_state('completed',10,20)===''&&ledger::due_state('inprogress',10,20)==='late','review, completed and late');
file_put_contents(__DIR__.'/g53-data.json',json_encode($nav,JSON_THROW_ON_ERROR));
