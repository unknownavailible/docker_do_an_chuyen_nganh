<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Upload a group's final Kanban submission.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

header('Content-Type: application/json; charset=utf-8');

$fail = static function (string $key, ?int $error = null, int $status = 400): void {
    http_response_code($status);
    echo json_encode(['status' => false, 'message' => get_string($key, 'mod_kanban', $error)]);
    exit;
};

try {
    $cmid = required_param('cmid', PARAM_RAW);
    $groupid = required_param('groupid', PARAM_RAW);
    if (!ctype_digit((string)$cmid) || !(int)$cmid || !ctype_digit((string)$groupid)) {
        $fail('finalsubmission_invalidrequest');
    }
    $cmid = (int)$cmid;
    $groupid = (int)$groupid;
    $cm = get_coursemodule_from_id('kanban', $cmid, 0, false, MUST_EXIST);
    $course = get_course($cm->course);
    require_login($course, false, $cm, true, true);
    require_sesskey();

    $context = context_module::instance($cm->id);
    require_capability('mod/kanban:view', $context);
    kanban_require_single_group_membership($cm);
    $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
    if (!kanban_can_submit_final_work($kanban, $cm, $groupid, $context)) {
        throw new required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
    }
} catch (moodle_exception $e) {
    if (in_array($e->errorcode, ['missingparam', 'invalidparameter', 'invalidcoursemodule'], true)) {
        $fail('finalsubmission_invalidrequest');
    }
    if ($e instanceof require_login_exception && !isloggedin()) {
        $fail('finalsubmission_denied', null, 401);
    }
    $fail($e->errorcode === 'boardclosed' ? 'boardclosed' : 'finalsubmission_denied', null, 403);
}
$upload = $_FILES['finalfiles'] ?? null;
if (!$upload || empty($upload['name'])) {
    $fail('error_upload_empty');
}

$maxbytes = get_max_upload_file_size($CFG->maxbytes, $course->maxbytes);
$total = 0;
$names = is_array($upload['name']) ? $upload['name'] : [$upload['name']];
$tmpnames = is_array($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : [$upload['tmp_name'] ?? ''];
$errors = is_array($upload['error'] ?? null) ? $upload['error'] : [$upload['error'] ?? UPLOAD_ERR_NO_FILE];
$files = [];

foreach ($names as $index => $filename) {
    if (is_array($errors[$index] ?? null)) {
        $fail('finalsubmission_invalidrequest');
    }
    $error = (int)($errors[$index] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        continue;
    }
    if ($error !== UPLOAD_ERR_OK) {
        $fail('error_upload_failed', $error);
    }

    $tmpname = $tmpnames[$index] ?? '';
    if (!is_string($tmpname) || !is_string($filename) || !$tmpname || !is_uploaded_file($tmpname)) {
        $fail('finalsubmission_invalidtype');
    }
    $total += filesize($tmpname);
    if ($maxbytes > 0 && $total > $maxbytes) {
        $fail('finaltoolarge');
    }
    $cleanfilename = clean_param(basename($filename), PARAM_FILE);
    if (!$cleanfilename || !\mod_kanban\local\final_work::valid_file($cleanfilename, $tmpname)) {
        $fail('finalsubmission_invalidtype');
    }
    $files[] = ['name' => $cleanfilename, 'tmpname' => $tmpname];
}

if (!$files) {
    $fail('error_upload_empty');
}

// Recheck roles and workflow after validation, under the same locks as team and task writes.
$teamlock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock("team:$cm->instance", 10);
if (!$teamlock) {
    $fail('error_conflict', null, 409);
}
try {
    $guard = new \mod_kanban\local\board_write($cm->instance);
    $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
    $settings = \mod_kanban\local\project_schedule::read($kanban);
    $now = time();
    $gate = \mod_kanban\local\final_work::gate($kanban, $groupid, $settings, $now);
    if (!kanban_can_submit_final_work($kanban, $cm, $groupid, $context)) {
        throw new moodle_exception('finalsubmission_denied', 'mod_kanban');
    }
    if (!$gate['allowed']) {
        throw new moodle_exception($gate['closed'] ? 'boardclosed' : 'finalsubmission_notready', 'mod_kanban');
    }
    $saved = kanban_store_final_files($context, $groupid, $files, [
        'time' => $now, 'due' => $gate['due'], 'late' => $gate['late'], 'pending' => $gate['pending'],
        'required' => $gate['required'],
    ]);
} catch (Throwable $e) {
    $failure = $e->errorcode ?? '';
} finally {
    unset($guard);
    $teamlock->release();
}
if (isset($failure)) {
    if (in_array($failure, ['finalsubmission_denied', 'boardclosed', 'finalsubmission_notready', 'error_conflict'], true)) {
        $fail($failure, null, 409);
    }
    $fail('finalsubmission_retry', null, 500);
}

if ($saved && get_config('mod_kanban', 'enablenotifications')) {
    try {
        \mod_kanban\local\notices::board($cm, $kanban, 'final', (int)$groupid);
    } catch (Throwable $error) {
        // A notification failure must not prompt a second upload of the saved files.
        debugging('Kanban final submission notification failed', DEBUG_DEVELOPER);
    }
}

echo json_encode([
    'status' => true,
    'count' => $saved,
    'message' => get_string($gate['pending'] ? 'finalpendingupload' : 'finalsubmission_success', 'mod_kanban', $saved),
]);
