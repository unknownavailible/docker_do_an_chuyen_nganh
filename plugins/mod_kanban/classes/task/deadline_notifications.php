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

/**
 * Deadline notifications implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_kanban\task;

use mod_kanban\local\notices;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

/**
 * Deadline notifications.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deadline_notifications extends \core\task\scheduled_task {
    /**
     * Get name.
     */
    public function get_name() {
        return get_string('task_deadline_notifications', 'mod_kanban');
    }

    /**
     * Execute.
     */
    public function execute() {
        if (!get_config('mod_kanban', 'enablenotifications')) {
            return;
        }

        $lock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock('notification-cron', 0);
        if (!$lock) {
            return;
        }
        try {
            $now = time();
            $this->send_existing_deadline_notifications($now);
            $this->send_group_progress_notifications($now);
            $this->published_grades();
        } finally {
            $lock->release();
        }
    }

    /**
     * A failed delivery must not consume another assignee's reminder.
     *
     * @param int $now
     */
    private function send_existing_deadline_notifications(int $now): void {
        global $DB;
        $limit = $now + 48 * HOURSECS;
        $cards = $DB->get_records_select(
            'kanban_cards',
            "workflow_state NOT IN ('completed', 'review', 'archived') AND
             ((duedate > 0 AND duedate <= :limit) OR id IN
                 (SELECT cardid FROM {kanban_card_subtasks} WHERE duedate > 0 AND duedate <= :child
                    AND status IN ('inprogress', 'revision')))",
            ['limit' => $limit, 'child' => $limit]
        );
        foreach ($cards as $card) {
            $column = $DB->get_record('kanban_columns', ['id' => $card->columnid, 'kanbanid' => $card->kanbanid]);
            if (!$column || $column->statekey === 'review' || kanban_is_done_column($column, $card->kanbanid)) {
                continue;
            }
            $cm = get_coursemodule_from_instance('kanban', $card->kanbanid);
            if (!$cm) {
                continue;
            }
            $due = (int)$card->duedate;
            if ($due > 0 && $due <= $limit) {
                $action = $due < $now ? 'deadline_overdue' : 'deadline_warning';
                $ids = kanban_get_card_assignee_ids($card->id) ?: array_filter([(int)$card->assigned_to]);
                $sent = false;
                foreach ($ids as $uid) {
                    $key = ['cardid' => $card->id, 'userid' => $uid];
                    if (
                        $DB->record_exists('kanban_notified', $key + ['type' => $action]) ||
                            !self::deliver(
                                $key,
                                "$action:$due",
                                fn() => kanban_notify_card_assignees($card, $cm, $action, [$uid])
                            )
                    ) {
                        continue;
                    }
                    $sent = true;
                }
                if ($sent) {
                    kanban_log_card_change($card->id, $action, get_string('history_' . $action, 'mod_kanban'));
                }
            }
            $work = $DB->get_records_select(
                'kanban_card_subtasks',
                "cardid = ? AND duedate > 0 AND duedate <= ? AND status IN ('inprogress', 'revision')",
                [$card->id, $limit]
            );
            foreach ($work as $item) {
                $uid = (int)$item->assigneeid;
                $user = \core_user::get_user($uid);
                if (
                    !$user || !kanban_user_has_group_access($cm, $card->groupid, null, $uid) ||
                        ($card->groupid && !groups_is_member($card->groupid, $uid)) || !notices::visible($cm, $uid)
                ) {
                    continue;
                }
                $overdue = $item->duedate < $now;
                $type = ($overdue ? 'late' : 'soon') . ":$item->id:$item->duedate";
                $url = new \moodle_url('/mod/kanban/view.php', ['id' => $cm->id, 'group' => $card->groupid,
                    'cardid' => $card->id, 'subtaskid' => $item->id]);
                $title = format_string($item->title);
                $text = get_string(
                    $overdue ? 'deadline_overdue_message' : 'deadline_warning_message',
                    'mod_kanban',
                    userdate($item->duedate, '', $user->timezone)
                );
                self::deliver(
                    ['cardid' => $card->id, 'userid' => $uid],
                    $type,
                    fn() => kanban_send_message_to_users(
                        [$user],
                        'deadline',
                        get_string('message_deadline_subject', 'mod_kanban'),
                        $title . "\n" . $text,
                        $url,
                        $title
                    )
                );
            }
        }
    }

    /**
     * The scheduled task lock serializes the check and write.
     *
     * @param array $key
     * @param string $type
     * @param callable $send
     */
    private static function deliver(array $key, string $type, callable $send): bool {
        global $DB;
        $key['type'] = $type;
        if ($DB->record_exists('kanban_notified', $key) || !$send()) {
            return false;
        }
        $DB->insert_record('kanban_notified', $key + ['timecreated' => time()]);
        return true;
    }

    /**
     * Only recipients able to open both activities may receive a publication link.
     */
    private function published_grades(): void {
        global $CFG, $DB;
        $boards = $DB->get_records_select('kanban', 'assignmentid > 0');
        if (!$boards) {
            return;
        }
        require_once($CFG->libdir . '/gradelib.php');
        foreach ($boards as $board) {
            $assign = $DB->get_record('assign', ['id' => $board->assignmentid, 'course' => $board->course]);
            $cm = get_coursemodule_from_instance('kanban', $board->id, $board->course);
            $target = get_coursemodule_from_instance('assign', $board->assignmentid, $board->course);
            if (!$assign || !$cm || !$target) {
                continue;
            }
            $item = \grade_item::fetch(['courseid' => $board->course, 'itemtype' => 'mod', 'itemmodule' => 'assign',
                'iteminstance' => $assign->id, 'itemnumber' => 0]);
            if (!$item || $item->needsupdate) {
                continue;
            }
            $baseline = 'release_baseline_' . $item->id;
            $initial = !get_config('mod_kanban', $baseline);
            if ($item->is_hidden() || !get_course($board->course)->showgrades) {
                if ($initial) {
                    set_config($baseline, 1, 'mod_kanban');
                }
                continue;
            }
            $context = \context_module::instance($cm->id);
            $actx = \context_module::instance($target->id);
            foreach (get_enrolled_users($context, 'mod/kanban:updateprogress', 0, 'u.*') as $user) {
                $uid = (int)$user->id;
                if (!is_enrolled($context, $user, 'mod/kanban:view', true) || !empty($user->suspended)) {
                    continue;
                }
                $grade = \grade_grade::fetch(['itemid' => $item->id, 'userid' => $uid]);
                if (
                    !$grade || $grade->finalgrade === null || $grade->is_hidden() ||
                        (!empty($assign->markingworkflow) && $DB->get_field(
                            'assign_user_flags',
                            'workflowstate',
                            ['assignment' => $assign->id, 'userid' => $uid]
                        ) !== 'released')
                ) {
                    continue;
                }
                // The same Assignment can be linked from several boards. Never store a score.
                $key = 'mod_kanban_release_' . $item->id;
                $version = "$grade->id:$grade->timemodified";
                if (
                    get_user_preferences($key, '', $uid) === $version ||
                        !has_capability('moodle/grade:view', $actx, $uid) ||
                        !has_capability('mod/assign:view', $actx, $uid) ||
                        !has_capability('mod/assign:submit', $actx, $uid) ||
                        !notices::visible($cm, $uid) || !get_fast_modinfo($target->course, $uid)->get_cm($target->id)->uservisible
                ) {
                    continue;
                }
                $gid = groups_get_activity_groupmode($cm) ?
                    (int)array_key_first(\mod_kanban\local\board_groups::visible($cm, $uid)) : 0;
                if (!kanban_user_has_group_access($cm, $gid, $context, $uid)) {
                    continue;
                }
                // Seed visible grades silently the first time this grade item is scanned.
                if ($initial) {
                    set_user_preference($key, $version, $uid);
                    continue;
                }
                $url = new \moodle_url('/mod/assign/view.php', ['id' => $target->id]);
                $subject = get_string('notice_grade', 'mod_kanban');
                if (
                    kanban_send_message_to_users(
                        [$user],
                        'cardupdated',
                        $subject,
                        $subject . "\n" . format_string($assign->name),
                        $url,
                        format_string($assign->name),
                        $cm->id
                    )
                ) {
                    set_user_preference($key, $version, $uid);
                }
            }
            if ($initial) {
                set_config($baseline, 1, 'mod_kanban');
            }
        }
    }

    /**
     * Send one group notification for cards reaching a progress or urgent-deadline threshold.
     *
     * @param int $now Current timestamp.
     * @return void
     */
    private function send_group_progress_notifications($now) {
        global $DB;

        $midpointgroups = [];
        $urgentgroups = [];
        $cards = $DB->get_records_select(
            'kanban_cards',
            "duedate > :now AND workflow_state IN ('notstarted', 'inprogress', 'revision')",
            ['now' => $now],
            'duedate ASC'
        );
        $columnidsbykanban = [];

        foreach ($cards as $card) {
            $kanbanid = (int)$card->kanbanid;
            if (!array_key_exists($kanbanid, $columnidsbykanban)) {
                $columnidsbykanban[$kanbanid] = kanban_get_workflow_column_ids($kanbanid);
            }
            $columnids = $columnidsbykanban[$kanbanid];
            $created = (int)$card->timecreated;
            $duedate = (int)$card->duedate;
            $duration = $duedate - $created;
            if (empty($columnids) || $created <= 0 || $duration <= 0) {
                continue;
            }

            $groupid = (int)$card->groupid;
            $groupkey = $kanbanid . ':' . $groupid;
            if (
                (int)$card->columnid === $columnids['inprogress'] &&
                    $now >= $created + (int)ceil($duration / 2) &&
                    !$DB->record_exists('kanban_card_history', [
                        'cardid' => $card->id,
                        'action' => 'progress_midpoint_group',
                    ])
            ) {
                if (!isset($midpointgroups[$groupkey])) {
                    $midpointgroups[$groupkey] = [
                        'kanbanid' => $kanbanid,
                        'groupid' => $groupid,
                        'cards' => [],
                    ];
                }
                $midpointgroups[$groupkey]['cards'][] = $card;
            }

            $remaining = $duedate - $now;
            if (
                $remaining > 0 && $remaining <= $duration * 0.1 &&
                    !$DB->record_exists('kanban_card_history', [
                        'cardid' => $card->id,
                        'action' => 'deadline_urgent_group',
                    ])
            ) {
                if (!isset($urgentgroups[$groupkey])) {
                    $urgentgroups[$groupkey] = [
                        'kanbanid' => $kanbanid,
                        'groupid' => $groupid,
                        'cards' => [],
                        'remaining' => $remaining,
                    ];
                }
                $urgentgroups[$groupkey]['cards'][] = $card;
                $urgentgroups[$groupkey]['remaining'] = min($urgentgroups[$groupkey]['remaining'], $remaining);
            }
        }

        foreach ($midpointgroups as $group) {
            $columnids = $columnidsbykanban[$group['kanbanid']];
            $progresscards = $DB->get_records('kanban_cards', [
                'kanbanid' => $group['kanbanid'],
                'groupid' => $group['groupid'],
                'columnid' => $columnids['inprogress'],
            ], 'duedate ASC, id ASC');
            $progresscards = array_filter($progresscards, static fn($card) => \mod_kanban\local\task_policy::working($card));
            if (empty($progresscards)) {
                continue;
            }

            $names = array_map(function ($card) {
                return format_string($card->title);
            }, $progresscards);
            $this->notify_group_and_log(
                $group,
                'deadline',
                get_string('message_progress_midpoint_subject', 'mod_kanban'),
                get_string('message_progress_midpoint', 'mod_kanban', implode(', ', $names)),
                'progress_midpoint_group'
            );
        }

        foreach ($urgentgroups as $group) {
            $columnids = $columnidsbykanban[$group['kanbanid']];
            $pendingcards = $DB->get_records_select(
                'kanban_cards',
                "kanbanid = :kanbanid AND groupid = :groupid AND workflow_state NOT IN ('review', 'completed', 'archived')
                    AND (columnid = :todoid OR columnid = :progressid)",
                [
                    'kanbanid' => $group['kanbanid'],
                    'groupid' => $group['groupid'],
                    'todoid' => $columnids['todo'],
                    'progressid' => $columnids['inprogress'],
                ],
                'duedate ASC, id ASC'
            );
            if (empty($pendingcards)) {
                continue;
            }

            $names = array_map(function ($card) {
                return format_string($card->title);
            }, $pendingcards);
            $messageargs = (object)[
                'time' => format_time($group['remaining']),
                'cards' => implode(', ', $names),
            ];
            $this->notify_group_and_log(
                $group,
                'deadline',
                get_string('message_remaining_deadline_subject', 'mod_kanban'),
                get_string('message_remaining_deadline', 'mod_kanban', $messageargs),
                'deadline_urgent_group'
            );
        }
    }

    /**
     * Send a message and record the notification action on each threshold card.
     *
     * @param array $group Group and threshold-card data.
     * @param string $provider Moodle message provider.
     * @param string $subject Notification subject.
     * @param string $messagebody Plain-text message.
     * @param string $action History action used for deduplication.
     * @return void
     */
    private function notify_group_and_log($group, $provider, $subject, $messagebody, $action) {
        global $DB;

        $kanban = $DB->get_record('kanban', ['id' => $group['kanbanid']]);
        if (!$kanban) {
            return;
        }
        $cm = get_coursemodule_from_instance('kanban', $kanban->id, $kanban->course);
        if (!$cm) {
            return;
        }

        $context = \context_module::instance($cm->id);
        $gid = (int)$group['groupid'];
        $url = new \moodle_url('/mod/kanban/view.php', ['id' => $cm->id, 'group' => $gid]);
        $complete = true;
        $eligible = false;
        foreach (get_enrolled_users($context, 'mod/kanban:updateprogress', $gid, 'u.*') as $user) {
            $uid = (int)$user->id;
            if (
                !kanban_user_has_group_access($cm, $gid, $context, $uid) || !notices::visible($cm, $uid) ||
                    !is_enrolled($context, $user, 'mod/kanban:view', true)
            ) {
                continue;
            }
            $eligible = true;
            $pending = [];
            foreach ($group['cards'] as $card) {
                $key = ['cardid' => $card->id, 'userid' => $uid, 'type' => $action];
                if (!$DB->record_exists('kanban_notified', $key)) {
                    $pending[] = $key;
                }
            }
            if (!$pending) {
                continue;
            }
            if (!kanban_send_message_to_users([$user], $provider, $subject, $messagebody, $url, format_string($kanban->name))) {
                $complete = false;
                continue;
            }
            foreach ($pending as $key) {
                $DB->insert_record('kanban_notified', $key + ['timecreated' => time()]);
            }
        }
        if (!$eligible || !$complete) {
            return;
        }

        foreach ($group['cards'] as $card) {
            kanban_log_card_change($card->id, $action, $subject);
        }
    }
}
