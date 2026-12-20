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
 * Lib implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Create the standard workflow columns when a Kanban has none.
 *
 * @param int $kanbanid
 */
function kanban_ensure_default_columns($kanbanid) {
    global $DB;

    $kanbanid = (int)$kanbanid;
    if ($kanbanid <= 0 || $DB->record_exists('kanban_columns', ['kanbanid' => $kanbanid])) {
        return;
    }

    $defaultcolumns = [
        ['title' => get_string('column_todo', 'mod_kanban'), 'color' => '#f1f2f4', 'statekey' => 'notstarted'],
        ['title' => get_string('column_inprogress', 'mod_kanban'), 'color' => '#e9f2ff', 'statekey' => 'inprogress'],
        ['title' => get_string('column_done', 'mod_kanban'), 'color' => '#e3fcef', 'statekey' => 'completed'],
    ];
    foreach ($defaultcolumns as $position => $column) {
        $record = (object)[
            'kanbanid' => $kanbanid,
            'title' => $column['title'],
            'color' => $column['color'],
            'sortorder' => $position,
            'wip_limit' => 0,
            'statekey' => $column['statekey'],
        ];
        $DB->insert_record('kanban_columns', $record);
    }
}

/**
 * Thêm một bài tập Kanban mới vào khóa học.
 * Tự động tạo 3 cột mặc định: To Do, In Progress, Done.
 *
 * @param stdClass $kanban Dữ liệu gửi từ mod_form
 * @param mod_kanban_mod_form $mform
 * @return int ID của bản ghi kanban vừa tạo
 */
function kanban_add_instance($kanban, $mform = null) {
    global $DB, $USER;

    $kanban->creatorid = $USER->id;
    $kanban->assignmentid = kanban_validate_linked_assignment(
        isset($kanban->assignmentid) ? (int)$kanban->assignmentid : 0,
        isset($kanban->course) ? (int)$kanban->course : 0
    );
    $kanban->timecreated = time();
    $kanban->timemodified = time();

    // 1. Lưu bản ghi chính vào bảng mdl_kanban.
    $kanbanid = $DB->insert_record('kanban', $kanban);
    kanban_save_activity_files($kanban);

    // Ensure the standard workflow exists for newly created activities.
    kanban_ensure_default_columns($kanbanid);
    return $kanbanid;
}

/**
 * Cập nhật thông tin bài tập Kanban khi giảng viên chỉnh sửa.
 *
 * @param stdClass $kanban
 * @param mod_kanban_mod_form $mform
 * @return bool
 */
function kanban_update_instance($kanban, $mform = null) {
    global $DB;

    $kanban->timemodified = time();
    unset($kanban->boarddeadline); // Only the dedicated teacher action changes the deadline.
    $kanban->id = $kanban->instance;
    $courseid = isset($kanban->course) ? (int)$kanban->course : 0;
    if (!$courseid && !empty($kanban->id)) {
        $courseid = (int)$DB->get_field('kanban', 'course', ['id' => $kanban->id]);
    }
    $kanban->assignmentid = kanban_validate_linked_assignment(
        isset($kanban->assignmentid) ? (int)$kanban->assignmentid : 0,
        $courseid
    );

    $updated = $DB->update_record('kanban', $kanban);
    kanban_save_activity_files($kanban);
    return $updated;
}

/**
 * Save only when the file manager was actually submitted.
 *
 * @param mixed $data
 */
function kanban_save_activity_files($data) {
    if (!empty($data->activityfiles)) {
        $context = context_module::instance($data->coursemodule);
        require_capability('moodle/course:manageactivities', $context);
        file_save_draft_area_files($data->activityfiles, $context->id, 'mod_kanban', 'activityfiles', 0);
    }
}

/**
 * Notify users after Moodle completes course module creation or editing.
 *
 * @param \stdClass $moduleinfo
 * @param \stdClass $course
 */
function mod_kanban_coursemodule_edit_post_actions($moduleinfo, $course) {
    global $DB;
    if (empty($moduleinfo->coursemodule) || empty($moduleinfo->instance) || empty($moduleinfo->visible)) {
        return $moduleinfo;
    }
    $visibleold = property_exists($moduleinfo, 'visibleold') ? (int)$moduleinfo->visibleold : null;
    $wasvisible = $visibleold;
    if ($wasvisible === null) {
        $cmrecord = $DB->get_record('course_modules', ['id' => (int)$moduleinfo->coursemodule], 'visible, visibleold');
        $wasvisible = $cmrecord ? (int)$cmrecord->visibleold : 1;
    }
    if (!$wasvisible) {
        $cm = get_coursemodule_from_id('kanban', (int)$moduleinfo->coursemodule, (int)$course->id, false, IGNORE_MISSING);
        $kanban = $DB->get_record('kanban', ['id' => (int)$moduleinfo->instance], '*', IGNORE_MISSING);
        if ($cm && $kanban && !empty($cm->visible)) {
            kanban_notify_new_activity($kanban, $cm);
        }
    }
    return $moduleinfo;
}

/**
 * Notify eligible enrolled users after a Kanban activity becomes visible.
 *
 * @param \stdClass $kanban
 * @param \stdClass $cm
 */
function kanban_notify_new_activity($kanban, $cm) {
    if (!get_config('mod_kanban', 'enablenotifications') || empty($cm->visible)) {
        return 0;
    }
    $context = context_module::instance($cm->id);
    $recipients = get_enrolled_users($context, 'mod/kanban:view', 0, 'u.*');
    $recipients = array_filter($recipients, function ($recipient) use ($context) {
        return empty($recipient->suspended) && empty($recipient->deleted) &&
            is_enrolled($context, $recipient, '', true) && has_capability('mod/kanban:view', $context, $recipient);
    });
    $url = new moodle_url('/mod/kanban/view.php', ['id' => $cm->id]);
    $subject = get_string('message_activity_new_subject', 'mod_kanban');
    $body = get_string('message_activity_new', 'mod_kanban', format_string($kanban->name));
    return kanban_send_message_to_users($recipients, 'activitynew', $subject, $body, $url, format_string($kanban->name));
}

/**
 * Dispatch a Moodle notification to users already filtered for the current context.
 *
 * @param array $recipients Full Moodle user records.
 * @param string $provider Message provider.
 * @param string $subject Message subject.
 * @param string $body Plain text body.
 * @param moodle_url $url Destination page.
 * @param string $urlname Context link label.
 * @return int Number accepted by Message API.
 */
function kanban_send_message_to_users($recipients, $provider, $subject, $body, moodle_url $url, $urlname) {
    $sent = 0;
    $context = context_module::instance($url->get_param('id'));
    foreach ($recipients as $recipient) {
        if (
            !empty($recipient->suspended) || !empty($recipient->deleted) ||
                !is_enrolled($context, $recipient, '', true) || !has_capability('mod/kanban:view', $context, $recipient)
        ) {
            continue;
        }
        $notification = new \core\message\message();
        $notification->component = 'mod_kanban';
        $notification->name = $provider;
        $notification->userfrom = \core_user::get_noreply_user();
        $notification->userto = $recipient;
        $notification->subject = $subject;
        $notification->fullmessage = $body;
        $notification->fullmessageformat = FORMAT_PLAIN;
        $notification->smallmessage = $subject;
        $notification->notification = 1;
        $notification->contexturl = $url->out(false);
        $notification->contexturlname = $urlname;
        if (message_send($notification) !== false) {
            $sent++;
        }
    }
    return $sent;
}

/**
 * Notify the correct recipient after a member work item is assigned.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 * @param \stdClass $subtask
 * @param int $recipientid
 */
function kanban_notify_member_work_assignee($card, $cm, $subtask, $recipientid) {
    global $DB, $USER;
    if (!get_config('mod_kanban', 'enablenotifications') || $recipientid <= 0 || (int)$recipientid === (int)$USER->id) {
        return false;
    }
    $context = context_module::instance($cm->id);
    $recipient = $DB->get_record('user', ['id' => $recipientid, 'deleted' => 0]);
    if (
        !$recipient || !empty($recipient->suspended) || !is_enrolled($context, $recipient, '', true) ||
            !has_capability('mod/kanban:view', $context, $recipient)
    ) {
        return false;
    }
    if (!empty($card->groupid) && !groups_is_member((int)$card->groupid, $recipientid)) {
        return false;
    }
    $kanban = $DB->get_record('kanban', ['id' => $card->kanbanid], '*', MUST_EXIST);
    $args = (object)[
        'subtask' => format_string($subtask->title),
        'card' => format_string($card->title),
    ];
    $url = new moodle_url('/mod/kanban/view.php', ['id' => $cm->id, 'cardid' => $card->id, 'subtaskid' => $subtask->id]);
    return kanban_send_message_to_users(
        [$recipient],
        'memberworkassigned',
        get_string('message_memberworkassigned_subject', 'mod_kanban'),
        get_string('message_memberworkassigned', 'mod_kanban', $args) . "\n\n" . format_string($kanban->name),
        $url,
        format_string($subtask->title)
    ) > 0;
}

