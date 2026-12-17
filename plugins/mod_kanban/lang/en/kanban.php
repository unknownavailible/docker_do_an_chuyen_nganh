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
 * Kanban implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Kanban Board';
$string['modulename'] = 'Kanban Board';
$string['modulenameplural'] = 'Kanban Boards';
$string['modulename_help'] = 'The Kanban Board activity allows students to manage group project progress visually.';
$string['kanbanname'] = 'Kanban Board Title';
$string['pluginadministration'] = 'Kanban administration';
$string['defaultcolumns'] = 'Default Columns';
$string['addcard'] = 'Add Card';
$string['column_todo'] = 'To Do';
$string['column_inprogress'] = 'In Progress';
$string['column_done'] = 'Done';
$string['dashboard'] = 'Teacher Dashboard';
$string['progress'] = 'Completion Rate';
$string['overdue'] = 'Overdue Tasks';
$string['kanban:addinstance'] = 'Add a new Kanban board';
$string['kanban:view'] = 'View Kanban board';
$string['kanban:managecards'] = 'Manage cards on Kanban board';
$string['kanban:updateprogress'] = 'Update assigned task progress and submissions';
$string['kanban:viewdashboard'] = 'View Kanban dashboard';
$string['commentrequired'] = 'Please enter a comment.';
$string['error_multiple_groups'] = 'You belong to more than one group in this course. To use Kanban, ' .
    'you must belong to only one group. Please contact your teacher to update your group membership.';
$string['unknowncreator'] = 'Unknown';
$string['kanban:managecolumns'] = 'Manage Kanban columns';
$string['errorcolumnnotempty'] = 'The column "{$a}" cannot be deleted while it contains cards.';
$string['errorinvalidcolumncolor'] = 'The column color is invalid.';
$string['errorinvalidwiplimit'] = 'The WIP limit must be a non-negative integer.';
$string['errorwiplimit'] = 'The "{$a->column}" column has reached its limit of {$a->limit} cards.';
$string['cannotdeleteallcolumns'] = 'A Kanban board must have at least one column.';
$string['task_deadline_notifications'] = 'Send Kanban deadline notifications';
$string['enablenotifications'] = 'Enable Kanban notifications';
$string['enablenotifications_desc'] = 'Allow notifications for new tasks, assignments, card updates, comments, ' .
    'progress reminders and deadline warnings.';
$string['message_cardassigned_subject'] = 'You have been assigned a Kanban task';
$string['message_activity_new_subject'] = 'New Kanban activity';
$string['message_activity_new'] = 'New Kanban activity: {$a}';
$string['message_memberworkassigned_subject'] = 'You have been assigned shared work';
$string['message_memberworkassigned'] = 'You have been assigned "{$a->subtask}" in "{$a->card}".';
$string['message_task_started_subject'] = 'Kanban task started';
$string['message_task_started'] = '"{$a->card}" in "{$a->kanban}" moved to In Progress.';
$string['message_memberwork_submitted_subject'] = 'Member work submitted';
$string['message_memberwork_submitted'] = '"{$a->subtask}" in "{$a->card}" has been submitted.';
$string['message_memberwork_reviewed_subject'] = 'Member work reviewed';
$string['message_memberwork_reviewed_accepted'] = '"{$a->subtask}" in "{$a->card}" was accepted.';
$string['message_memberwork_reviewed_revision'] = '"{$a->subtask}" in "{$a->card}" needs revision.';
$string['message_groupwork_submitted_subject'] = 'Common work submitted for review';
$string['message_groupwork_submitted'] = 'The group submitted "{$a->card}" in "{$a->kanban}" for teacher review.';
$string['message_groupwork_revision_subject'] = 'Common work needs revision';
$string['message_groupwork_revision'] = 'The teacher requested changes to "{$a->card}". Open the review comment for details.';
$string['message_groupwork_revision_link'] = 'View review comment';
$string['message_groupwork_completed_subject'] = 'Common work completed';
$string['message_groupwork_completed'] = '"{$a->card}" in "{$a->kanban}" has been approved as complete by the teacher.';
$string['messageprovider:groupsubmitted'] = 'Common work submitted for review';
$string['messageprovider:groupworkrevision'] = 'Common work needs revision';
$string['messageprovider:groupworkcompleted'] = 'Common work approved as complete';
$string['message_cardupdated_subject'] = 'A Kanban task was updated';
$string['message_deadline_subject'] = 'Kanban deadline warning';
$string['message_todo_new_subject'] = 'New Kanban task';
$string['message_todo_new'] = 'There is a new task. Start working on: {$a}';
$string['message_progress_midpoint_subject'] = 'Kanban task progress reminder';
$string['message_progress_midpoint'] = 'Please finish these In Progress tasks soon: {$a}';
$string['message_remaining_deadline_subject'] = 'Kanban deadline is approaching';
$string['message_remaining_deadline'] = 'Only {$a->time} remains. Please complete the assignment tasks as soon as ' .
    'possible: {$a->cards}';
