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
 * Append-only baselines and changes. Events contain counts, never card or student details.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class burndown {
    /**
     * A null state means that the task is outside the board (creation or deletion).
     */
    public static function change($card, ?string $before, ?string $after): void {
        global $DB;
        $total = (int)($after !== null) - (int)($before !== null);
        $remaining = $total + (int)($before === 'completed') - (int)($after === 'completed');
        if (!$total && !$remaining) {
            return;
        }
        $DB->insert_record('kanban_burndown', [
            'kanbanid' => $card->kanbanid, 'groupid' => (int)$card->groupid, 'timecreated' => time(),
            'total' => $total, 'remaining' => $remaining,
        ]);
    }

    /**
     * Save the actual baseline separately from the teacher's intended scope.
     */
    public static function start($cm, activity_report $report, string $end, int $planned, int $previous): void {
        global $DB;
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:managecards', $context);
        require_capability('mod/kanban:viewdashboard', $context);
        if (
            (!$report->group && $report->grouped && !has_capability('moodle/site:accessallgroups', $context))
                || !kanban_user_has_group_access($cm, $report->group, $context)
        ) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $end, \core_date::get_user_timezone_object());
        $deadline = $date ? $date->setTime(23, 59, 59)->getTimestamp() : 0;
        if (
            !$date || $date->format('Y-m-d') !== $end || $deadline <= time() || $end > '2038-01-18' ||
                $planned < 1 || $planned > 1000000
        ) {
            throw new \moodle_exception('burn_invalid', 'mod_kanban');
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock(
            'plan:' . $cm->instance . ':' . $report->group,
            10
        );
        if (!$lock) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        try {
            $latest = self::latest($cm->instance, $report->group);
            if ((int)($latest->id ?? 0) !== $previous) {
                throw new \moodle_exception('error_conflict', 'mod_kanban');
            }
            $DB->insert_record('kanban_burndown', [
                'kanbanid' => $cm->instance, 'groupid' => $report->group, 'timecreated' => time(),
                'deadline' => $deadline, 'planned' => $planned, 'total' => $report->total['tasks'],
                'remaining' => $report->total['tasks'] - $report->total['done'],
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Find the most recent plan for a board or group.
     */
    private static function latest(int $boardid, int $group) {
        global $DB;
        $rows = $DB->get_records_select(
            'kanban_burndown',
            'kanbanid = ? AND groupid = ? AND deadline > 0',
            [$boardid, $group],
            'id DESC',
            '*',
            0,
            1
        );
        return reset($rows);
    }

    /**
     * Compare with an even burn rate. No actual points are projected into the future.
     */
    public static function series($plan, iterable $events, int $now): array {
        $start = (int)$plan->timecreated;
        $end = (int)$plan->deadline;
        $now = max($start, $now);
        $span = max(1, max($now, $end) - $start);
        $total = (int)$plan->total;
        $left = (int)$plan->remaining;
        $peak = max(1, $left, (int)$plan->planned);
        // Retain at most one closing value per horizontal pixel on long-running boards.
        $points = [[$start, $total, $left]];
        $buckets = [];
        $counts = ['added' => 0, 'removed' => 0, 'accepted' => 0, 'reopened' => 0];
        foreach ($events as $event) {
            $delta = (int)$event->total;
            $total += $delta;
            $left += (int)$event->remaining;
            if ($left < 0 || $left > $total) {
                return [];
            }
            $key = $delta ? ($delta > 0 ? 'added' : 'removed') : ($event->remaining > 0 ? 'reopened' : 'accepted');
            $counts[$key]++;
            $peak = max($peak, $left);
            $stamp = min($now, max($start, (int)$event->timecreated));
            if (count($points) <= 600) {
                $points[] = [$stamp, $total, $left];
            }
            $buckets[(int)(600 * ($stamp - $start) / $span)] = [$stamp, $total, $left];
        }
        $condensed = array_sum($counts) > 600;
        if ($condensed) {
            $points = array_merge([[$start, (int)$plan->total, (int)$plan->remaining]], array_values($buckets));
        }
        $points[] = [$now, $total, $left];
        $x = static fn($stamp) => round(600 * ($stamp - $start) / $span, 2);
        $y = static fn($value) => round(160 * (1 - $value / $peak), 2);
        $ideal = static fn($stamp) => round($plan->planned * max(0, $end - $stamp) / max(1, $end - $start), 1);
        $line = '0,' . $y($plan->remaining);
        $last = $plan->remaining;
        $rows = [];
        foreach ($points as [$stamp, $size, $value]) {
            $line .= ' ' . $x($stamp) . ',' . $y($last) . ' ' . $x($stamp) . ',' . $y($value);
            $last = $value;
            $rows[] = ['stamp' => $stamp, 'size' => $size, 'actual' => $value, 'ideal' => $ideal($stamp)];
        }
        return $counts + [
            'rows' => $rows, 'condensed' => $condensed,
            'line' => $line, 'target' => '0,' . $y($plan->planned) . ' ' . $x($end) . ',160 600,160',
            'todayx' => $x($now), 'todayy' => $y($left), 'peak' => $peak, 'left' => $left,
            'ideal' => $ideal($now), 'total' => $total, 'planned' => $plan->planned,
        ];
    }

    /**
     * Only use the scope authorised by the dashboard. A mismatch requires a fresh baseline.
     */
    public static function view($cm, $board, activity_report $report, int $now): array {
        global $DB;
        $plan = self::latest($cm->instance, $report->group);
        $due = (int)($board->boarddeadline ?? 0);
        $source = 'boarddeadline';
        if ($due <= $now) {
            $source = 'burn_latest';
            foreach ($report->work as $item) {
                if (!$item['sid'] && $item['state'] !== 'completed') {
                    $due = max($due, $item['due']);
                }
            }
        }
        $timezone = \core_date::get_user_timezone_object();
        $day = static fn($stamp) => (new \DateTimeImmutable('@' . $stamp))->setTimezone($timezone)->format('Y-m-d');
        $suggest = $due > $now && $day($due) <= '2038-01-18';
        $data = [
            'planid' => $plan->id ?? 0,
            'canplan' => has_capability('mod/kanban:managecards', \context_module::instance($cm->id)),
            'initial' => $report->total['tasks'] - $report->total['done'],
            'defaultend' => $suggest ? $day($due) : '',
            'source' => $suggest ? get_string($source, 'mod_kanban') : '',
            'today' => $day($now),
            'scope' => $report->group ? $report->groups[$report->group]->name :
                get_string($report->grouped ? 'kb_allgroups' : 'kb_board', 'mod_kanban'),
        ];
        if (!$plan) {
            return $data;
        }
        $ids = $report->group ? [$report->group] : array_merge([0], array_keys($report->groups));
        [$in, $params] = $DB->get_in_or_equal($ids);
        $events = $DB->get_recordset_select(
            'kanban_burndown',
            "kanbanid = ? AND id > ? AND deadline = 0 AND groupid $in",
            array_merge([$cm->instance, $plan->id], $params),
            'id ASC'
        );
        try {
            $chart = self::series($plan, $events, $now);
        } finally {
            $events->close();
        }
        if (!$chart || $chart['left'] !== $data['initial'] || $chart['total'] !== $report->total['tasks']) {
            return $data + ['mismatch' => true];
        }
        foreach ($chart['rows'] as &$row) {
            $row['date'] = userdate($row['stamp'], '%d/%m/%Y %H:%M:%S');
        }
        unset($row);
        return $data + ['chart' => $chart + [
            'start' => userdate($plan->timecreated, '%d/%m/%Y %H:%M'),
            'end' => userdate($plan->deadline, '%d/%m/%Y %H:%M'),
        ]];
    }
}
