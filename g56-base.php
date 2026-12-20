<?php
// CLI only. Reuse the isolated plugin schema and Moodle stubs from G2.
if (PHP_SAPI !== 'cli') exit;
define('G3_FIXTURE', true);
require __DIR__.'/g56-fixture.php';
use mod_kanban\local\project_schedule as Schedule;
use mod_kanban\local\final_work as Work;
use mod_kanban\local\board_team as Team;
use mod_kanban\external\card_api as API;
require "$dir/classes/local/final_work.php";
function set_config($key,$value,$component){$GLOBALS['config'][$key]=$value;return true;}
function userdate($stamp){return gmdate('Y-m-d H:i',$stamp);}
function fullname($person){return $person->name??$person->firstname;}
class moodle_url {
    function __construct(private $path, private $params){}
    function out(...$a){return $this->path.'?'.http_build_query($this->params);}
    static function make_pluginfile_url(...$a){return new self('/pluginfile',[]);}
}
class FakeFile {
    function __construct(public $fields){}
    function get_source(){return $this->fields['source'];}
    function get_userid(){return $this->fields['userid'];}
    function get_timecreated(){return $this->fields['timecreated'];}
    function get_itemid(){return $this->fields['itemid'];}
    function get_filename(){return $this->fields['filename'];}
    function get_filepath(){return '/';}
}
class FakeFiles {
    public $all=[];
    function get_area_files($c,$m,$a,$g,...$args){return array_reverse(array_values($this->all[$g]??[]));}
    function file_exists($c,$m,$a,$g,$p,$name){return isset($this->all[$g][$name]);}
    function create_file_from_pathname($fields,$path){return $this->all[$fields['itemid']][$fields['filename']]=new FakeFile($fields);}
}
define('IGNORE_MISSING',0);
function get_coursemodule_from_instance(...$args){return (object)['id'=>21];}
function get_fast_modinfo($course){return new class{
    function get_instances_of($name){return [(object)['id'=>9,'instance'=>10,'course'=>2,'groupingid'=>11,'uservisible'=>true]];}
    function get_cm($id){return (object)['id'=>$id,'groupingid'=>11,'uservisible'=>true];}
};}
$DB->exec("CREATE TABLE groups(id INTEGER PRIMARY KEY,courseid INT);
    INSERT INTO groups VALUES (44,2),(45,2),(46,3);
    CREATE TABLE groupings_groups(id INTEGER PRIMARY KEY,groupingid INT, groupid INT);
    INSERT INTO groupings_groups VALUES(1,11,44),(2,11,45);
    CREATE TABLE user(id INTEGER PRIMARY KEY,deleted INT,name TEXT);
    INSERT INTO user VALUES(2,0,'Leader');
    CREATE TABLE assign(id INTEGER PRIMARY KEY,course INT,teamsubmission INT,teamsubmissiongroupingid INT,duedate INT,cutoffdate INT);
    CREATE TABLE assign_submission(id INTEGER PRIMARY KEY,assignment INT,groupid INT,userid INT,latest INT,status TEXT,timemodified INT)");
$cm=get_coursemodule_from_id();$ctx=new context_module;
function board(){return $GLOBALS['DB']->get_record('kanban',['id'=>10]);}
