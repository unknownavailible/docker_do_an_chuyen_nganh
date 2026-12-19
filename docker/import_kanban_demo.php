<?php
// CLI only. Pass the user and task CSV paths, then --apply. Never removes existing data.
if (PHP_SAPI !== 'cli') {
    exit;
}
if (!isset($argv[1], $argv[2])) {
    fwrite(STDERR, "Usage: php import_kanban_demo.php users.csv tasks.csv [--apply]\n");
    exit(1);
}
foreach ([$argv[1], $argv[2]] as $path) {
    if (!is_file($path) || !is_readable($path)) {
        fwrite(STDERR, "Cannot read CSV: $path\n");
        exit(1);
    }
}
define('CLI_SCRIPT', true);
require '/var/www/html/config.php';
require_once $CFG->dirroot . '/user/lib.php';
require_once $CFG->dirroot . '/course/lib.php';
require_once $CFG->dirroot . '/course/modlib.php';
require_once $CFG->dirroot . '/group/lib.php';
require_once $CFG->dirroot . '/mod/kanban/lib.php';
$CFG->noemailever = true;
$admin = get_admin();
\core\session\manager::set_user($admin);

function demo_rows(string $path): Generator {
    $fp = @fopen($path, 'rb');
    if (!$fp) {
        fwrite(STDERR, "Cannot open CSV: $path\n");
        exit(1);
    }
    if (fread($fp, 3) !== "\xEF\xBB\xBF") {
        rewind($fp);
    }
    $keys = fgetcsv($fp, 0, ',', '"', '');
    if (!$keys || $keys === [null]) {
        fwrite(STDERR, "Missing CSV header: $path\n");
        exit(1);
    }
    $line = 1;
    while ($row = fgetcsv($fp, 0, ',', '"', '')) {
        $line++;
        if ($row !== [null]) {
            if (count($keys) !== count($row)) {
                fwrite(STDERR, sprintf("%s record %d: expected %d fields, got %d\n", $path, $line, count($keys), count($row)));
                exit(1);
            }
            yield $line => array_combine($keys, $row);
        }
    }
    fclose($fp);
}