/**
 * Send an event notification once and record its idempotency marker.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 * @param \stdClass $recipient
 * @param string $provider
 * @param string $subject
 * @param string $body
 * @param string $eventkey
 * @param string $urlname
 * @param int $subtaskid
 * @param int $commentid
 * @param string $tab
 */
function kanban_notify_event_once(
    $card,
    $cm,
    $recipient,
    string $provider,
    string $subject,
    string $body,
    string $eventkey,
    string $urlname,
    int $subtaskid = 0,
    int $commentid = 0,
    string $tab = ''
): bool {
    global $DB, $USER;
    if (
        !get_config('mod_kanban', 'enablenotifications') || empty($recipient->id) ||
            (int)$recipient->id === (int)$USER->id || !empty($recipient->deleted) || !empty($recipient->suspended)
    ) {
        return false;
    }
    $context = context_module::instance($cm->id);
    if (!is_enrolled($context, $recipient, '', true) || !has_capability('mod/kanban:view', $context, $recipient)) {
        return false;
    }
    if (!empty($card->groupid)) {
        if (!kanban_user_has_group_access($cm, (int)$card->groupid, $context, (int)$recipient->id)) {
            return false;
        }
    }

    $marker = 'notification_sent';
    $transaction = $DB->start_delegated_transaction();
    $existingmarker = $DB->record_exists_select(
        'kanban_card_history',
        'cardid = :cardid AND action = :action AND ' . $DB->sql_compare_text('details') . ' = :details',
        [
                'cardid' => (int)$card->id,
                'action' => $marker,
                'details' => $eventkey,
        ]
    );
    if ($existingmarker) {
        $transaction->allow_commit();
        return false;
    }
    $urlparams = ['id' => $cm->id, 'cardid' => (int)$card->id];
    if ($subtaskid > 0) {
        $urlparams['subtaskid'] = $subtaskid;
    }
    if ($commentid > 0) {
        $urlparams['commentid'] = $commentid;
    }
    if ($tab !== '') {
        $urlparams['tab'] = $tab;
    }
    $url = new moodle_url('/mod/kanban/view.php', $urlparams);
    $message = new \core\message\message();
    $message->component = 'mod_kanban';
    $message->name = $provider;
    $message->userfrom = \core_user::get_noreply_user();
    $message->userto = $recipient;
    $message->subject = $subject;
    $message->fullmessage = $body;
    $message->fullmessageformat = FORMAT_PLAIN;
    $message->smallmessage = $subject;
    $message->notification = 1;
    $message->contexturl = $url->out(false);
    $message->contexturlname = $urlname;
    if (message_send($message) === false) {
        // Delivery can fail when the recipient has disabled every processor for this provider.
        // Do not fail the already-saved card/submission workflow; leave the event unmarked for retry.
        $transaction->allow_commit();
        return false;
    }
    $DB->insert_record('kanban_card_history', (object)[
        'cardid' => (int)$card->id,
        'userid' => (int)$USER->id,
        'action' => $marker,
        'details' => $eventkey,
        'timecreated' => time(),
    ]);
    $transaction->allow_commit();
    return true;
}

/**
 * Notify active enrolled teachers who can manage cards and access this group.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 */
function kanban_notify_task_started($card, $cm): int {
    global $DB, $USER;
    if (!get_config('mod_kanban', 'enablenotifications')) {
        return 0;
    }
    $context = context_module::instance($cm->id);
    $teachers = get_enrolled_users($context, 'mod/kanban:managecards', 0, 'u.*');
    $kanban = $DB->get_record('kanban', ['id' => (int)$card->kanbanid], '*', MUST_EXIST);
    $sent = 0;
    foreach ($teachers as $teacher) {
        if (!has_capability('mod/kanban:managecards', $context, $teacher->id)) {
            continue;
        }
        $key = 'task-start:' . (int)$card->timemodified . ':' . (int)$teacher->id;
        $body = get_string('message_task_started', 'mod_kanban', (object)[
            'card' => format_string($card->title), 'kanban' => format_string($kanban->name),
        ]);
        if (
            kanban_notify_event_once(
                $card,
                $cm,
                $teacher,
                'taskstarted',
                get_string('message_task_started_subject', 'mod_kanban'),
                $body,
                $key,
                format_string($card->title)
            )
        ) {
            $sent++;
        }
    }
    return $sent;
}

/**
 * Send a member work status update only to its current assignee.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 * @param \stdClass $subtask
 * @param string $event
 */
function kanban_notify_member_work_status($card, $cm, $subtask, string $event): bool {
    global $DB;
    if (!in_array($event, ['submitted', 'reviewed'], true)) {
        return false;
    }
    $context = context_module::instance($cm->id);
    $recipientid = $event === 'submitted' ? (int)($card->group_leaderid ?? 0) : (int)$subtask->assigneeid;
    $recipient = $DB->get_record('user', ['id' => $recipientid, 'deleted' => 0]);
    if (
        !$recipient || has_capability('mod/kanban:managecards', $context, $recipient->id) ||
            (!empty($card->groupid) && !groups_is_member((int)$card->groupid, (int)$recipient->id))
    ) {
        return false;
    }
    $kanban = $DB->get_record('kanban', ['id' => (int)$card->kanbanid], '*', MUST_EXIST);
    if ($event === 'submitted') {
        $provider = 'memberworksubmitted';
        $subject = get_string('message_memberwork_submitted_subject', 'mod_kanban');
        $body = get_string('message_memberwork_submitted', 'mod_kanban', (object)[
            'subtask' => format_string($subtask->title), 'card' => format_string($card->title),
        ]);
        $eventkey = 'mw-submit:' . (int)$subtask->id . ':' . (int)$subtask->submittedtime;
    } else {
        $provider = 'memberworkreviewed';
        $subject = get_string('message_memberwork_reviewed_subject', 'mod_kanban');
        $body = get_string('message_memberwork_reviewed_' . $subtask->status, 'mod_kanban', (object)[
            'subtask' => format_string($subtask->title), 'card' => format_string($card->title),
        ]);
        $eventkey = 'mw-review:' . (int)$subtask->id . ':' . (int)$subtask->reviewedtime;
    }
    return kanban_notify_event_once(
        $card,
        $cm,
        $recipient,
        $provider,
        $subject,
        $body,
        $eventkey,
        format_string($subtask->title),
        (int)$subtask->id
    );
}

/**
 * Notify Moodle users after a successful common-work workflow transition.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 * @param string $state
 * @param int $eventid
 * @param int $commentid
 */
function kanban_notify_group_work_transition($card, $cm, string $state, int $eventid, int $commentid = 0): int {
    global $DB, $USER;
    if (!get_config('mod_kanban', 'enablenotifications') || empty($card->groupid) || $eventid <= 0) {
        return 0;
    }
    $context = context_module::instance($cm->id);
    if ($state === 'review' && (int)($card->group_leaderid ?? 0) !== (int)$USER->id) {
        return 0;
    }
    if (in_array($state, ['revision', 'completed'], true) && !has_capability('mod/kanban:managecards', $context)) {
        return 0;
    }
    $kanban = $DB->get_record('kanban', ['id' => (int)$card->kanbanid], '*', MUST_EXIST);
    $cardtitle = format_string($card->title);
    $sent = 0;

    if ($state === 'review') {
        $recipients = get_enrolled_users($context, 'mod/kanban:managecards', 0, 'u.*');
        foreach ($recipients as $recipient) {
            if (
                empty($recipient->suspended) && empty($recipient->deleted) &&
                    has_capability('mod/kanban:managecards', $context, $recipient) &&
                    kanban_user_has_group_access($cm, (int)$card->groupid, $context, (int)$recipient->id)
            ) {
                $body = get_string('message_groupwork_submitted', 'mod_kanban', (object)[
                    'card' => $cardtitle, 'kanban' => format_string($kanban->name),
                ]);
                $eventkey = 'group-review:' . $eventid . ':' . (int)$recipient->id;
                $sent += (int)kanban_notify_event_once(
                    $card,
                    $cm,
                    $recipient,
                    'groupsubmitted',
                    get_string('message_groupwork_submitted_subject', 'mod_kanban'),
                    $body,
                    $eventkey,
                    $cardtitle
                );
            }
        }
        return $sent;
    }

    if ($state === 'revision') {
        $leaderid = (int)($card->group_leaderid ?? 0);
        $leader = $leaderid ? $DB->get_record('user', ['id' => $leaderid, 'deleted' => 0]) : false;
        if (
            $leader && empty($leader->suspended) && $leaderid !== (int)$USER->id &&
                !has_capability('mod/kanban:managecards', $context, $leaderid) &&
                groups_is_member((int)$card->groupid, $leaderid)
        ) {
            $body = get_string('message_groupwork_revision', 'mod_kanban', (object)[
                'card' => $cardtitle,
            ]);
            $eventkey = 'group-revision:' . $eventid . ':' . $leaderid;
            return (int)kanban_notify_event_once(
                $card,
                $cm,
                $leader,
                'groupworkrevision',
                get_string('message_groupwork_revision_subject', 'mod_kanban'),
                $body,
                $eventkey,
                get_string('message_groupwork_revision_link', 'mod_kanban'),
                0,
                $commentid
            );
        }
        return 0;
    }

    if ($state === 'completed') {
        $recipients = get_enrolled_users($context, 'mod/kanban:view', (int)$card->groupid, 'u.*');
        foreach ($recipients as $recipient) {
            if (
                empty($recipient->suspended) && empty($recipient->deleted) &&
                    !has_capability('mod/kanban:managecards', $context, $recipient) &&
                    groups_is_member((int)$card->groupid, (int)$recipient->id) &&
                    has_capability('mod/kanban:view', $context, $recipient)
            ) {
                $body = get_string('message_groupwork_completed', 'mod_kanban', (object)[
                    'card' => $cardtitle, 'kanban' => format_string($kanban->name),
                ]);
                $eventkey = 'group-completed:' . $eventid . ':' . (int)$recipient->id;
                $sent += (int)kanban_notify_event_once(
                    $card,
                    $cm,
                    $recipient,
                    'groupworkcompleted',
                    get_string('message_groupwork_completed_subject', 'mod_kanban'),
                    $body,
                    $eventkey,
                    $cardtitle
                );
            }
        }
    }
    return $sent;
}

