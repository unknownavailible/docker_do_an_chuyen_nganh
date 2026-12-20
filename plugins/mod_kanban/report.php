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
 * Activity, group and individual evidence report.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_kanban\local\contribution\ledger;
use mod_kanban\local\contribution\report_table;
use mod_kanban\local\contribution\exporter;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');
$id = required_param('id', PARAM_INT);
$cm = get_coursemodule_from_id('kanban', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, true, $cm);
$context = context_module::instance($id);
require_capability('mod/kanban:view', $context);
$board = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
$personal = !has_capability('mod/kanban:viewdashboard', $context);
if ($personal) {
    kanban_require_single_group_membership($cm);
    require_capability('mod/kanban:updateprogress', $context);
    if (!$board->contrib_show_students) {
        throw new required_capability_exception($context, 'mod/kanban:viewcontribution', 'nopermissions', '');
    }
} else {
    require_capability('mod/kanban:viewcontribution', $context);
}
$group = optional_param('group', 0, PARAM_INT);
$person = optional_param('person', 0, PARAM_INT);
$filter = optional_param('filter', 'all', PARAM_ALPHA);
$format = optional_param('export', '', PARAM_ALPHA);
$archive = optional_param('archive', 0, PARAM_BOOL);
$groups = ledger::groups($cm);
if (
    (!$personal && $filter === 'reviewer') || !$groups || ($group && !isset($groups[$group]))
    || ($personal && ($person || $archive || $format))
) {
    throw new moodle_exception('teamdenied', 'mod_kanban');
}
$data = ledger::load($cm, $board, $group, $personal, $archive);
$people = [];
foreach ($data['stats'] as $members) {
    foreach ($members as $uid => $stat) {
        $people[$uid] = $data['names'][$uid] ?? get_string('deleteduser', 'mod_kanban');
    }
}
if ($person && !isset($people[$person])) {
    throw new moodle_exception('teamdenied', 'mod_kanban');
}
$sections = report_table::build($data, $person, $filter, $personal);
$params = compact('id', 'group', 'person', 'filter', 'archive');
$title = report_table::label('report') . ' · ' . format_string($board->name);
$scope = format_string($course->fullname) . ' · ' . ($group ? $groups[$group] : report_table::label('all')) .
    ' · ' . ($personal ? fullname($USER) : ($people[$person] ?? report_table::label('all'))) .
    ' · ' . report_table::label($filter) . ($archive ? ' · ' . get_string('taskarchive', 'mod_kanban') : '');
$stamp = userdate(time()) . ' · ' . core_date::get_user_timezone_object()->getName();
$meta = [$title, $scope, $stamp, report_table::label('method')];
if ($format) {
    require_sesskey();
    require_capability('mod/kanban:viewdashboard', $context);
    require_capability('mod/kanban:viewcontribution', $context);
    exporter::send($format, $id, $meta, $sections);
    exit;
}
$PAGE->set_context($context);
$PAGE->set_url('/mod/kanban/report.php', $params);
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));
$options = static function (array $values, $selected): array {
    $items = [];
    foreach ($values as $value => $name) {
        $items[] = ['value' => $value, 'name' => $name, 'selected' => (string)$selected === (string)$value];
    }
    return $items;
};
$filters = [];
foreach (report_table::FILTERS as $key) {
    if ($key !== 'reviewer' || $personal) {
        $filters[$key] = report_table::label($key);
    }
}
$view = compact('id', 'sections', 'scope', 'stamp', 'title', 'personal', 'archive');
$view['groups'] = $options([0 => report_table::label('all')] + $groups, $group);
$view['people'] = $options([0 => report_table::label('all')] + $people, $person);
$view['filters'] = $options($filters, $filter);
$view['back'] = (new moodle_url(
    $personal ? '/mod/kanban/view.php' : '/mod/kanban/dashboard.php',
    ['id' => $id, 'group' => $group]
))->out(false);
if (!$personal) {
    foreach (['xlsx', 'pdf'] as $kind) {
        $view[$kind] = (new moodle_url('/mod/kanban/report.php', $params +
            ['export' => $kind, 'sesskey' => sesskey()]))->out(false);
    }
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_kanban/report', $view);
echo $OUTPUT->footer();
