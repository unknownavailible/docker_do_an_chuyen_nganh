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

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/../lib.php');

/**
 * Tests for term-based teacher dashboard aggregation.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_dashboard_test extends advanced_testcase {
    /**
     * Verify a course report combines cards across its Kanban boards.
     */
    public function test_course_summary_aggregates_multiple_kanban_boards(): void {
        $boards = [
            11 => ['courseid' => 100],
            12 => ['courseid' => 100],
            13 => ['courseid' => 200],
        ];
        $cards = [
            (object)['kanbanid' => 11, 'columnid' => 1, 'workflow_state' => 'completed', 'duedate' => 900],
            (object)['kanbanid' => 11, 'columnid' => 2, 'workflow_state' => 'inprogress', 'duedate' => 900],
            (object)['kanbanid' => 12, 'columnid' => 3, 'workflow_state' => '', 'duedate' => 0],
            (object)['kanbanid' => 13, 'columnid' => 4, 'workflow_state' => 'notstarted', 'duedate' => 900],
            (object)['kanbanid' => 999, 'columnid' => 5, 'workflow_state' => 'completed', 'duedate' => 0],
        ];

        $report = kanban_aggregate_course_dashboard_stats(
            $boards,
            $cards,
            [3 => 'completed'],
            [11 => 1, 12 => 3, 13 => 6],
            1000
        );

        $this->assertSame([
            'boards' => 2,
            'cards' => 3,
            'completed' => 2,
            'inprogress' => 1,
            'review' => 0,
            'overdue' => 1,
        ], $report['courses'][100]);
        $this->assertSame([
            'boards' => 1,
            'cards' => 1,
            'completed' => 0,
            'inprogress' => 0,
            'review' => 0,
            'overdue' => 1,
        ], $report['courses'][200]);
        $this->assertSame(1, $report['boards'][12]['stats']['completed']);
    }
}
