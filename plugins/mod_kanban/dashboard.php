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
    foreach (['status', 'submissioncontent', 'submittedbyid', 'submittedtime', 'reviewedbyid', 'reviewedtime'] as $fieldname) {
        $hascontributiontables = $hascontributiontables && $dbmanager->field_exists(
            new xmldb_table('kanban_card_subtasks'),
            new xmldb_field($fieldname)
        );
    }
}

$PAGE->set_url('/mod/kanban/dashboard.php', ['id' => $cm->id]);
$PAGE->set_title(get_string('dashboard', 'mod_kanban') . ' - ' . format_string($kanban->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->requires->css(new moodle_url('/mod/kanban/styles.css', ['v' => '2026121800']));

$requestedgroup = optional_param('group', 0, PARAM_INT);
$scope = \mod_kanban\local\contribution\ledger::groups($cm);
$groupfilter = $requestedgroup;
if ($groupfilter && !isset($scope[$groupfilter])) {
    throw new moodle_exception('teamdenied', 'mod_kanban');
}
if ($groupfilter) {
    $scope = [$groupfilter => $scope[$groupfilter]];
} else if (count($scope) === 1) {
    $groupfilter = (int)array_key_first($scope);
}
$assignmentprogress = $scope && ($groupfilter || !groups_get_activity_groupmode($cm))
    ? kanban_get_linked_assignment_progress($kanban, $cm, $groupfilter) : null;
$allcards = [];
if ($scope) {
    [$inscope, $args] = $DB->get_in_or_equal(array_keys($scope));
    $allcards = $DB->get_records_sql(
        "SELECT * FROM {kanban_cards}
        WHERE kanbanid = ? AND groupid $inscope AND workflow_state <> 'archived' ORDER BY sortorder",
        array_merge([$kanban->id], $args)
    );
}
$drill = static function (string $focus, int $group, int $member = -1) use ($cm): string {
    return (new moodle_url('/mod/kanban/dashboard.php', [
        'id' => $cm->id, 'group' => $group, 'focus' => $focus, 'member' => $member,
    ], 'kb-results'))->out(false);
};
$focus = optional_param('focus', '', PARAM_ALPHA);
$member = optional_param('member', -1, PARAM_INT);
$results = [];
$totalcards = count($allcards);

// 2. Cột và cột Done (cột cuối cùng).
$columns = $DB->get_records('kanban_columns', ['kanbanid' => $kanban->id], 'sortorder ASC');
$donecolumn = end($columns);
foreach ($columns as $candidate) {
    if ($candidate->statekey === 'completed') {
        $donecolumn = $candidate;
        break;
    }
}
$donecolumnid = $donecolumn ? (int)$donecolumn->id : 0;

$now = time();
$donecount = 0;
$reviewcount = 0;
$inprogresscount = 0;
$overduecount = 0;
$duesooncount = 0;
$columncounts = [];
foreach ($columns as $col) {
    $columncounts[$col->id] = ['title' => format_string($col->title), 'count' => 0];
}
$chartstates = [];
$workflowcounts = ['notstarted' => 0, 'inprogress' => 0, 'review' => 0, 'completed' => 0];

// Batch all assignees and evidence for stable dashboard query counts.
$userstats = [];
$overduelist = [];
$reviewlist = [];
$cardids = array_keys($allcards);
$assigneesbycard = [];
if ($cardids && $hascontributiontables) {
    [$cardinsql, $cardinparams] = $DB->get_in_or_equal($cardids, SQL_PARAMS_NAMED, 'dashcard');
    foreach ($DB->get_records_select('kanban_card_assignees', "cardid $cardinsql", $cardinparams) as $row) {
        $assigneesbycard[(int)$row->cardid][] = (int)$row->userid;
    }
}

foreach ($allcards as $card) {
    $workflowstate = $card->workflow_state ?? '';
    if ($workflowstate === 'revision') {
        $workflowstate = 'inprogress';
    }
    if (isset($columncounts[$card->columnid])) {
        $columncounts[$card->columnid]['count']++;
    }
    $chartstate = in_array($workflowstate, array_keys($workflowcounts), true) ? $workflowstate : '';
    if ($chartstate === '') {
        $columnstate = $columns[$card->columnid]->statekey ?? '';
        if (isset($workflowcounts[$columnstate])) {
            $chartstate = $columnstate;
        } else if ($donecolumnid && (int)$card->columnid === $donecolumnid) {
            $chartstate = 'completed';
        } else {
            $chartstate = 'notstarted';
        }
    }
    $isdone = $chartstate === 'completed';
    $isreview = $chartstate === 'review';
    $workflowcounts[$chartstate]++;
    $chartstates[$card->id] = $chartstate;
    if ($isdone) {
        $donecount++;
    } else if ($isreview) {
        $reviewcount++;
        $reviewlist[] = $card;
    } else {
        if ($workflowstate === 'inprogress') {
            $inprogresscount++;
        }
        if (!empty($card->duedate) && (int)$card->duedate < $now) {
            $overduecount++;
        } else if (!empty($card->duedate) && (int)$card->duedate <= ($now + 48 * HOURSECS)) {
            $duesooncount++;
        }
    }

    $assigneeids = $assigneesbycard[(int)$card->id] ?? [];
    if (!$assigneeids && !empty($card->assigned_to)) {
        $assigneeids = [(int)$card->assigned_to];
    }
    if (empty($assigneeids)) {
        $assigneeids = [0];
    }
    $urgency = \mod_kanban\local\contribution\ledger::due_state($chartstate, (int)$card->duedate, $now);
    if (
        $focus && ($focus === 'all' || $focus === $chartstate || $focus === $urgency) &&
            ($member === -1 || in_array($member, $assigneeids))
    ) {
        $results[] = ['name' => $scope[$card->groupid] . ' · ' . $card->title,
            'url' => \mod_kanban\local\contribution\ledger::link($cm->id, $card->groupid, $card->id)];
    }
    foreach ($assigneeids as $uid) {
        $uid = (int)$uid;
        if (!isset($userstats[$uid])) {
            $userstats[$uid] = ['name' => '', 'total' => 0, 'done' => 0, 'review' => 0, 'overdue' => 0];
        }
        $userstats[$uid]['total']++;
        if ($isdone) {
            $userstats[$uid]['done']++;
        } else if ($isreview) {
            $userstats[$uid]['review']++;
        } else if (!empty($card->duedate) && (int)$card->duedate < $now) {
            $userstats[$uid]['overdue']++;
        }
    }

    if (!$isdone && !$isreview && !empty($card->duedate) && (int)$card->duedate <= ($now + 48 * HOURSECS)) {
        $overduelist[] = $card;
    }
}
$dashboarduserids = array_filter(array_keys($userstats));
if ($dashboarduserids) {
    [$uinsql, $uinparams] = $DB->get_in_or_equal($dashboarduserids, SQL_PARAMS_NAMED, 'dashuser');
    $dashboardusers = $DB->get_records_select(
        'user',
        "id $uinsql",
        $uinparams,
        '',
        implode(',', \core_user\fields::for_userpic()->get_required_fields())
    );
    foreach ($dashboardusers as $user) {
        $userstats[$user->id]['name'] = fullname($user);
        $userstats[$user->id]['avatar'] = (new user_picture($user))->get_url($PAGE)->out(false);
    }
}
if (isset($userstats[0])) {
    $userstats[0]['name'] = get_string('dashboard_unassigned', 'mod_kanban');
}
usort($overduelist, function ($a, $b) {
    return ((int)$a->duedate - (int)$b->duedate);
});
usort($reviewlist, function ($a, $b) {
    return ((int)$a->timemodified - (int)$b->timemodified) * -1;
});

// Collect member deliverables and evidence. Time/activity never generate a percentage.
$groupcards = [];
foreach ($allcards as $card) {
    $groupcards[(int)$card->groupid][] = $card;
}
$grouphealth = [];
$schedule = \mod_kanban\local\project_schedule::read($kanban);
$receipts = [];
$cancheck = $hascontributiontables && has_capability('mod/kanban:managecards', $context);
if ($cancheck && !$schedule['assignment'] && $scope) {
    $receipts = array_column(kanban_final_file_rows($cm, $groupfilter), null, 'groupid');
}
$groupcards += array_fill_keys(array_keys($scope), []);
$counters = ['delayed' => 0, 'leaderless' => 0, 'unsent' => 0];
$silentdays = max(1, (int)($kanban->contrib_silent_days ?? 7));
foreach ($groupcards as $gid => $groupcardslist) {
    $grouptotal = count($groupcardslist);
    $segments = array_fill_keys(array_keys($workflowcounts), 0);
    $groupdone = 0;
    $groupoverdue = 0;
    $groupreview = 0;
    $earliest = 0;
    $latest = 0;
    foreach ($groupcardslist as $gc) {
        $segments[$chartstates[$gc->id]]++;
        if ($chartstates[$gc->id] === 'completed') {
            $groupdone++;
        }
        if ($chartstates[$gc->id] === 'review') {
            $groupreview++;
        }
        if (!empty($gc->duedate) && (int)$gc->duedate < $now && !in_array($chartstates[$gc->id], ['completed', 'review'], true)) {
            $groupoverdue++;
        }
        if (!empty($gc->timecreated)) {
            $earliest = !$earliest ? (int)$gc->timecreated : min($earliest, (int)$gc->timecreated);
        }
        if (!empty($gc->duedate)) {
            $latest = max($latest, (int)$gc->duedate);
        }
    }
    $progress = $grouptotal ? (int)round(100 * $groupdone / $grouptotal) : 0;
    $elapsed = ($earliest && $latest > $earliest)
        ? max(0, min(100, (int)round(100 * ($now - $earliest) / ($latest - $earliest)))) : 0;
    $delta = $elapsed - $progress;
    $state = ($groupoverdue || $delta > 25) ? 'late' : ($delta > 10 ? 'risk' : 'ok');
    $missing = $gid && !\mod_kanban\local\task_policy::leader($cm, (object)['groupid' => $gid]);
    $status = '';
    $boardlink = (new moodle_url('/mod/kanban/view.php', ['id' => $cm->id, 'group' => $gid]))->out(false);
    if ($cancheck) {
        $receipt = $receipts[$gid] ?? [];
        if ($schedule['assignment'] || $receipt) {
            $gate = \mod_kanban\local\final_work::gate($kanban, $gid, $schedule, $now);
            if ($schedule['assignment']) {
                $dest = \mod_kanban\local\final_work::destination($kanban, $cm, $gid, $gate);
                $status = $dest['status'] ?? $dest['issue'];
            } else {
                $status = \mod_kanban\local\final_work::status($gate, $receipt['latest'] ?? [], !empty($receipt['files']));
            }
        } else {
            $status = 'final_group_pending';
        }
    }
    $flags = ['delayed' => $state === 'late', 'leaderless' => $missing,
        'unsent' => in_array($status, ['final_group_pending', 'assignunconfirmed'], true)];
    foreach ($flags as $key => $flag) {
        if ($flag) {
            $counters[$key]++;
            if ($focus === $key) {
                $results[] = ['name' => $scope[$gid], 'url' => $boardlink];
            }
        }
    }
    $grouphealth[] = [
        'name' => $scope[$gid], 'missing' => $missing, 'boardlink' => $boardlink,
        'groupurl' => $drill('all', $gid), 'receipt' => $status ? get_string($status, 'mod_kanban') : '',
        'progress' => $progress,
        'segments' => array_map(static function ($key) use ($segments) {
            return ['key' => $key, 'count' => $segments[$key],
                'label' => get_string('workflow_' . $key, 'mod_kanban')];
        }, array_reverse(array_keys($segments))),
        'chartpercent' => $progress,
        'cards' => $grouptotal, 'done' => $groupdone, 'review' => $groupreview, 'overdue' => $groupoverdue, 'state' => $state,
        'healthclass' => $state === 'late' ? 'bg-danger' : ($state === 'risk' ? 'bg-warning text-dark' : 'bg-success'),
        'healthlabel' => $state === 'late' ? 'Trễ' : ($state === 'risk' ? 'Có rủi ro' : 'Đúng tiến độ'),
    ];
}

// Tính tỷ lệ hoàn thành (%).
$progresspercent = ($totalcards > 0) ? round(($donecount / $totalcards) * 100) : 0;

// Sắp xếp bảng thành viên theo tổng số việc giảm dần.
uasort($userstats, function ($a, $b) {
    return ($b['total'] - $a['total']);
});

// 3. Biểu đồ Moodle core (tự ẩn nếu core chưa hỗ trợ).
$columnchart = null;
$progresschart = null;
if (class_exists('\core\chart_bar') && class_exists('\core\chart_pie')) {
    $barseries = new \core\chart_series(
        get_string('dashboard_kpi_total', 'mod_kanban'),
        array_values($workflowcounts)
    );
    $columnchart = new \core\chart_bar();
    $columnchart->set_title(get_string('dashboard_column_dist', 'mod_kanban'));
    $columnchart->set_labels([
        get_string('workflow_notstarted', 'mod_kanban'),
        get_string('workflow_inprogress', 'mod_kanban'),
        get_string('workflow_review', 'mod_kanban'),
        get_string('workflow_completed', 'mod_kanban'),
    ]);
    $columnchart->add_series($barseries);

    $progresschart = new \core\chart_pie();
    $progresschart->set_title(get_string('dashboard_progress_pie', 'mod_kanban'));
    $progresschart->set_doughnut(true);
    $progressseries = new \core\chart_series(
        get_string('progress', 'mod_kanban'),
        [$donecount, $reviewcount, max(0, $totalcards - $donecount - $reviewcount - $overduecount), $overduecount]
    );
    $progressseries->set_colors(['#28a745', '#17a2b8', '#6c757d', '#dc3545']);
    $progresschart->add_series($progressseries);
    $progresschart->set_labels([
        get_string('column_done', 'mod_kanban'),
        get_string('workflow_review', 'mod_kanban'),
        get_string('dashboard_remaining', 'mod_kanban'),
        get_string('dashboard_expired', 'mod_kanban'),
    ]);
}

$distribution = [];
$end = 0;
foreach ($workflowcounts as $key => $count) {
    $end += $count;
    $distribution[] = ['url' => $drill($key, $groupfilter), 'key' => $key, 'count' => $count,
        'label' => get_string('workflow_' . $key, 'mod_kanban'),
        'end' => round(100 * $end / max(1, $totalcards), 4)];
}

$assignmentcontext = [];
if ($assignmentprogress) {
    $assignmentcontext = [
        'title' => get_string('assignment_progress_title', 'mod_kanban'),
        'name' => $assignmentprogress['name'],
        'url' => $assignmentprogress['url'],
        'state' => $assignmentprogress['state'],
        'message' => get_string([
            'selectgroup' => 'assignment_select_group',
            'nopermission' => 'assignment_no_permission',
            'blindmarking' => 'assignment_blind_marking',
        ][$assignmentprogress['state']] ?? 'assignment_unavailable', 'mod_kanban'),
        'selectgroup' => $assignmentprogress['state'] === 'selectgroup',
        'groupselector' => '',
        'rows' => [],
    ];
    if ($assignmentprogress['state'] === 'selectgroup') {
        $assignmentcm = get_coursemodule_from_id(
            'assign',
            $assignmentprogress['groupselectorcmid'],
            0,
            false,
            MUST_EXIST
        );
        ob_start();
        groups_print_activity_menu($assignmentcm, $PAGE->url->out(false));
        $assignmentcontext['groupselector'] = ob_get_clean();
    }
    foreach ($assignmentprogress['rows'] ?? [] as $row) {
        $assignmentcontext['rows'][] = [
            'name' => $row['name'],
            'status' => $row['status'],
            'grade' => $row['hasgrade'] ? $row['grade'] : get_string('g4unavailable', 'mod_kanban'),
            'url' => $row['url'],
        ];
    }
}

$reviewrows = [];
$reviewfiles = [];
if ($reviewlist) {
    $reviewids = array_map(function ($c) {
        return (int)$c->id;
    }, $reviewlist);
    [$reviewinsql, $reviewparams] = $DB->get_in_or_equal($reviewids, SQL_PARAMS_NAMED, 'reviewcard');
    $reviewfiles = get_file_storage()->get_area_files(
        $context->id,
        'mod_kanban',
        'submission_files',
        false,
        'itemid, filename',
        false
    );
}
foreach ($reviewlist as $card) {
    $filecontexts = [];
    foreach ($reviewfiles as $file) {
        if ((int)$file->get_itemid() !== (int)$card->id) {
            continue;
        }
        $filecontexts[] = [
            'url' => moodle_url::make_pluginfile_url(
                $context->id,
                'mod_kanban',
                'submission_files',
                $card->id,
                $file->get_filepath(),
                $file->get_filename(),
                false
            )->out(false),
            'name' => $file->get_filename(),
        ];
    }
    $reviewrows[] = [
        'title' => format_string($card->title),
        'assignees' => kanban_get_card_assignee_names($card->id),
        'submissionurl' => $card->submission_url ?? '',
        'hasurl' => !empty($card->submission_url),
        'hasfiles' => !empty($filecontexts),
        'files' => $filecontexts,
        'updated' => userdate($card->timemodified),
        'reviewurl' => (new moodle_url('/mod/kanban/view.php', [
            'id' => $cm->id,
            'group' => $card->groupid,
            'cardid' => $card->id,
            'ignoregroup' => 1,
        ]))->out(false),
    ];
}

$memberrows = [];
foreach ($userstats as $uid => $stat) {
    foreach (['all', 'completed', 'review', 'late'] as $key) {
        $stat[$key . 'url'] = $drill($key, $groupfilter, (int)$uid);
    }
    $stat['percent'] = $stat['total'] ? round(100 * $stat['done'] / $stat['total']) : 0;
    $stat['overdueclass'] = $stat['overdue'] > 0 ? 'bg-danger' : 'bg-light text-dark';
    $memberrows[] = $stat;
}

$warningrows = [];
foreach ($overduelist as $card) {
    $column = $columns[$card->columnid] ?? null;
    $warningrows[] = [
        'title' => format_string($card->title),
        'status' => $column ? kanban_column_label($column) : '-',
        'assignees' => kanban_get_card_assignee_names($card->id),
        'date' => userdate($card->duedate, '%d/%m/%Y %H:%M'),
        'overdue' => (int)$card->duedate < $now,
    ];
}

$contributionrows = [];
$canreport = $scope && $hascontributiontables && has_capability('mod/kanban:viewcontribution', $context);
$report = new moodle_url('/mod/kanban/report.php', ['id' => $cm->id, 'group' => $groupfilter]);
if ($canreport) {
    $data = \mod_kanban\local\contribution\ledger::load($cm, $kanban, $groupfilter);
    foreach ($data['stats'] as $gid => $members) {
        foreach ($members as $uid => $stat) {
            $contributionrows[] = ['group' => $scope[$gid],
                'name' => $data['names'][$uid] ?? get_string('deleteduser', 'mod_kanban'),
                'personurl' => (new moodle_url($report, ['group' => $gid, 'person' => $uid]))->out(false),
                'percent' => $stat['share'], 'hasadjusted' => $stat['share'] !== null,
                'earned' => $stat['earned'], 'cards' => count($stat['cards']),
                'subtasks' => $stat['done'] . '/' . $stat['count'], 'submitted' => $stat['submitted'],
                'needsrevision' => $stat['revision'], 'revisions' => $stat['returns'],
                'warning' => $stat['count'] && $stat['last'] < $now - $silentdays * DAYSECS
                    ? get_string('g4silent', 'mod_kanban') : '',
                'lastactive' => $stat['last'] ? userdate($stat['last']) : '—'];
        }
    }
}
$metrics = [];
foreach (['all', 'completed', 'review', 'late', 'soon', 'delayed', 'leaderless', 'unsent'] as $key) {
    $metrics[$key . 'url'] = $drill($key, $groupfilter);
}
if (optional_param('export', '', PARAM_ALPHA) === 'csv') {
    require_sesskey();
    require_capability('mod/kanban:viewcontribution', $context);
    $filename = 'kanban-contribution-' . $kanban->id . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo kanban_build_contribution_csv($contributionrows);
    exit;
}

$templatecontext = $metrics + $counters + [
    'reporturl' => $canreport ? $report->out(false) : '', 'cancheck' => $cancheck,
    'focused' => (bool)$focus, 'results' => $results, 'resultcount' => count($results),
    'assignmentprogress' => !empty($assignmentprogress),
    'distribution' => $distribution,
    'donecount' => $donecount,
    'grouphealth' => $grouphealth, 'hasgrouphealth' => !empty($grouphealth),
    'contributiontablesmissing' => !$hascontributiontables,
    'contributionrows' => $contributionrows, 'hascontributionrows' => !empty($contributionrows),
    'csvurl' => (new moodle_url('/mod/kanban/dashboard.php', [
        'id' => $cm->id,
        'group' => max(0, $groupfilter),
        'export' => 'csv',
        'sesskey' => sesskey(),
    ]))->out(false),
    'assignment' => $assignmentcontext,
    'assignmentready' => !empty($assignmentprogress) && $assignmentprogress['state'] === 'ready',
    'assignmentselectgroup' => !empty($assignmentcontext['selectgroup']),
    'assignmentgroupselector' => $assignmentcontext['groupselector'] ?? '',
    'hasassignmentrows' => !empty($assignmentcontext['rows']),
    'assignmentrows' => $assignmentcontext['rows'] ?? [],
    'showcharts' => $columnchart && $progresschart && $totalcards > 0,
    'columnchart' => $columnchart ? $OUTPUT->render($columnchart) : '',
    'progresschart' => $progresschart ? $OUTPUT->render($progresschart) : '',
    'totalcards' => $totalcards,
    'progresspercent' => $progresspercent,
    'overduecount' => $overduecount,
    'duesooncount' => $duesooncount,
    'reviewcount' => $reviewcount,
    'hasreviewrows' => !empty($reviewrows),
    'reviewrows' => $reviewrows,
    'hasmemberrows' => !empty($memberrows),
    'memberrows' => $memberrows,
    'haswarningrows' => !empty($warningrows),
    'warningrows' => $warningrows,
    'strings' => [
        'healthtitle' => 'Sức khỏe nhóm',
        'contributiontitle' => 'Đóng góp thành viên theo nhóm',
        'exportcsv' => 'Xuất CSV',
        'group' => 'Nhóm',
        'thhours' => 'Giờ',
        'thsubtasks' => 'Phần việc thành viên',
        'threvisions' => 'Cần bổ sung',
        'thlastactive' => 'Hoạt động cuối',
        'health_ok' => 'Đúng tiến độ',
        'health_risk' => 'Có rủi ro',
        'health_late' => 'Trễ',
        'assignmenttitle' => get_string('assignment_progress_title', 'mod_kanban'),
        'assignmentview' => get_string('assignment_view_feedback', 'mod_kanban'),
        'linkedassignment' => get_string('linkedassignment', 'mod_kanban'),
        'thmember' => get_string('dashboard_th_member', 'mod_kanban'),
        'submissionstatus' => get_string('assignment_submission_status', 'mod_kanban'),
        'grade' => get_string('assignment_grade', 'mod_kanban'),
        'feedback' => get_string('assignment_feedback', 'mod_kanban'),
        'noparticipants' => get_string('assignment_no_participants', 'mod_kanban'),
        'kpitotal' => get_string('dashboard_kpi_total', 'mod_kanban'),
        'kpiprogress' => get_string('dashboard_kpi_progress', 'mod_kanban'),
        'kpioverdue' => get_string('dashboard_kpi_overdue', 'mod_kanban'),
        'kpiduesoon' => get_string('dashboard_kpi_duesoon', 'mod_kanban'),
        'kpireview' => get_string('dashboard_kpi_review', 'mod_kanban'),
        'reviewtitle' => get_string('dashboard_review_title', 'mod_kanban'),
        'card' => get_string('dashboard_th_card', 'mod_kanban'),
        'assignees' => get_string('dashboard_th_assignees', 'mod_kanban'),
        'submissionurl' => get_string('submissionurl', 'mod_kanban'),
        'submissionfile' => get_string('submissionfile', 'mod_kanban'),
        'updated' => get_string('updatedat', 'mod_kanban'),
        'action' => get_string('dashboard_action', 'mod_kanban'),
        'noreview' => get_string('dashboard_no_review', 'mod_kanban'),
        'opensubmission' => get_string('dashboard_open_submission', 'mod_kanban'),
        'reviewaction' => get_string('dashboard_review_action', 'mod_kanban'),
        'membertitle' => get_string('g4cards', 'mod_kanban'),
        'thtasks' => get_string('dashboard_th_tasks', 'mod_kanban'),
        'thdone' => get_string('dashboard_th_done', 'mod_kanban'),
        'threview' => get_string('dashboard_th_review', 'mod_kanban'),
        'thoverdue' => get_string('dashboard_th_overdue', 'mod_kanban'),
        'thpercent' => get_string('g4completion', 'mod_kanban'),
        'thprogress' => get_string('dashboard_th_progress', 'mod_kanban'),
        'nodata' => get_string('dashboard_nodata', 'mod_kanban'),
        'overduetitle' => get_string('dashboard_overdue_title', 'mod_kanban'),
        'thstatus' => get_string('dashboard_th_status', 'mod_kanban'),
        'thduedate' => get_string('dashboard_th_duedate', 'mod_kanban'),
        'nowarning' => get_string('dashboard_no_warning', 'mod_kanban'),
    ],
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_kanban/navigation', \mod_kanban\local\board_team::navigation($cm, (int)$groupfilter) + [
    'groupmenu' => groups_print_activity_menu($cm, $PAGE->url, true),
    'kanbanname' => format_string($kanban->name), 'cmid' => $cm->id, 'dashboardactive' => true,
    'teacher_dashboard_url' => (new moodle_url('/mod/kanban/teacher_dashboard.php'))->out(),
    'can_view_dashboard' => true,
]);
echo html_writer::link(
    new moodle_url('/mod/kanban/dashboard.php', ['id' => $cm->id]),
    get_string('kb_allgroups', 'mod_kanban'),
    ['class' => 'btn btn-sm btn-outline-secondary kanban-dashboard-all-groups']
);
echo $OUTPUT->render_from_template('mod_kanban/dashboard', $templatecontext);
echo $OUTPUT->footer();
