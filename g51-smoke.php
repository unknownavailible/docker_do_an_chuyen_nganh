<?php
namespace core_form {
    class dynamic_form {
        public $data;
        public function optional_param($key,$default,$type){return $key==='cmid'?9:$default;}
        public function set_data($data){$this->data=(object)$data;}
        public function get_data(){return $this->data;}
    }
}
namespace {
define('G4_FIXTURE',true);
require __DIR__.'/g3-smoke.php';
$CFG=(object)['dirroot'=>__DIR__.'/g51-moodle','libdir'=>__DIR__.'/g51-moodle/lib'];
require "$dir/classes/form/activity_info.php";
class_alias(context_module::class,'context');
class core_date {static function get_user_timezone_object(){return new DateTimeZone('UTC');}}
function html_is_blank($s){return trim(strip_tags($s))==='';}
function format_module_intro($name,$board,$cmid){return $board->intro;}
function file_prepare_draft_area(&$id,$ctx,$module,$area,$item,$options=[],$content=''){$id=1;return $content;}
function file_save_draft_area_files($id,$ctx,$module,$area,$item,$options=[],$content=''){
    if($area==='activityfiles')$GLOBALS['storage']->all[0]=$GLOBALS['draft'][$id]??[];
    return $content;
}
function rebuild_course_cache(...$args){}
// Moodle DML ignores form fields that are not persistent columns.
$DB=new class($DB) {
    function __construct(private $db){}
    function __call($method,$args){return $this->db->$method(...$args);}
    function update_record($table,$record){
        $row=clone $record;
        unset($row->instance,$row->coursemodule,$row->activityfiles);
        $this->db->update_record($table,$row);
        return true;
    }
};
$storage=new FakeFiles;
$settings=['registration'=>100000,'due'=>200000,'close'=>300000,'extensions'=>[44=>['due'=>250000,'close'=>350000]]];
$dest=['url'=>'/mod/assign/view.php?id=21','due'=>'Assignment deadline','cutoff'=>'Assignment cutoff'];
function info($user,$group=44,$delivery=['extended'=>true]){
    global $cm,$settings;
    actor($user);
    return kanban_activity_info_context(board(),$cm,$settings,$group,$delivery);
}
$draft[1]=[new FakeFile(['filename'=>'Tài liệu.pdf'])];
$intro='<h4>Mục tiêu</h4><p>Đề bài A</p><h4>Yêu cầu</h4><h4>Sản phẩm cần nộp</h4><h4>Tiêu chí</h4><a href="https://example.org/">URL</a>';
actor(1);
kanban_update_instance((object)['instance'=>10,'coursemodule'=>9,'intro'=>$intro,'introformat'=>1,'activityfiles'=>1]);
$form=new \mod_kanban\form\activity_info();
$form->set_data_for_dynamic_submission();
ok($form->data->introeditor['text']===$intro&&$form->data->introeditor['format']==1,'module settings to modal');
$teacher=info(1,44,['destination'=>$dest]);
ok($teacher['caneditinfo']&&$teacher['infoassignment']===$dest,'teacher and authorised Assignment');
ok(array_column($teacher['infodates'],'date')===array_map('userdate',[100000,250000,350000])&&$teacher['infoextended'],'effective team schedule');
ok(info(1,44,[])['infodates'][1]['date']===userdate(200000),'no group context gets common dates');
ok(!info(4,45)['infoextended']&&info(4,45)['infodates'][2]['date']===userdate(300000),'other team cannot see extension');
ok(info(3,44,['destination'=>['issue'=>'private']])['infoassignment']===null,'no unavailable Assignment');
$foreign=info(4,44,['destination'=>$dest]);
ok(!$foreign['infoextended']&&!$foreign['infoassignment'],'foreign group schedule and link withheld');
foreach([2,3] as $uid){
    $view=info($uid);
    ok(!$view['caneditinfo']&&$view['activityfiles'][0]['name']==='Tài liệu.pdf'&&$view['intro']===$intro,"read only $uid");
    denied(fn()=>$form->process_dynamic_submission(),"denied update $uid");
}
$before=board(); actor(1);
$form->data->introeditor['text']='<p>Mô tả mới</p>';
$form->process_dynamic_submission();
ok(board()->intro==='<p>Mô tả mới</p>'&&info(3)['intro']===board()->intro,'modal to record and learner');
ok(board()->boarddeadline===$before->boarddeadline&&board()->name===$before->name,'unchanged other settings');
actor(1);
$form->data->introeditor['text']='<p> </p>';
$form->data->activityfiles=2;
$form->process_dynamic_submission();
$settings=['registration'=>0,'due'=>0,'close'=>0,'extensions'=>[]];
$empty=info(3);
ok(!$empty['infodates']&&!$empty['intro']&&!$empty['activityfiles']&&!$empty['infozone'],'empty state');
denied(fn()=>kanban_activity_info_context(board(),(object)['id'=>9,'instance'=>11],$settings,44,[]),'wrong activity');
file_put_contents(__DIR__.'/g51-data.json',json_encode(compact('teacher','view','empty'),JSON_THROW_ON_ERROR));
}
