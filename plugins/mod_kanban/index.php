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
 * List Kanban activities in a course.
 *
 * @package    mod_kanban
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_course_login($course);

$PAGE->set_url('/mod/kanban/index.php', ['id' => $courseid]);
$PAGE->set_title(get_string('modulenameplural', 'mod_kanban'));
$PAGE->set_heading($course->fullname);
$PAGE->set_pagelayout('incourse');

$instances = get_fast_modinfo($course)->get_instances_of('kanban');

echo $OUTPUT->header();

if (!$instances) {
    echo $OUTPUT->notification(
        get_string('thereareno', 'moodle', get_string('modulenameplural', 'mod_kanban')),
        'info'
    );
} else {
    $items = [];
    foreach ($instances as $cm) {
        if (!$cm->uservisible) {
            continue;
        }
        $items[] = html_writer::link($cm->get_url(), format_string($cm->name));
    }
    if ($items) {
        echo html_writer::alist($items);
    }
}

echo $OUTPUT->footer();
