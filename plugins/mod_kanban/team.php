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
if (!$deadline && data_submitted() && optional_param('useexisting', 0, PARAM_BOOL)) {
    require_sesskey();
    $existing = required_param('existinggroup', PARAM_INT);
    $selected = \mod_kanban\local\board_groups::create($cm, '', $existing);
    redirect(new moodle_url('/mod/kanban/team.php', ['id' => $id, 'groupid' => $selected]));
}
if (!$deadline && data_submitted() && optional_param('transfer', 0, PARAM_BOOL)) {
    require_sesskey();
    \mod_kanban\local\team_profile::transfer(
        $cm,
        $groupid,
        required_param('destination', PARAM_INT),
        required_param('student', PARAM_INT),
        required_param('reason', PARAM_TEXT),
        required_param('version', PARAM_INT)
    );
    redirect(
        new moodle_url('/mod/kanban/team.php', ['id' => $id, 'groupid' => $groupid]),
        get_string('teamsaved', 'mod_kanban')
    );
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
    'locked' => board_team::locked($board, $context, $groupid, true), 'deadline' => $deadline,
];
$readonly = !$teacher && !$nav['teamleader'];
if (
    $groupid && (!groups_get_activity_groupmode($cm) ||
        !isset(\mod_kanban\local\board_groups::visible($cm)[$groupid]) ||
        !kanban_user_has_group_access($cm, $groupid, $context))
) {
    throw new moodle_exception('teamdenied', 'mod_kanban');
}
if ($groupid && $DB->record_exists('groups', ['id' => $groupid, 'courseid' => $course->id])) {
    $data['groupname'] = format_string(groups_get_group_name($groupid));
}
if ($deadline) {
    require_capability('mod/kanban:managecards', $context);
    $zone = core_date::get_user_timezone_object();
    $data['zone'] = $zone->getName();
    $settings = \mod_kanban\local\project_schedule::read($board);
    $viewer = has_capability('moodle/site:accessallgroups', $context) ? 0 : $USER->id;
    $groups = groups_get_activity_groupmode($cm) ? \mod_kanban\local\board_groups::visible($cm, $viewer) : [];
    if (data_submitted()) {
        require_sesskey();
        $version = required_param('version', PARAM_INT);
        $parse = static function ($name) use ($zone) {
            return \mod_kanban\local\project_schedule::parse(required_param($name, PARAM_RAW_TRIMMED), $zone);
        };
        if (optional_param('extend', 0, PARAM_BOOL)) {
            $target = required_param('targetgroup', PARAM_INT);
            if (!$target || !isset($groups[$target])) {
                throw new moodle_exception('teamchoosegroup', 'mod_kanban');
            }
            \mod_kanban\local\project_schedule::save($cm, [
                'due' => $parse('extensiondue'), 'close' => $parse('extensionclose'),
            ], $version, $target, required_param('reason', PARAM_TEXT));
        } else {
            \mod_kanban\local\project_schedule::save($cm, [
                'registration' => $parse('registration'), 'due' => $parse('due'), 'close' => $parse('deadline'),
                'late' => optional_param('late', false, PARAM_BOOL),
                'pending' => optional_param('pending', false, PARAM_BOOL),
                'assignment' => optional_param('assignment', false, PARAM_BOOL),
            ], $version);
        }
        redirect($back);
    }
    foreach (['registration', 'due', 'close'] as $key) {
        $data['dates'][] = ['name' => $key === 'close' ? 'deadline' : $key,
            'label' => get_string('schedule' . $key, 'mod_kanban'),
            'value' => $settings[$key] ? (new DateTimeImmutable('@' . $settings[$key]))->setTimezone($zone)
                ->format('Y-m-d\TH:i') : ''];
    }
    foreach (['late', 'pending', 'assignment'] as $key) {
        $data['options'][] = ['name' => $key, 'checked' => $settings[$key],
            'label' => get_string('schedule' . $key, 'mod_kanban')];
    }
    $data['version'] = $settings['version'];
    $data['hasgroups'] = !empty($groups);
    foreach ($groups as $group) {
        $dates = \mod_kanban\local\project_schedule::dates($settings, (int)$group->id);
        $data['targets'][] = ['id' => $group->id, 'name' => format_string($group->name),
            'due' => $dates['due'] ? userdate($dates['due']) : get_string('noduedate', 'mod_kanban')];
    }
    foreach (array_reverse($settings['log']) as $entry) {
        if (isset($groups[$entry['group']])) {
            $data['extensions'][] = ['name' => format_string($groups[$entry['group']]->name),
                'date' => userdate($entry['time']), 'reason' => $entry['reason'],
                'due' => userdate($entry['after']['due'])];
        }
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
        && has_capability('moodle/course:manageactivities', $context)
        && ($cm->groupingid || !groups_get_activity_groupmode($cm) || has_capability('moodle/site:accessallgroups', $context));
    if ($data['cancreate'] && has_capability('moodle/site:accessallgroups', $context)) {
        foreach (\mod_kanban\local\board_groups::available($cm) as $candidate) {
            $data['existing'][] = ['gid' => $candidate->id, 'name' => format_string($candidate->name)];
        }
        $data['hasexisting'] = !empty($data['existing']);
    }
    $data['setupcreate'] = $data['cancreate'] && optional_param('setupcreate', 0, PARAM_BOOL);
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
    if (!$groupid && groups_get_activity_groupmode($cm)) {
        $data['choosegroup'] = true;
        $data['nogroups'] = !$groups;
    } else {
        if (data_submitted()) {
            require_sesskey();
            $options = ['version' => required_param('version', PARAM_INT)];
            if ($teacher) {
                $options += [
                    'topic' => trim(required_param('topic', PARAM_TEXT)),
                    'summary' => trim(required_param('summary', PARAM_TEXT)),
                    'minimum' => required_param('minimum', PARAM_INT),
                    'sealed' => (bool)optional_param('sealed', 0, PARAM_BOOL),
                ];
            }
            try {
                $ok = board_team::save(
                    $cm,
                    $groupid,
                    $teacher ? required_param('leader', PARAM_INT) : (int)$USER->id,
                    optional_param_array('members', [], PARAM_INT),
                    $teacher ? required_param('teamlimit', PARAM_INT) : null,
                    $options
                );
            } catch (moodle_exception $error) {
                if ($error->errorcode !== 'g1stale') {
                    throw $error;
                }
                redirect($PAGE->url, get_string('g1stale', 'mod_kanban'), null, \core\output\notification::NOTIFY_WARNING);
            }
            redirect(
                $PAGE->url,
                get_string($ok ? 'teamsaved' : 'teamnosend', 'mod_kanban'),
                null,
                $ok ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
            );
        }
        $users = board_team::roster($cm, $groupid);
        $roles = board_team::roles($cm, $groupid);
        if ($data['locked']) {
            $users = array_intersect_key($users, array_intersect($roles, ['leader', 'member']));
        }
        $data['unassigned'] = !array_intersect_key(array_intersect($roles, ['leader']), $users);
        $data['count'] = count(array_intersect_key(array_intersect($roles, ['leader', 'member']), $users));
        foreach ($users as $user) {
            $role = $roles[$user->id] ?? '';
            if ($teacher && $data['managed'] && $role === 'member') {
                $data['movable'][] = ['uid' => $user->id, 'name' => fullname($user)];
            }
            $data['people'][] = ['uid' => $user->id, 'name' => fullname($user),
                'leader' => $role === 'leader', 'member' => in_array($role, ['leader', 'member'], true)];
        }
    }
}
if (!$deadline && (!$readonly || !empty($data['people']))) {
    if (empty($data['choosegroup'])) {
        $profile = \mod_kanban\local\team_profile::read($board->id, $groupid);
        $data += $profile;
        $data['externalgroup'] = $groupid && !\mod_kanban\local\board_groups::managed($cm, $groupid);
        if (
            !empty($data['movable']) && !$profile['sealed'] &&
                has_capability('moodle/course:managegroups', context_course::instance($course->id))
        ) {
            foreach ($groups as $target) {
                if (
                    (int)$target->id !== $groupid && \mod_kanban\local\board_groups::managed($cm, $target->id) &&
                        !\mod_kanban\local\team_profile::read($board->id, $target->id)['sealed']
                ) {
                    $data['destinations'][] = ['gid' => $target->id, 'name' => format_string($target->name)];
                }
            }
            $data['cantransfer'] = !empty($data['destinations']);
        }
        $settings = \mod_kanban\local\project_schedule::read($board);
        $dates = \mod_kanban\local\project_schedule::dates($settings, $groupid);
        $gate = \mod_kanban\local\final_work::gate($board, $groupid, $settings, time());
        if ($settings['assignment']) {
            $target = \mod_kanban\local\final_work::destination($board, $cm, $groupid, $gate);
            $receipt = ($target['status'] ?? '') === 'assignconfirmed' ? 'finalconfirmed' : '';
            $data['profiledue'] = $target['due'] ?? '';
        } else {
            $latest = kanban_final_file_rows($cm, $groupid)[0] ?? [];
            $receipt = \mod_kanban\local\final_work::status($gate, $latest['latest'] ?? [], !empty($latest['files']));
            $data['profiledue'] = $dates['due'] ? userdate($dates['due']) : '';
        }
        $scope = ['kanbanid' => $board->id, 'groupid' => $groupid];
        $stats = ['total' => $DB->count_records('kanban_cards', $scope) -
            $DB->count_records('kanban_cards', $scope + ['workflow_state' => 'archived']),
            'done' => $DB->count_records('kanban_cards', $scope + ['workflow_state' => 'completed']),
            'waiting' => $DB->count_records('kanban_cards', $scope + ['workflow_state' => 'review'])];
        $data['progress'] = $stats['done'] . ' / ' . $stats['total'];
        $leader = \mod_kanban\local\task_policy::leader($cm, (object)['groupid' => $groupid]);
        $data['stage'] = get_string(\mod_kanban\local\team_profile::stage(
            $stats,
            (bool)$leader,
            $profile['sealed'],
            $receipt
        ), 'mod_kanban');
    }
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
    'teacher_dashboard_url' => (new moodle_url('/mod/kanban/teacher_dashboard.php'))->out(false),
]);
echo $OUTPUT->render_from_template('mod_kanban/team', $data);
echo $OUTPUT->footer();
