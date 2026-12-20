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

namespace mod_kanban\local\contribution;

/**
 * Tests for contribution evidence summaries.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class evidence_summary_test extends \basic_testcase {
    /**
     * Legacy weights and time logs do not produce a contribution percentage or display value.
     */
    public function test_summarizes_deliverables_without_minutes_or_percentages(): void {
        $summary = evidence_summary::summarize_card(
            [10, 20],
            [
                ['assigneeid' => 10, 'weight' => 5, 'status' => 'accepted'],
                ['assigneeid' => 20, 'weight' => 1, 'status' => 'revision'],
            ],
            [['userid' => 10, 'minutes' => 120], ['userid' => 20, 'minutes' => 900]],
            [['userid' => 10, 'action' => 'memberwork_submitted'], ['userid' => 20, 'action' => 'comment']]
        );
        $this->assertTrue($summary['hasdata']);
        $this->assertSame(1, $summary['members'][10]['accepted']);
        $this->assertSame(1, $summary['members'][20]['revision']);
        $this->assertArrayNotHasKey('minutes', $summary['members'][10]);
        $this->assertArrayNotHasKey('minutes', $summary['members'][20]);
        $this->assertArrayNotHasKey('percent', $summary['members'][10]);
    }

    /**
     * Legacy completed checkbox records remain readable as accepted evidence.
     */
    public function test_reads_legacy_done_flag_without_using_weight(): void {
        $summary = evidence_summary::summarize_card([7], [['assigneeid' => 7, 'done' => 1, 'weight' => 99]], [], []);
        $this->assertSame(1, $summary['members'][7]['accepted']);
        $this->assertArrayNotHasKey('percent', $summary['members'][7]);
    }

    public function test_approved_weights_and_reopened_work(): void {
        $rows = [];
        foreach ([[5, 5], [5, 2], [5], [3]] as $index => $weights) {
            foreach ($weights as $value) {
                $rows[] = ['id' => count($rows) + 1, 'assigneeid' => $index + 1, 'weight' => $value, 'status' => 'accepted'];
            }
        }
        $result = evidence_summary::weights(array_merge($rows, [$rows[0]]));
        $this->assertSame([40.0, 28.0, 20.0, 12.0], array_values(array_map(
            static fn($value) => evidence_summary::share($value, $result['total']),
            $result['earned']
        )));
        $rows[0]['status'] = 'revision';
        $this->assertSame(20, evidence_summary::weights($rows)['total']);
        $this->assertNull(evidence_summary::share(0, 0));
    }
}
