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
 * Per-board settings and controlled handover of work inside a managed grouping.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class team_profile {
    /**
     * Read the group profile for this board.
     *
     * @param int $board
     * @param int $group
     */
    public static function read(int $board, int $group): array {
        $raw = get_config('mod_kanban', 'teams_' . $board);
        $profiles = $raw ? json_decode($raw, true, 32, JSON_THROW_ON_ERROR) : [];
        return ($profiles[$group] ?? []) + [
            'minimum' => 0, 'sealed' => false, 'topic' => '', 'summary' => '', 'version' => 0,
        ];
    }

    /**
     * Called under the activity team lock.
     *
     * @param int $board
     * @param int $group
     * @param array $profile
     */
    public static function store(int $board, int $group, array $profile): void {
        $key = 'teams_' . $board;
        $raw = get_config('mod_kanban', $key);
        $profiles = $raw ? json_decode($raw, true, 32, JSON_THROW_ON_ERROR) : [];
        $profile['version']++;
        $profiles[$group] = $profile;
        if (!set_config($key, json_encode($profiles, JSON_THROW_ON_ERROR), 'mod_kanban')) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
    }

    /**
     * Check membership limits and the leader before saving the profile.
     *
     * @param array $profile
     * @param int $size
     * @param int $limit
     * @param int $leader
     */
    public static function validate(array $profile, int $size, int $limit, int $leader): void {
        if ($limit < 0 || ($limit && $size > $limit)) {
            throw new \moodle_exception('teamfull', 'mod_kanban');
        }
        if (!$leader && ($size || $profile['sealed'])) {
            throw new \moodle_exception('g1leader', 'mod_kanban');
        }
        $min = $profile['minimum'];
        if ($min < 0 || ($limit && $min > $limit) || ($profile['sealed'] && $size < $min)) {
            throw new \moodle_exception('g1size', 'mod_kanban');
        }
        if (\core_text::strlen($profile['topic']) > 255 || \core_text::strlen($profile['summary']) > 2000) {
            throw new \moodle_exception('g1length', 'mod_kanban');
        }
    }

    /**
     * Do not let an ordinary roster edit strand open work.
     *
     * @param \stdClass $cm
     * @param int $group
     * @param int $uid
     */
    public static function check_removal($cm, int $group, int $uid): void {
        self::handover($cm, $group, $uid, 0);
    }

    /**
     * Prepare reassignment of open tasks when a learner leaves.
     *
     * @param \stdClass $cm
     * @param int $group
     * @param int $uid
     * @param int $leader
     */
    private static function handover($cm, int $group, int $uid, int $leader): array {
        global $DB;
        $changed = [];
        foreach ($DB->get_records('kanban_cards', ['kanbanid' => $cm->instance, 'groupid' => $group]) as $card) {
            if (in_array($card->workflow_state, ['archived', 'completed'], true)) {
                continue;
            }
            $ids = kanban_get_card_assignee_ids($card->id) ?: array_filter([(int)$card->assigned_to]);
            $parts = $DB->get_records('kanban_card_subtasks', ['cardid' => $card->id, 'assigneeid' => $uid]);
            $parts = array_filter($parts, static fn($item) => !in_array($item->status, ['accepted', 'submitted'], true));
            if (!$parts && !in_array($uid, $ids, true)) {
                continue;
            }
            if (!$leader) {
                throw new \moodle_exception('g1handover', 'mod_kanban');
            }
            // Only the source leader already has access to the private discussion and drafts.
            foreach ($parts as $part) {
                $DB->set_field('kanban_card_subtasks', 'assigneeid', $leader, ['id' => $part->id]);
            }
            $ids = array_diff($ids, [$uid]);
            $ids[] = $leader;
            kanban_set_card_assignees($card->id, $ids);
            task_policy::touch($card);
            kanban_log_card_change($card->id, 'handover', "$uid → $leader");
            $changed[] = $card;
        }
        return $changed;
    }

    /**
     * Transfer a member atomically. The two teams must have independent, active leaders.
     *
     * @param \stdClass $cm
     * @param int $from
     * @param int $to
     * @param int $uid
     * @param string $reason
     * @param int $version
     */
    public static function transfer($cm, int $from, int $to, int $uid, string $reason, int $version): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:managecards', $context);
        require_capability('moodle/course:managegroups', \context_course::instance($cm->course));
        $reason = trim($reason);
        if (!$from || !$to || $from === $to || $reason === '' || \core_text::strlen($reason) > 500) {
            throw new \moodle_exception('g1transferinvalid', 'mod_kanban');
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock("team:$cm->instance", 10);
        if (!$lock) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        try {
            $guard = new board_write($cm->instance);
            $cm = get_coursemodule_from_id('kanban', $cm->id, $cm->course, false, MUST_EXIST);
            $board = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
            $roles = $profiles = $leaders = [];
            foreach ([$from, $to] as $gid) {
                if (!board_groups::managed($cm, $gid) || !kanban_user_has_group_access($cm, $gid, $context)) {
                    throw new \moodle_exception('teamdenied', 'mod_kanban');
                }
                $profiles[$gid] = self::read($board->id, $gid);
                if ($profiles[$gid]['sealed']) {
                    throw new \moodle_exception('g1reopen', 'mod_kanban');
                }
                $roles[$gid] = board_team::roles($cm, $gid);
                $leaders[$gid] = task_policy::leader($cm, (object)['groupid' => $gid]);
                $roster = board_team::roster($cm, $gid);
                if (!$leaders[$gid] || !isset($roster[$leaders[$gid]])) {
                    throw new \moodle_exception('g1leader', 'mod_kanban');
                }
                if ($gid === $from && (!isset($roster[$uid]) || ($roles[$gid][$uid] ?? '') !== 'member')) {
                    throw new \moodle_exception('g1transferinvalid', 'mod_kanban');
                }
            }
            if (
                $profiles[$from]['version'] !== $version || isset($roles[$to][$uid]) ||
                    !groups_remove_member_allowed($from, $uid)
            ) {
                throw new \moodle_exception('error_conflict', 'mod_kanban');
            }
            $limit = (int)$DB->get_field('kanban_team_limits', 'teamlimit', ['kanbanid' => $board->id, 'groupid' => $to]);
            self::validate($profiles[$to], count($roles[$to]) + 1, $limit, $leaders[$to]);
            if (count($roles[$from]) - 1 < $profiles[$from]['minimum']) {
                throw new \moodle_exception('g1size', 'mod_kanban');
            }
            $tx = $DB->start_delegated_transaction();
            try {
                $changed = self::handover($cm, $from, $uid, $leaders[$from]);
                if (!groups_remove_member($from, $uid) || !groups_add_member($to, $uid)) {
                    throw new \moodle_exception('teamdenied', 'mod_kanban');
                }
                foreach ([$from, $to] as $gid) {
                    $scope = ['kanbanid' => $board->id, 'userid' => $uid, 'groupid' => $gid];
                    $role = $gid === $to ? 'member' : null;
                    if ($DB->record_exists('kanban_members', $scope)) {
                        $DB->set_field('kanban_members', 'student_role', $role, $scope);
                    } else if ($role) {
                        $DB->insert_record('kanban_members', $scope + ['student_role' => $role]);
                    }
                    \mod_kanban\event\team_changed::create([
                        'context' => $context, 'objectid' => $board->id, 'relateduserid' => $uid,
                        'other' => ['groupid' => $gid, 'role' => $role ?: 'removed', 'reason' => $reason,
                            'from' => $from, 'to' => $to, 'receiver' => $leaders[$from]],
                    ])->trigger();
                    self::store($board->id, $gid, $profiles[$gid]);
                }
                $tx->allow_commit();
            } catch (\Throwable $error) {
                $tx->rollback($error);
            }
            if (get_config('mod_kanban', 'enablenotifications')) {
                try {
                    notices::membership($cm, $board, $to, [], [$uid => 'member']);
                    foreach ($changed as $card) {
                        kanban_notify_card_assignees($card, $cm, 'assigned', [$leaders[$from]]);
                    }
                } catch (\Throwable $error) {
                    debugging('Kanban transfer saved but notification failed', DEBUG_DEVELOPER);
                }
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Determine the team's stage from its setup and submission status.
     *
     * @param array $stats
     * @param bool $leader
     * @param bool $sealed
     * @param string $receipt
     */
    public static function stage(array $stats, bool $leader, bool $sealed, string $receipt): string {
        if (!$leader) {
            return 'g1setup';
        }
        if ($receipt === 'finalconfirmed' || $receipt === 'finalpending') {
            return $receipt === 'finalconfirmed' && $stats['total'] === $stats['done'] ? 'workflow_completed' : 'g1submitted';
        }
        if (!empty($stats['waiting'])) {
            return 'workflow_review';
        }
        return $stats['total'] || $sealed ? 'workflow_inprogress' : 'g1recruiting';
    }
}
