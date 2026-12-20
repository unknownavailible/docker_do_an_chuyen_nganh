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
 * Backup kanban stepslib implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backup structure definition for the Kanban activity.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_kanban_activity_structure_step extends backup_activity_structure_step {
    /**
     * Define the structure and data sources for the activity backup.
     */
    protected function define_structure() {
        $kanban = new backup_nested_element('kanban', ['id'], [
            'course', 'assignmentid', 'boarddeadline', 'sharedwork', 'finalsubmissionpolicy',
            'contrib_w_subtask', 'contrib_w_time', 'contrib_w_activity',
            'contrib_show_students', 'contrib_silent_days', 'creatorid', 'name', 'intro', 'introformat',
            'timecreated', 'timemodified',
        ]);

        $columns = new backup_nested_element('columns');
        $column = new backup_nested_element('column', ['id'], [
            'kanbanid', 'title', 'description', 'color', 'sortorder', 'wip_limit', 'statekey',
        ]);

        $cards = new backup_nested_element('cards');
        $card = new backup_nested_element('card', ['id'], [
            'kanbanid', 'columnid', 'groupid', 'creatorid', 'title', 'description', 'assigned_to', 'group_leaderid',
            'duedate', 'sortorder', 'coverkey', 'pinned', 'time_allocated', 'time_spent', 'task_url',
            'submission_url', 'workflow_state', 'submittedby', 'submittedtime', 'reviewedby',
            'reviewedtime', 'revisioncount', 'priority', 'timecreated', 'timemodified',
        ]);

        $assignees = new backup_nested_element('assignees');
        $assignee = new backup_nested_element('assignee', ['id'], ['cardid', 'userid']);

        $limits = new backup_nested_element('teamlimits');
        $limit = new backup_nested_element('teamlimit', ['id'], ['groupid', 'teamlimit']);
        $members = new backup_nested_element('members');
        $member = new backup_nested_element('member', ['id'], [
            'kanbanid', 'userid', 'groupid', 'student_role', 'self_evaluation', 'is_evaluated',
        ]);

        $comments = new backup_nested_element('comments');
        $comment = new backup_nested_element('comment', ['id'], [
            'cardid', 'userid', 'comment', 'timecreated',
        ]);

        $history = new backup_nested_element('history');
        $historyentry = new backup_nested_element('entry', ['id'], [
            'cardid', 'userid', 'action', 'details', 'timecreated',
        ]);

        $subtasks = new backup_nested_element('subtasks');
        $subtask = new backup_nested_element('subtask', ['id'], [
            'cardid', 'title', 'assigneeid', 'weight', 'done', 'donebyid', 'donetime', 'sortorder', 'timecreated',
            'description', 'duedate', 'status', 'submissioncontent', 'submissionurl', 'submittedbyid', 'submittedtime',
            'reviewedbyid', 'reviewedtime', 'reviewcomment',
        ]);
        $workmessages = new backup_nested_element('messages');
        $workmessage = new backup_nested_element('message', ['id'], ['subtaskid', 'userid', 'message', 'timecreated']);
        $timelogs = new backup_nested_element('timelogs');
        $timelog = new backup_nested_element('timelog', ['id'], ['cardid', 'userid', 'minutes', 'note', 'timecreated', 'source']);
        $adjustments = new backup_nested_element('adjustments');
        $adjustment = new backup_nested_element('adjustment', ['id'], [
            'cardid', 'userid', 'percent', 'note', 'setby', 'timemodified',
        ]);
        $adjustmenthistory = new backup_nested_element('adjustmenthistories');
        $adjustmenthistoryentry = new backup_nested_element('adjustmenthistory', ['id'], [
            'cardid', 'userid', 'percent', 'note', 'setby', 'timecreated',
        ]);

        $kanban->add_child($columns);
        $columns->add_child($column);
        $kanban->add_child($cards);
        $cards->add_child($card);
        $card->add_child($assignees);
        $assignees->add_child($assignee);
        $burndown = new backup_nested_element('burndown');
        $point = new backup_nested_element(
            'burnpoint',
            ['id'],
            ['groupid', 'timecreated', 'deadline', 'planned', 'total', 'remaining']
        );
        $kanban->add_child($burndown);
        $burndown->add_child($point);
        $point->set_source_table('kanban_burndown', ['kanbanid' => backup::VAR_PARENTID], 'id ASC');
        $point->annotate_ids('group', 'groupid');
        $kanban->add_child($limits);
        $limits->add_child($limit);
        $kanban->add_child($members);
        $members->add_child($member);
        $card->add_child($comments);
        $comments->add_child($comment);
        $card->add_child($history);
        $history->add_child($historyentry);
        $card->add_child($subtasks);
        $subtasks->add_child($subtask);
        $subtask->add_child($workmessages);
        $workmessages->add_child($workmessage);
        $card->add_child($timelogs);
        $timelogs->add_child($timelog);
        $card->add_child($adjustments);
        $adjustments->add_child($adjustment);
        $card->add_child($adjustmenthistory);
        $adjustmenthistory->add_child($adjustmenthistoryentry);

        $column->set_source_table('kanban_columns', ['kanbanid' => backup::VAR_PARENTID]);
        $card->set_source_table('kanban_cards', ['kanbanid' => backup::VAR_PARENTID]);
        $assignee->set_source_table('kanban_card_assignees', ['cardid' => backup::VAR_PARENTID]);
        $limit->set_source_table('kanban_team_limits', ['kanbanid' => backup::VAR_PARENTID]);
        $limit->annotate_ids('group', 'groupid');
        $member->set_source_table('kanban_members', ['kanbanid' => backup::VAR_PARENTID]);
        $comment->set_source_table('kanban_card_comments', ['cardid' => backup::VAR_PARENTID]);
        $historyentry->set_source_table('kanban_card_history', ['cardid' => backup::VAR_PARENTID]);
        $subtask->set_source_table('kanban_card_subtasks', ['cardid' => backup::VAR_PARENTID]);
        $workmessage->set_source_table('kanban_member_work_messages', ['subtaskid' => backup::VAR_PARENTID]);
        $timelog->set_source_table('kanban_time_log', ['cardid' => backup::VAR_PARENTID]);
        $adjustment->set_source_table('kanban_contrib_adjust', ['cardid' => backup::VAR_PARENTID]);
        $adjustmenthistoryentry->set_source_table('kanban_contrib_adjust_history', ['cardid' => backup::VAR_PARENTID]);
        $kanban->set_source_table('kanban', ['id' => backup::VAR_ACTIVITYID]);

        $kanban->annotate_files('mod_kanban', 'intro', null);
        $kanban->annotate_files('mod_kanban', 'activityfiles', null);
        $card->annotate_files('mod_kanban', 'card_attachments', 'id');
        $card->annotate_files('mod_kanban', 'submission_files', 'id');
        $subtask->annotate_files('mod_kanban', 'member_work_submission', 'id');
        $card->annotate_files('mod_kanban', 'final_submissions', 'groupid');

        return $this->prepare_activity_structure($kanban);
    }
}
