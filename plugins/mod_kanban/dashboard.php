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
 * Dashboard implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_kanban\local\{activity_report, board_team, dashboard_stats, workflow_service};

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT); // Course Module ID (cmid).

$cm = get_coursemodule_from_id('kanban', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/kanban:viewdashboard', $context);

// Keep the dashboard readable after a partial Moodle upgrade, and show a clear
// upgrade warning instead of querying a table/field which is not ready yet.
$dbmanager = $DB->get_manager();
$hascontributiontables = true;
foreach (
    [
    'kanban_card_assignees',
    'kanban_card_history',
    'kanban_card_subtasks',
    'kanban_contrib_adjust',
    'kanban_contrib_adjust_history',
    ] as $tablename
) {
    $hascontributiontables = $hascontributiontables && $dbmanager->table_exists(new xmldb_table($tablename));
}
if ($hascontributiontables) {
    // A failed/partial 2026121103 upgrade can leave the old table in place.
    foreach (
        ['status', 'submissioncontent', 'submittedbyid', 'submittedtime', 'reviewedbyid', 'reviewedtime',
            'duedate', 'weight'] as $fieldname
    ) {
        $hascontributiontables = $hascontributiontables && $dbmanager->field_exists(
            new xmldb_table('kanban_card_subtasks'),
            new xmldb_field($fieldname)
        );
    }
}

$PAGE->set_context($context);
$PAGE->set_title(get_string('dashboard', 'mod_kanban') . ' - ' . format_string($kanban->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->requires->css(new moodle_url('/mod/kanban/styles.css', ['v' => '2026122001']));

$now = time();
$report = new activity_report($cm, optional_param('group', 0, PARAM_INT), $now, $hascontributiontables);
$group = $report->group;
$canmanage = has_capability('mod/kanban:managecards', $context);
$tr = static fn($key) => get_string('dash_' . $key, 'mod_kanban');
$totals = $report->total;
$tabs = ['overview', 'groups', 'students', 'review', 'contribution', 'files'];
$tab = optional_param('section', 'overview', PARAM_ALPHA);
if (!in_array($tab, array_merge($tabs, ['tasks']), true)) {
    $tab = 'overview';
}
$filter = optional_param('filter', '', PARAM_ALPHA);
$query = trim(optional_param('q', '', PARAM_TEXT));
$student = optional_param('student', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$export = optional_param('export', '', PARAM_ALPHA);
$base = ['id' => $id, 'group' => $group];
$current = $base + ['section' => $tab, 'filter' => $filter, 'q' => $query, 'student' => $student];
$path = '/mod/kanban/dashboard.php';
$PAGE->set_url($path, $current + ['page' => $page]);
$burn = \mod_kanban\local\burndown::class;
if (data_submitted() && optional_param('saveplan', 0, PARAM_BOOL)) {
    require_sesskey();
    $back = new moodle_url($path, $base, 'kb-burndown');
    try {
        $burn::start(
            $cm,
            $report,
            required_param('planend', PARAM_RAW_TRIMMED),
            required_param('planned', PARAM_INT),
            required_param('previous', PARAM_INT)
        );
    } catch (moodle_exception $e) {
        redirect($back, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($back, get_string('burn_saved', 'mod_kanban'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$url = static fn($section, $filter = '', $extra = []) =>
    (new moodle_url($path, $extra + $base + ['section' => $section, 'filter' => $filter]))->out(false);
$board = static fn($gid, $extra = []) =>
    (new moodle_url('/mod/kanban/view.php', $extra + ['id' => $id, 'group' => $gid]))->out(false);
$teamurl = static fn($gid, $details = false) =>
    (new moodle_url('/mod/kanban/team.php', ['id' => $id, 'groupid' => $gid, 'details' => (int)$details]))->out(false);
$reviewable = static fn($card) => $canmanage && $hascontributiontables && $card->workflow_state === 'review'
    && (int)$card->submittedby > 0 && (int)$card->submittedby !== (int)$USER->id;
if (data_submitted() && optional_param('decision', '', PARAM_ALPHA)) {
    require_sesskey();
    require_capability('mod/kanban:managecards', $context);
    $cid = required_param('cardid', PARAM_INT);
    $decision = required_param('decision', PARAM_ALPHA);
    $modified = required_param('modified', PARAM_INT);
    $back = new moodle_url($path, $current + ['page' => $page]);
    foreach ($report->work as $item) {
        $card = $item['card'];
        if (
            !$item['sid'] && (int)$card->id === $cid && $reviewable($card) && $modified === (int)$card->timemodified
                && in_array($decision, ['completed', 'revision'], true)
        ) {
            try {
                workflow_service::apply_transition(
                    $card,
                    $kanban,
                    $cm,
                    $context,
                    $decision,
                    $modified,
                    optional_param('comment', '', PARAM_TEXT)
                );
            } catch (moodle_exception $e) {
                redirect($back, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
            }
            redirect($back);
        }
    }
    redirect($back, get_string('error_conflict', 'mod_kanban'), null, \core\output\notification::NOTIFY_WARNING);
}

$date = static fn($time) => $time ? userdate($time, '%d/%m/%Y %H:%M') : '—';
$ratio = [dashboard_stats::class, 'ratio'];
$asof = $date($now) . ' · ' . \core_date::get_user_timezone();
$data = [
    'id' => $id, 'group' => $group, 'section' => $tab, 'query' => $query, 'student' => $student,
    'asof' => $asof, 'deadline' => $date($kanban->boarddeadline ?? 0),
    'refresh' => $PAGE->url->out(false), 'clear' => $url($tab, '', ['group' => 0]),
    'contributiontablesmissing' => !$hascontributiontables, 'totalcards' => $totals['tasks'],
    'overview' => $tab === 'overview', 'search' => $tab === 'students',
    'post' => $PAGE->url->out(false), 'sesskey' => sesskey(), 'page' => $page,
];
if ($report->groups) {
    if (has_capability('moodle/site:accessallgroups', $context)) {
        $data['options'][] = ['value' => 0, 'label' => get_string('kb_allgroups', 'mod_kanban'), 'active' => !$group];
    }
    foreach ($report->groups as $gid => $record) {
        $data['options'][] = ['value' => $gid, 'label' => $record->name, 'active' => $gid == $group];
    }
    $data['grouped'] = true;
}
foreach ($tabs as $key) {
    if ($key !== 'contribution' || $report->evidence) {
        $data['tabs'][] = ['label' => $tr($key), 'url' => $url($key), 'active' => $tab === $key];
    }
}
$realteams = $report->teams;
unset($realteams[0]);
foreach (
    [
    ['groups', count($realteams), 'groups', '', 'users'],
    ['students', count($report->students), 'students', '', 'graduation-cap'],
    ['tasks', $totals['tasks'], 'tasks', '', 'tasks'],
    ['done', $ratio($totals['done'], $totals['tasks']), 'tasks', 'done', 'check-circle'],
    ['review', $totals['review'] + $totals['waiting'], 'review', '', 'clock-o',
        $tr('tasks') . ' ' . $totals['review'] . ' · ' . $tr('subs') . ' ' . $totals['waiting']],
    ['overdue', $totals['overdue'], 'tasks', 'overdue', 'exclamation-triangle',
        $tr('subs') . ' ' . $totals['sublate']],
    ] as $metric
) {
    [$key, $value, $section, $type, $icon] = $metric;
    $data['metrics'][] = ['label' => $tr($key), 'value' => $value, 'url' => $url($section, $type),
        'icon' => $icon, 'key' => $key, 'hint' => $metric[5] ?? ''];
}
$choices = [
    'students' => ['nogroup', 'idle', 'overdue', 'noresult', 'silent', 'leader'],
    'review' => ['tasks', 'subs', 'long', 'late', 'again'],
    'tasks' => ['done', 'overdue', 'soon', 'subs', 'sublate', 'work', 'revision', 'late'],
];
foreach ($choices[$tab] ?? [] as $choice) {
    $data['filters'][] = ['value' => $choice, 'label' => $tr($choice), 'active' => $filter === $choice];
}
$data['hasfilters'] = !empty($data['filters']);
if ($tab === 'overview' && $dbmanager->table_exists('kanban_burndown')) {
    $data['burn'] = $burn::view($cm, $kanban, $report, $now);
}
if ($tab === 'tasks' && $student && isset($report->students[$student])) {
    $person = $report->students[$student];
    $data['profile'] = [
        'fullname' => $person['name'], 'leader' => $person['leader'],
        'groups' => implode(', ', $person['groups']) ?: ($report->grouped ? $tr('nogroup') : '—'),
        'lastseen' => $person['active'] ? $date($person['active']) : $tr('noactivity'),
        'tasks' => $ratio($person['done'], $person['tasks']),
        'subtasks' => $ratio($person['accepted'], $person['subs']),
        'waiting' => $person['review'] + $person['waiting'],
        'late' => $person['overdue'] + $person['sublate'],
        'back' => $url('students'),
    ];
    if (!$export) {
        foreach ($report->adjustments($student) as $change) {
            $data['changes'][] = $change + ['when' => $date($change['time']),
                'evidenceurl' => $board($change['gid'], ['cardid' => $change['cid'], 'tab' => 'contribution'])];
        }
        $data['haschanges'] = !empty($data['changes']);
    }
}
$rows = $alerts = $csvrows = [];
$alert = static function ($rank, $name, $reason, $href) use (&$alerts) {
    $alerts[] = ['rank' => $rank, 'name' => $name, 'reason' => $reason, 'url' => $href];
};
$add = static function (array $values, string $href = '', array $extra = []) use (&$rows) {
    $cells = [];
    foreach ($values as $value) {
        $cells[] = ['value' => $value, 'href' => !$cells ? $href : ''];
    }
    $rows[] = ['cells' => $cells] + $extra;
};
$label = static fn($state) => in_array($state, ['notstarted', 'inprogress', 'completed'], true)
    ? get_string('workflow_' . $state, 'mod_kanban') : $tr($state);
$end = 0;
foreach ($totals['states'] as $state => $count) {
    $end += $count;
    $data['distribution'][] = ['key' => $state, 'label' => $label($state), 'count' => $count,
        'end' => round(100 * $end / max(1, $totals['tasks']), 3)];
}
$data['subprogress'] = $ratio($totals['accepted'], $totals['subs']);
$data['weighted'] = $totals['weighted'] ? $ratio($totals['earned'], $totals['weight']) : '—';
$points = [];
$startday = strtotime(array_key_first($report->events) ?? 'today');
$endday = strtotime(array_key_last($report->events) ?? 'today');
foreach ($report->events as $day => [$done, $total]) {
    $x = round(600 * (strtotime($day) - $startday) / max(1, $endday - $startday), 2);
    $points[] = $x . ',' . round(120 - 120 * $done / $total, 2);
    $data['history'][] = ['day' => $day, 'done' => $done, 'total' => $total];
}
if (count($points) > 1) {
    $data['line'] = implode(' ', $points);
    $data['startday'] = array_key_first($report->events);
    $data['endday'] = array_key_last($report->events);
}
$headers = [$tr('groups'), $tr('leader'), $tr('size'), $tr('done'), $tr('subs'), $tr('weight'),
    $tr('review'), $tr('overdue'), $tr('sublate')];
foreach ($report->teams as $gid => $t) {
    $name = $t['name'];
    $params = ['group' => $gid];
    $progress = $ratio($t['done'], $t['tasks']);
    $segments = [];
    foreach ($t['states'] as $state => $count) {
        $segments[] = ['key' => $state, 'label' => $label($state), 'count' => $count];
    }
    $data['grouphealth'][] = ['name' => $name, 'segments' => $segments, 'progress' => $progress,
        'url' => $url('tasks', '', $params)];
    if ($t['overdue']) {
        $alert(1 - $t['overdue'] / $t['tasks'], $name, $tr('overdue') . ' ' . $ratio($t['overdue'], $t['tasks'])
            . ' · ' . $tr('oldest') . ' ' . format_time($t['oldest']), $url('tasks', 'overdue', $params));
    }
    if ($t['sublate']) {
        $alert(1, $name, $tr('sublate') . ' ' . $t['sublate'], $url('tasks', 'sublate', $params));
    }
    if ($gid && !$t['leader']) {
        $alert(3, $name, $tr('noleader'), $canmanage ? $teamurl($gid) : $board($gid));
    }
    if (!$t['tasks']) {
        $alert(5, $name, $tr('none'), $board($gid));
    }
    if ($tab === 'groups' && $gid) {
        $add(
            [$name, $t['leader'] ?: $tr('noleader'), $t['size'] . ($t['limit'] ? '/' . $t['limit'] : ''),
            $progress, $ratio($t['accepted'], $t['subs']), $t['weighted'] ? $ratio($t['earned'], $t['weight']) : '—',
            $t['review'] + $t['waiting'], $t['overdue'], $t['sublate']],
            $board($gid),
            ['detail' => $canmanage ? $teamurl($gid, true) : '']
        );
    }
}
$counts = ['nogroup' => 0, 'idle' => 0];
if ($tab === 'students') {
    $headers = [$tr('students'), $tr('groups'), $tr('done'), $tr('subs'), $tr('review'), $tr('overdue'), $tr('active')];
}
foreach ($report->students as $uid => $s) {
    $flags = [
        'nogroup' => $report->grouped && !$s['groups'], 'idle' => !$s['tasks'] && !$s['subs'],
        'overdue' => $s['overdue'] + $s['sublate'], 'noresult' => !$s['done'] && !$s['accepted'],
        'silent' => $s['active'] < $now - max(1, (int)($kanban->contrib_silent_days ?? 7)) * DAYSECS,
        'leader' => $s['leader'],
    ];
    foreach (array_keys($counts) as $key) {
        $counts[$key] += (int)$flags[$key];
    }
    if (
        $tab !== 'students' || ($filter && empty($flags[$filter])) ||
            ($query !== '' &&
                core_text::strpos(core_text::strtolower($s['name'] . ' #' . $uid), core_text::strtolower($query)) === false)
    ) {
        continue;
    }
    $add(
        [$s['name'] . ' #' . $uid . ($s['leader'] ? ' · ' . $tr('leader') : ''),
        implode(', ', $s['groups']) ?: ($report->grouped ? $tr('nogroup') : '—'),
        $ratio($s['done'], $s['tasks']), $ratio($s['accepted'], $s['subs']),
        $s['review'] + $s['waiting'], $flags['overdue'], $s['active'] ? $date($s['active']) : $tr('noactivity')],
        $url('tasks', 'work', ['student' => $uid])
    );
}
foreach ($counts as $key => $count) {
    if ($count) {
        $alert(4, $tr('students'), $tr($key) . ' · ' . $count, $url('students', $key));
    }
}
if (in_array($tab, ['tasks', 'review'], true)) {
    $headers = [$tr('tasks'), $tr('groups'), get_string('dashboard_th_assignees', 'mod_kanban'),
        get_string('dashboard_th_status', 'mod_kanban'), get_string('dashboard_th_duedate', 'mod_kanban'),
        $tr('submittedat'), $tr('timing'), $tab === 'review' ? $tr('waiting') : $tr('overdue')];
}
$waiting = $soon = [];
foreach ($report->work as $item) {
    $card = $item['card'];
    $gid = (int)$card->groupid;
    $sid = $item['sid'];
    $state = $item['state'];
    $pending = in_array($state, ['review', 'submitted'], true);
    $age = $pending && $item['submitted'] ? max(0, $now - $item['submitted']) : 0;
    $near = !$sid && in_array($state, ['notstarted', 'inprogress'], true)
        && $item['due'] >= $now && $item['due'] <= $now + 48 * HOURSECS;
    $link = $board($gid, ['cardid' => $card->id, 'subtaskid' => $sid, 'tab' => $sid ? 'contribution' : '']);
    if ($near) {
        $soon[$gid] = ($soon[$gid] ?? 0) + 1;
    }
    if ($pending) {
        if ($age > 48 * HOURSECS) {
            $waiting[$gid] = ($waiting[$gid] ?? 0) + 1;
        }
        if (count($data['preview'] ?? []) < 5) {
            $data['preview'][] = ['title' => $item['title'], 'url' => $link, 'groupname' => $report->teams[$gid]['name']];
        }
    }
    if (
        ($tab !== 'tasks' && $tab !== 'review') || ($tab === 'review' && !$pending)
            || ($student && !isset($item['people'][$student]))
    ) {
        continue;
    }
    $matches = match ($filter) {
        'done' => !$sid && $state === 'completed',
        'overdue' => !$sid && $item['overdue'],
        'sublate' => $sid && $item['overdue'],
        'soon' => $near,
        'long' => $age > 48 * HOURSECS,
        'again' => $item['attempts'] > 1,
        'revision' => $state === 'revision',
        'late' => $item['timing'] === 'late',
        'tasks' => !$sid,
        'subs' => (bool)$sid,
        'work' => true,
        default => !$sid || $tab === 'review',
    };
    if (!$matches) {
        continue;
    }
    $extra = ['cid' => $sid ? 0 : $card->id];
    if (!$sid && $pending && preg_match('~^https?://~i', $card->submission_url ?? '')) {
        $extra['submissionurl'] = clean_param($card->submission_url, PARAM_URL);
    }
    if (!$sid && $tab === 'review' && $reviewable($card)) {
        $extra += ['decide' => true, 'modified' => $card->timemodified];
    }
    $add(
        [($sid ? $card->title . ' → ' : '') . $item['title'], $report->teams[$gid]['name'],
        implode(', ', $item['people']) ?: '—', $label($state), $item['due'] ? $date($item['due']) : $tr('nodue'),
        $date($item['submitted']), $item['submitted'] ? $tr($item['timing']) : '—',
        $tab === 'review' ? ($age ? format_time($age) : '—') : ($item['overdue'] ? format_time($now - $item['due']) : '—')],
        $link,
        $extra
    );
}
foreach (['soon' => $soon, 'long' => $waiting] as $key => $bygroup) {
    foreach ($bygroup as $gid => $count) {
        $alert(
            $key === 'soon' ? 1 : 2,
            $report->teams[$gid]['name'],
            $tr($key) . ' · ' . $count,
            $url($key === 'soon' ? 'tasks' : 'review', $key, ['group' => $gid])
        );
    }
}
if ($report->evidence) {
    $data['csvurl'] = $url('contribution', '', ['export' => 'csv', 'sesskey' => sesskey()]);
}
if ($tab === 'contribution' || $export === 'csv') {
    if (!$report->evidence) {
        throw new moodle_exception('dash_blocked', 'mod_kanban');
    }
    $data['note'] = $tr('method');
    $headers = [$tr('students'), $tr('groups'), $tr('tasks'), $tr('subs'), $tr('first'), $tr('weight'), $tr('share'),
        $tr('manual'), $tr('active')];
    foreach ($report->members as $gid => $members) {
        $team = $report->teams[$gid];
        $sum = array_sum(array_column($members, 'score'));
        foreach ($members as $uid => $s) {
            $manual = $sum && $s['manual'] ? round($s['score'] * 100 / $sum, 1) : '';
            $share = dashboard_stats::share($s, $team);
            $name = $report->students[$uid]['name'];
            $sub = $s['accepted'] . '/' . $s['subs'];
            $add(
                [$name . ' #' . $uid, $team['name'], $s['tasks'], $sub,
                $ratio($s['ontime'], $s['known']), $team['weighted'] ? $s['earned'] : '—',
                $share, $manual === '' ? '—' : $manual, $date($s['active'])],
                $url('tasks', 'work', ['student' => $uid, 'group' => $gid])
            );
            $csvrows[] = ['name' => $name, 'group' => $team['name'], 'percent' => $manual,
                'hasadjusted' => $s['manual'], 'cards' => $s['tasks'], 'subtasks' => $sub, 'submitted' => $s['submitted'],
                'needsrevision' => $s['revision'], 'manualcards' => $s['manual'], 'lastactive' => $date($s['active'])];
        }
    }
}
if ($tab === 'files') {
    $linked = !empty($kanban->assignmentid);
    $data['note'] = $tr('official') . ' · ' . ($linked ? 'Assignment' : 'Kanban');
    $headers = [$tr('groups'), $tr('done'), $linked ? $tr('internal') : 'Kanban', $tr('submittedat')];
    $files = [];
    if (has_capability('mod/kanban:view', $context)) {
        foreach (
            get_file_storage()->get_area_files(
                $context->id,
                'mod_kanban',
                'final_submissions',
                $group ?: false,
                'timemodified DESC',
                false
            ) as $file
        ) {
            $files[$file->get_itemid()][] = $file;
        }
    }
    foreach ($report->teams as $gid => $t) {
        $progress = $ratio($t['done'], $t['tasks']);
        if (empty($files[$gid])) {
            $add([$t['name'], $progress, $tr('missing'), '—'], $board($gid));
        }
        foreach ($files[$gid] ?? [] as $file) {
            $fileurl = moodle_url::make_pluginfile_url(
                $context->id,
                'mod_kanban',
                'final_submissions',
                $gid,
                $file->get_filepath(),
                $file->get_filename()
            );
            $add([$t['name'], $progress, $file->get_filename(), $date($file->get_timemodified())], $fileurl->out(false));
        }
    }
    if ($linked) {
        $assignment = kanban_get_linked_assignment_progress($kanban, $cm, $group);
        if (($assignment['state'] ?? '') !== 'ready') {
            $data['assignmentmessage'] = get_string([
                'nopermission' => 'assignment_no_permission', 'blindmarking' => 'assignment_blind_marking',
                'selectgroup' => 'assignment_select_group',
            ][$assignment['state'] ?? ''] ?? 'assignment_unavailable', 'mod_kanban');
        } else {
            $data['assignmentname'] = $assignment['name'];
            $data['assignmenturl'] = $assignment['url'];
            foreach ($assignment['rows'] as $row) {
                if (!isset($report->students[$row['userid']])) {
                    continue;
                }
                $status = $row['status'];
                if ($row['submitted'] && $row['due']) {
                    $status .= ' · ' . $tr(dashboard_stats::timing($row['submitted'], $row['due']));
                }
                $data['assignmentrows'][] = ['name' => $row['name'] . ' #' . $row['userid'], 'status' => $status,
                    'gradeurl' => $row['url'], 'mode' => $row['team'] ? ($row['groupname'] ?: $tr('unknown')) : $tr('individual'),
                    'attempt' => $row['attempt'] ?: '—',
                    'due' => $date($row['due']), 'time' => $date($row['submitted']),
                    'grade' => $row['hasgrade'] ? $row['grade'] : $tr('nograde')];
            }
        }
    }
}
usort($alerts, static fn($a, $b) => $a['rank'] <=> $b['rank']);
$data['alerts'] = array_slice($alerts, 0, 5);
$data['morealerts'] = array_slice($alerts, 5);
$data['hasmore'] = !empty($data['morealerts']);
$data['count'] = count($rows);
$data['title'] = $tr($tab);
$data['headers'] = $headers;
$data['actions'] = $tab === 'review' || ($tab === 'groups' && $canmanage);
$data['rows'] = array_slice($rows, $page * 30, 30);
if ($tab === 'review' && !$export) {
    $reviewids = array_filter(array_column($data['rows'], 'cid'));
    if ($reviewids && has_capability('mod/kanban:view', $context)) {
        [$sql, $params] = $DB->get_in_or_equal($reviewids);
        $files = $DB->get_records_select(
            'files',
            "contextid = ? AND component = ? AND filearea = ?
            AND filename <> '.' AND itemid $sql",
            array_merge([$context->id, 'mod_kanban', 'submission_files'], $params),
            'filename',
            'id,itemid,filepath,filename'
        );
        $links = [];
        foreach ($files as $file) {
            $links[$file->itemid][] = ['filename' => $file->filename, 'fileurl' => moodle_url::make_pluginfile_url(
                $context->id,
                'mod_kanban',
                'submission_files',
                $file->itemid,
                $file->filepath,
                $file->filename
            )->out(false)];
        }
        foreach ($data['rows'] as &$reviewrow) {
            $reviewrow['files'] = $links[$reviewrow['cid']] ?? [];
        }
        unset($reviewrow);
    }
}
$data['paging'] = $OUTPUT->paging_bar(count($rows), $page, 30, new moodle_url($path, $current));
if ($export) {
    require_sesskey();
    if ($export === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="kanban-contribution-' . $kanban->id . '.csv"');
        echo kanban_build_contribution_csv($csvrows);
        exit;
    }
    if (in_array($export, ['excel', 'pdf', 'tablecsv'], true) && $tab !== 'overview') {
        $records = [];
        foreach ([$kanban->name . ' · ' . $tr($tab) . ' · ' . $asof, $tr('formula'), $data['note'] ?? ''] as $line) {
            if ($line !== '') {
                $records[] = array_pad([kanban_csv_safe_cell($line)], count($headers), '');
            }
        }
        foreach ($rows as $row) {
            $records[] = array_map('kanban_csv_safe_cell', array_column($row['cells'], 'value'));
        }
        if (!empty($data['assignmentrows'])) {
            $headers = array_merge($headers, ['', '', '']);
            foreach ($records as &$record) {
                $record = array_pad($record, 7, '');
            }
            unset($record);
            $records[] = [$tr('students'), 'Assignment', get_string('assignment_submission_status', 'mod_kanban'),
                $tr('attempt'), get_string('dashboard_th_duedate', 'mod_kanban'), $tr('submittedat'),
                get_string('assignment_grade', 'mod_kanban')];
            foreach ($data['assignmentrows'] as $row) {
                $records[] = array_map('kanban_csv_safe_cell', [$row['name'], $row['mode'], $row['status'],
                    $row['attempt'], $row['due'], $row['time'], $row['grade']]);
            }
        }
        \core\dataformat::download_data(
            'kanban-' . $id . '-' . $tab,
            $export === 'tablecsv' ? 'csv' : $export,
            $headers,
            $records,
            static fn($row, $html) => $html ? array_map('s', $row) : $row
        );
        exit;
    }
}
foreach (['tablecsv' => 'CSV', 'excel' => 'Excel', 'pdf' => 'PDF'] as $format => $name) {
    $data['exports'][] = ['label' => $name, 'url' => (new moodle_url(
        $path,
        $current + ['export' => $format, 'sesskey' => sesskey()]
    ))->out(false)];
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_kanban/navigation', board_team::navigation($cm, $group) + [
    'kanbanname' => format_string($kanban->name), 'cmid' => $cm->id, 'dashboardactive' => true,
    'teacher_dashboard_url' => (new moodle_url('/mod/kanban/teacher_dashboard.php'))->out(false),
    'can_view_dashboard' => true, 'dashboard_url' => (new moodle_url($path, $base))->out(false), 'boardgroup' => $group,
]);
echo $OUTPUT->render_from_template('mod_kanban/dashboard', $data);
echo $OUTPUT->footer();
