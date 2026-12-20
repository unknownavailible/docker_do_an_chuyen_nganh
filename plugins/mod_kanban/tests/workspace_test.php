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
            'totalcards' => 3, 'csvurl' => '/export.csv', 'reporturl' => '/report.php', 'hasgrouphealth' => true,
            'distribution' => [['key' => 'completed', 'end' => 100, 'count' => 3]],
            'grouphealth' => [['name' => 'Group A', 'chartpercent' => 100,
                'segments' => [['key' => 'completed', 'count' => 3]]]],
        ]);
        $this->assertMatchesRegularExpression('/kb-charts.*kb-members.*export\.csv.*kb-queues/s', $html);
        $this->assertStringContainsString('var(--completed) 0 100%', $html);
        $this->assertStringContainsString('flex:3;', $html);
    }

    public function test_setup_guide_keeps_teacher_actions_out_of_student_view(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $student = $OUTPUT->render_from_template('mod_kanban/setup_guide', [
            'setupguide' => ['student' => true, 'advice' => 'Ask your teacher'],
        ]);
        $this->assertStringContainsString('Ask your teacher', $student);
        $this->assertStringContainsString('data-target="#kb-info"', $student);
        $this->assertStringNotContainsString('data-setup-assign', $student);
        $this->assertStringNotContainsString('data-setup-skip', $student);
        $teacher = $OUTPUT->render_from_template('mod_kanban/setup_guide', [
            'first_column_id' => 17, 'currentuserid' => 3,
            'setupguide' => ['expanded' => true, 'scope' => 44, 'steps' => [
                ['key' => 'leader', 'label' => 'Choose leader', 'skip' => true, 'url' => '/team.php?groupid=44'],
                ['key' => 'assign', 'label' => 'Assign', 'assign' => true],
            ]],
        ]);
        $this->assertStringContainsString('data-columnid="17"', $teacher);
        $this->assertStringContainsString('data-setup-group="44"', $teacher);
        $this->assertStringContainsString('/team.php?groupid=44', $teacher);
        $this->assertSame(1, substr_count($teacher, 'data-setup-skip'));
    }

    public function test_navigation_respects_dashboard_access(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $data = ['cmid' => 42, 'taskboardurl' => '/view.php?id=42&group=8',
            'teamurl' => '/team.php?id=42&groupid=8', 'dashboard_url' => '/dashboard.php?id=42',
                'teacher_dashboard_url' => '/teacher_dashboard.php'];
        $html = $OUTPUT->render_from_template('mod_kanban/navigation', $data);
        $this->assertStringContainsString('/my/courses.php', $html);
        $this->assertStringContainsString('/view.php?id=42&amp;group=8', $html);
        $this->assertStringContainsString('/team.php?id=42&amp;groupid=8', $html);
        $this->assertStringNotContainsString('/dashboard.php', $html);
        $this->assertStringNotContainsString('/teacher_dashboard.php', $html);
        $data['can_view_dashboard'] = true;
        $html = $OUTPUT->render_from_template('mod_kanban/navigation', $data);
        $this->assertStringContainsString('/dashboard.php?id=42', $html);
        $this->assertStringContainsString('/teacher_dashboard.php', $html);
    }

    public function test_legacy_column_labels_keep_custom_names(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/kanban/lib.php');
        $column = (object)['title' => 'To Do', 'statekey' => 'notstarted'];
        $this->assertSame(get_string('workflow_notstarted', 'mod_kanban'), kanban_column_label($column));
        $this->assertSame('To Do', $column->title);
        $column->title = 'Sprint 1';
        $this->assertSame('Sprint 1', kanban_column_label($column));
    }

    public function test_column_action_visibility_and_shared_creation_form(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $view = ['columns' => [
            ['id' => 1, 'title' => 'Start', 'allow_add' => true],
            ['id' => 2, 'title' => 'Extra', 'removable' => true],
            ['reviewqueue' => true, 'title' => 'Review'],
        ]];
        $html = $OUTPUT->render_from_template('mod_kanban/board', $view);
        $this->assertStringNotContainsString('kb-column-toggle', $html);
        $view['can_manage_columns'] = true;
        $html = $OUTPUT->render_from_template('mod_kanban/board', $view);
        $this->assertSame(2, substr_count($html, 'kb-column-toggle'));
        $this->assertSame(1, substr_count($html, 'btn-delete-column'));
        $this->assertSame(1, substr_count($html, 'id="modalAddCard"'));
        $this->assertStringContainsString('aria-controls="kb-actions-1"', $html);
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
