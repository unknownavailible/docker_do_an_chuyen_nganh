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
 * Board dates and explicit group extensions. Zero means no separate limit.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class project_schedule {
    /**
     * Read the schedule stored for the board.
     *
     * @param \stdClass $board
     */
    public static function read($board): array {
        $raw = get_config('mod_kanban', 'schedule_' . $board->id);
        $data = $raw ? json_decode($raw, true, 32, JSON_THROW_ON_ERROR) : [];
        return ['close' => (int)($board->boarddeadline ?? 0)] + $data + [
            'registration' => 0, 'due' => 0, 'late' => false, 'pending' => false,
            'assignment' => false, 'extensions' => [], 'log' => [], 'version' => 0,
        ];
    }

    /**
     * Resolve schedule dates including a group extension.
     *
     * @param array $settings
     * @param int $group
     */
    public static function dates(array $settings, int $group): array {
        $extension = $settings['extensions'][$group] ?? [];
        $close = $settings['close'];
        $due = $settings['due'] ?: $close;
        return [
            'due' => max($due, $extension['due'] ?? 0),
            'close' => $close ? max($close, $extension['close'] ?? 0) : 0,
            'extended' => ($extension['due'] ?? 0) > $due || ($close && ($extension['close'] ?? 0) > $close),
        ];
    }

    /**
     * Return the deadline applicable to this group.
     *
     * @param \stdClass $board
     * @param int $group
     */
    public static function limit($board, int $group): int {
        return self::dates(self::read($board), $group)['due'];
    }

    /**
     * Convert a local date to a timestamp in the supplied time zone.
     *
     * @param string $value
     * @param \DateTimeZone $zone
     */
    public static function parse(string $value, \DateTimeZone $zone): int {
        if ($value === '') {
            return 0;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $zone);
        if (!$date || $date->format('Y-m-d\TH:i') !== $value || $date->getTimestamp() <= 0) {
            throw new \moodle_exception('teamtimeerror', 'mod_kanban');
        }
        return $date->getTimestamp();
    }

    /**
     * Check the proposed schedule against existing tasks.
     *
     * @param array $settings
     * @param array $tasks
     */
    public static function validate(array $settings, array $tasks): void {
        $due = $settings['due'] ?: $settings['close'];
        if (
            min($settings['registration'], $due, $settings['close']) < 0 ||
                ($settings['close'] && $due > $settings['close']) ||
                ($due && $settings['registration'] > $due)
        ) {
            throw new \moodle_exception('scheduleorder', 'mod_kanban');
        }
        foreach ($settings['extensions'] as $group => $ext) {
            $dates = self::dates($settings, $group);
            if (!$due || ($dates['close'] && $dates['due'] > $dates['close'])) {
                throw new \moodle_exception('scheduleorder', 'mod_kanban');
            }
        }
        foreach ($tasks as $task) {
            $limit = self::dates($settings, (int)$task->groupid)['due'];
            if (
                ($limit && max($task->duedate, (int)$task->childdue) > $limit) ||
                    ($task->duedate && $task->childdue > $task->duedate)
            ) {
                throw new \moodle_exception('scheduleconflict', 'mod_kanban', '', format_string($task->title));
            }
        }
    }

    /**
     * Serialize settings with card edits. An extension never changes another team's window.
     *
     * @param \stdClass $cm
     * @param array $input
     * @param int|null $version
     * @param int $group
     * @param string $reason
     */
    public static function save($cm, array $input, ?int $version = null, int $group = 0, string $reason = ''): void {
        global $DB, $USER;
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:managecards', $context);
        $guard = new board_write($cm->instance);
        $board = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        $settings = self::read($board);
        $before = self::dates($settings, $group);
        if ($version !== null && $version !== $settings['version']) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        if ($group) {
            if (!kanban_final_group_access($cm, $group, $context)) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
            $old = self::dates($settings, $group);
            $reason = trim($reason);
            if (
                !$old['due'] || $reason === '' || $input['due'] <= max(time(), $old['due']) ||
                    ($input['close'] && (!$old['close'] || $input['close'] < $old['close']))
            ) {
                throw new \moodle_exception('extensioninvalid', 'mod_kanban');
            }
            $settings['extensions'][$group] = ['due' => $input['due'], 'close' => $input['close'] ?: $old['close']];
            $settings['log'][] = ['group' => $group, 'actor' => (int)$USER->id, 'time' => time(),
                'reason' => $reason, 'before' => $old, 'after' => self::dates($settings, $group)];
        } else {
            $settings = array_replace($settings, array_intersect_key($input, array_flip(
                ['registration', 'due', 'close', 'pending', 'late', 'assignment']
            )));
            if ($settings['assignment'] && empty($board->assignmentid)) {
                throw new \moodle_exception('assignmismatch', 'mod_kanban');
            }
        }
        $tasks = $DB->get_records_sql(
            "SELECT c.id, c.groupid, c.title, c.duedate,
                    (SELECT MAX(s.duedate) FROM {kanban_card_subtasks} s WHERE s.cardid = c.id) AS childdue
               FROM {kanban_cards} c WHERE c.kanbanid = ? AND c.workflow_state <> 'archived'",
            [$board->id]
        );
        if (!has_capability('moodle/site:accessallgroups', $context)) {
            $visible = board_groups::visible($cm, $USER->id);
            foreach ($tasks as $task) {
                if ($task->groupid && !isset($visible[$task->groupid])) {
                    $task->title = get_string('hidden', 'core');
                }
            }
        }
        self::validate($settings, $tasks);
        $changed = $before !== self::dates($settings, $group);
        $settings['version']++;
        $tx = $DB->start_delegated_transaction();
        $DB->update_record('kanban', ['id' => $board->id, 'boarddeadline' => $settings['close'], 'timemodified' => time()]);
        unset($settings['close']);
        if (!set_config('schedule_' . $board->id, json_encode($settings, JSON_THROW_ON_ERROR), 'mod_kanban')) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        $tx->allow_commit();
        if ($changed && get_config('mod_kanban', 'enablenotifications')) {
            notices::board($cm, $board, 'schedule', $group);
        }
    }
}
