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
 * Tests for final group submissions.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class final_submission_test extends advanced_testcase {
    /**
     * Verify final submission is gated by completion and the configured group policy.
     */
    public function test_completion_and_submission_policy(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $leader = $generator->create_user();
        $member = $generator->create_user();
        $editingteacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $generator->enrol_user($teacher->id, $course->id, $editingteacherrole->id);
        $generator->enrol_user($leader->id, $course->id, $studentrole->id);
        $generator->enrol_user($member->id, $course->id, $studentrole->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        groups_add_member($group->id, $leader->id);
        groups_add_member($group->id, $member->id);
        $kanban = $generator->create_module('kanban', [
            'course' => $course->id,
            'name' => 'Final submission test',
            'groupmode' => SEPARATEGROUPS,
        ]);
        $cm = get_coursemodule_from_instance('kanban', $kanban->id, $course->id, false, MUST_EXIST);
        $column = $DB->get_record('kanban_columns', [
            'kanbanid' => $kanban->id,
            'sortorder' => 0,
        ], '*', MUST_EXIST);
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $kanban->id,
            'columnid' => $column->id,
            'groupid' => $group->id,
            'creatorid' => $teacher->id,
            'title' => 'Complete task',
            'description' => '',
            'assigned_to' => $leader->id,
            'group_leaderid' => $leader->id,
            'duedate' => time() + DAYSECS,
            'priority' => 'medium',
            'sortorder' => 0,
            'time_allocated' => 0,
            'time_spent' => 0,
            'task_url' => '',
            'submission_url' => '',
            'workflow_state' => 'notstarted',
            'submittedby' => 0,
            'submittedtime' => 0,
            'reviewedby' => 0,
            'reviewedtime' => 0,
            'revisioncount' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $kanbanrecord = $DB->get_record('kanban', ['id' => $kanban->id], '*', MUST_EXIST);
        $context = context_module::instance($cm->id);

        $this->setUser($leader);
        $this->assertFalse(kanban_group_work_is_complete($kanban->id, $group->id));
        $this->assertTrue(kanban_can_submit_final_work($kanbanrecord, $cm, $group->id, $context));
        $this->setUser($member);
        $this->assertFalse(kanban_can_submit_final_work($kanbanrecord, $cm, $group->id, $context));

        $DB->set_field('kanban_cards', 'workflow_state', 'completed', ['id' => $cardid]);
        $this->assertTrue(kanban_group_work_is_complete($kanban->id, $group->id));

        $kanbanrecord->finalsubmissionpolicy = 'members';
        $this->assertTrue(kanban_can_submit_final_work($kanbanrecord, $cm, $group->id, $context));

        $this->setUser($teacher);
        $this->assertTrue(kanban_can_submit_final_work($kanbanrecord, $cm, $group->id, $context));
    }
}
