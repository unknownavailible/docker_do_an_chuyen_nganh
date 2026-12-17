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
$PAGE->requires->css(new moodle_url('/mod/kanban/styles.css', ['v' => '2026121703']));

$canaccessallgroups = has_capability('moodle/site:accessallgroups', $context);
// Ignore-group links are used by teachers from the dashboard. Never let a
// participant turn a group-scoped board into an unfiltered board via URL.
$currentgroup = ($ignoregroup && $canaccessallgroups) ? 0 : groups_get_activity_group($cm, true);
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

$allowedgroupids = null;
if (!$canaccessallgroups) {
    $allowedgroupids = kanban_get_user_group_ids($course->id, $USER->id);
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
        $isoverdue = (!$isdone && $card->duedate > 0 && $card->duedate < time());
        $isduesoon = (!$isdone && !$isoverdue && $card->duedate > 0 && $card->duedate <= (time() + 86400 * 2)); // Trong 48h.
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
            'worktotal' => $work->total ?? 0,
            'approved' => $work->approved ?? 0,
            'workpercent' => $work ? round(100 * $work->approved / $work->total) : 0,
            'avatar' => $avatars[$assigneeids[0] ?? 0] ?? '',
            'initial' => core_text::strtoupper(core_text::substr($assigneenames, 0, 1)),
            'cover' => $batch['covers'][$card->id] ?? '',
            'id' => $card->id,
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
            $reviewcards[] = $item;
        } else {
            $cardlist[] = $item;
        }
    }

    if (($col->statekey ?? '') === 'review') {
        continue;
    }
    $columndata[] = [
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

// Review is a workflow queue, never a writable drop target or a persisted column.
$position = array_search('completed', array_column($columndata, 'statekey'), true);
array_splice($columndata, $position === false ? count($columndata) : max(1, $position), 0, [[
    'reviewqueue' => true, 'statekey' => 'review', 'icon' => 'clock-o',
    'title' => get_string('kb_review', 'mod_kanban'), 'card_count' => count($reviewcards),
    'has_cards' => !empty($reviewcards), 'cards' => $reviewcards,
]]);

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

$templatecontext = [
    'cmid' => $cm->id,
    'currentuserid' => (int)$USER->id,
    'can_manage_cards' => has_capability('mod/kanban:managecards', $context),
    'kanbanid' => $kanban->id,
    'kanbanname' => format_string($kanban->name),
    'linkedassignment' => $assignmentcontext,
    'creatorname' => $creator ? fullname($creator) : get_string('unknowncreator', 'mod_kanban'),
    'intro' => format_module_intro('kanban', $kanban, $cm->id),
    'can_manage' => has_capability('mod/kanban:managecards', $context),
    'can_update_progress' => has_capability('mod/kanban:updateprogress', $context),
    'can_view_contribution' => has_capability('mod/kanban:viewcontribution', $context) ||
        (has_capability('mod/kanban:updateprogress', $context) &&
            ((int)($kanban->contrib_show_students ?? 1) > 0 || $DB->record_exists('kanban_cards', [
                'kanbanid' => (int)$kanban->id, 'group_leaderid' => (int)$USER->id,
            ]))),
    'can_manage_columns' => has_capability('mod/kanban:managecolumns', $context) ||
        has_capability('mod/kanban:viewdashboard', $context),
    'can_view_dashboard' => has_capability('mod/kanban:viewdashboard', $context),
    'is_teacher_view' => has_capability('mod/kanban:managecards', $context),
    'dashboard_url' => (new moodle_url('/mod/kanban/dashboard.php', ['id' => $cm->id]))->out(),
    'assignee_members' => kanban_get_group_members_for_assignee_selection($cm),
    'first_column_id' => $columndata ? $columndata[0]['id'] : 0,
    'columns' => $columndata,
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