/**
 * Notify one eligible member after a saved contribution adjustment.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 * @param int $userid
 * @param int $historyid
 */
function kanban_notify_contribution_adjustment($card, $cm, int $userid, int $historyid): bool {
    global $DB, $USER;
    if (
        !get_config('mod_kanban', 'enablenotifications') || $userid <= 0 || $historyid <= 0 ||
            !in_array($userid, kanban_get_card_member_ids($card), true)
    ) {
        return false;
    }
    $context = context_module::instance($cm->id);
    $recipient = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
    if (
        !$recipient || !empty($recipient->suspended) || !is_enrolled($context, $recipient, '', true) ||
            !has_capability('mod/kanban:view', $context, $recipient) ||
            !has_capability('mod/kanban:updateprogress', $context, $recipient) ||
            has_capability('mod/kanban:managecards', $context, $userid) ||
            has_capability('mod/kanban:reviewmemberwork', $context, $userid) ||
            has_capability('mod/kanban:viewcontribution', $context, $userid) ||
            has_capability('mod/kanban:viewdashboard', $context, $userid) ||
            has_capability('moodle/site:accessallgroups', $context, $userid)
    ) {
        return false;
    }
    if (!empty($card->groupid) && !groups_is_member((int)$card->groupid, $userid)) {
        return false;
    }
    $kanban = $DB->get_record('kanban', ['id' => (int)$card->kanbanid], '*', MUST_EXIST);
    if (
        (int)($kanban->contrib_show_students ?? 1) === 0 &&
            (int)($card->group_leaderid ?? 0) !== $userid
    ) {
        return false;
    }
    $body = get_string('message_contribution_adjusted', 'mod_kanban', (object)[
        'card' => format_string($card->title),
        'kanban' => format_string($kanban->name),
    ]);
    $eventkey = 'contribution-adjust:' . $historyid . ':' . $userid;
    return kanban_notify_event_once(
        $card,
        $cm,
        $recipient,
        'cardupdated',
        get_string('message_contribution_adjusted_subject', 'mod_kanban'),
        $body,
        $eventkey,
        get_string('message_contribution_tab_link', 'mod_kanban'),
        0,
        0,
        'contribution'
    );
}

/**
 * Kiểm tra assignment liên kết có thuộc cùng khóa học không.
 * Trả về 0 nếu không hợp lệ (không liên kết).
 *
 * @param int $assignmentid ID bản ghi trong bảng assign.
 * @param int $courseid ID khóa học của Kanban.
 * @return int Assignment ID hợp lệ hoặc 0.
 */
function kanban_validate_linked_assignment($assignmentid, $courseid) {
    global $DB;

    $assignmentid = (int)$assignmentid;
    $courseid = (int)$courseid;
    if ($assignmentid <= 0 || $courseid <= 0) {
        return 0;
    }
    $assign = $DB->get_record('assign', ['id' => $assignmentid, 'course' => $courseid]);
    return $assign ? $assignmentid : 0;
}

/**
 * Lấy thông tin assignment liên kết để hiển thị trên bảng Kanban.
 *
 * @param stdClass $kanban Bản ghi Kanban.
 * @return array|null Mảng [name, url, duedate] hoặc null khi không liên kết.
 */
function kanban_get_linked_assignment_info($kanban) {
    global $DB;

    if (empty($kanban->assignmentid)) {
        return null;
    }
    $assign = $DB->get_record('assign', ['id' => (int)$kanban->assignmentid, 'course' => $kanban->course]);
    if (!$assign) {
        return null;
    }
    $cm = get_coursemodule_from_instance('assign', $assign->id, $assign->course, false, IGNORE_MISSING);
    return [
        'name' => format_string($assign->name),
        'url' => $cm ? (new moodle_url('/mod/assign/view.php', ['id' => $cm->id]))->out() : null,
        'duedate' => !empty($assign->duedate) ? (int)$assign->duedate : 0,
    ];
}

/**
 * Get read-only submission and grade information for the linked assignment.
 *
 * This helper only reads existing submissions and grades. In particular, it
 * avoids the Assignment APIs' default behaviour of creating missing records.
 *
 * @param stdClass $kanban Kanban instance.
 * @param stdClass $cm Kanban course module.
 * @param int $groupid Optional group selected in the Kanban dashboard.
 * @return array|null Assignment progress data, or null when no assignment is linked.
 */
function kanban_get_linked_assignment_progress($kanban, $cm, $groupid = 0) {
    global $CFG, $DB;

    $info = kanban_get_linked_assignment_info($kanban);
    if (!$info || empty($info['url'])) {
        return null;
    }

    $assignmentrecord = $DB->get_record('assign', [
        'id' => (int)$kanban->assignmentid,
        'course' => (int)$kanban->course,
    ], '*', MUST_EXIST);
    $assignmentcmrecord = get_coursemodule_from_instance(
        'assign',
        $assignmentrecord->id,
        $assignmentrecord->course,
        false,
        IGNORE_MISSING
    );
    if (!$assignmentcmrecord) {
        return null;
    }

    $assignmentcm = get_fast_modinfo($assignmentrecord->course)->get_cm($assignmentcmrecord->id);
    $assignmentcontext = context_module::instance($assignmentcm->id);
    if (!$assignmentcm->uservisible) {
        return [
            'name' => $info['name'],
            'url' => $info['url'],
            'state' => 'unavailable',
            'rows' => [],
            'showgrades' => false,
        ];
    }

    require_once($CFG->dirroot . '/mod/assign/locallib.php');
    $assignment = new \assign($assignmentcontext, $assignmentcm, get_course($assignmentrecord->course));

    $groupid = (int)$groupid;
    $separategroups = groups_get_activity_groupmode($assignmentcm) == SEPARATEGROUPS;
    $accessallgroups = has_capability('moodle/site:accessallgroups', $assignmentcontext);
    if (!$groupid && $separategroups && !$accessallgroups) {
        $groupid = (int)groups_get_activity_group($assignmentcm, true);
    }
    if ($separategroups && !$accessallgroups && !$groupid) {
        return [
            'name' => $info['name'],
            'url' => $info['url'],
            'state' => 'selectgroup',
            'groupselectorcmid' => $assignmentcm->id,
            'rows' => [],
            'showgrades' => false,
        ];
    }
    if ($groupid && !$accessallgroups) {
        $allowedgroups = groups_get_activity_allowed_groups($assignmentcm);
        if (!array_key_exists($groupid, $allowedgroups)) {
            return [
                'name' => $info['name'],
                'url' => $info['url'],
                'state' => 'unavailable',
                'rows' => [],
                'showgrades' => false,
            ];
        }
    }
    if (!$assignment->can_view_grades($groupid ?: null)) {
        return [
            'name' => $info['name'],
            'url' => $info['url'],
            'state' => 'nopermission',
            'rows' => [],
            'showgrades' => false,
        ];
    }

    if (
        !empty($assignmentrecord->blindmarking) &&
            !has_capability('mod/assign:viewblinddetails', $assignmentcontext)
    ) {
        return [
            'name' => $info['name'],
            'url' => $info['url'],
            'state' => 'blindmarking',
            'rows' => [],
            'showgrades' => false,
        ];
    }

    $participants = get_enrolled_users(
        $assignmentcontext,
        'mod/assign:submit',
        $groupid,
        'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename',
        'u.lastname, u.firstname'
    );
    $showgrades = $assignment->can_view_grades($groupid ?: null);
    $gradeitem = $showgrades ? $assignment->get_grade_item() : null;
    $hidden = $gradeitem ? $DB->get_records_menu('grade_grades', ['itemid' => $gradeitem->id], '', 'userid,hidden') : [];
    $flags = $DB->get_records(
        'assign_user_flags',
        ['assignment' => $assignmentrecord->id],
        '',
        'userid,extensionduedate,workflowstate'
    );
    $hasoverrides = $assignment->has_overrides();
    $rows = [];
    foreach ($participants as $participant) {
        $uid = (int)$participant->id;
        if ($hasoverrides) {
            $assignment->update_effective_access($uid);
        }
        $due = max((int)$assignment->get_instance($uid)->duedate, (int)($flags[$uid]->extensionduedate ?? 0));
        $ambiguous = false;
        if (!empty($assignmentrecord->teamsubmission)) {
            $submissiongroup = $assignment->get_submission_group($participant->id);
            // Kanban groups and Assignment submission groups may use different groupings.
            $ambiguous = !$submissiongroup || (!$accessallgroups && $separategroups &&
                !isset($allowedgroups[$submissiongroup->id]));
            if ($ambiguous) {
                $submissiongroup = false;
            }
            $submission = $submissiongroup ?
                $assignment->get_group_submission($participant->id, $submissiongroup->id, false) : false;
        } else {
            $submission = $assignment->get_user_submission($participant->id, false);
        }

        $status = $submission && !empty($submission->status) ? $submission->status : '';
        $statuskey = 'submissionstatus_' . $status;
        if (!get_string_manager()->string_exists($statuskey, 'assign')) {
            $statuskey = 'submissionstatus_';
        }

        $gradevalue = null;
        $hasgrade = false;
        if ($showgrades && $submission) {
            // Passing an attempt number prevents get_user_grade() creating absent submissions.
            $grade = $assignment->get_user_grade($participant->id, false, (int)$submission->attemptnumber);
            if ($grade && $grade->grade !== null && (float)$grade->grade >= 0) {
                $released = empty($assignmentrecord->markingworkflow) || ($flags[$uid]->workflowstate ?? '') === 'released';
                $hideuntil = (int)($hidden[$uid] ?? 0);
                if ($gradeitem && !$gradeitem->is_hidden() && $released && $hideuntil !== 1 && $hideuntil <= time()) {
                    $gradevalue = grade_format_gradevalue($grade->grade, $gradeitem);
                    $hasgrade = ($gradevalue !== '');
                }
            }
        }

        $rows[] = [
            'name' => fullname($participant),
            'status' => $ambiguous ? get_string('dash_unknown', 'mod_kanban') : get_string($statuskey, 'assign'),
            'due' => $due,
            'userid' => (int)$participant->id,
            'attempt' => $submission ? (int)$submission->attemptnumber + 1 : 0,
            'submitted' => $status === 'submitted' ? (int)$submission->timemodified : 0,
            'team' => !empty($assignmentrecord->teamsubmission),
            'groupname' => !empty($assignmentrecord->teamsubmission) && $submissiongroup ? $submissiongroup->name : '',
            'grade' => $gradevalue,
            'hasgrade' => $hasgrade,
            'url' => !$ambiguous && has_capability('mod/assign:grade', $assignmentcontext)
                ? (new moodle_url('/mod/assign/view.php', ['id' => $assignmentcm->id, 'action' => 'grader',
                    'userid' => $uid]))->out(false) : $info['url'],
        ];
    }

    return [
        'name' => $info['name'],
        'url' => $info['url'],
        'state' => 'ready',
        'rows' => $rows,
        'showgrades' => $showgrades,
    ];
}

