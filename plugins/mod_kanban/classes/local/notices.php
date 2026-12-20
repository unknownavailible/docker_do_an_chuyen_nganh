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
 * Route notifications using the recipient's activity and group access.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notices {
    /**
     * Check that the recipient can see the activity.
     *
     * @param \stdClass $cm
     * @param int $uid
     */
    public static function visible($cm, int $uid): bool {
        if (!get_fast_modinfo($cm->course, $uid)->get_cm($cm->id)->uservisible) {
            return false;
        }
        // Match the board's single-group entry rule. Assignment has its own group policy.
        if (
            groups_get_activity_groupmode($cm) &&
                !has_capability('moodle/site:accessallgroups', \context_module::instance($cm->id), $uid) &&
                !has_capability('moodle/course:managegroups', \context_course::instance($cm->course), $uid)
        ) {
            return count(board_groups::visible($cm, $uid)) <= 1;
        }
        return true;
    }

    /**
     * Compare saved content, not draft IDs or the time of an edit.
     *
     * @param \stdClass $cm
     */
    public static function brief($cm): array {
        global $DB;
        $board = $DB->get_record('kanban', ['id' => $cm->instance], 'intro, introformat', MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $files = [];
        foreach (['intro', 'activityfiles'] as $area) {
            foreach (get_file_storage()->get_area_files($context->id, 'mod_kanban', $area, 0, 'id', false) as $file) {
                $files[$area . $file->get_filepath() . $file->get_filename()] = $file->get_contenthash();
            }
        }
        ksort($files);
        return [(string)$board->intro, (int)$board->introformat, $files];
    }

    /**
     * One message per learner even if they belong to several visible groups.
     *
     * @param \stdClass $cm
     * @param \stdClass $board
     * @param string $key
     * @param int $group
     */
    public static function board($cm, $board, string $key, int $group = 0): int {
        global $USER;
        $context = \context_module::instance($cm->id);
        $final = $key === 'final';
        $cap = $final ? 'mod/kanban:managecards' : 'mod/kanban:updateprogress';
        $sent = 0;
        foreach (get_enrolled_users($context, $cap, 0, 'u.*') as $user) {
            $uid = (int)$user->id;
            if ($uid === (int)$USER->id || (!$final && has_capability('mod/kanban:managecards', $context, $uid))) {
                continue;
            }
            $gid = $group;
            if (!$gid && groups_get_activity_groupmode($cm) && !$final) {
                $gid = (int)array_key_first(board_groups::visible($cm, $uid));
            }
            if (!kanban_user_has_group_access($cm, $gid, $context, $uid) || !self::visible($cm, $uid)) {
                continue;
            }
            $url = new \moodle_url('/mod/kanban/view.php', ['id' => $cm->id, 'group' => $gid]);
            $sent += kanban_send_message_to_users(
                [$user],
                $final ? 'groupsubmitted' : 'cardupdated',
                get_string('notice_' . $key, 'mod_kanban'),
                format_string($board->name) . "\n" .
                get_string('notice_' . $key, 'mod_kanban'),
                $url,
                format_string($board->name)
            );
        }
        return $sent;
    }

    /**
     * A removal must never link back into the former group.
     *
     * @param \stdClass $cm
     * @param \stdClass $board
     * @param int $group
     * @param array $before
     * @param array $after
     */
    public static function membership($cm, $board, int $group, array $before, array $after): bool {
        global $USER;
        $ok = true;
        foreach ($before + $after as $uid => $old) {
            $role = $after[$uid] ?? null;
            if (
                ($before[$uid] ?? null) === $role || (int)$uid === (int)$USER->id ||
                    (!$role && !in_array($old, ['member', 'leader'], true))
            ) {
                continue;
            }
            $user = \core_user::get_user($uid);
            if (!$user || !self::visible($cm, $uid)) {
                continue;
            }
            $params = ['id' => $cm->id];
            if ($role) {
                if (!kanban_user_has_group_access($cm, $group, null, $uid)) {
                    continue;
                }
                $params['group'] = $group;
            }
            $url = new \moodle_url('/mod/kanban/view.php', $params);
            $name = format_string($board->name);
            $subject = get_string($role ? 'notice_member' : 'notice_removed', 'mod_kanban');
            if ($role === 'leader') {
                $url = new \moodle_url('/mod/kanban/team.php', ['id' => $cm->id, 'groupid' => $group]);
                $subject = get_string_manager()->get_string('teamappointedsubject', 'mod_kanban', $name, $user->lang);
            }
            $body = $subject . "\n" . $name;
            if ($role && $group) {
                $body .= "\n" . format_string(groups_get_group_name($group));
            }
            $sent = kanban_send_message_to_users([$user], 'teamappointed', $subject, $body, $url, $name);
            $ok = $ok && $sent === 1;
        }
        return $ok;
    }

    /**
     * Private reviews go to the independent reviewer, never to the submitter.
     *
     * @param \stdClass $cm
     * @param \stdClass $card
     * @param \stdClass $work
     */
    public static function reviewers($cm, $card, $work): bool {
        $ctx = \context_module::instance($cm->id);
        $sent = false;
        foreach (get_enrolled_users($ctx, 'mod/kanban:reviewmemberwork', 0, 'u.*') as $user) {
            if (
                in_array((int)$user->id, [(int)$work->assigneeid, (int)$work->submittedbyid], true) ||
                    !has_capability('mod/kanban:viewcontribution', $ctx, $user->id)
            ) {
                continue;
            }
            $body = get_string('message_memberwork_submitted', 'mod_kanban', (object)[
                'subtask' => format_string($work->title), 'card' => format_string($card->title),
            ]);
            $sent = kanban_notify_event_once(
                $card,
                $cm,
                $user,
                'memberworksubmitted',
                get_string('message_memberwork_submitted_subject', 'mod_kanban'),
                $body,
                "mw-submit:$work->id:$work->submittedtime:$user->id",
                format_string($work->title),
                $work->id
            ) || $sent;
        }
        return $sent;
    }

    /**
     * Route a private conversation only to its participants, without the message text.
     *
     * @param \stdClass $cm
     * @param \stdClass $board
     * @param \stdClass $card
     * @param \stdClass $work
     * @param int $messageid
     */
    public static function conversation($cm, $board, $card, $work, int $messageid): void {
        global $DB;
        $leader = task_policy::leader($cm, $card);
        $ids = [$leader];
        if ((int)($board->contrib_show_students ?? 1) !== 0) {
            $ids[] = (int)$work->assigneeid;
        }
        foreach (array_unique(array_filter($ids)) as $uid) {
            $recipient = $DB->get_record('user', ['id' => $uid, 'deleted' => 0]);
            if (!$recipient || ($card->groupid && !groups_is_member($card->groupid, $uid))) {
                continue;
            }
            kanban_notify_event_once(
                $card,
                $cm,
                $recipient,
                'cardupdated',
                get_string('notice_feedback', 'mod_kanban'),
                format_string($card->title),
                "conversation:$messageid:$uid",
                format_string($work->title),
                $work->id
            );
        }
    }

    /**
     * Exclude the comment text from the message.
     *
     * @param \stdClass $cm
     * @param \stdClass $card
     * @param int $comment
     * @param int $revision
     */
    public static function feedback($cm, $card, int $comment, int $revision = 0): int {
        global $DB;
        $ids = kanban_get_card_assignee_ids($card->id);
        if (!$ids && !empty($card->assigned_to)) {
            $ids[] = (int)$card->assigned_to;
        }
        $ids[] = task_policy::leader($cm, $card);
        $sent = 0;
        foreach (array_unique(array_filter($ids)) as $uid) {
            $user = $DB->get_record('user', ['id' => $uid, 'deleted' => 0]);
            if (
                !$user || has_capability('mod/kanban:managecards', \context_module::instance($cm->id), $uid) ||
                    ($card->groupid && !groups_is_member($card->groupid, $uid))
            ) {
                continue;
            }
            $title = format_string($card->title);
            $sent += (int)kanban_notify_event_once(
                $card,
                $cm,
                $user,
                $revision ? 'groupworkrevision' : 'cardupdated',
                get_string($revision ? 'message_groupwork_revision_subject' : 'notice_feedback', 'mod_kanban'),
                $title . "\n" . get_string('message_groupwork_revision_link', 'mod_kanban'),
                $revision ? "group-revision:$revision:$uid" : "feedback:$comment:$uid",
                $title,
                0,
                $comment
            );
        }
        return $sent;
    }
}
