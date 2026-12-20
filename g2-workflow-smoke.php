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
 function get_coursemodule_from_id(...$a){return (object)['id'=>9,'course'=>2,'instance'=>10,'groupingid'=>11];}
 function get_course($id){return (object)['id'=>$id,'maxbytes'=>120];}
 function get_config(...$a){return $GLOBALS['config'][$a[1]??'']??false;}
 function get_string($key,...$args){return $GLOBALS["g4strings"][$key]??$key;}
 function require_login(...$a){}
 function has_capability($cap,$ctx,$uid=null){return ($uid??$GLOBALS['USER']->id)===1||in_array($cap,['mod/kanban:view','mod/kanban:updateprogress','mod/assign:view'],true);}
 function require_capability($cap,$ctx){if(!has_capability($cap,$ctx))throw new required_capability_exception();}
 function is_enrolled(...$a){return true;}
 function isguestuser(){return false;}
 function groups_get_activity_groupmode($cm){return 1;}
 function groups_get_all_groups($course,$u,$grouping){$groups=[44=>(object)['id'=>44,'name'=>'Nhóm thử'],45=>(object)['id'=>45,'name'=>'Team B']];return $u===0?$groups:array_intersect_key($groups,[($u===4?45:44)=>true]);}
 function groups_is_member($group,$uid){return isset(groups_get_all_groups(2,(int)$uid,11)[$group]);}
 function groups_get_activity_group(...$a){return 44;}
 function groups_get_members($group,...$a){return get_enrolled_users(null,'mod/kanban:updateprogress',$group);}
 function get_enrolled_users($ctx,$cap,$group,...$a){$out=[];foreach($cap==='mod/kanban:managecards'?[1]:[2,3,4,5] as $i)if(!$group||groups_is_member($group,$i))$out[$i]=(object)['id'=>$i];return $out;}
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
    function record_exists_sql($s,$p){return false;}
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
 if(defined('G3_FIXTURE'))return;
 $r=task(1);
 denied(fn()=>API::create_card(10,1,9,'Late','',time()+10000,'',[2]),'late required task','afterboarddeadline');
 denied(fn()=>API::update_card($r,9,'Late','',time()+10000,'',[2]),'late teacher edit','afterboarddeadline');
 actor(2);
 denied(fn()=>API::save_subtask($r,9,0,'Late',3,'',time()+7000),'child exceeds task deadline');
 actor(1);
 ok(card($r)->workflow_state==='notstarted','default state');
 denied(fn()=>API::create_card(10,3,9,'Invalid','',time()+6000,'',[2]),'create in completed','workflowcolumn');
 denied(fn()=>API::move_card($r,3,9),'skip review by dragging','invaliddonemove');
 denied(fn()=>API::update_progress($r,9,'completed'),'skip review by API');
 actor(2);
 denied(fn()=>API::update_card($r,9,'Changed','',time()+1000,'',[3]),'leader edits required');
 denied(fn()=>API::delete_card($r,9),'leader deletes required');
 $old=card($r)->timemodified;
 API::move_card($r,2,9,0,$old);
 ok(card($r)->workflow_state==='inprogress','start by dragging');
 denied(fn()=>API::transition_card($r,9,'review',$old,'',$url),'stale version','error_conflict');
 denied(fn()=>API::update_progress($r,9,'review'),'require evidence','error_submission_required');
 foreach([0,1] as $shared){
    $DB->set_field('kanban','sharedwork',$shared,['id'=>10]);
    actor(2);
    $s=API::save_subtask($r,9,0,'Part',3)['id'];
    $own=API::save_subtask($r,9,0,'Leader part',2)['id'];
    denied(fn()=>API::update_progress($r,9,'review',$url),'pending children','reviewblocked');
    denied(fn()=>API::submit_member_work($s,9,'Other'),'submit another person');
    actor(3);
    denied(fn()=>API::save_subtask($r,9,$own,'Edit',3),'member reassigns another person');
    denied(fn()=>API::submit_member_work($s,9),'empty submission');
    $old=card($r)->timemodified;
    API::submit_member_work($s,9,'First','',$old);
    actor(2);
    denied(fn()=>API::review_member_work($s,9,'accepted','',$old),'stale subtask review','error_conflict');
    actor(3);
    denied(fn()=>API::review_member_work($s,9,'accepted'),'self review');
    actor(2);
    denied(fn()=>API::review_member_work($s,9,'revision',' '),'empty feedback','memberwork_review_comment_required');
    API::review_member_work($s,9,'revision','More detail');
    actor(3);
    API::submit_member_work($s,9,'Second',$url);
    actor(2);
    API::review_member_work($s,9,'accepted');
    ok($DB->count_records('kanban_member_work_messages',['subtaskid'=>$s])===3,'two attempts and response, sharing '.$shared);
    denied(fn()=>API::delete_subtask($s,9),'preserve evidence','workprotected');
    $files['member_work_submission'][$own]=[new class{function get_filename(){return 'member.pdf';}}];
    API::submit_member_work($own,9);
    denied(fn()=>API::review_member_work($own,9,'accepted'),'leader self review');
    actor(4);
    ok(!kanban_get_accessible_card_attachment(get_course(2),get_coursemodule_from_id(),new context_module,'member_work_submission',[$own,'member.pdf']),'outside group file denied');
    actor(1);
    ok((bool)kanban_get_accessible_card_attachment(get_course(2),get_coursemodule_from_id(),new context_module,'member_work_submission',[$own,'member.pdf']),'teacher reviews leader evidence');
    API::review_member_work($own,9,'accepted');
 }
 actor(2);
 API::update_progress($r,9,'review',$url);
 denied(fn()=>API::transition_card($r,9,'completed'),'leader cannot approve required');
 actor(1);
 denied(fn()=>API::request_revision($r,9,' '),'no reason','revisioncommentrequired');
 API::request_revision($r,9,'Fix the diagram');
 ok(card($r)->workflow_state==='revision' && card($r)->columnid===2,'returned to doing with reason');
 actor(2);
 API::update_progress($r,9,'review',$url.'/v2');
 actor(1);
 API::transition_card($r,9,'completed');
 ok(card($r)->reviewedby===1 && card($r)->columnid===3,'required accepted');
 actor(2);
 denied(fn()=>API::move_card($r,2,9),'leader reopens completed');
 actor(1);
 API::transition_card($r,9,'inprogress');
 ok(card($r)->workflow_state==='inprogress','teacher reopens');
 $i=task(2,[3]);
 API::update_card($i,9,'My task','',time()+3000,'',[3]);
 ok(card($i)->title==='My task','leader edits internal');
 actor(3);
 denied(fn()=>API::update_card($i,9,'No','',time()+1000,'',[3]),'member edits task');
 $DB->set_field('kanban_columns','wip_limit',1,['id'=>2]);
 denied(fn()=>API::update_progress($i,9,'inprogress'),'WIP button','errorwiplimit');
 denied(fn()=>API::move_card($i,2,9),'WIP drag','errorwiplimit');
 $DB->set_field('kanban_columns','wip_limit',0,['id'=>2]);
 API::update_progress($i,9,'inprogress');
 API::transition_card($i,9,'review',0,'',$url);
 actor(2);
 API::request_revision($i,9,'Revise');
 actor(3);API::update_progress($i,9,'review',$url.'/v2');
 actor(2);API::transition_card($i,9,'completed');
 ok(card($i)->reviewedby===2 && card($i)->revisioncount===1,'internal accepted after revision without children');
 $draft=task(2,[3]);API::delete_card($draft,9);ok(!card($draft),'delete clean draft');
 actor(1);API::delete_card($r,9);
 ok(card($r)->workflow_state==='archived' && $DB->record_exists('kanban_card_comments',['cardid'=>$r]) && card($r)->submission_url===$url.'/v2','archive preserves evidence');
 denied(fn()=>API::delete_card($r,9),'archived task protected');
 denied(fn()=>API::save_subtask($r,9,0,'bad',3),'archived children protected');
 denied(fn()=>Columns::delete_column(2,9),'mandatory column','workflowcolumn');
 $self=task(2,[2]);
 API::update_progress($self,9,'inprogress');
 API::update_progress($self,9,'review',$url);
 denied(fn()=>API::transition_card($self,9,'completed'),'leader cannot approve own internal submission');
 actor(1);API::transition_card($self,9,'completed');
 ok(card($self)->reviewedby===1,'independent teacher accepts leader submission');
 $legacy=task(1,[3]);
 $DB->delete_records('kanban_card_history',['cardid'=>$legacy]);
 $DB->delete_records('kanban_card_assignees',['cardid'=>$legacy]);
 $DB->set_field('kanban_cards','assigned_to',3,['id'=>$legacy]);
 actor(3);API::update_progress($legacy,9,'inprogress');
 actor(2);API::update_progress($legacy,9,'review',$url);
 denied(fn()=>API::transition_card($legacy,9,'completed'),'legacy remains teacher reviewed');
 actor(1);API::transition_card($legacy,9,'completed');
 ok(card($legacy)->reviewedby===1,'legacy card retained');
 $k=task(2,[3]);
 $stale=card($k)->timemodified-1;
 denied(fn()=>API::delete_card_file($k,9,'hash',$stale),'stale file deletion','error_conflict');
 denied(fn()=>API::set_card_cover($k,9,'hash',false,$stale),'stale cover','error_conflict');
 $version=card($k)->timemodified;
 API::update_card($k,9,'Urgent','',time()+3000,'',[3],0,'',$version,'high');
 denied(fn()=>API::update_card($k,9,'Stale','',time()+3000,'',[3],0,'',$version,'low'),'stale priority','error_conflict');
 ok(card($k)->priority==='high' && card($k)->title==='Urgent','preserve current version');
 $DB->set_field('kanban','boarddeadline',time()-1,['id'=>10]);
 denied(fn()=>API::update_progress($k,9,'inprogress'),'board closed','boardclosed');
 ok(!\core\lock\lock_config::$held,'all locks released');
}
