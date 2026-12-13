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
$PAGE->requires->css(new moodle_url('/mod/kanban/styles.css', ['v' => '2026111904']));

$requestedgroup = optional_param('group', 0, PARAM_INT);
$canaccessallgroups = has_capability('moodle/site:accessallgroups', $context);
$usergroups = groups_get_user_groups($course->id, $USER->id)[0] ?? [];
$groupfilter = kanban_resolve_dashboard_group($requestedgroup, $usergroups, $canaccessallgroups);
$hasexplicitgroupaccess = $canaccessallgroups || in_array($groupfilter, $usergroups);
$assignmentprogress = kanban_get_linked_assignment_progress($kanban, $cm, $groupfilter);

// 1. Truy vấn các công việc theo nhóm.
$cardparams = ['kanbanid' => $kanban->id];
if ($groupfilter > 0) {
    $cardparams['groupid'] = $groupfilter;
} else if (!$canaccessallgroups) {
    $cardparams['groupid'] = -1;
}
$allcards = $DB->get_records('kanban_cards', $cardparams, 'sortorder ASC');
$totalcards = count($allcards);

// 2. Cột và cột Done (cột cuối cùng).
$columns = $DB->get_records('kanban_columns', ['kanbanid' => $kanban->id], 'sortorder ASC');
$donecolumn = end($columns);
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
    // Only teacher-approved work is complete. Column fallback supports pre-upgrade records.
    $isdone = $workflowstate === 'completed' ||
        ($workflowstate === '' && $donecolumnid && (int)$card->columnid === $donecolumnid);
    $isreview = $workflowstate === 'review';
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
    $workflowcounts[$chartstate]++;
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
        'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
    );
    foreach ($dashboardusers as $user) {
        $userstats[$user->id]['name'] = fullname($user);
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
$membercontrib = [];
if ($cardids && $hascontributiontables) {
    [$in, $p] = $DB->get_in_or_equal($cardids, SQL_PARAMS_NAMED, 'contribcard');
    $subtasksbycard = [];
    $historybycard = [];
    foreach ($DB->get_records_select('kanban_card_subtasks', "cardid $in", $p) as $row) {
        $subtasksbycard[(int)$row->cardid][] = $row;
    }
    foreach ($DB->get_records_select('kanban_card_history', "cardid $in", $p) as $row) {
        $historybycard[(int)$row->cardid][] = $row;
    }
    $adjustmentsbycard = [];
    foreach ($DB->get_records_select('kanban_contrib_adjust', "cardid $in", $p) as $row) {
        $adjustmentsbycard[(int)$row->cardid][(int)$row->userid] = $row;
    }
    foreach ($allcards as $card) {
        // Contribution evidence is scoped to every member of the card's group,
        // even when the parent card is assigned to a single group representative.
        $uids = kanban_get_card_member_ids($card);
        if (!$uids) {
            continue;
        }
        foreach ($uids as $uid) {
            if (!isset($membercontrib[$card->groupid][$uid])) {
                $membercontrib[$card->groupid][$uid] = [
                    'score' => 0.0, 'manualcards' => 0, 'cards' => 0,
                    'subtasks' => 0, 'accepted' => 0, 'submitted' => 0, 'revision' => 0,
                    'revisions' => 0, 'lastactive' => 0,
                ];
            }
            $membercontrib[$card->groupid][$uid]['cards']++;
            if (isset($adjustmentsbycard[(int)$card->id][$uid])) {
                $membercontrib[$card->groupid][$uid]['score'] += (float)$adjustmentsbycard[(int)$card->id][$uid]->percent;
                $membercontrib[$card->groupid][$uid]['manualcards']++;
            }
        }
        foreach (($subtasksbycard[(int)$card->id] ?? []) as $work) {
            $uid = (int)$work->assigneeid;
            if ($uid && isset($membercontrib[$card->groupid][$uid])) {
                $membercontrib[$card->groupid][$uid]['subtasks']++;
                if ($work->status === 'accepted') {
                    $membercontrib[$card->groupid][$uid]['accepted']++;
                }
                if (in_array($work->status, ['submitted', 'revision', 'accepted'], true) || !empty($work->submittedtime)) {
                    $membercontrib[$card->groupid][$uid]['submitted']++;
                }
                if ($work->status === 'revision') {
                    $membercontrib[$card->groupid][$uid]['revision']++;
                }
            }
        }
        foreach (($historybycard[(int)$card->id] ?? []) as $event) {
            if (isset($membercontrib[$card->groupid][$event->userid])) {
                if ($event->action === 'revision' || $event->action === 'memberwork_revision') {
                    $membercontrib[$card->groupid][$event->userid]['revisions']++;
                }
                $membercontrib[$card->groupid][$event->userid]['lastactive'] = max(
                    $membercontrib[$card->groupid][$event->userid]['lastactive'],
                    (int)$event->timecreated
                );
            }
        }
    }
}
$groupsrecords = groups_get_all_groups($course->id);
$silentdays = max(1, (int)($kanban->contrib_silent_days ?? 7));
foreach ($groupcards as $gid => $groupcardslist) {
    $grouptotal = count($groupcardslist);
    $groupdone = 0;
    $groupoverdue = 0;
    $groupreview = 0;
    $earliest = 0;
    $latest = 0;
    foreach ($groupcardslist as $gc) {
        if (($gc->workflow_state ?? '') === 'completed') {
            $groupdone++;
        }
        if (($gc->workflow_state ?? '') === 'review') {
            $groupreview++;
        }
        if (!empty($gc->duedate) && (int)$gc->duedate < $now && ($gc->workflow_state ?? '') !== 'completed') {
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
    if (!empty($membercontrib[$gid])) {
        foreach ($membercontrib[$gid] as &$memberstat) {
            $memberstat['silent'] = empty($memberstat['lastactive']) || $memberstat['lastactive'] < ($now - $silentdays * DAYSECS);
        }
        unset($memberstat);
    }
    $grouphealth[] = [
        'name' => $groupsrecords[$gid]->name ?? get_string('dashboard_unassigned', 'mod_kanban'),
        'progress' => $progress,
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
$totalassignments = 0;
foreach ($userstats as $stat) {
    $totalassignments += $stat['total'];
}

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

echo $OUTPUT->header();

// Render the activity title explicitly because some Moodle themes hide it
// while still rendering the default Dashboard heading.
echo html_writer::div(
    html_writer::tag('h2', format_string($kanban->name), ['class' => 'h4 mb-1']) .
    html_writer::tag('div', get_string('dashboard', 'mod_kanban'), ['class' => 'text-muted mb-3']),
    'kanban-dashboard-heading'
);

// Nút quay lại bảng Kanban.
echo html_writer::div(
    html_writer::link(
        new moodle_url('/mod/kanban/view.php', ['id' => $cm->id]),
        get_string('dashboard_back', 'mod_kanban'),
        ['class' => 'btn btn-outline-secondary mb-3']
    ),
    'mb-2'
);

// Bộ chọn nhóm.
groups_print_activity_menu($cm, $CFG->wwwroot . '/mod/kanban/dashboard.php?id=' . $cm->id);
echo html_writer::div(html_writer::link(
    new moodle_url('/mod/kanban/dashboard.php', ['id' => $cm->id]),
    'Tất cả nhóm',
    ['class' => 'btn btn-sm btn-outline-secondary mb-3']
), 'kanban-dashboard-all-groups');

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
            'grade' => $row['hasgrade'] ? $row['grade'] : get_string('assignment_not_graded', 'mod_kanban'),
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
foreach ($userstats as $stat) {
    $stat['percent'] = $totalassignments > 0 ? round(($stat['total'] / $totalassignments) * 100) : 0;
    $stat['overdueclass'] = $stat['overdue'] > 0 ? 'bg-danger' : 'bg-light text-dark';
    $memberrows[] = $stat;
}

$warningrows = [];
foreach ($overduelist as $card) {
    $column = $columns[$card->columnid] ?? null;
    $warningrows[] = [
        'title' => format_string($card->title),
        'status' => $column ? format_string($column->title) : '-',
        'assignees' => kanban_get_card_assignee_names($card->id),
        'date' => userdate($card->duedate, '%d/%m/%Y %H:%M'),
        'overdue' => (int)$card->duedate < $now,
    ];
}

$contributionrows = [];
foreach ($membercontrib as $gid => $statsbyuser) {
    if (
        (!$canaccessallgroups && !$hasexplicitgroupaccess) ||
        (!$canaccessallgroups && (int)$gid !== $groupfilter) ||
        ($groupfilter > 0 && (int)$gid !== $groupfilter)
    ) {
        continue;
    }
    $sumscore = array_sum(array_column($statsbyuser, 'score'));
    $uids = array_keys($statsbyuser);
    if (!$uids) {
        continue;
    }
    [$uin, $up] = $DB->get_in_or_equal($uids, SQL_PARAMS_NAMED, 'memberuid');
    $users = $DB->get_records_select('user', "id $uin", $up, '', 'id, firstname, lastname');
    foreach ($statsbyuser as $uid => $stat) {
        $contributionrows[] = ['group' => $groupsrecords[$gid]->name ?? '',
            'name' => isset($users[$uid]) ? fullname($users[$uid]) : get_string('unknownuser', 'moodle'),
            'percent' => $sumscore > 0 ? round($stat['score'] * 100 / $sumscore, 1) : '',
            'hasadjusted' => $stat['manualcards'] > 0,
            'cards' => $stat['cards'], 'subtasks' => $stat['accepted'] . '/' . $stat['subtasks'],
            'submitted' => $stat['submitted'], 'needsrevision' => $stat['revision'],
            'manualcards' => $stat['manualcards'],
            'revisions' => $stat['revisions'],
            'warning' => ($stat['silent'] ?? false) ? 'Im lặng' : '',
            'lastactive' => $stat['lastactive'] ? userdate($stat['lastactive'], get_string('strftimedate', 'langconfig')) : '—'];
    }
}
if (optional_param('export', '', PARAM_ALPHA) === 'csv') {
    require_sesskey();
    $filename = 'kanban-contribution-' . $kanban->id . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Nhóm',
        'Thành viên',
        'Tỷ lệ điều chỉnh GV (%)',
        'Thẻ được giao',
        'Phần việc được chấp nhận/tổng',
        'Đã nộp (gồm đã duyệt)',
        'Cần bổ sung',
        'Số thẻ đã điều chỉnh',
        'Hoạt động cuối',
    ]);
    foreach ($contributionrows as $row) {
        fputcsv(
            $out,
            [
                kanban_csv_safe_cell($row['group']),
                kanban_csv_safe_cell($row['name']),
                $row['hasadjusted'] ? $row['percent'] : '',
                $row['cards'],
                $row['subtasks'],
                $row['submitted'],
                $row['needsrevision'],
                $row['manualcards'],
                $row['lastactive'],
            ]
        );
    }
    fclose($out);
    exit;
}

$templatecontext = [
    'assignmentprogress' => !empty($assignmentprogress),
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
        'membertitle' => get_string('dashboard_member_title', 'mod_kanban'),
        'thtasks' => get_string('dashboard_th_tasks', 'mod_kanban'),
        'thdone' => get_string('dashboard_th_done', 'mod_kanban'),
        'threview' => get_string('dashboard_th_review', 'mod_kanban'),
        'thoverdue' => get_string('dashboard_th_overdue', 'mod_kanban'),
        'thpercent' => get_string('dashboard_th_percent', 'mod_kanban'),
        'thprogress' => get_string('dashboard_th_progress', 'mod_kanban'),
        'nodata' => get_string('dashboard_nodata', 'mod_kanban'),
        'overduetitle' => get_string('dashboard_overdue_title', 'mod_kanban'),
        'thstatus' => get_string('dashboard_th_status', 'mod_kanban'),
        'thduedate' => get_string('dashboard_th_duedate', 'mod_kanban'),
        'nowarning' => get_string('dashboard_no_warning', 'mod_kanban'),
    ],
];

echo $OUTPUT->render_from_template('mod_kanban/dashboard', $templatecontext);
echo $OUTPUT->footer();
