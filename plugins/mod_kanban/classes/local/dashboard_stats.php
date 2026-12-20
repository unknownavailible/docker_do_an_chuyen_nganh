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

namespace mod_kanban\local;

/**
 * Shared dashboard rules. No database reads or implicit clock in the aggregation.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dashboard_stats {
    /** @var string[] Recognised workflow states. */
    public const STATES = ['notstarted', 'inprogress', 'review', 'revision', 'completed'];

    /**
     * Resolve a task state using column metadata for legacy cards.
     */
    public static function state($card, array $columns, int $last): string {
        foreach ([$card->workflow_state ?? '', $columns[$card->columnid] ?? ''] as $state) {
            if (in_array($state, self::STATES, true)) {
                return $state;
            }
        }
        return $last && (int)$card->columnid === $last ? 'completed' : 'notstarted';
    }

    /**
     * Check whether unfinished work is past its deadline.
     */
    public static function overdue(string $state, int $due, int $now): bool {
        // Revision has no independent deadline in the current schema.
        return $due > 0 && $due < $now && in_array($state, ['notstarted', 'inprogress', 'unassigned'], true);
    }

    /**
     * Compare the submission timestamp with the recorded deadline.
     */
    public static function timing(int $submitted, ?int $deadline): string {
        if (!$submitted || $deadline === null) {
            return 'unknown';
        }
        return !$deadline ? 'nodue' : ($submitted <= $deadline ? 'ontime' : 'late');
    }

    /**
     * Accepted child work only. A team without accepted weight has no distribution yet.
     */
    public static function share(array $member, array $team): string {
        if (!$team['weighted'] || !$team['earned']) {
            return '—';
        }
        return round(100 * $member['earned'] / $team['earned'], 1) . '%';
    }

    /**
     * Format progress and handle an empty workload.
     */
    public static function ratio(int $done, int $total): string {
        return $total ? "$done/$total (" . round(100 * $done / $total, 1) . '%)' : '—';
    }

    /**
     * Initialise counters for a board, team or learner.
     */
    public static function blank(): array {
        return ['tasks' => 0, 'done' => 0, 'review' => 0, 'overdue' => 0, 'oldest' => 0,
            'subs' => 0, 'accepted' => 0, 'waiting' => 0, 'sublate' => 0, 'weight' => 0, 'earned' => 0,
            'weighted' => true, 'submitted' => 0, 'revision' => 0, 'active' => 0,
            'manual' => 0, 'score' => 0, 'ontime' => 0, 'known' => 0, 'states' => array_fill_keys(self::STATES, 0)];
    }

    /**
     * Record each distinct task once per scope, regardless of its number of assignees.
     */
    public static function add(array &$stats, $work, string $state, bool $sub, int $now): void {
        $due = (int)($work->duedate ?? 0);
        $late = self::overdue($state, $due, $now);
        if (!$sub) {
            $stats['tasks']++;
            $stats['states'][$state]++;
            $stats['done'] += (int)($state === 'completed');
            $stats['review'] += (int)($state === 'review');
            $stats['overdue'] += (int)$late;
            if ($late) {
                $stats['oldest'] = max($stats['oldest'], $now - $due);
            }
            return;
        }
        $weight = (int)($work->weight ?? 0);
        $stats['weighted'] = $stats['weighted'] && $weight > 0;
        $stats['subs']++;
        $stats['weight'] += $weight;
        $stats['sublate'] += (int)$late;
        $stats['waiting'] += (int)($state === 'submitted');
        $stats['revision'] += (int)($state === 'revision');
        $stats['submitted'] += (int)in_array($state, ['submitted', 'accepted'], true);
        if ($state === 'accepted') {
            $stats['accepted']++;
            $stats['earned'] += $weight;
        }
    }
}
