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
 * Explicit recipients for grouped boards. Never take a roster or a leader from the browser.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class task_assignment {
    /**
     * Active learners, excluding staff. Groups and users are loaded in batches.
     *
     * @param \stdClass $cm
     * @param array $only
     */
    public static function groups($cm, array $only = []): array {
        global $DB, $USER;
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:view', $context);
        if (!groups_get_activity_groupmode($cm)) {
            return [];
        }
        $teacher = has_capability('mod/kanban:managecards', $context);
        $all = $teacher && has_capability('moodle/site:accessallgroups', $context);
        $groups = board_groups::visible($cm, $all ? 0 : $USER->id);
        if ($only) {
            $groups = array_intersect_key($groups, array_flip($only));
        }
        if (!$teacher) {
            foreach ($groups as $id => $group) {
                if (!board_team::is_leader($cm, $id)) {
                    unset($groups[$id]);
                }
            }
        }
        if (!$groups) {
            return [];
        }
        $fields = 'u.id,u.firstname,u.lastname,u.firstnamephonetic,u.lastnamephonetic,u.middlename,u.alternatename';
        $learners = get_enrolled_users($context, 'mod/kanban:updateprogress', 0, $fields, 'u.lastname,u.firstname', 0, 0, true);
        $learners = array_diff_key($learners, get_enrolled_users($context, 'mod/kanban:managecards', 0, 'u.id'));
        [$sql, $params] = $DB->get_in_or_equal(array_keys($groups));
        $rows = $DB->get_recordset_sql(
            "SELECT gm.groupid, gm.userid, km.student_role
               FROM {groups_members} gm
          LEFT JOIN {kanban_members} km ON km.groupid = gm.groupid AND km.userid = gm.userid AND km.kanbanid = ?
              WHERE gm.groupid $sql",
            array_merge([$cm->instance], $params)
        );
        $members = $leaders = [];
        foreach ($rows as $row) {
            if (isset($learners[$row->userid])) {
                $members[$row->groupid][$row->userid] = $learners[$row->userid];
                if ($row->student_role === 'leader') {
                    $leaders[$row->groupid][] = (int)$row->userid;
                }
            }
        }
        $rows->close();
        $result = [];
        foreach ($groups as $id => $group) {
            $users = $members[$id] ?? [];
            ksort($users, SORT_NUMERIC);
            if (!$teacher) {
                $users = array_intersect_key($users, board_team::assignment_roster($cm, $id));
            }
            $leader = count($leaders[$id] ?? []) === 1 ? $leaders[$id][0] : 0;
            $leader = isset($users[$leader]) ? $leader : 0;
            $ids = array_keys($users);
            $result[$id] = [
                'id' => (int)$id, 'name' => format_string($group->name), 'users' => $users,
                'leader' => $leader, 'count' => count($users),
                'version' => hash('sha256', $id . ':' . $leader . ':' . implode(',', $ids)),
            ];
        }
        return $result;
    }

    /**
     * Render a separate creation picker without changing the edit form's filters.
     *
     * @param \stdClass $cm
     * @param int $current
     */
    public static function picker($cm, int $current): array {
        $teacher = has_capability('mod/kanban:managecards', \context_module::instance($cm->id));
        $groups = self::groups($cm);
        $options = $people = [];
        foreach ($groups as $id => $group) {
            $users = $group['users'];
            unset($group['users']);
            $group['selected'] = $id == $current || count($groups) === 1;
            $group['leadername'] = $group['leader'] ? fullname($users[$group['leader']]) :
                get_string('assignnoleader', 'mod_kanban');
            $options[] = $group;
            foreach ($users as $uid => $user) {
                $people[$uid] ??= ['id' => $uid, 'fullname' => fullname($user), 'picker_groups' => ''];
                $people[$uid]['picker_groups'] .= ($people[$uid]['picker_groups'] === '' ? '' : ',') . $id;
            }
        }
        return [
            'targets' => $options, 'bulk' => $teacher && count($groups) > 1,
            'assignee_members' => array_values($people), 'picker_has_groups' => false,
        ];
    }

    /**
     * Narrow, never expand, the existing sharing policy for explicitly assigned cards.
     *
     * @param \stdClass $cm
     * @param \stdClass $card
     * @param array $ids
     */
    public static function subtask_recipients($cm, $card, array $ids): array {
        global $DB;
        if (
            !$ids || !$card->groupid || !$DB->record_exists_select(
                'kanban_card_history',
                'cardid = ? AND (action LIKE ? OR action LIKE ?)',
                [$card->id, 'whole_%', 'users_%']
            )
        ) {
            return $ids;
        }
        $context = \context_module::instance($cm->id);
        $active = get_enrolled_users($context, 'mod/kanban:updateprogress', $card->groupid, 'u.id', '', 0, 0, true);
        $staff = get_enrolled_users($context, 'mod/kanban:managecards', $card->groupid, 'u.id');
        return array_values(array_intersect(
            $ids,
            kanban_get_card_assignee_ids($card->id),
            array_keys(array_diff_key($active, $staff))
        ));
    }

    /**
     * Validate the entire preview before creating any cards.
     *
     * @param array $groups
     * @param array $versions
     * @param string $mode
     * @param array $ids
     * @param bool $teacher
     */
    public static function recipients(array $groups, array $versions, string $mode, array $ids, bool $teacher): array {
        if (
            !$versions || !in_array($mode, ['people', 'whole', 'bulk'], true) ||
                ($mode === 'bulk' && !$teacher) || ($mode !== 'bulk' && count($versions) !== 1) ||
                ($mode === 'people' && !$ids) || ($mode !== 'people' && $ids)
        ) {
            throw new \moodle_exception('assignmentgrouprequired', 'mod_kanban');
        }
        $targets = [];
        foreach ($versions as $id => $version) {
            if (!isset($groups[$id])) {
                throw new \moodle_exception('teamdenied', 'mod_kanban');
            }
            $group = $groups[$id];
            if ($group['version'] !== $version) {
                throw new \moodle_exception('assignchanged', 'mod_kanban');
            }
            if ($mode !== 'people' && !$group['leader']) {
                throw new \moodle_exception('assignneedleader', 'mod_kanban');
            }
            $eligible = array_keys($group['users']);
            if (array_diff($ids, $eligible)) {
                throw new \moodle_exception('assignmentgrouprequired', 'mod_kanban');
            }
            $targets[$id] = $mode === 'people' ? array_values(array_unique($ids)) : $eligible;
        }
        return $targets;
    }

    /**
     * One form submission, one transaction, one independent card and file area per target.
     *
     * @param \stdClass $cm
     * @param array $request
     * @param string $mode
     * @param array $versions
     * @param string $token
     * @param array $files
     */
    public static function create($cm, array $request, string $mode, array $versions, string $token, array $files): array {
        global $DB, $USER;
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:view', $context);
        if (
            (int)$request['cmid'] !== (int)$cm->id || (int)$request['kanbanid'] !== (int)$cm->instance ||
                !preg_match('/^[a-f0-9]{24}$/D', $token)
        ) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        if (!$versions || !groups_get_activity_groupmode($cm)) {
            throw new \moodle_exception('assignchanged', 'mod_kanban');
        }
        $teacher = has_capability('mod/kanban:managecards', $context);
        if (!$teacher) {
            require_capability('mod/kanban:updateprogress', $context);
        }
        // Serialize with roster changes and retries, including concurrent submissions in other tabs.
        $lock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock("team:$cm->instance", 10);
        if (!$lock) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        try {
            $guard = new board_write($cm->instance);
            $groups = self::groups($cm, array_keys($versions));
            $targets = self::recipients($groups, $versions, $mode, $request['assignees'], $teacher);
            $action = ($mode === 'people' ? 'users_' : 'whole_') . $token;
            $existing = $DB->get_records_sql(
                "SELECT c.id, c.groupid, h.action FROM {kanban_cards} c
                   JOIN {kanban_card_history} h ON h.cardid = c.id
                  WHERE c.kanbanid = ? AND h.userid = ? AND h.action IN (?, ?)",
                [$cm->instance, $USER->id, 'users_' . $token, 'whole_' . $token]
            );
            if ($existing) {
                $previous = array_column($existing, 'groupid');
                if (
                    array_diff(array_column($existing, 'action'), [$action]) ||
                        count($previous) !== count($targets) || array_diff(array_keys($targets), $previous)
                ) {
                    throw new \moodle_exception('error_conflict', 'mod_kanban');
                }
                return ['status' => true, 'cardids' => array_keys($existing), 'cardid' => array_key_first($existing)];
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $cards = [];
                $saved = 0;
                foreach ($targets as $groupid => $ids) {
                    $request['assignees'] = $ids;
                    $result = \mod_kanban\external\card_api::create_from_request($request, $groupid);
                    $id = $result['cardid'];
                    $cards[$id] = $result['card'];
                    $saved += kanban_save_card_attachments($id, $cm, $files);
                    $label = get_string($mode === 'people' ? 'assignpeople' : 'assignwhole', 'mod_kanban');
                    kanban_log_card_change($id, $action, $label);
                }
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        } finally {
            $lock->release();
        }
        foreach ($cards as $card) {
            kanban_notify_card_assignees($card, $cm, 'assigned');
        }
        return ['status' => true, 'cardid' => array_key_first($cards), 'cardids' => array_keys($cards), 'files' => $saved];
    }
}
