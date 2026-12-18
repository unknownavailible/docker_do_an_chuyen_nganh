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
 * Create and manage academic terms and their courses.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$systemcontext = context_system::instance();
$PAGE->set_url('/mod/kanban/manage_terms.php');
$PAGE->set_context($systemcontext);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('manage_terms', 'mod_kanban'));
$PAGE->set_heading(get_string('manage_terms', 'mod_kanban'));
$PAGE->requires->css(new moodle_url('/mod/kanban/styles.css', ['v' => '2026121800']));
$PAGE->requires->js_call_amd('mod_kanban/terms', 'init');

$manageablecourses = kanban_get_term_manageable_courses();
$manageablecourseids = array_fill_keys(array_keys($manageablecourses), true);
$issiteadmin = has_capability('moodle/site:config', $systemcontext);
$canmanageassignedterm = function ($links, ?array $courses = null) use ($DB, $manageablecourseids, $issiteadmin) {
    if (!$links) {
        return $issiteadmin;
    }

    $courses ??= $DB->get_records_list('course', 'id', array_column($links, 'courseid'), '', 'id');
    $hasmanageablecourse = false;
    foreach ($links as $link) {
        if (!isset($courses[(int)$link->courseid])) {
            // Deleted courses no longer participate in permission checks.
            continue;
        }
        if (!isset($manageablecourseids[(int)$link->courseid])) {
            return false;
        }
        $hasmanageablecourse = true;
    }
    return $issiteadmin || $hasmanageablecourse;
};
$action = optional_param('action', '', PARAM_ALPHA);
$termid = optional_param('termid', 0, PARAM_INT);
$editid = optional_param('edit', 0, PARAM_INT);
$name = '';
$academicyear = date('Y') . '-' . (date('Y') + 1);
$sortorder = 1;
$selectedcourseids = [];
$error = '';

if (in_array($action, ['save', 'delete'], true)) {
    require_sesskey();
    // A course can move between terms, so validation and writes share one lock across terms.
    $lock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock('term-assignments', 10);
    if (!$lock) {
        throw new moodle_exception('term_busy', 'mod_kanban');
    }
    $success = '';
    try {
        if ($action === 'save') {
            $name = trim(optional_param('name', '', PARAM_TEXT));
            $academicyear = trim(optional_param('academicyear', '', PARAM_TEXT));
            $sortorder = optional_param('sortorder', 1, PARAM_INT);
            $selectedcourseids = array_values(array_unique(array_filter(
                array_map('intval', optional_param_array('courseids', [], PARAM_INT)),
                function ($courseid) {
                    return $courseid > 0;
                }
            )));

            $existinglinks = $termid ? $DB->get_records('kanban_term_courses', ['termid' => $termid]) : [];
            if ($termid && !$DB->record_exists('kanban_terms', ['id' => $termid])) {
                throw new moodle_exception('invalidrecord');
            }
            if ($termid && !$canmanageassignedterm($existinglinks)) {
                $error = get_string('term_course_permission_error', 'mod_kanban');
            }

            if (!$error && ($name === '' || core_text::strlen($name) > 100)) {
                $error = get_string('term_name_required', 'mod_kanban');
            } else if (!$error && ($academicyear === '' || core_text::strlen($academicyear) > 20)) {
                $error = get_string('term_year_required', 'mod_kanban');
            } else if (!$error && $sortorder < 0) {
                $error = get_string('term_sortorder_required', 'mod_kanban');
            } else if (!$error && !$selectedcourseids) {
                $error = get_string('term_courses_required', 'mod_kanban');
            }

            $orphanids = [];
            if (!$error) {
                [$insql, $params] = $DB->get_in_or_equal($selectedcourseids);
                $assignments = $DB->get_records_sql(
                    "SELECT tc.courseid, tc.id, tc.termid, t.id AS validterm
                       FROM {kanban_term_courses} tc
                  LEFT JOIN {kanban_terms} t ON t.id = tc.termid
                      WHERE tc.courseid $insql",
                    $params
                );
                foreach ($selectedcourseids as $courseid) {
                    if (!isset($manageablecourseids[$courseid])) {
                        $error = get_string('term_course_permission_error', 'mod_kanban');
                        break;
                    }
                    $existinglink = $assignments[$courseid] ?? null;
                    if ($existinglink && !$existinglink->validterm) {
                        $orphanids[] = $existinglink->id;
                    } else if ($existinglink && (int)$existinglink->termid !== $termid) {
                        $course = $manageablecourses[$courseid];
                        $error = get_string('term_course_already_assigned', 'mod_kanban', format_string($course->fullname));
                        break;
                    }
                }
            }

            if (
                !$error && $DB->record_exists_select(
                    'kanban_terms',
                    'name = :name AND academicyear = :academicyear AND id <> :id',
                    ['name' => $name, 'academicyear' => $academicyear, 'id' => $termid]
                )
            ) {
                $error = get_string('term_duplicate', 'mod_kanban');
            }

            if (!$error) {
                $transaction = $DB->start_delegated_transaction();
                $now = time();
                $term = (object)[
                    'name' => $name,
                    'academicyear' => $academicyear,
                    'sortorder' => $sortorder,
                    'timemodified' => $now,
                ];
                if ($termid) {
                    $term->id = $termid;
                    $DB->update_record('kanban_terms', $term);
                } else {
                    $term->timecreated = $now;
                    $termid = $DB->insert_record('kanban_terms', $term);
                }

                $DB->delete_records('kanban_term_courses', ['termid' => $termid]);
                if ($orphanids) {
                    $DB->delete_records_list('kanban_term_courses', 'id', $orphanids);
                }
                foreach ($selectedcourseids as $courseid) {
                    $DB->insert_record('kanban_term_courses', [
                        'termid' => $termid,
                        'courseid' => $courseid,
                    ]);
                }
                $transaction->allow_commit();
                $success = 'term_saved';
            }
            $editid = $termid;
        }

        if ($action === 'delete') {
            if (!$DB->record_exists('kanban_terms', ['id' => $termid])) {
                throw new moodle_exception('invalidrecord');
            }
            $existinglinks = $DB->get_records('kanban_term_courses', ['termid' => $termid]);
            if (!$canmanageassignedterm($existinglinks)) {
                throw new moodle_exception('term_course_permission_error', 'mod_kanban');
            }
            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records('kanban_term_courses', ['termid' => $termid]);
            $DB->delete_records('kanban_terms', ['id' => $termid]);
            $transaction->allow_commit();
            $success = 'term_deleted';
        }
    } finally {
        $lock->release();
    }
    if ($success) {
        redirect(new moodle_url('/mod/kanban/manage_terms.php'), get_string($success, 'mod_kanban'), 0);
    }
}

