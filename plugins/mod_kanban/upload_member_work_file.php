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
 * Upload result files for one assigned member-work item.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

header('Content-Type: application/json; charset=utf-8');
$cmid = required_param('cmid', PARAM_INT);
$subtaskid = required_param('subtaskid', PARAM_INT);
$cm = get_coursemodule_from_id('kanban', $cmid, 0, false, MUST_EXIST);
require_login(get_course($cm->course), false, $cm);
require_sesskey();
$context = context_module::instance($cm->id);
try {
    $guard = new \mod_kanban\local\board_write($cm->instance);
    $expected = optional_param('expectedmodified', 0, PARAM_INT);
    $subtask = $DB->get_record('kanban_card_subtasks', ['id' => $subtaskid], '*', MUST_EXIST);
    $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
    $card = kanban_validate_and_get_card((int)$subtask->cardid, $cm, $kanban, 'mod/kanban:updateprogress');
    require_capability('mod/kanban:updateprogress', $context);
    \mod_kanban\local\task_policy::check($card, $kanban, $context, $expected, true);
    $isteacher = has_capability('mod/kanban:managecards', $context) ||
        has_capability('mod/kanban:reviewmemberwork', $context) ||
        has_capability('mod/kanban:viewcontribution', $context) ||
        has_capability('mod/kanban:viewdashboard', $context) ||
        has_capability('moodle/site:accessallgroups', $context);
    if (
        $isteacher || (int)$subtask->assigneeid !== (int)$USER->id
        || !in_array($subtask->status, ['inprogress', 'revision'], true)
    ) {
        throw new required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
    }
} catch (moodle_exception $e) {
    $conflict = $e->errorcode === 'error_conflict';
    http_response_code($conflict ? 409 : 403);
    $key = in_array($e->errorcode, ['error_conflict', 'taskreadonly', 'boardclosed'], true)
        ? $e->errorcode : 'errorgeneric';
    echo json_encode(['status' => false, 'message' => get_string($key, 'mod_kanban')]);
    exit;
}

$transaction = $DB->start_delegated_transaction();
$saved = kanban_save_card_attachments($subtaskid, $cm, $_FILES, 'member_work_submission');
if (!$saved) {
    $transaction->allow_commit();
    http_response_code(400);
    echo json_encode(['status' => false, 'message' => get_string('error_upload_empty', 'mod_kanban')]);
    exit;
}
kanban_log_card_change($card->id, 'memberwork_file_uploaded', (string)$subtaskid);
$modified = \mod_kanban\local\task_policy::touch($card);
$transaction->allow_commit();
echo json_encode(['status' => true, 'modified' => $modified, 'files' => $saved,
    'message' => get_string('memberwork_file_uploaded', 'mod_kanban')]);
