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
 * Workspace rendering tests.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_kanban;

/**
 * Rendering checks for the board and teacher workspace.
 *
 * @package mod_kanban
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class workspace_test extends \advanced_testcase {
    public function test_review_queue_is_not_a_drop_target(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $html = $OUTPUT->render_from_template('mod_kanban/board', [
            'can_manage' => true,
            'can_manage_columns' => true,
            'columns' => [
                ['id' => 42, 'title' => 'Active'],
                ['reviewqueue' => true, 'title' => 'Review', 'cards' => [
                    ['id' => 12, 'title' => 'Work A', 'worktotal' => 4, 'approved' => 3, 'workpercent' => 75],
                ]],
            ],
        ]);
        $this->assertSame(1, substr_count($html, 'kanban-card-list'));
        $this->assertStringContainsString('data-cardid="12"', $html);
        $this->assertStringContainsString('75%', $html);
        $this->assertStringContainsString('3/4', $html);
    }

    public function test_dashboard_keeps_members_and_export_below_charts(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $html = $OUTPUT->render_from_template('mod_kanban/dashboard', [
            'overview' => true, 'totalcards' => 3, 'csvurl' => '/export.csv', 'hasgrouphealth' => true,
            'distribution' => [['key' => 'completed', 'end' => 100, 'count' => 3]],
            'grouphealth' => [['name' => 'Group A', 'chartpercent' => 100,
                'segments' => [['key' => 'completed', 'count' => 3]]]],
        ]);
        $this->assertMatchesRegularExpression('/kb-charts.*kb-members.*export\.csv.*kb-queues/s', $html);
        $this->assertStringContainsString('var(--completed) 0 100%', $html);
        $this->assertStringContainsString('flex:3;', $html);
    }

    public function test_navigation_respects_dashboard_access(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $data = ['cmid' => 42, 'dashboard_url' => '/dashboard.php?id=42', 'teacher_dashboard_url' => '/teacher_dashboard.php'];
        $html = $OUTPUT->render_from_template('mod_kanban/navigation', $data);
        $this->assertStringNotContainsString('/dashboard.php', $html);
        $this->assertStringNotContainsString('/teacher_dashboard.php', $html);
        $data['can_view_dashboard'] = true;
        $html = $OUTPUT->render_from_template('mod_kanban/navigation', $data);
        $this->assertStringContainsString('/dashboard.php?id=42', $html);
        $this->assertStringContainsString('/teacher_dashboard.php', $html);
    }

    public function test_new_actions_keep_board_filters_and_review_queue(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $html = $OUTPUT->render_from_template('mod_kanban/board', [
            'show_group_members' => true,
            'has_final_submission_access' => true,
            'can_submit_final' => true,
            'final_submission_actions' => [['groupid' => 8, 'label' => 'Submit', 'is_complete' => true]],
            'columns' => [['reviewqueue' => true, 'cards' => [
                ['id' => 7, 'groupid' => 8, 'is_pinned' => true, 'can_pin' => true],
            ]]],
        ]);
        foreach (
            ['btn-toggle-card-pin', 'kanban-card-pinned', 'btn-view-group-members',
                'data-final-submission-groupid="8"', 'data-kanban-filter="soon"', 'kb-review'] as $marker
        ) {
            $this->assertStringContainsString($marker, $html);
        }
        $this->assertStringNotContainsString('kanban-card-list', $html);
        $this->assertStringNotContainsString('[[', $html);
    }
}
