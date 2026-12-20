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
 * Card api implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_kanban\external;

defined('MOODLE_INTERNAL') || die();

// Không require lib/externallib.php ở đây: file đó cấm include trực tiếp khi
// chạy PHPUnit (coding_exception) và lớp core_external\external_api đã được
// Moodle autoload. Chỉ cần lib.php của plugin cho các hàm kanban_*.
require_once(__DIR__ . '/../../lib.php');

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use core_external\external_single_structure;
use core_external\external_multiple_structure;
use context_module;
use stdClass;

/**
 * Card api.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_api extends \core_external\external_api {
    // 1. Di chuyển thẻ (kèm vị trí newposition trong cột đích)
    /**
     * Define parameters for moving a card.
     */
    public static function move_card_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new \core_external\external_value(PARAM_INT, 'ID của thẻ'),
            'targetcolumnid' => new \core_external\external_value(PARAM_INT, 'ID của cột đích'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
            'newposition' => new \core_external\external_value(PARAM_INT, 'Vị trí mới trong cột đích (0-based)', VALUE_DEFAULT, -1),
        ]);
    }

    /**
     * Move a card to another column and position.
     *
     * @param int $cardid
     * @param int $targetcolumnid
     * @param int $cmid
     * @param mixed $newposition
     */
    public static function move_card($cardid, $targetcolumnid, $cmid, $newposition = -1) {
        global $DB;
        $params = self::validate_parameters(self::move_card_parameters(), [
            'cardid' => $cardid,
            'targetcolumnid' => $targetcolumnid,
            'cmid' => $cmid,
            'newposition' => $newposition,
        ]);

        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:updateprogress', $context);
        // Sesskey do framework (lib/ajax/service.php) kiểm tra; không gọi ở đây để WS token hoạt động.

        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:updateprogress');
        if (!kanban_can_update_card_progress($card, $cm, $context)) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }
        $targetcolumn = kanban_validate_and_get_column($params['targetcolumnid'], $kanban->id, $cm, 'mod/kanban:updateprogress');

        $oldcolumnid = (int)$card->columnid;
        $workflowcolumns = kanban_get_workflow_column_ids($kanban->id);
        $oldworkflowstate = $card->workflow_state ?? 'notstarted';
        $sourcekey = $DB->get_field('kanban_columns', 'statekey', ['id' => $oldcolumnid]);
        if ($oldworkflowstate === 'review' || $sourcekey === 'review' || ($targetcolumn->statekey ?? '') === 'review') {
            throw new \moodle_exception('reviewmoveblocked', 'mod_kanban');
        }
        $changingcolumn = $oldcolumnid !== (int)$targetcolumn->id;
        // Reordering never grants approval or changes the workflow state.
        if ($changingcolumn) {
            $finishing = (int)$targetcolumn->id === (int)($workflowcolumns['done'] ?? 0);
            if ($finishing && !kanban_ready_for_review($card->id)) {
                throw new \moodle_exception('reviewblocked', 'mod_kanban');
            }
            if (
                ($finishing || kanban_is_done_column($targetcolumn, $kanban->id)) &&
                    !has_capability('mod/kanban:managecards', $context)
            ) {
                throw new \required_capability_exception($context, 'mod/kanban:managecards', 'nopermissions', '');
            }
            if ($finishing) {
                $allowed = \mod_kanban\local\workflow_service::get_allowed_transitions($card, $cm, $context);
                if (!in_array('completed', $allowed, true)) {
                    throw new \moodle_exception('invaliddonemove', 'mod_kanban');
                }
            }
        }
        $transaction = $DB->start_delegated_transaction();
        if ($changingcolumn) {
            if (!kanban_check_wip_limit($targetcolumn, $kanban->id, $card->groupid)) {
                throw new \moodle_exception('errorwiplimit', 'mod_kanban', '', (object)[
                    'column' => format_string($targetcolumn->title),
                    'limit' => (int)$targetcolumn->wip_limit,
                ]);
            }
            $card->columnid = $params['targetcolumnid'];
            $card->workflow_state = $oldworkflowstate;
            if ($workflowcolumns) {
                if ((int)$targetcolumn->id === (int)$workflowcolumns['todo']) {
                    $card->workflow_state = 'notstarted';
                } else if ((int)$targetcolumn->id === (int)$workflowcolumns['done']) {
                    $card->workflow_state = 'completed';
                } else if ((int)$targetcolumn->id === (int)$workflowcolumns['inprogress']) {
                    $card->workflow_state = 'inprogress';
                }
            }
            $card->timemodified = time();
            $DB->update_record('kanban_cards', $card);
            if ($card->workflow_state !== $oldworkflowstate) {
                \mod_kanban\local\burndown::change($card, $oldworkflowstate, $card->workflow_state);
                kanban_log_card_change($card->id, 'progress', $card->workflow_state);
            }
        }

        // Sắp xếp lại sortorder trong cột đích (cùng group để khớp hiển thị đã lọc).
        $siblings = $DB->get_records('kanban_cards', [
            'kanbanid' => $kanban->id,
            'columnid' => $targetcolumn->id,
            'groupid' => (int)$card->groupid,
        ], 'pinned DESC, sortorder ASC, id ASC');
        unset($siblings[$card->id]);
        $ordered = array_values($siblings);
        $position = (int)$params['newposition'];
        $pinnedcount = count(array_filter($ordered, function ($sibling) {
            return !empty($sibling->pinned);
        }));
        if ($position < 0) {
            $position = !empty($card->pinned) ? $pinnedcount : count($ordered);
        }
        if (!empty($card->pinned)) {
            $position = max(0, min($position, $pinnedcount));
        } else {
            $position = max($pinnedcount, min($position, count($ordered)));
        }
        array_splice($ordered, $position, 0, [$card]);
        $order = 0;
        foreach ($ordered as $sibling) {
            $DB->set_field('kanban_cards', 'sortorder', $order, ['id' => $sibling->id]);
            $order++;
        }
        // Dồn lại thứ tự cột cũ khi chuyển cột.
        if ($changingcolumn) {
            $oldsiblings = $DB->get_records('kanban_cards', [
                'kanbanid' => $kanban->id,
                'columnid' => $oldcolumnid,
                'groupid' => (int)$card->groupid,
            ], 'pinned DESC, sortorder ASC, id ASC');
            $order = 0;
            foreach ($oldsiblings as $oldsibling) {
                $DB->set_field('kanban_cards', 'sortorder', $order, ['id' => $oldsibling->id]);
                $order++;
            }
        }

        $transaction->allow_commit();

        if (
            $workflowcolumns && $changingcolumn &&
                (int)$targetcolumn->id === (int)$workflowcolumns['inprogress'] &&
                $oldworkflowstate === 'notstarted'
        ) {
            $card->columnid = (int)$targetcolumn->id;
            $card->timemodified = time();
            kanban_notify_task_started($card, $cm);
        }

        \mod_kanban\event\card_moved::create([
            'objectid' => $card->id,
            'context' => $context,
            'other' => [
                'kanbanid' => $kanban->id,
                'fromcolumnid' => $oldcolumnid,
                'tocolumnid' => (int)$targetcolumn->id,
                'newposition' => $position,
            ],
        ])->trigger();
        kanban_log_card_change($card->id, 'moved', get_string('history_moved', 'mod_kanban', format_string($targetcolumn->title)));
        kanban_notify_card_assignees($card, $cm, 'updated');

        return [
            'status' => true,
            'workflowstate' => $card->workflow_state,
            'message' => get_string('msg_card_moved', 'mod_kanban'),
        ];
    }

    /**
     * Define the response returned after moving a card.
     */
    public static function move_card_returns() {
        return new \core_external\external_single_structure([
            'status' => new \core_external\external_value(PARAM_BOOL, 'Kết quả'),
            'workflowstate' => new \core_external\external_value(PARAM_ALPHA, 'Trạng thái workflow mới', VALUE_DEFAULT, ''),
            'message' => new \core_external\external_value(PARAM_TEXT, 'Thông báo'),
        ]);
    }

    /**
     * Define parameters for toggling a card's pinned state.
     *
     * @return \core_external\external_function_parameters
     */
    public static function toggle_card_pin_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new \core_external\external_value(PARAM_INT, 'Card ID'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
        ]);
    }

    /**
     * Pin or unpin a card for every viewer of its column.
     *
     * @param int $cardid Card ID.
     * @param int $cmid Course module ID.
     * @return array Pin status.
     */
    public static function toggle_card_pin($cardid, $cmid) {
        global $DB;

        $params = self::validate_parameters(self::toggle_card_pin_parameters(), [
            'cardid' => $cardid,
            'cmid' => $cmid,
        ]);
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:updateprogress', $context);

        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:updateprogress');
        if (!kanban_can_update_card_progress($card, $cm, $context)) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }

        $card->pinned = empty($card->pinned) ? 1 : 0;
        $card->timemodified = time();
        $DB->update_record('kanban_cards', $card);
        $action = $card->pinned ? 'history_card_pinned' : 'history_card_unpinned';
        kanban_log_card_change($card->id, $card->pinned ? 'pinned' : 'unpinned', get_string($action, 'mod_kanban'));

        return ['status' => true, 'pinned' => (bool)$card->pinned];
    }

    /**
     * Return the pinned-state response structure.
     *
     * @return \core_external\external_single_structure
     */
    public static function toggle_card_pin_returns() {
        return new \core_external\external_single_structure([
            'status' => new \core_external\external_value(PARAM_BOOL),
            'pinned' => new \core_external\external_value(PARAM_BOOL),
        ]);
    }

    // 2. Tạo thẻ mới kèm Hạn chót (duedate)
    /**
     * Define parameters for creating a card.
     */
    public static function create_card_parameters() {
        return new \core_external\external_function_parameters([
            'kanbanid' => new \core_external\external_value(PARAM_INT, 'Kanban ID'),
            'columnid' => new \core_external\external_value(PARAM_INT, 'Column ID'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
            'title' => new \core_external\external_value(PARAM_TEXT, 'Tiêu đề công việc'),
            'description' => new \core_external\external_value(PARAM_RAW, 'Mô tả chi tiết', VALUE_DEFAULT, ''),
            'duedate' => new \core_external\external_value(PARAM_INT, 'Hạn chót timestamp', VALUE_DEFAULT, 0),
            'submissionurl' => new external_value(PARAM_URL, 'Deprecated alias for taskurl', VALUE_DEFAULT, ''),
            'taskurl' => new external_value(PARAM_URL, 'Task reference URL', VALUE_DEFAULT, ''),
            'assignees' => new \core_external\external_multiple_structure(
                new \core_external\external_value(PARAM_INT, 'ID thành viên được giao'),
                'Danh sách người được giao',
                VALUE_DEFAULT,
                []
            ),
            'group_leaderid' => new \core_external\external_value(PARAM_INT, 'Group representative who submits', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Create a card and assign its users and attachments.
     *
     * @param int $kanbanid
     * @param int $columnid
     * @param int $cmid
     * @param string $title
     * @param string $description
     * @param int $duedate
     * @param mixed $submissionurl
     * @param mixed $assignees
     * @param int $groupleaderid
     * @param mixed $taskurl
     */
    public static function create_card(
        $kanbanid,
        $columnid,
        $cmid,
        $title,
        $description,
        $duedate,
        $submissionurl = '',
        $assignees = [],
        $groupleaderid = 0,
        $taskurl = ''
    ) {
        global $DB, $USER;

        $params = self::validate_parameters(self::create_card_parameters(), [
            'kanbanid' => $kanbanid,
            'columnid' => $columnid,
            'cmid' => $cmid,
            'title' => $title,
            'description' => $description,
            'duedate' => $duedate,
            'submissionurl' => $submissionurl,
            'taskurl' => $taskurl,
            'assignees' => $assignees,
            'group_leaderid' => $groupleaderid,
        ]);

        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        $teacher = has_capability('mod/kanban:managecards', $context);
        $capability = $teacher ? 'mod/kanban:managecards' : 'mod/kanban:updateprogress';
        require_capability($capability, $context);
        require_capability('mod/kanban:view', $context);
        $currentgroup = (int)groups_get_activity_group($cm, true);
        if (!$teacher) {
            $currentgroup = \mod_kanban\local\board_team::resolve_group($cm, $currentgroup);
            if (!\mod_kanban\local\board_team::is_leader($cm, $currentgroup)) {
                throw new \required_capability_exception($context, 'mod/kanban:managecards', 'nopermissions', '');
            }
        }
        kanban_require_single_group_membership($cm);

        $kanban = $DB->get_record('kanban', ['id' => $params['kanbanid']], '*', MUST_EXIST);
        if ((int)$kanban->id !== (int)$cm->instance) {
            throw new \moodle_exception('invalidrecord');
        }

        $targetcolumn = kanban_validate_and_get_column($params['columnid'], $kanban->id, $cm, $capability);
        if ($teacher) {
            $assigneeids = kanban_validate_assignee_list($cm, $params['assignees']);
        } else {
            \mod_kanban\local\board_team::require_open($kanban, $context);
            $roster = \mod_kanban\local\board_team::assignment_roster($cm, $currentgroup);
            $assigneeids = array_values(array_unique(array_map('intval', $params['assignees'])));
            if (array_diff($assigneeids, array_keys($roster)) || $targetcolumn->statekey !== 'notstarted') {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
            if (!empty($kanban->boarddeadline) && $params['duedate'] > $kanban->boarddeadline) {
                throw new \moodle_exception('afterboarddeadline', 'mod_kanban');
            }
        }
        $groupleaderid = 0;
        if ($assigneeids) {
            [$currentgroup, $groupleaderid] = \mod_kanban\local\board_team::assignment($cm, (int)$currentgroup, $assigneeids);
        }
        if (!kanban_check_wip_limit($targetcolumn, $kanban->id, $currentgroup ?: 0)) {
            throw new \moodle_exception('errorwiplimit', 'mod_kanban', '', (object)[
                'column' => format_string($targetcolumn->title),
                'limit' => (int)$targetcolumn->wip_limit,
            ]);
        }

        $title = trim((string)$params['title']);
        if ($title === '') {
            throw new \moodle_exception('required', 'mod_kanban');
        }

        if ($params['duedate'] > 0 && $params['duedate'] < (time() - 300)) {
            throw new \moodle_exception('error_duedate_past', 'mod_kanban');
        }

        if ($params['duedate'] <= 0 || empty($assigneeids)) {
            throw new \moodle_exception('error_assignment_fields_required', 'mod_kanban');
        }

        $card = new stdClass();
        $card->kanbanid = $params['kanbanid'];
        $card->columnid = $params['columnid'];
        $card->groupid = $currentgroup ? $currentgroup : 0;
        $card->creatorid = (int)$USER->id;
        $card->title = $title;
        $card->description = $params['description'];
        $card->duedate = $params['duedate'];
        $card->task_url = $params['taskurl'] !== '' ? $params['taskurl'] : $params['submissionurl'];
        $card->submission_url = '';
        $card->workflow_state = 'notstarted';
        $card->assigned_to = !empty($assigneeids) ? (int) $assigneeids[0] : 0;
        $card->group_leaderid = $groupleaderid;
        $maxorder = $DB->get_field_sql(
            'SELECT MAX(sortorder) FROM {kanban_cards} WHERE kanbanid = :kanbanid AND columnid = :columnid AND groupid = :groupid',
            ['kanbanid' => $kanban->id, 'columnid' => $targetcolumn->id, 'groupid' => $currentgroup ? $currentgroup : 0]
        );
        $card->sortorder = ($maxorder === null || $maxorder === false) ? 0 : ((int)$maxorder + 1);
        $card->timecreated = time();
        $card->timemodified = time();

        $transaction = $DB->start_delegated_transaction();
        $cardid = $DB->insert_record('kanban_cards', $card);
        \mod_kanban\local\burndown::change($card, null, $card->workflow_state);
        kanban_set_card_assignees($cardid, $assigneeids);
        $transaction->allow_commit();
        \mod_kanban\event\card_created::create([
            'objectid' => $cardid,
            'context' => $context,
            'other' => ['kanbanid' => $kanban->id, 'columnid' => (int)$targetcolumn->id],
        ])->trigger();
        kanban_log_card_change($cardid, 'created', get_string('history_created', 'mod_kanban'));
        $card->id = $cardid;
        kanban_notify_card_assignees($card, $cm, 'assigned');

        return [
            'status' => true,
            'cardid' => $cardid,
            'message' => get_string('msg_card_created', 'mod_kanban'),
        ];
    }

    /**
     * Define the response returned after creating a card.
     */
    public static function create_card_returns() {
        return new \core_external\external_single_structure([
            'status' => new \core_external\external_value(PARAM_BOOL, 'Kết quả'),
            'cardid' => new \core_external\external_value(PARAM_INT, 'ID thẻ vừa tạo'),
            'message' => new \core_external\external_value(PARAM_TEXT, 'Thông báo'),
        ]);
    }

    /**
     * Define parameters for updating a card.
     */
    public static function update_card_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new \core_external\external_value(PARAM_INT, 'ID thẻ cần cập nhật'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
            'title' => new \core_external\external_value(PARAM_TEXT, 'Tiêu đề mới', VALUE_DEFAULT, ''),
            'description' => new \core_external\external_value(PARAM_RAW, 'Mô tả mới', VALUE_DEFAULT, ''),
            'duedate' => new \core_external\external_value(PARAM_INT, 'Hạn hoàn thành mới', VALUE_DEFAULT, 0),
            'submissionurl' => new \core_external\external_value(PARAM_URL, 'Deprecated alias for taskurl', VALUE_DEFAULT, ''),
            'taskurl' => new \core_external\external_value(PARAM_URL, 'Task reference URL', VALUE_DEFAULT, ''),
            'assignees' => new \core_external\external_multiple_structure(
                new \core_external\external_value(PARAM_INT, 'ID thành viên được giao'),
                'Danh sách người được giao mới',
                VALUE_DEFAULT,
                []
            ),
            'group_leaderid' => new \core_external\external_value(PARAM_INT, 'Group representative who submits', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Update a card and its assignees or attachments.
     *
     * @param int $cardid
     * @param int $cmid
     * @param string $title
     * @param string $description
     * @param int $duedate
     * @param mixed $submissionurl
     * @param mixed $assignees
     * @param int $groupleaderid
     * @param mixed $taskurl
     */
    public static function update_card(
        $cardid,
        $cmid,
        $title = '',
        $description = '',
        $duedate = 0,
        $submissionurl = '',
        $assignees = [],
        $groupleaderid = 0,
        $taskurl = ''
    ) {
        global $DB, $USER;

        $params = self::validate_parameters(self::update_card_parameters(), [
            'cardid' => $cardid,
            'cmid' => $cmid,
            'title' => $title,
            'description' => $description,
            'duedate' => $duedate,
            'submissionurl' => $submissionurl,
            'taskurl' => $taskurl,
            'assignees' => $assignees,
            'group_leaderid' => $groupleaderid,
        ]);

        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:managecards', $context);
        // Sesskey do framework (lib/ajax/service.php) kiểm tra; không gọi ở đây để WS token hoạt động.

        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:managecards');

        $title = trim((string) $params['title']);
        if ($title === '') {
            throw new \moodle_exception('required', 'mod_kanban');
        }

        if ($params['duedate'] > 0 && $params['duedate'] < (time() - 300)) {
            throw new \moodle_exception('error_duedate_past', 'mod_kanban');
        }

        $assigneeids = kanban_validate_assignee_list($cm, $params['assignees']);
        $oldassigneeids = kanban_get_card_assignee_ids($card->id);
        [, $groupleaderid] = \mod_kanban\local\board_team::assignment($cm, (int)$card->groupid, $assigneeids, true);
        // Preserve a legacy representative on edits until the board has an appointed leader.
        if (!$groupleaderid && in_array((int)$card->group_leaderid, $assigneeids, true)) {
            $groupleaderid = (int)$card->group_leaderid;
        }

        $card->title = $title;
        $card->description = $params['description'];
        $card->duedate = $params['duedate'];
        $card->task_url = $params['taskurl'] !== '' ? $params['taskurl'] : $params['submissionurl'];
        $card->timemodified = time();
        $card->group_leaderid = $groupleaderid;
        $DB->update_record('kanban_cards', $card);

        kanban_set_card_assignees($card->id, $assigneeids);
        \mod_kanban\event\card_updated::create([
            'objectid' => $card->id,
            'context' => $context,
            'other' => ['kanbanid' => $kanban->id],
        ])->trigger();
        kanban_log_card_change($card->id, 'updated', get_string('history_updated', 'mod_kanban'));
        if ($oldassigneeids !== $assigneeids) {
            kanban_log_card_change($card->id, 'assigned', get_string('tdreassigned', 'mod_kanban'));
            $newrecipients = array_values(array_diff($assigneeids, $oldassigneeids));
            if ($newrecipients) {
                kanban_notify_card_assignees($card, $cm, 'assigned', $newrecipients);
            }
        }

        return ['status' => true, 'message' => get_string('msg_card_updated', 'mod_kanban')];
    }

    /**
     * Define the response returned after updating a card.
     */
    public static function update_card_returns() {
        return new \core_external\external_single_structure([
            'status' => new \core_external\external_value(PARAM_BOOL, 'Kết quả'),
            'message' => new \core_external\external_value(PARAM_TEXT, 'Thông báo'),
        ]);
    }

    // 3. Xóa thẻ
    /**
     * Define parameters for deleting a card.
     */
    public static function delete_card_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new \core_external\external_value(PARAM_INT, 'ID thẻ cần xóa'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
        ]);
    }

    /**
     * Delete a card and its associated data.
     *
     * @param int $cardid
     * @param int $cmid
     */
    public static function delete_card($cardid, $cmid) {
        global $DB;
        $params = self::validate_parameters(self::delete_card_parameters(), [
            'cardid' => $cardid,
            'cmid' => $cmid,
        ]);

        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:managecards', $context);
        // Sesskey do framework (lib/ajax/service.php) kiểm tra; không gọi ở đây để WS token hoạt động.

        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:managecards');

        kanban_log_card_change($card->id, 'deleted', get_string('history_deleted', 'mod_kanban'));
        $deletedcardid = (int)$card->id;
        // Dọn dữ liệu con + file đính kèm để không orphan (như kanban_delete_instance()).
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'mod_kanban', 'card_attachments', $deletedcardid);
        $fs->delete_area_files($context->id, 'mod_kanban', 'submission_files', $deletedcardid);
        $subtaskids = $DB->get_fieldset_select('kanban_card_subtasks', 'id', 'cardid = :cardid', ['cardid' => $deletedcardid]);
        foreach ($subtaskids as $subtaskid) {
            $fs->delete_area_files($context->id, 'mod_kanban', 'member_work_submission', (int)$subtaskid);
        }
        if ($subtaskids) {
            [$msgsql, $msgparams] = $DB->get_in_or_equal(array_map('intval', $subtaskids), SQL_PARAMS_NAMED, 'delworkmsg');
            $DB->delete_records_select('kanban_member_work_messages', "subtaskid $msgsql", $msgparams);
        }
        $DB->delete_records('kanban_card_assignees', ['cardid' => $deletedcardid]);
        $DB->delete_records('kanban_card_comments', ['cardid' => $deletedcardid]);
        $DB->delete_records('kanban_card_history', ['cardid' => $deletedcardid]);
        foreach (['kanban_card_subtasks', 'kanban_time_log', 'kanban_contrib_adjust', 'kanban_contrib_adjust_history'] as $table) {
            $DB->delete_records($table, ['cardid' => $deletedcardid]);
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('kanban_cards', ['id' => $deletedcardid]);
        \mod_kanban\local\burndown::change($card, $card->workflow_state, null);
        $transaction->allow_commit();
        \mod_kanban\event\card_deleted::create([
            'objectid' => $deletedcardid,
            'context' => $context,
            'other' => ['kanbanid' => $kanban->id],
        ])->trigger();

        return ['status' => true, 'message' => get_string('msg_card_deleted', 'mod_kanban')];
    }

    /**
     * Define the response returned after deleting a card.
     */
    public static function delete_card_returns() {
        return new \core_external\external_single_structure([
            'status' => new \core_external\external_value(PARAM_BOOL, 'Kết quả'),
            'message' => new \core_external\external_value(PARAM_TEXT, 'Thông báo'),
        ]);
    }

    /**
     * Define parameters for retrieving a card's files.
     */
    public static function get_card_files_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new \core_external\external_value(PARAM_INT, 'ID của thẻ'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
        ]);
    }

    /**
     * Return files attached to a card.
     *
     * @param int $cardid
     * @param int $cmid
     */
    public static function get_card_files($cardid, $cmid) {
        global $DB;
        $params = self::validate_parameters(self::get_card_files_parameters(), compact('cardid', 'cmid'));
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:view', $context);

        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:view');

        $fs = get_file_storage();
        $files = array_merge(
            array_values($fs->get_area_files($context->id, 'mod_kanban', 'card_attachments', $card->id, 'filename', false)),
            array_values($fs->get_area_files($context->id, 'mod_kanban', 'submission_files', $card->id, 'filename', false))
        );

        $result = [];
        $writable = !\mod_kanban\local\board_team::locked($kanban, $context);
        $firstimage = self::first_task_image($context, $card);
        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }
            $image = self::is_cover_image($file);
            $iscover = $image && self::is_current_cover($card, $file, $firstimage);
            $result[] = [
                'iscover' => $iscover,
                'cancover' => $writable && $image && kanban_can_choose_cover($card, $cm, $context, $file->get_filearea(), $iscover),
                'id' => $file->get_id(),
                'filename' => $file->get_filename(),
                'size' => $file->get_filesize(),
                'hash' => $file->get_pathnamehash(),
                'filearea' => $file->get_filearea(),
                'candelete' => $writable && kanban_can_delete_card_file($card, $file, $cm, $context),
                'url' => \moodle_url::make_pluginfile_url(
                    $context->id,
                    'mod_kanban',
                    $file->get_filearea(),
                    $card->id,
                    '/',
                    $file->get_filename(),
                    false
                )->out(false),
            ];
        }

        return ['files' => $result];
    }

    /**
     * Define the response returned with a card's files.
     */
    public static function get_card_files_returns() {
        return new \core_external\external_single_structure([
            'files' => new \core_external\external_multiple_structure(
                new \core_external\external_single_structure([
                    'id' => new \core_external\external_value(PARAM_TEXT, 'File ID'),
                    'filename' => new \core_external\external_value(PARAM_TEXT, 'Tên file'),
                    'size' => new \core_external\external_value(PARAM_INT, 'Kích thước file'),
                    'hash' => new \core_external\external_value(PARAM_TEXT, 'Hash file'),
                    'filearea' => new \core_external\external_value(PARAM_ALPHAEXT, 'File area'),
                    'iscover' => new external_value(PARAM_BOOL),
                    'cancover' => new external_value(PARAM_BOOL),
                    'candelete' => new \core_external\external_value(PARAM_BOOL, 'May current user delete'),
                    'url' => new \core_external\external_value(PARAM_URL, 'URL file'),
                ])
            ),
        ]);
    }

    /**
     * Find the default image when no cover preference is stored.
     *
     * @param \context $context
     * @param \stdClass $card
     */
    private static function first_task_image($context, $card): int {
        global $DB;
        if (!empty($card->coverkey)) {
            return 0;
        }
        return (int)$DB->get_field_sql(
            "SELECT MIN(id) FROM {files}
            WHERE contextid = ? AND component = 'mod_kanban' AND filearea = 'card_attachments'
              AND itemid = ? AND mimetype IN ('image/jpeg', 'image/png', 'image/webp')",
            [$context->id, $card->id]
        );
    }

    /**
     * Check whether the file has a supported cover image type.
     *
     * @param \stored_file $file
     */
    private static function is_cover_image($file): bool {
        return in_array($file->get_mimetype(), ['image/jpeg', 'image/png', 'image/webp'], true);
    }

    /**
     * Check whether the file is the explicit or default cover.
     *
     * @param \stdClass $card
     * @param \stored_file $file
     * @param int $firstimage
     */
    private static function is_current_cover($card, $file, int $firstimage): bool {
        return empty($card->coverkey) ? (int)$file->get_id() === $firstimage :
            kanban_cover_matches($card, $file->get_filearea(), $file->get_filepath(), $file->get_filename());
    }

    /**
     * Describe the parameters for changing a card cover.
     */
    public static function set_card_cover_parameters() {
        return new external_function_parameters([
            'cardid' => new external_value(PARAM_INT),
            'cmid' => new external_value(PARAM_INT),
            'filehash' => new external_value(PARAM_ALPHANUM),
            'remove' => new external_value(PARAM_BOOL),
        ]);
    }

    /**
     * Select or remove a card cover.
     *
     * @param int $cardid
     * @param int $cmid
     * @param string $filehash
     * @param bool $remove
     */
    public static function set_card_cover($cardid, $cmid, $filehash, $remove) {
        global $DB;
        $params = self::validate_parameters(self::set_card_cover_parameters(), compact('cardid', 'cmid', 'filehash', 'remove'));
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        require_login(get_course($cm->course), false, $cm);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:view');
        $file = get_file_storage()->get_file_by_hash($params['filehash']);
        if (
            !$file || $file->is_directory() || $file->get_component() !== 'mod_kanban' ||
                (int)$file->get_contextid() !== (int)$context->id || (int)$file->get_itemid() !== (int)$card->id ||
                !in_array($file->get_filearea(), ['card_attachments', 'submission_files'], true) ||
                !self::is_cover_image($file)
        ) {
            throw new \moodle_exception('filenotfound', 'error');
        }
        if (!kanban_can_choose_cover($card, $cm, $context, $file->get_filearea(), $params['remove'])) {
            throw new \required_capability_exception($context, 'mod/kanban:managecards', 'nopermissions', '');
        }
        if ($params['remove'] && !self::is_current_cover($card, $file, self::first_task_image($context, $card))) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        $key = $params['remove'] ? 'none' :
            kanban_cover_key($file->get_filearea(), $file->get_filepath(), $file->get_filename());
        $DB->set_field('kanban_cards', 'coverkey', $key, ['id' => $card->id]);
        return true;
    }

    /**
     * Describe the response to a card cover change.
     */
    public static function set_card_cover_returns() {
        return new external_value(PARAM_BOOL);
    }

    /**
     * Define parameters for deleting a card file.
     */
    public static function delete_card_file_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new \core_external\external_value(PARAM_INT, 'ID của thẻ'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
            'filehash' => new \core_external\external_value(PARAM_TEXT, 'Hash file cần xóa'),
        ]);
    }

    /**
     * Delete a file attached to a card.
     *
     * @param int $cardid
     * @param int $cmid
     * @param string $filehash
     */
    public static function delete_card_file($cardid, $cmid, $filehash) {
        global $DB;
        $params = self::validate_parameters(self::delete_card_file_parameters(), compact('cardid', 'cmid', 'filehash'));
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:updateprogress', $context);
        // Sesskey do framework (lib/ajax/service.php) kiểm tra; không gọi ở đây để WS token hoạt động.

        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:updateprogress');

        $fs = get_file_storage();
        $file = $fs->get_file_by_hash($params['filehash']);
        if (
            !$file || $file->is_directory() || $file->get_component() !== 'mod_kanban' ||
                (int)$file->get_itemid() !== (int)$card->id ||
                (int)$file->get_contextid() !== (int)$context->id ||
                !in_array($file->get_filearea(), ['card_attachments', 'submission_files'], true)
        ) {
            throw new \moodle_exception('filenotfound', 'error');
        }
        if (!kanban_can_delete_card_file($card, $file, $cm, $context)) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }

        $file->delete();
        $DB->set_field('kanban_cards', 'coverkey', null, [
            'id' => $card->id,
            'coverkey' => kanban_cover_key($file->get_filearea(), $file->get_filepath(), $file->get_filename()),
        ]);
        return ['status' => true, 'message' => get_string('msg_file_deleted', 'mod_kanban')];
    }

    /**
     * Define the response returned after deleting a card file.
     */
    public static function delete_card_file_returns() {
        return new \core_external\external_single_structure([
            'status' => new \core_external\external_value(PARAM_BOOL, 'Kết quả'),
            'message' => new \core_external\external_value(PARAM_TEXT, 'Thông báo'),
        ]);
    }

    /**
     * Define parameters for retrieving card activity.
     */
    public static function get_card_activity_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new \core_external\external_value(PARAM_INT, 'ID cua the'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
        ]);
    }

    /**
     * Return the activity history for a card.
     *
     * @param int $cardid
     * @param int $cmid
     */
    public static function get_card_activity($cardid, $cmid) {
        global $DB;
        $params = self::validate_parameters(self::get_card_activity_parameters(), compact('cardid', 'cmid'));
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:view', $context);
        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:view');
        $canviewhistory = has_capability('mod/kanban:viewdashboard', $context);

        $dbman = $DB->get_manager();
        $commentsenabled = $dbman->table_exists('kanban_card_comments');
        $historyenabled = $dbman->table_exists('kanban_card_history');

        $comments = [];
        if ($commentsenabled) {
            foreach ($DB->get_records('kanban_card_comments', ['cardid' => $card->id], 'timecreated ASC') as $comment) {
                $user = $DB->get_record(
                    'user',
                    ['id' => $comment->userid],
                    'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
                );
                $author = $user ? fullname($user) : get_string('unknownuser', 'moodle');
                $comments[] = [
                    'id' => (int)$comment->id,
                    'author' => $author,
                    'comment' => format_text($comment->comment, FORMAT_PLAIN),
                    'timecreated' => userdate($comment->timecreated)];
            }
        }

        $history = [];
        if ($historyenabled && $canviewhistory) {
            foreach ($DB->get_records('kanban_card_history', ['cardid' => $card->id], 'timecreated DESC') as $entry) {
                if ($entry->action === 'submission_due') {
                    continue;
                }
                if ($entry->action === 'notification_sent') {
                    continue;
                }
                $user = $DB->get_record(
                    'user',
                    ['id' => $entry->userid],
                    'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
                );
                $author = $user ? fullname($user) : get_string('unknownuser', 'moodle');
                $details = $entry->details;
                if ($entry->action === 'moved' && preg_match('/cot\s+(\d+)/i', (string)$details, $matches)) {
                    $column = $DB->get_record('kanban_columns', [
                        'id' => (int)$matches[1],
                        'kanbanid' => $card->kanbanid,
                    ]);
                    if ($column) {
                        $details = 'Chuyen sang cot ' . $column->title;
                    }
                }
                $history[] = ['author' => $author, 'action' => $entry->action, 'details' => $details,
                    'timecreated' => userdate($entry->timecreated)];
            }
        }

        return ['comments' => $comments, 'history' => $history];
    }

    /**
     * Define the response returned with card activity.
     */
    public static function get_card_activity_returns() {
        $comment = new \core_external\external_single_structure([
            'id' => new \core_external\external_value(PARAM_INT),
            'author' => new \core_external\external_value(PARAM_TEXT), 'comment' => new \core_external\external_value(PARAM_TEXT),
            'timecreated' => new \core_external\external_value(PARAM_TEXT),
        ]);
        $history = new \core_external\external_single_structure([
            'author' => new \core_external\external_value(PARAM_TEXT), 'action' => new \core_external\external_value(PARAM_TEXT),
            'details' => new \core_external\external_value(PARAM_TEXT),
            'timecreated' => new \core_external\external_value(PARAM_TEXT),
        ]);
        return new \core_external\external_single_structure([
            'comments' => new \core_external\external_multiple_structure($comment),
            'history' => new \core_external\external_multiple_structure($history),
        ]);
    }

    /**
     * Define parameters for adding a teacher comment.
     */
    public static function add_teacher_comment_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new \core_external\external_value(PARAM_INT, 'ID cua the'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
            'comment' => new \core_external\external_value(PARAM_TEXT, 'Noi dung binh luan'),
        ]);
    }

    /**
     * Add a teacher comment to a card.
     *
     * @param int $cardid
     * @param int $cmid
     * @param string $comment
     */
    public static function add_teacher_comment($cardid, $cmid, $comment) {
        global $DB, $USER;
        $params = self::validate_parameters(self::add_teacher_comment_parameters(), compact('cardid', 'cmid', 'comment'));
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:viewdashboard', $context);
        // Sesskey do framework (lib/ajax/service.php) kiểm tra; không gọi ở đây để WS token hoạt động.
        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:viewdashboard');

        if (!$DB->get_manager()->table_exists('kanban_card_comments')) {
            throw new \moodle_exception('modulerequiresupgrade', 'mod_kanban');
        }

        $record = (object)[
            'cardid' => $card->id,
            'userid' => $USER->id,
            'comment' => trim($params['comment']),
            'timecreated' => time(),
        ];
        if ($record->comment === '') {
            throw new \moodle_exception('commentrequired', 'mod_kanban');
        }
        $commentid = $DB->insert_record('kanban_card_comments', $record);
        \mod_kanban\event\comment_created::create([
            'objectid' => $commentid,
            'context' => $context,
            'other' => ['cardid' => $card->id, 'kanbanid' => $kanban->id],
        ])->trigger();
        kanban_log_card_change($card->id, 'commented', get_string('history_commented_teacher', 'mod_kanban'));
        kanban_notify_card_assignees($card, $cm, 'updated');
        return ['status' => true, 'message' => get_string('msg_comment_saved', 'mod_kanban')];
    }

    /**
     * Define the response returned after adding a teacher comment.
     */
    public static function add_teacher_comment_returns() {
        return new \core_external\external_single_structure([
            'status' => new \core_external\external_value(PARAM_BOOL),
            'message' => new \core_external\external_value(PARAM_TEXT, 'Thông báo', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Define parameters for adding a comment.
     */
    public static function add_comment_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new \core_external\external_value(PARAM_INT, 'ID cua the'),
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module ID'),
            'comment' => new \core_external\external_value(PARAM_TEXT, 'Noi dung binh luan'),
        ]);
    }

    /**
     * Bình luận chung cho mọi thành viên có quyền quản lý card (kể cả sinh viên).
     */
    /**
     * Add a comment to a card.
     *
     * @param int $cardid
     * @param int $cmid
     * @param string $comment
     */
    public static function add_comment($cardid, $cmid, $comment) {
        global $DB, $USER;
        $params = self::validate_parameters(self::add_comment_parameters(), compact('cardid', 'cmid', 'comment'));
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:updateprogress', $context);
        // Sesskey do framework (lib/ajax/service.php) kiểm tra; không gọi ở đây để WS token hoạt động.
        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:updateprogress');
        if (!kanban_can_update_card_progress($card, $cm, $context)) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }

        if (!$DB->get_manager()->table_exists('kanban_card_comments')) {
            throw new \moodle_exception('modulerequiresupgrade', 'mod_kanban');
        }

        $record = (object)[
            'cardid' => $card->id,
            'userid' => $USER->id,
            'comment' => trim($params['comment']),
            'timecreated' => time(),
        ];
        if ($record->comment === '') {
            throw new \moodle_exception('commentrequired', 'mod_kanban');
        }
        $commentid = $DB->insert_record('kanban_card_comments', $record);
        \mod_kanban\event\comment_created::create([
            'objectid' => $commentid,
            'context' => $context,
            'other' => ['cardid' => $card->id, 'kanbanid' => $kanban->id],
        ])->trigger();
        kanban_log_card_change($card->id, 'commented', get_string('history_commented', 'mod_kanban'));
        kanban_notify_card_assignees($card, $cm, 'updated');
        return ['status' => true, 'message' => get_string('msg_comment_saved', 'mod_kanban')];
    }

    /**
     * Define the response returned after adding a comment.
     */
    public static function add_comment_returns() {
        return new \core_external\external_single_structure([
            'status' => new \core_external\external_value(PARAM_BOOL),
            'message' => new \core_external\external_value(PARAM_TEXT, 'Thông báo', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Define parameters for updating card progress.
     */
    public static function update_progress_parameters() {
        return new external_function_parameters([
            'cardid' => new external_value(PARAM_INT, 'Card ID'),
            'cmid' => new external_value(PARAM_INT, 'Course module ID'),
            'workflowstate' => new external_value(PARAM_ALPHA, 'Workflow state'),
            'submissionurl' => new external_value(PARAM_URL, 'Learner submission URL', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Update the workflow state and submission URL of a card.
     *
     * @param int $cardid
     * @param int $cmid
     * @param string $workflowstate
     * @param mixed $submissionurl
     */
    public static function update_progress($cardid, $cmid, $workflowstate, $submissionurl = '') {
        global $DB, $USER;
        $params = self::validate_parameters(self::update_progress_parameters(), compact(
            'cardid',
            'cmid',
            'workflowstate',
            'submissionurl'
        ));
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:updateprogress', $context);
        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:updateprogress');
        if (!kanban_can_submit_group_work($card, $cm, $context)) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }

        $allowed = ['notstarted', 'inprogress', 'review', 'completed'];
        if (!in_array($params['workflowstate'], $allowed, true)) {
            throw new \invalid_parameter_exception('Invalid workflow state');
        }
        // Completion is a teacher approval. Learners submit for review instead.
        if ($params['workflowstate'] === 'completed' && !has_capability('mod/kanban:managecards', $context)) {
            throw new \required_capability_exception($context, 'mod/kanban:managecards', 'nopermissions', '');
        }

        if (
            in_array($params['workflowstate'], ['review', 'completed'], true) &&
            !kanban_ready_for_review($card->id)
        ) {
            throw new \moodle_exception('reviewblocked', 'mod_kanban');
        }

        if (
            $card->workflow_state === 'review' && $params['workflowstate'] === 'completed' &&
                (int)$card->submittedby === (int)$USER->id
        ) {
            throw new \required_capability_exception($context, 'mod/kanban:managecards', 'nopermissions', '');
        }
        // Keep the workflow label and the board column in sync.
        $transaction = $DB->start_delegated_transaction();
        $workflowcolumns = kanban_get_workflow_column_ids($kanban->id);
        $targetcolumnid = (int)$card->columnid;
        if ($workflowcolumns) {
            if ($params['workflowstate'] === 'notstarted') {
                $targetcolumnid = $workflowcolumns['todo'];
            } else if ($params['workflowstate'] === 'inprogress' || $params['workflowstate'] === 'review') {
                $targetcolumnid = $workflowcolumns['inprogress'];
            } else if ($params['workflowstate'] === 'completed') {
                $targetcolumnid = $workflowcolumns['done'];
            }
        }
        if ($targetcolumnid !== (int)$card->columnid) {
            $targetcolumn = $DB->get_record('kanban_columns', [
                'id' => $targetcolumnid,
                'kanbanid' => $kanban->id,
            ], '*', MUST_EXIST);
            if (!kanban_check_wip_limit($targetcolumn, $kanban->id, $card->groupid)) {
                throw new \moodle_exception('errorwiplimit', 'mod_kanban', '', (object)[
                    'column' => format_string($targetcolumn->title),
                    'limit' => (int)$targetcolumn->wip_limit,
                ]);
            }
            $card->columnid = $targetcolumnid;
        }
        $oldworkflowstate = $card->workflow_state ?? 'notstarted';
        $wasnotstarted = $oldworkflowstate === 'notstarted';
        $card->workflow_state = $params['workflowstate'];
        $card->submission_url = $params['submissionurl'];
        $now = time();
        $card->timemodified = max($now, (int)$card->timemodified + 1);
        if ($card->workflow_state === 'review' && $oldworkflowstate !== 'review') {
            $card->submittedby = $USER->id;
            $card->submittedtime = $now;
            kanban_log_card_change($card->id, 'submission_due', '0:' . $now . ':' . (int)$card->duedate);
        }
        $DB->update_record('kanban_cards', $card);
        \mod_kanban\local\burndown::change($card, $oldworkflowstate, $card->workflow_state);
        $transaction->allow_commit();
        $eventid = kanban_log_card_change(
            $card->id,
            'progress',
            $params['workflowstate']
        );
        if (
            $oldworkflowstate !== $params['workflowstate'] &&
                in_array($params['workflowstate'], ['review', 'completed'], true)
        ) {
            kanban_notify_group_work_transition($card, $cm, $params['workflowstate'], (int)$eventid);
        }
        if ($wasnotstarted && $params['workflowstate'] === 'inprogress') {
            kanban_notify_task_started($card, $cm);
        }
        if (!in_array($params['workflowstate'], ['review', 'completed'], true)) {
            kanban_notify_card_assignees($card, $cm, 'updated');
        }
        return ['status' => true, 'message' => get_string('msg_progress_updated', 'mod_kanban')];
    }

    /**
     * Define the response returned after updating card progress.
     */
    public static function update_progress_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL),
            'message' => new external_value(PARAM_TEXT),
        ]);
    }

    /**
     * Define parameters for transitioning a card through workflow_service.
     */
    public static function transition_card_parameters() {
        return new external_function_parameters([
            'cardid' => new external_value(PARAM_INT, 'Card ID'),
            'cmid' => new external_value(PARAM_INT, 'Course module ID'),
            'to' => new external_value(PARAM_ALPHA, 'Target workflow state'),
            'expectedmodified' => new external_value(PARAM_INT, 'Expected timemodified', VALUE_DEFAULT, 0),
            'comment' => new external_value(PARAM_TEXT, 'Optional comment', VALUE_DEFAULT, ''),
            'submissionurl' => new external_value(PARAM_URL, 'Optional submission URL', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Transition a card via the central workflow_service.
     *
     * @param int $cardid
     * @param int $cmid
     * @param string $to
     * @param mixed $expectedmodified
     * @param string $comment
     * @param mixed $submissionurl
     */
    public static function transition_card($cardid, $cmid, $to, $expectedmodified = 0, $comment = '', $submissionurl = '') {
        global $DB;
        $params = self::validate_parameters(self::transition_card_parameters(), compact(
            'cardid',
            'cmid',
            'to',
            'expectedmodified',
            'comment',
            'submissionurl'
        ));
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:updateprogress', $context);

        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:updateprogress');

        $updated = \mod_kanban\local\workflow_service::apply_transition(
            $card,
            $kanban,
            $cm,
            $context,
            $params['to'],
            (int)$params['expectedmodified'],
            $params['comment'],
            $params['submissionurl'] !== '' ? $params['submissionurl'] : null
        );

        return [
            'status' => true,
            'timemodified' => (int)$updated->timemodified,
            'workflowstate' => $updated->workflow_state,
            'message' => get_string('msg_progress_updated', 'mod_kanban'),
        ];
    }

    /**
     * Define the response returned after transitioning a card.
     */
    public static function transition_card_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL),
            'timemodified' => new external_value(PARAM_INT),
            'workflowstate' => new external_value(PARAM_ALPHA),
            'message' => new external_value(PARAM_TEXT),
        ]);
    }

    /**
     * Define parameters for requesting a revision atomically.
     */
    public static function request_revision_parameters() {
        return new external_function_parameters([
            'cardid' => new external_value(PARAM_INT, 'Card ID'),
            'cmid' => new external_value(PARAM_INT, 'Course module ID'),
            'comment' => new external_value(PARAM_TEXT, 'Mandatory revision comment'),
            'expectedmodified' => new external_value(PARAM_INT, 'Expected timemodified', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Request revision on a submitted card atomically with a mandatory comment.
     *
     * @param int $cardid
     * @param int $cmid
     * @param string $comment
     * @param mixed $expectedmodified
     */
    public static function request_revision($cardid, $cmid, $comment, $expectedmodified = 0) {
        global $DB;
        $params = self::validate_parameters(self::request_revision_parameters(), compact(
            'cardid',
            'cmid',
            'comment',
            'expectedmodified'
        ));
        $cm = get_coursemodule_from_id('kanban', $params['cmid'], 0, false, MUST_EXIST);
        $course = get_course($cm->course);
        require_login($course, false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/kanban:managecards', $context);

        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        $card = kanban_validate_and_get_card($params['cardid'], $cm, $kanban, 'mod/kanban:managecards');

        $updated = \mod_kanban\local\workflow_service::apply_transition(
            $card,
            $kanban,
            $cm,
            $context,
            'revision',
            (int)$params['expectedmodified'],
            $params['comment']
        );

        return [
            'status' => true,
            'timemodified' => (int)$updated->timemodified,
            'revisioncount' => (int)$updated->revisioncount,
            'message' => get_string('msg_progress_updated', 'mod_kanban'),
        ];
    }

    /**
     * Define the response returned after requesting a revision.
     */
    public static function request_revision_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL),
            'timemodified' => new external_value(PARAM_INT),
            'revisioncount' => new external_value(PARAM_INT),
            'message' => new external_value(PARAM_TEXT),
        ]);
    }

    /**
     * Return whether the current user has a teacher/reviewer role on this activity.
     *
     * @param \context_module $context The activity context.
     * @return bool Whether the user has a teacher/reviewer role.
     */
    private static function is_teacher_viewer($context): bool {
        return has_capability('mod/kanban:managecards', $context) ||
            has_capability('mod/kanban:reviewmemberwork', $context) ||
            has_capability('mod/kanban:viewcontribution', $context) ||
            has_capability('mod/kanban:viewdashboard', $context) ||
            has_capability('moodle/site:accessallgroups', $context);
    }

    /**
     * Check whether the current user is the group leader without teacher access.
     *
     * @param stdClass $card The Kanban card.
     * @param \context_module $context The activity context.
     * @return bool Whether the user is the group leader.
     */
    private static function is_group_leader($card, $context): bool {
        global $USER;
        return !self::is_teacher_viewer($context) && !empty($card->group_leaderid) &&
            (int)$card->group_leaderid === (int)$USER->id;
    }

    /**
     * Validate access and return the card context used by contribution operations.
     *
     * @param int $cardid The Kanban card ID.
     * @param int $cmid The course module ID.
     * @return array The course module, context, activity, card, and access flags.
     */
    private static function contribution_context(int $cardid, int $cmid): array {
        global $DB, $USER;
        $cm = get_coursemodule_from_id('kanban', $cmid, 0, false, MUST_EXIST);
        require_login(get_course($cm->course), false, $cm);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        $card = kanban_validate_and_get_card($cardid, $cm, $kanban, 'mod/kanban:view');
        require_capability('mod/kanban:view', $context);
        $teacher = has_capability('mod/kanban:managecards', $context);
        $reviewer = has_capability('mod/kanban:reviewmemberwork', $context) ||
            has_capability('mod/kanban:viewcontribution', $context);
        $assignees = kanban_get_card_assignee_ids($card->id);
        if (empty($assignees) && !empty($card->assigned_to)) {
            $assignees = [(int)$card->assigned_to];
        }
        $groupmember = !empty($card->groupid) && groups_is_member((int)$card->groupid, (int)$USER->id);
        $member = in_array((int)$USER->id, array_map('intval', $assignees), true) || $groupmember;
        $allgroupsviewer = has_capability('moodle/site:accessallgroups', $context);
        $canview = has_capability('mod/kanban:viewdashboard', $context) || $allgroupsviewer;
        if (!$teacher && !$reviewer && !$member && !$groupmember && !$canview) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }
        return [$cm, $context, $kanban, $card, $teacher, $member, $canview];
    }

    /**
     * Define parameters for retrieving member contribution evidence.
     *
     * @return \core_external\external_function_parameters The parameter definition.
     */
    public static function get_card_contribution_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new external_value(PARAM_INT), 'cmid' => new external_value(PARAM_INT),
        ]);
    }

    /**
     * Return member contribution evidence and deliverables for a card.
     *
     * @param int $cardid The Kanban card ID.
     * @param int $cmid The course module ID.
     * @return array Contribution summary data.
     */
    public static function get_card_contribution($cardid, $cmid) {
        global $DB, $USER;
        [$cm, $context, $kanban, $card, $teacher, $member, $canview] = self::contribution_context((int)$cardid, (int)$cmid);
        $isteacher = self::is_teacher_viewer($context);
        $leader = self::is_group_leader($card, $context);
        $canviewallwork = $isteacher || $leader;
        if ($teacher || $canview) {
            if (!has_capability('mod/kanban:viewcontribution', $context)) {
                throw new \required_capability_exception($context, 'mod/kanban:viewcontribution', 'nopermissions', '');
            }
        }
        $shared = !empty($kanban->sharedwork);
        $studentmode = (int)($kanban->contrib_show_students ?? 1);
        if (!$isteacher && !$leader && ($studentmode === 0 || ($studentmode === 1 && !$member))) {
            throw new \required_capability_exception($context, 'mod/kanban:viewcontribution', 'nopermissions', '');
        }
        $subtasks = array_values($DB->get_records('kanban_card_subtasks', ['cardid' => $card->id], 'sortorder, id'));
        if (!$shared && $isteacher) {
            $subtasks = array_values(array_filter($subtasks, function ($work) {
                return $work->status === 'accepted';
            }));
        } else if (!$shared && !$leader) {
            // Students only receive the deliverable assigned to them, never the group's full split.
            $subtasks = array_values(array_filter($subtasks, function ($work) use ($USER) {
                return (int)$work->assigneeid === (int)$USER->id;
            }));
        }
        $subtaskids = array_map(function ($work) {
            return (int)$work->id;
        }, $subtasks);
        $messagesbywork = [];
        if ($subtaskids && ($shared || !$isteacher)) {
            [$workinsql, $workparams] = $DB->get_in_or_equal($subtaskids, SQL_PARAMS_NAMED, 'workmsg');
            $messages = $DB->get_records_select(
                'kanban_member_work_messages',
                "subtaskid $workinsql",
                $workparams,
                'timecreated ASC, id ASC'
            );
            foreach ($messages as $message) {
                $messagesbywork[(int)$message->subtaskid][] = $message;
            }
        }
        $activities = $DB->get_records_select(
            'kanban_card_history',
            'cardid = ? AND action <> ?',
            [$card->id, 'submission_due'],
            'timecreated ASC'
        );
        $activities = array_filter($activities, function ($activity) use ($isteacher) {
            if ($activity->action === 'timelog' || $activity->action === 'notification_sent') {
                return false;
            }
            return !$isteacher || strpos($activity->action, 'memberwork_') !== 0;
        });
        if (!$canviewallwork) {
            $activities = array_filter($activities, function ($activity) use ($USER) {
                return (int)$activity->userid === (int)$USER->id;
            });
        }
        $cardassigneeids = kanban_get_card_assignee_ids($card->id);
        if (!$cardassigneeids && !empty($card->assigned_to)) {
            $cardassigneeids = [(int)$card->assigned_to];
        }
        $assigneeids = $canviewallwork ? kanban_get_card_member_ids($card) : [(int)$USER->id];
        $adjustments = $DB->get_records(
            'kanban_contrib_adjust',
            ['cardid' => $card->id],
            '',
            'userid, id, percent, note, setby, timemodified'
        );
        $adjusthistory = kanban_get_adjustment_history((int)$card->id, (int)$USER->id, $canviewallwork);
        if (!$canviewallwork) {
            $adjustments = array_intersect_key($adjustments, [(int)$USER->id => true]);
            $adjusthistory = array_values(array_filter($adjusthistory, function ($entry) use ($USER) {
                return (int)$entry->userid === (int)$USER->id;
            }));
        }
        $subtaskuserids = [];
        foreach ($subtasks as $subtask) {
            $subtaskuserids[] = (int)$subtask->assigneeid;
            $subtaskuserids[] = (int)$subtask->submittedbyid;
            $subtaskuserids[] = (int)$subtask->reviewedbyid;
        }
        foreach ($messagesbywork as $workmessages) {
            foreach ($workmessages as $message) {
                $subtaskuserids[] = (int)$message->userid;
            }
        }
        $adjusterids = array_map(function ($row) {
            return (int)$row->setby;
        }, $adjusthistory);
        $activityuserids = array_map(function ($row) {
            return (int)$row->userid;
        }, $activities);
        $userids = array_values(array_unique(array_filter(array_merge(
            $assigneeids,
            $cardassigneeids,
            $subtaskuserids,
            $adjusterids,
            $activityuserids
        ))));
        $users = [];
        if ($userids) {
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
            $users = $DB->get_records_select(
                'user',
                "id $insql",
                $params,
                '',
                'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
            );
        }
        $activitybyuser = [];
        foreach ($activities as $activity) {
            $activitybyuser[(int)$activity->userid] = ($activitybyuser[(int)$activity->userid] ?? 0) + 1;
        }
        $deliverablesbyuser = [];
        foreach ($subtasks as $subtask) {
            $uid = (int)$subtask->assigneeid;
            $deliverablesbyuser[$uid] = $deliverablesbyuser[$uid] ?? [
                'total' => 0,
                'accepted' => 0,
                'submitted' => 0,
                'revision' => 0,
            ];
            $deliverablesbyuser[$uid]['total']++;
            if ($subtask->status === 'accepted') {
                $deliverablesbyuser[$uid]['accepted']++;
            }
            if ($subtask->status === 'submitted') {
                $deliverablesbyuser[$uid]['submitted']++;
            }
            if ($subtask->status === 'revision') {
                $deliverablesbyuser[$uid]['revision']++;
            }
        }
        $members = [];
        foreach ($assigneeids as $uid) {
            $user = $users[$uid] ?? null;
            $adjusted = isset($adjustments[$uid]);
            $deliverables = $deliverablesbyuser[$uid] ?? ['total' => 0, 'accepted' => 0, 'submitted' => 0, 'revision' => 0];
            $members[] = [
                'userid' => (int)$uid, 'name' => $user ? fullname($user) : get_string('deleteduser'),
                'percent' => $adjusted ? (float)$adjustments[$uid]->percent : 0.0,
                'events' => (int)($activitybyuser[$uid] ?? 0), 'adjusted' => $adjusted,
                'adjustmentnote' => $adjusted ? $adjustments[$uid]->note : '',
                'adjustedby' => $adjusted && isset($users[(int)$adjustments[$uid]->setby])
                    ? fullname($users[(int)$adjustments[$uid]->setby]) : '',
                'adjustedtime' => $adjusted ? (int)$adjustments[$uid]->timemodified : 0,
                'deliverables' => (int)$deliverables['total'], 'accepted' => (int)$deliverables['accepted'],
                'submitted' => (int)$deliverables['submitted'], 'revision' => (int)$deliverables['revision'],
            ];
        }
        if (!$shared) {
            $cardassigneeids = $leader ? kanban_get_card_member_ids($card) : [];
        }
        $cardassignees = [];
        foreach ($cardassigneeids as $uid) {
            $user = $users[$uid] ?? null;
            $cardassignees[] = [
                'userid' => (int)$uid,
                'name' => $user ? fullname($user) : get_string('deleteduser'),
            ];
        }
        $writable = !\mod_kanban\local\board_team::locked($kanban, $context);
        $canreviewwork = $writable && $leader;
        $canmanagework = $writable && ($leader || ($shared && $teacher));
        $cancreatework = $writable && ($canmanagework || ($shared && $member));
        $subtaskdata = [];
        foreach ($subtasks as $subtask) {
            $assignedtoyou = (int)$subtask->assigneeid === (int)$USER->id;
            $files = [];
            $workfiles = get_file_storage()->get_area_files(
                $context->id,
                'mod_kanban',
                'member_work_submission',
                (int)$subtask->id,
                'filename',
                false
            );
            foreach ($workfiles as $file) {
                $files[] = ['name' => $file->get_filename(), 'hash' => $file->get_pathnamehash(),
                    'canremove' => $writable && $assignedtoyou && in_array($subtask->status, ['inprogress', 'revision'], true),
                    'url' => \moodle_url::make_pluginfile_url(
                        $context->id,
                        'mod_kanban',
                        'member_work_submission',
                        (int)$subtask->id,
                        $file->get_filepath(),
                        $file->get_filename(),
                        true
                    )->out(false)];
            }
            $assignee = $users[(int)$subtask->assigneeid] ?? null;
            $submitter = $users[(int)$subtask->submittedbyid] ?? null;
            $reviewer = $users[(int)$subtask->reviewedbyid] ?? null;
            $subtaskdata[] = [
                'id' => (int)$subtask->id, 'title' => $subtask->title, 'description' => $subtask->description ?? '',
                'duedate' => (int)$subtask->duedate, 'status' => $subtask->status,
                'statuslabel' => get_string('memberwork_' . $subtask->status, 'mod_kanban'),
                'assigneeid' => (int)$subtask->assigneeid,
                'assigneename' => $assignee ? fullname($assignee) : get_string('deleteduser'),
                'submissioncontent' => $subtask->submissioncontent ?? '', 'submissionurl' => $subtask->submissionurl ?? '',
                'submittedby' => $submitter ? fullname($submitter) : '', 'submittedtime' => (int)$subtask->submittedtime,
                'reviewedby' => $reviewer ? fullname($reviewer) : '', 'reviewedtime' => (int)$subtask->reviewedtime,
                'reviewcomment' => (!$shared && $isteacher) ? '' : ($subtask->reviewcomment ?? ''), 'files' => $files,
                'messages' => array_map(function ($message) use ($users, $USER) {
                    $author = $users[(int)$message->userid] ?? null;
                    return ['author' => $author ? fullname($author) : get_string('deleteduser'),
                        'message' => $message->message, 'timecreated' => (int)$message->timecreated,
                        'mine' => (int)$message->userid === (int)$USER->id];
                }, $messagesbywork[(int)$subtask->id] ?? []),
                'canedit' => $writable && $assignedtoyou && in_array($subtask->status, ['inprogress', 'revision'], true),
                'cansubmit' => $writable && $assignedtoyou && in_array($subtask->status, ['inprogress', 'revision'], true),
                'canreview' => $canreviewwork && in_array($subtask->status, ['submitted', 'accepted'], true),
                'cancomment' => $writable && ($shared ? ($member || $leader || $isteacher)
                    : (!$isteacher && ($assignedtoyou || $canreviewwork))),
                'canmanage' => $canmanagework,
            ];
        }
        $adjusthistorydata = [];
        foreach ($adjusthistory as $entry) {
            $person = $users[(int)$entry->userid] ?? null;
            $author = $users[(int)$entry->setby] ?? null;
            $adjusthistorydata[] = [
                'member' => $person ? fullname($person) : get_string('deleteduser'),
                'percent' => (float)$entry->percent, 'note' => $entry->note,
                'setby' => $author ? fullname($author) : get_string('deleteduser'), 'timecreated' => (int)$entry->timecreated,
            ];
        }
        $activitylabels = [
            'memberwork_assigned' => 'Giao phần việc', 'memberwork_submitted' => 'Nộp kết quả',
            'memberwork_accepted' => 'Chấp nhận kết quả', 'memberwork_revision' => 'Yêu cầu bổ sung',
            'memberwork_file_uploaded' => 'Tải tệp kết quả lên', 'memberwork_file_deleted' => 'Xóa tệp kết quả',
            'memberwork_message' => 'Trao đổi phần việc',
        ];
        $activitydata = [];
        foreach (array_slice(array_values($activities), -30) as $event) {
            $actor = $users[(int)$event->userid] ?? null;
            $activitydata[] = [
                'actor' => $actor ? fullname($actor) : get_string('deleteduser'),
                'label' => $activitylabels[$event->action] ?? $event->action,
                'details' => (string)$event->details, 'timecreated' => (int)$event->timecreated,
            ];
        }
        return [
            'hasdata' => (bool)($subtasks || $activities || $adjustments || $adjusthistory),
            'members' => $members,
            'assignees' => $cardassignees,
            'subtasks' => $subtaskdata,
            'activities' => $activitydata,
            'adjusthistory' => $adjusthistorydata,
            'canmanage' => has_capability('mod/kanban:adjustcontribution', $context),
            'readyforreview' => kanban_ready_for_review($card->id), 'canmanagework' => $cancreatework];
    }
    /**
     * Define the return structure for member contribution evidence.
     *
     * @return external_single_structure The response definition.
     */
    public static function get_card_contribution_returns() {
        $member = new external_single_structure([
            'userid' => new external_value(PARAM_INT), 'name' => new external_value(PARAM_TEXT),
            'percent' => new external_value(PARAM_FLOAT),
            'events' => new external_value(PARAM_INT),
            'adjusted' => new external_value(PARAM_BOOL),
            'adjustmentnote' => new external_value(PARAM_TEXT), 'deliverables' => new external_value(PARAM_INT),
            'adjustedby' => new external_value(PARAM_TEXT), 'adjustedtime' => new external_value(PARAM_INT),
            'accepted' => new external_value(PARAM_INT), 'submitted' => new external_value(PARAM_INT),
            'revision' => new external_value(PARAM_INT),
        ]);
        $assignee = new external_single_structure([
            'userid' => new external_value(PARAM_INT), 'name' => new external_value(PARAM_TEXT),
        ]);
        $subtask = new external_single_structure([
            'id' => new external_value(PARAM_INT), 'title' => new external_value(PARAM_TEXT),
            'description' => new external_value(PARAM_RAW), 'duedate' => new external_value(PARAM_INT),
            'status' => new external_value(PARAM_ALPHANUMEXT), 'statuslabel' => new external_value(PARAM_TEXT),
            'assigneeid' => new external_value(PARAM_INT), 'assigneename' => new external_value(PARAM_TEXT),
            'submissioncontent' => new external_value(PARAM_RAW), 'submissionurl' => new external_value(PARAM_URL),
            'submittedby' => new external_value(PARAM_TEXT), 'submittedtime' => new external_value(PARAM_INT),
            'reviewedby' => new external_value(PARAM_TEXT), 'reviewedtime' => new external_value(PARAM_INT),
            'reviewcomment' => new external_value(PARAM_RAW),
            'files' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_FILE), 'hash' => new external_value(PARAM_TEXT),
                'canremove' => new external_value(PARAM_BOOL), 'url' => new external_value(PARAM_URL),
            ])),
            'messages' => new external_multiple_structure(new external_single_structure([
                'author' => new external_value(PARAM_TEXT), 'message' => new external_value(PARAM_RAW),
                'timecreated' => new external_value(PARAM_INT), 'mine' => new external_value(PARAM_BOOL),
            ])),
            'canedit' => new external_value(PARAM_BOOL), 'cansubmit' => new external_value(PARAM_BOOL),
            'canreview' => new external_value(PARAM_BOOL), 'cancomment' => new external_value(PARAM_BOOL),
            'canmanage' => new external_value(PARAM_BOOL),
        ]);
        $adjusthistory = new external_single_structure([
            'member' => new external_value(PARAM_TEXT), 'percent' => new external_value(PARAM_FLOAT),
            'note' => new external_value(PARAM_TEXT), 'setby' => new external_value(PARAM_TEXT),
            'timecreated' => new external_value(PARAM_INT),
        ]);
        $activity = new external_single_structure([
            'actor' => new external_value(PARAM_TEXT), 'label' => new external_value(PARAM_TEXT),
            'details' => new external_value(PARAM_RAW), 'timecreated' => new external_value(PARAM_INT),
        ]);
        return new external_single_structure([
            'hasdata' => new external_value(PARAM_BOOL), 'members' => new external_multiple_structure($member),
            'assignees' => new external_multiple_structure($assignee),
            'subtasks' => new external_multiple_structure($subtask),
            'activities' => new external_multiple_structure($activity),
            'adjusthistory' => new external_multiple_structure($adjusthistory),
            'readyforreview' => new external_value(PARAM_BOOL),
            'canmanage' => new external_value(PARAM_BOOL), 'canmanagework' => new external_value(PARAM_BOOL),
        ]);
    }

    /**
     * Define parameters for creating or updating a member deliverable.
     *
     * @return \core_external\external_function_parameters The parameter definition.
     */
    public static function save_subtask_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new external_value(PARAM_INT), 'cmid' => new external_value(PARAM_INT),
            'subtaskid' => new external_value(PARAM_INT, '', VALUE_DEFAULT, 0),
            'title' => new external_value(PARAM_TEXT), 'assigneeid' => new external_value(PARAM_INT),
            'description' => new external_value(PARAM_RAW, '', VALUE_DEFAULT, ''),
            'duedate' => new external_value(PARAM_INT, '', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Create a child task as a group member, leader, or teacher; only leaders and teachers may update one.
     *
     * @param int $cardid The Kanban card ID.
     * @param int $cmid The course module ID.
     * @param int $subtaskid Existing deliverable ID, or zero to create one.
     * @param string $title Deliverable title.
     * @param int $assigneeid Assigned member ID.
     * @param string $description Deliverable description.
     * @param int $duedate Due date timestamp.
     * @return array Save result and deliverable ID.
     */
    public static function save_subtask($cardid, $cmid, $subtaskid, $title, $assigneeid, $description = '', $duedate = 0) {
        global $DB, $USER;
        [$cm, $context, $kanban, $card, $teacher, $member] = self::contribution_context((int)$cardid, (int)$cmid);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        require_capability('mod/kanban:updateprogress', $context);
        $isleader = self::is_group_leader($card, $context);
        $shared = !empty($kanban->sharedwork);
        $canmanagework = $isleader || ($shared && $teacher);
        $assignees = kanban_get_card_assignee_ids($card->id);
        if (!$assignees && !empty($card->assigned_to)) {
            $assignees = [(int)$card->assigned_to];
        }
        if (!$shared) {
            $assignees = kanban_get_card_member_ids($card);
        }
        if ((!$canmanagework && (!$shared || !$member)) || (!$canmanagework && (int)$subtaskid > 0)) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }
        $title = trim($title);
        if ($title === '' || !in_array((int)$assigneeid, array_map('intval', $assignees), true)) {
            throw new \invalid_parameter_exception('A title and a parent-card assignee are required.');
        }
        $record = (object)[
            'cardid' => $card->id, 'title' => $title, 'assigneeid' => (int)$assigneeid,
            'description' => trim($description), 'duedate' => max(0, (int)$duedate), 'weight' => 1,
        ];
        $oldassigneeid = 0;
        if ((int)$subtaskid) {
            $existing = $DB->get_record('kanban_card_subtasks', ['id' => (int)$subtaskid, 'cardid' => $card->id], '*', MUST_EXIST);
            $record->id = (int)$subtaskid;
            $oldassigneeid = (int)$existing->assigneeid;
            $record->status = $existing->status;
            $record->submissioncontent = $existing->submissioncontent;
            $record->submissionurl = $existing->submissionurl;
            $record->submittedbyid = $existing->submittedbyid;
            $record->submittedtime = $existing->submittedtime;
            $record->reviewedbyid = $existing->reviewedbyid;
            $record->reviewedtime = $existing->reviewedtime;
            $record->reviewcomment = $existing->reviewcomment;
            $record->done = $existing->done;
            $record->donebyid = $existing->donebyid;
            $record->donetime = $existing->donetime;
            $record->sortorder = $existing->sortorder;
            $record->timecreated = $existing->timecreated;
            $DB->update_record('kanban_card_subtasks', $record);
        } else {
            $record->timecreated = time();
            $record->sortorder = $DB->count_records('kanban_card_subtasks', ['cardid' => $card->id]);
            $record->status = 'inprogress';
            $record->submissionurl = '';
            $record->id = $DB->insert_record('kanban_card_subtasks', $record);
        }
        kanban_log_card_change($card->id, 'memberwork_assigned', $title . ' → ' . $assigneeid);
        if (!$subtaskid || $oldassigneeid !== (int)$assigneeid) {
            kanban_notify_member_work_assignee($card, $cm, $record, (int)$assigneeid);
        }
        return ['status' => true, 'id' => (int)$record->id];
    }

    /**
     * Return the save result structure.
     *
     * @return external_single_structure The return definition.
     */
    public static function save_subtask_returns() {
        return new external_single_structure(['status' => new external_value(PARAM_BOOL), 'id' => new external_value(PARAM_INT)]);
    }

    /**
     * Define parameters for submitting a member deliverable.
     *
     * @return \core_external\external_function_parameters The parameter definition.
     */
    public static function submit_member_work_parameters() {
        return new \core_external\external_function_parameters([
            'subtaskid' => new external_value(PARAM_INT), 'cmid' => new external_value(PARAM_INT),
            'content' => new external_value(PARAM_RAW, '', VALUE_DEFAULT, ''),
            'url' => new external_value(PARAM_URL, '', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Submit the result of the current member's assigned deliverable.
     *
     * @param int $subtaskid The deliverable ID.
     * @param int $cmid The course module ID.
     * @param string $content Submission text.
     * @param string $url Optional result URL.
     * @return array Submission status and time.
     */
    public static function submit_member_work($subtaskid, $cmid, $content = '', $url = '') {
        global $DB, $USER;
        $subtask = $DB->get_record('kanban_card_subtasks', ['id' => (int)$subtaskid], '*', MUST_EXIST);
        [$cm, $context, $kanban, $card] = self::contribution_context((int)$subtask->cardid, (int)$cmid);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        require_capability('mod/kanban:updateprogress', $context);
        if (
            self::is_teacher_viewer($context) || (int)$subtask->assigneeid !== (int)$USER->id ||
                !in_array($subtask->status, ['inprogress', 'revision'], true)
        ) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }
        $content = trim($content);
        $url = trim($url);
        $hasfiles = get_file_storage()->get_area_files(
            $context->id,
            'mod_kanban',
            'member_work_submission',
            (int)$subtask->id,
            'id',
            false
        );
        if ($content === '' && $url === '' && !$hasfiles) {
            throw new \moodle_exception('memberwork_submission_required', 'mod_kanban');
        }
        $now = time();
        $subtask->submissioncontent = $content;
        $subtask->submissionurl = $url;
        $subtask->status = 'submitted';
        $subtask->submittedbyid = (int)$USER->id;
        $subtask->submittedtime = $now;
        $subtask->reviewedbyid = 0;
        $subtask->reviewedtime = 0;
        $subtask->reviewcomment = '';
        $subtask->done = 0;
        $subtask->donebyid = 0;
        $subtask->donetime = 0;
        $transaction = $DB->start_delegated_transaction();
        $DB->update_record('kanban_card_subtasks', $subtask);
        kanban_log_card_change($card->id, 'submission_due', $subtask->id . ':' . $now . ':' . (int)$subtask->duedate);
        kanban_log_card_change($card->id, 'memberwork_submitted', (string)$subtask->id . ':' . $subtask->title);
        $transaction->allow_commit();
        kanban_notify_member_work_status($card, $cm, $subtask, 'submitted');
        return ['status' => true, 'submittedtime' => $now];
    }

    /**
     * Return the member submission result structure.
     *
     * @return external_single_structure The return definition.
     */
    public static function submit_member_work_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL), 'submittedtime' => new external_value(PARAM_INT),
        ]);
    }

    /**
     * Define parameters for reviewing a member deliverable.
     *
     * @return \core_external\external_function_parameters The parameter definition.
     */
    public static function review_member_work_parameters() {
        return new \core_external\external_function_parameters([
            'subtaskid' => new external_value(PARAM_INT), 'cmid' => new external_value(PARAM_INT),
            'decision' => new external_value(PARAM_ALPHA), 'comment' => new external_value(PARAM_RAW, '', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Accept a deliverable or request a revision from its member.
     *
     * @param int $subtaskid The deliverable ID.
     * @param int $cmid The course module ID.
     * @param string $decision Review decision.
     * @param string $comment Review feedback or revision request.
     * @return array Review status and time.
     */
    public static function review_member_work($subtaskid, $cmid, $decision, $comment = '') {
        global $DB, $USER;
        $subtask = $DB->get_record('kanban_card_subtasks', ['id' => (int)$subtaskid], '*', MUST_EXIST);
        [$cm, $context, $kanban, $card, $teacher] = self::contribution_context((int)$subtask->cardid, (int)$cmid);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        $isleader = self::is_group_leader($card, $context);
        if (!$isleader) {
            throw new \required_capability_exception($context, 'mod/kanban:reviewmemberwork', 'nopermissions', '');
        }
        $isreopen = $decision === 'revision' && $subtask->status === 'accepted';
        if (
            !in_array($decision, ['accepted', 'revision'], true) ||
                ($subtask->status !== 'submitted' && !$isreopen) ||
                ($decision === 'accepted' && $subtask->status !== 'submitted')
        ) {
            throw new \invalid_parameter_exception(
                'Only submitted work can be accepted; accepted work can be reopened for revision.'
            );
        }
        $comment = trim($comment);
        if ($decision === 'revision' && $comment === '') {
            throw new \moodle_exception('memberwork_review_comment_required', 'mod_kanban');
        }
        $transaction = $DB->start_delegated_transaction();
        $subtask->status = $decision;
        $subtask->reviewedbyid = (int)$USER->id;
        $subtask->reviewedtime = time();
        $subtask->reviewcomment = $comment;
        $subtask->done = (int)($decision === 'accepted');
        $subtask->donebyid = $decision === 'accepted' ? (int)$USER->id : 0;
        $subtask->donetime = $decision === 'accepted' ? $subtask->reviewedtime : 0;
        $DB->update_record('kanban_card_subtasks', $subtask);
        if ($comment !== '') {
            $DB->insert_record('kanban_member_work_messages', (object)[
                'subtaskid' => (int)$subtask->id, 'userid' => (int)$USER->id,
                'message' => $comment, 'timecreated' => (int)$subtask->reviewedtime,
            ]);
        }
        kanban_log_card_change($card->id, 'memberwork_' . $decision, (string)$subtask->id . ':' . $subtask->title . ':' . $comment);
        $transaction->allow_commit();
        kanban_notify_member_work_status($card, $cm, $subtask, 'reviewed');
        return ['status' => true, 'reviewedtime' => (int)$subtask->reviewedtime];
    }

    /**
     * Return the review result structure.
     *
     * @return external_single_structure The return definition.
     */
    public static function review_member_work_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL), 'reviewedtime' => new external_value(PARAM_INT),
        ]);
    }

    /**
     * Define parameters for a member deliverable conversation message.
     *
     * @return \core_external\external_function_parameters The parameter definition.
     */
    public static function send_member_work_message_parameters() {
        return new external_function_parameters([
            'subtaskid' => new external_value(PARAM_INT), 'cmid' => new external_value(PARAM_INT),
            'message' => new external_value(PARAM_RAW),
        ]);
    }

    /**
     * Store a message in the conversation attached to a deliverable.
     *
     * @param int $subtaskid The deliverable ID.
     * @param int $cmid The course module ID.
     * @param string $message Message text.
     * @return array Message ID and creation time.
     */
    public static function send_member_work_message($subtaskid, $cmid, $message) {
        global $DB, $USER;
        $subtask = $DB->get_record('kanban_card_subtasks', ['id' => (int)$subtaskid], '*', MUST_EXIST);
        [$cm, $context, $kanban, $card, $teacher, $member] =
            self::contribution_context((int)$subtask->cardid, (int)$cmid);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        require_capability('mod/kanban:updateprogress', $context);
        $isteacher = self::is_teacher_viewer($context);
        $isleader = self::is_group_leader($card, $context);
        $message = trim(clean_param($message, PARAM_TEXT));
        $cancomment = !empty($kanban->sharedwork)
            ? ($member || $isleader || $isteacher)
            : ($isleader || (!$isteacher && (int)$subtask->assigneeid === (int)$USER->id));
        if (!$cancomment) {
            throw new \required_capability_exception($context, 'mod/kanban:reviewmemberwork', 'nopermissions', '');
        }
        if ($message === '') {
            throw new \invalid_parameter_exception('Message cannot be empty.');
        }
        $now = time();
        $id = $DB->insert_record('kanban_member_work_messages', (object)[
            'subtaskid' => (int)$subtask->id, 'userid' => (int)$USER->id,
            'message' => $message, 'timecreated' => $now,
        ]);
        kanban_log_card_change($card->id, 'memberwork_message', (string)$subtask->id . ':' . $message);
        return ['status' => true, 'id' => (int)$id, 'timecreated' => $now];
    }

    /**
     * Return the saved message result structure.
     *
     * @return external_single_structure The return definition.
     */
    public static function send_member_work_message_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL), 'id' => new external_value(PARAM_INT),
            'timecreated' => new external_value(PARAM_INT),
        ]);
    }

    /**
     * Define parameters for deleting a member submission file.
     *
     * @return \core_external\external_function_parameters The parameter definition.
     */
    public static function delete_member_work_file_parameters() {
        return new external_function_parameters([
            'subtaskid' => new external_value(PARAM_INT), 'cmid' => new external_value(PARAM_INT),
            'filehash' => new external_value(PARAM_ALPHANUMEXT),
        ]);
    }

    /**
     * Remove one of the current assignee's files while work is editable.
     *
     * @param int $subtaskid The deliverable ID.
     * @param int $cmid The course module ID.
     * @param string $filehash The stored file hash.
     * @return array Deletion status.
     */
    public static function delete_member_work_file($subtaskid, $cmid, $filehash) {
        global $DB, $USER;
        $subtask = $DB->get_record('kanban_card_subtasks', ['id' => (int)$subtaskid], '*', MUST_EXIST);
        [$cm, $context, $kanban, $card] = self::contribution_context((int)$subtask->cardid, (int)$cmid);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        require_capability('mod/kanban:updateprogress', $context);
        if (
            self::is_teacher_viewer($context) || (int)$subtask->assigneeid !== (int)$USER->id ||
                !in_array($subtask->status, ['inprogress', 'revision'], true)
        ) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }
        $file = get_file_storage()->get_file_by_hash($filehash);
        if (
            !$file || $file->is_directory() || (int)$file->get_contextid() !== (int)$context->id ||
                $file->get_component() !== 'mod_kanban' || $file->get_filearea() !== 'member_work_submission' ||
                (int)$file->get_itemid() !== (int)$subtask->id
        ) {
            throw new \moodle_exception('filenotfound');
        }
        $filename = $file->get_filename();
        $file->delete();
        kanban_log_card_change($card->id, 'memberwork_file_deleted', (string)$subtask->id . ':' . $filename);
        return ['status' => true];
    }

    /**
     * Return the file deletion result structure.
     *
     * @return external_single_structure The return definition.
     */
    public static function delete_member_work_file_returns() {
        return new external_single_structure(['status' => new external_value(PARAM_BOOL)]);
    }

    /**
     * Define parameters for the deprecated subtask completion endpoint.
     *
     * @return \core_external\external_function_parameters The parameter definition.
     */
    public static function toggle_subtask_parameters() {
        return new \core_external\external_function_parameters([
            'subtaskid' => new external_value(PARAM_INT),
            'cmid' => new external_value(PARAM_INT),
        ]);
    }

    /**
     * Reject use of the deprecated completion endpoint.
     *
     * @param int $subtaskid The deliverable ID.
     * @param int $cmid The course module ID.
     * @return never This method always throws an exception.
     */
    public static function toggle_subtask($subtaskid, $cmid) {
        throw new \moodle_exception('memberwork_use_submit', 'mod_kanban');
    }

    /**
     * Return the deprecated endpoint result structure.
     *
     * @return external_single_structure The return definition.
     */
    public static function toggle_subtask_returns() {
        return new external_single_structure(['status' => new external_value(PARAM_BOOL)]);
    }

    /**
     * Define parameters for deleting a member deliverable.
     *
     * @return \core_external\external_function_parameters The parameter definition.
     */
    public static function delete_subtask_parameters() {
        return new \core_external\external_function_parameters([
            'subtaskid' => new external_value(PARAM_INT),
            'cmid' => new external_value(PARAM_INT),
        ]);
    }

    /**
     * Delete a member deliverable and its files and conversation.
     *
     * @param int $subtaskid The deliverable ID.
     * @param int $cmid The course module ID.
     * @return array Deletion status.
     */
    public static function delete_subtask($subtaskid, $cmid) {
        global $DB, $USER;
        $subtask = $DB->get_record('kanban_card_subtasks', ['id' => $subtaskid], '*', MUST_EXIST);
        [$cm, $context, $kanban, $card, $teacher] = self::contribution_context((int)$subtask->cardid, (int)$cmid);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        $isleader = self::is_group_leader($card, $context);
        if (!$isleader && (empty($kanban->sharedwork) || !$teacher)) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }
        get_file_storage()->delete_area_files($context->id, 'mod_kanban', 'member_work_submission', (int)$subtask->id);
        $DB->delete_records('kanban_member_work_messages', ['subtaskid' => $subtask->id]);
        $DB->delete_records('kanban_card_subtasks', ['id' => $subtask->id]);
        kanban_log_card_change($card->id, 'memberwork_deleted', (string)$subtask->id . ':' . $subtask->title);
        return ['status' => true];
    }

    /**
     * Return the deliverable deletion result structure.
     *
     * @return external_single_structure The return definition.
     */
    public static function delete_subtask_returns() {
        return new external_single_structure(['status' => new external_value(PARAM_BOOL)]);
    }

    /**
     * Define parameters for a teacher contribution adjustment.
     *
     * @return \core_external\external_function_parameters The parameter definition.
     */
    public static function set_contribution_adjust_parameters() {
        return new \core_external\external_function_parameters([
            'cardid' => new external_value(PARAM_INT), 'cmid' => new external_value(PARAM_INT),
            'adjustments' => new external_multiple_structure(new external_single_structure([
                'userid' => new external_value(PARAM_INT), 'percent' => new external_value(PARAM_FLOAT),
            ])), 'note' => new external_value(PARAM_TEXT),
        ]);
    }

    /**
     * Save teacher-adjusted contribution percentages and their audit history.
     *
     * @param int $cardid The Kanban card ID.
     * @param int $cmid The course module ID.
     * @param array $adjustments Member percentage adjustments.
     * @param string $note Required reason for the adjustment.
     * @return array Save status.
     */
    public static function set_contribution_adjust($cardid, $cmid, $adjustments, $note) {
        global $DB, $USER;
        [$cm, $context, $kanban, $card] = self::contribution_context((int)$cardid, (int)$cmid);
        \mod_kanban\local\board_team::require_open($kanban, $context);
        require_capability('mod/kanban:adjustcontribution', $context);
        $assignees = kanban_get_card_member_ids($card);
        $values = [];
        foreach ($adjustments as $adjustment) {
            $uid = (int)$adjustment['userid'];
            $percent = (float)$adjustment['percent'];
            if (!in_array($uid, array_map('intval', $assignees), true) || $percent < 0 || $percent > 100 || isset($values[$uid])) {
                throw new \invalid_parameter_exception('Invalid contribution adjustment member or percentage.');
            }
            $values[$uid] = $percent;
        }
        if (trim($note) === '' || count($values) !== count($assignees) || abs(array_sum($values) - 100.0) > 0.01) {
            throw new \invalid_parameter_exception('Adjustments must cover all assignees and sum to 100 with a note.');
        }
        $tx = $DB->start_delegated_transaction();
        $previousvalues = [];
        foreach ($DB->get_records('kanban_contrib_adjust', ['cardid' => $card->id]) as $adjustment) {
            $previousvalues[(int)$adjustment->userid] = $adjustment;
        }
        $now = time();
        $changedhistoryids = [];
        foreach ($values as $uid => $percent) {
            $existing = $previousvalues[(int)$uid] ?? false;
            $changed = !$existing || round((float)$existing->percent, 2) !== round($percent, 2);
            $row = (object)[
                'cardid' => $card->id,
                'userid' => $uid,
                'percent' => $percent,
                'note' => trim($note),
                'setby' => (int)$USER->id,
                'timemodified' => $now,
            ];
            if ($existing) {
                $row->id = $existing->id;
                $DB->update_record('kanban_contrib_adjust', $row);
            } else {
                $DB->insert_record('kanban_contrib_adjust', $row);
            }
            $historyid = $DB->insert_record('kanban_contrib_adjust_history', (object)[
                'cardid' => $card->id, 'userid' => $uid, 'percent' => $percent, 'note' => trim($note),
                'setby' => (int)$USER->id, 'timecreated' => $now,
            ]);
            if ($changed) {
                $changedhistoryids[(int)$uid] = (int)$historyid;
            }
        }
        $tx->allow_commit();

        foreach ($changedhistoryids as $userid => $historyid) {
            kanban_notify_contribution_adjustment($card, $cm, (int)$userid, (int)$historyid);
        }
        return ['status' => true];
    }

    /**
     * Return the contribution adjustment result structure.
     *
     * @return external_single_structure The return definition.
     */
    public static function set_contribution_adjust_returns() {
        return new external_single_structure(['status' => new external_value(PARAM_BOOL)]);
    }
}
