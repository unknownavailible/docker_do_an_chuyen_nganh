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
 * Classify tasks from the creation event, never from the creator's current role.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class task_type {
    /** Required task assigned by teaching staff. */
    public const REQUIRED = 'required';
    /** Team-managed task. */
    public const INTERNAL = 'internal';
    /** Task created before explicit types were available. */
    public const LEGACY = 'legacy';

    /**
     * Called only after checking the creator's permissions in the activity.
     *
     * @param bool $teacher
     */
    public static function creation_action(bool $teacher): string {
        return $teacher ? 'created_required' : 'created_internal';
    }

    /**
     * Read only visible card IDs supplied by the caller. Missing or conflicting
     * history must never give a leader new approval rights.
     *
     * @param int[] $cardids
     * @return string[] Type keyed by card ID.
     */
    public static function for_cards(array $cardids): array {
        global $DB;
        if (!$cardids) {
            return [];
        }
        $types = array_fill_keys($cardids, self::LEGACY);
        [$insql, $params] = $DB->get_in_or_equal($cardids);
        $required = self::creation_action(true);
        $internal = self::creation_action(false);
        $rows = $DB->get_records_sql(
            "SELECT cardid, MIN(action) AS taskaction
               FROM {kanban_card_history}
              WHERE cardid $insql AND action IN (?, ?)
           GROUP BY cardid
             HAVING COUNT(DISTINCT action) = 1",
            array_merge($params, [$required, $internal])
        );
        foreach ($rows as $row) {
            if ($row->taskaction === $required) {
                $types[$row->cardid] = self::REQUIRED;
            } else if ($row->taskaction === $internal) {
                $types[$row->cardid] = self::INTERNAL;
            }
        }
        return $types;
    }
}
