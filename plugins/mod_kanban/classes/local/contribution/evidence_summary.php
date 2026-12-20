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
 * Summarize contribution evidence without deriving a grade or percentage.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evidence_summary {
    /**
     * Build per-member evidence totals. Legacy time logs are retained for privacy/export only and are not shown.
     *
     * @param int[] $assigneeids Members assigned to the parent card.
     * @param array $subtasks Member deliverables (legacy done field is supported for old rows).
     * @param array $timelogs Legacy time records, ignored for contribution summaries.
     * @param array $activities Activity history records.
     * @return array{hasdata: bool, members: array<int, array>}
     */
    public static function summarize_card(array $assigneeids, array $subtasks, array $timelogs, array $activities): array {
        $members = [];
        foreach (array_unique(array_map('intval', $assigneeids)) as $userid) {
            $members[$userid] = [
                'userid' => $userid, 'deliverables' => 0, 'accepted' => 0, 'submitted' => 0,
                'revision' => 0, 'events' => 0,
            ];
        }
        foreach ($subtasks as $work) {
            $work = (object)$work;
            $userid = (int)($work->assigneeid ?? 0);
            if (!isset($members[$userid])) {
                continue;
            }
            $status = $work->status ?? (!empty($work->done) ? 'accepted' : 'inprogress');
            $members[$userid]['deliverables']++;
            if (isset($members[$userid][$status])) {
                $members[$userid][$status]++;
            }
        }
        foreach ($activities as $activity) {
            $activity = (object)$activity;
            $userid = (int)($activity->userid ?? 0);
            if (isset($members[$userid])) {
                $members[$userid]['events']++;
            }
        }
        $hasdata = (bool)($subtasks || $activities);
        return ['hasdata' => $hasdata, 'members' => $members];
    }

    /**
     * Each approved child is credited once to its original owner, never to its reviewer.
     *
     * @param array $work
     */
    public static function weights(array $work): array {
        $earned = [];
        $seen = [];
        foreach ($work as $item) {
            $item = (object)$item;
            $uid = (int)$item->assigneeid;
            if (!$uid || isset($seen[$item->id])) {
                continue;
            }
            $seen[$item->id] = true;
            $earned[$uid] ??= 0;
            if ($item->status === 'accepted') {
                $earned[$uid] += max(1, (int)$item->weight);
            }
        }
        return ['earned' => $earned, 'total' => array_sum($earned)];
    }

    /**
     * Calculate the share of accepted work when a total exists.
     *
     * @param int $weight
     * @param int $total
     */
    public static function share(int $weight, int $total): ?float {
        return $total > 0 ? round(100 * $weight / $total, 2) : null;
    }

    /**
     * Validate a proposed weight or retain the previous value.
     *
     * @param int $value
     * @param int $previous
     */
    public static function weight(int $value, int $previous = 1): int {
        if (!$value) {
            return $previous;
        }
        if (!in_array($value, [1, 2, 3, 5], true) && $value !== $previous) {
            throw new \invalid_parameter_exception('Invalid weight');
        }
        return $value;
    }
}
