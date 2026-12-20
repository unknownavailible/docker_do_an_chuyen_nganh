<?php
// Isolated CLI smoke test. No Moodle bootstrap, external services or persistent database.
namespace core_external {
    class external_api {
        public static function validate_parameters($schema,$params) {return $params+['submissionurl'=>'','group_leaderid'=>0];}
        public static function validate_context($context) {}
    }
    class external_function_parameters {}
    class external_multiple_structure {}
    class external_value {}
}
namespace core\lock {
 class lock_config {
    static function get_lock_factory($name){return new self();}
    function get_lock(...$args){return $this;}
    function release(){}
 }
}
namespace mod_kanban\local {
 class board_groups {
    static function visible($cm,$u){return array_intersect_key([44=>(object)['name'=>'Alpha'],45=>(object)['name'=>'Beta'],46=>(object)['name'=>'Gamma']],array_flip($u?[44]:[44,45,46]));}
 }
 function kanban_notify_card_assignees(...$args){$GLOBALS['sent']++;}
 function kanban_save_card_attachments($id,$cm,$files){
    global $DB;
    if(!$files)return 0;
    $DB->exec("INSERT INTO attachments VALUES ($id,'report.pdf')");
    return 1;
 }
    class board_team {
        static function resolve_group($cm,$g){return $g;}
        static function is_leader($cm,$g){return $GLOBALS['actor']==='leader';}
        static function assignment_roster($cm,$g){return [7=>true,8=>true];}
        static function require_open($board,$context){}
        static function assignment($cm,$group,$ids){return [$group,$group===44?7:9];}
    }
}
namespace mod_kanban\event {
    class card_created {
        static function create($info){return new self();}
        function trigger(){}
    }
}
namespace mod_kanban\external {
 function kanban_get_workflow_column_ids($id){return ['todo'=>3];}
    function kanban_require_single_group_membership($cm){}
    function kanban_validate_and_get_column($id,$board,$cm,$cap){return (object)['id'=>$id,'statekey'=>'notstarted','title'=>'Todo','wip_limit'=>1];}
    function kanban_validate_assignee_list($cm,$ids){return $ids;}
    function kanban_check_wip_limit($col,$kb,$g){return $g!==$GLOBALS['blocked'];}
    function kanban_notify_card_assignees(...$args){}
}
namespace {
    use mod_kanban\external\card_api;
    use mod_kanban\local\task_type;
    if (PHP_SAPI !== 'cli') {exit;}
    foreach(['MOODLE_INTERNAL','PARAM_INT','PARAM_TEXT','PARAM_RAW','PARAM_URL','VALUE_DEFAULT','MUST_EXIST'] as $key){define($key,1);}
    require __DIR__.'/plugins/mod_kanban/classes/local/task_type.php';
    require __DIR__.'/plugins/mod_kanban/classes/local/board_write.php';
    function get_config(...$args){return false;}
    require __DIR__.'/plugins/mod_kanban/classes/local/project_schedule.php';
    require __DIR__.'/plugins/mod_kanban/classes/external/card_api.php';
    require __DIR__.'/plugins/mod_kanban/classes/local/task_assignment.php';
    use mod_kanban\local\task_assignment as A;
    class moodle_exception extends Exception {function __construct($key,...$args){parent::__construct($key);}}
    function groups_get_activity_groupmode($cm){return 1;}
    function format_string($s){return $s;}
    function fullname($u){return $u->name;}
    function get_enrolled_users($ctx,$cap,$g,...$args){
        $out=[];
        foreach($cap==='mod/kanban:managecards'?[5]:[5,7,8,9,10,11] as $id){
            if(!$g || $GLOBALS['DB']->query("SELECT 1 FROM groups_members WHERE groupid=$g AND userid=$id")->fetchColumn()){
                $out[$id]=(object)['name'=>'User '.$id,'id'=>$id];
            }
        }
        return $out;
    }
    class context_module {static function instance($id){return $id;}}
    class required_capability_exception extends Exception {function __construct(...$args){}}
    function get_coursemodule_from_id(...$args){return (object)['id'=>9,'instance'=>10,'course'=>11];}
    function get_course($id){return (object)['id'=>$id];}
    function require_login(...$args){}
    function require_capability(...$args){}
    function groups_get_activity_group(...$args){return 44;}
    function has_capability($cap,$ctx){return $GLOBALS['actor']==='teacher';}
    function get_string($key,...$args){return $key;}
    $DB=new class extends PDO {
        function __construct(){parent::__construct('sqlite::memory:');}
        function get_record(...$args){return (object)['id'=>10];}
        function get_field_sql(...$args){return 0;}
        function start_delegated_transaction(){
            if($this->inTransaction())return new class{function allow_commit(){}function rollback($e){throw $e;}};
            $this->beginTransaction();return $this;
        }
        function get_recordset_sql($sql,$params){
            $rows=$this->get_records_sql($sql,$params);
            return new class($rows) extends ArrayIterator{function close(){}};
        }
        function record_exists_select($table,$where,$args){return (bool)$this->get_records_sql("SELECT 1 FROM $table WHERE $where",$args);}
        function get_records($table,$params,$order){return $this->get_records_sql("SELECT * FROM $table WHERE cardid=?",array_values($params));}
        function allow_commit(){$this->commit();}
        function rollback($e=null):bool{parent::rollBack();throw $e;}
        function delete_records(...$args){}
        function set_field(...$args){}
        function insert_record($table,$obj){
            $data=(array)$obj;
            if($table==='kanban_cards'){$data=array_intersect_key($data,array_flip(['kanbanid','title','groupid','creatorid','assigned_to','workflow_state']));}
            $sql="INSERT INTO $table (".implode(',',array_keys($data)).") VALUES (".implode(',',array_fill(0,count($data),'?')).")";
            $this->prepare($sql)->execute(array_values($data));
            return (int)$this->lastInsertId();
        }
        function get_in_or_equal($ids){return ['IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids];}
        function get_records_sql($sql,$params){
            $st=$this->prepare(str_replace(['{','}'],'',$sql));
            $st->execute($params);
            $rows=$st->fetchAll(PDO::FETCH_OBJ);return str_contains($sql,'SELECT c.id')?array_column($rows,null,'id'):$rows;
        }
    };
    $DB->exec("CREATE TABLE kanban_cards(id INTEGER PRIMARY KEY,kanbanid INTEGER,title TEXT,groupid INTEGER,creatorid INTEGER,assigned_to INTEGER,workflow_state TEXT);
        CREATE TABLE kanban_card_history(id INTEGER PRIMARY KEY,cardid INTEGER,userid INTEGER,action TEXT,details TEXT,timecreated INTEGER);
        CREATE TABLE kanban_card_assignees(cardid INTEGER,userid INTEGER)");
    function check($condition,$label){if(!$condition){throw new Exception($label);} echo "PASS $label\n";}

    function reject($code,$f){
        try{$f();throw new Exception('Accepted invalid request '.$code);}catch(moodle_exception $e){check($code===$e->getMessage(),$code);}
    }
    $actor='teacher'; $USER=(object)['id'=>5]; $sent=0; $blocked=0;
    $DB->exec("CREATE TABLE groups_members(groupid INT,userid INT);
    INSERT INTO groups_members VALUES (44,5),(44,7),(44,8),(45,9),(45,10),(46,11),(45,99);
    CREATE TABLE kanban_members(kanbanid INT,groupid INT,userid INT,student_role TEXT);
    INSERT INTO kanban_members VALUES (10,44,7,'leader'),(10,45,9,'leader');
    CREATE TABLE attachments(cardid INT,name TEXT)");
    $cm=get_coursemodule_from_id();
    $groups=A::groups($cm);
    $v=array_column($groups,'version','id');
    $both=[44=>$v[44],45=>$v[45]];
    $one=[44=>$v[44]];
    $picker=A::picker($cm,44);
    check($picker['targets'][0]['leadername']==='User 7' && $picker['targets'][0]['count']===2,'group and leader preview');
    check(array_keys($groups[45]['users'])===[9,10] && !isset($groups[44]['users'][5]),'exclude staff and inactive users');
    function submit($mode,$versions,$ids=[],$key=1){
        global $cm;
        $request=['cmid'=>9,'kanbanid'=>10,'columnid'=>3,'title'=>'Task','description'=>'','duedate'=>time()+3600,'taskurl'=>'','assignees'=>$ids];
        return A::create($cm,$request,$mode,$versions,str_pad($key,24,'0',STR_PAD_LEFT),['file']);
    }
    reject('assignmentgrouprequired',fn()=>submit('people',$one,[9]));
    reject('assignneedleader',fn()=>submit('whole',[46=>$v[46]]));
    reject('teamdenied',fn()=>submit('whole',[47=>'x']));
    reject('assignchanged',fn()=>submit('bulk',[44=>$v[44],45=>'stale']));
    $blocked=45;
    reject('errorwiplimit',fn()=>submit('bulk',$both));
    check(!$sent && !$DB->query('SELECT COUNT(*) FROM kanban_cards')->fetchColumn() && !$DB->query('SELECT COUNT(*) FROM attachments')->fetchColumn(),'later WIP failure rolls back earlier group');
    $blocked=0;
    $result=submit('bulk',$both);
    check($result['cardids']===[1,2] && $result['files']===2 && $sent===2,'one card and file per group');
    check(kanban_get_card_assignee_ids(1)===[7,8] && kanban_get_card_assignee_ids(2)===[9,10],'independent recipients');
    check(submit('bulk',$both)['cardids']===[1,2] && $sent===2,'retry without duplicate notification');
    reject('error_conflict',fn()=>submit('whole',$one));
    $DB->exec("UPDATE kanban_cards SET title='Edited',workflow_state='completed' WHERE id=1; DELETE FROM attachments WHERE cardid=1;");
    kanban_log_card_change(1,'updated','Edited');
    check($DB->query("SELECT COUNT(*) FROM kanban_cards WHERE id=2 AND title='Task' AND workflow_state='notstarted'")->fetchColumn()===1 &&
        $DB->query('SELECT COUNT(*) FROM attachments WHERE cardid=2')->fetchColumn()===1 &&
        $DB->query('SELECT COUNT(*) FROM kanban_card_history WHERE cardid=2')->fetchColumn()===2,'E05 independent status, title, file and history');
    $person=submit('people',$one,[8],2);
    check(kanban_get_card_assignee_ids($person['cardid'])===[8],'individual only');
    reject('error_conflict',fn()=>submit('whole',$one,[],2));
    check(A::subtask_recipients($cm,(object)['id'=>3,'groupid'=>44],[5,7,8])===[8],'individual subtask scope');
    $actor='leader';$USER->id=7;
    reject('assignmentgrouprequired',fn()=>submit('bulk',$one,[],3));
    reject('teamdenied',fn()=>submit('whole',[45=>$v[45]],[],3));
    $whole=submit('whole',$one,[],3);
    check(A::subtask_recipients($cm,(object)['id'=>$whole['cardid'],'groupid'=>44],[5,7,8])===[7,8],'whole team eligible for subtasks');
    $DB->exec('DELETE FROM groups_members WHERE userid=8');
    reject('assignchanged',fn()=>submit('whole',$one,[],4));
    check(A::subtask_recipients($cm,(object)['id'=>$whole['cardid'],'groupid'=>44],[7,8])===[7],'removed recipient cannot be assigned');
    $actor='student';$USER->id=8;
    reject('teamdenied',fn()=>submit('people',$one,[8],5));
}
