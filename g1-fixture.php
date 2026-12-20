<?php
// Isolated SQLite fixture. Actual plugin APIs and workflow, no Moodle database or network.
namespace core_external {
 class external_api {
    static function validate_context($c){}
    static function validate_parameters($schema,$args){return $args;}
 }
 class external_function_parameters {}
 class external_multiple_structure {}
 class external_value {}
}
namespace core\lock {
 class lock_config {
    static $held=[];
    static function get_lock_factory($k){return new self;}
    function get_lock($key,$timeout){
        if(isset(self::$held[$key]))return false;
        self::$held[$key]=1;
        return new class($key){function __construct(private $key){}function release(){unset(lock_config::$held[$this->key]);}};
    }
 }
}
namespace mod_kanban\event {
 class card_created {static function create($a){return new self;} function trigger(){}}
 class team_changed {static function create($a){$GLOBALS["audit"][]=$a;return new self;}function trigger(){}}
 class card_updated extends card_created {}
 class card_deleted extends card_created {}
 class card_moved extends card_created {}
 class comment_created extends card_created {}
}
namespace mod_kanban\external {
 function kanban_notify_member_work_assignee(...$a){}
 function kanban_notify_member_work_status(...$a){}
}
namespace {
 use mod_kanban\external\card_api as API;
 use mod_kanban\external\column_api as Columns;
 use mod_kanban\local\task_policy as Policy;
 if(PHP_SAPI!=='cli')exit;
 error_reporting(E_ALL);
 set_error_handler(function($n,$m,$f,$l){throw new ErrorException($m,0,$n,$f,$l);});
 foreach(explode(' ','MOODLE_INTERNAL PARAM_ALPHANUM PARAM_ALPHA PARAM_INT PARAM_TEXT PARAM_RAW PARAM_BOOL PARAM_URL VALUE_DEFAULT MUST_EXIST CONTEXT_MODULE SQL_PARAMS_NAMED DAYSECS') as $c)define($c,1);
 $dir=__DIR__.'/plugins/mod_kanban';
 require "$dir/classes/external/card_api.php";
 require "$dir/classes/external/column_api.php";
 foreach(['contribution/evidence_summary','project_schedule','task_type','board_groups','board_team','task_assignment','board_write','task_policy','workflow_service'] as $c)require "$dir/classes/local/$c.php";
 class moodle_exception extends Exception {function __construct($key,...$a){parent::__construct($key);}}
 class required_capability_exception extends moodle_exception {function __construct(...$a){parent::__construct('denied');}}
 class invalid_parameter_exception extends moodle_exception {}
 class context_module {public $id=99,$contextlevel=1;static function instance($id){return new self;}}
 class context_course extends context_module {}
 function get_coursemodule_from_id(...$a){return $GLOBALS['DB']->get_record('course_modules',['id'=>9]);}
 function get_course($id){return (object)['id'=>$id,'maxbytes'=>120,'groupmodeforce'=>!empty($GLOBALS['forced']),'groupmode'=>0];}
 function get_config(...$a){return $GLOBALS['config'][$a[1]??'']??false;}
 function get_string($key,...$args){return $GLOBALS["g4strings"][$key]??$key;}
 function require_login(...$a){}
 function has_capability($cap,$ctx,$uid=null){return ($uid??$GLOBALS['USER']->id)===1||in_array($cap,['mod/kanban:view','mod/kanban:updateprogress','mod/assign:view'],true);}
 function require_capability($cap,$ctx){if(!has_capability($cap,$ctx))throw new required_capability_exception();}
 function is_enrolled(...$a){return true;}
 function isguestuser(){return false;}
 function groups_get_activity_groupmode($cm){return $GLOBALS['mode'];}
 function groups_get_all_groups($course,$u=0,$grouping=0){global $DB; $groups=$DB->get_records('groups',['courseid'=>$course]);if($grouping)$groups=array_filter($groups,fn($g)=>$DB->record_exists("groupings_groups",["groupingid"=>$grouping,"groupid"=>$g->id]));return $u?array_filter($groups,fn($g)=>groups_is_member($g->id,$u)):$groups;}
 function groups_is_member($group,$uid){return $GLOBALS['DB']->record_exists('groups_members',['groupid'=>$group,'userid'=>$uid]);}
 function groups_get_activity_group(...$a){return 44;}
 function groups_get_members($group,...$a){return get_enrolled_users(null,'mod/kanban:updateprogress',$group);}
 function get_enrolled_users($ctx,$cap,$group,...$a){$out=[];foreach($cap==='mod/kanban:managecards'?[1]:[2,3,4,5,6,7] as $i)if(!$group||groups_is_member($group,$i))$out[$i]=(object)['id'=>$i];return $out;}
 function format_string($s){return $s;}
 function get_file_storage(){return $GLOBALS['storage']??new class{
    function get_area_files($ctx,$component,$area,$id,...$a){return $GLOBALS['files'][$area][$id]??[];}
    function get_file($ctx,$component,$area,$id,...$a){return $GLOBALS['files'][$area][$id][0]??false;}
 };}
 class Store extends PDO {
    function __construct($file){
        parent::__construct('sqlite::memory:');
        foreach(simplexml_load_file($file)->TABLES->TABLE as $table){
            $fields=[];
            foreach($table->FIELDS->FIELD as $f){
                $name=(string)$f['NAME'];
                $fields[]='"'.$name.'" '.($name==='id'?'INTEGER PRIMARY KEY':($f['TYPE']=='int'?'INTEGER':'TEXT')).
                    (isset($f['DEFAULT'])?' DEFAULT '.$this->quote((string)$f['DEFAULT']):'');
            }
            $this->exec('CREATE TABLE '.$table['NAME'].' ('.implode(',',$fields).')');
        }
        $this->exec("CREATE TABLE groups_members(id INTEGER PRIMARY KEY,groupid INT,userid INT);
            INSERT INTO groups_members(groupid,userid) VALUES (44,2),(44,3),(45,4),(44,5)");
    }
    function q($sql,$params=[]){$q=$this->prepare(str_replace(['{','}'],'',$sql));foreach($params as $key=>$val)$q->bindValue(is_int($key)?$key+1:$key,$val,is_int($val)?PDO::PARAM_INT:($val===null?PDO::PARAM_NULL:PDO::PARAM_STR));$q->execute();return $q;}
    function where($a){return implode(' AND ',array_map(fn($key)=>"$key = ?",array_keys($a)))?:'1';}
    function insert_record($t,$obj){$a=(array)$obj;$this->q("INSERT INTO $t (".implode(',',array_keys($a)).') VALUES ('.implode(',',array_fill(0,count($a),'?')).')',array_values($a));return (int)$this->lastInsertId();}
    function update_record($t,$obj){$a=(array)$obj;$id=$a['id'];unset($a['id']);$this->q("UPDATE $t SET ".implode(',',array_map(fn($k)=>"$k=?",array_keys($a)))." WHERE id=?",array_merge(array_values($a),[$id]));}
    function get_records_sql($sql,$p=[]){$rows=$this->q($sql,$p)->fetchAll(PDO::FETCH_OBJ);$out=[];foreach($rows as $r)$out[current((array)$r)]=$r;return $out;}
    function get_records($t,$a,$sort='',$fields='*'){return $this->get_records_sql("SELECT $fields FROM $t WHERE ".$this->where($a).($sort?" ORDER BY $sort":''),array_values($a));}
    function get_records_menu(...$args){return array_map(fn($r)=>array_values((array)$r)[1],$this->get_records(...$args));}
    function get_record($t,$a,$fields='*',$must=false){$r=$this->get_records($t,$a,'',$fields);if(!$r&&$must)throw new Exception('missing '.$t);return reset($r);}
    function get_field_sql($s,$p){return $this->q($s,$p)->fetchColumn();}
    function get_fieldset_sql($s,$p){return $this->q($s,$p)->fetchAll(PDO::FETCH_COLUMN);}
    function get_fieldset_select($t,$field,$where,$p){return $this->get_fieldset_sql("SELECT $field FROM $t WHERE $where",$p);}
    function get_field($t,$key,$a){return $this->get_field_sql("SELECT $key FROM $t WHERE ".$this->where($a),array_values($a));}
    function set_field($t,$key,$value,$a){$this->q("UPDATE $t SET $key=? WHERE ".$this->where($a),array_merge([$value],array_values($a)));}
    function delete_records($t,$a){$this->q("DELETE FROM $t WHERE ".$this->where($a),array_values($a));}
    function count_records_select($t,$where,$p){return $this->get_field_sql("SELECT COUNT(*) FROM $t WHERE $where",$p);}
    function count_records($t,$a){return $this->count_records_select($t,$this->where($a),array_values($a));}
    function record_exists_select(...$a){return (bool)$this->count_records_select(...$a);}
    function record_exists($t,$a){return (bool)$this->count_records($t,$a);}
    function record_exists_sql($s,$p){return (bool)$this->get_field_sql($s,$p);}
    function get_in_or_equal($ids){return ['IN ('.implode(',',array_fill(0,count($ids),'?')).')',array_values($ids)];}
    function get_manager(){return $this;}
    function table_exists($t){return true;}
    function start_delegated_transaction(){
        static $n=0;$id='save'.++$n;$this->exec("SAVEPOINT $id");
        return new class($this,$id){
            function __construct(private $db,private $id){}
            function allow_commit(){$this->db->exec("RELEASE $this->id");$this->id=null;}
            function rollback($e){$this->undo();throw $e;}
            function undo(){if($this->id){$this->db->exec("ROLLBACK TO $this->id");$this->allow_commit();}}
            function __destruct(){$this->undo();}
        };
    }
 }
 $DB=new Store("$dir/db/install.xml");
 $DB->insert_record('kanban',['id'=>10,'course'=>2,'sharedwork'=>0,'boarddeadline'=>time()+8000]);
 foreach([1=>'notstarted',2=>'inprogress',3=>'completed',4=>''] as $id=>$state)$DB->insert_record('kanban_columns',['id'=>$id,'kanbanid'=>10,'statekey'=>$state,'sortorder'=>$id,'title'=>'Column']);
 foreach([2=>'leader',3=>'member',5=>'member'] as $id=>$role)$DB->insert_record('kanban_members',['kanbanid'=>10,'groupid'=>44,'userid'=>$id,'student_role'=>$role]);
 function actor($id){$GLOBALS['USER']=(object)['id'=>$id];}
 function card($id){return $GLOBALS['DB']->get_record('kanban_cards',['id'=>$id]);}
 function task($user,$ids=[2,3]){actor($user);return API::create_card(10,1,9,'Project','',time()+6000,'',$ids)['cardid'];}
 function ok($result,$label){static $n=0;if(!$result)throw new Exception('FAIL '.$label);echo 'PASS '.++$n.' '.$label.PHP_EOL;}
 function denied($fn,$label,$error=null){try{$fn();}catch(moodle_exception $e){ok(!$error||$error===$e->getMessage(),$label.' ('.$e->getMessage().')');return;}throw new Exception('accepted '.$label);}
 $url='https://example.test/report';

}
