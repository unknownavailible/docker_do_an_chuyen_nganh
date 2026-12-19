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
 * Manage board teams and the board deadline.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_kanban\local\board_team;

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$deadline = optional_param('mode', 'team', PARAM_ALPHA) === 'deadline';
$cm = get_coursemodule_from_id('kanban', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, false, $cm);
$context = context_module::instance($id);
require_capability('mod/kanban:view', $context);
kanban_require_single_group_membership($cm);
$board = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
$teacher = has_capability('mod/kanban:managecards', $context);
$details = !$deadline && optional_param('details', 0, PARAM_BOOL);
if ($details) {
    require_capability('mod/kanban:managecards', $context);
}
if (!$deadline && data_submitted() && optional_param('renamegroup', 0, PARAM_BOOL)) {
    require_sesskey();
    \mod_kanban\local\board_groups::rename($cm, $groupid, required_param('groupname', PARAM_TEXT));
    redirect(new moodle_url('/mod/kanban/team.php', ['id' => $id, 'groupid' => $groupid, 'details' => 1]));
}
if (!$deadline && data_submitted() && optional_param('creategroup', 0, PARAM_BOOL)) {
    require_sesskey();
    $newgroup = \mod_kanban\local\board_groups::create($cm, required_param('groupname', PARAM_TEXT));
    redirect(new moodle_url('/mod/kanban/team.php', ['id' => $id, 'groupid' => $newgroup]));
}
if (!$deadline && !data_submitted()) {
    $groupid = board_team::resolve_group($cm, $groupid);
}
$back = new moodle_url('/mod/kanban/view.php', ['id' => $id]);
if ($groupid && groups_get_activity_groupmode($cm)) {
    $back->param('group', $groupid);
}
$nav = board_team::navigation($cm, $groupid);
$title = $deadline ? get_string('setboarddeadline', 'mod_kanban') : $nav['teamtitle'];
$PAGE->requires->css(new moodle_url('/mod/kanban/styles.css', ['v' => '2026122001']));
$PAGE->set_url('/mod/kanban/team.php', ['id' => $id, 'groupid' => $groupid, 'mode' => $deadline ? 'deadline' : 'team']);
$PAGE->set_context($context);
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');
$PAGE->requires->js_call_amd('mod_kanban/team', 'init');
$data = [
    'id' => $id, 'sesskey' => sesskey(), 'back' => $back->out(false), 'title' => $title,
    'board' => format_string($board->name), 'teacher' => $teacher, 'groupid' => $groupid,
    'locked' => board_team::locked($board, $context), 'deadline' => $deadline,
];
$readonly = !$teacher && !$nav['teamleader'];
if ($groupid && !kanban_user_has_group_access($cm, $groupid, $context)) {
    throw new moodle_exception('teamdenied', 'mod_kanban');
}
if ($groupid && $DB->record_exists('groups', ['id' => $groupid, 'courseid' => $course->id])) {
    $data['groupname'] = format_string(groups_get_group_name($groupid));
}
if ($deadline) {
    require_capability('mod/kanban:managecards', $context);
    $zone = core_date::get_user_timezone_object();
    $data['zone'] = $zone->getName();
    $data['time'] = $board->boarddeadline ?
        (new DateTimeImmutable('@' . $board->boarddeadline))->setTimezone($zone)->format('Y-m-d\TH:i') : '';
    if (data_submitted()) {
        require_sesskey();
        $value = required_param('deadline', PARAM_RAW_TRIMMED);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $zone);
        if ($value !== '' && (!$date || $date->format('Y-m-d\TH:i') !== $value || $date->getTimestamp() <= 0)) {
            throw new moodle_exception('teamtimeerror', 'mod_kanban');
        }
        board_team::set_deadline($cm, $value === '' ? 0 : $date->getTimestamp());
        redirect($back);
    }
} else if ($readonly) {
    if (data_submitted()) {
        throw new moodle_exception('teamdenied', 'mod_kanban');
    }
    $data['readonly'] = true;
    $data['people'] = board_team::members($cm, $groupid);
    $data['count'] = count($data['people']);
} else {
    $data['cancreate'] = $teacher && has_capability('moodle/course:managegroups', context_course::instance($course->id))
        && has_capability('moodle/course:manageactivities', $context);
    $data['firstgroup'] = !groups_get_activity_groupmode($cm);
    $data['managed'] = \mod_kanban\local\board_groups::managed($cm, $groupid);
    $viewer = has_capability('moodle/site:accessallgroups', $context) ? 0 : $USER->id;
    $groups = groups_get_activity_groupmode($cm) ? \mod_kanban\local\board_groups::visible($cm, $viewer) : [];
    if ($teacher && $groups) {
        foreach ($groups as $g) {
            $data['groups'][] = ['name' => format_string($g->name), 'selected' => $groupid === (int)$g->id,
                'url' => (new moodle_url('/mod/kanban/team.php', ['id' => $id, 'groupid' => $g->id]))->out(false)];
        }
    }
    if ($groups && !$groupid) {
        $data['choosegroup'] = true;
    } else {
        $users = board_team::roster($cm, $groupid);
        if (data_submitted()) {
            require_sesskey();
            $ok = board_team::save(
                $cm,
                $groupid,
                $teacher ? required_param('leader', PARAM_INT) : (int)$USER->id,
                optional_param_array('members', [], PARAM_INT),
                $teacher ? optional_param('teamlimit', 0, PARAM_INT) : null
            );
            redirect(
                $PAGE->url,
                get_string($ok ? 'teamsaved' : 'teamnosend', 'mod_kanban'),
                null,
                $ok ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
            );
        }
        $roles = board_team::roles($cm, $groupid);
        $data['unassigned'] = !array_intersect_key(array_intersect($roles, ['leader']), $users);
        $data['count'] = count(array_intersect_key(array_intersect($roles, ['leader', 'member']), $users));
        foreach ($users as $user) {
            $role = $roles[$user->id] ?? '';
            $data['people'][] = ['uid' => $user->id, 'name' => fullname($user),
                'leader' => $role === 'leader', 'member' => in_array($role, ['leader', 'member'], true)];
        }
    }
}
if (!$deadline && (!$readonly || !empty($data['people']))) {
    $data['limit'] = (int)$DB->get_field('kanban_team_limits', 'teamlimit', [
        'kanbanid' => $board->id, 'groupid' => $groupid,
    ]);
    $data['limited'] = $data['limit'] > 0;
}
if ($teacher && !$deadline) {
    $teams = \mod_kanban\local\team_details::overview($cm, $board);
    $data['teams'] = array_values($teams);
    $data['hasteams'] = !empty($teams);
    if ($details) {
        if (!isset($teams[$groupid])) {
            throw new moodle_exception('teamdenied', 'mod_kanban');
        }
        $data['detail'] = $teams[$groupid] + \mod_kanban\local\team_details::load($cm, $groupid);
        foreach (['info', 'members', 'tasks', 'history'] as $key) {
            $data['detail']['tabs'][] = [
                'key' => $key, 'label' => get_string('td' . $key, 'mod_kanban'), 'active' => $key === 'info',
            ];
        }
        $data['detail']['canrename'] = $groupid &&
            has_capability('moodle/course:managegroups', context_course::instance($course->id));
    }
    $PAGE->requires->js_call_amd('mod_kanban/team_details', 'init');
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_kanban/navigation', $nav + [
    'kanbanname' => format_string($board->name), 'cmid' => $id, 'teamactive' => !$deadline,
    'can_view_dashboard' => has_capability('mod/kanban:viewdashboard', $context),
    'dashboard_url' => (new moodle_url('/mod/kanban/dashboard.php', ['id' => $id, 'group' => $groupid]))->out(false),
    'teacher_dashboard_url' => (new moodle_url('/mod/kanban/teacher_dashboard.php'))->out(false),
]);
echo $OUTPUT->render_from_template('mod_kanban/team', $data);
echo $OUTPUT->footer();
