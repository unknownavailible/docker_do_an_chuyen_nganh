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
 * Upload card file implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

header('Content-Type: application/json; charset=utf-8');

$cmid = required_param('cmid', PARAM_INT);
$cardid = required_param('cardid', PARAM_INT);
$kind = required_param('kind', PARAM_ALPHA);

$cm = get_coursemodule_from_id('kanban', $cmid, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);
require_sesskey();
$context = context_module::instance($cm->id);
$kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
\mod_kanban\local\board_team::require_open($kanban, $context);
$card = kanban_validate_and_get_card($cardid, $cm, $kanban, 'mod/kanban:updateprogress');

if ($kind === 'task') {
    require_capability('mod/kanban:managecards', $context);
    $filearea = 'card_attachments';
} else if ($kind === 'submission' && kanban_can_submit_group_work($card, $cm, $context)) {
    $filearea = 'submission_files';
} else {
    throw new required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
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

$saved = kanban_save_card_attachments($card->id, $cm, $_FILES, $filearea);
if (!$saved) {
    echo json_encode(['status' => false, 'message' => get_string('error_upload_empty', 'mod_kanban')]);
    exit;
}
$DB->set_field('kanban_cards', 'timemodified', time(), ['id' => $card->id]);
kanban_log_card_change($card->id, 'fileadded', get_string('history_file_added', 'mod_kanban'));
echo json_encode(['status' => true, 'files' => $saved, 'message' => get_string('msg_file_uploaded', 'mod_kanban')]);
