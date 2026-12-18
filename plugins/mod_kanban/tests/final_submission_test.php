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

    /**
     * Group names and file links must stay scoped to the activity and the caller.
     */
    public function test_group_file_overview(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $student = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $generator->enrol_user($student->id, $course->id, 'student');
        $board = $generator->create_module('kanban', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
        $cm = get_coursemodule_from_instance('kanban', $board->id, $course->id, false, MUST_EXIST);
        $context = context_module::instance($cm->id);
        foreach (['Alpha', 'Beta', 'Gamma'] as $name) {
            $group = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
            $ids[$name] = (int)$group->id;
            if ($name !== 'Gamma') {
                get_file_storage()->create_file_from_string([
                    'contextid' => $context->id, 'component' => 'mod_kanban', 'filearea' => 'final_submissions',
                    'itemid' => $group->id, 'filepath' => '/', 'filename' => 'report.pdf',
                ], $name);
            }
        }
        groups_add_member($ids['Alpha'], $student->id);
        $this->setUser($teacher);
        $rows = array_column(kanban_final_file_rows($cm, 0), null, 'groupname');
        $this->assertCount(3, $rows);
        $this->assertTrue($rows['Alpha']['submitted']);
        $this->assertFalse($rows['Gamma']['submitted']);
        $this->assertStringContainsString('/' . $ids['Beta'] . '/report.pdf', $rows['Beta']['files'][0]['url']);
        $this->assertNotSame($rows['Alpha']['files'], $rows['Beta']['files']);
        $this->assertCount(1, kanban_final_file_rows($cm, $ids['Alpha']));
        $this->setUser($student);
        $this->assertSame([], kanban_final_file_rows($cm, 0));
        $this->assertSame([], kanban_final_file_rows($cm, $ids['Beta']));
        $this->assertCount(1, kanban_final_file_rows($cm, $ids['Alpha']));
    }

    /**
     * Existing files must not bypass the activity grouping or group mode.
     */
    public function test_grouping_limits_final_file_access(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        groups_add_member($group->id, $student->id);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        $board = $generator->create_module('kanban', [
            'course' => $course->id, 'groupmode' => SEPARATEGROUPS, 'groupingid' => $grouping->id,
        ]);
        $board->finalsubmissionpolicy = 'members';
        $cm = get_coursemodule_from_instance('kanban', $board->id, $course->id, false, MUST_EXIST);
        $context = context_module::instance($cm->id);
        $this->setUser($student);
        foreach ([0, $group->id] as $id) {
            get_file_storage()->create_file_from_string([
                'contextid' => $context->id, 'component' => 'mod_kanban', 'filearea' => 'final_submissions',
                'itemid' => $id, 'filepath' => '/', 'filename' => 'work.zip',
            ], 'Existing submission');
            $this->assertFalse(kanban_can_submit_final_work($board, $cm, $id, $context));
            $this->assertSame([], kanban_final_file_rows($cm, $id));
            $this->assertFalse(kanban_get_accessible_card_attachment(
                $course,
                $cm,
                $context,
                'final_submissions',
                [$id, 'work.zip']
            ));
        }
        groups_assign_grouping($grouping->id, $group->id);
        $this->assertTrue(kanban_can_submit_final_work($board, $cm, $group->id, $context));
        $this->assertCount(1, kanban_final_file_rows($cm, $group->id));
        $this->assertNotFalse(kanban_get_accessible_card_attachment(
            $course,
            $cm,
            $context,
            'final_submissions',
            [$group->id, 'work.zip']
        ));
    }

    /**
     * Repeated filenames preserve both submissions and release the group lock.
     */
    public function test_duplicate_final_filenames(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $board = $this->getDataGenerator()->create_module('kanban', ['course' => $course->id]);
        $context = context_module::instance($board->cmid);
        $path = make_request_directory() . '/report.zip';
        $files = [['name' => 'report.zip', 'tmpname' => $path]];
        foreach (['first', 'second'] as $content) {
            file_put_contents($path, $content);
            $this->assertSame(1, kanban_store_final_files($context, 0, $files));
        }
        foreach (['report.zip' => 'first', 'report (1).zip' => 'second'] as $name => $content) {
            $file = get_file_storage()->get_file($context->id, 'mod_kanban', 'final_submissions', 0, '/', $name);
            $this->assertSame($content, $file->get_content());
        }
    }
}
