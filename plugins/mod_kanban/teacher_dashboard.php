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
 * Cross-course teacher dashboard, grouped by academic term.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$systemcontext = context_system::instance();
$PAGE->set_url('/mod/kanban/teacher_dashboard.php');
$PAGE->set_context($systemcontext);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('teacher_overview', 'mod_kanban'));
$PAGE->set_heading(get_string('teacher_overview', 'mod_kanban'));
$PAGE->requires->css(new moodle_url('/mod/kanban/styles.css', ['v' => '2026121800']));

$manageablecourses = kanban_get_term_manageable_courses();
$manageablecourseids = array_fill_keys(array_keys($manageablecourses), true);
$coursecontextdata = [];
$termrecords = $DB->get_records('kanban_terms', null, 'academicyear DESC, sortorder ASC, name ASC');
$termcoursemap = [];
foreach ($DB->get_records('kanban_term_courses') as $mapping) {
    if (isset($termrecords[$mapping->termid])) {
        $termcoursemap[(int)$mapping->courseid] = (int)$mapping->termid;
    }
}

$mappedcourseids = array_diff(array_keys($termcoursemap), [SITEID]);
$mappedcourses = $mappedcourseids
    ? $DB->get_records_list('course', 'id', $mappedcourseids, '', 'id, fullname, shortname')
    : [];
