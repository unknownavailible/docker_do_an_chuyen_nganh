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

namespace mod_kanban\local\contribution;

/**
 * Scope first, calculate once, then filter for display and export.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ledger {
    /**
     * Resolve groups accessible to the viewer within the selection.
     *
     * @param \stdClass $cm
     * @param int $selected
     */
    public static function groups($cm, int $selected = 0): array {
        global $USER;
        $context = \context_module::instance($cm->id);
        if (!groups_get_activity_groupmode($cm)) {
            return !$selected && kanban_user_has_group_access($cm, 0, $context)
                ? [0 => get_string('final_group_none', 'mod_kanban')] : [];
        }
        $all = has_capability('mod/kanban:viewdashboard', $context) &&
            has_capability('moodle/site:accessallgroups', $context);
        $groups = \mod_kanban\local\board_groups::visible($cm, $all ? 0 : $USER->id);
        if (!$all && !has_capability('mod/kanban:viewdashboard', $context) && count($groups) !== 1) {
            return [];
        }
        $result = [];
        foreach ($groups as $gid => $group) {
            if (!$selected || $selected === (int)$gid) {
                $result[$gid] = format_string($group->name);
            }
        }
        return $result;
    }

    /**
     * Parent-only assignments count for completion, never as extra child weight.
     *
     * @param array $rows
     * @param array $roster
     */
    public static function totals(array $rows, array $roster = []): array {
        $initial = ['count' => 0, 'done' => 0, 'earned' => 0, 'timed' => 0, 'ontime' => 0,
            'returns' => 0, 'submitted' => 0, 'revision' => 0, 'cards' => [], 'last' => 0];
        $result = [];
        $points = [];
        foreach ($roster as $gid => $ids) {
            foreach ($ids as $uid) {
                $result[$gid][$uid] = $initial;
            }
        }
        $seen = [];
        foreach ($rows as $row) {
            $gid = $row['gid'];
            $uid = $row['uid'];
            $key = $gid . '/' . $uid . '/' . $row['cardid'] . '/' . $row['childid'];
            if (!$uid || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $result[$gid][$uid] ??= $initial;
            $stat = &$result[$gid][$uid];
            $stat['cards'][$row['cardid']] = true;
            $stat['count']++;
            $stat['done'] += (int)$row['done'];
            $stat['returns'] += $row['returns'];
            $stat['submitted'] += (int)($row['sent'] > 0);
            $stat['revision'] += (int)($row['state'] === 'revision');
            $stat['last'] = max($stat['last'], $row['sent']);
            if ($row['sent'] && $row['due']) {
                $stat['timed']++;
                $stat['ontime'] += (int)($row['sent'] <= $row['due']);
            }
            if ($row['done'] && $row['childid']) {
                $stat['earned'] += $row['weight'];
                $points[$gid] = ($points[$gid] ?? 0) + $row['weight'];
            }
            unset($stat);
        }
        foreach ($result as $gid => $members) {
            foreach ($members as $uid => $stat) {
                $result[$gid][$uid]['share'] = evidence_summary::share($stat['earned'], $points[$gid] ?? 0);
                $result[$gid][$uid]['completion'] = evidence_summary::share($stat['done'], $stat['count']);
            }
        }
        return $result;
    }

    /**
     * Classify a task relative to its deadline.
     *
     * @param string $state
     * @param int $due
     * @param int $now
     */
    public static function due_state(string $state, int $due, int $now): string {
        if (!$due || in_array($state, ['completed', 'accepted', 'review', 'submitted', 'archived'], true)) {
            return '';
        }
        return $due < $now ? 'late' : ($due <= $now + 172800 ? 'soon' : '');
    }

    /**
     * Check whether a report row passes the selected filter.
     *
     * @param array $row
     * @param string $filter
     */
    public static function matches(array $row, string $filter): bool {
        return $filter === 'all' || ($filter === 'done' && $row['done']) ||
            ($filter === 'open' && !$row['done']) || $filter === $row['urgency'] ||
            ($filter === 'waiting' && in_array($row['state'], ['review', 'submitted'], true)) ||
            ($filter === 'revision' && $row['state'] === 'revision') ||
            ($filter === 'reviewer' && $row['queue']);
    }

    /**
     * Include former contributors by original user ID without granting them access to their old group.
     *
     * @param \stdClass $cm
     * @param \stdClass $board
     * @param int $group
     * @param bool $personal
     * @param bool $archived
     * @param bool $panel
     */
    public static function load(
        $cm,
        $board,
        int $group = 0,
        bool $personal = false,
        bool $archived = false,
        bool $panel = false
    ): array {
        global $DB, $USER;
        $ctx = \context_module::instance($cm->id);
        require_capability('mod/kanban:view', $ctx);
        if ((int)$cm->instance !== (int)$board->id) {
            throw new \moodle_exception('invalidrecord');
        }
        if ($personal) {
            require_capability('mod/kanban:updateprogress', $ctx);
        } else {
            require_capability('mod/kanban:viewdashboard', $ctx);
            require_capability('mod/kanban:viewcontribution', $ctx);
        }
        $groups = self::groups($cm, $group);
        $rows = $roster = $people = $history = $adjust = $files = [];
        $now = time();
        $uid = (int)$USER->id;
        $cards = [];
        if ($groups) {
            [$in, $args] = $DB->get_in_or_equal(array_keys($groups));
            $cards = $DB->get_records_sql("SELECT * FROM {kanban_cards} WHERE kanbanid = ? AND groupid $in
                ORDER BY id", array_merge([$board->id], $args));
            $cards = array_filter($cards, static fn($card) => ($card->workflow_state === 'archived') === $archived);
            if (!$personal && groups_get_activity_groupmode($cm)) {
                $roster = array_fill_keys(array_keys($groups), []);
                $staff = get_enrolled_users($ctx, 'mod/kanban:managecards', 0, 'u.id');
                $active = get_enrolled_users($ctx, 'mod/kanban:updateprogress', 0, 'u.id', '', 0, 0, true);
                foreach ($DB->get_records_sql("SELECT id, groupid, userid FROM {groups_members} WHERE groupid $in", $args) as $m) {
                    if (isset($active[$m->userid]) && !isset($staff[$m->userid])) {
                        $roster[$m->groupid][] = (int)$m->userid;
                        $people[$m->userid] = true;
                    }
                }
            }
        }
        $children = $assigned = $leaders = $events = $audit = [];
        if ($cards) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($cards));
            foreach ($DB->get_records_sql("SELECT * FROM {kanban_card_subtasks} WHERE cardid $in ORDER BY id", $params) as $work) {
                $children[$work->cardid][] = $work;
            }
            foreach ($DB->get_records_sql("SELECT * FROM {kanban_card_assignees} WHERE cardid $in", $params) as $item) {
                $assigned[$item->cardid][] = (int)$item->userid;
            }
        }
        // The home-page widget needs deadlines and status only. Skip messages, files and audit data.
        if ($cards && !$panel) {
            foreach (
                $DB->get_records_sql("SELECT id, cardid, action, details, userid, timecreated
                    FROM {kanban_card_history} WHERE cardid $in AND action IN
                    ('revision','memberwork_revision','memberwork_weight','memberwork_quality',
                        'memberwork_adjust','memberwork_submitted')
                    ORDER BY id", $params) as $event
            ) {
                if ($event->action === 'revision') {
                    $events[$event->cardid . '/0']['feedback'][] = $event->details;
                    continue;
                }
                if ($event->action === 'memberwork_adjust') {
                    $change = json_decode($event->details, true);
                    if (isset($change['id'])) {
                        $audit[$change['id']] = $change['before'] ?? null;
                    }
                    continue;
                }
                [$id, $value] = array_pad(explode(':', (string)$event->details, 2), 2, '');
                $key = $event->cardid . '/' . $id;
                if ($event->action === 'memberwork_revision') {
                    $events[$key]['returns'] = ($events[$key]['returns'] ?? 0) + 1;
                    unset($events[$key]['quality']);
                } else if ($event->action === 'memberwork_quality') {
                    $events[$key]['quality'] = $value;
                } else if ($event->action === 'memberwork_weight') {
                    $events[$key]['weights'][] = [$event->userid, $event->timecreated, $value];
                    $people[$event->userid] = true;
                } else {
                    $events[$key]['attempts'] = ($events[$key]['attempts'] ?? 0) + 1;
                }
            }
            if ($personal || $board->sharedwork) {
                foreach (
                    $DB->get_records_sql("SELECT m.id, m.message, w.id AS childid, w.cardid
                        FROM {kanban_member_work_messages} m JOIN {kanban_card_subtasks} w ON w.id = m.subtaskid
                        WHERE w.cardid $in AND m.userid <> w.assigneeid ORDER BY m.id", $params) as $message
                ) {
                    $events[$message->cardid . '/' . $message->childid]['feedback'][] = $message->message;
                }
            }
            if (!$personal) {
                foreach (
                    $DB->get_records_sql("SELECT * FROM {kanban_contrib_adjust_history}
                        WHERE cardid $in ORDER BY id", $params) as $entry
                ) {
                    $key = $entry->cardid . '/' . $entry->userid;
                    $entry->before = $audit[$entry->id] ?? $adjust[$key] ?? null;
                    $adjust[$key] = $entry->percent;
                    $history[] = $entry;
                    $people[$entry->userid] = $people[$entry->setby] = true;
                }
            }
            foreach (
                $DB->get_records_sql("SELECT id, filearea, itemid, filename FROM {files}
                    WHERE contextid = ? AND component = 'mod_kanban' AND filename <> '.'
                    AND filearea IN ('submission_files', 'member_work_submission') ORDER BY id", [$ctx->id]) as $file
            ) {
                $files[$file->filearea][$file->itemid][] = $file->filename;
            }
        }
        $types = \mod_kanban\local\task_type::for_cards(array_keys($cards));
        foreach ($cards as $card) {
            $gid = (int)$card->groupid;
            $leaders[$gid] ??= \mod_kanban\local\task_policy::leader($cm, $card);
            $leader = $leaders[$gid];
            $ids = $assigned[$card->id] ?? [(int)$card->assigned_to];
            $parts = $children[$card->id] ?? array_map(static fn($id) => (object)['assigneeid' => $id], $ids);
            if (
                $personal && isset($children[$card->id]) && $leader === $uid &&
                    $card->workflow_state === 'review' && $types[$card->id] === 'internal' &&
                    (int)$card->submittedby !== $uid
            ) {
                $parts[] = (object)['assigneeid' => 0];
            }
            foreach ($parts as $part) {
                $child = (int)($part->id ?? 0);
                $owner = (int)$part->assigneeid;
                $key = $card->id . '/' . $child;
                $state = $child ? $part->status : $card->workflow_state;
                $done = in_array($state, ['completed', 'accepted'], true);
                $due = (int)(($child ? $part->duedate : 0) ?: $card->duedate);
                $sent = (int)($child ? $part->submittedtime : $card->submittedtime);
                $pending = in_array($state, ['submitted', 'review'], true);
                $byleader = $leader && ($child ? !in_array($leader, [$owner, (int)$part->submittedbyid], true) :
                    ($types[$card->id] === 'internal' && (int)$card->submittedby !== $leader));
                $queue = !$archived && $pending && $byleader && $uid === $leader &&
                    !\mod_kanban\local\board_team::locked($board, $ctx, $gid) &&
                    ($child || $owner === $ids[0] || !$owner);
                $private = !$personal && !$board->sharedwork && $child;
                $hidden = $private && !$done && !\mod_kanban\local\task_policy::teacher_work($part, $leader, $ctx);
                $people[$owner] = true;
                $area = $child ? 'member_work_submission' : 'submission_files';
                $rows[] = [
                    'gid' => $gid, 'uid' => $owner, 'cardid' => (int)$card->id, 'childid' => $child,
                    'title' => $card->title . ($child ? ' / ' . $part->title : ''),
                    'state' => $state, 'done' => $done, 'due' => $due, 'sent' => $sent,
                    'weight' => $child ? max(1, (int)$part->weight) : 0,
                    'returns' => $child ? ($events[$key]['returns'] ?? (int)($state === 'revision')) : (int)$card->revisioncount,
                    'attempts' => $child ? ($events[$key]['attempts'] ?? (int)!!$sent) : (int)!!$sent,
                    'quality' => $done ? ($events[$key]['quality'] ?? '') : '',
                    'changes' => $events[$key]['weights'] ?? [],
                    'feedback' => $private ? '' : implode(' · ', $events[$key]['feedback'] ??
                        ($child ? [(string)$part->reviewcomment] : [])),
                    'files' => implode(', ', $files[$area][$child ?: $card->id] ?? []),
                    'urgency' => self::due_state($state, $due, $now), 'queue' => $queue,
                    'waiting' => $pending ? ($byleader ? 'boardleader' : 'g4teacher') : '',
                    'hidden' => $hidden, 'group' => $groups[$gid],
                    'url' => self::link($cm->id, $gid, $card->id, $child),
                ];
            }
        }
        $rows = array_values(array_filter($rows, static fn($row) => !$row['hidden']));
        $stats = self::totals($rows, $roster);
        if ($personal) {
            $rows = array_values(array_filter($rows, static fn($row) => $row['uid'] === $uid || $row['queue']));
            foreach ($stats as &$members) {
                $members = array_intersect_key($members, [$uid => true]);
            }
            unset($members);
            if (empty($board->contrib_show_students)) {
                foreach ($stats as &$members) {
                    if (isset($members[$uid])) {
                        $members[$uid]['share'] = null;
                        $members[$uid]['earned'] = 0;
                    }
                }
                unset($members);
            }
            $cards = [];
            $people = [$uid => true];
            foreach ($rows as $row) {
                $people[$row['uid']] = true;
                foreach ($row['changes'] as $change) {
                    $people[$change[0]] = true;
                }
            }
        }
        $names = [];
        if ($people && !$panel) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($people));
            foreach (
                $DB->get_records_sql("SELECT id, firstname, lastname, firstnamephonetic, lastnamephonetic,
                    middlename, alternatename FROM {user} WHERE id $in AND deleted = 0", $params) as $user
            ) {
                $names[$user->id] = fullname($user);
            }
        }
        foreach ($rows as &$row) {
            $row['name'] = !$row['uid'] ? $row['group'] : ($names[$row['uid']] ?? get_string('deleteduser', 'mod_kanban'));
            $row['changes'] = implode(' · ', array_map(static fn($item) =>
                ($names[$item[0]] ?? get_string('deleteduser', 'mod_kanban')) . ' ' . userdate($item[1]) .
                ' ' . $item[2], $row['changes']));
            $row['status'] = get_string('g4' . $row['state'], 'mod_kanban');
            if ($row['waiting']) {
                $row['status'] .= ' · ' . get_string($row['waiting'], 'mod_kanban');
            }
        }
        unset($row);
        return compact('groups', 'stats', 'rows', 'history', 'names', 'cards');
    }

    /**
     * Link to the card and optionally a specific piece of member work.
     *
     * @param int $cmid
     * @param int $gid
     * @param int $id
     * @param int $child
     */
    public static function link(int $cmid, int $gid, int $id, int $child = 0): string {
        return (new \moodle_url('/mod/kanban/view.php', [
            'id' => $cmid, 'group' => $gid, 'cardid' => $id, 'subtaskid' => $child,
        ]))->out(false);
    }
}
