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
    $currentgroup = (int)array_key_first(\mod_kanban\local\board_groups::visible($cm, $USER->id));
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
if ($requestedcardid && !$autopencardid) {
    throw new moodle_exception('g1link', 'mod_kanban');
}

$columns = $DB->get_records('kanban_columns', ['kanbanid' => $kanban->id], 'sortorder ASC, id ASC');

$now = time();

$boardlocked = \mod_kanban\local\board_team::locked($kanban, $context, (int)$currentgroup);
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
$tasktypes = \mod_kanban\local\task_type::for_cards(array_keys($batch['cards']));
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
$archivedcards = [];
$workflowcolumns = kanban_get_workflow_column_ids($kanban->id);
$canmanage = has_capability('mod/kanban:managecards', $context);
$canprogress = !$boardlocked && has_capability('mod/kanban:updateprogress', $context);
$leadersbygroup = [];
$columndata = [];
$filterpeople = [];
$filtertimezone = core_date::get_user_timezone_object();
foreach ($columns as $col) {
    $columnlabel = kanban_column_label($col);
    $cards = $cardsbycolumn[(int)$col->id] ?? [];
    $cardlist = [];
    foreach ($cards as $card) {
        $status = $card->workflow_state ?: ($col->statekey ?? '');
        if (!$status && (int)$col->id === ($workflowcolumns['done'] ?? 0)) {
            $status = 'completed';
        }
        $urgency = \mod_kanban\local\contribution\ledger::due_state($status, (int)$card->duedate, $now);
        $commentcount = $batch['commentcounts'][(int)$card->id] ?? 0;
        $hasfeedback = $commentcount > 0;
        $attachmentcount = $batch['attachmentcounts'][(int)$card->id] ?? 0;
        $assigneeids = $batch['assignees'][(int)$card->id] ?? [];
        if (!$assigneeids && !empty($card->assigned_to)) {
            $assigneeids = [(int)$card->assigned_to];
        }
        // Only offer people already visible on this board.
        foreach ($assigneeids as $uid) {
            if (isset($batch['users'][$uid])) {
                $filterpeople[$uid] ??= ['id' => $uid, 'name' => fullname($batch['users'][$uid])];
            }
        }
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
        $type = $tasktypes[$card->id];
        $state = $card->workflow_state;
        $archived = $state === 'archived';
        $editable = $canprogress && \mod_kanban\local\task_policy::editable($card, $cm, $context, $type);
        $leadersbygroup[$card->groupid] ??= \mod_kanban\local\task_policy::leader($cm, $card);
        $currentleader = $leadersbygroup[$card->groupid];
        $mine = in_array((int)$USER->id, $assigneeids, true);
        $maystart = $canprogress && ($canmanage || $mine || !$assigneeids || $currentleader === (int)$USER->id);
        $maysubmit = $canprogress && in_array($state, ['inprogress', 'revision'], true) &&
            (($canmanage && $type === 'legacy') || (!$canmanage && ($currentleader === (int)$USER->id ||
                ($mine && (!$currentleader || $type === 'internal')))));
        $next = $maysubmit ? 'review' : (($maystart && ($state === 'notstarted' ||
            ($state === 'completed' && $canmanage))) ? 'inprogress' : '');
        $item = [
            'tasktypelabel' => get_string('tasktype_' . $tasktypes[$card->id], 'mod_kanban'),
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
            'can_confirm' => $canprogress && $state === 'review' &&
                \mod_kanban\local\task_policy::reviewer($card, $cm, $context, $type),
            'can_edit_task' => $editable,
            'can_pin' => $editable,
            'can_update_progress' => $maystart && !$archived && ($state !== 'completed' || $canmanage),
            'nextstate' => $next,
            'is_revision' => $state === 'revision',
            'archived' => $archived,
            'column_title' => $archived ? get_string('taskarchived', 'mod_kanban') :
                ($state === 'review' ? get_string('workflow_review', 'mod_kanban') : $columnlabel),
            'title' => format_string($card->title),
            'title_raw' => $card->title,
            'description' => format_text($card->description, FORMAT_MOODLE),
            'description_raw' => $card->description ?? '',
            'group_name' => $groupname ?: '',
            'assignee_names' => $assigneenames,
            'assignee_ids' => implode(',', $assigneeids),
            'group_leaderid' => (int)($card->group_leaderid ?? 0),
            'group_leader_name' => $leader ? fullname($leader) : '',
            'due_day' => $card->duedate ? (new DateTimeImmutable('@' . $card->duedate))
                ->setTimezone($filtertimezone)->format('Y-m-d') : '',
            'filterstate' => $archived ? 'archived' : (($col->statekey ?? '') === 'review' ? 'review' : $status),
            'duedate_raw' => (int)($card->duedate ?? 0),
            'duedate_formatted' => $card->duedate ? userdate($card->duedate, '%d/%m/%Y %H:%M') : null,
            'is_overdue' => $urgency === 'late',
            'is_due_soon' => $urgency === 'soon',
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
        if ($archived) {
            $archivedcards[] = $item;
        } else if (($card->workflow_state ?? '') === 'review' || ($col->statekey ?? '') === 'review') {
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
        'allow_add' => (int)$col->id === ($workflowcolumns['todo'] ?? 0) &&
            ($canmanage || ($teamleader && !$boardlocked)),
        'removable' => !in_array((int)$col->id, $workflowcolumns, true) && empty($col->statekey),
        'statekey' => $col->statekey ?? '',
        'icon' => ['notstarted' => 'tasks', 'inprogress' => 'play', 'completed' => 'check'][$col->statekey ?? ''] ?? 'list',
        'id' => $col->id,
        'title' => $columnlabel,
        'edittitle' => $col->title,
        'editdescription' => $col->description ?? '',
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
if ($archivedcards) {
    $columndata[] = [
        'reviewqueue' => true, 'statekey' => 'archived', 'icon' => 'archive',
        'title' => get_string('taskarchive', 'mod_kanban'), 'card_count' => count($archivedcards),
        'has_cards' => true, 'cards' => $archivedcards,
    ];
}

$finalsubmissionactions = [];
$cansubmitfinal = false;
$isteacher = has_capability('mod/kanban:managecards', $context);
$settings = \mod_kanban\local\project_schedule::read($kanban);
$finalsubmissionfiles = kanban_final_file_rows($cm, (int)$currentgroup);
$delivery = [];
if (($currentgroup || !groups_get_activity_groupmode($cm)) && kanban_final_group_access($cm, (int)$currentgroup, $context)) {
    $gate = \mod_kanban\local\final_work::gate($kanban, (int)$currentgroup, $settings, time());
    $formatdate = static fn($stamp) => $stamp ? userdate($stamp) : get_string('noduedate', 'mod_kanban');
    $delivery = [
        'due' => $formatdate($gate['due']), 'close' => $formatdate($gate['close']),
        'registration' => $formatdate($settings['registration']),
        'zone' => core_date::get_user_timezone_object()->getName(), 'extended' => $gate['extended'],
        'reopen' => $isteacher && $gate['closed'] && $gate['items'],
        'empty' => !$gate['required'], 'closed' => $gate['closed'], 'pending' => $gate['pending'],
        'late' => $gate['late'], 'assignment' => $settings['assignment'],
        'window' => get_string($gate['closed'] ? 'finalclosed' :
            ($gate['late'] ? ($settings['late'] ? 'finallateopen' : 'finalexpired') : 'finalopen'), 'mod_kanban'),
        'limit' => display_size(get_max_upload_file_size($CFG->maxbytes, $course->maxbytes)),
    ];
    foreach ($gate['items'] as $item) {
        $delivery['items'][] = [
            'title' => $item['title'], 'owner' => get_string($item['owner'], 'mod_kanban'),
            'url' => (new moodle_url('/mod/kanban/view.php', [
                'id' => $cm->id, 'group' => $currentgroup, 'cardid' => $item['id'],
            ]))->out(false),
        ];
    }
    if ($settings['assignment']) {
        $destination = \mod_kanban\local\final_work::destination($kanban, $cm, (int)$currentgroup, $gate);
        $delivery['destination'] = $destination;
        foreach (['issue', 'status'] as $key) {
            if (!empty($destination[$key])) {
                $delivery['destination'][$key] = get_string($destination[$key], 'mod_kanban');
            }
        }
    } else {
        $latest = $finalsubmissionfiles[0]['latest'] ?? [];
        $delivery['receipt'] = get_string(\mod_kanban\local\final_work::status(
            $gate,
            $latest,
            !empty($finalsubmissionfiles[0]['submitted'])
        ), 'mod_kanban');
        $mayupload = kanban_can_submit_final_work($kanban, $cm, (int)$currentgroup, $context);
        $delivery['leaderonly'] = !$mayupload && !$isteacher;
        if ($mayupload && $gate['allowed']) {
            $cansubmitfinal = true;
            $finalsubmissionactions[] = [
                'groupid' => (int)$currentgroup, 'is_complete' => true,
                'label' => get_string($latest ? 'finalresubmit' : 'finalsubmission_button', 'mod_kanban'),
            ];
        }
    }
}
$linkedassignment = $settings['assignment'] ? null : kanban_get_linked_assignment_info($kanban);
$assignmentcontext = null;
if (
    $linkedassignment && $linkedassignment['cmid'] &&
        get_fast_modinfo($cm->course)->get_cm($linkedassignment['cmid'])->uservisible &&
        has_capability('mod/assign:view', context_module::instance($linkedassignment['cmid']))
) {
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
$PAGE->activityheader->set_description('');
$createpicker = null;
if (($isteacher || $canassign) && groups_get_activity_groupmode($cm)) {
    $createpicker = \mod_kanban\local\task_assignment::picker($cm, (int)$currentgroup);
}
$namecounts = array_count_values(array_column($filterpeople, 'name'));
foreach ($filterpeople as $uid => $person) {
    if ($namecounts[$person['name']] > 1) {
        $filterpeople[$uid]['name'] .= ' (#' . $uid . ')';
    }
}
usort($filterpeople, static fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
$templatecontext = \mod_kanban\local\board_team::navigation($cm, $teamgroup) +
    kanban_activity_info_context($kanban, $cm, $settings, (int)$currentgroup, $delivery) + [
    'can_read_work' => has_capability('mod/kanban:updateprogress', $context),
    'cmid' => $cm->id,
    'currentuserid' => (int)$USER->id,
    'can_manage_cards' => has_capability('mod/kanban:managecards', $context),
    'kanbanid' => $kanban->id,
    'kanbanname' => format_string($kanban->name),
    'linkedassignment' => $assignmentcontext,
    'creatorname' => $creator ? fullname($creator) : get_string('unknowncreator', 'mod_kanban'),
    'can_manage' => has_capability('mod/kanban:managecards', $context),
    'boardlocked' => $boardlocked,
    'boarddeadline' => $delivery['close'] ?? ($kanban->boarddeadline ? userdate($kanban->boarddeadline) : ''),
    'deadlineurl' => (new moodle_url('/mod/kanban/team.php', ['id' => $cm->id, 'groupid' => $teamgroup,
        'mode' => 'deadline']))->out(false),
    'boardactive' => true,
    'can_confirm_any' => !$boardlocked && ($isteacher || $teamleader),
    'can_update_progress' => !$boardlocked && has_capability('mod/kanban:updateprogress', $context),
    'can_view_contribution' => has_capability('mod/kanban:viewcontribution', $context) ||
        (has_capability('mod/kanban:updateprogress', $context) &&
            ((int)($kanban->contrib_show_students ?? 1) > 0 || $teamleader)),
    'can_manage_columns' => has_capability('mod/kanban:managecolumns', $context) ||
        has_capability('mod/kanban:viewdashboard', $context),
    'reporturl' => (has_capability('mod/kanban:viewdashboard', $context)
        ? has_capability('mod/kanban:viewcontribution', $context)
        : (!empty($kanban->contrib_show_students) && has_capability('mod/kanban:updateprogress', $context)))
        ? (new moodle_url('/mod/kanban/report.php', ['id' => $cm->id, 'group' => (int)$currentgroup]))->out(false) : '',
    'can_view_dashboard' => has_capability('mod/kanban:viewdashboard', $context),
    'is_teacher_view' => has_capability('mod/kanban:managecards', $context),
    'teacher_dashboard_url' => (new moodle_url('/mod/kanban/teacher_dashboard.php'))->out(),
    'show_group_members' => $currentgroupname !== '',
    'currentgroupname' => $currentgroupname,
    'groupmembers' => $groupmembers,
    'has_group_members' => !empty($groupmembers),
    'assignee_members' => $assigneemembers,
    'picker_groups_list' => $assigneegroups,
    'picker_has_groups' => !empty($assigneegroups),
    'createpicker' => $createpicker,
    'editpicker' => ['picker_prefix' => 'edit-'],
    'can_assign' => $isteacher || $canassign,
    'first_column_id' => $workflowcolumns['todo'] ?? 0,
    'columns' => $columndata,
    'filterpeople' => $filterpeople,
    'showfilterscope' => (bool)groups_get_activity_groupmode($cm),
    'columnorder' => implode(',', array_keys($columns)),
    'delivery' => $delivery,
    'pickdelivery' => !$delivery && $isteacher && groups_get_activity_groupmode($cm),
    'officialassignment' => $settings['assignment'],
    'can_submit_final' => $cansubmitfinal,
    'sharedwork' => !empty($kanban->sharedwork),
    'has_final_submission_access' => !$boardlocked && !empty($finalsubmissionactions),
    'final_submission_actions' => $finalsubmissionactions,
    'has_final_submission_files' => !empty($finalsubmissionfiles),
    'final_submission_files' => $finalsubmissionfiles,
    'final_submission_groupid' => (int)$currentgroup,
];

$templatecontext['setupguide'] = \mod_kanban\local\setup_guide::build(
    $cm,
    $course,
    $teamgroup,
    $templatecontext,
    $batch,
    $createpicker,
    $settings
);

// Preload every string used by amd/src/board.js so M.util.get_string() stays synchronous.
$PAGE->requires->strings_for_js([
    'loading', 'loadingattachments', 'nocomments', 'nohistory', 'activityloaderror',
    'nofiles', 'fileloaderror', 'deletefile', 'notitle', 'nodesc', 'overduealert',
    'duesoonalert', 'noduedate', 'unknown', 'errorgeneric', 'confirmdeletefile',
    'confirmdeletecard', 'columnnameprompt', 'columndescprompt', 'columncolorprompt',
    'columnwipprompt', 'confirmdeletecolumn', 'errornotjson', 'errorhttpcode',
    'required', 'error_duedate_past', 'dashboard_unassigned',
    'error_assignment_fields_required', 'submissionfile', 'taskfile', 'error_upload_empty',
    'assignpreview', 'assignneedleader', 'assignmentgrouprequired', 'assigncleared',
    'revisioncommentrequired',
    'visiblecards', 'retryconnection',
    'workui_accept', 'workui_accepted', 'workui_acceptedmsg', 'workui_activity',
    'workui_adjusted', 'workui_adjuster', 'workui_adjustments', 'workui_approved',
    'workui_by', 'workui_cache', 'workui_chat', 'workui_chatplaceholder',
    'workui_code', 'workui_comment', 'workui_dataerror', 'workui_delete',
    'workui_done', 'workui_due', 'workui_edit', 'workui_empty',
    'workui_emptychat', 'workui_events', 'workui_evidence', 'workui_explain',
    'workui_feedback', 'workui_files', 'workui_history', 'workui_invalid',
    'workui_note', 'workui_open', 'workui_owner', 'workui_placeholder',
    'workui_reason', 'workui_removed', 'workui_required', 'workui_result',
    'workui_returned', 'workui_revise', 'workui_revision', 'workui_save',
    'workui_send', 'workui_sent', 'workui_submit', 'workui_submitted',
    'workui_total', 'workui_unadjusted', 'workui_url', 'workui_work',
    'workui_workerror', 'workui_write',
    'group_leader_display',
    'group_leader_must_be_assignee',
    'subtask_saved', 'contribution_adjustment_saved', 'subtask_deleted', 'subtask_updated',
    'contribution_save_error', 'memberwork_updated',
    'g4weight', 'g4qualityhint', 'g4cardshare', 'g4empty',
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
$templatecontext['groupmenu'] = $canaccessallgroups ? groups_print_activity_menu($cm, $PAGE->url, true) : '';
echo $OUTPUT->render_from_template('mod_kanban/navigation', $templatecontext);
echo $OUTPUT->render_from_template('mod_kanban/board', $templatecontext);
echo $OUTPUT->footer();
