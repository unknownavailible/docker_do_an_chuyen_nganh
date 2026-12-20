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
 * Manage Moodle groups created by a single Kanban activity.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class board_groups {
    /**
     * Keep groups owned by another Kanban out of legacy activities without a grouping.
     *
     * @param \stdClass $cm
     * @param int $userid
     */
    public static function visible($cm, int $userid = 0): array {
        $groups = groups_get_all_groups($cm->course, $userid, $cm->groupingid);
        if (!$cm->groupingid) {
            foreach ($groups as $group) {
                if (preg_match('/^kanban-cm-\d+-\d+$/', (string)$group->idnumber)) {
                    unset($groups[$group->id]);
                }
            }
        }
        return $groups;
    }

    /**
     * Only groups created for this activity can be modified by a delegated leader.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function managed($cm, int $groupid): bool {
        global $DB;
        if (!$groupid || !$cm->groupingid) {
            return false;
        }
        $key = 'kanban-cm-' . $cm->id;
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {groups} g
               JOIN {groupings_groups} link ON link.groupid = g.id
               JOIN {groupings} gr ON gr.id = link.groupingid
              WHERE g.id = ? AND g.courseid = ? AND gr.id = ? AND gr.courseid = ?
                AND gr.idnumber = ? AND g.idnumber = ?",
            [$groupid, $cm->course, $cm->groupingid, $cm->course, $key, $key . '-' . $groupid]
        );
    }

    /**
     * Rename a visible course group using Moodle's validation, events and caches.
     *
     * @param \stdClass $cm
     * @param int $groupid
     * @param string $name
     */
    public static function rename($cm, int $groupid, string $name): void {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/group/lib.php');
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:managecards', $context);
        require_capability('moodle/course:managegroups', \context_course::instance($cm->course));
        $viewer = has_capability('moodle/site:accessallgroups', $context) ? 0 : $USER->id;
        if (!groups_get_activity_groupmode($cm) || !isset(self::visible($cm, $viewer)[$groupid])) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        $name = trim(clean_param($name, PARAM_TEXT));
        $duplicate = groups_get_group_by_name($cm->course, $name);
        if ($name === '' || \core_text::strlen($name) > 100 || ($duplicate && (int)$duplicate !== $groupid)) {
            throw new \moodle_exception('teamnameinvalid', 'mod_kanban');
        }
        groups_update_group((object)['id' => $groupid, 'courseid' => $cm->course, 'name' => $name]);
    }

    /**
     * Set up a dedicated grouping, retaining existing Moodle groups without editing them.
     *
     * @param \stdClass $cm
     * @param string $name
     * @param int $existing
     */
    public static function create($cm, string $name, int $existing = 0): int {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:managecards', $context);
        require_capability('moodle/course:managegroups', \context_course::instance($cm->course));
        require_capability('moodle/course:manageactivities', $context);
        $course = get_course($cm->course);
        if ($course->groupmodeforce && (int)$course->groupmode !== SEPARATEGROUPS) {
            throw new \moodle_exception('teamforcedmode', 'mod_kanban');
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock("team:$cm->instance", 10);
        if (!$lock) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        try {
            $cm = get_coursemodule_from_id('kanban', $cm->id, $course->id, false, MUST_EXIST);
            $guard = new board_write($cm->instance);
            if (
                !$cm->groupingid && groups_get_activity_groupmode($cm) &&
                    !has_capability('moodle/site:accessallgroups', $context)
            ) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
            $name = trim(clean_param($name, PARAM_TEXT));
            if ($existing) {
                require_capability('moodle/site:accessallgroups', $context);
                if (!isset(self::available($cm)[$existing])) {
                    throw new \moodle_exception('teamdenied', 'mod_kanban');
                }
            } else if ($name === '' || \core_text::strlen($name) > 100 || groups_get_group_by_name($course->id, $name)) {
                throw new \moodle_exception('teamnameinvalid', 'mod_kanban');
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $key = 'kanban-cm-' . $cm->id;
                $grouping = (int)$cm->groupingid;
                $first = !groups_get_activity_groupmode($cm);
                if (!$grouping || !$DB->record_exists('groupings', ['id' => $grouping, 'idnumber' => $key])) {
                    $grouping = groups_create_grouping((object)[
                        'courseid' => $course->id, 'name' => 'Kanban ' . $cm->id, 'idnumber' => $key,
                    ]);
                    if (!$first) {
                        foreach (self::visible($cm) as $group) {
                            // Preserve explicit groupings and teams with data, never import a whole class by default.
                            if ((int)$group->id !== $existing && ($cm->groupingid || self::in_use($cm, $group->id))) {
                                if (groups_assign_grouping($grouping, $group->id) === false) {
                                    throw new \moodle_exception('teamdenied', 'mod_kanban');
                                }
                            }
                        }
                    }
                    $DB->set_field('course_modules', 'groupingid', $grouping, ['id' => $cm->id]);
                }
                if ($existing) {
                    $id = $existing;
                    if ($first && self::in_use($cm, 0)) {
                        throw new \moodle_exception('g1legacy', 'mod_kanban');
                    }
                    $members = groups_get_members($id, 'u.id');
                    if (array_diff_key($members, self::candidates((object)['groupingid' => $grouping], $id, $members))) {
                        throw new \moodle_exception('g1overlap', 'mod_kanban');
                    }
                } else {
                    $id = groups_create_group((object)['courseid' => $course->id, 'name' => $name]);
                    if (
                        !$id || groups_update_group((object)['id' => $id, 'courseid' => $course->id, 'name' => $name,
                            'idnumber' => $key . '-' . $id]) === false
                    ) {
                        throw new \moodle_exception('teamdenied', 'mod_kanban');
                    }
                }
                if (
                    groups_assign_grouping($grouping, $id) === false || !$DB->record_exists(
                        'groupings_groups',
                        ['groupingid' => $grouping, 'groupid' => $id]
                    )
                ) {
                    throw new \moodle_exception('teamdenied', 'mod_kanban');
                }
                if ($first && !$existing) {
                    self::migrate_team($cm, $id, $context);
                }
                set_coursemodule_groupmode($cm->id, SEPARATEGROUPS);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }
            rebuild_course_cache($course->id, true);
            return $id;
        } finally {
            $lock->release();
        }
    }

    /**
     * Offer course-owned groups only, never another activity's managed team.
     *
     * @param \stdClass $cm
     */
    public static function available($cm): array {
        global $DB;
        $groups = groups_get_all_groups($cm->course);
        if (
            $cm->groupingid && $DB->record_exists('groupings', [
                'id' => $cm->groupingid, 'idnumber' => 'kanban-cm-' . $cm->id])
        ) {
            $groups = array_diff_key($groups, self::visible($cm));
        }
        return array_filter($groups, static fn($g) => !preg_match('/^kanban-cm-\d+-\d+$/', (string)$g->idnumber));
    }

    /**
     * Check whether this group already has board data.
     *
     * @param \stdClass $cm
     * @param int $group
     */
    private static function in_use($cm, int $group): bool {
        global $DB;
        $where = ['kanbanid' => $cm->instance, 'groupid' => $group];
        foreach (['kanban_cards', 'kanban_members', 'kanban_team_limits'] as $table) {
            if ($DB->record_exists($table, $where)) {
                return true;
            }
        }
        $profile = team_profile::read($cm->instance, $group);
        $settings = project_schedule::read((object)['id' => $cm->instance]);
        return $profile['version'] || isset($settings['extensions'][$group]) ||
            $DB->record_exists('files', ['component' => 'mod_kanban', 'filearea' => 'final_submissions',
                'contextid' => \context_module::instance($cm->id)->id, 'itemid' => $group]);
    }

    /**
     * Move the former single team's records without changing card or attachment IDs.
     *
     * @param \stdClass $cm
     * @param int $id
     * @param \context $context
     */
    private static function migrate_team($cm, int $id, $context): void {
        global $DB;
        $scope = ['kanbanid' => $cm->instance, 'groupid' => 0];
        foreach ($DB->get_records('kanban_members', $scope) as $row) {
            if (in_array($row->student_role, ['leader', 'member'], true) && !groups_add_member($id, $row->userid)) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
        }
        foreach (['kanban_cards', 'kanban_members', 'kanban_team_limits'] as $table) {
            $DB->set_field($table, 'groupid', $id, $scope);
        }
        $profile = team_profile::read($cm->instance, 0);
        if ($profile['version']) {
            team_profile::store($cm->instance, $id, $profile);
        }
        $fs = get_file_storage();
        foreach ($fs->get_area_files($context->id, 'mod_kanban', 'final_submissions', 0, 'id', false) as $file) {
            $fs->create_file_from_storedfile(['itemid' => $id], $file);
            $file->delete();
        }
    }

    /**
     * Exclude learners already assigned elsewhere in the same activity grouping.
     *
     * @param \stdClass $cm
     * @param int $groupid
     * @param array $users
     */
    public static function candidates($cm, int $groupid, array $users): array {
        global $DB;
        $taken = $DB->get_fieldset_sql(
            "SELECT DISTINCT gm.userid
               FROM {groups_members} gm
               JOIN {groupings_groups} gg ON gg.groupid = gm.groupid
              WHERE gg.groupingid = ? AND gm.groupid <> ?",
            [$cm->groupingid, $groupid]
        );
        return array_diff_key($users, array_flip($taken));
    }

    /**
     * Update Moodle membership through its API in the same transaction as board roles.
     *
     * @param \stdClass $cm
     * @param int $groupid
     * @param array $roles
     * @param array $roster
     */
    public static function sync($cm, int $groupid, array $roles, array $roster): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        if (!self::managed($cm, $groupid)) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        $current = $DB->get_records_menu('groups_members', ['groupid' => $groupid], '', 'userid,id');
        foreach (array_diff_key($roles, $current) as $userid => $role) {
            if (!groups_add_member($groupid, $userid)) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
        }
        foreach (array_diff_key(array_intersect_key($current, $roster), $roles) as $userid => $membership) {
            if (!groups_remove_member_allowed($groupid, $userid) || !groups_remove_member($groupid, $userid)) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
        }
    }
}