if ($editid) {
    $editingterm = $DB->get_record('kanban_terms', ['id' => $editid], '*', MUST_EXIST);
    $editinglinks = $DB->get_records('kanban_term_courses', ['termid' => $editid]);
    if (!$canmanageassignedterm($editinglinks)) {
        throw new moodle_exception('term_course_permission_error', 'mod_kanban');
    }
    foreach ($editinglinks as $link) {
        if ($action !== 'save' && isset($manageablecourseids[(int)$link->courseid])) {
            $selectedcourseids[] = (int)$link->courseid;
        }
    }
    if ($action !== 'save' || !$error) {
        $name = $editingterm->name;
        $academicyear = $editingterm->academicyear;
        $sortorder = (int)$editingterm->sortorder;
    }
}

$termsview = [];
$allterms = $DB->get_records('kanban_terms', null, 'academicyear DESC, sortorder ASC, name ASC');
$alllinks = $DB->get_records('kanban_term_courses');
$linksbyterm = [];
$alllinkedcourseids = [];
foreach ($alllinks as $link) {
    $linksbyterm[(int)$link->termid][] = $link;
    $alllinkedcourseids[(int)$link->courseid] = (int)$link->courseid;
}
$linkedcourses = $alllinkedcourseids
    ? $DB->get_records_list('course', 'id', array_values($alllinkedcourseids), '', 'id, fullname, shortname')
    : [];
foreach ($allterms as $term) {
    $termcourses = [];
    $termlinks = $linksbyterm[(int)$term->id] ?? [];
    $canedit = $canmanageassignedterm($termlinks, $linkedcourses);
    foreach ($termlinks as $link) {
        if (!isset($linkedcourses[(int)$link->courseid])) {
            continue;
        }
        $course = $linkedcourses[(int)$link->courseid];
        if (!isset($manageablecourseids[(int)$course->id])) {
            continue;
        }
        $termcourses[] = [
            'name' => format_string($course->fullname),
            'shortname' => format_string($course->shortname),
        ];
    }
    $termsview[] = [
        'id' => (int)$term->id,
        'name' => format_string($term->name),
        'academicyear' => format_string($term->academicyear),
        'courses' => $termcourses,
        'hascourses' => !empty($termcourses),
        'emptylabel' => get_string($termlinks ? 'term_novisible' : 'term_unlinked', 'mod_kanban'),
        'canedit' => $canedit,
        'editurl' => (new moodle_url('/mod/kanban/manage_terms.php', ['edit' => $term->id]))->out(false),
    ];
}

$courseoptions = [];
foreach ($manageablecourses as $course) {
    $courseoptions[] = [
        'id' => (int)$course->id,
        'name' => format_string($course->fullname),
        'shortname' => format_string($course->shortname),
        'selected' => in_array((int)$course->id, $selectedcourseids, true),
        'searchname' => core_text::strtolower($course->fullname . ' ' . $course->shortname),
    ];
}
$templatecontext = [
    'manageurl' => (new moodle_url('/mod/kanban/manage_terms.php'))->out(false),
    'overviewurl' => (new moodle_url('/mod/kanban/teacher_dashboard.php'))->out(false),
    'terms' => $termsview,
    'hasterms' => !empty($termsview),
    'hasmanageablecourses' => !empty($manageablecourses),
    'hascourseoptions' => !empty($courseoptions),
    'courseoptions' => $courseoptions,
    'editing' => !empty($editid),
    'termid' => $editid,
    'name' => $name,
    'academicyear' => $academicyear,
    'sortorder' => $sortorder,
    'error' => $error,
    'haserror' => $error !== '',
    'sesskey' => sesskey(),
    'strings' => [
        'description' => get_string('term_management_desc', 'mod_kanban'),
        'name' => get_string('term_name', 'mod_kanban'),
        'year' => get_string('term_academic_year', 'mod_kanban'),
        'sortorder' => get_string('term_sortorder', 'mod_kanban'),
        'courses' => get_string('term_courses', 'mod_kanban'),
        'searchcourses' => get_string('term_search_courses', 'mod_kanban'),
        'save' => get_string('term_save', 'mod_kanban'),
        'cancel' => get_string('term_cancel', 'mod_kanban'),
        'edit' => get_string('term_edit', 'mod_kanban'),
        'delete' => get_string('term_delete', 'mod_kanban'),
        'empty' => get_string('term_none', 'mod_kanban'),
        'readonly' => get_string('term_readonly', 'mod_kanban'),
        'nocourses' => get_string('term_manage_no_courses', 'mod_kanban'),
        'back' => get_string('teacher_overview', 'mod_kanban'),
        'deleteconfirm' => get_string('term_delete_confirm', 'mod_kanban'),
    ],
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_kanban/manage_terms', $templatecontext);
echo $OUTPUT->footer();
