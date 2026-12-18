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
     */
    public static function locked($board, $context): bool {
        return !empty($board->boarddeadline) && time() >= $board->boarddeadline &&
            !has_capability('mod/kanban:managecards', $context);
    }

    /**
     * Reject changes after the board closes for this user.
     */
    public static function require_open($board, $context): void {
        if (self::locked($board, $context)) {
            throw new \moodle_exception('boardclosed', 'mod_kanban');
        }
    }

    /**
     * Update the board deadline.
     */
    public static function set_deadline($cm, int $timestamp): void {
        global $DB;
        require_capability('mod/kanban:managecards', \context_module::instance($cm->id));
        if ($timestamp < 0) {
            throw new \invalid_parameter_exception('Invalid deadline');
        }
        $DB->update_record('kanban', ['id' => $cm->instance, 'boarddeadline' => $timestamp, 'timemodified' => time()]);
    }

    /**
     * Check whether the current user leads this group on this board.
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
     * Collect picker roles for the selected group or all groups visible in this activity.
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
        $groups = groups_get_all_groups($cm->course, $userid, $cm->groupingid, 'g.id');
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
     * Resolve a direct team link without overriding an explicit group or a teacher's group picker.
     */
    public static function resolve_group($cm, int $groupid): int {
        global $USER;
        $context = \context_module::instance($cm->id);
        if ($groupid || !groups_get_activity_groupmode($cm) || has_capability('mod/kanban:managecards', $context)) {
            return $groupid;
        }
        $groups = groups_get_all_groups($cm->course, $USER->id, $cm->groupingid);
        return count($groups) === 1 ? (int)array_key_first($groups) : 0;
    }

    /**
     * Both navigation surfaces use the same label, group scope and URL.
     */
    public static function navigation($cm, int $groupid): array {
        $teacher = has_capability('mod/kanban:managecards', \context_module::instance($cm->id));
        $leader = !$teacher && self::is_leader($cm, $groupid);
        return [
            'teamtitle' => get_string($teacher ? 'boardteam' : ($leader ? 'managemine' : 'myteam'), 'mod_kanban'),
            'teamurl' => (new \moodle_url('/mod/kanban/team.php', ['id' => $cm->id, 'groupid' => $groupid]))->out(false),
            'teamleader' => $leader,
        ];
    }

    /**
     * Never expose the selection directory to an ordinary student.
     */
    public static function members($cm, int $groupid): array {
        global $DB, $USER;
        $scope = ['kanbanid' => $cm->instance, 'groupid' => $groupid];
        $roles = $DB->get_records_menu('kanban_members', $scope, '', 'userid,student_role');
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
     */
    private static function validate_group($cm, int $groupid, $context): void {
        if ($groupid && !groups_get_activity_groupmode($cm)) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        if ($groupid) {
            $groups = groups_get_all_groups($cm->course, 0, $cm->groupingid);
            if (!isset($groups[$groupid]) || !kanban_user_has_group_access($cm, $groupid, $context)) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
        } else if (groups_get_activity_groupmode($cm) && groups_get_all_groups($cm->course, 0, $cm->groupingid)) {
            throw new \moodle_exception('teamchoosegroup', 'mod_kanban');
        }
    }

    /**
     * Load the group roster and board roles.
     */
    public static function roster($cm, int $groupid): array {
        $context = \context_module::instance($cm->id);
        $teacher = has_capability('mod/kanban:managecards', $context);
        if (!$teacher && !self::is_leader($cm, $groupid)) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        self::validate_group($cm, $groupid, $context);
        $fields = 'u.id,u.firstname,u.lastname,u.firstnamephonetic,u.lastnamephonetic,u.middlename,u.alternatename';
        $users = get_enrolled_users($context, 'mod/kanban:updateprogress', $groupid, $fields, 'u.lastname,u.firstname', 0, 0, true);
        $staff = get_enrolled_users($context, 'mod/kanban:managecards', 0, 'u.id');
        return array_diff_key($users, $staff);
    }

    /**
     * Validate and save team membership and notify a newly appointed leader.
     */
    public static function save($cm, int $groupid, int $leader, array $members, ?int $limit = null): bool {
        global $DB, $USER;
        $context = \context_module::instance($cm->id);
        $teacher = has_capability('mod/kanban:managecards', $context);
        $lock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock("team:$cm->instance:$groupid", 5);
        if (!$lock) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        try {
            $board = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
            self::require_open($board, $context);
            $roster = self::roster($cm, $groupid);
            if (!$teacher && $leader !== (int)$USER->id) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
            $roles = array_fill_keys(array_map('intval', $members), 'member');
            if ($leader) {
                $roles[$leader] = 'leader';
            }
            if (array_diff_key($roles, $roster)) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
            $scope = ['kanbanid' => $cm->instance, 'groupid' => $groupid];
            $previous = $DB->get_record('kanban_members', $scope + ['student_role' => 'leader']);
            $stored = $DB->get_record('kanban_team_limits', $scope);
            $limit = $teacher && $limit !== null ? $limit : (int)($stored->teamlimit ?? 0);
            if ($limit < 0 || ($limit && count($roles) > $limit)) {
                throw new \moodle_exception('teamfull', 'mod_kanban');
            }
            $transaction = $DB->start_delegated_transaction();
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
            $transaction->allow_commit();
            if (
                $teacher && $leader && $leader !== (int)($previous->userid ?? 0) &&
                    get_config('mod_kanban', 'enablenotifications')
            ) {
                try {
                    return self::notify_leader($cm, $board, $groupid, $leader);
                } catch (\Throwable $error) {
                    // Membership has already been committed. Report only the delivery failure.
                    return false;
                }
            }
            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Send the new leader a link to team management.
     */
    private static function notify_leader($cm, $board, int $groupid, int $leader): bool {
        $recipient = \core_user::get_user($leader, '*', MUST_EXIST);
        $lang = $recipient->lang;
        $info = (object)[
            'board' => format_string($board->name),
            'group' => format_string($groupid ? groups_get_group_name($groupid) : get_course($cm->course)->fullname),
        ];
        $url = new \moodle_url('/mod/kanban/team.php', ['id' => $cm->id, 'groupid' => $groupid]);
        return kanban_send_message_to_users(
            [$recipient],
            'teamappointed',
            get_string_manager()->get_string('teamappointedsubject', 'mod_kanban', $info->board, $lang),
            get_string_manager()->get_string('teamappointedbody', 'mod_kanban', $info, $lang),
            $url,
            get_string_manager()->get_string('managemine', 'mod_kanban', null, $lang)
        ) === 1;
    }
}