// Include accessible courses already assigned to a term, even before a Kanban activity is added.
foreach ($termcoursemap as $courseid => $termid) {
    if (!isset($mappedcourses[$courseid])) {
        continue;
    }
    $course = $mappedcourses[$courseid];
    $coursecontext = context_course::instance($courseid);
    if (
        !has_capability('moodle/course:view', $coursecontext) &&
            !isset($manageablecourseids[$courseid])
    ) {
        continue;
    }
    $coursecontextdata[$courseid] = [
        'id' => $courseid,
        'name' => format_string($course->fullname),
        'shortname' => format_string($course->shortname),
        'courseurl' => (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
        'termid' => $termid,
        'boards' => [],
        'stats' => ['boards' => 0, 'cards' => 0, 'completed' => 0, 'inprogress' => 0, 'review' => 0, 'overdue' => 0],
    ];
}

$boardrecords = $DB->get_records_sql(
    "SELECT cm.id AS cmid, cm.instance AS kanbanid, c.id AS courseid,
            c.fullname AS coursename, c.shortname AS courseshortname, k.name AS kanbanname
       FROM {course_modules} cm
       JOIN {modules} m ON m.id = cm.module
       JOIN {kanban} k ON k.id = cm.instance
       JOIN {course} c ON c.id = cm.course
      WHERE m.name = :modname AND cm.deletioninprogress = 0 AND cm.course <> :siteid
      ORDER BY c.fullname ASC, cm.id ASC",
    ['modname' => 'kanban', 'siteid' => SITEID]
);

$boardbykanban = [];
$kanbanids = [];
$modinfocache = [];
$restrictedgroups = [];
foreach ($boardrecords as $board) {
    $courseid = (int)$board->courseid;
    $coursecontext = context_course::instance($courseid);
    if (!is_enrolled($coursecontext, $USER, '', true) && !has_capability('moodle/course:view', $coursecontext)) {
        continue;
    }

    if (!isset($modinfocache[$courseid])) {
        $modinfocache[$courseid] = get_fast_modinfo($courseid);
    }
    $modinfo = $modinfocache[$courseid];
    $instances = $modinfo->get_instances_of('kanban');
    $cm = $instances[(int)$board->kanbanid] ?? null;
    if (!$cm || !$cm->uservisible) {
        continue;
    }
    $modcontext = context_module::instance((int)$board->cmid);
    if (!has_capability('mod/kanban:viewdashboard', $modcontext)) {
        continue;
    }

    $all = has_capability('moodle/site:accessallgroups', $modcontext);
    $grouped = groups_get_activity_groupmode($cm);
    $allowed = $grouped ? array_keys(\mod_kanban\local\board_groups::visible($cm, $all ? 0 : $USER->id)) : [];
    if ($all || (!$grouped && kanban_user_has_group_access($cm, 0, $modcontext))) {
        $allowed[] = 0;
    }
    $restrictedgroups[(int)$board->kanbanid] = array_map('intval', $allowed);
    if (!isset($coursecontextdata[$courseid])) {
        $coursecontextdata[$courseid] = [
            'id' => $courseid,
            'name' => format_string($board->coursename),
            'shortname' => format_string($board->courseshortname),
            'courseurl' => (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
            'termid' => $termcoursemap[$courseid] ?? 0,
            'boards' => [],
            'stats' => ['boards' => 0, 'cards' => 0, 'completed' => 0, 'inprogress' => 0, 'review' => 0, 'overdue' => 0],
        ];
    }

    $boardid = (int)$board->kanbanid;
    $boardbykanban[$boardid] = [
        'courseid' => $courseid,
        'name' => format_string($board->kanbanname),
        'viewurl' => (new moodle_url('/mod/kanban/view.php', ['id' => $board->cmid]))->out(false),
        'dashboardurl' => (new moodle_url('/mod/kanban/dashboard.php', ['id' => $board->cmid]))->out(false),
        'stats' => ['cards' => 0, 'completed' => 0, 'inprogress' => 0, 'review' => 0, 'overdue' => 0],
    ];
    $kanbanids[] = $boardid;
}

$kanbanids = array_values(array_unique($kanbanids));
$columnstates = [];
$donecolumnids = [];
$cards = [];
if ($kanbanids) {
    foreach (
        $DB->get_records_list(
            'kanban_columns',
            'kanbanid',
            $kanbanids,
            'sortorder ASC, id ASC',
            'id, kanbanid, sortorder, statekey'
        ) as $column
    ) {
        $columnstates[(int)$column->id] = $column->statekey;
        if ($column->statekey === 'completed') {
            $donecolumnids[(int)$column->kanbanid] = (int)$column->id;
        }
    }

    $cards = $DB->get_records_list(
        'kanban_cards',
        'kanbanid',
        $kanbanids,
        '',
        'id, kanbanid, columnid, workflow_state, duedate, groupid'
    );
    foreach ($cards as $cardid => $card) {
        $allowed = $restrictedgroups[(int)$card->kanbanid] ?? null;
        if ($allowed !== null && !in_array((int)$card->groupid, $allowed, true)) {
            unset($cards[$cardid]);
        }
    }
}

$reportstats = kanban_aggregate_course_dashboard_stats(
    $boardbykanban,
    $cards,
    $columnstates,
    $donecolumnids,
    time()
);
$boardbykanban = $reportstats['boards'];
foreach ($reportstats['courses'] as $courseid => $stats) {
    $coursecontextdata[$courseid]['stats'] = $stats;
}

foreach ($boardbykanban as $board) {
    $courseid = $board['courseid'];
    $coursecontextdata[$courseid]['boards'][] = [
        'name' => $board['name'],
        'viewurl' => $board['viewurl'],
        'dashboardurl' => $board['dashboardurl'],
        'cards' => $board['stats']['cards'],
        'completed' => $board['stats']['completed'],
        'inprogress' => $board['stats']['inprogress'],
        'review' => $board['stats']['review'],
        'overdue' => $board['stats']['overdue'],
        'progress' => $board['stats']['cards']
            ? (int)round(100 * $board['stats']['completed'] / $board['stats']['cards']) : 0,
    ];
}

$yearfilter = optional_param('year', 'all', PARAM_TEXT);
$availableyears = [];
foreach ($termcoursemap as $courseid => $termid) {
    if (isset($coursecontextdata[$courseid], $termrecords[$termid])) {
        $availableyears[$termrecords[$termid]->academicyear] = $termrecords[$termid]->academicyear;
    }
}
if ($yearfilter !== 'all' && !isset($availableyears[$yearfilter])) {
    $yearfilter = 'all';
}
$yearoptions = [[
    'value' => 'all',
    'label' => get_string('allacademicyears', 'mod_kanban'),
    'selected' => $yearfilter === 'all',
]];
foreach ($availableyears as $year) {
    $yearoptions[] = [
        'value' => $year,
        'label' => $year,
        'selected' => $yearfilter === $year,
    ];
}

$termcontexts = [];
foreach ($termrecords as $term) {
    if ($yearfilter !== 'all' && $term->academicyear !== $yearfilter) {
        continue;
    }
    $termcourses = [];
    $termstats = ['courses' => 0, 'boards' => 0, 'cards' => 0, 'completed' => 0, 'overdue' => 0];
    foreach ($coursecontextdata as $courseid => $course) {
        if ((int)$course['termid'] !== (int)$term->id) {
            continue;
        }
        $stats = $course['stats'];
        $termcourses[] = [
            'id' => $course['id'],
            'name' => $course['name'],
            'shortname' => $course['shortname'],
            'courseurl' => $course['courseurl'],
            'boards' => $course['boards'],
            'hasboards' => !empty($course['boards']),
            'boardcount' => $stats['boards'],
            'cards' => $stats['cards'],
            'completed' => $stats['completed'],
            'progress' => $stats['cards'] ? (int)round(100 * $stats['completed'] / $stats['cards']) : 0,
            'overdue' => $stats['overdue'],
        ];
        $termstats['courses']++;
        $termstats['boards'] += $stats['boards'];
        $termstats['cards'] += $stats['cards'];
        $termstats['completed'] += $stats['completed'];
        $termstats['overdue'] += $stats['overdue'];
    }
    if (!$termcourses) {
        continue;
    }
    usort($termcourses, function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });
    $termcontexts[] = [
        'id' => (int)$term->id,
        'name' => format_string($term->name),
        'academicyear' => format_string($term->academicyear),
        'courses' => $termcourses,
        'coursecount' => $termstats['courses'],
        'boardcount' => $termstats['boards'],
        'cards' => $termstats['cards'],
        'completed' => $termstats['completed'],
        'progress' => $termstats['cards'] ? (int)round(100 * $termstats['completed'] / $termstats['cards']) : 0,
        'overdue' => $termstats['overdue'],
    ];
}

$unassignedcourses = [];
if ($yearfilter === 'all') {
    foreach ($coursecontextdata as $courseid => $course) {
        if (!empty($course['termid']) || empty($course['boards'])) {
            continue;
        }
        $stats = $course['stats'];
        $unassignedcourses[] = [
            'id' => $course['id'],
            'name' => $course['name'],
            'shortname' => $course['shortname'],
            'courseurl' => $course['courseurl'],
            'boards' => $course['boards'],
            'boardcount' => $stats['boards'],
            'cards' => $stats['cards'],
            'completed' => $stats['completed'],
            'progress' => $stats['cards'] ? (int)round(100 * $stats['completed'] / $stats['cards']) : 0,
            'overdue' => $stats['overdue'],
        ];
    }
}

$templatecontext = [
    'terms' => $termcontexts,
    'hasterms' => !empty($termcontexts),
    'yearoptions' => $yearoptions,
    'hasunassignedcourses' => !empty($unassignedcourses),
    'unassignedcourses' => $unassignedcourses,
    'hasmanageablecourses' => !empty($manageablecourses),
    'manageurl' => (new moodle_url('/mod/kanban/manage_terms.php'))->out(false),
    'hasvisiblecourses' => !empty($coursecontextdata),
    'strings' => [
        'description' => get_string('teacher_overview_desc', 'mod_kanban'),
        'filteryear' => get_string('filteracademicyear', 'mod_kanban'),
        'manageterms' => get_string('manage_terms', 'mod_kanban'),
        'courses' => get_string('term_courses', 'mod_kanban'),
        'boards' => get_string('term_boards', 'mod_kanban'),
        'cards' => get_string('term_cards', 'mod_kanban'),
        'completed' => get_string('term_completed', 'mod_kanban'),
        'progress' => get_string('term_progress', 'mod_kanban'),
        'overdue' => get_string('term_overdue', 'mod_kanban'),
        'unassigned' => get_string('term_unassigned_courses', 'mod_kanban'),
        'noboards' => get_string('term_no_boards', 'mod_kanban'),
        'nocourses' => get_string('term_no_courses', 'mod_kanban'),
        'noreports' => get_string('term_no_reports', 'mod_kanban'),
        'activityreport' => get_string('term_activity_report', 'mod_kanban'),
    ],
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_kanban/teacher_dashboard', $templatecontext);
echo $OUTPUT->footer();