$string['deadline_warning_message'] = 'The card is due at {$a}.';
$string['deadline_overdue_message'] = 'The card was overdue at {$a}.';
$string['card_updated_message'] = 'The card was assigned, moved, commented on or updated.';
$string['linkedassignment'] = 'Linked assignment';
$string['linkedassignment_help'] = 'Select an assignment (mod_assign) in the same course to link with this Kanban ' .
    'board. Its name, link and due date will be shown on the board. The dashboard can show submission status and ' .
    'grades when you have permission; submissions, grades and feedback are not changed by Kanban. Select "No link" ' .
    'for internal task management.';
$string['nolinkedassignment'] = 'No link';
$string['linkedassignmentduedate'] = 'Assignment due date: {$a}';
$string['assignment_progress_title'] = 'Linked Assignment progress';
$string['assignment_submission_status'] = 'Submission status';
$string['assignment_grade'] = 'Grade';
$string['assignment_feedback'] = 'Feedback';
$string['assignment_view_feedback'] = 'Open Assignment';
$string['assignment_not_graded'] = 'Not graded';
$string['assignment_no_participants'] = 'No enrolled students with permission to submit.';
$string['assignment_select_group'] = 'Select a group to view its Assignment progress.';
$string['assignment_no_permission'] = 'You do not have permission to view progress for this Assignment.';
$string['assignment_blind_marking'] = 'Progress is hidden while anonymous marking is enabled.';
$string['assignment_unavailable'] = 'Assignment progress is unavailable.';
$string['eventcardcreated'] = 'Kanban card created';
$string['eventcardupdated'] = 'Kanban card updated';
$string['eventcardmoved'] = 'Kanban card moved';
$string['eventcarddeleted'] = 'Kanban card deleted';
$string['eventcommentcreated'] = 'Kanban card comment created';
$string['privacy:metadata:kanban'] = 'The Kanban activity stores the user who created each board.';
$string['privacy:metadata:kanban:creatorid'] = 'The ID of the user who created the board.';
$string['privacy:metadata:kanban_members'] = 'Stores Kanban membership, group, role and self-evaluation data.';
$string['privacy:metadata:kanban_members:userid'] = 'The ID of the member.';
$string['privacy:metadata:kanban_members:groupid'] = 'The group the member belongs to.';
$string['privacy:metadata:kanban_members:student_role'] = 'The member role recorded on the Kanban board.';
$string['privacy:metadata:kanban_members:self_evaluation'] = 'The member self-evaluation.';
$string['privacy:metadata:kanban_members:is_evaluated'] = 'Whether the member has been evaluated.';
$string['privacy:metadata:kanban_cards'] = 'Kanban cards may store the ID of an assigned user.';
$string['privacy:metadata:kanban_cards:assigned_to'] = 'The ID of the user assigned to the card (legacy assignment field).';
$string['privacy:metadata:kanban_cards:group_leaderid'] = 'The member selected to submit work on behalf of the group.';
$string['privacy:metadata:kanban_cards:creatorid'] = 'The user who created the task.';
$string['privacy:metadata:kanban_cards:submission_url'] = 'The URL submitted as learner work.';
$string['privacy:metadata:kanban_card_assignees'] = 'Stores users assigned to Kanban cards.';
$string['privacy:metadata:kanban_card_assignees:userid'] = 'The ID of an assigned user.';
$string['privacy:metadata:kanban_card_comments'] = 'Stores comments users wrote on Kanban cards.';
$string['privacy:metadata:kanban_card_comments:userid'] = 'The ID of the comment author.';
$string['privacy:metadata:kanban_card_comments:comment'] = 'The comment text.';
$string['privacy:metadata:kanban_card_comments:timecreated'] = 'When the comment was created.';
$string['privacy:metadata:kanban_card_history'] = 'Stores the actions users performed on Kanban cards.';
$string['privacy:metadata:kanban_card_history:userid'] = 'The ID of the user who performed the action.';
$string['privacy:metadata:kanban_card_history:action'] = 'The action performed.';
$string['privacy:metadata:kanban_card_history:details'] = 'Details about the action.';
$string['privacy:metadata:kanban_card_history:timecreated'] = 'When the action was recorded.';
$string['privacy:metadata:files'] = 'Kanban card attachments are stored and managed by Moodle core files.';
$string['dashboard_kpi_total'] = 'Total tasks';
$string['dashboard_kpi_progress'] = 'Completion rate';
$string['dashboard_kpi_overdue'] = 'Overdue tasks';
$string['dashboard_kpi_duesoon'] = 'Due soon (48h)';
$string['dashboard_kpi_review'] = 'Waiting for review';
$string['dashboard_review_title'] = 'Submissions waiting for teacher review';
$string['dashboard_no_review'] = 'There are no submissions waiting for review.';
$string['dashboard_open_submission'] = 'Open submission';
$string['dashboard_open_board'] = 'Open board';
$string['dashboard_review_action'] = 'Review submission';
$string['requestrevision'] = 'Request changes';
$string['approvetask'] = 'Approve completion';
$string['revisioncommentrequired'] = 'Enter feedback before requesting changes.';
$string['dashboard_action'] = 'Action';
$string['dashboard_th_review'] = 'Waiting for review';
$string['dashboard_column_dist'] = 'Tasks by workflow status';
$string['dashboard_progress_pie'] = 'Completion and overdue rate';
$string['dashboard_remaining'] = 'Remaining';
$string['dashboard_expired'] = 'Overdue';
$string['dashboard_back'] = '← Back to Kanban board';
$string['dashboard_member_title'] = 'Contribution by group member';
$string['dashboard_th_member'] = 'Member';
$string['dashboard_th_tasks'] = 'Assigned tasks';
$string['dashboard_th_done'] = 'Done';
$string['dashboard_th_overdue'] = 'Overdue';
$string['dashboard_th_percent'] = 'Contribution (%)';
$string['dashboard_th_progress'] = 'Progress';
$string['dashboard_unassigned'] = 'Unassigned';
$string['dashboard_nodata'] = 'No assignment data yet';
$string['dashboard_overdue_title'] = 'Overdue and upcoming deadlines';
$string['dashboard_th_card'] = 'Task';
$string['dashboard_th_status'] = 'Status';
$string['dashboard_th_assignees'] = 'Assignees';
$string['dashboard_th_duedate'] = 'Due date';
$string['dashboard_no_warning'] = 'No overdue or upcoming tasks.';
$string['error_duedate_past'] = 'The due date cannot be in the past!';
$string['required'] = 'The task name is required';
$string['msg_card_created'] = 'Card created successfully';
$string['msg_card_updated'] = 'Card updated successfully';
$string['msg_card_moved'] = 'Card moved successfully';
$string['msg_card_deleted'] = 'Card deleted successfully';
$string['msg_comment_saved'] = 'Comment saved';
$string['msg_file_deleted'] = 'File deleted';
$string['history_created'] = 'Card created';
$string['history_updated'] = 'Card updated';
$string['history_deleted'] = 'Card deleted';
$string['history_moved'] = 'Moved to column {$a}';
$string['history_commented_teacher'] = 'Added a teacher comment';
$string['history_commented'] = 'Added a comment';
$string['history_deadline_overdue'] = 'Card is overdue';
$string['history_deadline_warning'] = 'Card is due soon';
$string['creator'] = 'Created by';
$string['createdat'] = 'Created';
$string['updatedat'] = 'Last updated';
$string['taskurl'] = 'Assignment instructions URL';
$string['submissionurl'] = 'Submission URL';
$string['taskfile'] = 'Assignment file';
$string['submissionfile'] = 'Submission file';
$string['error_assignment_fields_required'] = 'An assignee and deadline are required for a teacher-assigned task.';
$string['error_upload_failed'] = 'File upload failed (code {$a}). No task was created.';
$string['error_upload_empty'] = 'Choose at least one valid file to upload.';
$string['msg_file_uploaded'] = 'File uploaded';
$string['msg_progress_updated'] = 'Progress updated';
$string['history_file_added'] = 'added a file';
$string['history_progress_notstarted'] = 'marked the task as not started';
$string['history_progress_inprogress'] = 'started the task';
$string['history_progress_review'] = 'submitted the task for teacher review';
$string['history_progress_completed'] = 'approved and completed the task';
$string['workflowstate'] = 'Task progress';
$string['workflow_notstarted'] = 'Not started';
$string['workflow_inprogress'] = 'In progress';
$string['workflow_review'] = 'Waiting for teacher review';
$string['workflow_completed'] = 'Completed (teacher approved)';
$string['saveprogress'] = 'Save progress';
$string['addfile'] = 'Add a file after creation';
$string['uploadsubmission'] = 'Upload submission file';
$string['uploadtaskfile'] = 'Upload assignment file';
$string['addcolumn'] = 'Add column';
$string['editcolumn'] = 'Edit column';
$string['deletecolumn'] = 'Delete column';
$string['moveleft'] = 'Move left';
$string['moveright'] = 'Move right';
$string['editcard'] = 'Edit task';
$string['deletecard'] = 'Delete task';
$string['viewdetails'] = 'View details';
$string['feedback'] = 'Feedback';
$string['feedback_title'] = 'Has teacher feedback';
$string['overdue_badge'] = 'Overdue: {$a}';
$string['duesoon_badge'] = 'Due soon: {$a}';
$string['nocards'] = 'No tasks yet';
$string['addcard_title'] = 'Add new task';
$string['cardname'] = 'Task name';
$string['cardname_ph'] = 'E.g. Database design';
$string['carddesc'] = 'Description';
$string['carddesc_ph'] = 'Detailed requirements...';
$string['cardduedate'] = 'Due date';
$string['cardduedate_help'] = 'Pick the date and time';
$string['cardassignee'] = 'Assign to';
$string['cardassignee_help'] = 'Tick to select one or more people.';
$string['group_leader'] = 'Group representative';
$string['select_group_leader'] = 'Select a group representative';
$string['group_leader_help'] = 'This learner submits the shared URL and files and updates the group task status.';
$string['group_leader_display'] = 'Group representative: {$a}';
$string['group_leader_must_be_assignee'] = 'The group representative must be one of the assigned learners.';
$string['cardassignee_help_edit'] = 'Tick to select one or more people. Untick all to unassign.';
$string['noassignee'] = 'No members available';
$string['cardurl'] = 'Attachment URL';
$string['cardurl_help'] = 'Docs, source code or design links...';
$string['cardfiles'] = 'Attachments';
$string['cardfiles_help'] = 'Multiple files allowed.';
$string['btn_cancel'] = 'Cancel';
$string['btn_create'] = 'Create task';
$string['btn_save'] = 'Save changes';
$string['btn_close'] = 'Close';
$string['detail_title'] = 'Task details';
$string['detail_desc'] = 'Description:';
$string['detail_files'] = 'Attachments:';
$string['detail_assignee'] = 'Assignees:';
$string['detail_status'] = 'Status:';
$string['detail_duedate'] = 'Due date:';
$string['detail_url'] = 'Submission URL:';
$string['comments_title'] = 'Comments';
$string['comment_ph'] = 'Type a comment...';
$string['history_title'] = 'Change history';

