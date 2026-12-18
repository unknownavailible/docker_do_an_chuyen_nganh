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

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

header('Content-Type: application/json; charset=utf-8');

$cmid = required_param('cmid', PARAM_INT);
$groupid = required_param('groupid', PARAM_INT);
$cm = get_coursemodule_from_id('kanban', $cmid, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);
require_sesskey();

$context = context_module::instance($cm->id);
require_capability('mod/kanban:view', $context);
kanban_require_single_group_membership($cm);
$kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
\mod_kanban\local\board_team::require_open($kanban, $context);
if (!kanban_can_submit_final_work($kanban, $cm, $groupid, $context)) {
    throw new required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
}
if (!kanban_group_work_is_complete((int)$kanban->id, $groupid)) {
    http_response_code(400);
    echo json_encode(['status' => false, 'message' => get_string('finalsubmission_notready', 'mod_kanban')]);
    exit;
}

$upload = $_FILES['finalfiles'] ?? null;
if (!$upload || empty($upload['name'])) {
    http_response_code(400);
    echo json_encode(['status' => false, 'message' => get_string('error_upload_empty', 'mod_kanban')]);
    exit;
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
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => get_string('error_upload_failed', 'mod_kanban', $error)]);
        exit;
    }

    $tmpname = $tmpnames[$index] ?? '';
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (
        !$tmpname || !is_uploaded_file($tmpname) ||
            !in_array($extension, $allowedextensions, true)
    ) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => get_string('finalsubmission_invalidtype', 'mod_kanban')]);
        exit;
    }
    $cleanfilename = clean_param(basename($filename), PARAM_FILE);
    if ($cleanfilename === '') {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => get_string('finalsubmission_invalidtype', 'mod_kanban')]);
        exit;
    }
    $files[] = ['name' => $cleanfilename, 'tmpname' => $tmpname];
}

if (!$files) {
    http_response_code(400);
    echo json_encode(['status' => false, 'message' => get_string('error_upload_empty', 'mod_kanban')]);
    exit;
}

$fs = get_file_storage();
$transaction = $DB->start_delegated_transaction();
$saved = 0;
foreach ($files as $file) {
    $filename = $file['name'];
    $suffix = 1;
    while ($fs->file_exists($context->id, 'mod_kanban', 'final_submissions', $groupid, '/', $filename)) {
        $filename = pathinfo($file['name'], PATHINFO_FILENAME) . ' (' . $suffix++ . ').' .
            pathinfo($file['name'], PATHINFO_EXTENSION);
    }
    $fs->create_file_from_pathname([
        'contextid' => $context->id,
        'component' => 'mod_kanban',
        'filearea' => 'final_submissions',
        'itemid' => $groupid,
        'userid' => (int)$USER->id,
        'filepath' => '/',
        'filename' => $filename,
    ], $file['tmpname']);
    $saved++;
}
$transaction->allow_commit();

echo json_encode([
    'status' => true,
    'count' => $saved,
    'message' => get_string('finalsubmission_success', 'mod_kanban', $saved),
]);
