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
kanban_require_single_group_membership($cm);

$PAGE->set_url('/mod/kanban/dashboard.php', ['id' => $cm->id]);
$PAGE->set_title(get_string('dashboard', 'mod_kanban') . ' - ' . format_string($kanban->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->requires->css(new moodle_url('/mod/kanban/styles.css', ['v' => '2026111904']));

// Lấy thông tin nhóm sinh viên hiện tại.
$currentgroup = groups_get_activity_group($cm, true);
$assignmentprogress = kanban_get_linked_assignment_progress($kanban, $cm, $currentgroup);

// 1. Truy vấn các công việc theo nhóm.
$cardparams = ['kanbanid' => $kanban->id];
if ($currentgroup) {
    $cardparams['groupid'] = $currentgroup;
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

// Build member statistics from the assignees table.
$userstats = []; // Stores each member's task counts.
$overduelist = [];
$reviewlist = [];

foreach ($allcards as $card) {
    $workflowstate = $card->workflow_state ?? '';
    // Only teacher-approved work is complete. Column fallback supports pre-upgrade records.
    $isdone = $workflowstate === 'completed' ||
        ($workflowstate === '' && $donecolumnid && (int)$card->columnid === $donecolumnid);
    $isreview = $workflowstate === 'review';
    if (isset($columncounts[$card->columnid])) {
        $columncounts[$card->columnid]['count']++;
    }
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

    $assigneeids = kanban_get_card_assignee_ids($card->id);
    if (empty($assigneeids)) {
        $assigneeids = [0];
    }
    foreach ($assigneeids as $uid) {
        $uid = (int)$uid;
        if (!isset($userstats[$uid])) {
            $user = false;
            if ($uid > 0) {
                $user = $DB->get_record(
                    'user',
                    ['id' => $uid],
                    'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
                );
            }
            if ($user) {
                $name = fullname($user);
            } else {
                $name = get_string('dashboard_unassigned', 'mod_kanban');
            }
            $userstats[$uid] = ['name' => $name, 'total' => 0, 'done' => 0, 'review' => 0, 'overdue' => 0];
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
usort($overduelist, function ($a, $b) {
    return ((int)$a->duedate - (int)$b->duedate);
});
usort($reviewlist, function ($a, $b) {
    return ((int)$a->timemodified - (int)$b->timemodified) * -1;
});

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
        array_values(array_map(function ($c) {
            return $c['count'];
        }, $columncounts))
    );
    $columnchart = new \core\chart_bar();
    $columnchart->set_title(get_string('dashboard_column_dist', 'mod_kanban'));
    $columnchart->set_labels(array_values(array_map(function ($c) {
        return $c['title'];
    }, $columncounts)));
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
foreach ($reviewlist as $card) {
    $files = get_file_storage()->get_area_files(
        $context->id,
        'mod_kanban',
        'submission_files',
        $card->id,
        'filename',
        false
    );
    $filecontexts = [];
    foreach ($files as $file) {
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

$templatecontext = [
    'assignmentprogress' => !empty($assignmentprogress),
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