// Strings used by amd/src/board.js (preloaded with strings_for_js in view.php).
$string['loading'] = 'Loading...';
$string['subtask_saved'] = 'Member deliverable assigned.';
$string['contribution_adjustment_saved'] = 'Contribution adjustment saved.';
$string['message_contribution_adjusted_subject'] = 'Your contribution share was updated';
$string['message_contribution_adjusted'] = 'Your contribution share for "{$a->card}" in "{$a->kanban}" was updated by the teacher.';
$string['message_contribution_tab_link'] = 'View contribution share';
$string['subtask_deleted'] = 'Member deliverable deleted.';
$string['subtask_updated'] = 'Member deliverable status updated.';
$string['contribution_save_error'] = 'Could not save the data. Please try again.';
$string['loadingattachments'] = 'Loading attachments...';
$string['nocomments'] = 'No comments yet.';
$string['nohistory'] = 'No history yet.';
$string['activityloaderror'] = 'Unable to load the card activity.';
$string['nofiles'] = 'No attachments yet.';
$string['fileloaderror'] = 'Unable to load attachments.';
$string['deletefile'] = 'Delete file';
$string['notitle'] = 'No title';
$string['nodesc'] = 'No description';
$string['overduealert'] = '⚠️ This task is overdue!';
$string['duesoonalert'] = '⏰ This task is due soon!';
$string['noduedate'] = 'No due date';
$string['unknown'] = 'Unknown';
$string['errorgeneric'] = 'Something went wrong!';
$string['confirmdeletefile'] = 'Are you sure you want to delete this attachment?';
$string['confirmdeletecard'] = 'Are you sure you want to delete this task?';
$string['columnnameprompt'] = 'Column name:';
$string['columndescprompt'] = 'Column description:';
$string['columncolorprompt'] = 'Column colour as #RRGGBB:';
$string['columnwipprompt'] = 'WIP limit (0 = no limit):';
$string['confirmdeletecolumn'] = 'Delete column "{$a}"? The column must be empty before it can be deleted.';
$string['errornotjson'] = 'Server returned a non-JSON response (HTTP {$a->status}): {$a->body}';
$string['errorhttpcode'] = 'Server error HTTP {$a}';
$string['teacherworkspace'] = 'Teacher workspace';
$string['studentworkspace'] = 'Learning workspace';
$string['workspacehint'] = 'Track your group’s progress, deadlines and discussion in one place.';
$string['assignwork'] = 'Assign work';
$string['filtertasks'] = 'Search and filter tasks';
$string['searchtasks'] = 'Search by title, description or assignee';
$string['searchtasks_short'] = 'Search tasks';
$string['searchgroups'] = 'Search groups';
$string['searchstudents'] = 'Search students';
$string['quickfilters'] = 'Quick filters';
$string['filterall'] = 'All';
$string['filtermine'] = 'My work';
$string['filteroverdue'] = 'Overdue';
$string['filterunassigned'] = 'Unassigned';
$string['priority_high'] = 'High priority';
$string['priority_medium'] = 'Medium priority';
$string['priority_low'] = 'Low priority';
$string['open'] = 'Open';
$string['visiblecards'] = '{$a} tasks';
$string['boardstructure'] = 'Board structure';
$string['columnsettings'] = 'Column settings';
$string['columnname'] = 'Column name';
$string['columndescription'] = 'Short description';
$string['columncolor'] = 'Identity colour';
$string['columnwip'] = 'Work limit';
$string['columnwiphelp'] = 'Enter 0 for no limit.';

