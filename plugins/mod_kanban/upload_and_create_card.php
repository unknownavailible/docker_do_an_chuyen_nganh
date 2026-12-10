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
$group_leaderid = optional_param('group_leaderid', 0, PARAM_INT);

if (!$cmid) {
    echo json_encode(['status' => false, 'message' => 'Missing cmid']);
    exit;
}

$cm = get_coursemodule_from_id('kanban', $cmid, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/kanban:managecards', $context);
kanban_require_single_group_membership($cm);
require_sesskey();

if (!$kanbanid || (int)$kanbanid !== (int)$cm->instance) {
    echo json_encode(['status' => false, 'message' => 'Invalid kanban instance']);
    exit;
}

$kanban = $DB->get_record('kanban', ['id' => $kanbanid], '*', MUST_EXIST);
$column = $DB->get_record('kanban_columns', ['id' => $columnid, 'kanbanid' => $kanban->id], '*', MUST_EXIST);
$currentgroup = groups_get_activity_group($cm, true);
if (!has_capability('moodle/site:accessallgroups', $context) && $currentgroup && !groups_is_member($currentgroup, $USER->id)) {
    echo json_encode(['status' => false, 'message' => 'You are not a member of the allowed group']);
    exit;
}
if (!kanban_check_wip_limit($column, $kanban->id, $currentgroup ?: 0)) {
    echo json_encode([
        'status' => false,
        'message' => get_string('errorwiplimit', 'mod_kanban', (object)[
            'column' => format_string($column->title),
            'limit' => (int)$column->wip_limit,
        ]),
    ]);
    exit;
}

// Validate duedate
if ($duedate > 0 && $duedate < (time() - 300)) {
    echo json_encode(['status' => false, 'message' => get_string('error_duedate_past', 'mod_kanban')]);
    exit;
}

// Validate title (đồng nhất với update_card: không cho rỗng).
$title = trim((string)$title);
if ($title === '') {
    echo json_encode(['status' => false, 'message' => get_string('required', 'mod_kanban')]);
    exit;
}

if ($duedate <= 0 || empty($assignees) || !$group_leaderid) {
    echo json_encode(['status' => false, 'message' => get_string('error_assignment_fields_required', 'mod_kanban')]);
    exit;
}

foreach ($_FILES as $upload) {
    $errors = is_array($upload['error'] ?? null) ? $upload['error'] : [$upload['error'] ?? UPLOAD_ERR_NO_FILE];
    foreach ($errors as $error) {
        if (!in_array((int)$error, [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true)) {
            echo json_encode(['status' => false, 'message' => get_string('error_upload_failed', 'mod_kanban', (int)$error)]);
            exit;
        }
    }
}

global $DB, $USER;

$card = new stdClass();
$card->kanbanid = $kanbanid;
$card->columnid = $columnid;
$card->groupid = $currentgroup ?: 0;
$card->creatorid = (int)$USER->id;
$card->title = $title;
$card->description = $description;
$card->duedate = $duedate;
$card->task_url = $taskurl;
$card->submission_url = '';
$card->workflow_state = 'notstarted';
$assigneeids = kanban_validate_assignee_list($cm, $assignees);
if (!in_array($group_leaderid, $assigneeids, true)) {
    echo json_encode(['status' => false, 'message' => get_string('group_leader_must_be_assignee', 'mod_kanban')]);
    exit;
}
$card->assigned_to = !empty($assigneeids) ? (int)$assigneeids[0] : 0;
$card->group_leaderid = $group_leaderid;
$maxorder = $DB->get_field_sql(
    'SELECT MAX(sortorder) FROM {kanban_cards} WHERE kanbanid = :kanbanid AND columnid = :columnid AND groupid = :groupid',
    ['kanbanid' => $kanban->id, 'columnid' => $column->id, 'groupid' => $currentgroup ? $currentgroup : 0]
);
$card->sortorder = ($maxorder === null || $maxorder === false) ? 0 : ((int)$maxorder + 1);
$card->timecreated = time();
$card->timemodified = time();

$cardid = $DB->insert_record('kanban_cards', $card);
kanban_set_card_assignees($cardid, $assigneeids);
\mod_kanban\event\card_created::create([
    'objectid' => $cardid,
    'context' => $context,
    'other' => ['kanbanid' => $kanban->id, 'columnid' => (int)$column->id],
])->trigger();
kanban_log_card_change($cardid, 'created', get_string('history_created', 'mod_kanban'));
$card->id = $cardid;
kanban_notify_card_assignees($card, $cm, 'assigned');
kanban_notify_group_new_todo_card($card, $cm);

$filesaved = kanban_save_card_attachments($cardid, $cm, $_FILES);

echo json_encode([
    'status' => true,
    'cardid' => $cardid,
    'files' => $filesaved,
    'message' => get_string('msg_card_created', 'mod_kanban'),
]);
exit;
