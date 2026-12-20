<?php
// Isolated CLI smoke test. No Moodle bootstrap, external services or persistent database.
namespace core_external {
    class external_api {
        public static function validate_parameters($schema,$params) {return $params;}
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
    class board_team {
        static function resolve_group($cm,$g){return $g;}
        static function is_leader($cm,$g){return $GLOBALS['actor']==='leader';}
        static function assignment_roster($cm,$g){return [8=>true];}
        static function require_open($board,$context){}
        static function assignment($cm,$group,$ids){return [$group,7];}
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
    function kanban_validate_and_get_column($id,$board,$cm,$cap){return (object)['id'=>$id,'statekey'=>'notstarted'];}
    function kanban_validate_assignee_list($cm,$ids){return $ids;}
    function kanban_check_wip_limit(...$args){return true;}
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
        function start_delegated_transaction(){$this->beginTransaction();return $this;}
        function allow_commit(){$this->commit();}
        function rollback($e=null):bool{parent::rollBack();throw $e;}
        function delete_records(...$args){}
        function set_field(...$args){}
        function insert_record($table,$obj){
            $data=(array)$obj;
            if($table==='kanban_cards'){$data=array_intersect_key($data,array_flip(['groupid','creatorid','assigned_to','workflow_state']));}
            $sql="INSERT INTO $table (".implode(',',array_keys($data)).") VALUES (".implode(',',array_fill(0,count($data),'?')).")";
            $this->prepare($sql)->execute(array_values($data));
            return (int)$this->lastInsertId();
        }
        function get_in_or_equal($ids){return ['IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids];}
        function get_records_sql($sql,$params){
            $st=$this->prepare(str_replace('{kanban_card_history}','kanban_card_history',$sql));
            $st->execute($params);
            return $st->fetchAll(PDO::FETCH_OBJ);
        }
    };
    $DB->exec("CREATE TABLE kanban_cards(id INTEGER PRIMARY KEY,groupid INTEGER,creatorid INTEGER,assigned_to INTEGER,workflow_state TEXT);
        CREATE TABLE kanban_card_history(id INTEGER PRIMARY KEY,cardid INTEGER,userid INTEGER,action TEXT,details TEXT,timecreated INTEGER);
        CREATE TABLE kanban_card_assignees(cardid INTEGER,userid INTEGER)");
    function check($condition,$label){if(!$condition){throw new Exception($label);} echo "PASS $label\n";}
    function create_task($role,$id){
        global $actor,$USER;
        $actor=$role;
        $USER=(object)['id'=>$id];
        return card_api::create_card(10,3,9,'Task','',time()+3600,'',[8])['cardid'];
    }
    $required=create_task('teacher',5);
    $internal=create_task('leader',7);
    check(task_type::for_cards([$required,$internal])===[$required=>'required',$internal=>'internal'],'teacher and leader creation');
    check($DB->query("SELECT creatorid FROM kanban_cards WHERE groupid=44 AND assigned_to=8 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)===[5,7],'creator, scope and recipient');
    try {create_task('student',8);throw new Exception('member created task');} catch(required_capability_exception $e){}
    check($DB->query("SELECT COUNT(*) FROM kanban_cards")->fetchColumn()===2,'member denied');
    $DB->exec("INSERT INTO kanban_cards(id,workflow_state) VALUES(3,'completed')");
    kanban_log_card_change(3,'created','Old');
    check(task_type::for_cards([3])===[3=>'legacy'] && $DB->query('SELECT workflow_state FROM kanban_cards WHERE id=3')->fetchColumn()==='completed','legacy approval unchanged');
    kanban_log_card_change(1,'created_internal','Conflict');
    check(task_type::for_cards([1,2,3])===[1=>'legacy',2=>'internal',3=>'legacy'],'conflicting history');
    check(task_type::for_cards([])===[],'empty board');
    $DB->exec("CREATE TRIGGER fail BEFORE INSERT ON kanban_card_history BEGIN SELECT RAISE(ABORT,'test rollback'); END");
    try {create_task('teacher',5);throw new Exception('expected rollback');}catch(PDOException $e){if(!str_contains($e->getMessage(),'test rollback')){throw $e;}}
    check($DB->query('SELECT COUNT(*) FROM kanban_cards')->fetchColumn()===3 && $DB->query('SELECT COUNT(*) FROM kanban_card_assignees')->fetchColumn()===2,'rollback on history failure');
}