$string['privacy:metadata:kanban_card_subtasks'] = "Subtasks store their assignee and the user who completed them.";
$string['privacy:metadata:kanban_card_subtasks:assigneeid'] = "ID of the subtask assignee.";
$string['privacy:metadata:kanban_card_subtasks:donebyid'] = "ID of the user who marked it complete.";
$string['privacy:metadata:kanban_card_subtasks:title'] = "Subtask title.";
$string['privacy:metadata:kanban_card_subtasks:donetime'] = "When the subtask was marked complete.";
$string['privacy:metadata:kanban_time_log'] = "Time logs store minutes and notes per user.";
$string['privacy:metadata:kanban_time_log:userid'] = "ID of the user recording time.";
$string['privacy:metadata:kanban_time_log:minutes'] = "Minutes recorded.";
$string['privacy:metadata:kanban_time_log:note'] = "Note on the time entry.";
$string['privacy:metadata:kanban_time_log:timecreated'] = "When the time was recorded.";
$string['privacy:metadata:kanban_contrib_adjust'] = "Contribution overrides store percentages, notes and the teacher who made the change.";
$string['privacy:metadata:kanban_contrib_adjust:userid'] = "ID of the member whose contribution was changed.";
$string['privacy:metadata:kanban_contrib_adjust:percent'] = "The contribution percentage set.";
$string['privacy:metadata:kanban_contrib_adjust:note'] = "Reason for the adjustment.";
$string['privacy:metadata:kanban_contrib_adjust:setby'] = "ID of the teacher who made the adjustment.";
$string['dbtablesmissing'] = 'The Kanban database is not fully upgraded (member-work tables or fields are missing). Run the Moodle upgrade, then reload this page.';

