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
 * Upload and create card implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

header('Content-Type: application/json; charset=utf-8');

$kanbanid = optional_param('kanbanid', 0, PARAM_INT);
$columnid = optional_param('columnid', 0, PARAM_INT);
$cmid = optional_param('cmid', 0, PARAM_INT);
$title = optional_param('title', '', PARAM_TEXT);
$description = optional_param('description', '', PARAM_RAW);
$duedate = optional_param('duedate', 0, PARAM_INT);
$taskurl = optional_param('taskurl', optional_param('submissionurl', '', PARAM_URL), PARAM_URL);
$assignees = optional_param_array('assignees', [], PARAM_INT);

if (!$cmid) {
    echo json_encode(['status' => false, 'message' => 'Missing cmid']);
    exit;
}

$cm = get_coursemodule_from_id('kanban', $cmid, 0, false, MUST_EXIST);
require_login(get_course($cm->course), false, $cm);
require_sesskey();

foreach ($_FILES as $upload) {
    $errors = is_array($upload['error'] ?? null) ? $upload['error'] : [$upload['error'] ?? UPLOAD_ERR_NO_FILE];
    foreach ($errors as $error) {
        if (!in_array((int)$error, [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true)) {
            echo json_encode(['status' => false, 'message' => get_string('error_upload_failed', 'mod_kanban', (int)$error)]);
            exit;
        }
    }
}

try {
    $request = compact('kanbanid', 'columnid', 'cmid', 'title', 'description', 'duedate', 'taskurl', 'assignees');
    if (groups_get_activity_groupmode($cm) || optional_param('assignmentmode', '', PARAM_ALPHA)) {
        $targets = required_param_array('targets', PARAM_ALPHANUM);
        if (count($targets) !== required_param('targetcount', PARAM_INT)) {
            throw new moodle_exception('assignchanged', 'mod_kanban');
        }
        $result = \mod_kanban\local\task_assignment::create(
            $cm,
            $request,
            required_param('assignmentmode', PARAM_ALPHA),
            $targets,
            required_param('requestid', PARAM_ALPHANUM),
            $_FILES
        );
    } else {
        $result = \mod_kanban\external\card_api::create_from_request($request);
        $result['files'] = kanban_save_card_attachments($result['cardid'], $cm, $_FILES);
    }
} catch (moodle_exception $e) {
    $message = $e->module === 'mod_kanban' ? $e->getMessage() : get_string('teamdenied', 'mod_kanban');
    echo json_encode(['status' => false, 'message' => $message]);
    exit;
}
echo json_encode($result);
