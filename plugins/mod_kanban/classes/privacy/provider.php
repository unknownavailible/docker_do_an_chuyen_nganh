<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Privacy subsystem implementation for mod_kanban.
 *
 * @package    mod_kanban
 * @category   privacy
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_kanban\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for Kanban activity data.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the personal data stored by this plugin.
     *
     * @param collection $items Metadata collection.
     * @return collection
     */
    public static function get_metadata(collection $items): collection {
        $items->add_database_table('kanban', [
            'creatorid' => 'privacy:metadata:kanban:creatorid',
        ], 'privacy:metadata:kanban');
        $items->add_database_table('kanban_members', [
            'userid' => 'privacy:metadata:kanban_members:userid',
            'groupid' => 'privacy:metadata:kanban_members:groupid',
            'student_role' => 'privacy:metadata:kanban_members:student_role',
            'self_evaluation' => 'privacy:metadata:kanban_members:self_evaluation',
            'is_evaluated' => 'privacy:metadata:kanban_members:is_evaluated',
        ], 'privacy:metadata:kanban_members');
        $items->add_database_table('kanban_cards', [
            'assigned_to' => 'privacy:metadata:kanban_cards:assigned_to',
            'group_leaderid' => 'privacy:metadata:kanban_cards:group_leaderid',
            'creatorid' => 'privacy:metadata:kanban_cards:creatorid',
            'submission_url' => 'privacy:metadata:kanban_cards:submission_url',
        ], 'privacy:metadata:kanban_cards');
        $items->add_database_table('kanban_card_assignees', [
            'userid' => 'privacy:metadata:kanban_card_assignees:userid',
        ], 'privacy:metadata:kanban_card_assignees');
        $items->add_database_table('kanban_card_comments', [
            'userid' => 'privacy:metadata:kanban_card_comments:userid',
            'comment' => 'privacy:metadata:kanban_card_comments:comment',
            'timecreated' => 'privacy:metadata:kanban_card_comments:timecreated',
        ], 'privacy:metadata:kanban_card_comments');
        $items->add_database_table('kanban_card_history', [
            'userid' => 'privacy:metadata:kanban_card_history:userid',
            'action' => 'privacy:metadata:kanban_card_history:action',
            'details' => 'privacy:metadata:kanban_card_history:details',
            'timecreated' => 'privacy:metadata:kanban_card_history:timecreated',
        ], 'privacy:metadata:kanban_card_history');
        $items->add_database_table('kanban_card_subtasks', [
            'assigneeid' => 'privacy:metadata:kanban_card_subtasks:assigneeid',
            'donebyid' => 'privacy:metadata:kanban_card_subtasks:donebyid',
            'title' => 'privacy:metadata:kanban_card_subtasks:title',
            'donetime' => 'privacy:metadata:kanban_card_subtasks:donetime',
            'description' => 'privacy:metadata:kanban_card_subtasks:description',
            'duedate' => 'privacy:metadata:kanban_card_subtasks:duedate',
            'status' => 'privacy:metadata:kanban_card_subtasks:status',
            'submissioncontent' => 'privacy:metadata:kanban_card_subtasks:submissioncontent',
            'submissionurl' => 'privacy:metadata:kanban_card_subtasks:submissionurl',
            'submittedbyid' => 'privacy:metadata:kanban_card_subtasks:submittedbyid',
            'submittedtime' => 'privacy:metadata:kanban_card_subtasks:submittedtime',
            'reviewedbyid' => 'privacy:metadata:kanban_card_subtasks:reviewedbyid',
            'reviewedtime' => 'privacy:metadata:kanban_card_subtasks:reviewedtime',
            'reviewcomment' => 'privacy:metadata:kanban_card_subtasks:reviewcomment',
        ], 'privacy:metadata:kanban_card_subtasks');
        $items->add_database_table('kanban_member_work_messages', [
            'userid' => 'privacy:metadata:kanban_member_work_messages:userid',
            'message' => 'privacy:metadata:kanban_member_work_messages:message',
            'timecreated' => 'privacy:metadata:kanban_member_work_messages:timecreated',
        ], 'privacy:metadata:kanban_member_work_messages');
        $items->add_database_table('kanban_time_log', [
            'userid' => 'privacy:metadata:kanban_time_log:userid',
            'minutes' => 'privacy:metadata:kanban_time_log:minutes',
            'note' => 'privacy:metadata:kanban_time_log:note',
            'timecreated' => 'privacy:metadata:kanban_time_log:timecreated',
        ], 'privacy:metadata:kanban_time_log');
        $items->add_database_table('kanban_contrib_adjust', [
            'userid' => 'privacy:metadata:kanban_contrib_adjust:userid',
            'percent' => 'privacy:metadata:kanban_contrib_adjust:percent',
            'note' => 'privacy:metadata:kanban_contrib_adjust:note',
            'setby' => 'privacy:metadata:kanban_contrib_adjust:setby',
        ], 'privacy:metadata:kanban_contrib_adjust');
        $items->add_database_table('kanban_contrib_adjust_history', [
            'userid' => 'privacy:metadata:kanban_contrib_adjust_history:userid',
            'percent' => 'privacy:metadata:kanban_contrib_adjust_history:percent',
            'note' => 'privacy:metadata:kanban_contrib_adjust_history:note',
            'setby' => 'privacy:metadata:kanban_contrib_adjust_history:setby',
            'timecreated' => 'privacy:metadata:kanban_contrib_adjust_history:timecreated',
        ], 'privacy:metadata:kanban_contrib_adjust_history');
        $items->add_subsystem_link('core_files', [], 'privacy:metadata:files');

        return $items;
    }

    /**
     * Return activity contexts containing personal data for the user.
     *
     * @param int $userid User ID.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT c.id
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {kanban} k ON k.id = cm.instance
                 WHERE k.creatorid = :creatorid
                    OR EXISTS (SELECT 1 FROM {kanban_members} km
                                WHERE km.kanbanid = k.id AND km.userid = :memberid)
                    OR EXISTS (SELECT 1 FROM {kanban_cards} card
                                WHERE card.kanbanid = k.id AND card.assigned_to = :legacyassignee)
                    OR EXISTS (SELECT 1 FROM {kanban_card_assignees} assignee
                                JOIN {kanban_cards} card ON card.id = assignee.cardid
                                WHERE card.kanbanid = k.id AND assignee.userid = :assigneeid)
                    OR EXISTS (SELECT 1 FROM {kanban_card_comments} kcmnt
                                JOIN {kanban_cards} card ON card.id = kcmnt.cardid
                                WHERE card.kanbanid = k.id AND kcmnt.userid = :commentuserid)
                    OR EXISTS (SELECT 1 FROM {kanban_card_history} kh
                                JOIN {kanban_cards} card ON card.id = kh.cardid
                                WHERE card.kanbanid = k.id AND kh.userid = :historyuserid)
                    OR EXISTS (SELECT 1 FROM {kanban_card_subtasks} ks
                                JOIN {kanban_cards} card ON card.id = ks.cardid
                                WHERE card.kanbanid = k.id AND (ks.assigneeid = :subtaskuser OR ks.donebyid = :donebyuser))
                    OR EXISTS (SELECT 1 FROM {kanban_member_work_messages} kwm
                                JOIN {kanban_card_subtasks} ks ON ks.id = kwm.subtaskid
                                JOIN {kanban_cards} card ON card.id = ks.cardid
                                WHERE card.kanbanid = k.id AND kwm.userid = :workmessageuser)
                    OR EXISTS (SELECT 1 FROM {kanban_time_log} kt
                                JOIN {kanban_cards} card ON card.id = kt.cardid
                                WHERE card.kanbanid = k.id AND kt.userid = :timeuserid)
                    OR EXISTS (SELECT 1 FROM {kanban_contrib_adjust} ka
                                JOIN {kanban_cards} card ON card.id = ka.cardid
                                WHERE card.kanbanid = k.id AND (ka.userid = :adjustuser OR ka.setby = :adjusteruser))
                    OR EXISTS (SELECT 1 FROM {files} f
                                WHERE f.contextid = c.id AND f.component = :filecomponent
                                  AND (f.filearea = :filearea OR f.filearea = :submissionfilearea
                                       OR f.filearea = :finalsubmissionfilearea)
                                  AND f.userid = :fileuserid
                                  AND f.filename <> :directoryfilename)";
        $params = [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'kanban',
            'creatorid' => $userid,
            'memberid' => $userid,
            'legacyassignee' => $userid,
            'assigneeid' => $userid,
            'commentuserid' => $userid,
            'historyuserid' => $userid,
            'subtaskuser' => $userid,
            'donebyuser' => $userid,
            'workmessageuser' => $userid,
            'timeuserid' => $userid,
            'adjustuser' => $userid,
            'adjusteruser' => $userid,
            'filecomponent' => 'mod_kanban',
            'filearea' => 'card_attachments',
            'submissionfilearea' => 'submission_files',
            'finalsubmissionfilearea' => 'final_submissions',
            'fileuserid' => $userid,
            'directoryfilename' => '.',
        ];
        $contextlist->add_from_sql($sql, $params);

        return $contextlist;
    }

    /**
     * Add users with personal data in this activity context to the user list.
     *
     * @param userlist $userlist User list.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('kanban', $context->instanceid);
        if (!$cm) {
            return;
        }

        $sql = "SELECT creatorid AS userid FROM {kanban} WHERE id = :kanbanid AND creatorid > 0
                UNION SELECT userid FROM {kanban_members} WHERE kanbanid = :memberkanbanid
                UNION SELECT assigned_to AS userid FROM {kanban_cards}
                       WHERE kanbanid = :cardkanbanid AND assigned_to > 0
                UNION SELECT assignee.userid FROM {kanban_card_assignees} assignee
                       JOIN {kanban_cards} card ON card.id = assignee.cardid
                       WHERE card.kanbanid = :assigneekanbanid
                UNION SELECT kcmnt.userid FROM {kanban_card_comments} kcmnt
                       JOIN {kanban_cards} card ON card.id = kcmnt.cardid
                       WHERE card.kanbanid = :commentkanbanid
                UNION SELECT kh.userid FROM {kanban_card_history} kh
                       JOIN {kanban_cards} card ON card.id = kh.cardid
                       WHERE card.kanbanid = :historykanbanid
                UNION SELECT ks.assigneeid AS userid FROM {kanban_card_subtasks} ks
                       JOIN {kanban_cards} card ON card.id = ks.cardid
                       WHERE card.kanbanid = :subtaskkanbanid AND ks.assigneeid > 0
                UNION SELECT ks.donebyid AS userid FROM {kanban_card_subtasks} ks
                       JOIN {kanban_cards} card ON card.id = ks.cardid
                       WHERE card.kanbanid = :donebykanbanid AND ks.donebyid > 0
                UNION SELECT ks.submittedbyid AS userid FROM {kanban_card_subtasks} ks
                       JOIN {kanban_cards} card ON card.id = ks.cardid
                       WHERE card.kanbanid = :submittedbykanbanid AND ks.submittedbyid > 0
                UNION SELECT ks.reviewedbyid AS userid FROM {kanban_card_subtasks} ks
                       JOIN {kanban_cards} card ON card.id = ks.cardid
                       WHERE card.kanbanid = :reviewedbykanbanid AND ks.reviewedbyid > 0
                UNION SELECT kwm.userid FROM {kanban_member_work_messages} kwm
                       JOIN {kanban_card_subtasks} ks ON ks.id = kwm.subtaskid
                       JOIN {kanban_cards} card ON card.id = ks.cardid WHERE card.kanbanid = :workmessagekanbanid
                UNION SELECT kt.userid FROM {kanban_time_log} kt
                       JOIN {kanban_cards} card ON card.id = kt.cardid WHERE card.kanbanid = :timekanbanid
                UNION SELECT ka.userid FROM {kanban_contrib_adjust} ka
                       JOIN {kanban_cards} card ON card.id = ka.cardid WHERE card.kanbanid = :adjustkanbanid
                UNION SELECT ka.setby AS userid FROM {kanban_contrib_adjust} ka
                       JOIN {kanban_cards} card ON card.id = ka.cardid WHERE card.kanbanid = :adjusterkanbanid
                UNION SELECT kah.userid FROM {kanban_contrib_adjust_history} kah
                       JOIN {kanban_cards} card ON card.id = kah.cardid WHERE card.kanbanid = :adjusthistoryuserkanbanid
                UNION SELECT kah.setby AS userid FROM {kanban_contrib_adjust_history} kah
                       JOIN {kanban_cards} card ON card.id = kah.cardid WHERE card.kanbanid = :adjusthistorysetbykanbanid
                UNION SELECT userid FROM {files}
                       WHERE contextid = :filecontextid AND component = :filecomponent
                         AND (filearea = :filearea OR filearea = :submissionfilearea
                              OR filearea = :memberworkfilearea OR filearea = :finalsubmissionfilearea)
                         AND filename <> :directoryfilename AND userid > 0";
        $params = [
            'kanbanid' => $cm->instance,
            'memberkanbanid' => $cm->instance,
            'cardkanbanid' => $cm->instance,
            'assigneekanbanid' => $cm->instance,
            'commentkanbanid' => $cm->instance,
            'historykanbanid' => $cm->instance,
            'subtaskkanbanid' => $cm->instance,
            'donebykanbanid' => $cm->instance,
            'submittedbykanbanid' => $cm->instance,
            'reviewedbykanbanid' => $cm->instance,
            'workmessagekanbanid' => $cm->instance,
            'timekanbanid' => $cm->instance,
            'adjustkanbanid' => $cm->instance,
            'adjusterkanbanid' => $cm->instance,
            'adjusthistoryuserkanbanid' => $cm->instance,
            'adjusthistorysetbykanbanid' => $cm->instance,
            'filecontextid' => $context->id,
            'filecomponent' => 'mod_kanban',
            'filearea' => 'card_attachments',
            'submissionfilearea' => 'submission_files',
            'memberworkfilearea' => 'member_work_submission',
            'finalsubmissionfilearea' => 'final_submissions',
            'directoryfilename' => '.',
        ];
        $userlist->add_from_sql('userid', $sql, $params);
    }

    /**
     * Export personal data for approved activity contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        if (!$contextlist->count()) {
            return;
        }

        $user = $contextlist->get_user();
        foreach ($contextlist as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }

            $cm = get_coursemodule_from_id('kanban', $context->instanceid);
            if (!$cm) {
                continue;
            }

            $kanban = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
            $data = helper::get_context_data($context, $user);
            writer::with_context($context)->export_data([], $data);

            $membership = $DB->get_records('kanban_members', [
                'kanbanid' => $kanban->id,
                'userid' => $user->id,
            ]);
            if ($kanban->creatorid == $user->id) {
                writer::with_context($context)->export_data(['Created board'], (object)[
                    'name' => $kanban->name,
                    'timecreated' => \core_privacy\local\request\transform::datetime($kanban->timecreated),
                    'timemodified' => \core_privacy\local\request\transform::datetime($kanban->timemodified),
                ]);
            }
            if ($membership) {
                foreach ($membership as $membershipid => $record) {
                    unset($record->id, $record->kanbanid, $record->userid);
                    writer::with_context($context)->export_data(['Membership', (string)$membershipid], $record);
                }
            }

            $cards = $DB->get_records_select(
                'kanban_cards',
                'kanbanid = :kanbanid AND (assigned_to = :userid OR id IN
                    (SELECT cardid FROM {kanban_card_assignees} WHERE userid = :assigneeid))',
                ['kanbanid' => $kanban->id, 'userid' => $user->id, 'assigneeid' => $user->id]
            );
            foreach ($cards as $card) {
                $carddata = clone $card;
                unset($carddata->id, $carddata->kanbanid, $carddata->assigned_to);
                $carddata->duedate = $card->duedate ?
                    \core_privacy\local\request\transform::datetime($card->duedate) : null;
                $carddata->timecreated = \core_privacy\local\request\transform::datetime($card->timecreated);
                $carddata->timemodified = \core_privacy\local\request\transform::datetime($card->timemodified);
                writer::with_context($context)->export_data(['Assigned cards', (string)$card->id], $carddata);
            }

            $subtasks = $DB->get_records_sql(
                "SELECT ks.*, card.title AS cardtitle FROM {kanban_card_subtasks} ks
                JOIN {kanban_cards} card ON card.id = ks.cardid WHERE card.kanbanid = :kanbanid
                AND (ks.assigneeid = :userid OR ks.donebyid = :donebyid
                    OR ks.submittedbyid = :submittedbyid OR ks.reviewedbyid = :reviewedbyid)",
                [
                    'kanbanid' => $kanban->id,
                    'userid' => $user->id,
                    'donebyid' => $user->id,
                    'submittedbyid' => $user->id,
                    'reviewedbyid' => $user->id,
                ]
            );
            foreach ($subtasks as $subtask) {
                writer::with_context($context)->export_data(['Subtasks', (string)$subtask->id], (object)[
                    'card' => $subtask->cardtitle, 'title' => $subtask->title, 'description' => $subtask->description,
                    'duedate' => $subtask->duedate
                        ? \core_privacy\local\request\transform::datetime($subtask->duedate) : null,
                    'status' => $subtask->status, 'submissioncontent' => $subtask->submissioncontent,
                    'submissionurl' => $subtask->submissionurl,
                    'submittedby' => (int)$subtask->submittedbyid === (int)$user->id,
                    'submittedtime' => $subtask->submittedtime
                        ? \core_privacy\local\request\transform::datetime($subtask->submittedtime) : null,
                    'reviewedby' => (int)$subtask->reviewedbyid === (int)$user->id,
                    'reviewedtime' => $subtask->reviewedtime
                        ? \core_privacy\local\request\transform::datetime($subtask->reviewedtime) : null,
                    'reviewcomment' => $subtask->reviewcomment,
                ]);
            }
            $messages = $DB->get_records_sql(
                "SELECT kwm.*, work.title AS worktitle, card.title AS cardtitle
                FROM {kanban_member_work_messages} kwm
                JOIN {kanban_card_subtasks} work ON work.id = kwm.subtaskid
                JOIN {kanban_cards} card ON card.id = work.cardid
                WHERE card.kanbanid = :kanbanid AND kwm.userid = :userid",
                ['kanbanid' => $kanban->id, 'userid' => $user->id]
            );
            foreach ($messages as $message) {
                writer::with_context($context)->export_data(['Member work conversations', (string)$message->id], (object)[
                    'card' => $message->cardtitle, 'deliverable' => $message->worktitle,
                    'message' => $message->message,
                    'timecreated' => \core_privacy\local\request\transform::datetime($message->timecreated),
                ]);
            }
            $timelogs = $DB->get_records_sql(
                "SELECT kt.*, card.title AS cardtitle FROM {kanban_time_log} kt
                JOIN {kanban_cards} card ON card.id = kt.cardid WHERE card.kanbanid = :kanbanid AND kt.userid = :userid",
                ['kanbanid' => $kanban->id, 'userid' => $user->id]
            );
            foreach ($timelogs as $log) {
                writer::with_context($context)->export_data(['Time logs', (string)$log->id], (object)[
                    'card' => $log->cardtitle, 'minutes' => (int)$log->minutes, 'note' => $log->note,
                    'timecreated' => \core_privacy\local\request\transform::datetime($log->timecreated),
                ]);
            }
            $adjustments = $DB->get_records_sql(
                "SELECT ka.*, card.title AS cardtitle FROM {kanban_contrib_adjust} ka
                JOIN {kanban_cards} card ON card.id = ka.cardid WHERE card.kanbanid = :kanbanid
                AND (ka.userid = :userid OR ka.setby = :setbyid)",
                ['kanbanid' => $kanban->id, 'userid' => $user->id, 'setbyid' => $user->id]
            );
            foreach ($adjustments as $adjustment) {
                writer::with_context($context)->export_data(['Contribution adjustments', (string)$adjustment->id], (object)[
                    'card' => $adjustment->cardtitle, 'percent' => (float)$adjustment->percent, 'note' => $adjustment->note,
                    'setby' => (int)$adjustment->setby === (int)$user->id,
                    'timemodified' => \core_privacy\local\request\transform::datetime(
                        $adjustment->timemodified
                    ),
                ]);
            }
            $adjustmenthistory = $DB->get_records_sql(
                "SELECT kah.*, card.title AS cardtitle FROM {kanban_contrib_adjust_history} kah
                JOIN {kanban_cards} card ON card.id = kah.cardid WHERE card.kanbanid = :kanbanid
                AND (kah.userid = :userid OR kah.setby = :setbyid)",
                ['kanbanid' => $kanban->id, 'userid' => $user->id, 'setbyid' => $user->id]
            );
            foreach ($adjustmenthistory as $entry) {
                writer::with_context($context)->export_data(['Contribution adjustment history', (string)$entry->id], (object)[
                    'card' => $entry->cardtitle, 'percent' => (float)$entry->percent, 'note' => $entry->note,
                    'setby' => (int)$entry->setby === (int)$user->id,
                    'timecreated' => \core_privacy\local\request\transform::datetime($entry->timecreated),
                ]);
            }

            $comments = $DB->get_records_sql(
                "SELECT kcmnt.*, card.title AS cardtitle
                   FROM {kanban_card_comments} kcmnt
                   JOIN {kanban_cards} card ON card.id = kcmnt.cardid
                  WHERE card.kanbanid = :kanbanid AND kcmnt.userid = :userid",
                ['kanbanid' => $kanban->id, 'userid' => $user->id]
            );
            foreach ($comments as $comment) {
                $commentdata = (object)[
                    'card' => $comment->cardtitle,
                    'comment' => $comment->comment,
                    'timecreated' => \core_privacy\local\request\transform::datetime($comment->timecreated),
                ];
                writer::with_context($context)->export_data(['Comments', (string)$comment->id], $commentdata);
            }

            $history = $DB->get_records_sql(
                "SELECT kh.*, card.title AS cardtitle
                   FROM {kanban_card_history} kh
                   JOIN {kanban_cards} card ON card.id = kh.cardid
                  WHERE card.kanbanid = :kanbanid AND kh.userid = :userid",
                ['kanbanid' => $kanban->id, 'userid' => $user->id]
            );
            foreach ($history as $entry) {
                $historydata = (object)[
                    'card' => $entry->cardtitle,
                    'action' => $entry->action,
                    'details' => $entry->details,
                    'timecreated' => \core_privacy\local\request\transform::datetime($entry->timecreated),
                ];
                writer::with_context($context)->export_data(['History', (string)$entry->id], $historydata);
            }

            $fs = get_file_storage();
            foreach (['card_attachments', 'submission_files', 'final_submissions'] as $filearea) {
                foreach (
                    $fs->get_area_files(
                        $context->id,
                        'mod_kanban',
                        $filearea,
                        false,
                        'itemid, filepath, filename',
                        false
                    ) as $file
                ) {
                    if (!$file->is_directory() && (int)$file->get_userid() === (int)$user->id) {
                        writer::with_context($context)->export_file(
                            [$filearea, (string)$file->get_itemid()],
                            $file
                        );
                    }
                }
            }

            helper::export_context_files($context, $user);
        }
    }

    /**
     * Delete all plugin data in the specified activity context.
     *
     * @param \context $context Context to delete.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        if (!$context instanceof \context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('kanban', $context->instanceid);
        if (!$cm) {
            return;
        }

        self::delete_data_for_kanban((int)$cm->instance);
        get_file_storage()->delete_area_files($context->id, 'mod_kanban', 'card_attachments');
        get_file_storage()->delete_area_files($context->id, 'mod_kanban', 'submission_files');
        get_file_storage()->delete_area_files($context->id, 'mod_kanban', 'final_submissions');
        get_file_storage()->delete_area_files($context->id, 'mod_kanban', 'intro');
        helper::delete_data_for_all_users_in_context('mod_kanban', $context);
    }

    /**
     * Delete the specified user's data from approved activity contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        if (!$contextlist->count()) {
            return;
        }

        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }

            $cm = get_coursemodule_from_id('kanban', $context->instanceid);
            if (!$cm) {
                continue;
            }
            self::delete_user_data_from_kanban((int)$cm->instance, $context, $userid);
        }

        helper::delete_data_for_user($contextlist);
    }

    /**
     * Delete the approved users' data in one context.
     *
     * @param approved_userlist $userlist Approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('kanban', $context->instanceid);
        if (!$cm) {
            return;
        }

        foreach ($userlist->get_userids() as $userid) {
            self::delete_user_data_from_kanban((int)$cm->instance, $context, (int)$userid);
        }
    }

    /**
     * Remove the personal data stored for an entire Kanban board.
     *
     * @param int $kanbanid Kanban instance ID.
     */
    private static function delete_data_for_kanban(int $kanbanid) {
        global $DB;

        $DB->delete_records_select('kanban_card_comments', 'cardid IN
            (SELECT id FROM {kanban_cards} WHERE kanbanid = :kanbanid)', ['kanbanid' => $kanbanid]);
        $DB->delete_records_select('kanban_card_history', 'cardid IN
            (SELECT id FROM {kanban_cards} WHERE kanbanid = :historykanbanid)', ['historykanbanid' => $kanbanid]);
        $DB->delete_records_select('kanban_member_work_messages', 'subtaskid IN
            (SELECT id FROM {kanban_card_subtasks} WHERE cardid IN
                (SELECT id FROM {kanban_cards} WHERE kanbanid = :messagekanbanid))', ['messagekanbanid' => $kanbanid]);
        foreach (['kanban_card_subtasks', 'kanban_time_log', 'kanban_contrib_adjust', 'kanban_contrib_adjust_history'] as $table) {
            $DB->delete_records_select(
                $table,
                'cardid IN (SELECT id FROM {kanban_cards} WHERE kanbanid = :kanbanid)',
                ['kanbanid' => $kanbanid]
            );
        }
        $DB->delete_records_select('kanban_card_assignees', 'cardid IN
            (SELECT id FROM {kanban_cards} WHERE kanbanid = :assigneekanbanid)', ['assigneekanbanid' => $kanbanid]);
        $DB->set_field('kanban_cards', 'assigned_to', 0, ['kanbanid' => $kanbanid]);
        $DB->delete_records('kanban_members', ['kanbanid' => $kanbanid]);
        $DB->set_field('kanban', 'creatorid', 0, ['id' => $kanbanid]);
    }

    /**
     * Remove one user's personal data while preserving shared Kanban content.
     *
     * @param int $kanbanid Kanban instance ID.
     * @param \context_module $context Activity context.
     * @param int $userid User ID.
     */
    private static function delete_user_data_from_kanban(int $kanbanid, \context_module $context, int $userid) {
        global $DB;

        $DB->set_field('kanban', 'creatorid', 0, ['id' => $kanbanid, 'creatorid' => $userid]);
        $DB->delete_records('kanban_members', ['kanbanid' => $kanbanid, 'userid' => $userid]);
        $DB->set_field('kanban_cards', 'assigned_to', 0, ['kanbanid' => $kanbanid, 'assigned_to' => $userid]);
        // A removed leader uses -1; 0 stays reserved for legacy cards without this feature.
        $DB->set_field('kanban_cards', 'group_leaderid', -1, ['kanbanid' => $kanbanid, 'group_leaderid' => $userid]);
        $DB->delete_records_select('kanban_card_assignees', 'userid = :userid AND cardid IN
            (SELECT id FROM {kanban_cards} WHERE kanbanid = :kanbanid)', [
                'userid' => $userid,
                'kanbanid' => $kanbanid,
            ]);
        $DB->delete_records_select('kanban_card_comments', 'userid = :userid AND cardid IN
            (SELECT id FROM {kanban_cards} WHERE kanbanid = :kanbanid)', [
                'userid' => $userid,
                'kanbanid' => $kanbanid,
            ]);
        $DB->delete_records_select('kanban_card_history', 'userid = :userid AND cardid IN
            (SELECT id FROM {kanban_cards} WHERE kanbanid = :kanbanid)', [
                'userid' => $userid,
                'kanbanid' => $kanbanid,
            ]);

        $cardids = $DB->get_fieldset_select('kanban_cards', 'id', 'kanbanid = :kanbanid', ['kanbanid' => $kanbanid]);
        if ($cardids) {
            [$insql, $inparams] = $DB->get_in_or_equal($cardids, SQL_PARAMS_NAMED, 'privacycard');
            $DB->delete_records_select(
                'kanban_time_log',
                "userid = :userid AND cardid $insql",
                array_merge(['userid' => $userid], $inparams)
            );
            $removedworks = $DB->get_records_select(
                'kanban_card_subtasks',
                "(assigneeid = :assignee OR donebyid = :doneby OR submittedbyid = :submittedby) AND cardid $insql",
                array_merge(['assignee' => $userid, 'doneby' => $userid, 'submittedby' => $userid], $inparams),
                '',
                'id, assigneeid, donebyid, submittedbyid'
            );
            foreach ($removedworks as $work) {
                // Preserve work and files shared through the subtask. Only
                // remove files authored by this user and their chat entries.
                $workfiles = $DB->get_records('files', [
                    'contextid' => $context->id,
                    'component' => 'mod_kanban',
                    'filearea' => 'member_work_submission',
                    'itemid' => $work->id,
                    'userid' => $userid,
                ], '', 'id');
                $filestorage = get_file_storage();
                foreach ($workfiles as $workfilerecord) {
                    $storedfile = $filestorage->get_file_by_id($workfilerecord->id);
                    if ($storedfile) {
                        $storedfile->delete();
                    }
                }
                $DB->delete_records('kanban_member_work_messages', [
                    'subtaskid' => $work->id,
                    'userid' => $userid,
                ]);
                $workupdate = (object)['id' => $work->id];
                if ((int)$work->assigneeid === $userid) {
                    $workupdate->assigneeid = 0;
                }
                if ((int)$work->donebyid === $userid) {
                    $workupdate->donebyid = 0;
                    $workupdate->done = 0;
                    $workupdate->donetime = 0;
                    $workupdate->status = ((int)$work->assigneeid === $userid) ? 'unassigned' : 'inprogress';
                }
                if ((int)$work->submittedbyid === $userid) {
                    $workupdate->submissioncontent = null;
                    $workupdate->submissionurl = null;
                    $workupdate->submittedbyid = 0;
                    $workupdate->submittedtime = 0;
                    $workupdate->status = ((int)$work->assigneeid === $userid) ? 'unassigned' : 'inprogress';
                    $workupdate->done = 0;
                    $workupdate->donetime = 0;
                }
                if (count(get_object_vars($workupdate)) > 1) {
                    $DB->update_record('kanban_card_subtasks', $workupdate);
                }
            }
            $DB->delete_records_select('kanban_member_work_messages', "userid = :messageauthor AND subtaskid IN
                (SELECT id FROM {kanban_card_subtasks} WHERE cardid $insql)", array_merge(['messageauthor' => $userid], $inparams));
            $DB->set_field_select(
                'kanban_card_subtasks',
                'submittedbyid',
                0,
                "submittedbyid = :submittedby AND cardid $insql",
                array_merge(['submittedby' => $userid], $inparams)
            );
            $DB->set_field_select(
                'kanban_card_subtasks',
                'reviewedbyid',
                0,
                "reviewedbyid = :reviewedby AND cardid $insql",
                array_merge(['reviewedby' => $userid], $inparams)
            );
            $DB->delete_records_select(
                'kanban_contrib_adjust',
                "setby = :setby AND cardid $insql",
                array_merge(['setby' => $userid], $inparams)
            );
            $DB->delete_records_select(
                'kanban_contrib_adjust_history',
                "setby = :setby AND cardid $insql",
                array_merge(['setby' => $userid], $inparams)
            );
            $DB->delete_records_select(
                'kanban_card_assignees',
                "userid = :assigneeid AND cardid $insql",
                array_merge(['assigneeid' => $userid], $inparams)
            );
        }

        $files = $DB->get_records_select(
            'files',
            'contextid = :contextid AND component = :component
                AND (filearea = :filearea OR filearea = :submissionfilearea
                     OR filearea = :memberworkfilearea OR filearea = :finalsubmissionfilearea)
                AND userid = :userid AND filename <> :directoryfilename',
            [
                'contextid' => $context->id,
                'component' => 'mod_kanban',
                'filearea' => 'card_attachments',
                'submissionfilearea' => 'submission_files',
                'memberworkfilearea' => 'member_work_submission',
                'finalsubmissionfilearea' => 'final_submissions',
                'userid' => $userid,
                'directoryfilename' => '.',
            ],
            '',
            'id'
        );
        $fs = get_file_storage();
        foreach ($files as $filerecord) {
            $file = $fs->get_file_by_id($filerecord->id);
            if ($file) {
                $file->delete();
            }
        }
        $DB->set_field_select(
            'files',
            'userid',
            null,
            'contextid = :contextid AND component = :component
                AND (filearea = :filearea OR filearea = :submissionfilearea
                     OR filearea = :memberworkfilearea OR filearea = :finalsubmissionfilearea)
                AND userid = :userid AND filename = :directoryfilename',
            [
                'contextid' => $context->id,
                'component' => 'mod_kanban',
                'filearea' => 'card_attachments',
                'submissionfilearea' => 'submission_files',
                'memberworkfilearea' => 'member_work_submission',
                'finalsubmissionfilearea' => 'final_submissions',
                'userid' => $userid,
                'directoryfilename' => '.',
            ]
        );
    }
}