$string['privacy:metadata:kanban_card_subtasks:description'] = 'Description of a member deliverable.';
$string['privacy:metadata:kanban_card_subtasks:duedate'] = 'Member deliverable due date.';
$string['privacy:metadata:kanban_card_subtasks:status'] = 'Member deliverable status.';
$string['privacy:metadata:kanban_card_subtasks:submissioncontent'] = 'Submitted result content for a member deliverable.';
$string['privacy:metadata:kanban_card_subtasks:submissionurl'] = 'Result URL for a member deliverable.';
$string['privacy:metadata:kanban_card_subtasks:submittedbyid'] = 'User who submitted a member deliverable.';
$string['privacy:metadata:kanban_card_subtasks:submittedtime'] = 'Member deliverable submission time.';
$string['privacy:metadata:kanban_card_subtasks:reviewedbyid'] = 'User who reviewed a member deliverable.';
$string['privacy:metadata:kanban_card_subtasks:reviewedtime'] = 'Member deliverable review time.';
$string['privacy:metadata:kanban_card_subtasks:reviewcomment'] = 'Feedback on a member deliverable.';
$string['privacy:metadata:kanban_contrib_adjust_history'] = 'History of teacher-adjusted contribution percentages.';
$string['privacy:metadata:kanban_contrib_adjust_history:userid'] = 'Member whose contribution was adjusted.';
$string['privacy:metadata:kanban_contrib_adjust_history:percent'] = 'Saved contribution percentage.';
$string['privacy:metadata:kanban_contrib_adjust_history:note'] = 'Reason for the adjustment.';
$string['privacy:metadata:kanban_contrib_adjust_history:setby'] = 'User who made the adjustment.';
$string['privacy:metadata:kanban_contrib_adjust_history:timecreated'] = 'When the adjustment was made.';
$string['memberwork_unassigned'] = 'Unassigned';
$string['memberwork_inprogress'] = 'In progress';
$string['memberwork_submitted'] = 'Submitted';
$string['memberwork_revision'] = 'Needs more work';
$string['memberwork_accepted'] = 'Accepted';
$string['memberwork_submission_required'] = 'Enter content, a URL, or attach a file before submitting.';
$string['memberwork_review_comment_required'] = 'Enter feedback before requesting more work.';
$string['memberwork_file_uploaded'] = 'Result file uploaded.';

$string['memberwork_updated'] = 'Member deliverable updated.';
$string['memberwork_use_submit'] = 'Submit a result to change the member-work status.';
$string['privacy:metadata:kanban_member_work_messages'] = 'Conversation history for member deliverables.';
$string['privacy:metadata:kanban_member_work_messages:userid'] = 'The user who sent the message.';
$string['privacy:metadata:kanban_member_work_messages:message'] = 'The conversation message.';
$string['privacy:metadata:kanban_member_work_messages:timecreated'] = 'When the message was sent.';

$string['mod/kanban:reviewmemberwork'] = 'View accepted member deliverables';
$string['mod/kanban:adjustcontribution'] = 'Adjust contribution shares and view adjustment history';

$string['kb_board'] = 'Kanban board';
$string['kb_dashboard'] = 'Teacher dashboard';
$string['kb_allgroups'] = 'All groups';
$string['kb_distribution'] = 'Task distribution';
$string['kb_groups'] = 'Group progress';
$string['kb_total'] = 'Total tasks';
$string['kb_review'] = 'In review';
$string['kb_done'] = 'Completed';
$string['kb_late'] = 'Overdue';
$string['kb_reports'] = 'Detailed charts';
$string['kb_approved'] = 'Approved';
