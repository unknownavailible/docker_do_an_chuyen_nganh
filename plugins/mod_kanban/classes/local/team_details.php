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
 * Teacher group overview and activity details.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class team_details {
    /**
     * Return only the teams this teacher can manage, including a legacy single team.
     *
     * @param \stdClass $cm
     * @param \stdClass $board
     */
    public static function overview($cm, $board): array {
        global $USER, $DB;
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:managecards', $context);
        $viewer = has_capability('moodle/site:accessallgroups', $context) ? 0 : $USER->id;
        $groups = groups_get_activity_groupmode($cm) ? board_groups::visible($cm, $viewer) :
            [0 => (object)['name' => $board->name, 'timecreated' => $board->timecreated]];
        $limits = $DB->get_records_menu('kanban_team_limits', ['kanbanid' => $cm->instance], '', 'groupid,teamlimit');
        $stats = $DB->get_records_sql(
            "SELECT groupid, COUNT(*) AS total,
                    SUM(CASE WHEN workflow_state = 'review' THEN 1 ELSE 0 END) AS waiting,
                    SUM(CASE WHEN workflow_state = 'completed' THEN 1 ELSE 0 END) AS done,
                    SUM(CASE WHEN workflow_state NOT IN ('completed', 'review')
                        AND duedate > 0 AND duedate < ? THEN 1 ELSE 0 END) AS late
               FROM {kanban_cards}
              WHERE kanbanid = ? AND workflow_state <> 'archived'
           GROUP BY groupid",
            [time(), $cm->instance]
        );
        $teams = [];
        foreach ($groups as $id => $group) {
            $params = ['id' => $cm->id, 'groupid' => $id];
            $total = (int)($stats[$id]->total ?? 0);
            $done = (int)($stats[$id]->done ?? 0);
            $teams[$id] = [
                'gid' => $id, 'name' => format_string($group->name), 'limit' => (int)($limits[$id] ?? 0),
                'created' => userdate($group->timecreated), 'total' => $total, 'done' => $done,
                'late' => (int)($stats[$id]->late ?? 0), 'percent' => $total ? round(100 * $done / $total) : 0,
                'waiting' => (int)($stats[$id]->waiting ?? 0), 'leadername' => '', 'count' => 0,
                'editurl' => (new \moodle_url('/mod/kanban/team.php', $params, 'kb-roster'))->out(false),
                'detailsurl' => (new \moodle_url('/mod/kanban/team.php', $params + ['details' => 1]))->out(false),
                'boardurl' => (new \moodle_url('/mod/kanban/view.php', ['id' => $cm->id, 'group' => $id]))->out(false),
            ];
        }
        if (!$teams) {
            return [];
        }
        $users = self::learners($context);
        $members = [];
        [$insql, $params] = $DB->get_in_or_equal(array_keys($teams));
        $rows = $DB->get_records_select('groups_members', "groupid $insql", $params, '', 'id,groupid,userid');
        foreach ($rows as $row) {
            if (isset($teams[$row->groupid], $users[$row->userid])) {
                $members[$row->groupid][$row->userid] = true;
            }
        }
        foreach ($DB->get_records('kanban_members', ['kanbanid' => $cm->instance]) as $row) {
            $id = (int)$row->groupid;
            if (!isset($teams[$id], $users[$row->userid]) || ($id && empty($members[$id][$row->userid]))) {
                continue;
            }
            if ($row->student_role === 'leader') {
                $teams[$id]['leadername'] = fullname($users[$row->userid]);
            }
            if (!$id && in_array($row->student_role, ['leader', 'member'], true)) {
                $members[$id][$row->userid] = true;
            }
        }
        foreach ($teams as $id => $team) {
            $count = count($members[$id] ?? []);
            $teams[$id]['count'] = $count;
            $teams[$id]['full'] = $team['limit'] && $count >= $team['limit'];
        }
        return $teams;
    }

    /**
     * Active course participants eligible to receive work.
     *
     * @param \context $context
     * @param int $groupid
     */
    private static function learners($context, int $groupid = 0): array {
        $fields = 'u.id,u.firstname,u.lastname,u.firstnamephonetic,u.lastnamephonetic,u.middlename,u.alternatename';
        $users = get_enrolled_users($context, 'mod/kanban:updateprogress', $groupid, $fields, 'u.lastname,u.firstname', 0, 0, true);
        return array_diff_key($users, get_enrolled_users($context, 'mod/kanban:managecards', 0, 'u.id'));
    }

    /**
     * Load a single team after checking both activity and group access.
     *
     * @param \stdClass $cm
     * @param int $groupid
     */
    public static function load($cm, int $groupid): array {
        global $DB, $USER;
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:managecards', $context);
        $viewer = has_capability('moodle/site:accessallgroups', $context) ? 0 : $USER->id;
        if (groups_get_activity_groupmode($cm) ? !isset(board_groups::visible($cm, $viewer)[$groupid]) : $groupid !== 0) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        $roles = board_team::roles($cm, $groupid);
        $people = [];
        foreach (self::learners($context, $groupid) as $uid => $user) {
            if (!$groupid && !in_array($roles[$uid] ?? '', ['leader', 'member'], true)) {
                continue;
            }
            $people[$uid] = [
                'person' => fullname($user), 'leader' => ($roles[$uid] ?? '') === 'leader',
                'assigned' => 0, 'finished' => 0, 'parts' => 0, 'accepted' => 0,
            ];
        }
        $scope = ['kanbanid' => $cm->instance, 'groupid' => $groupid];
        $cards = $DB->get_records('kanban_cards', $scope, 'timemodified DESC, id DESC');
        $tasks = [];
        $assigned = [];
        $files = [];
        if ($cards) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($cards));
            foreach ($DB->get_records_select('kanban_card_assignees', "cardid $insql", $params) as $row) {
                $assigned[$row->cardid][] = $row->userid;
            }
            foreach ($DB->get_records_select('kanban_card_subtasks', "cardid $insql", $params) as $part) {
                if (isset($people[$part->assigneeid])) {
                    $people[$part->assigneeid]['parts']++;
                    $people[$part->assigneeid]['accepted'] += (int)($part->status === 'accepted');
                }
            }
            $attachments = $DB->get_records_select(
                'files',
                "itemid $insql AND contextid = ? AND component = 'mod_kanban'
                 AND filearea IN ('card_attachments', 'submission_files') AND filename <> '.'",
                array_merge($params, [$context->id]),
                'id',
                'id,itemid,filepath,filename,filearea'
            );
            foreach ($attachments as $file) {
                $files[$file->itemid][] = [
                    'filename' => $file->filename,
                    'url' => \moodle_url::make_pluginfile_url(
                        $context->id,
                        'mod_kanban',
                        $file->filearea,
                        $file->itemid,
                        $file->filepath,
                        $file->filename
                    )->out(false),
                ];
            }
        }
        $history = self::history($cm, $context, $groupid);
        $finalfiles = kanban_final_file_rows($cm, $groupid)[0]['files'] ?? [];
        $ids = array_merge(array_column($cards, 'creatorid'), array_column($history, 'actor'), array_column($history, 'subject'));
        $names = [];
        if ($ids) {
            $fields = 'id,firstname,lastname,firstnamephonetic,lastnamephonetic,middlename,alternatename';
            foreach ($DB->get_records_list('user', 'id', array_unique($ids), '', $fields) as $user) {
                $names[$user->id] = fullname($user);
            }
        }
        foreach ($cards as $card) {
            $state = $card->workflow_state;
            $assignees = [];
            foreach ($assigned[$card->id] ?? [$card->assigned_to] as $uid) {
                if (isset($people[$uid])) {
                    $assignees[] = $people[$uid]['person'];
                    $people[$uid]['assigned'] += (int)($state !== 'archived');
                    $people[$uid]['finished'] += (int)($state === 'completed');
                }
            }
            $tasks[] = [
                'title' => $card->title, 'creator' => $names[$card->creatorid] ?? '',
                'assignees' => implode(', ', $assignees) ?: get_string('teamnone', 'mod_kanban'),
                'status' => self::state($state), 'deadline' => $card->duedate ? userdate($card->duedate) : '',
                'overdue' => !in_array($state, ['completed', 'review', 'archived'], true)
                    && $card->duedate && $card->duedate < time(),
                'files' => $files[$card->id] ?? [],
                'submission' => preg_match('~^https?://~i', (string)$card->submission_url)
                    ? clean_param($card->submission_url, PARAM_URL) : '',
                'url' => (new \moodle_url('/mod/kanban/view.php', [
                    'id' => $cm->id, 'group' => $groupid, 'cardid' => $card->id,
                ]))->out(false),
            ];
        }
        foreach ($history as $index => $entry) {
            $history[$index]['by'] = $names[$entry['actor']] ?? '';
            $history[$index]['affected'] = $names[$entry['subject']] ?? '';
            $history[$index]['date'] = userdate($entry['time']);
        }
        return [
            'members' => array_values($people), 'tasks' => $tasks, 'history' => $history,
            'finalfiles' => $finalfiles,
            'dashboard' => has_capability('mod/kanban:viewdashboard', $context)
                ? (new \moodle_url('/mod/kanban/dashboard.php', ['id' => $cm->id, 'group' => $groupid]))->out(false) : '',
        ];
    }

    /**
     * Localise workflow states without treating free text as a language key.
     *
     * @param string $state
     */
    private static function state(string $state): string {
        $keys = ['archived' => 'taskarchived', 'review' => 'kb_review', 'completed' => 'kb_done', 'revision' => 'tdrevision',
            'inprogress' => 'workflow_inprogress', 'notstarted' => 'workflow_notstarted'];
        return isset($keys[$state]) ? get_string($keys[$state], 'mod_kanban') : $state;
    }

    /**
     * Merge card history with membership events retained by Moodle.
     *
     * @param \stdClass $cm
     * @param \context $context
     * @param int $groupid
     */
    private static function history($cm, $context, int $groupid): array {
        global $DB;
        $entries = [];
        $rows = $DB->get_records_sql(
            "SELECT h.id, h.userid, h.details, h.action, h.timecreated, c.title
               FROM {kanban_card_history} h JOIN {kanban_cards} c ON c.id = h.cardid
              WHERE c.kanbanid = ? AND c.groupid = ?
           ORDER BY h.timecreated DESC, h.id DESC",
            [$cm->instance, $groupid],
            0,
            100
        );
        foreach ($rows as $row) {
            if (in_array($row->action, ['memberwork_adjust', 'memberwork_quality', 'memberwork_weight'], true)) {
                continue;
            }
            $subject = 0;
            $label = self::state((string)($row->details ?: $row->action));
            if ($row->action === 'memberwork_assigned' && preg_match('/^(.*) → (\d+)$/u', $label, $match)) {
                $label = $match[1] . ' →';
                $subject = (int)$match[2];
            } else if (in_array($row->action, ['memberwork_submitted', 'memberwork_revision', 'memberwork_accepted'], true)) {
                $parts = explode(':', $label, 3);
                $label = get_string($row->action, 'mod_kanban') . ' · ' . ($parts[1] ?? '');
            }
            $entries[] = [
                'time' => $row->timecreated, 'actor' => $row->userid, 'subject' => $subject,
                'label' => $label, 'card' => $row->title,
            ];
        }
        $finals = $DB->get_records('files', [
            'component' => 'mod_kanban', 'contextid' => $context->id, 'filearea' => 'final_submissions', 'itemid' => $groupid,
        ], 'timecreated DESC', 'id,userid,filename,timecreated', 0, 101);
        foreach ($finals as $file) {
            if ($file->filename !== '.') {
                $entries[] = [
                    'time' => $file->timecreated, 'actor' => $file->userid, 'subject' => 0,
                    'label' => get_string('tdfinal', 'mod_kanban') . ' · ' . $file->filename,
                ];
            }
        }
        foreach (get_log_manager()->get_readers('\core\log\sql_reader') as $reader) {
            if ($groupid) {
                $changes = [
                    '\core\event\group_created' => 'tdcreatedgroup',
                    '\core\event\group_updated' => 'tdgroupupdated',
                    '\core\event\group_member_added' => 'tdmember',
                    '\core\event\group_member_removed' => 'tdremoved',
                ];
                [$insql, $params] = $DB->get_in_or_equal(array_keys($changes), SQL_PARAMS_NAMED);
                $events = $reader->get_events_select(
                    "courseid = :course AND objectid = :gid AND eventname $insql",
                    $params + ['course' => $cm->course, 'gid' => $groupid],
                    'timecreated DESC, id DESC',
                    0,
                    100
                );
                foreach ($events as $event) {
                    $entries[] = [
                        'time' => $event->timecreated, 'actor' => $event->userid, 'subject' => (int)$event->relateduserid,
                        'label' => get_string($changes[$event->eventname], 'mod_kanban'),
                    ];
                }
            }
            $managed = board_groups::managed($cm, $groupid);
            $events = $reader->get_events_select(
                'contextid = :ctx AND eventname = :event',
                ['ctx' => $context->id, 'event' => '\mod_kanban\event\team_changed'],
                'timecreated DESC, id DESC',
                0,
                500
            );
            foreach ($events as $event) {
                // Moodle already records membership changes for managed groups.
                if (
                    (int)$event->other['groupid'] !== $groupid
                    || ($managed && $event->other['role'] !== 'leader' && empty($event->other['reason']))
                ) {
                    continue;
                }
                $entries[] = [
                    'time' => $event->timecreated, 'actor' => $event->userid, 'subject' => $event->relateduserid,
                    'label' => get_string('td' . $event->other['role'], 'mod_kanban') .
                        (isset($event->other['reason']) ? ' · ' . $event->other['reason'] : ''),
                ];
            }
            break;
        }
        usort($entries, static fn($a, $b) => $b['time'] <=> $a['time']);
        return array_slice($entries, 0, 100);
    }
}
