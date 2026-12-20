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
 * Single, permission-scoped dataset for activity statistics and exports.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_report {
    /** @var array Visible groups indexed by ID */
    public array $groups = [];
    /** @var array Task counters per team */
    public array $teams = [];
    /** @var array Active learners indexed by ID */
    public array $students = [];
    /** @var array Contribution counters per team and learner */
    public array $members = [];
    /** @var array Tasks and subtasks in scope */
    public array $work = [];
    /** @var array Aggregate counters for the current scope */
    public array $total;
    /** @var array Daily task counts reconstructed from history */
    public array $events = [];
    /** @var bool Whether the activity uses groups */
    public bool $grouped;
    /** @var int Selected group ID or zero for the whole board */
    public int $group;
    /** @var bool Whether the viewer can read contribution evidence */
    public bool $evidence;

    /**
     * Reconstruct successive recorded adjustments within this viewer's activity scope.
     */
    public function adjustments(int $userid): array {
        global $DB;
        if (!$this->evidence || !isset($this->students[$userid])) {
            return [];
        }
        $cards = [];
        foreach ($this->work as $item) {
            $card = $item['card'];
            if (!$item['sid'] && isset($this->members[$card->groupid][$userid])) {
                $cards[$card->id] = $card;
            }
        }
        if (!$cards) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($cards));
        $records = $DB->get_records_select(
            'kanban_contrib_adjust_history',
            "userid = ? AND cardid $in",
            array_merge([$userid], $params),
            'timecreated, id'
        );
        if (!$records) {
            return [];
        }
        $authors = $DB->get_records_list(
            'user',
            'id',
            array_unique(array_column($records, 'setby')),
            '',
            'id,firstname,lastname,firstnamephonetic,lastnamephonetic,middlename,alternatename'
        );
        $previous = $changes = [];
        foreach ($records as $entry) {
            $card = $cards[$entry->cardid];
            $changes[] = [
                'cid' => $card->id, 'gid' => $card->groupid, 'title' => $card->title,
                'before' => $previous[$card->id] ?? '—', 'after' => $entry->percent . '%',
                'reason' => $entry->note, 'time' => $entry->timecreated,
                'author' => isset($authors[$entry->setby]) ? fullname($authors[$entry->setby]) : '—',
            ];
            $previous[$card->id] = $entry->percent . '%';
        }
        return array_reverse($changes);
    }

    /**
     * Build statistics from the visible groups and enrolled learners.
     */
    public function __construct($cm, int $requested, int $now, bool $schema) {
        global $DB, $USER;
        $context = \context_module::instance($cm->id);
        require_capability('mod/kanban:viewdashboard', $context);
        $this->evidence = $schema && has_capability('mod/kanban:viewcontribution', $context);
        $this->total = dashboard_stats::blank();
        $this->grouped = (bool)groups_get_activity_groupmode($cm);
        $all = has_capability('moodle/site:accessallgroups', $context);
        $this->groups = $this->grouped ? board_groups::visible($cm, $all ? 0 : $USER->id) : [];
        if ($this->grouped && !$all && !$requested && $this->groups) {
            $requested = (int)array_key_first($this->groups);
        }
        if (
            ($requested && !isset($this->groups[$requested])) ||
                (!$requested && !$all && !kanban_user_has_group_access($cm, 0, $context))
        ) {
            throw new \moodle_exception('teamdenied', 'mod_kanban');
        }
        $this->group = $requested;
        $groups = $requested ? [$requested => $this->groups[$requested]] : $this->groups;
        $scope = ['kanbanid' => $cm->instance];
        $limits = $DB->get_manager()->table_exists('kanban_team_limits')
            ? $DB->get_records_menu('kanban_team_limits', $scope, '', 'groupid,teamlimit') : [];
        $blank = dashboard_stats::blank();
        $team = $blank + ['leader' => '', 'size' => 0, 'limit' => 0];
        foreach ($groups as $gid => $group) {
            $this->teams[$gid] = ['name' => $group->name, 'limit' => $limits[$gid] ?? 0] + $team;
        }
        if (!$requested) {
            $this->teams[0] = ['name' => get_string($this->grouped ? 'final_group_none' : 'kb_board', 'mod_kanban')] + $team;
        }
        $fields = 'u.id,u.firstname,u.lastname,u.firstnamephonetic,u.lastnamephonetic,u.middlename,u.alternatename';
        $users = get_enrolled_users(
            $context,
            'mod/kanban:updateprogress',
            $requested,
            $fields,
            'u.lastname,u.firstname',
            0,
            0,
            true
        );
        foreach (['managecards', 'viewdashboard'] as $cap) {
            $users = array_diff_key($users, get_enrolled_users($context, 'mod/kanban:' . $cap, 0, 'u.id'));
        }
        foreach ($users as $uid => $user) {
            $this->students[$uid] = ['name' => fullname($user), 'groups' => [], 'leader' => false] + $blank;
        }
        if ($groups) {
            foreach ($DB->get_records_list('groups_members', 'groupid', array_keys($groups), '', 'id,groupid,userid') as $row) {
                if (isset($users[$row->userid])) {
                    $this->students[$row->userid]['groups'][$row->groupid] = $groups[$row->groupid]->name;
                    $this->teams[$row->groupid]['size']++;
                }
            }
        }
        foreach ($DB->get_records('kanban_members', $scope + ['student_role' => 'leader']) as $row) {
            $uid = $row->userid;
            if (
                isset($users[$uid], $this->teams[$row->groupid]) &&
                    (!$this->grouped || isset($this->students[$uid]['groups'][$row->groupid]))
            ) {
                $this->students[$uid]['leader'] = true;
                $this->teams[$row->groupid]['leader'] = fullname($users[$uid]);
            }
        }
        foreach ($this->students as $uid => $student) {
            foreach (array_keys($student['groups'] ?: [0 => '']) as $gid) {
                if (isset($this->teams[$gid])) {
                    $this->members[$gid][$uid] = $blank;
                }
            }
        }

        $columns = [];
        foreach ($DB->get_records('kanban_columns', $scope, 'sortorder, id') as $column) {
            $columns[$column->id] = $column->statekey ?? '';
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($this->teams));
        $cards = $DB->get_records_select(
            'kanban_cards',
            "kanbanid = ? AND groupid $in",
            array_merge([$cm->instance], $params),
            'sortorder, id'
        );
        $assignees = $subs = $snapshots = $events = $first = $attempts = [];
        $completehistory = !empty($cards) && $schema;
        if ($cards && $schema) {
            $ids = array_keys($cards);
            foreach ($DB->get_records_list('kanban_card_assignees', 'cardid', $ids) as $row) {
                $assignees[$row->cardid][$row->userid] = true;
            }
            foreach (
                $DB->get_records_list(
                    'kanban_card_subtasks',
                    'cardid',
                    $ids,
                    'id',
                    'id,cardid,title,assigneeid,status,weight,submittedtime,duedate'
                ) as $row
            ) {
                $subs[$row->cardid][$row->id] = $row;
            }
            [$sql, $args] = $DB->get_in_or_equal($ids);
            $history = $DB->get_recordset_select(
                'kanban_card_history',
                "cardid $sql",
                $args,
                'timecreated, id',
                "id,cardid,userid,action,timecreated,CASE WHEN action IN
                    ('submission_due','progress','revision','memberwork_submitted')
                    THEN details ELSE NULL END AS details"
            );
            $completed = 0;
            foreach ($history as $row) {
                $gid = $cards[$row->cardid]->groupid;
                $uid = $row->userid;
                if (isset($this->members[$gid][$uid])) {
                    $this->members[$gid][$uid]['active'] = $this->students[$uid]['active'] = (int)$row->timecreated;
                }
                if ($row->action === 'submission_due' && preg_match('/^(\d+):(\d+):(\d+)$/', $row->details, $m)) {
                    $snapshots[$row->cardid][$m[1]][$m[2]] = (int)$m[3];
                    if (empty($attempts[$row->cardid][$m[1]])) {
                        $first[$row->cardid][$m[1]] = dashboard_stats::timing((int)$m[2], (int)$m[3]);
                    }
                }
                if ($row->action === 'memberwork_submitted' && preg_match('/^(\d+):/', $row->details, $match)) {
                    $attempts[$row->cardid][$match[1]] = 1 + ($attempts[$row->cardid][$match[1]] ?? 0);
                }
                $previous = $events[$row->cardid] ?? '';
                if ($row->action === 'created') {
                    $events[$row->cardid] = 'notstarted';
                } else if (in_array($row->action, ['progress', 'revision'], true)) {
                    if (!isset($events[$row->cardid]) || !in_array($row->details, dashboard_stats::STATES, true)) {
                        $completehistory = false;
                    }
                    $events[$row->cardid] = $row->details;
                } else {
                    continue;
                }
                $day = userdate($row->timecreated, '%Y-%m-%d');
                $completed += (int)($events[$row->cardid] === 'completed') - (int)($previous === 'completed');
                $this->events[$day] = [$completed, count($events)];
            }
            $history->close();
            if ($this->evidence) {
                foreach ($DB->get_records_list('kanban_contrib_adjust', 'cardid', $ids) as $row) {
                    $gid = $cards[$row->cardid]->groupid;
                    if (isset($this->members[$gid][$row->userid])) {
                        $this->members[$gid][$row->userid]['manual']++;
                        $this->members[$gid][$row->userid]['score'] += (float)$row->percent;
                    }
                }
            }
        }
        foreach ($cards as $cid => $card) {
            $gid = (int)$card->groupid;
            $state = dashboard_stats::state($card, $columns, (int)array_key_last($columns));
            $completehistory = $completehistory && ($events[$cid] ?? '') === $state;
            $owners = $assignees[$cid] ?? (!empty($card->assigned_to) ? [$card->assigned_to => true] : []);
            foreach ([0 => $card] + ($subs[$cid] ?? []) as $sid => $item) {
                $sub = (bool)$sid;
                $status = $sub ? $item->status : $state;
                $people = $sub ? [$item->assigneeid => true] : $owners;
                $names = [];
                dashboard_stats::add($this->total, $item, $status, $sub, $now);
                dashboard_stats::add($this->teams[$gid], $item, $status, $sub, $now);
                foreach ($people as $uid => $assigned) {
                    if (!isset($users[$uid])) {
                        continue;
                    }
                    $names[$uid] = $this->students[$uid]['name'];
                    dashboard_stats::add($this->students[$uid], $item, $status, $sub, $now);
                    $this->members[$gid][$uid] ??= $blank;
                    dashboard_stats::add($this->members[$gid][$uid], $item, $status, $sub, $now);
                    if ($sub && in_array($first[$cid][$sid] ?? '', ['ontime', 'late'], true)) {
                        $this->members[$gid][$uid]['known']++;
                        $this->members[$gid][$uid]['ontime'] += (int)($first[$cid][$sid] === 'ontime');
                    }
                }
                $submitted = (int)($item->submittedtime ?? 0);
                $due = (int)($item->duedate ?? 0);
                $this->work[] = [
                    'card' => $card, 'sid' => $sid, 'title' => $item->title, 'people' => $names, 'state' => $status,
                    'due' => $due, 'overdue' => dashboard_stats::overdue($status, $due, $now),
                    'submitted' => $submitted,
                    'attempts' => $sid ? ($attempts[$cid][$sid] ?? 0) : (int)($card->revisioncount ?? 0) + 1,
                    'timing' => dashboard_stats::timing($submitted, $snapshots[$cid][$sid][$submitted] ?? null),
                ];
            }
        }
        if (!$completehistory) {
            $this->events = [];
        }
        if ($this->grouped && empty($this->teams[0]['tasks'])) {
            unset($this->teams[0], $this->members[0]);
        }
    }
}