/**
 * Xóa bài tập Kanban khỏi khóa học.
 * Tự động dọn dẹp sạch sẽ các cột và thẻ thuộc bài tập này.
 *
 * @param int $id ID của bản ghi kanban
 * @return bool
 */
function kanban_delete_instance($id) {
    global $DB;

    $kanban = $DB->get_record('kanban', ['id' => $id]);
    if (!$kanban) {
        return false;
    }

    $cm = get_coursemodule_from_instance('kanban', $id, $kanban->course);
    if ($cm) {
        $fs = get_file_storage();
        $context = context_module::instance($cm->id);
        $fs->delete_area_files($context->id, 'mod_kanban', 'intro', 0);
        $fs->delete_area_files($context->id, 'mod_kanban', 'activityfiles', 0);
        $fs->delete_area_files($context->id, 'mod_kanban', 'card_attachments');
        $fs->delete_area_files($context->id, 'mod_kanban', 'submission_files');
        $fs->delete_area_files($context->id, 'mod_kanban', 'member_work_submission');
        $fs->delete_area_files($context->id, 'mod_kanban', 'final_submissions');
    }

    $cardids = $DB->get_fieldset_select('kanban_cards', 'id', 'kanbanid = :kanbanid', ['kanbanid' => $id]);
    if ($cardids) {
        [$insql, $inparams] = $DB->get_in_or_equal($cardids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('kanban_card_assignees', "cardid $insql", $inparams);
        $DB->delete_records_select('kanban_card_comments', "cardid $insql", $inparams);
        $DB->delete_records_select('kanban_card_history', "cardid $insql", $inparams);
        $subtaskids = $DB->get_fieldset_select('kanban_card_subtasks', 'id', "cardid $insql", $inparams);
        if ($subtaskids) {
            [$workinsql, $workparams] = $DB->get_in_or_equal($subtaskids, SQL_PARAMS_NAMED, 'workmessages');
            $DB->delete_records_select('kanban_member_work_messages', "subtaskid $workinsql", $workparams);
        }
        foreach (['kanban_card_subtasks', 'kanban_time_log', 'kanban_contrib_adjust', 'kanban_contrib_adjust_history'] as $table) {
            $DB->delete_records_select($table, "cardid $insql", $inparams);
        }
    }

    $DB->delete_records('kanban_team_limits', ['kanbanid' => $id]);
    $DB->delete_records('kanban_members', ['kanbanid' => $id]);
    $DB->delete_records('kanban_burndown', ['kanbanid' => $id]);
    $DB->delete_records('kanban_cards', ['kanbanid' => $id]);
    $DB->delete_records('kanban_columns', ['kanbanid' => $id]);
    $DB->delete_records('kanban', ['id' => $id]);

    return true;
}

/**
 * Khai báo các tính năng chuẩn của Moodle mà plugin này hỗ trợ.
 *
 * @param string $feature Tên tính năng (FEATURE_*)
 * @return mixed
 */
function kanban_supports($feature) {
    switch ($feature) {
        case FEATURE_GROUPS:
            return true; // Hỗ trợ chia nhóm học tập.
        case FEATURE_GROUPINGS:
            return true;
        case FEATURE_MOD_INTRO:
            return true; // Hỗ trợ hiển thị mô tả đề bài.
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        default:
            return null;
    }
}

/**
 * Get courses where a user can update course settings, for semester management.
 *
 * @param int|null $userid User ID, or null for the current user.
 * @return array
 */
function kanban_get_term_manageable_courses(?int $userid = null): array {
    global $DB, $USER;

    $userid = $userid ?: (int)$USER->id;
    $courses = get_user_capability_course(
        'moodle/course:update',
        $userid,
        true,
        'fullname, shortname, visible, category',
        'fullname ASC'
    );
    $manageable = [];
    foreach ($courses ?: [] as $course) {
        if ((int)$course->id !== SITEID) {
            $manageable[(int)$course->id] = $course;
        }
    }

    $boardrecords = $DB->get_records_sql(
        "SELECT cm.id AS cmid, c.id, c.fullname, c.shortname, c.visible, c.category
           FROM {course_modules} cm
           JOIN {modules} m ON m.id = cm.module
           JOIN {course} c ON c.id = cm.course
          WHERE m.name = :modname AND cm.deletioninprogress = 0",
        ['modname' => 'kanban']
    );
    foreach ($boardrecords as $board) {
        if ((int)$board->id === SITEID) {
            continue;
        }
        $coursecontext = context_course::instance((int)$board->id);
        if (!is_enrolled($coursecontext, $userid, '', true) && !has_capability('moodle/course:view', $coursecontext, $userid)) {
            continue;
        }
        $modulecontext = context_module::instance((int)$board->cmid);
        if (
            !has_capability('moodle/course:update', $coursecontext, $userid) &&
                !has_capability('mod/kanban:managecards', $modulecontext, $userid)
        ) {
            continue;
        }
        $manageable[(int)$board->id] = $board;
    }

    uasort($manageable, function ($a, $b) {
        return strcasecmp($a->fullname, $b->fullname);
    });
    return $manageable;
}

/**
 * Check whether the user can access this group.
 *
 * @param \stdClass $cm
 * @param int $groupid
 * @param \context|null $context
 * @param int|null $userid
 */
function kanban_user_has_group_access($cm, $groupid, $context = null, $userid = null) {
    global $DB, $USER;

    $userid = $userid === null ? (int)$USER->id : (int)$userid;

    if ($context === null) {
        $context = context_module::instance($cm->id);
    }

    if (has_capability('moodle/site:accessallgroups', $context, $userid)) {
        return true;
    }

    if (!$groupid) {
        if (groups_get_activity_groupmode($cm)) {
            return false;
        }
        // An ungrouped board may still have a single team appointed within Kanban.
        $roles = $DB->get_records_menu('kanban_members', [
            'kanbanid' => $cm->instance, 'groupid' => 0,
        ], '', 'userid,student_role');
        return !in_array('leader', $roles, true) || in_array($roles[$userid] ?? '', ['leader', 'member'], true);
    }
    return isset(\mod_kanban\local\board_groups::visible($cm, $userid)[$groupid]);
}

/**
 * Neutralise values that spreadsheet applications may evaluate as formulas.
 *
 * @param string $value CSV cell value.
 * @return string
 */
function kanban_csv_safe_cell(string $value): string {
    if (preg_match('/^[\\x00-\\x20]*[=+\\-@]/', $value)) {
        return "'" . $value;
    }
    return $value;
}

/**
 * Build the teacher contribution export as a UTF-8 CSV document.
 *
 * @param array $rows Contribution rows prepared by the dashboard.
 * @return string CSV content including the UTF-8 BOM.
 */
function kanban_build_contribution_csv(array $rows): string {
    $out = fopen('php://temp', 'r+');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Nhóm',
        'Thành viên',
        'Tỷ lệ điều chỉnh GV (%)',
        'Thẻ được giao',
        'Phần việc được chấp nhận/tổng',
        'Đã nộp (gồm đã duyệt)',
        'Cần bổ sung',
        'Số thẻ đã điều chỉnh',
        'Hoạt động cuối',
    ], ',', '"', '\\');
    foreach ($rows as $row) {
        fputcsv($out, [
            kanban_csv_safe_cell((string)$row['group']),
            kanban_csv_safe_cell((string)$row['name']),
            !empty($row['hasadjusted']) ? $row['percent'] : '',
            $row['cards'],
            $row['subtasks'],
            $row['submitted'],
            $row['needsrevision'],
            $row['manualcards'],
            $row['lastactive'],
        ], ',', '"', '\\');
    }

    rewind($out);
    $csv = stream_get_contents($out);
    fclose($out);
    return $csv;
}

