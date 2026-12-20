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
 * Manage permissions and membership within a Kanban activity and Moodle group.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class board_team {
    /**
     * Check whether the deadline blocks changes by the current user.
     *
     * @param \stdClass $board
     * @param \context $context
     * @param int $groupid
     * @param bool $registration
     */
    public static function locked($board, $context, int $groupid = 0, bool $registration = false): bool {
        if (has_capability('mod/kanban:managecards', $context)) {
            return false;
        }
        $settings = project_schedule::read($board);
        $close = project_schedule::dates($settings, $groupid)['close'];
        return ($registration && get_config('mod_kanban', 'teams_' . $board->id) &&
                team_profile::read($board->id, $groupid)['sealed']) ||
            ($close && time() >= $close) ||
            ($registration && $settings['registration'] && time() >= $settings['registration']);
    }

    /**
     * Reject changes outside the applicable activity window.
     *
     * @param \stdClass $board
     * @param \context $context
     * @param int $groupid
     * @param bool $registration
     */
    public static function require_open($board, $context, int $groupid = 0, bool $registration = false): void {
        if (self::locked($board, $context, $groupid, $registration)) {
            throw new \moodle_exception('boardclosed', 'mod_kanban');
        }
    }

    /**
     * Update the default deadline for this activity.
     *
     * @param \stdClass $cm
     * @param int $timestamp
     */
    public static function set_deadline($cm, int $timestamp): void {
        project_schedule::save($cm, ['close' => $timestamp]);
    }

    /**
     * Check whether the current user leads this group on this board.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function is_leader($cm, int $groupid): bool {
        global $DB, $USER;
        $context = \context_module::instance($cm->id);
        return $DB->record_exists('kanban_members', ['kanbanid' => $cm->instance,
            'groupid' => $groupid, 'userid' => $USER->id, 'student_role' => 'leader']) &&
            is_enrolled($context, $USER, 'mod/kanban:updateprogress', true) &&
            (!$groupid || groups_is_member($groupid, $USER->id));
    }

    /**
     * Moodle membership is authoritative for groups created on the board.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function roles($cm, int $groupid): array {
        global $DB;
        $roles = $DB->get_records_menu('kanban_members', [
            'kanbanid' => $cm->instance, 'groupid' => $groupid,
        ], '', 'userid,student_role');
        if (!board_groups::managed($cm, $groupid)) {
            return $roles;
        }
        $members = $DB->get_fieldset_select('groups_members', 'userid', 'groupid = ?', [$groupid]);
        $current = array_fill_keys($members, 'member');
        return array_replace($current, array_intersect_key(array_intersect($roles, ['leader']), $current));
    }

    /**
     * Only active learners added to this board team may receive work from its leader.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function assignment_roster($cm, int $groupid): array {
        global $DB;
        if (!self::is_leader($cm, $groupid)) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        $roster = self::roster($cm, $groupid);
        $roles = self::roles($cm, $groupid);
        return array_intersect_key($roster, array_intersect($roles, ['leader', 'member']));
    }

    /**
     * Resolve a single activity group and its appointed leader, never a client-supplied role.
     *
     * @param \stdClass $cm
     * @param int $groupid
     * @param array $assignees
     * @param bool $editing
     */
    public static function assignment($cm, int $groupid, array $assignees, bool $editing = false): array {
        global $DB, $USER;
        if (groups_get_activity_groupmode($cm)) {
            $context = \context_module::instance($cm->id);
            $userid = has_capability('moodle/site:accessallgroups', $context) ? 0 : $USER->id;
            $groups = board_groups::visible($cm, $userid);
            if ($groupid || $editing) {
                $groups = array_intersect_key($groups, [$groupid => true]);
            }
            if ($groups && $assignees) {
                [$insql, $params] = $DB->get_in_or_equal($assignees);
                $params[] = count($assignees);
                $common = $DB->get_fieldset_sql(
                    "SELECT groupid FROM {groups_members} WHERE userid $insql
                   GROUP BY groupid HAVING COUNT(DISTINCT userid) = ?",
                    $params
                );
                $groups = array_intersect_key($groups, array_flip($common));
            }
            if (count($groups) !== 1) {
                throw new \moodle_exception('assignmentgrouprequired', 'mod_kanban');
            }
            $groupid = (int)array_key_first($groups);
        }
        $leader = (int)$DB->get_field('kanban_members', 'userid', [
            'kanbanid' => $cm->instance, 'groupid' => $groupid, 'student_role' => 'leader',
        ]);
        if ($leader && $groupid && !groups_is_member($groupid, $leader)) {
            $leader = 0;
        }
        return [$groupid, $leader];
    }

    /**
     * Collect picker roles for the selected group or all groups visible in this activity.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function picker_roles($cm, int $groupid): array {
        global $DB, $USER;
        if (!groups_get_activity_groupmode($cm)) {
            return $DB->get_records_menu('kanban_members', [
                'kanbanid' => $cm->instance, 'groupid' => $groupid,
            ], '', 'userid,student_role');
        }
        $context = \context_module::instance($cm->id);
        $userid = has_capability('moodle/site:accessallgroups', $context) ? 0 : $USER->id;
        $groups = board_groups::visible($cm, $userid);
        if (!$groups || ($groupid && !isset($groups[$groupid]))) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($groupid ? [$groupid] : array_keys($groups));
        $params[] = $cm->instance;
        $rows = $DB->get_records_sql(
            "SELECT km.id, km.userid, km.student_role
               FROM {kanban_members} km
               JOIN {groups_members} gm ON gm.groupid = km.groupid AND gm.userid = km.userid
              WHERE km.groupid $insql AND km.kanbanid = ? AND km.student_role IN ('leader', 'member')",
            $params
        );
        $roles = [];
        foreach ($rows as $row) {
            if (($roles[$row->userid] ?? '') !== 'leader') {
                $roles[$row->userid] = $row->student_role;
            }
        }
        return $roles;
    }

    /**
     * Resolve a direct team link only when exactly one group is available.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function resolve_group($cm, int $groupid): int {
        global $USER;
        $context = \context_module::instance($cm->id);
        if ($groupid || !groups_get_activity_groupmode($cm)) {
            return $groupid;
        }
        $allgroups = has_capability('mod/kanban:managecards', $context) &&
            has_capability('moodle/site:accessallgroups', $context);
        $groups = board_groups::visible($cm, $allgroups ? 0 : $USER->id);
        return count($groups) === 1 ? (int)array_key_first($groups) : 0;
    }

    /**
     * Both navigation surfaces use the same label, group scope and URL.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function navigation($cm, int $groupid): array {
        $teacher = has_capability('mod/kanban:managecards', \context_module::instance($cm->id));
        $leader = !$teacher && self::is_leader($cm, $groupid);
        return [
            'taskboardurl' => (new \moodle_url(
                '/mod/kanban/view.php',
                ['id' => $cm->id, 'group' => $groupid]
            ))->out(false),
            'dashboard_url' => (new \moodle_url(
                '/mod/kanban/dashboard.php',
                ['id' => $cm->id, 'group' => $groupid]
            ))->out(false),
            'teamtitle' => get_string($teacher ? 'boardteam' : ($leader ? 'managemine' : 'myteam'), 'mod_kanban'),
            'teamurl' => (new \moodle_url('/mod/kanban/team.php', ['id' => $cm->id, 'groupid' => $groupid]))->out(false),
            'teamleader' => $leader,
        ];
    }

    /**
     * Never expose the selection directory to an ordinary student.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function members($cm, int $groupid): array {
        global $DB, $USER;
        $roles = self::roles($cm, $groupid);
        $context = \context_module::instance($cm->id);
        if (has_capability('mod/kanban:managecards', $context)) {
            self::validate_group($cm, $groupid, $context);
        } else if (
            !in_array($roles[$USER->id] ?? '', ['leader', 'member'], true) ||
            ($groupid && !groups_is_member($groupid, $USER->id))
        ) {
            return [];
        }
        $people = [];
        foreach (
            get_enrolled_users(
                $context,
                'mod/kanban:updateprogress',
                $groupid,
                'u.*',
                'u.lastname,u.firstname',
                0,
                0,
                true
            ) as $person
        ) {
            $role = $roles[$person->id] ?? '';
            if (in_array($role, ['leader', 'member'], true)) {
                $people[] = ['name' => fullname($person), 'leader' => $role === 'leader'];
            }
        }
        return $people;
    }

    /**
     * Enforce the same course and grouping boundaries for team reads and writes.
     *
     * @param \stdClass $cm
     * @param int $groupid
     * @param \context $context
     */
    private static function validate_group($cm, int $groupid, $context): void {
        if ($groupid && !groups_get_activity_groupmode($cm)) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        if ($groupid) {
            $groups = board_groups::visible($cm, 0);
            if (!isset($groups[$groupid]) || !kanban_user_has_group_access($cm, $groupid, $context)) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
        } else if (groups_get_activity_groupmode($cm) && board_groups::visible($cm, 0)) {
            throw new \moodle_exception('teamchoosegroup', 'mod_kanban');
        }
    }

    /**
     * Load the group roster and board roles.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function roster($cm, int $groupid): array {
        $context = \context_module::instance($cm->id);
        $teacher = has_capability('mod/kanban:managecards', $context);
        if (!$teacher && !self::is_leader($cm, $groupid)) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        self::validate_group($cm, $groupid, $context);
        $fields = 'u.id,u.firstname,u.lastname,u.firstnamephonetic,u.lastnamephonetic,u.middlename,u.alternatename';
        $managed = board_groups::managed($cm, $groupid);
        $scope = $managed ? 0 : $groupid;
        $users = get_enrolled_users($context, 'mod/kanban:updateprogress', $scope, $fields, 'u.lastname,u.firstname', 0, 0, true);
        if ($managed) {
            $users = board_groups::candidates($cm, $groupid, $users);
        }
        $staff = get_enrolled_users($context, 'mod/kanban:managecards', 0, 'u.id');
        return array_diff_key($users, $staff);
    }

    /**
     * Validate and save team membership and notify a newly appointed leader.
     *
     * @param \stdClass $cm
     * @param int $groupid
     * @param int $leader
     * @param array $members
     * @param int|null $limit
     * @param array $options
     */
    public static function save(
        $cm,
        int $groupid,
        int $leader,
        array $members,
        ?int $limit = null,
        array $options = []
    ): bool {
        global $DB, $USER;
        $context = \context_module::instance($cm->id);
        $teacher = has_capability('mod/kanban:managecards', $context);
        $lock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock("team:$cm->instance", 10);
        if (!$lock) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        try {
            $guard = new board_write($cm->instance);
            $currentcm = get_coursemodule_from_id('kanban', $cm->id, $cm->course, false, MUST_EXIST);
            if ((int)$currentcm->groupingid !== (int)$cm->groupingid) {
                throw new \moodle_exception('error_conflict', 'mod_kanban');
            }
            $cm = $currentcm;
            $board = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
            self::require_open($board, $context, $groupid, true);
            $roster = self::roster($cm, $groupid);
            if (!$teacher && $leader !== (int)$USER->id) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
            $roles = array_fill_keys(array_map('intval', $members), 'member');
            if ($leader) {
                $roles[$leader] = 'leader';
            }
            if (array_diff_key($roles, $roster)) {
                throw new \moodle_exception(isset($options['version']) ? 'g1stale' : 'teamdenied', 'mod_kanban');
            }
            $scope = ['kanbanid' => $cm->instance, 'groupid' => $groupid];
            $previous = $DB->get_record('kanban_members', $scope + ['student_role' => 'leader']);
            $stored = $DB->get_record('kanban_team_limits', $scope);
            $limit = $teacher && $limit !== null ? $limit : (int)($stored->teamlimit ?? 0);
            $before = self::roles($cm, $groupid);
            $profile = team_profile::read($board->id, $groupid);
            if (isset($options['version']) && $profile['version'] !== $options['version']) {
                throw new \moodle_exception('g1stale', 'mod_kanban');
            }
            if ($profile['sealed'] && ($options['sealed'] ?? true)) {
                $active = array_intersect($before, ['leader', 'member']);
                if (array_diff_assoc($active, $roles) || array_diff_assoc($roles, $active)) {
                    throw new \moodle_exception('g1reopen', 'mod_kanban');
                }
            }
            if ($teacher) {
                $profile = array_replace($profile, array_intersect_key(
                    $options,
                    array_flip(['minimum', 'sealed', 'topic', 'summary'])
                ));
            }
            if (
                !$leader && $DB->record_exists_select(
                    'kanban_cards',
                    "kanbanid = ? AND groupid = ? AND workflow_state NOT IN ('completed', 'archived')",
                    [$board->id, $groupid]
                )
            ) {
                throw new \moodle_exception('g1leader', 'mod_kanban');
            }
            team_profile::validate($profile, count($roles), $limit, $leader);
            foreach (array_diff_key(array_intersect($before, ['leader', 'member']), $roles) as $uid => $role) {
                if (isset($roster[$uid])) {
                    team_profile::check_removal($cm, $groupid, $uid);
                }
            }
            $after = $roles;
            $transaction = $DB->start_delegated_transaction();
            try {
                if (board_groups::managed($cm, $groupid)) {
                    board_groups::sync($cm, $groupid, $roles, $roster);
                }
                if ($teacher && $limit !== (int)($stored->teamlimit ?? 0)) {
                    if ($stored) {
                        $DB->set_field('kanban_team_limits', 'teamlimit', $limit, $scope);
                    } else {
                        $DB->insert_record('kanban_team_limits', $scope + ['teamlimit' => $limit]);
                    }
                }
                foreach ($DB->get_records('kanban_members', $scope) as $record) {
                    $role = $roles[$record->userid] ?? null;
                    if ($role || in_array($record->student_role, ['leader', 'member'], true)) {
                        $DB->update_record('kanban_members', ['id' => $record->id, 'student_role' => $role]);
                    }
                    unset($roles[$record->userid]);
                }
                foreach ($roles as $userid => $role) {
                    $DB->insert_record('kanban_members', $scope + ['userid' => $userid, 'student_role' => $role]);
                }
                if ($teacher && $leader !== (int)($previous->userid ?? 0)) {
                    $DB->set_field('kanban_cards', 'group_leaderid', $leader, $scope);
                }
                foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $uid) {
                    $old = $before[$uid] ?? null;
                    $new = $after[$uid] ?? null;
                    if ($old !== $new && ($new || in_array($old, ['leader', 'member'], true))) {
                        \mod_kanban\event\team_changed::create([
                            'context' => $context, 'objectid' => $cm->instance, 'relateduserid' => $uid,
                            'other' => ['groupid' => $groupid, 'role' => $new ?: 'removed'],
                        ])->trigger();
                    }
                }
                team_profile::store($board->id, $groupid, $profile);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }
            if (get_config('mod_kanban', 'enablenotifications')) {
                try {
                    return notices::membership($cm, $board, $groupid, $before, $after);
                } catch (\Throwable $error) {
                    // Membership has already been committed.
                    return false;
                }
            }
            return true;
        } finally {
            $lock->release();
        }
    }
}
