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
    \mod_kanban\local\board_team::require_open($kanban, $context);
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
if (!kanban_group_work_is_complete((int)$kanban->id, $groupid)) {
    $fail('finalsubmission_notready');
}

$upload = $_FILES['finalfiles'] ?? null;
if (!$upload || empty($upload['name'])) {
    $fail('error_upload_empty');
}

$allowedextensions = [
    'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff',
    'zip', 'rar', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'doc', 'docx',
];
$names = is_array($upload['name']) ? $upload['name'] : [$upload['name']];
$tmpnames = is_array($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : [$upload['tmp_name'] ?? ''];
$errors = is_array($upload['error'] ?? null) ? $upload['error'] : [$upload['error'] ?? UPLOAD_ERR_NO_FILE];
$files = [];

foreach ($names as $index => $filename) {
    $error = (int)($errors[$index] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        continue;
    }
    if ($error !== UPLOAD_ERR_OK) {
        $fail('error_upload_failed', $error);
    }

    $tmpname = $tmpnames[$index] ?? '';
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (
        !$tmpname || !is_uploaded_file($tmpname) ||
            !in_array($extension, $allowedextensions, true)
    ) {
        $fail('finalsubmission_invalidtype');
    }
    $cleanfilename = clean_param(basename($filename), PARAM_FILE);
    if ($cleanfilename === '') {
        $fail('finalsubmission_invalidtype');
    }
    $files[] = ['name' => $cleanfilename, 'tmpname' => $tmpname];
}

if (!$files) {
    $fail('error_upload_empty');
}

try {
    $saved = kanban_store_final_files($context, $groupid, $files);
} catch (Throwable $e) {
    $fail('finalsubmission_retry', null, 500);
}

echo json_encode([
    'status' => true,
    'count' => $saved,
    'message' => get_string('finalsubmission_success', 'mod_kanban', $saved),
]);