/**
 * Aggregate card states first by Kanban activity and then by course.
 *
 * @param array $boards Boards keyed by Kanban ID and containing a courseid.
 * @param array $cards Card records belonging to those boards.
 * @param array $columnstates Column state keys keyed by column ID.
 * @param array $donecolumnids Completed column IDs keyed by Kanban ID.
 * @param int $now Current timestamp used for overdue calculations.
 * @return array
 */
function kanban_aggregate_course_dashboard_stats(
    array $boards,
    array $cards,
    array $columnstates,
    array $donecolumnids,
    int $now
): array {
    foreach ($boards as &$board) {
        $board['stats'] = [
            'cards' => 0,
            'completed' => 0,
            'inprogress' => 0,
            'review' => 0,
            'overdue' => 0,
        ];
    }
    unset($board);

    foreach ($cards as $card) {
        $boardid = (int)$card->kanbanid;
        if (!isset($boards[$boardid])) {
            continue;
        }

        $state = \mod_kanban\local\dashboard_stats::state($card, $columnstates, (int)($donecolumnids[$boardid] ?? 0));
        $completed = $state === 'completed';
        $boards[$boardid]['stats']['cards']++;
        if ($completed) {
            $boards[$boardid]['stats']['completed']++;
        } else if ($state === 'inprogress') {
            $boards[$boardid]['stats']['inprogress']++;
        } else if ($state === 'review') {
            $boards[$boardid]['stats']['review']++;
        }
        if (\mod_kanban\local\dashboard_stats::overdue($state, (int)$card->duedate, $now)) {
            $boards[$boardid]['stats']['overdue']++;
        }
    }

    $courses = [];
    foreach ($boards as $board) {
        $courseid = (int)$board['courseid'];
        if (!isset($courses[$courseid])) {
            $courses[$courseid] = [
                'boards' => 0,
                'cards' => 0,
                'completed' => 0,
                'inprogress' => 0,
                'review' => 0,
                'overdue' => 0,
            ];
        }
        $courses[$courseid]['boards']++;
        foreach (['cards', 'completed', 'inprogress', 'review', 'overdue'] as $stat) {
            $courses[$courseid][$stat] += $board['stats'][$stat];
        }
    }

    return ['boards' => $boards, 'courses' => $courses];
}

/**
 * Query newest contribution adjustment history with visibility applied before the limit.
 *
 * @param int $cardid Card ID.
 * @param int $userid Current user ID.
 * @param bool $canviewall Whether all history is visible.
 * @param int $limit Maximum rows.
 * @return array
 */
function kanban_get_adjustment_history(int $cardid, int $userid, bool $canviewall, int $limit = 20): array {
    global $DB;
    $conditions = ['cardid' => $cardid];
    if (!$canviewall) {
        $conditions['userid'] = $userid;
    }
    return array_values($DB->get_records(
        'kanban_contrib_adjust_history',
        $conditions,
        'timecreated DESC, id DESC',
        '*',
        0,
        $limit
    ));
}

/**
 * Resolve a requested dashboard group to a group the current user may see.
 *
 * @param int $requestedgroup Group from URL.
 * @param array $usergroups Group IDs available to the user.
 * @param bool $canaccessall Whether the user can access all groups.
 * @return int Group ID, 0 for all groups when allowed, or -1 for no accessible group.
 */
function kanban_resolve_dashboard_group(int $requestedgroup, array $usergroups, bool $canaccessall): int {
    if ($canaccessall) {
        return max(0, $requestedgroup);
    }
    $usergroups = array_map('intval', $usergroups);
    if ($requestedgroup > 0 && in_array($requestedgroup, $usergroups, true)) {
        return $requestedgroup;
    }
    return count($usergroups) === 1 ? reset($usergroups) : -1;
}

/**
 * Flatten a user's group IDs across all course groupings.
 *
 * @param array $groupsbygrouping Result from groups_get_user_groups().
 * @return array
 */
function kanban_flatten_user_group_ids(array $groupsbygrouping): array {
    $groupids = [];
    foreach ($groupsbygrouping as $groupidsingrouping) {
        foreach ($groupidsingrouping as $groupid) {
            $groupids[(int)$groupid] = (int)$groupid;
        }
    }
    return array_values($groupids);
}

/**
 * Get a user's group IDs across all course groupings.
 *
 * @param int $courseid Course ID.
 * @param int $userid User ID.
 * @return array
 */
function kanban_get_user_group_ids(int $courseid, int $userid): array {
    return kanban_flatten_user_group_ids(groups_get_user_groups($courseid, $userid));
}

/**
 * Prevent participants from using multiple groups on the same board.
 *
 * Group membership itself remains managed by Moodle; this only restricts
 * access to group-enabled Kanban activities.
 *
 * @param stdClass $cm Course module.
 * @return void
 */
function kanban_require_single_group_membership($cm) {
    global $DB, $USER;

    if (!groups_get_activity_groupmode($cm) || isguestuser()) {
        return;
    }

    $context = context_module::instance($cm->id);
    $coursecontext = context_course::instance($cm->course);
    if (
        has_capability('moodle/site:accessallgroups', $context) ||
            has_capability('moodle/course:managegroups', $coursecontext)
    ) {
        return;
    }

    $groupcount = count(\mod_kanban\local\board_groups::visible($cm, $USER->id));
    if ($groupcount > 1) {
        throw new moodle_exception('error_multiple_groups', 'mod_kanban');
    }
}

/**
 * Validate access to a Kanban card and return its record.
 *
 * @param int $cardid
 * @param \stdClass $cm
 * @param \stdClass $kanban
 * @param mixed $requiredcapability
 */
function kanban_validate_and_get_card($cardid, $cm, $kanban, $requiredcapability = 'mod/kanban:managecards') {
    global $DB, $USER;

    if (!$cardid || !$cm || !$kanban) {
        throw new
            moodle_exception('invalidrecord');
    }

    $course = get_course($cm->course);
    require_login($course, false, $cm);

    $context = context_module::instance($cm->id);
    require_capability($requiredcapability, $context);
    kanban_require_single_group_membership($cm);

    if ((int)$cm->instance !== (int)$kanban->id) {
        throw new
            moodle_exception('invalidrecord');
    }

    $card = $DB->get_record('kanban_cards', ['id' => (int)$cardid], '*', MUST_EXIST);
    if ((int)$card->kanbanid !== (int)$kanban->id) {
        throw new
            moodle_exception('invalidrecord');
    }

    if (!kanban_user_has_group_access($cm, $card->groupid, $context)) {
        throw new
            moodle_exception('nopermissions', 'error');
    }

    return $card;
}

/**
 * Check whether the current user may update a card's progress or submission.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 * @param \context|null $context
 */
function kanban_can_update_card_progress($card, $cm, $context = null) {
    global $USER;
    $context = $context ?: context_module::instance($cm->id);
    if (has_capability('mod/kanban:managecards', $context)) {
        return true;
    }
    if (
        !has_capability('mod/kanban:updateprogress', $context) ||
            !kanban_user_has_group_access($cm, $card->groupid, $context)
    ) {
        return false;
    }
    if ((int)($card->group_leaderid ?? 0) === (int)$USER->id) {
        return true;
    }
    $assignees = kanban_get_card_assignee_ids($card->id);
    return empty($assignees) || in_array((int)$USER->id, $assignees, true);
}