$users = $projects = $courses = $enrolled = [];
$emails = [];
foreach (demo_rows($argv[1]) as $line => $row) {
    $name = $row['username'] = core_text::strtolower(trim($row['username'] ?? ''));
    $email = $row['email'] = core_text::strtolower(trim($row['email'] ?? ''));
    if (!$name || !validate_email($email) || isset($users[$name]) || isset($emails[$email]) ||
            $DB->record_exists('user', ['username' => $name]) ||
            $DB->record_exists('user', ['email' => $email, 'deleted' => 0])) {
        throw new Exception("Duplicate or invalid username/email in users CSV at record $line");
    }
    $emails[$email] = true;
    if (empty($row['password'])) {
        $row['password'] = getenv('KANBAN_DEMO_PASSWORD');
        if (!$row['password']) {
            throw new Exception("Missing demo password at record $line");
        }
    }
    $users[$name] = $row;
    foreach ([1, 2, 3] as $i) {
        $code = $row['course'.$i];
        if ($code !== '') {
            if ($row['role'.$i] !== 'student') {
                throw new Exception('Expected student role');
            }
            $enrolled[$code][$name] = true;
        }
    }
}
foreach (demo_rows($argv[2]) as $row) {
    $row['assignee_username'] = core_text::strtolower(trim($row['assignee_username'] ?? ''));
    $code = $row['course_shortname'];
    $project = $row['project_id'];
    $task = $row['task_id'];
    $child = $row['small_task_id'];
    if (!isset($enrolled[$code][$row['assignee_username']]) || isset($projects[$code][$project][$task][$child])) {
        throw new Exception('Invalid assignment or duplicate child task');
    }
    $courses[$code] = $row['course_name'];
    $projects[$code][$project][$task][$child] = $row;
}
foreach ($enrolled as $code => $members) {
    if (!isset($courses[$code]) || $DB->record_exists('course', ['shortname' => $code])) {
        throw new Exception('Missing or existing course: '.$code);
    }
}
if (!$users || !$projects) {
    throw new Exception('Empty demo dataset');
}
if (($argv[3] ?? '') !== '--apply') {
    exit("Preflight only. Use --apply to import.\n");
}
$now = time();
$role = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$manual = enrol_get_plugin('manual');
$transaction = $DB->start_delegated_transaction();
try {
    $ids = [];
    foreach ($users as $name => $row) {
        $user = array_intersect_key($row, array_flip(['username', 'password', 'firstname', 'lastname', 'email']));
        $ids[$name] = user_create_user((object)($user + [
            'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id,
        ]), true, false);
    }
    $year = (int)date('Y') - (date('n') < 8 ? 1 : 0);
    $term = ['name' => date('n') >= 8 || date('n') == 1 ? 'Học kỳ 1' : 'Học kỳ 2',
        'academicyear' => $year . '-' . ($year + 1)];
    $termid = $DB->get_field('kanban_terms', 'id', $term) ?: $DB->insert_record('kanban_terms',
        $term + ['sortorder' => 1, 'timecreated' => $now, 'timemodified' => $now]);
    foreach ($projects as $code => $boards) {
        $course = create_course((object)['fullname' => $courses[$code], 'shortname' => $code,
            'category' => 1, 'format' => 'topics', 'visible' => 1, 'groupmode' => SEPARATEGROUPS,
            'startdate' => $now - 14 * DAYSECS, 'enddate' => 0]);
        $DB->insert_record('kanban_term_courses', ['courseid' => $course->id, 'termid' => $termid]);
        $enrol = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        // A learner may work on multiple boards but must belong to a single group per course.
        $group = groups_create_group((object)['courseid' => $course->id, 'name' => 'Lớp '.$code]);
        foreach ($enrolled[$code] as $name => $_) {
            $manual->enrol_user($enrol, $ids[$name], $role);
            groups_add_member($group, $ids[$name]);
        }
        foreach ($boards as $project => $tasks) {
            $first = reset($tasks);
            $title = reset($first)['project_name'];
            $module = add_moduleinfo((object)[
                'modulename' => 'kanban', 'module' => $DB->get_field('modules', 'id', ['name' => 'kanban'], MUST_EXIST),
                'course' => $course->id, 'section' => 0, 'name' => $title, 'introformat' => FORMAT_HTML,
                'intro' => 'Dữ liệu mẫu · '.s($project), 'visible' => 1, 'groupmode' => SEPARATEGROUPS,
                'finalsubmissionpolicy' => 'leader', 'sharedwork' => 0,
            ], $course);
            $board = $module->instance;
            $columns = $DB->get_records_menu('kanban_columns', ['kanbanid' => $board], '', 'statekey,id');
            $position = 0;
            foreach ($tasks as $task => $children) {
                $first = reset($children);
                $assignees = array_values(array_unique(array_map(fn($r) => $ids[$r['assignee_username']], $children)));
                $leader = $assignees[0];
                // Synthetic workflow examples. Preserve every original child assignment.
                $state = $project === 'PROJ01' || $position < 2 ? 'completed' :
                    ($position === 2 ? 'review' : ($position < 6 ? 'inprogress' : 'notstarted'));
                $done = $state === 'completed';
                $submitted = $done || $state === 'review';
                $due = $now + ($done ? -2 : ($position === 3 ? -1 : ($position === 4 ? 1 : $position + 1))) * DAYSECS;
                $card = $DB->insert_record('kanban_cards', [
                    'kanbanid' => $board, 'columnid' => $columns[$state === 'review' ? 'inprogress' : $state],
                    'groupid' => $group, 'creatorid' => $admin->id, 'title' => $first['task_name'],
                    'description' => 'Dữ liệu mẫu · '.$project.' · '.$task, 'assigned_to' => $leader,
                    'group_leaderid' => $leader, 'duedate' => $due, 'sortorder' => $position,
                    'priority' => $position === 3 ? 'high' : ($position > 6 ? 'low' : 'medium'),
                    'pinned' => $position === 3, 'workflow_state' => $state,
                    'submittedby' => $submitted ? $leader : 0, 'submittedtime' => $submitted ? $now - 4 * DAYSECS : 0,
                    'reviewedby' => $done ? $admin->id : 0, 'reviewedtime' => $done ? $now - 3 * DAYSECS : 0,
                    'timecreated' => $now - 10 * DAYSECS, 'timemodified' => $now,
                ]);
                kanban_set_card_assignees($card, $assignees);
                kanban_log_card_change($card, 'created', 'Nhập dữ liệu mẫu từ CSV');
                foreach (array_values($children) as $index => $child) {
                    $uid = $ids[$child['assignee_username']];
                    $status = $submitted ? 'accepted' : ($state === 'inprogress' && !$index ? 'submitted' : 'inprogress');
                    $sent = $status !== 'inprogress';
                    $DB->insert_record('kanban_card_subtasks', [
                        'cardid' => $card, 'title' => $child['small_task_name'], 'assigneeid' => $uid,
                        'description' => 'Dữ liệu mẫu · '.$child['small_task_id'], 'sortorder' => $index,
                        'status' => $status, 'done' => (int)$submitted, 'donebyid' => $submitted ? $leader : 0,
                        'donetime' => $submitted ? $now - 5 * DAYSECS : 0, 'duedate' => $due,
                        'timecreated' => $now - 9 * DAYSECS, 'submittedbyid' => $sent ? $uid : 0,
                        'submittedtime' => $sent ? $now - 6 * DAYSECS : 0,
                        'submissioncontent' => $sent ? 'Minh họa · '.$child['small_task_name'] : '',
                        'reviewedbyid' => $submitted ? $leader : 0, 'reviewedtime' => $submitted ? $now - 5 * DAYSECS : 0,
                    ]);
                }
                if ($submitted) {
                    get_file_storage()->create_file_from_string([
                        'contextid' => context_module::instance($module->coursemodule)->id,
                        'component' => 'mod_kanban', 'filearea' => 'submission_files', 'itemid' => $card,
                        'filepath' => '/', 'filename' => 'bao-cao-mau.txt', 'userid' => $leader,
                    ], "Báo cáo minh họa · ".$title."\n".implode("\n", array_column($children, 'small_task_name')));
                }
                $position++;
            }
        }
        rebuild_course_cache($course->id, true);
        echo $code.' '.count($boards)." boards\n";
    }
    $transaction->allow_commit();
} catch (Throwable $error) {
    $transaction->rollback($error);
}
echo "Import committed.\n";
