<?php
// This file is part of Moodle - https://moodle.org/
// Licensed under the GNU GPL v3 or later.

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
            'totalcards' => 3, 'csvurl' => '/export.csv', 'hasgrouphealth' => true,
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
        $data = ['cmid' => 42, 'dashboard_url' => '/dashboard.php?id=42'];
        $html = $OUTPUT->render_from_template('mod_kanban/navigation', $data);
        $this->assertStringNotContainsString('/dashboard.php', $html);
        $data['can_view_dashboard'] = true;
        $html = $OUTPUT->render_from_template('mod_kanban/navigation', $data);
        $this->assertStringContainsString('/dashboard.php?id=42', $html);
    }
}