/**
 * Check whether the current learner may submit shared group work for a card.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 * @param \context|null $context
 */
function kanban_can_submit_group_work($card, $cm, $context = null) {
    global $USER;
    $context = $context ?: context_module::instance($cm->id);
    if (has_capability('mod/kanban:managecards', $context)) {
        return true;
    }
    if (!kanban_can_update_card_progress($card, $cm, $context)) {
        return false;
    }
    // Cards created before group leader selection keep their existing assignee permissions.
    if (empty($card->group_leaderid)) {
        return true;
    }
    return (int)$card->group_leaderid === (int)$USER->id;
}

/**
 * Serialize filename allocation and storage for an already validated batch.
 *
 * @param \context $context
 * @param int $groupid
 * @param array $files
 */
function kanban_store_final_files($context, int $groupid, array $files): int {
    global $DB, $USER;
    $factory = \core\lock\lock_config::get_lock_factory('mod_kanban');
    $lock = $factory->get_lock("final-files:{$context->id}:{$groupid}", 10);
    if (!$lock) {
        throw new moodle_exception('finalsubmission_retry', 'mod_kanban');
    }
    try {
        $fs = get_file_storage();
        $transaction = $DB->start_delegated_transaction();
        try {
            $saved = 0;
            foreach ($files as $file) {
                $filename = $file['name'];
                $suffix = 1;
                while ($fs->file_exists($context->id, 'mod_kanban', 'final_submissions', $groupid, '/', $filename)) {
                    $filename = pathinfo($file['name'], PATHINFO_FILENAME) . ' (' . $suffix++ . ').' .
                        pathinfo($file['name'], PATHINFO_EXTENSION);
                }
                $fs->create_file_from_pathname([
                    'contextid' => $context->id,
                    'component' => 'mod_kanban',
                    'filearea' => 'final_submissions',
                    'itemid' => $groupid,
                    'userid' => (int)$USER->id,
                    'filepath' => '/',
                    'filename' => $filename,
                ], $file['tmpname']);
                $saved++;
            }
            $transaction->allow_commit();
            return $saved;
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    } finally {
        $lock->release();
    }
}

/**
 * Apply the same activity scope to final uploads, listings and downloads.
 *
 * @param \stdClass $cm
 * @param int $groupid
 * @param \context $context
 */
function kanban_final_group_access($cm, int $groupid, $context): bool {
    global $DB;
    if (!$groupid) {
        return kanban_user_has_group_access($cm, 0, $context);
    }
    if ($groupid < 0 || !kanban_user_has_group_access($cm, $groupid, $context)) {
        return false;
    }
    if (!$DB->record_exists('groups', ['id' => $groupid, 'courseid' => $cm->course])) {
        return false;
    }
    return empty($cm->groupingid) || $DB->record_exists('groupings_groups', [
        'groupingid' => $cm->groupingid,
        'groupid' => $groupid,
    ]);
}

/**
 * Check whether the current learner may submit the final files for a group.
 *
 * @param stdClass $kanban Kanban instance.
 * @param stdClass $cm Course module.
 * @param int $groupid Group submitting the work, or zero for no-group activities.
 * @param context_module|null $context Module context.
 * @return bool
 */
function kanban_can_submit_final_work($kanban, $cm, int $groupid, $context = null): bool {
    global $DB, $USER;

    $context = $context ?: context_module::instance($cm->id);
    $isteacher = has_capability('mod/kanban:managecards', $context);
    if (
        (!$isteacher && !has_capability('mod/kanban:updateprogress', $context)) ||
        !kanban_final_group_access($cm, $groupid, $context)
    ) {
        return false;
    }

    if ($isteacher) {
        return true;
    }

    if (($kanban->finalsubmissionpolicy ?? 'leader') === 'members') {
        return true;
    }

    return $DB->record_exists('kanban_cards', [
        'kanbanid' => (int)$kanban->id,
        'groupid' => $groupid,
        'group_leaderid' => (int)$USER->id,
    ]);
}

/**
 * Check that a group has at least one card and every card is complete.
 *
 * @param int $kanbanid Kanban instance ID.
 * @param int $groupid Group ID, or zero for no-group activities.
 * @return bool
 */
function kanban_group_work_is_complete(int $kanbanid, int $groupid): bool {
    return isset(kanban_completed_groups($kanbanid, $groupid)[$groupid]);
}

/**
 * Return nonempty groups with no unfinished cards in a single query.
 *
 * @param int $kanbanid
 * @param int|null $groupid
 */
function kanban_completed_groups(int $kanbanid, ?int $groupid = null): array {
    global $DB;
    $params = ['board' => $kanbanid, 'done' => 'completed'];
    $filter = '';
    if ($groupid !== null) {
        $filter = 'AND groupid = :groupid';
        $params['groupid'] = $groupid;
    }
    return $DB->get_records_sql(
        "SELECT groupid, COUNT(*) AS cardcount
           FROM {kanban_cards}
          WHERE kanbanid = :board $filter
       GROUP BY groupid
         HAVING COUNT(*) = SUM(CASE WHEN workflow_state = :done THEN 1 ELSE 0 END)",
        $params
    );
}

/**
 * Check whether the current user may remove a stored card file.
 *
 * @param \stdClass $card
 * @param \stored_file $file
 * @param \stdClass $cm
 * @param \context|null $context
 */
function kanban_can_delete_card_file($card, $file, $cm, $context = null) {
    global $USER;
    $context = $context ?: context_module::instance($cm->id);
    if (has_capability('mod/kanban:managecards', $context)) {
        return true;
    }
    return kanban_can_update_card_progress($card, $cm, $context) &&
        $file->get_filearea() === 'submission_files' &&
        (int)$file->get_userid() === (int)$USER->id;
}

/**
 * Validate access to a Kanban column and return its record.
 *
 * @param int $columnid
 * @param int $kanbanid
 * @param \stdClass $cm
 * @param mixed $requiredcapability
 */
function kanban_validate_and_get_column($columnid, $kanbanid, $cm, $requiredcapability = 'mod/kanban:managecards') {
    global $DB;

    $course = get_course($cm->course);
    require_login($course, false, $cm);

    $context = context_module::instance($cm->id);
    require_capability($requiredcapability, $context);
    kanban_require_single_group_membership($cm);

    $column = $DB->get_record('kanban_columns', ['id' => (int)$columnid, 'kanbanid' => (int)$kanbanid], '*', MUST_EXIST);
    return $column;
}

/**
 * Check whether a Kanban column can accept another card.
 *
 * @param \stdClass $column
 * @param int $kanbanid
 * @param int $groupid
 */
function kanban_check_wip_limit($column, $kanbanid, $groupid = 0) {
    global $DB;

    if (empty($column->wip_limit)) {
        return true;
    }

    return $DB->count_records('kanban_cards', [
        'kanbanid' => (int)$kanbanid,
        'columnid' => (int)$column->id,
        'groupid' => (int)$groupid,
    ]) < (int)$column->wip_limit;
}

/**
 * Save uploaded card attachments to the module file area.
 *
 * @param int $cardid Card ID used as the file area item ID.
 * @param stdClass $cm Course module.
 * @param array $uploadedfiles PHP uploaded files structure.
 * @param string $filearea
 * @return int Number of saved files.
 */
function kanban_save_card_attachments($cardid, $cm, array $uploadedfiles, $filearea = 'card_attachments') {
    global $USER;

    $context = context_module::instance($cm->id);
    $uploadgroups = [];
    foreach ($uploadedfiles as $fieldname => $filedata) {
        if (stripos($fieldname, 'attach') !== false) {
            $uploadgroups[] = $filedata;
        }
    }

    $fs = get_file_storage();
    $filesaved = 0;
    foreach ($uploadgroups as $attachments) {
        if (empty($attachments['name'])) {
            continue;
        }

        $names = is_array($attachments['name']) ? $attachments['name'] : [$attachments['name']];
        $tmpnames = is_array($attachments['tmp_name'] ?? null) ? $attachments['tmp_name'] : [$attachments['tmp_name'] ?? ''];
        $errors = is_array($attachments['error'] ?? null) ? $attachments['error'] : [$attachments['error'] ?? UPLOAD_ERR_NO_FILE];

        foreach ($names as $index => $filename) {
            if (
                empty($tmpnames[$index]) || !isset($errors[$index]) ||
                    (int)$errors[$index] !== UPLOAD_ERR_OK
            ) {
                continue;
            }

            $cleanfilename = clean_param($filename, PARAM_FILE);
            if ($cleanfilename === '') {
                continue;
            }

            $fs->create_file_from_pathname([
                'contextid' => $context->id,
                'component' => 'mod_kanban',
                'filearea' => $filearea,
                'itemid' => (int)$cardid,
                'userid' => (int)$USER->id,
                'filepath' => '/',
                'filename' => $cleanfilename,
            ], $tmpnames[$index]);
            $filesaved++;
        }
    }

    return $filesaved;
}

/**
 * Find a card attachment after checking the current user's access.
 *
 * @param \stdClass $course
 * @param \stdClass $cm
 * @param \context $context
 * @param string $filearea
 * @param array $args
 */
function kanban_get_accessible_card_attachment($course, $cm, $context, $filearea, $args) {
    global $DB, $USER;

    if ($context->contextlevel != CONTEXT_MODULE) {
        return false;
    }

    if ($filearea === 'final_submissions') {
        require_login($course, false, $cm);
        require_capability('mod/kanban:view', $context);
        kanban_require_single_group_membership($cm);
        $groupid = (int)array_shift($args);
        if (!kanban_final_group_access($cm, $groupid, $context)) {
            return false;
        }

        $filename = array_pop($args);
        if ($filename === null) {
            return false;
        }
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
        return get_file_storage()->get_file(
            $context->id,
            'mod_kanban',
            $filearea,
            $groupid,
            $filepath,
            $filename
        );
    }

    if (!in_array($filearea, ['card_attachments', 'submission_files', 'member_work_submission'], true)) {
        return false;
    }

    require_login($course, false, $cm);
    kanban_require_single_group_membership($cm);

    $itemid = (int)array_shift($args);
    if ($filearea === 'member_work_submission') {
        $work = $DB->get_record('kanban_card_subtasks', ['id' => $itemid], '*', MUST_EXIST);
        $card = $DB->get_record('kanban_cards', ['id' => $work->cardid], '*', MUST_EXIST);
        $isassignee = (int)$work->assigneeid === (int)$USER->id;
        $isleader = !empty($card->group_leaderid) && (int)$card->group_leaderid === (int)$USER->id;
        $isgroupmember = !empty($card->groupid) && groups_is_member((int)$card->groupid, (int)$USER->id);
        $isteacher = has_capability('mod/kanban:reviewmemberwork', $context) ||
            has_capability('mod/kanban:viewcontribution', $context) ||
            has_capability('mod/kanban:managecards', $context) ||
            has_capability('mod/kanban:viewdashboard', $context) ||
            has_capability('moodle/site:accessallgroups', $context);
        $shared = $DB->get_field('kanban', 'sharedwork', ['id' => $card->kanbanid]);
        if (!$shared && $isteacher && $work->status !== 'accepted') {
            return false;
        }
        if (!$isassignee && !$isleader && !($shared && $isgroupmember) && !$isteacher) {
            return false;
        }
    } else {
        $card = $DB->get_record('kanban_cards', ['id' => $itemid], '*', MUST_EXIST);
    }
    if ((int)$card->kanbanid !== (int)$cm->instance) {
        return false;
    }
    if (!kanban_user_has_group_access($cm, $card->groupid, $context) && !has_capability('moodle/site:accessallgroups', $context)) {
        return false;
    }

    $filename = array_pop($args);
    if ($filename === null) {
        return false;
    }
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    return get_file_storage()->get_file(
        $context->id,
        'mod_kanban',
        $filearea,
        $itemid,
        $filepath,
        $filename
    );
}

/**
 * Serve a Kanban activity file after checking access.
 *
 * @param \stdClass $course
 * @param \stdClass $cm
 * @param \context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 */
function kanban_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($filearea === 'activityfiles') {
        require_login($course, true, $cm);
        require_capability('mod/kanban:view', $context);
        if (
            $context->contextlevel != CONTEXT_MODULE || $context->instanceid != $cm->id ||
                count($args) != 2 || array_shift($args) !== '0'
        ) {
            send_file_not_found();
        }
        $file = get_file_storage()->get_file($context->id, 'mod_kanban', $filearea, 0, '/', array_pop($args));
        if (!$file || $file->is_directory()) {
            send_file_not_found();
        }
        send_stored_file($file, 0, 0, true, $options);
    }
    $file = kanban_get_accessible_card_attachment($course, $cm, $context, $filearea, $args);
    if (!$file) {
        send_file_not_found();
    }

    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Return the user IDs assigned to a Kanban card.
 *
 * @param int $cardid
 */
function kanban_get_card_assignee_ids($cardid) {
    global $DB;

    $assigneeids = [];
    foreach ($DB->get_records('kanban_card_assignees', ['cardid' => (int) $cardid], 'id ASC') as $assignee) {
        $assigneeids[] = (int) $assignee->userid;
    }

    return array_values(array_unique($assigneeids));
}

/**
 * Return the member roster eligible for deliverables and contribution on a card.
 * Group work belongs to every member of its Moodle group, even when the parent
 * card itself is assigned to only one representative.
 *
 * @param stdClass $card Parent Kanban card.
 * @return int[] User IDs.
 */
function kanban_get_card_member_ids($card) {
    $groupid = (int)($card->groupid ?? 0);
    if ($groupid > 0) {
        $groupmemberids = [];
        foreach (groups_get_members($groupid, 'u.id', 'u.id ASC') as $member) {
            $groupmemberids[] = (int)$member->id;
        }
        if ($groupmemberids) {
            return $groupmemberids;
        }
    }

    $memberids = kanban_get_card_assignee_ids((int)$card->id);
    if (!$memberids && !empty($card->assigned_to)) {
        $memberids[] = (int)$card->assigned_to;
    }
    return array_values(array_unique(array_map('intval', $memberids)));
}

/**
 * Return the display names of a card's assignees.
 *
 * @param int $cardid
 */
function kanban_get_card_assignee_names($cardid) {
    global $DB;

    $assigneeids = kanban_get_card_assignee_ids($cardid);
    if (empty($assigneeids)) {
        return '';
    }

    $names = [];
    foreach ($assigneeids as $assigneeid) {
        $user = $DB->get_record(
            'user',
            ['id' => $assigneeid],
            'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename'
        );
        if ($user) {
            $names[] = fullname($user);
        }
    }

    return implode(', ', $names);
}

/**
 * Validate that selected card assignees are allowed in this activity.
 *
 * @param \stdClass $cm
 * @param array $assigneeids
 */
function kanban_validate_assignee_list($cm, $assigneeids = []) {
    global $DB, $USER;

    $context = context_module::instance($cm->id);
    $assigneeids = array_map('intval', array_filter((array) $assigneeids, function ($assigneeid) {
        return (int) $assigneeid > 0;
    }));

    if (empty($assigneeids)) {
        return [];
    }

    if (has_capability('moodle/site:accessallgroups', $context)) {
        $allowed = [];
        foreach (get_enrolled_users($context, '', 0, 'u.id') as $user) {
            $allowed[] = (int) $user->id;
        }
    } else {
        $groupid = groups_get_activity_group($cm, true);
        $allowed = [];
        if ($groupid) {
            $members = groups_get_members($groupid, 'u.id', 'u.lastname, u.firstname');
            foreach ($members as $member) {
                $allowed[] = (int) $member->id;
            }
        } else {
            $allowed = [$DB->get_field('user', 'id', ['id' => $USER->id]) ? (int) $USER->id : 0];
        }
    }

    $allowed = array_unique(array_filter($allowed, function ($userid) {
        return $userid > 0;
    }));

    foreach ($assigneeids as $assigneeid) {
        if (!in_array($assigneeid, $allowed, true)) {
            throw new moodle_exception('nopermissions', 'error');
        }
    }

    return array_values(array_unique($assigneeids));
}

/**
 * Đồng bộ danh sách assignee của card. Chỉ chạm assignees/assigned_to,
 * KHÔNG đổi groupid (group được chốt lúc tạo card) để tránh card nhảy nhóm
 * ngầm khi user có accessallgroups sửa card.
 *
 * @param int $cardid
 * @param array $assigneeids
 */
function kanban_set_card_assignees($cardid, $assigneeids) {
    global $DB;

    $cardid = (int) $cardid;
    $assigneeids = array_values(array_unique(array_map('intval', array_filter((array) $assigneeids, function ($assigneeid) {
        return (int) $assigneeid > 0;
    }))));

    $DB->delete_records('kanban_card_assignees', ['cardid' => $cardid]);

    foreach ($assigneeids as $assigneeid) {
        $DB->insert_record('kanban_card_assignees', (object) ['cardid' => $cardid, 'userid' => $assigneeid]);
    }

    if (!empty($assigneeids)) {
        $DB->set_field('kanban_cards', 'assigned_to', (int) $assigneeids[0], ['id' => $cardid]);
    } else {
        $DB->set_field('kanban_cards', 'assigned_to', 0, ['id' => $cardid]);
    }

    return $assigneeids;
}

/**
 * Return the group members available for card assignment.
 *
 * @param \stdClass $cm
 */
function kanban_get_group_members_for_assignee_selection($cm) {
    $context = context_module::instance($cm->id);
    $currentgroup = groups_get_activity_group($cm, true);

    if (!$currentgroup && !has_capability('moodle/site:accessallgroups', $context)) {
        return [];
    }

    if ($currentgroup) {
        $members = groups_get_members(
            $currentgroup,
            'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename',
            'u.lastname, u.firstname'
        );
        $users = [];
        foreach ($members as $member) {
            $users[] = [
                'id' => (int) $member->id,
                'fullname' => fullname($member),
            ];
        }
        return $users;
    }

    $users = get_enrolled_users(
        $context,
        '',
        0,
        'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename'
    );
    $result = [];
    foreach ($users as $user) {
        $result[] = [
            'id' => (int) $user->id,
            'fullname' => fullname($user),
        ];
    }
    return $result;
}

/**
 * Check whether a column is the final workflow column.
 *
 * @param \stdClass $column
 * @param int $kanbanid
 */
function kanban_is_done_column($column, $kanbanid) {
    global $DB;

    $lastcolumn = $DB->get_record_sql(
        'SELECT id FROM {kanban_columns} WHERE kanbanid = ? ORDER BY sortorder DESC, id DESC',
        [$kanbanid],
        IGNORE_MULTIPLE
    );
    return $lastcolumn && (int)$lastcolumn->id === (int)$column->id;
}

/**
 * Get the default workflow columns by their ordering.
 *
 * @param int $kanbanid Kanban instance ID.
 * @return array Column IDs keyed by todo, inprogress and done.
 */
function kanban_get_workflow_column_ids($kanbanid) {
    global $DB;

    $columns = array_values($DB->get_records('kanban_columns', ['kanbanid' => (int)$kanbanid], 'sortorder ASC, id ASC'));
    if (empty($columns)) {
        return [];
    }

    $mapped = [];
    foreach ($columns as $col) {
        if (!empty($col->statekey)) {
            $mapped[$col->statekey] = (int)$col->id;
        }
    }
    if (!empty($mapped['notstarted']) && !empty($mapped['inprogress']) && !empty($mapped['completed'])) {
        return [
            'todo' => $mapped['notstarted'],
            'inprogress' => $mapped['inprogress'],
            'review' => $mapped['review'] ?? $mapped['inprogress'],
            'done' => $mapped['completed'],
        ];
    }

    if (count($columns) < 3) {
        return [];
    }

    return [
        'todo' => (int)$columns[0]->id,
        'inprogress' => (int)$columns[1]->id,
        'review' => (int)$columns[1]->id,
        'done' => (int)$columns[count($columns) - 1]->id,
    ];
}

/** Dispatch one Moodle message to a prevalidated recipient list. */
/**
 * Notify assigned users about a card event.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 * @param string $event
 * @param array|null $onlyids
 */
function kanban_notify_card_assignees($card, $cm, $event, $onlyids = null) {
    global $DB, $USER;

    if (!get_config('mod_kanban', 'enablenotifications')) {
        return 0;
    }

    $assigneeids = kanban_get_card_assignee_ids($card->id);
    if ($onlyids !== null) {
        $assigneeids = array_values(array_intersect($assigneeids, array_map('intval', $onlyids)));
    }
    if (empty($assigneeids)) {
        return 0;
    }

    $kanban = $DB->get_record('kanban', ['id' => $card->kanbanid], '*', MUST_EXIST);
    $context = context_module::instance($cm->id);
    $isgroupcard = !empty($card->groupid);
    $url = new moodle_url('/mod/kanban/view.php', ['id' => $cm->id, 'cardid' => $card->id]);
    $subjectkey = $event === 'deadline_warning' || $event === 'deadline_overdue'
        ? 'message_deadline_subject' : ($event === 'assigned'
            ? 'message_cardassigned_subject' : 'message_cardupdated_subject');
    $subject = get_string($subjectkey, 'mod_kanban');
    $message = format_string($card->title) . "\n\n" . format_string($kanban->name);
    if ($event === 'deadline_warning') {
        $message .= "\n" . get_string('deadline_warning_message', 'mod_kanban', userdate($card->duedate));
    } else if ($event === 'deadline_overdue') {
        $message .= "\n" . get_string('deadline_overdue_message', 'mod_kanban', userdate($card->duedate));
    } else {
        $message .= "\n" . get_string('card_updated_message', 'mod_kanban');
    }

    $sent = 0;
    foreach ($assigneeids as $assigneeid) {
        if ((int)$assigneeid === (int)$USER->id && $event !== 'deadline_warning' && $event !== 'deadline_overdue') {
            continue;
        }
        $recipient = $DB->get_record('user', ['id' => $assigneeid, 'deleted' => 0]);
        if (
            !$recipient || !empty($recipient->suspended) || !is_enrolled($context, $recipient, '', true) ||
                !has_capability('mod/kanban:view', $context, $recipient) ||
                ($isgroupcard && !groups_is_member((int)$card->groupid, (int)$recipient->id))
        ) {
            continue;
        }
        $notification = new \core\message\message();
        $notification->component = 'mod_kanban';
        $notification->name = $event === 'deadline_warning' || $event === 'deadline_overdue'
            ? 'deadline' : ($event === 'assigned' ? 'cardassigned' : 'cardupdated');
        $notification->userfrom = \core_user::get_noreply_user();
        $notification->userto = $recipient;
        $notification->subject = $subject;
        $notification->fullmessage = $message;
        $notification->fullmessageformat = FORMAT_PLAIN;
        $notification->smallmessage = $subject . ': ' . format_string($card->title);
        $notification->notification = 1;
        $notification->contexturl = $url->out(false);
        $notification->contexturlname = format_string($card->title);
        if (message_send($notification) !== false) {
            $sent++;
        }
    }

    return $sent;
}

/**
 * Record a change to a Kanban card in its history table.
 *
 * @param int $cardid
 * @param string $action
 * @param mixed $details
 */
function kanban_log_card_change($cardid, $action, $details = '') {
    global $DB, $USER;
    $record = new stdClass();
    $record->cardid = $cardid;
    $record->userid = $USER->id;
    $record->action = $action;
    $record->details = $details;
    $record->timecreated = time();
    return $DB->insert_record('kanban_card_history', $record);
}

/**
 * All child work must be approved, including work hidden from the current viewer.
 *
 * @param int $cardid
 */
function kanban_ready_for_review(int $cardid): bool {
    global $DB;
    return !$DB->record_exists_select(
        'kanban_card_subtasks',
        'cardid = ? AND (status IS NULL OR status <> ?)',
        [$cardid, 'accepted']
    );
}

/**
 * Stable across course restores where file and context IDs change.
 *
 * @param string $area
 * @param string $path
 * @param string $name
 */
function kanban_cover_key(string $area, string $path, string $name): string {
    return sha1($area . $path . $name);
}

/**
 * An unset cover defaults to the first task image. An explicit removal hides all images.
 *
 * @param \stdClass $card
 * @param string $area
 * @param string $path
 * @param string $name
 */
function kanban_cover_matches($card, string $area, string $path, string $name): bool {
    return empty($card->coverkey) ? $area === 'card_attachments'
        : $card->coverkey === kanban_cover_key($area, $path, $name);
}

/**
 * Only a manager or the designated group representative can curate a cover.
 *
 * @param \stdClass $card
 * @param \stdClass $cm
 * @param \context $context
 * @param string $area
 * @param bool $remove
 */
function kanban_can_choose_cover($card, $cm, $context, string $area, bool $remove): bool {
    global $USER;
    return has_capability('mod/kanban:managecards', $context) ||
        (($remove || $area === 'submission_files') && (int)$card->group_leaderid === (int)$USER->id &&
            kanban_can_submit_group_work($card, $cm, $context));
}

/**
 * Group final files by their actual item id, including empty groups in the teacher overview.
 *
 * @param \stdClass $cm
 * @param int $groupid
 */
function kanban_final_file_rows($cm, int $groupid): array {
    global $USER;
    $context = context_module::instance($cm->id);
    $all = !$groupid && groups_get_activity_groupmode($cm) && has_capability('mod/kanban:managecards', $context);
    if (!$all && !kanban_final_group_access($cm, $groupid, $context)) {
        return [];
    }
    $rows = [];
    if ($all) {
        $userid = has_capability('moodle/site:accessallgroups', $context) ? 0 : $USER->id;
        foreach (\mod_kanban\local\board_groups::visible($cm, $userid) as $group) {
            $rows[$group->id] = ['groupname' => format_string($group->name), 'files' => [], 'submitted' => false];
        }
    }
    $files = get_file_storage()->get_area_files(
        $context->id,
        'mod_kanban',
        'final_submissions',
        $all ? false : $groupid,
        'itemid, filename',
        false
    );
    foreach ($files as $file) {
        $id = (int)$file->get_itemid();
        if ($all && !isset($rows[$id]) && ($id || $userid)) {
            continue;
        }
        if (!isset($rows[$id])) {
            $rows[$id] = ['groupname' => $all ? get_string('final_group_none', 'mod_kanban') : '', 'files' => []];
        }
        $rows[$id]['submitted'] = true;
        $rows[$id]['files'][] = [
            'filename' => $file->get_filename(),
            'url' => moodle_url::make_pluginfile_url(
                $context->id,
                'mod_kanban',
                'final_submissions',
                $id,
                $file->get_filepath(),
                $file->get_filename()
            )->out(false),
        ];
    }
    return array_values($rows);
}
