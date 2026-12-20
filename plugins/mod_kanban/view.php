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
 * View implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$requestedcardid = optional_param('cardid', 0, PARAM_INT);
$requestedsubtaskid = optional_param('subtaskid', 0, PARAM_INT);
$requestedcommentid = optional_param('commentid', 0, PARAM_INT);
$requestedtab = optional_param('tab', '', PARAM_ALPHANUMEXT);
$ignoregroup = optional_param('ignoregroup', 0, PARAM_BOOL);

$cm = get_coursemodule_from_id('kanban', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
$creator = !empty($kanban->creatorid) ? $DB->get_record('user', ['id' => $kanban->creatorid]) : false;

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/kanban:view', $context);
kanban_require_single_group_membership($cm);

$PAGE->set_url('/mod/kanban/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($kanban->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->requires->css(new moodle_url('/mod/kanban/styles.css', ['v' => '2026121901']));

$canaccessallgroups = has_capability('moodle/site:accessallgroups', $context);
// Ignore-group links are used by teachers from the dashboard. Never let a
// participant turn a group-scoped board into an unfiltered board via URL.
$currentgroup = ($ignoregroup && $canaccessallgroups) ? 0 : groups_get_activity_group($cm, true);
if (!$canaccessallgroups && groups_get_activity_groupmode($cm)) {
    $available = \mod_kanban\local\board_groups::visible($cm, $USER->id);
    if (!isset($available[$currentgroup])) {
        $currentgroup = (int)array_key_first($available);
    }
}
$autopencardid = 0;
$autopensubtaskid = 0;
$autoopencommentid = 0;
$autoopentab = '';
if ($requestedcardid) {
    $requestedcard = $DB->get_record('kanban_cards', [
        'id' => $requestedcardid,
        'kanbanid' => $kanban->id,
    ]);
    if (
        $requestedcard && kanban_user_has_group_access($cm, $requestedcard->groupid, $context) &&
            (!$currentgroup || (int)$requestedcard->groupid === (int)$currentgroup)
    ) {
        $autopencardid = (int)$requestedcard->id;
        if (
            $requestedsubtaskid && $DB->record_exists('kanban_card_subtasks', [
                'id' => $requestedsubtaskid, 'cardid' => $autopencardid])
        ) {
            $autopensubtaskid = $requestedsubtaskid;
        }
        if (
            $requestedcommentid && $DB->record_exists('kanban_card_comments', [
                'id' => $requestedcommentid, 'cardid' => $autopencardid])
        ) {
            $autoopencommentid = $requestedcommentid;
        }
        if ($requestedtab === 'contribution') {
            $autoopentab = 'contribution';
        }
    }
}
kanban_ensure_default_columns($kanban->id);
$columns = $DB->get_records('kanban_columns', ['kanbanid' => $kanban->id], 'sortorder ASC, id ASC');

// Cột cuối cùng (thường là Done).
$donecol = end($columns);
$donecolid = $donecol ? $donecol->id : 0;

$boardlocked = \mod_kanban\local\board_team::locked($kanban, $context);
$teamgroup = (int)$currentgroup;
if (!$teamgroup && groups_get_activity_groupmode($cm)) {
    $availablegroups = \mod_kanban\local\board_groups::visible($cm, $canaccessallgroups ? 0 : $USER->id);
    if (count($availablegroups) === 1) {
        $teamgroup = (int)array_key_first($availablegroups);
    }
}
$teamleader = \mod_kanban\local\board_team::is_leader($cm, $teamgroup);
$allowedgroupids = null;
if (!$canaccessallgroups) {
    $allowedgroupids = groups_get_activity_groupmode($cm)
        ? array_keys(\mod_kanban\local\board_groups::visible($cm, $USER->id))
        : (kanban_user_has_group_access($cm, 0, $context) ? [0] : []);
}
$teamroles = \mod_kanban\local\board_team::picker_roles($cm, $teamgroup);
$groupmembers = [];
$currentgroupname = '';
if ($currentgroup > 0 && kanban_user_has_group_access($cm, $currentgroup, $context)) {
    $currentgrouprecord = $DB->get_record('groups', [
        'id' => $currentgroup,
        'courseid' => $course->id,
    ], 'id, name');
    if ($currentgrouprecord) {
        $currentgroupname = format_string($currentgrouprecord->name);
        foreach (
            groups_get_members(
                $currentgroup,
                'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename',
                'u.lastname, u.firstname'
            ) as $member
        ) {
            $groupmembers[] = [
                'fullname' => fullname($member),
                'teamlead' => ($teamroles[$member->id] ?? '') === 'leader',
                'inteam' => ($teamroles[$member->id] ?? '') === 'member',
            ];
        }
    }
}
$batch = \mod_kanban\local\board_repository::load_board_batch(
    (int)$kanban->id,
    $context,
    (int)$currentgroup,
    $allowedgroupids
);
$cardsbycolumn = [];
foreach ($batch['cards'] as $card) {
    $cardsbycolumn[(int)$card->columnid][] = $card;
}

// Only aggregate work for cards already visible to this viewer.
$workcounts = [];
$worktable = new xmldb_table('kanban_card_subtasks');
if (
    $batch['cards'] && $DB->get_manager()->table_exists($worktable)
    && $DB->get_manager()->field_exists($worktable, new xmldb_field('status'))
) {
    [$insql, $params] = $DB->get_in_or_equal(array_column($batch['cards'], 'id'));
    $workcounts = $DB->get_records_sql("SELECT cardid, COUNT(*) AS total,
            SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) AS approved
        FROM {kanban_card_subtasks} WHERE cardid $insql GROUP BY cardid", $params);
}
$avatars = [];
foreach ($batch['users'] as $user) {
    if (!empty($user->picture)) {
        $avatars[$user->id] = (new user_picture($user))->get_url($PAGE)->out(false);
    }
}
$reviewcards = [];
$columndata = [];
foreach ($columns as $col) {
    $cards = $cardsbycolumn[(int)$col->id] ?? [];
    $cardlist = [];
    foreach ($cards as $card) {
        // Kiểm tra trễ hạn và sắp đến hạn.
        $isdone = ($card->columnid == $donecolid);
        $state = \mod_kanban\local\dashboard_stats::state($card, [$col->id => $col->statekey], (int)$donecolid);
        $isoverdue = \mod_kanban\local\dashboard_stats::overdue($state, (int)$card->duedate, time());
        $isduesoon = !$isoverdue && in_array($state, ['notstarted', 'inprogress'], true)
            && $card->duedate > 0 && $card->duedate <= time() + 48 * HOURSECS;
        $commentcount = $batch['commentcounts'][(int)$card->id] ?? 0;
        $hasfeedback = $commentcount > 0;
        $attachmentcount = $batch['attachmentcounts'][(int)$card->id] ?? 0;
        $assigneeids = $batch['assignees'][(int)$card->id] ?? [];
        $assigneenames = implode(', ', array_filter(array_map(function ($uid) use ($batch) {
            return isset($batch['users'][$uid]) ? fullname($batch['users'][$uid]) : '';
        }, $assigneeids)));
        $groupname = !empty($card->groupid) && isset($batch['groups'][(int)$card->groupid])
            ? $batch['groups'][(int)$card->groupid]->name : '';
        $cardcreator = !empty($card->creatorid) && isset($batch['users'][(int)$card->creatorid])
            ? $batch['users'][(int)$card->creatorid] : false;
        $leader = !empty($card->group_leaderid) && isset($batch['users'][(int)$card->group_leaderid])
            ? $batch['users'][(int)$card->group_leaderid] : false;

        $work = $workcounts[$card->id] ?? null;
        $item = [
            'reviewblocked' => $work && $work->approved < $work->total,
            'worktotal' => $work->total ?? 0,
            'approved' => $work->approved ?? 0,
            'workpercent' => $work ? round(100 * $work->approved / $work->total) : 0,
            'avatar' => $avatars[$assigneeids[0] ?? 0] ?? '',
            'initial' => core_text::strtoupper(core_text::substr($assigneenames, 0, 1)),
            'cover' => $batch['covers'][$card->id] ?? '',
            'id' => $card->id,
            'groupid' => (int)$card->groupid,
            'is_pinned' => !empty($card->pinned),
            'sortorder' => (int)$card->sortorder,
            'can_confirm' => !$boardlocked && ($card->workflow_state ?? '') === 'review' &&
                (has_capability('mod/kanban:managecards', $context) || ($teamleader && $teamgroup === (int)$card->groupid)),
            'can_pin' => !$boardlocked && has_capability('mod/kanban:updateprogress', $context) && (
                has_capability('mod/kanban:managecards', $context) ||
                (int)($card->group_leaderid ?? 0) === (int)$USER->id ||
                empty($assigneeids) ||
                in_array((int)$USER->id, $assigneeids, true)
            ),
            'column_title' => format_string($col->title),
            'title' => format_string($card->title),
            'title_raw' => $card->title,
            'description' => format_text($card->description, FORMAT_MOODLE),
            'description_raw' => $card->description ?? '',
            'group_name' => $groupname ?: '',
            'assignee_names' => $assigneenames,
            'assignee_ids' => implode(',', $assigneeids),
            'group_leaderid' => (int)($card->group_leaderid ?? 0),
            'group_leader_name' => $leader ? fullname($leader) : '',
            'duedate_raw' => (int)($card->duedate ?? 0),
            'duedate_formatted' => $card->duedate ? userdate($card->duedate, '%d/%m/%Y %H:%M') : null,
            'is_overdue' => $isoverdue,
            'is_due_soon' => $isduesoon,
            'has_feedback' => $hasfeedback,
            'comment_count' => $commentcount,
            'attachment_count' => $attachmentcount,
            'has_comments' => $commentcount > 0,
            'has_attachments' => $attachmentcount > 0,
            'priority' => $card->priority ?? 'medium',
            'priority_high' => ($card->priority ?? 'medium') === 'high',
            'priority_medium' => ($card->priority ?? 'medium') === 'medium',
            'priority_low' => ($card->priority ?? 'medium') === 'low',
            'is_mine' => in_array((int)$USER->id, $assigneeids, true),
            'is_unassigned' => empty($assigneeids),
            'taskurl' => $card->task_url ?? '',
            'submissionurl' => $card->submission_url ?? '',
            'workflow_state' => $card->workflow_state ?? 'notstarted',
            'is_workflow_review' => ($card->workflow_state ?? '') === 'review',
            'revision_count' => (int)($card->revisioncount ?? 0),
            'timemodified_raw' => (int)$card->timemodified,
            'creator_name' => $cardcreator ? fullname($cardcreator) : get_string('unknowncreator', 'mod_kanban'),
            'timecreated_formatted' => userdate($card->timecreated),
            'timemodified_formatted' => userdate($card->timemodified),
        ];
        if (($card->workflow_state ?? '') === 'review' || ($col->statekey ?? '') === 'review') {
            $item['can_update_progress'] = false;
            $reviewcards[] = $item;
        } else {
            $cardlist[] = $item;
        }
    }

    if (($col->statekey ?? '') === 'review') {
        continue;
    }
    $columndata[] = [
        'allow_add' => has_capability('mod/kanban:managecards', $context) ||
            ($teamleader && !$boardlocked && $col->statekey === 'notstarted'),
        'statekey' => $col->statekey ?? '',
        'icon' => ['notstarted' => 'tasks', 'inprogress' => 'play', 'completed' => 'check'][$col->statekey ?? ''] ?? 'list',
        'id' => $col->id,
        'title' => format_string($col->title),
        'color' => $col->color,
        'description' => format_text($col->description ?? '', FORMAT_PLAIN),
        'card_count' => count($cardlist),
        'wip_limit' => $col->wip_limit,
        'has_cards' => !empty($cardlist),
        'cards' => $cardlist,
    ];
}

usort($reviewcards, static function ($left, $right) {
    return $right['is_pinned'] <=> $left['is_pinned'];
});

// Review is a workflow queue, never a writable drop target or a persisted column.
$position = array_search('completed', array_column($columndata, 'statekey'), true);
array_splice($columndata, $position === false ? count($columndata) : max(1, $position), 0, [[
    'reviewqueue' => true, 'statekey' => 'review', 'icon' => 'clock-o',
    'title' => get_string('kb_review', 'mod_kanban'), 'card_count' => count($reviewcards),
    'has_cards' => !empty($reviewcards), 'cards' => $reviewcards,
]]);

$finalsubmissionactions = [];
$cansubmitfinal = false;
$isteacher = has_capability('mod/kanban:managecards', $context);
if ($isteacher && empty($currentgroup) && groups_get_activity_groupmode($cm)) {
    $useridfilter = has_capability('moodle/site:accessallgroups', $context) ? 0 : $USER->id;
    $completedgroups = kanban_completed_groups((int)$kanban->id);
    foreach (\mod_kanban\local\board_groups::visible($cm, $useridfilter) as $submissiongroup) {
        $submissiongroupid = (int)$submissiongroup->id;
        $iscomplete = isset($completedgroups[$submissiongroupid]);
        $finalsubmissionactions[] = [
            'groupid' => $submissiongroupid,
            'label' => get_string('finalsubmission_button_group', 'mod_kanban', format_string($submissiongroup->name)),
            'is_complete' => $iscomplete,
        ];
        $cansubmitfinal = $cansubmitfinal || $iscomplete;
    }
} else if (kanban_can_submit_final_work($kanban, $cm, (int)$currentgroup, $context)) {
    $iscomplete = kanban_group_work_is_complete((int)$kanban->id, (int)$currentgroup);
    $finalsubmissionactions[] = [
        'groupid' => (int)$currentgroup,
        'label' => get_string('finalsubmission_button', 'mod_kanban'),
        'is_complete' => $iscomplete,
    ];
    $cansubmitfinal = $iscomplete;
}
$finalsubmissionfiles = kanban_final_file_rows($cm, (int)$currentgroup);
$linkedassignment = kanban_get_linked_assignment_info($kanban);
$assignmentcontext = null;
if ($linkedassignment) {
    $assignmentcontext = [
        'name' => $linkedassignment['name'],
        'url' => $linkedassignment['url'],
        'duedate_formatted' => $linkedassignment['duedate']
            ? userdate($linkedassignment['duedate'], '%d/%m/%Y %H:%M') : null,
    ];
}

// Filter within the same permitted roster used for card assignment.
$canassign = $teamleader && !$boardlocked;
if ($canassign) {
    $assigneemembers = [];
    foreach (\mod_kanban\local\board_team::assignment_roster($cm, $teamgroup) as $member) {
        $assigneemembers[] = ['id' => (int)$member->id, 'fullname' => fullname($member)];
    }
} else {
    $assigneemembers = kanban_get_group_members_for_assignee_selection($cm);
}
$assigneegroups = [];
if ($assigneemembers && $canaccessallgroups && !$currentgroup && has_capability('mod/kanban:managecards', $context)) {
    $groups = \mod_kanban\local\board_groups::visible($cm, 0);
    if ($groups) {
        [$groupsql, $groupparams] = $DB->get_in_or_equal(array_keys($groups));
        $memberships = [];
        $rows = $DB->get_recordset_select('groups_members', "groupid $groupsql", $groupparams, '', 'userid, groupid');
        foreach ($rows as $row) {
            $memberships[$row->userid][] = (int)$row->groupid;
        }
        $rows->close();
        foreach ($assigneemembers as $index => $member) {
            $assigneemembers[$index]['picker_groups'] = implode(',', $memberships[$member['id']] ?? []);
        }
        foreach ($groups as $group) {
            $assigneegroups[] = ['id' => (int)$group->id, 'name' => format_string($group->name)];
        }
    }
}

if ($isteacher && array_intersect(['leader', 'member'], $teamroles)) {
    $assigneegroups[] = ['id' => 'team', 'name' => get_string('teamonly', 'mod_kanban')];
    foreach ($assigneemembers as $index => $member) {
        if (in_array($teamroles[$member['id']] ?? '', ['leader', 'member'], true)) {
            $assigneemembers[$index]['picker_groups'] = trim(($member['picker_groups'] ?? '') . ',team', ',');
        }
    }
}
$activityfiles = [];
foreach (get_file_storage()->get_area_files($context->id, 'mod_kanban', 'activityfiles', 0, 'filename', false) as $file) {
    $activityfiles[] = [
        'name' => $file->get_filename(),
        'url' => moodle_url::make_pluginfile_url(
            $context->id,
            'mod_kanban',
            'activityfiles',
            0,
            '/',
            $file->get_filename(),
            true
        )->out(false),
    ];
}
$PAGE->activityheader->set_description('');
$templatecontext = \mod_kanban\local\board_team::navigation($cm, $teamgroup) + [
    'activityfiles' => $activityfiles,
    'caneditinfo' => has_capability('moodle/course:manageactivities', $context),
    'can_read_work' => has_capability('mod/kanban:updateprogress', $context),
    'cmid' => $cm->id,
    'currentuserid' => (int)$USER->id,
    'can_manage_cards' => has_capability('mod/kanban:managecards', $context),
    'kanbanid' => $kanban->id,
    'kanbanname' => format_string($kanban->name),
    'linkedassignment' => $assignmentcontext,
    'creatorname' => $creator ? fullname($creator) : get_string('unknowncreator', 'mod_kanban'),
    'intro' => html_is_blank($kanban->intro ?? '') ? '' : format_module_intro('kanban', $kanban, $cm->id),
    'can_manage' => has_capability('mod/kanban:managecards', $context),
    'boardlocked' => $boardlocked,
    'boarddeadline' => empty($kanban->boarddeadline) ? '' : userdate($kanban->boarddeadline),
    'deadlineurl' => (new moodle_url('/mod/kanban/team.php', ['id' => $cm->id, 'mode' => 'deadline']))->out(false),
    'boardactive' => true,
    'can_confirm_any' => !$boardlocked && ($isteacher || $teamleader),
    'can_update_progress' => !$boardlocked && has_capability('mod/kanban:updateprogress', $context),
    'can_view_contribution' => has_capability('mod/kanban:viewcontribution', $context) ||
        (has_capability('mod/kanban:updateprogress', $context) &&
            ((int)($kanban->contrib_show_students ?? 1) > 0 || $DB->record_exists('kanban_cards', [
                'kanbanid' => (int)$kanban->id, 'group_leaderid' => (int)$USER->id,
            ]))),
    'can_manage_columns' => has_capability('mod/kanban:managecolumns', $context) ||
        has_capability('mod/kanban:viewdashboard', $context),
    'can_view_dashboard' => has_capability('mod/kanban:viewdashboard', $context),
    'is_teacher_view' => has_capability('mod/kanban:managecards', $context),
    'dashboard_url' => (new moodle_url('/mod/kanban/dashboard.php', ['id' => $cm->id, 'group' => $currentgroup]))->out(false),
    'teacher_dashboard_url' => (new moodle_url('/mod/kanban/teacher_dashboard.php'))->out(),
    'show_group_members' => $currentgroupname !== '',
    'currentgroupname' => $currentgroupname,
    'groupmembers' => $groupmembers,
    'has_group_members' => !empty($groupmembers),
    'assignee_members' => $assigneemembers,
    'picker_groups_list' => $assigneegroups,
    'picker_has_groups' => !empty($assigneegroups),
    'editpicker' => ['picker_prefix' => 'edit-'],
    'can_assign' => $isteacher || $canassign,
    'first_column_id' => $canassign ? (kanban_get_workflow_column_ids($kanban->id)['todo'] ?? 0) :
        ($columndata ? $columndata[0]['id'] : 0),
    'columns' => $columndata,
    'can_submit_final' => $cansubmitfinal,
    'sharedwork' => !empty($kanban->sharedwork),
    'has_final_submission_access' => !$boardlocked && !empty($finalsubmissionactions),
    'final_submission_actions' => $finalsubmissionactions,
    'has_final_submission_files' => !empty($finalsubmissionfiles),
    'final_submission_files' => $finalsubmissionfiles,
    'final_submission_groupid' => (int)$currentgroup,
];

// Preload every string used by amd/src/board.js so M.util.get_string() stays synchronous.
$PAGE->requires->strings_for_js([
    'loading', 'loadingattachments', 'nocomments', 'nohistory', 'activityloaderror',
    'nofiles', 'fileloaderror', 'deletefile', 'notitle', 'nodesc', 'overduealert',
    'duesoonalert', 'noduedate', 'unknown', 'errorgeneric', 'confirmdeletefile',
    'confirmdeletecard', 'columnnameprompt', 'columndescprompt', 'columncolorprompt',
    'columnwipprompt', 'confirmdeletecolumn', 'errornotjson', 'errorhttpcode',
    'required', 'error_duedate_past', 'dashboard_unassigned',
    'error_assignment_fields_required', 'submissionfile', 'taskfile', 'error_upload_empty',
    'revisioncommentrequired',
    'visiblecards',
    'group_leader_display',
    'group_leader_must_be_assignee',
    'subtask_saved', 'contribution_adjustment_saved', 'subtask_deleted', 'subtask_updated',
    'contribution_save_error', 'memberwork_updated',
    'finalsubmission_success', 'finalsubmission_notready', 'finalsubmission_invalidtype',
    'memberwork_create_help', 'memberwork_choose_assignee', 'memberwork_no_assignees',
    'setcover', 'removecover', 'reviewblocked',
    'pin_card', 'unpin_card', 'pin_error',
], 'mod_kanban');
$PAGE->requires->strings_for_js(['loading', 'dashboard_unassigned'], 'mod_kanban');
$PAGE->requires->js_call_amd('mod_kanban/board', 'init', [
    $cm->id, $kanban->id, $autopencardid, (int)$currentgroup, $autopensubtaskid, $autoopencommentid, $autoopentab,
]);

echo $OUTPUT->header();
$templatecontext['groupmenu'] = groups_print_activity_menu($cm, $PAGE->url, true);
echo $OUTPUT->render_from_template('mod_kanban/navigation', $templatecontext);
echo $OUTPUT->render_from_template('mod_kanban/board', $templatecontext);
echo $OUTPUT->footer();
