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

use mod_kanban\local\activity_report;
use mod_kanban\local\dashboard_stats;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/../lib.php');

/**
 * Regression tests for teacher statistics.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_report_test extends advanced_testcase {
    public function test_submission_boundaries_and_weights(): void {
        $this->assertSame('ontime', dashboard_stats::timing(99, 100));
        $this->assertSame('ontime', dashboard_stats::timing(100, 100));
        $this->assertSame('late', dashboard_stats::timing(101, 100));
        $this->assertSame('unknown', dashboard_stats::timing(0, 100));
        $this->assertSame('unknown', dashboard_stats::timing(99, null));
        $this->assertFalse(dashboard_stats::overdue('revision', 100, 110));
        $this->assertFalse(dashboard_stats::overdue('inprogress', 110, 110));
        $this->assertTrue(dashboard_stats::overdue('inprogress', 100, 110));
        $stats = dashboard_stats::blank();
        foreach ([1, 1, 1, 5, 4] as $weight) {
            dashboard_stats::add($stats, (object)['weight' => $weight], $weight === 1 ? 'accepted' : 'submitted', true, 110);
        }
        $this->assertSame('3/5 (60%)', dashboard_stats::ratio($stats['accepted'], $stats['subs']));
        $this->assertSame('3/12 (25%)', dashboard_stats::ratio($stats['earned'], $stats['weight']));
        $this->assertSame('—', dashboard_stats::ratio(0, 0));
        $team = dashboard_stats::blank();
        $this->assertSame('—', dashboard_stats::share($stats, $team));
        $team['earned'] = 50;
        $shares = array_map(
            static fn($weight) => dashboard_stats::share(['earned' => $weight], $team),
            [15, 12, 10, 8, 5]
        );
        $this->assertSame(['30%', '24%', '20%', '16%', '10%'], $shares);
    }

    public function test_ungrouped_history_and_self_review(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $board = $gen->create_module('kanban', ['course' => $course->id, 'groupmode' => NOGROUPS]);
        $cm = get_coursemodule_from_instance('kanban', $board->id, $course->id, false, MUST_EXIST);
        $this->setUser($teacher);
        $columns = kanban_get_workflow_column_ids($board->id);
        $cid = $DB->insert_record('kanban_cards', [
            'kanbanid' => $board->id, 'columnid' => $columns['review'], 'groupid' => 0,
            'creatorid' => $teacher->id, 'title' => 'Review', 'submittedby' => $teacher->id,
            'workflow_state' => 'review', 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $card = $DB->get_record('kanban_cards', ['id' => $cid]);
        $allowed = \mod_kanban\local\workflow_service::get_allowed_transitions($card, $cm, context_module::instance($cm->id));
        $this->assertNotContains('completed', $allowed);
        $this->assertNotContains('revision', $allowed);
        $report = new activity_report($cm, 0, time(), true);
        $this->assertEmpty($report->events);
        $this->assertSame(1, $report->total['review']);
        foreach (['created', 'review', 'completed', 'inprogress', 'review'] as $day => $state) {
            $DB->insert_record('kanban_card_history', ['cardid' => $cid, 'userid' => $teacher->id,
                'action' => $day ? 'progress' : 'created', 'details' => $state, 'timecreated' => (1 + $day) * DAYSECS]);
        }
        $report = new activity_report($cm, 0, time(), true);
        $this->assertSame([[0, 1], [0, 1], [1, 1], [0, 1], [0, 1]], array_values($report->events));
    }

    public function test_restricted_teacher_cannot_request_another_group(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $a = $gen->create_group(['courseid' => $course->id]);
        $b = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $a->id, 'userid' => $teacher->id]);
        $board = $gen->create_module('kanban', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
        $cm = get_coursemodule_from_instance('kanban', $board->id, $course->id, false, MUST_EXIST);
        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, context_module::instance($cm->id), true);
        $this->setUser($teacher);
        $report = new activity_report($cm, 0, time(), true);
        $this->assertSame([(int)$a->id], array_keys($report->teams));
        $this->expectException(moodle_exception::class);
        new activity_report($cm, $b->id, time(), true);
    }

    public function test_group_scope_and_work_counts(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $a = $gen->create_group(['courseid' => $course->id]);
        $b = $gen->create_group(['courseid' => $course->id]);
        $users = [];
        for ($i = 0; $i < 5; $i++) {
            $users[$i] = $gen->create_user()->id;
            $gen->enrol_user($users[$i], $course->id, 'student');
            if ($i < 4) {
                $gen->create_group_member(['groupid' => $a->id, 'userid' => $users[$i]]);
            }
        }
        $board = $gen->create_module('kanban', ['course' => $course->id, 'groupmode' => SEPARATEGROUPS]);
        $cm = get_coursemodule_from_instance('kanban', $board->id, $course->id, false, MUST_EXIST);
        $this->setUser($teacher);
        $empty = new activity_report($cm, 0, 120, true);
        $this->assertCount(2, $empty->teams);
        $this->assertCount(5, $empty->students);
        $this->assertEmpty($empty->students[$users[4]]['groups']);
        kanban_ensure_default_columns($board->id);
        $columns = kanban_get_workflow_column_ids($board->id);
        foreach (['completed', 'completed', 'review', 'review', 'review'] as $state) {
            $cid = $DB->insert_record('kanban_cards', (object)[
                'kanbanid' => $board->id, 'columnid' => $columns[$state === 'completed' ? 'done' : $state],
                'creatorid' => $teacher->id,
                'groupid' => $a->id, 'title' => 'Demo', 'sortorder' => 0, 'timecreated' => 10, 'timemodified' => 100,
                'workflow_state' => $state, 'duedate' => 100, 'submittedtime' => 100, 'submittedby' => $users[0],
            ]);
            kanban_log_card_change($cid, 'submission_due', '0:100:100');
        }
        foreach (array_slice($users, 0, 3) as $uid) {
            $DB->insert_record('kanban_card_assignees', ['cardid' => $cid, 'userid' => $uid]);
        }
        for ($i = 0; $i < 5; $i++) {
            $DB->insert_record('kanban_card_subtasks', ['cardid' => $cid, 'title' => 'Work', 'assigneeid' => $users[3],
                'status' => $i < 4 ? 'accepted' : 'submitted', 'duedate' => 100, 'timecreated' => 10]);
        }
        $report = new activity_report($cm, $a->id, 120, true);
        $this->assertCount(1, $report->teams);
        $this->assertCount(4, $report->students);
        $this->assertSame(5, $report->total['tasks']);
        $this->assertSame(2, $report->total['done']);
        $this->assertSame(3, $report->total['review']);
        $this->assertSame(0, $report->teams[$a->id]['overdue']);
        $this->assertSame(0, $report->total['sublate']);
        $this->assertSame('ontime', $report->work[0]['timing']);
        $this->assertSame(1, $report->students[$users[0]]['tasks']);
        $this->assertSame(0, $report->students[$users[3]]['tasks']);
        $this->assertSame(4, $report->students[$users[3]]['accepted']);
        $this->assertSame(5, $report->students[$users[3]]['subs']);
        foreach ([20, 35] as $percent) {
            $DB->insert_record('kanban_contrib_adjust_history', [
                'cardid' => $cid, 'userid' => $users[0], 'setby' => $teacher->id,
                'percent' => $percent, 'timecreated' => 120, 'note' => 'Reviewed evidence',
            ]);
        }
        $changes = $report->adjustments($users[0]);
        $this->assertCount(2, $changes);
        $this->assertSame(20.0, (float)$changes[0]['before']);
        $this->assertSame(35.0, (float)$changes[0]['after']);
        $this->assertSame('—', $changes[1]['before']);
        $this->assertEmpty($report->adjustments($users[4]));
        $report->evidence = false;
        $this->assertEmpty($report->adjustments($users[0]));
        $summary = kanban_aggregate_course_dashboard_stats(
            [$board->id => ['courseid' => $course->id]],
            $DB->get_records('kanban_cards', ['kanbanid' => $board->id]),
            [],
            [],
            120
        );
        $this->assertSame(0, $summary['boards'][$board->id]['stats']['overdue']);
        $this->setUser($users[0]);
        $this->expectException(required_capability_exception::class);
        new activity_report($cm, $a->id, 120, true);
    }
}
