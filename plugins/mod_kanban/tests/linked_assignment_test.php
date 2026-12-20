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
 * Linked assignment test implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Tests for the read-only Assignment integration.
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class linked_assignment_test extends advanced_testcase {
    /**
     * Verify the dashboard reads current submission and grade data without creating records.
     */
    public function test_progress_reads_submission_and_grade_without_writing(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $student = $generator->create_user(['firstname' => 'Student', 'lastname' => 'Submitted']);
        $studentwithoutsubmission = $generator->create_user(['firstname' => 'Student', 'lastname' => 'Pending']);
        $editingteacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $generator->enrol_user($teacher->id, $course->id, $editingteacherrole->id);
        $generator->enrol_user($student->id, $course->id, $studentrole->id);
        $generator->enrol_user($studentwithoutsubmission->id, $course->id, $studentrole->id);

        $assign = $generator->get_plugin_generator('mod_assign')->create_instance([
            'course' => $course->id,
            'name' => 'Linked assignment',
            'grade' => 100,
        ]);
        $assignmentcm = get_coursemodule_from_instance('assign', $assign->id, $course->id, false, MUST_EXIST);
        $kanban = $generator->create_module('kanban', [
            'course' => $course->id,
            'name' => 'Linked Kanban',
            'assignmentid' => $assign->id,
        ]);
        $kanbancm = get_coursemodule_from_instance('kanban', $kanban->id, $course->id, false, MUST_EXIST);

        $DB->insert_record('assign_submission', (object)[
            'assignment' => $assign->id,
            'userid' => $student->id,
            'timecreated' => time(),
            'timemodified' => time(),
            'status' => 'submitted',
            'groupid' => 0,
            'attemptnumber' => 0,
            'latest' => 1,
        ]);
        $DB->insert_record('assign_grades', (object)[
            'assignment' => $assign->id,
            'userid' => $student->id,
            'timecreated' => time(),
            'timemodified' => time(),
            'grader' => $teacher->id,
            'grade' => 85,
            'attemptnumber' => 0,
        ]);

        $this->setUser($teacher);
        $unpublished = kanban_get_linked_assignment_progress($kanban, $kanbancm);
        $this->assertEmpty(array_filter(array_column($unpublished['rows'], 'hasgrade')));
        grade_update(
            'mod/assign',
            $course->id,
            'mod',
            'assign',
            $assign->id,
            0,
            (object)['userid' => $student->id, 'rawgrade' => 85]
        );
        grade_regrade_final_grades($course->id);
        $beforecount = $DB->count_records('assign_submission', ['assignment' => $assign->id]);
        $beforegradecount = $DB->count_records('assign_grades', ['assignment' => $assign->id]);
        $progress = kanban_get_linked_assignment_progress($kanban, $kanbancm);

        $this->assertSame('ready', $progress['state']);
        $this->assertTrue($progress['showgrades']);
        $this->assertCount(2, $progress['rows']);
        $rowsbyname = [];
        foreach ($progress['rows'] as $row) {
            $rowsbyname[$row['name']] = $row;
        }
        $this->assertSame(get_string('submissionstatus_submitted', 'assign'), $rowsbyname[fullname($student)]['status']);
        $this->assertTrue($rowsbyname[fullname($student)]['hasgrade']);
        $this->assertNotEmpty($rowsbyname[fullname($student)]['grade']);
        $this->assertSame(
            get_string('submissionstatus_', 'assign'),
            $rowsbyname[fullname($studentwithoutsubmission)]['status']
        );
        $this->assertFalse($rowsbyname[fullname($studentwithoutsubmission)]['hasgrade']);

        $item = \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $assign->id, 'itemnumber' => 0]);
        $item->set_hidden(1);
        $hidden = kanban_get_linked_assignment_progress($kanban, $kanbancm);
        $this->assertFalse($hidden['showgrades']);
        $this->assertEmpty(array_filter(array_column($hidden['rows'], 'hasgrade')));
        $this->assertSame($beforecount, $DB->count_records('assign_submission', ['assignment' => $assign->id]));
        $this->assertSame($beforegradecount, $DB->count_records('assign_grades', ['assignment' => $assign->id]));
        $this->assertFalse($DB->record_exists('assign_submission', [
            'assignment' => $assign->id,
            'userid' => $studentwithoutsubmission->id,
        ]));

        $this->setUser($student);
        $restrictedprogress = kanban_get_linked_assignment_progress($kanban, $kanbancm);
        $this->assertSame('nopermission', $restrictedprogress['state']);
        $this->assertSame([], $restrictedprogress['rows']);
    }
}
