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
 * Restore kanban stepslib implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restore structure handler for the Kanban activity.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_kanban_activity_structure_step extends restore_activity_structure_step {
    /**
     * Define the XML structure and restore paths.
     */
    protected function define_structure() {
        $paths = [];
        $paths[] = new restore_path_element('kanban', '/activity/kanban');
        $paths[] = new restore_path_element('column', '/activity/kanban/columns/column');
        $paths[] = new restore_path_element('card', '/activity/kanban/cards/card');
        $paths[] = new restore_path_element('assignee', '/activity/kanban/cards/card/assignees/assignee');
        $paths[] = new restore_path_element('burnpoint', '/activity/kanban/burndown/burnpoint');
        $paths[] = new restore_path_element('teamlimit', '/activity/kanban/teamlimits/teamlimit');
        $paths[] = new restore_path_element('member', '/activity/kanban/members/member');
        $paths[] = new restore_path_element('comment', '/activity/kanban/cards/card/comments/comment');
        $paths[] = new restore_path_element('history', '/activity/kanban/cards/card/history/entry');
        $paths[] = new restore_path_element('subtask', '/activity/kanban/cards/card/subtasks/subtask');
        $paths[] = new restore_path_element('workmessage', '/activity/kanban/cards/card/subtasks/subtask/messages/message');
        $paths[] = new restore_path_element('timelog', '/activity/kanban/cards/card/timelogs/timelog');
        $paths[] = new restore_path_element('adjustment', '/activity/kanban/cards/card/adjustments/adjustment');
        $paths[] = new restore_path_element(
            'adjustmenthistory',
            '/activity/kanban/cards/card/adjustmenthistories/adjustmenthistory'
        );
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restore the Kanban activity record.
     *
     * @param mixed $data
     */
    protected function process_kanban($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->course = $this->get_courseid();
        $data->creatorid = $this->map_userid($data->creatorid);
        $data->boarddeadline = empty($data->boarddeadline) ? 0 : $this->apply_date_offset($data->boarddeadline);
        $data->sharedwork = $data->sharedwork ?? 0;
        $data->finalsubmissionpolicy = $data->finalsubmissionpolicy ?? 'leader';
        if (!empty($data->assignmentid)) {
            $assign = $DB->get_record('assign', ['id' => (int)$data->assignmentid, 'course' => $data->course]);
            $data->assignmentid = $assign ? (int)$assign->id : 0;
        } else {
            $data->assignmentid = 0;
        }
        $newid = $DB->insert_record('kanban', $data);
        $this->apply_activity_instance($newid);
    }

    /**
     * Restore a workflow column.
     *
     * @param mixed $data
     */
    protected function process_column($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->kanbanid = $this->get_new_parentid('kanban');
        $data->statekey = $data->statekey ?? '';
        $newid = $DB->insert_record('kanban_columns', $data);
        $this->set_mapping('kanban_column', $oldid, $newid);
    }

    /**
     * Restore a Kanban card.
     *
     * @param mixed $data
     */
    protected function process_card($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->kanbanid = $this->get_new_parentid('kanban');
        $data->columnid = $this->get_mappingid('kanban_column', $data->columnid);
        $oldgroupid = (int)$data->groupid;
        if ($oldgroupid && $this->map_groupid($oldgroupid)) {
            $this->set_mapping('kanban_final_group', $oldgroupid, $this->map_groupid($oldgroupid), true);
        }
        $data->groupid = $this->map_groupid($data->groupid);
        $data->assigned_to = $this->map_userid($data->assigned_to);
        $data->group_leaderid = $this->map_userid($data->group_leaderid ?? 0);
        $data->creatorid = $this->map_userid($data->creatorid ?? 0);
        $newid = $DB->insert_record('kanban_cards', $data);
        $this->set_mapping('kanban_card', $oldid, $newid, true);
    }

    /**
     * Restore a card assignee.
     *
     * @param mixed $data
     */
    protected function process_assignee($data) {
        global $DB;

        $data = (object)$data;
        $data->cardid = $this->get_mappingid('kanban_card', $data->cardid);
        $data->userid = $this->map_userid($data->userid);
        if ($data->cardid && $data->userid) {
            $DB->insert_record('kanban_card_assignees', $data);
        }
    }

    /**
     * Preserve event order and shift the planning window with the course.
     */
    protected function process_burnpoint($data) {
        global $DB;
        $gid = $this->map_groupid($data['groupid']);
        if (!$gid && $data['groupid']) {
            return;
        }
        unset($data['id']);
        $data['kanbanid'] = $this->get_new_parentid('kanban');
        $data['groupid'] = $gid;
        $data['timecreated'] = $this->apply_date_offset($data['timecreated']);
        if ($data['deadline']) {
            $data['deadline'] = $this->apply_date_offset($data['deadline']);
        }
        $DB->insert_record('kanban_burndown', $data);
    }

    /**
     * Restore a size limit only when the original Moodle group could be mapped.
     *
     * @param mixed $data
     */
    protected function process_teamlimit($data) {
        global $DB;
        $groupid = $this->map_groupid($data['groupid']);
        if (!$groupid && !empty($data['groupid'])) {
            return;
        }
        $scope = ['kanbanid' => $this->get_new_parentid('kanban'), 'groupid' => $groupid];
        if (!$DB->record_exists('kanban_team_limits', $scope)) {
            $DB->insert_record('kanban_team_limits', $scope + ['teamlimit' => (int)$data['teamlimit']]);
        }
    }

    /**
     * Restore an activity member.
     *
     * @param mixed $data
     */
    protected function process_member($data) {
        global $DB;
        if (!empty($data['teamlimit']) && $data['student_role'] === 'leader') {
            $this->process_teamlimit($data);
        }
        unset($data['teamlimit']);

        $data = (object)$data;
        $data->kanbanid = $this->get_new_parentid('kanban');
        $data->userid = $this->map_userid($data->userid);
        $data->groupid = $this->map_groupid($data->groupid);
        if ($data->userid) {
            $DB->insert_record('kanban_members', $data);
        }
    }

    /**
     * Restore a card comment.
     *
     * @param mixed $data
     */
    protected function process_comment($data) {
        global $DB;

        $data = (object)$data;
        $data->cardid = $this->get_mappingid('kanban_card', $data->cardid);
        $data->userid = $this->map_userid($data->userid);
        if ($data->cardid && $data->userid) {
            $DB->insert_record('kanban_card_comments', $data);
        }
    }

    /**
     * Restore a card history entry.
     *
     * @param mixed $data
     */
    protected function process_history($data) {
        global $DB;

        $data = (object)$data;
        $data->cardid = $this->get_mappingid('kanban_card', $data->cardid);
        $data->userid = $this->map_userid($data->userid);
        if ($data->cardid && $data->userid) {
            $DB->insert_record('kanban_card_history', $data);
        }
    }

    /**
     * Restore a subtask and remap assigned/completing users.
     *
     * @param mixed $data
     */
    protected function process_subtask($data) {
        global $DB;
        $data = (object)$data;
        $data->cardid = $this->get_mappingid('kanban_card', $data->cardid);
        $data->assigneeid = $this->map_userid($data->assigneeid);
        $data->donebyid = $this->map_userid($data->donebyid);
        $data->submittedbyid = $this->map_userid($data->submittedbyid ?? 0);
        $data->reviewedbyid = $this->map_userid($data->reviewedbyid ?? 0);
        if ($data->cardid) {
            $oldid = $data->id;
            $newid = $DB->insert_record('kanban_card_subtasks', $data);
            $this->set_mapping('kanban_subtask', $oldid, $newid, true);
        }
    }
    /**
     * Restore one conversation entry and remap its owner and deliverable.
     *
     * @param mixed $data
     */
    protected function process_workmessage($data) {
        global $DB;
        $data = (object)$data;
        $data->subtaskid = $this->get_mappingid('kanban_subtask', $data->subtaskid);
        $data->userid = $this->map_userid($data->userid);
        if ($data->subtaskid && $data->userid) {
            $DB->insert_record('kanban_member_work_messages', $data);
        }
    }
    /**
     * Restore a time log and remap its user.
     *
     * @param mixed $data
     */
    protected function process_timelog($data) {
        global $DB;
        $data = (object)$data;
        $data->cardid = $this->get_mappingid('kanban_card', $data->cardid);
        $data->userid = $this->map_userid($data->userid);
        if ($data->cardid && $data->userid) {
            $DB->insert_record('kanban_time_log', $data);
        }
    }
    /**
     * Restore an adjustment and remap target and setter.
     *
     * @param mixed $data
     */
    protected function process_adjustment($data) {
        global $DB;
        $data = (object)$data;
        $data->cardid = $this->get_mappingid('kanban_card', $data->cardid);
        $data->userid = $this->map_userid($data->userid);
        $data->setby = $this->map_userid($data->setby);
        if ($data->cardid && $data->userid && $data->setby) {
            $DB->insert_record('kanban_contrib_adjust', $data);
        }
    }

    /**
     * Restore an adjustment audit entry and remap its users.
     *
     * @param mixed $data
     */
    protected function process_adjustmenthistory($data) {
        global $DB;
        $data = (object)$data;
        $data->cardid = $this->get_mappingid('kanban_card', $data->cardid);
        $data->userid = $this->map_userid($data->userid);
        $data->setby = $this->map_userid($data->setby);
        if ($data->cardid && $data->userid && $data->setby) {
            $DB->insert_record('kanban_contrib_adjust_history', $data);
        }
    }

    /**
     * Map a backed-up user ID to its restored ID.
     *
     * @param int $oldid
     */
    protected function map_userid($oldid) {
        if (empty($oldid)) {
            return 0;
        }
        $newid = $this->get_mappingid('user', $oldid);
        return $newid ? $newid : 0;
    }

    /**
     * Map a backed-up group ID to its restored ID.
     *
     * @param int $oldid
     */
    protected function map_groupid($oldid) {
        if (empty($oldid)) {
            return 0;
        }
        $newid = $this->get_mappingid('group', $oldid);
        return $newid ? $newid : 0;
    }

    /**
     * Restore files related to the Kanban activity.
     */
    protected function after_execute() {
        $this->add_related_files('mod_kanban', 'intro', null);
        $this->add_related_files('mod_kanban', 'activityfiles', null);
        $this->add_related_files('mod_kanban', 'member_work_submission', 'kanban_subtask');
        $this->add_related_files('mod_kanban', 'final_submissions', 'kanban_final_group');
        $this->add_related_files('mod_kanban', 'final_submissions', null, null, 0);
        $this->add_related_files('mod_kanban', 'card_attachments', 'kanban_card');
        $this->add_related_files('mod_kanban', 'submission_files', 'kanban_card');
    }
}
