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
 * Kanban external test implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * External test.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class kanban_external_test extends advanced_testcase {
    /**
     * SetUp.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Create kanban data.
     */
    protected function create_kanban_data(): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/lib/enrollib.php');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user(['firstname' => 'Teacher', 'lastname' => 'One']);
        $studenta = $generator->create_user(['firstname' => 'Student', 'lastname' => 'A']);
        $studentb = $generator->create_user(['firstname' => 'Student', 'lastname' => 'B']);

        $editingteacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        // Enrol (không chỉ role_assign) để require_login() không redirect sang trang enrol.
        $manual = enrol_get_plugin('manual');
        $instance = null;
        foreach (enrol_get_instances($course->id, true) as $enrolinstance) {
            if ($enrolinstance->enrol === 'manual') {
                $instance = $enrolinstance;
                break;
            }
        }
        if (!$instance) {
            $manual->add_instance($course);
            foreach (enrol_get_instances($course->id, true) as $enrolinstance) {
                if ($enrolinstance->enrol === 'manual') {
                    $instance = $enrolinstance;
                    break;
                }
            }
        }
        $manual->enrol_user($instance, $teacher->id, $editingteacherrole->id);
        $manual->enrol_user($instance, $studenta->id, $studentrole->id);
        $manual->enrol_user($instance, $studentb->id, $studentrole->id);

        $groupa = $generator->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $groupb = $generator->create_group(['courseid' => $course->id, 'name' => 'Group B']);
        groups_add_member($groupa->id, $studenta->id);
        groups_add_member($groupb->id, $studentb->id);

        $cmrecord = $generator->create_module('kanban', [
            'course' => $course->id,
            'name' => 'Kanban test',
            'groupmode' => SEPARATEGROUPS,
        ]);
        // Create_module() trả về bản ghi activity (có ->cmid), không phải course module.
        // Lấy course module thật để có ->id (cmid) và ->instance (kanbanid).
        $cm = get_coursemodule_from_instance('kanban', $cmrecord->id, $course->id, false, MUST_EXIST);

        $column1 = $DB->get_record('kanban_columns', ['kanbanid' => $cm->instance, 'sortorder' => 0], '*', MUST_EXIST);
        $column2 = $DB->get_record('kanban_columns', ['kanbanid' => $cm->instance, 'sortorder' => 1], '*', MUST_EXIST);

        return [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2];
    }

    /**
     * Updating only task content does not generate a duplicate assignment notice.
     */
    public function test_update_card_content_does_not_send_assignment_notification(): void {
        global $DB;
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        set_config('enablenotifications', 1, 'mod_kanban');
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'creatorid' => $teacher->id,
            'title' => 'Assigned card',
            'description' => 'Before',
            'assigned_to' => $studenta->id,
            'group_leaderid' => $studenta->id,
            'duedate' => time() + DAYSECS,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('kanban_card_assignees', (object)['cardid' => $cardid, 'userid' => $studenta->id]);
        $this->setUser($teacher);
        $sink = $this->redirectMessages();
        \mod_kanban\external\card_api::update_card(
            $cardid,
            $cm->id,
            'Assigned card',
            'After',
            time() + DAYSECS,
            '',
            [$studenta->id],
            $studenta->id,
            ''
        );
        $this->assertCount(0, $sink->get_messages());
    }

    /**
     * A newly assigned member receives one notification after the card is saved.
     */
    public function test_update_card_notifies_only_new_assignee(): void {
        global $DB;
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        set_config('enablenotifications', 1, 'mod_kanban');
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'creatorid' => $teacher->id,
            'title' => 'Group assignment',
            'description' => '',
            'assigned_to' => $studenta->id,
            'group_leaderid' => $studenta->id,
            'duedate' => time() + DAYSECS,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('kanban_card_assignees', (object)['cardid' => $cardid, 'userid' => $studenta->id]);
        groups_remove_member($groupb->id, $studentb->id);
        groups_add_member($groupa->id, $studentb->id);
        $this->setUser($teacher);
        $sink = $this->redirectMessages();
        \mod_kanban\external\card_api::update_card(
            $cardid,
            $cm->id,
            'Group assignment',
            '',
            time() + DAYSECS,
            '',
            [$studenta->id, $studentb->id],
            $studenta->id,
            ''
        );
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame((int)$studentb->id, (int)$messages[0]->useridto);
    }

    /**
     * Starting a common card notifies its enrolled teacher and avoids start duplicates.
     */
    public function test_starting_card_notifies_teacher_once(): void {
        global $DB, $SESSION;
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        set_config('enablenotifications', 1, 'mod_kanban');
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance, 'columnid' => $column1->id, 'groupid' => $groupa->id,
            'creatorid' => $teacher->id, 'title' => 'Start event task', 'description' => '',
            'assigned_to' => $studenta->id, 'group_leaderid' => $studenta->id,
            'duedate' => time() + DAYSECS, 'sortorder' => 0, 'workflow_state' => 'notstarted',
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$studenta->id]);
        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $sink = $this->redirectMessages();
        \mod_kanban\external\card_api::update_progress($cardid, $cm->id, 'inprogress', '');
        $messages = $sink->get_messages();
        $teacherstarts = array_filter($messages, function ($message) use ($teacher) {
            return (int)$message->useridto === (int)$teacher->id;
        });
        $this->assertCount(1, $teacherstarts);
        $this->assertStringNotContainsString('memberwork', reset($teacherstarts)->fullmessage);

        try {
            \mod_kanban\external\card_api::update_progress($cardid, $cm->id, 'inprogress', '');
            $this->fail('Repeated transition must be rejected');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $messages = $sink->get_messages();
        $teacherstarts = array_filter($messages, function ($message) use ($teacher) {
            return (int)$message->useridto === (int)$teacher->id;
        });
        $this->assertCount(1, $teacherstarts);
    }

    /**
     * Assignment, submission and review messages target students only and exclude review text.
     */
    public function test_member_work_lifecycle_notifies_only_assignee_and_leader(): void {
        global $DB, $SESSION;
        [$course, $teacher, $leader, $assignee, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        groups_remove_member($groupb->id, $assignee->id);
        groups_add_member($groupa->id, $assignee->id);
        $DB->insert_record('kanban_members', [
            'kanbanid' => $cm->instance, 'groupid' => $groupa->id, 'userid' => $leader->id, 'student_role' => 'leader',
        ]);
        set_config('enablenotifications', 1, 'mod_kanban');
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance, 'columnid' => $column1->id, 'groupid' => $groupa->id,
            'creatorid' => $teacher->id, 'title' => 'Member work card', 'description' => '',
            'assigned_to' => $leader->id, 'group_leaderid' => $leader->id,
            'duedate' => time() + DAYSECS, 'sortorder' => 0, 'workflow_state' => 'notstarted',
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$leader->id]);
        $sink = $this->redirectMessages();

        $this->setUser($leader);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $saved = \mod_kanban\external\card_api::save_subtask($cardid, $cm->id, 0, 'Assigned deliverable', $assignee->id, '', 0);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame((int)$assignee->id, (int)$messages[0]->useridto);

        $this->setUser($assignee);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        \mod_kanban\external\card_api::submit_member_work($saved['id'], $cm->id, 'Submission body', '');
        $messages = $sink->get_messages();
        $this->assertCount(2, $messages);
        $this->assertSame((int)$leader->id, (int)$messages[1]->useridto);
        $this->assertStringNotContainsString('Submission body', $messages[1]->fullmessage);
        $submittedwork = $DB->get_record('kanban_card_subtasks', ['id' => $saved['id']], '*', MUST_EXIST);
        $eventkey = 'mw-submit:' . $saved['id'] . ':' . $submittedwork->submittedtime;
        $this->assertTrue($DB->record_exists_select(
            'kanban_card_history',
            'cardid = :cardid AND action = :action AND ' . $DB->sql_compare_text('details') . ' = :details',
            [
                'cardid' => $cardid, 'action' => 'notification_sent', 'details' => $eventkey,
            ]
        ));
        $this->assertFalse(kanban_notify_member_work_status(
            $DB->get_record('kanban_cards', ['id' => $cardid], '*', MUST_EXIST),
            $cm,
            $submittedwork,
            'submitted'
        ));
        $this->assertCount(2, $sink->get_messages());

        $this->setUser($leader);
        $sink->get_messages();
        \mod_kanban\external\card_api::review_member_work($saved['id'], $cm->id, 'revision', 'Private review text');
        $messages = $sink->get_messages();
        $this->assertCount(3, $messages);
        $this->assertSame((int)$assignee->id, (int)$messages[2]->useridto);
        $this->assertStringNotContainsString('Private review text', $messages[2]->fullmessage);
        $this->assertSame(0, count(array_filter($messages, function ($message) {
            return $message->subject === get_string('message_groupwork_submitted_subject', 'mod_kanban');
        })));
    }

    /**
     * Common work review transitions notify teachers, leader, and current group members once.
     */
    public function test_common_work_review_revision_and_completion_notifications(): void {
        global $DB, $SESSION;
        [$course, $teacher, $leader, $member, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        groups_remove_member($groupb->id, $member->id);
        groups_add_member($groupa->id, $member->id);
        $DB->insert_record('kanban_members', [
            'kanbanid' => $cm->instance, 'groupid' => $groupa->id, 'userid' => $leader->id, 'student_role' => 'leader',
        ]);
        set_config('enablenotifications', 1, 'mod_kanban');
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance, 'columnid' => $column2->id, 'groupid' => $groupa->id,
            'creatorid' => $teacher->id, 'title' => 'Common work review card', 'description' => '',
            'assigned_to' => $leader->id, 'group_leaderid' => $leader->id,
            'duedate' => time() + DAYSECS, 'sortorder' => 0, 'workflow_state' => 'inprogress',
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$leader->id]);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $sink = $this->redirectMessages();

        $this->setUser($teacher);
        \mod_kanban\external\card_api::update_card(
            $cardid,
            $cm->id,
            'Edited but not submitted',
            'Draft edit',
            time() + DAYSECS,
            '',
            [$leader->id],
            $leader->id,
            ''
        );
        $this->assertCount(0, array_filter($sink->get_messages(), function ($message) {
            return $message->subject === get_string('message_groupwork_submitted_subject', 'mod_kanban');
        }));

        $this->setUser($leader);
        \mod_kanban\external\card_api::transition_card($cardid, $cm->id, 'review', 0, '', 'https://example.com/group-work');
        $teacherreviewmessages = array_values(array_filter($sink->get_messages(), function ($message) {
            return $message->subject === get_string('message_groupwork_submitted_subject', 'mod_kanban');
        }));
        $this->assertCount(1, $teacherreviewmessages);
        $this->assertSame((int)$teacher->id, (int)$teacherreviewmessages[0]->useridto);

        // Re-saving the already submitted state does not emit another submit event.
        try {
            \mod_kanban\external\card_api::update_progress($cardid, $cm->id, 'review', 'https://example.com/group-work');
            $this->fail('Repeated transition must be rejected');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $teacherreviewmessages = array_values(array_filter($sink->get_messages(), function ($message) {
            return $message->subject === get_string('message_groupwork_submitted_subject', 'mod_kanban');
        }));
        $this->assertCount(1, $teacherreviewmessages);

        $this->setUser($teacher);
        \mod_kanban\external\card_api::request_revision($cardid, $cm->id, 'Please update the shared report.');
        $reviewcomment = $DB->get_record('kanban_card_comments', ['cardid' => $cardid], 'id, comment', MUST_EXIST);
        $revisionmessages = array_values(array_filter($sink->get_messages(), function ($message) {
            return $message->subject === get_string('message_groupwork_revision_subject', 'mod_kanban');
        }));
        $this->assertCount(1, $revisionmessages);
        $this->assertSame((int)$leader->id, (int)$revisionmessages[0]->useridto);
        $this->assertStringContainsString('commentid=' . $reviewcomment->id, $revisionmessages[0]->contexturl);
        $this->assertStringNotContainsString($reviewcomment->comment, $revisionmessages[0]->fullmessage);

        $this->setUser($leader);
        \mod_kanban\external\card_api::transition_card($cardid, $cm->id, 'review', 0, '', 'https://example.com/group-work-v2');
        $teacherreviewmessages = array_values(array_filter($sink->get_messages(), function ($message) {
            return $message->subject === get_string('message_groupwork_submitted_subject', 'mod_kanban');
        }));
        $this->assertCount(2, $teacherreviewmessages);

        $this->setUser($teacher);
        \mod_kanban\external\card_api::transition_card($cardid, $cm->id, 'completed');
        $completionmessages = array_values(array_filter($sink->get_messages(), function ($message) {
            return $message->subject === get_string('message_groupwork_completed_subject', 'mod_kanban');
        }));
        $this->assertCount(2, $completionmessages);
        $this->assertEqualsCanonicalizing(
            [(int)$leader->id, (int)$member->id],
            array_map(function ($message) {
                return (int)$message->useridto;
            }, $completionmessages)
        );

        try {
            \mod_kanban\external\card_api::update_progress($cardid, $cm->id, 'completed', 'https://example.com/group-work-v2');
            $this->fail('Repeated transition must be rejected');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $completionmessages = array_values(array_filter($sink->get_messages(), function ($message) {
            return $message->subject === get_string('message_groupwork_completed_subject', 'mod_kanban');
        }));
        $this->assertCount(2, $completionmessages);
    }

    /**
     * Test user outside group cannot move card.
     */
    public function test_user_outside_group_cannot_move_card(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;

        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Group A card',
            'description' => 'Only group A',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $this->setUser($studentb);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupb->id;

        $this->expectException(moodle_exception::class);
        \mod_kanban\external\card_api::move_card($cardid, $column2->id, $cm->id);
    }

    /**
     * A student cannot render cards from other groups, even when asked to ignore group selection.
     */
    public function test_group_filter_hides_cards_from_other_groups(): void {
        global $DB;
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        $generator = $this->getDataGenerator();
        $grouping = $generator->create_grouping([
            'courseid' => $course->id,
            'name' => 'Kanban grouping',
        ]);
        $generator->create_grouping_group([
            'groupingid' => $grouping->id,
            'groupid' => $groupa->id,
        ]);
        $carda = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'My group card',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $cardb = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupb->id,
            'title' => 'Other group card',
            'description' => 'Private details',
            'assigned_to' => $studentb->id,
            'duedate' => 0,
            'sortorder' => 1,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $this->setUser($studenta);
        $context = context_module::instance($cm->id);
        $this->assertContains((int)$groupa->id, kanban_get_user_group_ids($course->id, $studenta->id));
        $this->assertTrue($DB->record_exists('kanban_cards', [
            'id' => $carda,
            'kanbanid' => $cm->instance,
            'groupid' => $groupa->id,
        ]));
        $batch = \mod_kanban\local\board_repository::load_board_batch(
            $cm->instance,
            $context,
            (int)$groupa->id,
            [$groupa->id]
        );
        $this->assertSame([(int)$carda], array_map('intval', array_keys($batch['cards'])));
        $this->assertArrayNotHasKey($cardb, $batch['cards']);
        $fallbackbatch = \mod_kanban\local\board_repository::load_board_batch(
            $cm->instance,
            $context,
            0,
            [$groupa->id]
        );
        $this->assertSame([(int)$carda], array_map('intval', array_keys($fallbackbatch['cards'])));
    }

    /**
     * Student adjustment history is filtered before applying the result limit.
     */
    public function test_adjustment_history_limit_is_applied_after_student_filter(): void {
        global $DB;
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'History card',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        foreach (range(1, 22) as $i) {
            $DB->insert_record('kanban_contrib_adjust_history', (object)[
                'cardid' => $cardid,
                'userid' => $studentb->id,
                'percent' => 50,
                'note' => 'Other member change',
                'setby' => $teacher->id,
                'timecreated' => 1000 + $i,
            ]);
        }
        foreach (range(1, 2) as $i) {
            $DB->insert_record('kanban_contrib_adjust_history', (object)[
                'cardid' => $cardid,
                'userid' => $studenta->id,
                'percent' => 50,
                'note' => 'My change',
                'setby' => $teacher->id,
                'timecreated' => 100 + $i,
            ]);
        }
        $history = kanban_get_adjustment_history($cardid, $studenta->id, false);
        $this->assertCount(2, $history);
        $this->assertSame([$studenta->id, $studenta->id], array_column($history, 'userid'));
    }

    /**
     * Only members with a changed share receive a message and can open their contribution tab.
     */
    public function test_contribution_adjustment_notifies_only_changed_group_members(): void {
        global $DB, $SESSION;
        [$course, $teacher, $leader, $memberb, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        $generator = $this->getDataGenerator();
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $memberc = $generator->create_user(['firstname' => 'Student', 'lastname' => 'C']);
        $generator->enrol_user($memberc->id, $course->id, $studentrole->id);
        groups_remove_member($groupb->id, $memberb->id);
        groups_add_member($groupa->id, $memberb->id);
        groups_add_member($groupa->id, $memberc->id);
        set_config('enablenotifications', 1, 'mod_kanban');

        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance, 'columnid' => $column1->id, 'groupid' => $groupa->id,
            'creatorid' => $teacher->id, 'title' => 'Contribution notice card', 'description' => '',
            'assigned_to' => $leader->id, 'group_leaderid' => $leader->id,
            'duedate' => time() + DAYSECS, 'sortorder' => 0,
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$leader->id]);
        foreach (
            [
            [$leader->id, 40], [$memberb->id, 40], [$memberc->id, 20],
            ] as [$userid, $percent]
        ) {
            $DB->insert_record('kanban_contrib_adjust', (object)[
                'cardid' => $cardid, 'userid' => $userid, 'percent' => $percent,
                'note' => 'Previous allocation', 'setby' => $teacher->id, 'timemodified' => time() - 10,
            ]);
        }

        $this->setUser($teacher);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $sink = $this->redirectMessages();
        $adjustments = [
            ['userid' => $leader->id, 'percent' => 50],
            ['userid' => $memberb->id, 'percent' => 30],
            ['userid' => $memberc->id, 'percent' => 20],
        ];
        \mod_kanban\external\card_api::set_contribution_adjust($cardid, $cm->id, $adjustments, 'Updated evidence review');

        $messages = $sink->get_messages();
        $this->assertCount(2, $messages);
        $this->assertEqualsCanonicalizing(
            [(int)$leader->id, (int)$memberb->id],
            array_map(function ($message) {
                return (int)$message->useridto;
            }, $messages)
        );
        foreach ($messages as $message) {
            $this->assertSame(get_string('message_contribution_adjusted_subject', 'mod_kanban'), $message->subject);
            $this->assertStringContainsString('cardid=' . $cardid, $message->contexturl);
            $this->assertStringContainsString('tab=contribution', $message->contexturl);
            $this->assertStringNotContainsString('Updated evidence review', $message->fullmessage);
        }

        // Re-saving the same percentages appends audit history but sends no duplicate messages.
        \mod_kanban\external\card_api::set_contribution_adjust($cardid, $cm->id, $adjustments, 'Updated evidence review');
        $this->assertCount(2, $sink->get_messages());
        $this->assertSame(2, $DB->count_records('kanban_card_history', [
            'cardid' => $cardid, 'action' => 'notification_sent',
        ]));

        // A group member who is not the card's assigned representative can still see only their own share.
        $this->setUser($memberb);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $contribution = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertCount(1, $contribution['members']);
        $this->assertSame((int)$memberb->id, (int)$contribution['members'][0]['userid']);
        $this->assertSame(30.0, (float)$contribution['members'][0]['percent']);
        $this->assertSame('Updated evidence review', $contribution['members'][0]['adjustmentnote']);
        $this->assertSame(fullname($teacher), $contribution['members'][0]['adjustedby']);
    }

    /**
     * Formula-prefixed values are made inert in CSV exports.
     */
    public function test_csv_cells_neutralise_spreadsheet_formulas(): void {
        $this->assertSame("'=SUM(A1:A2)", kanban_csv_safe_cell('=SUM(A1:A2)'));
        $this->assertSame("' +cmd", kanban_csv_safe_cell(' +cmd'));
        $this->assertSame('Student name', kanban_csv_safe_cell('Student name'));
    }

    /**
     * The contribution CSV includes headers, data rows, a UTF-8 BOM and formula protection.
     */
    public function test_contribution_csv_export_builds_expected_document(): void {
        $csv = kanban_build_contribution_csv([[
            'group' => '=HYPERLINK("https://bad.example")',
            'name' => '+Student Name',
            'percent' => 60.0,
            'hasadjusted' => true,
            'cards' => 2,
            'subtasks' => '1/2',
            'submitted' => 2,
            'needsrevision' => 1,
            'manualcards' => 1,
            'lastactive' => '13/12/2026',
        ]]);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $headers = fgetcsv($stream, null, ',', '"', '\\');
        $row = fgetcsv($stream, null, ',', '"', '\\');
        fclose($stream);

        $this->assertSame('Nhóm', $headers[0]);
        $this->assertSame('Thành viên', $headers[1]);
        $this->assertCount(9, $headers);
        $this->assertSame('\'=HYPERLINK("https://bad.example")', $row[0]);
        $this->assertSame("'+Student Name", $row[1]);
        $this->assertSame('60', (string)$row[2]);
        $this->assertSame('1/2', $row[4]);
    }

    /**
     * Dashboard group IDs from the URL cannot select another student's group.
     */
    public function test_dashboard_group_filter_is_limited_to_accessible_group(): void {
        $this->assertSame(12, kanban_resolve_dashboard_group(34, [12], false));
        $this->assertSame(12, kanban_resolve_dashboard_group(0, [12], false));
        $this->assertSame(-1, kanban_resolve_dashboard_group(0, [], false));
        $this->assertSame(0, kanban_resolve_dashboard_group(0, [12], true));
        $this->assertSame([12, 34], kanban_flatten_user_group_ids([0 => [12], 7 => [34]]));
    }

    /**
     * Test valid group member can move card successfully.
     */
    public function test_valid_group_member_can_move_card_successfully(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;

        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Move me',
            'description' => 'Allowed',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $result = \mod_kanban\external\card_api::move_card($cardid, $column2->id, $cm->id);
        $this->assertTrue($result['status']);

        $updated = $DB->get_record('kanban_cards', ['id' => $cardid], '*', MUST_EXIST);
        $this->assertSame((int) $column2->id, (int) $updated->columnid);
    }

    /**
     * Test student cannot create teacher assignment card.
     */
    public function test_student_cannot_create_teacher_assignment_card(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $SESSION;

        groups_add_member($groupb->id, $studenta->id);
        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;

        $this->expectException(required_capability_exception::class);
        \mod_kanban\external\card_api::create_card(
            $cm->instance,
            $column1->id,
            $cm->id,
            'Blocked card',
            'Student belongs to two course groups',
            0,
            ''
        );
    }

    /**
     * Test wip limit is enforced on create card.
     */
    public function test_wip_limit_is_enforced_on_create_card(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($teacher);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $SESSION->activegroup[$course->id]['aag'][0] = $groupa->id;
        $DB->set_field('kanban_columns', 'wip_limit', 1, ['id' => $column1->id]);

        $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Already there',
            'description' => 'Limit reached',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $this->assertTrue(kanban_check_wip_limit($column1, $cm->instance, $groupb->id));

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorwiplimit', 'mod_kanban', (object)[
            'column' => $column1->title,
            'limit' => 1,
        ]));
        \mod_kanban\external\card_api::create_card($cm->instance, $column1->id, $cm->id, 'Second card', 'Should fail', 0, '');
    }

    /**
     * Test wip limit is enforced when moving card.
     */
    public function test_wip_limit_is_enforced_when_moving_card(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $DB->set_field('kanban_columns', 'wip_limit', 1, ['id' => $column2->id]);
        $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column2->id,
            'groupid' => $groupa->id,
            'title' => 'Already at limit',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Move me',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorwiplimit', 'mod_kanban', (object)[
            'column' => $column2->title,
            'limit' => 1,
        ]));
        \mod_kanban\external\card_api::move_card($cardid, $column2->id, $cm->id);
    }

    /**
     * Reordering an unfinished card already in Done must not approve it.
     */
    public function test_student_reorder_in_done_preserves_workflow(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;

        $doneid = kanban_get_workflow_column_ids($cm->instance)['done'];
        $cardids = [];
        foreach (['First', 'Second', 'Third'] as $index => $title) {
            $cardids[] = $DB->insert_record('kanban_cards', (object)[
                'kanbanid' => $cm->instance,
                'columnid' => $doneid,
                'groupid' => $groupa->id,
                'title' => $title,
                'description' => '',
                'assigned_to' => $studenta->id,
                'duedate' => 0,
                'sortorder' => $index,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        $filter = ['id' => $cardids[2]];
        foreach (['inprogress', 'notstarted', 'revision', 'completed'] as $state) {
            $DB->set_field('kanban_cards', 'workflow_state', $state, $filter);
            $before = $DB->get_record('kanban_cards', $filter);
            $position = (int)$before->sortorder === 0 ? 1 : 0;
            $result = \mod_kanban\external\card_api::move_card($cardids[2], $doneid, $cm->id, $position);
            $this->assertSame($state, $result['workflowstate']);
            $version = $DB->get_field('kanban_cards', 'timemodified', $filter);
            $this->assertGreaterThan($before->timemodified, $version);
            $before->timemodified = $version;
            $before->sortorder = (string)$position;
            $this->assertEquals($before, $DB->get_record('kanban_cards', $filter));
        }
    }

    /**
     * A learner cannot move an unfinished card into Done from a different column.
     */
    public function test_student_cannot_move_into_done(): void {
        global $DB, $SESSION;
        [$course, $teacher, $student, , $group, , $cm, $column] = $this->create_kanban_data();
        $this->setUser($student);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $group->id;
        $doneid = kanban_get_workflow_column_ids($cm->instance)['done'];
        $cardid = $DB->insert_record('kanban_cards', [
            'kanbanid' => $cm->instance,
            'columnid' => $column->id,
            'groupid' => $group->id,
            'title' => 'Awaiting approval',
            'description' => '',
            'assigned_to' => $student->id,
            'creatorid' => $teacher->id,
            'workflow_state' => 'inprogress',
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('invaliddonemove', 'mod_kanban'));
        \mod_kanban\external\card_api::move_card($cardid, $doneid, $cm->id, 0);
    }

    /**
     * Ensure translated labels render punctuation without literal escape characters.
     */
    public function test_english_label_punctuation(): void {
        $strings = get_string_manager();
        foreach (['finalsubmission_button_group', 'teamappointedsubject'] as $key) {
            $label = $strings->get_string($key, 'mod_kanban', 'Alpha', 'en');
            $this->assertStringContainsString(' · Alpha', $label);
        }
        $message = $strings->get_string('term_course_already_assigned', 'mod_kanban', 'Alpha', 'en');
        $this->assertStringContainsString('"Alpha"', $message);
    }

    /**
     * Test moving card within column updates contiguous order.
     */
    public function test_moving_card_within_column_updates_contiguous_order(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;

        $cardids = [];
        foreach (['First', 'Second', 'Third'] as $index => $title) {
            $cardids[] = $DB->insert_record('kanban_cards', (object)[
                'kanbanid' => $cm->instance,
                'columnid' => $column1->id,
                'groupid' => $groupa->id,
                'title' => $title,
                'description' => '',
                'assigned_to' => $studenta->id,
                'duedate' => 0,
                'sortorder' => $index,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        \mod_kanban\external\card_api::move_card($cardids[2], $column1->id, $cm->id, 0);

        $cards = $DB->get_records('kanban_cards', [
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
        ], 'sortorder ASC');
        $this->assertSame([$cardids[2], $cardids[0], $cardids[1]], array_keys($cards));
        $this->assertSame([0, 1, 2], array_map(
            static function ($card) {
                return (int)$card->sortorder;
            },
            array_values($cards)
        ));
    }

    /**
     * Test moving card between columns inserts at position and compacts source.
     */
    public function test_moving_card_between_columns_inserts_at_position_and_compacts_source(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;

        $sourceids = [];
        foreach (['Source first', 'Moving card', 'Source last'] as $index => $title) {
            $sourceids[] = $DB->insert_record('kanban_cards', (object)[
                'kanbanid' => $cm->instance,
                'columnid' => $column1->id,
                'groupid' => $groupa->id,
                'title' => $title,
                'description' => '',
                'assigned_to' => $studenta->id,
                'duedate' => 0,
                'sortorder' => $index,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }
        $destinationids = [];
        foreach (['Destination first', 'Destination last'] as $index => $title) {
            $destinationids[] = $DB->insert_record('kanban_cards', (object)[
                'kanbanid' => $cm->instance,
                'columnid' => $column2->id,
                'groupid' => $groupa->id,
                'title' => $title,
                'description' => '',
                'assigned_to' => $studenta->id,
                'duedate' => 0,
                'sortorder' => $index,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        \mod_kanban\external\card_api::move_card($sourceids[1], $column2->id, $cm->id, 1);

        $sourcecards = $DB->get_records('kanban_cards', [
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
        ], 'sortorder ASC');
        $destinationcards = $DB->get_records('kanban_cards', [
            'kanbanid' => $cm->instance,
            'columnid' => $column2->id,
            'groupid' => $groupa->id,
        ], 'sortorder ASC');
        $this->assertSame([$sourceids[0], $sourceids[2]], array_keys($sourcecards));
        $this->assertSame([$destinationids[0], $sourceids[1], $destinationids[1]], array_keys($destinationcards));
        $this->assertSame([0, 1], array_map(
            static function ($card) {
                return (int)$card->sortorder;
            },
            array_values($sourcecards)
        ));
        $this->assertSame([0, 1, 2], array_map(
            static function ($card) {
                return (int)$card->sortorder;
            },
            array_values($destinationcards)
        ));
    }

    /**
     * Test card files are listed and deleted for authorized group member.
     */
    public function test_card_files_are_listed_and_deleted_for_authorized_group_member(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Card with attachment',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $context = \context_module::instance($cm->id);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_kanban',
            'filearea' => 'submission_files',
            'itemid' => $cardid,
            'userid' => $studenta->id,
            'filepath' => '/',
            'filename' => 'attachment.txt',
        ], 'Attachment content');

        $result = \mod_kanban\external\card_api::get_card_files($cardid, $cm->id);
        $this->assertCount(1, $result['files']);
        $this->assertSame('attachment.txt', $result['files'][0]['filename']);
        $this->assertSame($file->get_pathnamehash(), $result['files'][0]['hash']);
        $this->assertTrue($result['files'][0]['candelete']);

        $fs = get_file_storage();
        $foreign = $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_assign',
            'filearea' => 'submission_files',
            'itemid' => $cardid,
            'userid' => $studenta->id,
            'filepath' => '/',
            'filename' => 'attachment.txt',
        ], 'Foreign content');
        $directory = $fs->get_file($context->id, 'mod_kanban', 'submission_files', $cardid, '/', '.');
        foreach ([$foreign, $directory] as $invalid) {
            $hash = $invalid->get_pathnamehash();
            try {
                \mod_kanban\external\card_api::delete_card_file($cardid, $cm->id, $hash);
                $this->fail('Only Kanban files may be deleted.');
            } catch (\moodle_exception $e) {
                $this->assertSame('filenotfound', $e->errorcode);
            }
            $this->assertNotFalse($fs->get_file_by_hash($hash));
        }

        $delete = \mod_kanban\external\card_api::delete_card_file(
            $cardid,
            $cm->id,
            $file->get_pathnamehash()
        );
        $this->assertTrue($delete['status']);
        $this->assertFalse(get_file_storage()->file_exists(
            $context->id,
            'mod_kanban',
            'submission_files',
            $cardid,
            '/',
            'attachment.txt'
        ));
    }

    /**
     * Test uploaded attachments are saved and resolved for download.
     */
    public function test_uploaded_attachments_are_saved_and_resolved_for_download(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION, $COURSE, $CFG;

        $this->setUser($teacher);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $SESSION->activegroup[$course->id]['aag'][0] = $groupa->id;
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Uploaded attachment',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $filepath = tempnam($CFG->tempdir, 'kanban-upload-');
        $content = 'Attachment uploaded for Kanban card.';
        file_put_contents($filepath, $content);

        try {
            $saved = kanban_save_card_attachments($cardid, $cm, [
                'attachments' => [
                    'name' => ['uploaded.txt', 'second.txt', 'rejected.txt'],
                    'tmp_name' => [$filepath, $filepath, $filepath],
                    'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_PARTIAL],
                ],
            ]);

            $this->assertSame(2, $saved);
            $context = \context_module::instance($cm->id);
            $file = get_file_storage()->get_file(
                $context->id,
                'mod_kanban',
                'card_attachments',
                $cardid,
                '/',
                'uploaded.txt'
            );
            $this->assertNotFalse($file);
            $this->assertSame($content, $file->get_content());

            $downloadfile = kanban_get_accessible_card_attachment(
                $course,
                $cm,
                $context,
                'card_attachments',
                [$cardid, 'uploaded.txt']
            );
            $this->assertNotFalse($downloadfile);
            $this->assertSame($content, $downloadfile->get_content());

            $secondfile = get_file_storage()->get_file(
                $context->id,
                'mod_kanban',
                'card_attachments',
                $cardid,
                '/',
                'second.txt'
            );
            $this->assertNotFalse($secondfile);
            $this->assertSame($content, $secondfile->get_content());
        } finally {
            if (file_exists($filepath)) {
                unlink($filepath);
            }
        }
    }

    /**
     * Test pluginfile denies attachment download to another group.
     */
    public function test_pluginfile_denies_attachment_download_to_another_group(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Private attachment',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $context = \context_module::instance($cm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_kanban',
            'filearea' => 'card_attachments',
            'itemid' => $cardid,
            'userid' => $studenta->id,
            'filepath' => '/',
            'filename' => 'private-download.txt',
        ], 'Private content');

        $this->setUser($studentb);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupb->id;
        $downloadfile = kanban_get_accessible_card_attachment(
            $course,
            $cm,
            $context,
            'card_attachments',
            [$cardid, 'private-download.txt']
        );
        $this->assertFalse($downloadfile);
    }

    /**
     * Test card files are not listed to a different group.
     */
    public function test_card_files_are_not_listed_to_a_different_group(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Private attachment',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $context = \context_module::instance($cm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_kanban',
            'filearea' => 'card_attachments',
            'itemid' => $cardid,
            'userid' => $studenta->id,
            'filepath' => '/',
            'filename' => 'private.txt',
        ], 'Private content');

        $this->setUser($studentb);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupb->id;
        $this->expectException(moodle_exception::class);
        \mod_kanban\external\card_api::get_card_files($cardid, $cm->id);
    }

    /**
     * Test column can be created updated reordered and deleted.
     */
    public function test_column_can_be_created_updated_reordered_and_deleted(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB;

        $this->setUser($teacher);
        $created = \mod_kanban\external\column_api::create_column(
            $cm->instance,
            $cm->id,
            'Review',
            'Ready for review',
            '#123456',
            4
        );
        $this->assertTrue($created['status']);
        $newcolumnid = $created['columnid'];
        $newcolumn = $DB->get_record('kanban_columns', ['id' => $newcolumnid], '*', MUST_EXIST);
        $this->assertSame('Review', $newcolumn->title);
        $this->assertSame(3, (int)$newcolumn->sortorder);

        $updated = \mod_kanban\external\column_api::update_column(
            $newcolumnid,
            $cm->id,
            'In Review',
            'Peer review',
            '#abcdef',
            6
        );
        $this->assertTrue($updated['status']);
        $newcolumn = $DB->get_record('kanban_columns', ['id' => $newcolumnid], '*', MUST_EXIST);
        $this->assertSame('In Review', $newcolumn->title);
        $this->assertSame('Peer review', $newcolumn->description);
        $this->assertSame('#abcdef', $newcolumn->color);
        $this->assertSame(6, (int)$newcolumn->wip_limit);

        $initialcolumnids = array_map('intval', array_keys($DB->get_records(
            'kanban_columns',
            ['kanbanid' => $cm->instance],
            'sortorder ASC'
        )));
        $initialcolumnids = array_values(array_filter($initialcolumnids, static function ($columnid) use ($newcolumnid) {
            return $columnid !== (int)$newcolumnid;
        }));
        $orderedids = array_merge([$newcolumnid], array_reverse($initialcolumnids));
        $reordered = \mod_kanban\external\column_api::reorder_columns($cm->instance, $cm->id, $orderedids);
        $this->assertTrue($reordered['status']);
        foreach ($orderedids as $position => $columnid) {
            $this->assertSame($position, (int)$DB->get_field('kanban_columns', 'sortorder', ['id' => $columnid]));
        }

        $deleted = \mod_kanban\external\column_api::delete_column($newcolumnid, $cm->id);
        $this->assertTrue($deleted['status']);
        $this->assertFalse($DB->record_exists('kanban_columns', ['id' => $newcolumnid]));
        $remaining = $DB->get_records('kanban_columns', ['kanbanid' => $cm->instance], 'sortorder ASC');
        $this->assertSame(array_reverse($initialcolumnids), array_map('intval', array_keys($remaining)));
        $this->assertSame(range(0, count($initialcolumnids) - 1), array_map(
            static function ($column) {
                return (int)$column->sortorder;
            },
            array_values($remaining)
        ));
    }

    /**
     * Test nonempty column cannot be deleted.
     */
    public function test_nonempty_column_cannot_be_deleted(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB;

        $this->setUser($teacher);
        $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Card in nonempty column',
            'description' => '',
            'assigned_to' => 0,
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('workflowcolumn', 'mod_kanban'));
        \mod_kanban\external\column_api::delete_column($column1->id, $cm->id);
    }

    /**
     * Test deadline is saved and overdue detected.
     */
    public function test_deadline_is_saved_and_overdue_detected(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1, $column2] = $this->create_kanban_data();
        global $DB, $SESSION;

        $this->setUser($teacher);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $SESSION->activegroup[$course->id]['aag'][0] = $groupa->id;

        $future = time() + 86400;
        $result = \mod_kanban\external\card_api::create_card(
            $cm->instance,
            $column1->id,
            $cm->id,
            'Deadline card',
            'Future due date',
            $future,
            '',
            [$studenta->id]
        );
        $this->assertTrue($result['status']);

        $savedcard = $DB->get_record('kanban_cards', ['id' => $result['cardid']], '*', MUST_EXIST);
        $this->assertSame($future, (int) $savedcard->duedate);

        $pastcardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'title' => 'Past due card',
            'description' => 'Overdue',
            'assigned_to' => $studenta->id,
            'duedate' => time() - 3600,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $pastcard = $DB->get_record('kanban_cards', ['id' => $pastcardid], '*', MUST_EXIST);
        $this->assertTrue((int) $pastcard->duedate < time());
    }

    /**
     * Test assignee can submit for review but cannot teacher approve.
     */
    public function test_assignee_can_submit_for_review_but_cannot_teacher_approve(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        global $DB, $SESSION;

        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'creatorid' => $teacher->id,
            'title' => 'Teacher assignment',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => time() + DAYSECS,
            'sortorder' => 0,
            'submission_url' => '',
            'workflow_state' => 'notstarted',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$studenta->id]);
        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;

        \mod_kanban\external\card_api::update_progress($cardid, $cm->id, 'inprogress', '');
        $result = \mod_kanban\external\card_api::update_progress(
            $cardid,
            $cm->id,
            'review',
            'https://example.test/submission'
        );
        $this->assertTrue($result['status']);
        $card = $DB->get_record('kanban_cards', ['id' => $cardid], '*', MUST_EXIST);
        $this->assertSame('review', $card->workflow_state);
        $this->assertSame('https://example.test/submission', $card->submission_url);

        $this->expectException(required_capability_exception::class);
        \mod_kanban\external\card_api::update_progress($cardid, $cm->id, 'completed', $card->submission_url);
    }

    /**
     * Card CRUD, comments and history work across teacher and student roles.
     */
    public function test_card_crud_comments_and_activity_history(): void {
        global $DB, $SESSION;
        [$course, $teacher, $student, $otherstudent, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();

        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $SESSION->activegroup[$course->id]['aag'][0] = $groupa->id;
        $this->setUser($teacher);
        $created = \mod_kanban\external\card_api::create_card(
            $cm->instance,
            $column1->id,
            $cm->id,
            'Coverage card',
            'Before update',
            time() + DAYSECS,
            '',
            [$student->id],
            $student->id
        );
        $this->assertTrue($created['status']);
        $cardid = (int)$created['cardid'];

        $updated = \mod_kanban\external\card_api::update_card(
            $cardid,
            $cm->id,
            'Coverage card updated',
            'After update',
            time() + 2 * DAYSECS,
            '',
            [$student->id],
            $student->id,
            'https://example.test/task'
        );
        $this->assertTrue($updated['status']);
        $card = $DB->get_record('kanban_cards', ['id' => $cardid], '*', MUST_EXIST);
        $this->assertSame('Coverage card updated', $card->title);
        $this->assertSame('After update', $card->description);
        $this->assertSame('https://example.test/task', $card->task_url);

        \mod_kanban\external\card_api::add_teacher_comment($cardid, $cm->id, 'Teacher note');
        $this->setUser($student);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        \mod_kanban\external\card_api::add_comment($cardid, $cm->id, 'Student note');

        $this->setUser($teacher);
        $activity = \mod_kanban\external\card_api::get_card_activity($cardid, $cm->id);
        $this->assertCount(2, $activity['comments']);
        $this->assertSame(['Teacher note', 'Student note'], array_column($activity['comments'], 'comment'));
        $this->assertNotEmpty($activity['history']);

        $deleted = \mod_kanban\external\card_api::delete_card($cardid, $cm->id);
        $this->assertTrue($deleted['status']);
        $this->assertSame('archived', $DB->get_field('kanban_cards', 'workflow_state', ['id' => $cardid]));
        $this->assertEquals(2, $DB->count_records('kanban_card_comments', ['cardid' => $cardid]));
        $this->assertTrue($DB->record_exists('kanban_card_assignees', ['cardid' => $cardid]));
    }

    /**
     * Private conversations survive attempts to delete submitted work.
     */
    public function test_member_work_conversation_preserves_evidence(): void {
        global $DB, $SESSION;
        [$course, $teacher, $leader, $assignee, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        groups_remove_member($groupb->id, $assignee->id);
        groups_add_member($groupa->id, $assignee->id);
        $DB->insert_record('kanban_members', [
            'kanbanid' => $cm->instance, 'groupid' => $groupa->id, 'userid' => $leader->id, 'student_role' => 'leader',
        ]);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'creatorid' => $teacher->id,
            'title' => 'Member work coverage card',
            'description' => '',
            'assigned_to' => $leader->id,
            'group_leaderid' => $leader->id,
            'duedate' => time() + DAYSECS,
            'sortorder' => 0,
            'workflow_state' => 'notstarted',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$leader->id]);

        $this->setUser($leader);
        $saved = \mod_kanban\external\card_api::save_subtask(
            $cardid,
            $cm->id,
            0,
            'Prepare a member deliverable',
            $assignee->id
        );
        $subtaskid = (int)$saved['id'];

        $this->setUser($assignee);
        $message = \mod_kanban\external\card_api::send_member_work_message(
            $subtaskid,
            $cm->id,
            'Private work discussion'
        );
        $this->assertTrue($message['status']);
        $this->assertSame('Private work discussion', $DB->get_field(
            'kanban_member_work_messages',
            'message',
            ['id' => $message['id']]
        ));
        $assigneeview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertSame('Private work discussion', $assigneeview['subtasks'][0]['messages'][0]['message']);

        $context = \context_module::instance($cm->id);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_kanban',
            'filearea' => 'member_work_submission',
            'itemid' => $subtaskid,
            'userid' => $assignee->id,
            'filepath' => '/',
            'filename' => 'member-evidence.txt',
        ], 'Evidence content');
        $deletedfile = \mod_kanban\external\card_api::delete_member_work_file(
            $subtaskid,
            $cm->id,
            $file->get_pathnamehash()
        );
        $this->assertTrue($deletedfile['status']);
        $this->assertFalse(get_file_storage()->file_exists(
            $context->id,
            'mod_kanban',
            'member_work_submission',
            $subtaskid,
            '/',
            'member-evidence.txt'
        ));

        $this->setUser($assignee);
        $submission = \mod_kanban\external\card_api::submit_member_work(
            $subtaskid,
            $cm->id,
            'Completed detailed deliverable',
            'https://example.test/member-result'
        );
        $this->assertTrue($submission['status']);
        $this->setUser($leader);
        $review = \mod_kanban\external\card_api::review_member_work($subtaskid, $cm->id, 'accepted');
        $this->assertTrue($review['status']);
        $accepted = $DB->get_record('kanban_card_subtasks', ['id' => $subtaskid], '*', MUST_EXIST);
        $this->assertSame('accepted', $accepted->status);
        $this->assertSame(1, (int)$accepted->done);

        $this->setUser($teacher);
        $teacherview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertCount(1, $teacherview['subtasks']);
        $this->assertSame([], $teacherview['subtasks'][0]['messages']);
        $this->assertSame('', $teacherview['subtasks'][0]['reviewcomment']);

        $this->setUser($leader);
        $revision = \mod_kanban\external\card_api::review_member_work(
            $subtaskid,
            $cm->id,
            'revision',
            'Please refine the evidence.'
        );
        $this->assertTrue($revision['status']);
        $this->setUser($assignee);
        $memberview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertSame('Please refine the evidence.', $memberview['subtasks'][0]['reviewcomment']);
        $this->setUser($leader);
        try {
            \mod_kanban\external\card_api::delete_subtask($subtaskid, $cm->id);
            $this->fail('Submitted work must be preserved');
        } catch (\moodle_exception $e) {
            $this->assertSame('workprotected', $e->errorcode);
        }
        $this->assertTrue($DB->record_exists('kanban_card_subtasks', ['id' => $subtaskid]));
        $this->assertTrue($DB->record_exists('kanban_member_work_messages', ['subtaskid' => $subtaskid]));
    }

    public function test_pinned_cards_sort_first_and_respect_drag_positions(): void {
        global $DB;

        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        $this->setUser($teacher);
        $cardids = [];
        foreach (['First', 'Second', 'Third'] as $position => $title) {
            $cardids[] = $DB->insert_record('kanban_cards', (object)[
                'kanbanid' => $cm->instance,
                'columnid' => $column1->id,
                'groupid' => $groupa->id,
                'creatorid' => $teacher->id,
                'title' => $title,
                'description' => '',
                'assigned_to' => 0,
                'group_leaderid' => 0,
                'duedate' => 0,
                'sortorder' => $position,
                'workflow_state' => 'notstarted',
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        $context = \context_module::instance($cm->id);
        $getorderedids = function () use ($cm, $context, $groupa) {
            $batch = \mod_kanban\local\board_repository::load_board_batch(
                (int)$cm->instance,
                $context,
                (int)$groupa->id
            );
            return array_map('intval', array_keys($batch['cards']));
        };
        $this->assertSame($cardids, $getorderedids());

        $pinned = \mod_kanban\external\card_api::toggle_card_pin($cardids[1], $cm->id);
        $this->assertTrue($pinned['status']);
        $this->assertTrue($pinned['pinned']);
        $this->assertSame([$cardids[1], $cardids[0], $cardids[2]], $getorderedids());

        $unpinned = \mod_kanban\external\card_api::toggle_card_pin($cardids[1], $cm->id);
        $this->assertFalse($unpinned['pinned']);
        $this->assertSame($cardids, $getorderedids());

        \mod_kanban\external\card_api::toggle_card_pin($cardids[1], $cm->id);
        \mod_kanban\external\card_api::move_card($cardids[2], $column1->id, $cm->id, 0);
        $this->assertSame([$cardids[1], $cardids[2], $cardids[0]], $getorderedids());

        \mod_kanban\external\card_api::move_card($cardids[1], $column1->id, $cm->id, 2);
        $this->assertSame([$cardids[1], $cardids[2], $cardids[0]], $getorderedids());
    }

    public function test_member_work_group_visibility_preserves_evidence(): void {
        global $DB, $SESSION;
        [$course, $teacher, $leader, $assignee, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        $DB->set_field('kanban', 'sharedwork', 1, ['id' => $cm->instance]);
        groups_remove_member($groupb->id, $assignee->id);
        groups_add_member($groupa->id, $assignee->id);
        $DB->insert_record('kanban_members', [
            'kanbanid' => $cm->instance, 'groupid' => $groupa->id, 'userid' => $leader->id, 'student_role' => 'leader',
        ]);
        $generator = $this->getDataGenerator();
        $observer = $generator->create_user(['firstname' => 'Student', 'lastname' => 'Observer']);
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $generator->enrol_user($observer->id, $course->id, $studentrole->id);
        groups_add_member($groupa->id, $observer->id);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'creatorid' => $teacher->id,
            'title' => 'Member work coverage card',
            'description' => '',
            'assigned_to' => $leader->id,
            'group_leaderid' => $leader->id,
            'duedate' => time() + DAYSECS,
            'sortorder' => 0,
            'workflow_state' => 'notstarted',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$leader->id, $assignee->id]);

        $this->setUser($leader);
        $saved = \mod_kanban\external\card_api::save_subtask(
            $cardid,
            $cm->id,
            0,
            'Prepare a member deliverable',
            $assignee->id
        );
        $subtaskid = (int)$saved['id'];

        $this->setUser($leader);
        $membercreated = \mod_kanban\external\card_api::save_subtask(
            $cardid,
            $cm->id,
            0,
            'Member-created deliverable',
            $leader->id
        );
        $this->assertGreaterThan(0, (int)$membercreated['id']);
        $this->setUser($assignee);
        $message = \mod_kanban\external\card_api::send_member_work_message(
            $subtaskid,
            $cm->id,
            'Shared work discussion'
        );
        $this->assertTrue($message['status']);
        $this->assertSame('Shared work discussion', $DB->get_field(
            'kanban_member_work_messages',
            'message',
            ['id' => $message['id']]
        ));
        $assigneeview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertCount(2, $assigneeview['subtasks']);
        $this->assertFalse($assigneeview['canmanagework']);
        $this->assertSame('Shared work discussion', $assigneeview['subtasks'][0]['messages'][0]['message']);

        $context = \context_module::instance($cm->id);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_kanban',
            'filearea' => 'member_work_submission',
            'itemid' => $subtaskid,
            'userid' => $assignee->id,
            'filepath' => '/',
            'filename' => 'member-evidence.txt',
        ], 'Evidence content');
        $this->setUser($observer);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $observerview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertCount(2, $observerview['subtasks']);
        $this->assertSame('Shared work discussion', $observerview['subtasks'][0]['messages'][0]['message']);
        $this->assertTrue($observerview['subtasks'][0]['cancomment']);
        $groupfile = kanban_get_accessible_card_attachment(
            $course,
            $cm,
            $context,
            'member_work_submission',
            [$subtaskid, 'member-evidence.txt']
        );
        $this->assertNotFalse($groupfile);
        $groupmessage = \mod_kanban\external\card_api::send_member_work_message(
            $subtaskid,
            $cm->id,
            'A group member can comment'
        );
        $this->assertTrue($groupmessage['status']);

        $this->setUser($assignee);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $deletedfile = \mod_kanban\external\card_api::delete_member_work_file(
            $subtaskid,
            $cm->id,
            $file->get_pathnamehash()
        );
        $this->assertTrue($deletedfile['status']);
        $this->assertFalse(get_file_storage()->file_exists(
            $context->id,
            'mod_kanban',
            'member_work_submission',
            $subtaskid,
            '/',
            'member-evidence.txt'
        ));

        $this->setUser($assignee);
        $submission = \mod_kanban\external\card_api::submit_member_work(
            $subtaskid,
            $cm->id,
            'Completed detailed deliverable',
            'https://example.test/member-result'
        );
        $this->assertTrue($submission['status']);
        $this->setUser($observer);
        $observerview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertSame('Completed detailed deliverable', $observerview['subtasks'][0]['submissioncontent']);
        $this->assertSame('https://example.test/member-result', $observerview['subtasks'][0]['submissionurl']);
        $this->setUser($leader);
        $review = \mod_kanban\external\card_api::review_member_work($subtaskid, $cm->id, 'accepted');
        $this->assertTrue($review['status']);
        $accepted = $DB->get_record('kanban_card_subtasks', ['id' => $subtaskid], '*', MUST_EXIST);
        $this->assertSame('accepted', $accepted->status);
        $this->assertSame(1, (int)$accepted->done);

        $this->setUser($teacher);
        $teacherview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertCount(2, $teacherview['subtasks']);
        $this->assertTrue($teacherview['canmanagework']);
        $this->assertSame('Completed detailed deliverable', $teacherview['subtasks'][0]['submissioncontent']);
        $this->assertCount(3, $teacherview['subtasks'][0]['messages']);
        $this->assertSame('', $teacherview['subtasks'][0]['reviewcomment']);

        $this->setUser($leader);
        $revision = \mod_kanban\external\card_api::review_member_work(
            $subtaskid,
            $cm->id,
            'revision',
            'Please refine the evidence.'
        );
        $this->assertTrue($revision['status']);
        $this->setUser($assignee);
        $memberview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertSame('Please refine the evidence.', $memberview['subtasks'][0]['reviewcomment']);
        $this->setUser($teacher);
        $teacherview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertSame('Please refine the evidence.', $teacherview['subtasks'][0]['reviewcomment']);
        $this->setUser($leader);
        try {
            \mod_kanban\external\card_api::delete_subtask($subtaskid, $cm->id);
            $this->fail('Submitted work must be preserved');
        } catch (\moodle_exception $e) {
            $this->assertSame('workprotected', $e->errorcode);
        }
        $this->assertTrue($DB->record_exists('kanban_card_subtasks', ['id' => $subtaskid]));
        $this->assertTrue($DB->record_exists('kanban_member_work_messages', ['subtaskid' => $subtaskid]));
    }

    public function test_child_task_creation_permissions_and_visibility(): void {
        global $DB, $SESSION;
        [$course, $teacher, $leader, $assignee, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        $DB->set_field('kanban', 'sharedwork', 1, ['id' => $cm->instance]);
        groups_remove_member($groupb->id, $assignee->id);
        groups_add_member($groupa->id, $assignee->id);
        $DB->insert_record('kanban_members', [
            'kanbanid' => $cm->instance, 'groupid' => $groupa->id, 'userid' => $leader->id, 'student_role' => 'leader',
        ]);
        $generator = $this->getDataGenerator();
        $observer = $generator->create_user(['firstname' => 'Student', 'lastname' => 'Observer']);
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $generator->enrol_user($observer->id, $course->id, $studentrole->id);
        groups_add_member($groupa->id, $observer->id);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'creatorid' => $teacher->id,
            'title' => 'Parent card',
            'description' => '',
            'assigned_to' => $assignee->id,
            'group_leaderid' => $leader->id,
            'duedate' => time() + DAYSECS,
            'sortorder' => 0,
            'workflow_state' => 'notstarted',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$assignee->id]);

        $this->setUser($leader);
        $leadercreated = \mod_kanban\external\card_api::save_subtask(
            $cardid,
            $cm->id,
            0,
            'Leader-created child',
            $assignee->id
        );
        $this->assertGreaterThan(0, (int)$leadercreated['id']);

        foreach ([$assignee, $observer] as $user) {
            $this->setUser($user);
            $view = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
            $this->assertFalse($view['canmanagework']);
            $this->assertCount(1, $view['subtasks']);
            try {
                \mod_kanban\external\card_api::save_subtask($cardid, $cm->id, 0, 'Unauthorized', $assignee->id);
                $this->fail('A member cannot assign child tasks');
            } catch (\required_capability_exception $e) {
                $this->assertSame(1, $DB->count_records('kanban_card_subtasks', ['cardid' => $cardid]));
            }
        }
        $this->setUser($leader);
        $invalidassignment = false;
        try {
            \mod_kanban\external\card_api::save_subtask(
                $cardid,
                $cm->id,
                0,
                'Unassigned child',
                $observer->id
            );
        } catch (invalid_parameter_exception $exception) {
            $invalidassignment = true;
        }
        $this->assertTrue($invalidassignment);

        $this->setUser($teacher);
        $teachercreated = \mod_kanban\external\card_api::save_subtask(
            $cardid,
            $cm->id,
            0,
            'Teacher-created child',
            $assignee->id
        );
        $this->assertGreaterThan(0, (int)$teachercreated['id']);
        $teacherview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertTrue($teacherview['canmanagework']);
        $this->assertCount(2, $teacherview['subtasks']);

        $this->setUser($observer);
        $observerview = \mod_kanban\external\card_api::get_card_contribution($cardid, $cm->id);
        $this->assertFalse($observerview['canmanagework']);
        $this->assertCount(2, $observerview['subtasks']);
        $this->assertSame([(int)$assignee->id], array_column($observerview['assignees'], 'userid'));

        $outsider = $generator->create_user(['firstname' => 'Outside', 'lastname' => 'Student']);
        $generator->enrol_user($outsider->id, $course->id, $studentrole->id);
        $this->setUser($outsider);
        $this->expectException(moodle_exception::class);
        \mod_kanban\external\card_api::save_subtask(
            $cardid,
            $cm->id,
            0,
            'Unauthorized child',
            $assignee->id
        );
    }

    public function test_review_requires_all_children_accepted(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        global $DB, $SESSION;

        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'creatorid' => $teacher->id,
            'title' => 'Teacher assignment',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => time() + DAYSECS,
            'sortorder' => 0,
            'submission_url' => '',
            'workflow_state' => 'inprogress', 'group_leaderid' => $studenta->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$studenta->id]);
        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $DB->insert_record('kanban_card_subtasks', ['cardid' => $cardid, 'title' => 'First', 'status' => 'accepted']);
        $second = $DB->insert_record('kanban_card_subtasks', ['cardid' => $cardid, 'title' => 'Second', 'status' => 'submitted']);
        $this->setUser($teacher);
        $columns = kanban_get_workflow_column_ids($cm->instance);
        foreach (['update_progress', 'transition_card'] as $method) {
            try {
                \mod_kanban\external\card_api::$method($cardid, $cm->id, 'completed');
                $this->fail('Completion must require approval of all child work');
            } catch (\moodle_exception $error) {
                $this->assertSame('reviewblocked', $error->errorcode);
            }
        }
        foreach (['inprogress' => 'reviewblocked', 'review' => 'reviewmoveblocked'] as $state => $expected) {
            $DB->set_field('kanban_cards', 'workflow_state', $state, ['id' => $cardid]);
            try {
                \mod_kanban\external\card_api::move_card($cardid, $columns['done'], $cm->id);
                $this->fail('Dragging must not bypass review');
            } catch (\moodle_exception $error) {
                $this->assertSame($expected, $error->errorcode);
            }
            $this->assertEquals($column1->id, $DB->get_field('kanban_cards', 'columnid', ['id' => $cardid]));
        }
        $DB->set_field('kanban_cards', 'workflow_state', 'inprogress', ['id' => $cardid]);
        $this->setUser($studenta);
        foreach (['update_progress', 'transition_card'] as $method) {
            try {
                \mod_kanban\external\card_api::$method($cardid, $cm->id, 'review');
                $this->fail('Partial approval must block review');
            } catch (\moodle_exception $e) {
                $this->assertSame('reviewblocked', $e->errorcode);
            }
        }
        $this->assertSame('inprogress', $DB->get_field('kanban_cards', 'workflow_state', ['id' => $cardid]));
        $DB->set_field('kanban_card_subtasks', 'status', 'accepted', ['id' => $second]);
        \mod_kanban\external\card_api::update_progress($cardid, $cm->id, 'review', 'https://example.test/done');
        $this->assertSame('review', $DB->get_field('kanban_cards', 'workflow_state', ['id' => $cardid]));
    }

    public function test_create_card_uses_posted_group_over_stale_session(): void {
        global $DB, $SESSION;
        [$course, $teacher, $a, , $ga, $gb, $cm, $column] = $this->create_kanban_data();
        $this->setUser($teacher);
        $ids = [$a->id];
        for ($i = 0; $i < 3; $i++) {
            $user = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
            groups_add_member($ga->id, $user->id);
            $ids[] = $user->id;
        }
        $SESSION->activegroup[$course->id]['aag'][0] = $gb->id;
        $previous = $_POST;
        try {
            $_POST['group'] = $ga->id;
            $result = \mod_kanban\external\card_api::create_card(
                $cm->instance,
                $column->id,
                $cm->id,
                'Four members',
                '',
                time() + DAYSECS,
                '',
                $ids
            );
            $this->assertEquals($ga->id, $DB->get_field('kanban_cards', 'groupid', ['id' => $result['cardid']]));
            $this->assertEqualsCanonicalizing($ids, kanban_get_card_assignee_ids($result['cardid']));
        } finally {
            $_POST = $previous;
        }
    }

    public function test_assignment_uses_appointed_leader_and_isolates_groups(): void {
        global $DB, $SESSION;
        [$course, $teacher, $a, $b, $ga, $gb, $cm, $column] = $this->create_kanban_data();
        $member = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($member->id, $course->id, 'student');
        groups_add_member($ga->id, $member->id);
        $this->setUser($teacher);
        $team = \mod_kanban\local\board_team::class;
        $api = \mod_kanban\external\card_api::class;
        $team::save($cm, $ga->id, $a->id, [$member->id]);
        $team::save($cm, $gb->id, $b->id, []);
        $SESSION->activegroup[$course->id]['aag'][0] = 0;
        $due = time() + DAYSECS;
        $result = $api::create_card(
            $cm->instance,
            $column->id,
            $cm->id,
            'Team A',
            '',
            $due,
            '',
            [$member->id],
            $b->id
        );
        $cardid = $result['cardid'];
        $card = $DB->get_record('kanban_cards', ['id' => $cardid]);
        $this->assertEquals($ga->id, $card->groupid);
        $this->assertEquals($a->id, $card->group_leaderid);
        $this->assertEquals([$member->id], kanban_get_card_assignee_ids($cardid));
        try {
            $api::create_card($cm->instance, $column->id, $cm->id, 'Mixed', '', $due, '', [$a->id, $b->id]);
            $this->fail('Mixed group assignments must be rejected');
        } catch (\moodle_exception $e) {
            $this->assertSame('assignmentgrouprequired', $e->errorcode);
        }
        try {
            $api::update_card($cardid, $cm->id, 'Other', '', $due, '', [$b->id]);
            $this->fail('Editing must not move assignments to a different group');
        } catch (\moodle_exception $e) {
            $this->assertSame('assignmentgrouprequired', $e->errorcode);
        }
        $context = \context_module::instance($cm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_kanban', 'filearea' => 'submission_files',
            'itemid' => $cardid, 'filepath' => '/', 'filename' => 'private.txt',
        ], 'Group A');
        $this->setUser($a);
        $this->assertTrue(kanban_can_submit_group_work($card, $cm, $context));
        $this->setUser($b);
        $this->assertFalse(kanban_get_accessible_card_attachment(
            $course,
            $cm,
            $context,
            'submission_files',
            [$cardid, 'private.txt']
        ));
        $batch = \mod_kanban\local\board_repository::load_board_batch($cm->instance, $context, $ga->id, [$gb->id]);
        $this->assertSame([], $batch['cards']);
        $this->setUser($teacher);
        $team::save($cm, $ga->id, $member->id, [$a->id]);
        $this->assertEquals($member->id, $DB->get_field('kanban_cards', 'group_leaderid', ['id' => $cardid]));
    }

    public function test_teacher_team_overview_details_and_rename_are_scoped(): void {
        global $DB;
        [$course, $teacher, $a, $b, $ga, $gb, $cm, $todo] = $this->create_kanban_data();
        $this->setUser($teacher);
        $board = $DB->get_record('kanban', ['id' => $cm->instance]);
        $details = \mod_kanban\local\team_details::class;
        $groups = \mod_kanban\local\board_groups::class;
        \mod_kanban\local\board_team::save($cm, $ga->id, $a->id, [], 1);
        foreach ([[$ga, $a, 'completed'], [$ga, $a, 'inprogress'], [$gb, $b, 'review']] as [$group, $user, $state]) {
            $id = $DB->insert_record('kanban_cards', [
                'kanbanid' => $cm->instance, 'columnid' => $todo->id, 'groupid' => $group->id,
                'creatorid' => $teacher->id, 'title' => $state, 'assigned_to' => $user->id,
                'workflow_state' => $state, 'duedate' => time() - 60, 'timecreated' => time(), 'timemodified' => time(),
            ]);
            kanban_set_card_assignees($id, [$user->id]);
            kanban_log_card_change($id, 'created', $state);
            get_file_storage()->create_file_from_string([
                'contextid' => context_module::instance($cm->id)->id, 'component' => 'mod_kanban',
                'filearea' => 'submission_files', 'itemid' => $id, 'filepath' => '/', 'filename' => $state . '.txt',
            ], 'Attachment');
        }
        $groups::rename($cm, $ga->id, 'Studio A');
        $this->assertSame('Studio A', groups_get_group_name($ga->id));
        $summary = $details::overview($cm, $board);
        $this->assertTrue($summary[$ga->id]['full']);
        $this->assertSame(1, $summary[$ga->id]['late']);
        $this->assertEquals(50, $summary[$ga->id]['percent']);
        $this->assertSame(1, $summary[$gb->id]['total']);
        $data = $details::load($cm, $ga->id);
        $this->assertCount(1, $data['members']);
        $this->assertTrue($data['members'][0]['leader']);
        $this->assertSame(2, $data['members'][0]['assigned']);
        $this->assertSame(1, $data['members'][0]['finished']);
        $this->assertCount(2, $data['tasks']);
        $this->assertCount(1, $data['tasks'][0]['files']);
        $this->assertNotContains('review', array_column($data['history'], 'card'));
        $other = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_group(['courseid' => $other->id]);
        try {
            $details::load($cm, $foreign->id);
            $this->fail('No group outside the board may be opened');
        } catch (\moodle_exception $e) {
            $this->assertSame('teamdenied', $e->errorcode);
        }
        $this->setUser($a);
        $this->expectException(\required_capability_exception::class);
        $details::load($cm, $ga->id);
    }

    /**
     * Managed transfers preserve evidence and stop stale edits to the source roster.
     */
    public function test_managed_transfer_preserves_evidence_and_revokes_access(): void {
        global $DB;
        [$course, $teacher, $a, $b] = $this->create_kanban_data();
        $generator = $this->getDataGenerator();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $board = $generator->create_module('kanban', ['course' => $course->id, 'groupmode' => NOGROUPS]);
        $this->setUser($teacher);
        set_config('enablenotifications', 0, 'mod_kanban');
        $groups = \mod_kanban\local\board_groups::class;
        $team = \mod_kanban\local\board_team::class;
        $profile = \mod_kanban\local\team_profile::class;
        $from = $groups::create(get_coursemodule_from_id('kanban', $board->cmid), 'Studio One');
        $cm = get_coursemodule_from_id('kanban', $board->cmid);
        $to = $groups::create($cm, 'Studio Two');
        $team::save($cm, $from, $a->id, [$student->id], 2, ['minimum' => 1, 'sealed' => true]);
        $team::save($cm, $to, $b->id, [], 2);
        $this->setUser($a);
        $this->assertTrue($team::locked($board, \context_module::instance($cm->id), $from, true));
        $this->setUser($teacher);
        $team::save($cm, $from, $a->id, [$student->id], 2, ['sealed' => false, 'version' => 1]);
        $card = $generator->get_plugin_generator('mod_kanban')->create_card([
            'kanbanid' => $board->id, 'columnid' => kanban_get_workflow_column_ids($board->id)['inprogress'],
            'groupid' => $from, 'creatorid' => $teacher->id, 'workflow_state' => 'inprogress',
        ]);
        kanban_set_card_assignees($card->id, [$student->id]);
        $workid = $DB->insert_record('kanban_card_subtasks', [
            'cardid' => $card->id, 'title' => 'Evidence', 'status' => 'submitted', 'assigneeid' => $student->id,
            'submittedbyid' => $student->id, 'submittedtime' => time(),
        ]);
        $context = \context_module::instance($cm->id);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_kanban', 'filearea' => 'member_work_submission',
            'itemid' => $workid, 'filepath' => '/', 'filename' => 'report.txt', 'userid' => $student->id,
        ], 'Draft');
        $profile::transfer($cm, $from, $to, $student->id, 'Project changed', 2);
        $this->assertSame([(int)$a->id], kanban_get_card_assignee_ids($card->id));
        $this->assertEquals($student->id, $DB->get_field('kanban_card_subtasks', 'submittedbyid', ['id' => $workid]));
        $this->assertSame('Draft', get_file_storage()->get_file_by_hash($file->get_pathnamehash())->get_content());
        $this->setUser($student);
        $this->assertFalse(kanban_user_has_group_access($cm, $from));
        $this->assertTrue(kanban_user_has_group_access($cm, $to));
        $this->assertFalse(kanban_get_accessible_card_attachment(
            $course,
            $cm,
            $context,
            'member_work_submission',
            [$workid, 'report.txt']
        ));
        $this->setUser($teacher);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('g1stale', 'mod_kanban'));
        $team::save($cm, $from, $a->id, [], 2, ['version' => 2]);
    }

    public function test_separate_groups_migration_membership_and_isolation(): void {
        global $DB;
        [$course, $teacher, $a, $b, $oldgroup, , $oldcm] = $this->create_kanban_data();
        $generator = $this->getDataGenerator();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $board = $generator->create_module('kanban', ['course' => $course->id, 'groupmode' => NOGROUPS]);
        $cm = get_coursemodule_from_id('kanban', $board->cmid);
        $context = \context_module::instance($cm->id);
        $team = \mod_kanban\local\board_team::class;
        $groups = \mod_kanban\local\board_groups::class;
        $this->setUser($teacher);
        $team::save($cm, 0, $a->id, [], 2);
        $todo = kanban_get_workflow_column_ids($board->id)['todo'];
        $cardid = $DB->insert_record('kanban_cards', [
            'kanbanid' => $board->id, 'columnid' => $todo, 'groupid' => 0,
            'creatorid' => $teacher->id, 'title' => 'Existing card', 'group_leaderid' => $a->id,
            'workflow_state' => 'notstarted', 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_kanban', 'filearea' => 'final_submissions',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'demo.zip',
        ], 'Existing submission');
        $single = \mod_kanban\local\team_details::overview($cm, $board);
        $this->assertEquals(1, $single[0]['count']);
        $initial = \mod_kanban\local\team_details::load($cm, 0);
        $this->assertSame('demo.zip', $initial['finalfiles'][0]['filename']);
        $ga = $groups::create($cm, 'Kanban A');
        $cm = get_coursemodule_from_id('kanban', $board->cmid);
        $this->assertEquals(SEPARATEGROUPS, groups_get_activity_groupmode($cm));
        $this->assertTrue($groups::managed($cm, $ga));
        $this->assertSame($ga, $team::resolve_group($cm, 0));
        $this->assertTrue(groups_is_member($ga, $a->id));
        $this->assertEquals($ga, $DB->get_field('kanban_cards', 'groupid', ['id' => $cardid]));
        $this->assertEquals(2, $DB->get_field('kanban_team_limits', 'teamlimit', ['groupid' => $ga]));
        $file = $fs->get_file($context->id, 'mod_kanban', 'final_submissions', $ga, '/', 'demo.zip');
        $this->assertSame('Existing submission', $file->get_content());
        $migrated = \mod_kanban\local\team_details::load($cm, $ga);
        $this->assertSame('demo.zip', $migrated['finalfiles'][0]['filename']);
        $this->assertSame('Existing card', $migrated['tasks'][0]['title']);
        $gb = $groups::create($cm, 'Kanban B');
        $this->assertSame(0, $team::resolve_group($cm, 0));
        $this->assertSame($gb, $team::resolve_group($cm, $gb));
        $this->assertCount(2, groups_get_all_groups($course->id, 0, $cm->groupingid));
        $team::save($cm, $gb, $b->id, [], 1);
        $empty = \mod_kanban\local\team_details::load($cm, $gb);
        $this->assertSame([], $empty['tasks']);
        $this->assertSame([], $empty['finalfiles']);
        $this->setUser($b);
        kanban_require_single_group_membership($cm);
        $this->assertTrue($team::is_leader($cm, $gb));
        $this->assertFalse(kanban_user_has_group_access($cm, $ga));
        $this->assertFalse(kanban_get_accessible_card_attachment(
            $course,
            $cm,
            $context,
            'final_submissions',
            [$ga, 'demo.zip']
        ));
        try {
            $team::save($cm, $gb, $b->id, [$student->id]);
            $this->fail('The leader counts towards the team limit');
        } catch (\moodle_exception $e) {
            $this->assertSame('teamfull', $e->errorcode);
        }
        $this->assertFalse(groups_is_member($gb, $student->id));
        $this->setUser($a);
        kanban_require_single_group_membership($oldcm);
        $this->assertEquals([$oldgroup->id], array_keys($groups::visible($oldcm, $a->id)));
        $this->assertArrayNotHasKey($b->id, $team::roster($cm, $ga));
        $team::save($cm, $ga, $a->id, [$student->id]);
        $this->assertTrue(groups_is_member($ga, $student->id));
        $this->assertCount(2, $team::assignment_roster($cm, $ga));
        $team::save($cm, $ga, $a->id, []);
        $this->assertFalse(groups_is_member($ga, $student->id));
        groups_add_member($ga, $student->id);
        $this->assertArrayHasKey($student->id, $team::assignment_roster($cm, $ga));
        groups_remove_member($ga, $student->id);
        $this->assertArrayNotHasKey($student->id, $team::assignment_roster($cm, $ga));
        $this->assertTrue(groups_is_member($gb, $b->id));
        $this->expectException(\required_capability_exception::class);
        $groups::create($cm, 'Unauthorized');
    }

    public function test_single_team_assignment_without_moodle_groups(): void {
        global $DB;
        [$course, $teacher, $leader, $member] = $this->create_kanban_data();
        $generator = $this->getDataGenerator();
        $outside = $generator->create_user();
        $generator->enrol_user($outside->id, $course->id, 'student');
        $board = $generator->create_module('kanban', ['course' => $course->id, 'groupmode' => NOGROUPS]);
        $cm = get_coursemodule_from_id('kanban', $board->cmid);
        $team = \mod_kanban\local\board_team::class;
        $this->setUser($teacher);
        $team::save($cm, 0, $leader->id, [$member->id]);
        $this->setUser($leader);
        $this->assertCount(2, $team::assignment_roster($cm, 0));
        $GLOBALS['PAGE'] = new \moodle_page();
        $created = \mod_kanban\external\card_api::create_card(
            $board->id,
            kanban_get_workflow_column_ids($board->id)['todo'],
            $cm->id,
            'Single team',
            '',
            time() + DAYSECS,
            '',
            [$member->id]
        );
        $card = $DB->get_record('kanban_cards', ['id' => $created['cardid']], '*', MUST_EXIST);
        $this->assertEquals($leader->id, $card->group_leaderid);
        $this->setUser($member);
        $this->assertTrue(kanban_user_has_group_access($cm, 0));
        $this->setUser($outside);
        $this->assertFalse(kanban_user_has_group_access($cm, 0));
        $this->expectException(\moodle_exception::class);
        kanban_validate_and_get_card($card->id, $cm, $board, 'mod/kanban:view');
    }

    public function test_leader_assigns_only_team_members_before_deadline(): void {
        global $DB, $SESSION;
        [$course, $teacher, $a, $b, $group, , $cm, $todo, $doing] = $this->create_kanban_data();
        $team = \mod_kanban\local\board_team::class;
        $member = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($member->id, $course->id, 'student');
        groups_add_member($group->id, $member->id);
        $this->setUser($teacher);
        $team::save($cm, $group->id, $a->id, []);
        $team::set_deadline($cm, time() + 7200);
        $GLOBALS['PAGE'] = new \moodle_page();
        $create = static function ($column, $recipient, $due) use ($cm) {
            return \mod_kanban\external\card_api::create_card(
                $cm->instance,
                $column->id,
                $cm->id,
                'Team task',
                '',
                $due,
                '',
                [$recipient->id]
            );
        };
        $this->setUser($a);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $group->id;
        $due = time() + 3600;
        $invalid = [
            [$todo, $b, $due, 'teamdenied'],
            [$todo, $member, $due, 'teamdenied'],
            [$doing, $a, $due, 'teamdenied'],
            [$todo, $a, time() + DAYSECS, 'afterboarddeadline'],
        ];
        foreach ($invalid as [$column, $recipient, $deadline, $expected]) {
            try {
                $create($column, $recipient, $deadline);
                $this->fail('Unexpected assignment');
            } catch (\moodle_exception $e) {
                $this->assertSame($expected, $e->errorcode);
            }
        }
        $team::save($cm, $group->id, $a->id, [$member->id]);
        $created = $create($todo, $member, $due);
        $card = $DB->get_record('kanban_cards', ['id' => $created['cardid']], '*', MUST_EXIST);
        $this->assertEquals($a->id, $card->creatorid);
        $this->assertEquals($a->id, $card->group_leaderid);
        $this->assertEquals($group->id, $card->groupid);
        $this->assertEquals([$member->id], kanban_get_card_assignee_ids($card->id));
        $this->setUser($member);
        $this->expectException(\required_capability_exception::class);
        $create($todo, $member, $due);
    }

    /**
     * Creation authority is fixed even when the group's leader changes.
     */
    public function test_task_types_preserve_scope_and_legacy_approval(): void {
        global $DB, $SESSION;
        [$course, $teacher, $leader, , $group, , $cm, $todo] = $this->create_kanban_data();
        $team = \mod_kanban\local\board_team::class;
        $types = \mod_kanban\local\task_type::class;
        $this->setUser($teacher);
        $team::save($cm, $group->id, $leader->id, []);
        $SESSION->activegroup[$course->id]['aag'][0] = $group->id;
        $create = static function () use ($cm, $todo, $leader) {
            $GLOBALS['PAGE'] = new \moodle_page();
            return \mod_kanban\external\card_api::create_card(
                $cm->instance,
                $todo->id,
                $cm->id,
                'Task',
                '',
                time() + DAYSECS,
                '',
                [$leader->id]
            )['cardid'];
        };
        $required = $create();
        $this->setUser($leader);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $group->id;
        $internal = $create();
        $this->setUser($teacher);
        // Simulate a legacy board that lost its appointment outside the roster form.
        $DB->set_field('kanban_members', 'student_role', 'member', [
            'kanbanid' => $cm->instance, 'groupid' => $group->id, 'userid' => $leader->id,
        ]);
        $legacy = $DB->insert_record('kanban_cards', [
            'kanbanid' => $cm->instance, 'columnid' => $todo->id, 'groupid' => $group->id,
            'creatorid' => $teacher->id, 'title' => 'Old task', 'workflow_state' => 'completed',
            'reviewedby' => $teacher->id, 'reviewedtime' => time(),
        ]);
        kanban_log_card_change($legacy, 'created', 'Old task');
        $before = $DB->get_record('kanban_cards', ['id' => $legacy]);
        $this->assertSame([], $types::for_cards([]));
        $this->assertSame([
            $required => 'required', $internal => 'internal', $legacy => 'legacy',
        ], $types::for_cards([$required, $internal, $legacy]));
        $this->assertEquals($before, $DB->get_record('kanban_cards', ['id' => $legacy]));
        foreach ([$required => $teacher, $internal => $leader] as $id => $creator) {
            $card = $DB->get_record('kanban_cards', ['id' => $id]);
            $this->assertEquals($creator->id, $card->creatorid);
            $this->assertEquals($group->id, $card->groupid);
            $this->assertEquals([$leader->id], kanban_get_card_assignee_ids($id));
        }
        kanban_log_card_change($required, 'created_internal', 'Conflicting history');
        $this->assertSame([$required => 'legacy'], $types::for_cards([$required]));
    }

    /**
     * One request must create independent copies even when the active group differs.
     */
    public function test_group_assignment_retries_and_independent_copies(): void {
        global $DB;
        [$course, $teacher, $a, $b, $ga, $gb, $cm, $todo] = $this->create_kanban_data();
        $this->setUser($teacher);
        set_config('enablenotifications', 0, 'mod_kanban');
        $team = \mod_kanban\local\board_team::class;
        $assignment = \mod_kanban\local\task_assignment::class;
        $team::save($cm, $ga->id, $a->id, []);
        $team::save($cm, $gb->id, $b->id, []);
        $groups = $assignment::groups($cm);
        $versions = array_column($groups, 'version', 'id');
        $request = [
            'cmid' => $cm->id, 'kanbanid' => $cm->instance, 'columnid' => $todo->id,
            'title' => 'Group project', 'description' => '', 'duedate' => time() + DAYSECS,
            'assignees' => [], 'taskurl' => 'https://example.test/project',
        ];
        $path = make_request_directory() . '/instructions.txt';
        file_put_contents($path, 'Original instructions');
        $files = ['attachments' => ['name' => ['instructions.txt'], 'tmp_name' => [$path], 'error' => [UPLOAD_ERR_OK]]];
        $token = bin2hex(random_bytes(12));
        $GLOBALS['PAGE'] = new \moodle_page();
        $first = $assignment::create($cm, $request, 'bulk', $versions, $token, $files);
        $retry = $assignment::create($cm, $request, 'bulk', $versions, $token, $files);
        $this->assertCount(2, $first['cardids']);
        $this->assertEqualsCanonicalizing($first['cardids'], $retry['cardids']);
        $this->assertEquals(2, $DB->count_records('kanban_cards', ['kanbanid' => $cm->instance]));
        $cards = $DB->get_records_menu('kanban_cards', ['kanbanid' => $cm->instance], '', 'groupid,id');
        $one = $cards[$ga->id];
        $two = $cards[$gb->id];
        $this->assertEquals([$a->id], kanban_get_card_assignee_ids($one));
        $this->assertEquals([$b->id], kanban_get_card_assignee_ids($two));
        $context = context_module::instance($cm->id);
        $fs = get_file_storage();
        $fs->get_file($context->id, 'mod_kanban', 'card_attachments', $one, '/', 'instructions.txt')->delete();
        $file = $fs->get_file($context->id, 'mod_kanban', 'card_attachments', $two, '/', 'instructions.txt');
        $this->assertSame('Original instructions', $file->get_content());
        $history = $DB->get_records('kanban_card_history', ['cardid' => $two]);
        \mod_kanban\external\card_api::update_card($one, $cm->id, 'Edited', '', $request['duedate'], '', [$a->id]);
        $this->assertSame('Group project', $DB->get_field('kanban_cards', 'title', ['id' => $two]));
        $this->assertEquals($history, $DB->get_records('kanban_card_history', ['cardid' => $two]));
        $this->setUser($b);
        $this->assertNotFalse(kanban_get_accessible_card_attachment(
            $course,
            $cm,
            $context,
            'card_attachments',
            [$two, 'instructions.txt']
        ));
        $this->setUser($a);
        $this->assertFalse(kanban_get_accessible_card_attachment(
            $course,
            $cm,
            $context,
            'card_attachments',
            [$two, 'instructions.txt']
        ));
        $this->expectException(\moodle_exception::class);
        $assignment::create($cm, $request, 'bulk', $versions, bin2hex(random_bytes(12)), []);
    }

    /**
     * Check the same recipient policy in both sharing modes.
     */
    public function test_whole_team_and_individual_subtask_scope(): void {
        global $DB;
        [$course, $teacher, $a, $b, $ga, , $cm, $todo] = $this->create_kanban_data();
        $member = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($member->id, $course->id, 'student');
        groups_add_member($ga->id, $member->id);
        $this->setUser($teacher);
        set_config('enablenotifications', 0, 'mod_kanban');
        \mod_kanban\local\board_team::save($cm, $ga->id, $a->id, [$member->id]);
        $assignment = \mod_kanban\local\task_assignment::class;
        $api = \mod_kanban\external\card_api::class;
        $versions = [$ga->id => $assignment::groups($cm)[$ga->id]['version']];
        $request = [
            'cmid' => $cm->id, 'kanbanid' => $cm->instance, 'columnid' => $todo->id,
            'title' => 'Test', 'description' => '', 'duedate' => time() + DAYSECS, 'assignees' => [],
        ];
        $GLOBALS['PAGE'] = new \moodle_page();
        $whole = $assignment::create($cm, $request, 'whole', $versions, bin2hex(random_bytes(12)), []);
        $request['assignees'] = [$member->id];
        $person = $assignment::create($cm, $request, 'people', $versions, bin2hex(random_bytes(12)), []);
        $this->setUser($a);
        foreach ([0, 1] as $shared) {
            $DB->set_field('kanban', 'sharedwork', $shared, ['id' => $cm->instance]);
            $api::save_subtask($whole['cardid'], $cm->id, 0, 'Split', $member->id);
            foreach ([[$whole, $b], [$person, $a]] as [$result, $invalid]) {
                try {
                    $api::save_subtask($result['cardid'], $cm->id, 0, 'Invalid', $invalid->id);
                    $this->fail('Invalid recipient accepted');
                } catch (\invalid_parameter_exception $e) {
                    $this->assertSame('invalidparameter', $e->errorcode);
                }
            }
        }
        $this->assertEquals(2, $DB->count_records('kanban_card_subtasks', ['cardid' => $whole['cardid']]));
        $this->setUser($teacher);
        groups_remove_member($ga->id, $member->id);
        $this->expectException(\moodle_exception::class);
        $assignment::create($cm, $request, 'people', $versions, bin2hex(random_bytes(12)), []);
    }

    public function test_picker_roles_follow_visible_groups(): void {
        global $DB;
        [$course, $teacher, $a, $b, $ga, $gb, $cm] = $this->create_kanban_data();
        $team = \mod_kanban\local\board_team::class;
        foreach ([[$a, $ga, 'leader'], [$b, $gb, 'member']] as [$user, $group, $role]) {
            $DB->insert_record('kanban_members', [
                'kanbanid' => $cm->instance, 'userid' => $user->id, 'groupid' => $group->id, 'student_role' => $role,
            ]);
        }
        $this->setUser($teacher);
        $this->assertEquals([$a->id => 'leader', $b->id => 'member'], $team::picker_roles($cm, 0));
        $this->assertSame([$b->id => 'member'], $team::picker_roles($cm, $gb->id));
        $this->setUser($a);
        $this->assertSame([$a->id => 'leader'], $team::picker_roles($cm, 0));
        $this->assertSame([], $team::picker_roles($cm, $gb->id));
        $this->setUser($teacher);
        $grouping = $this->getDataGenerator()->create_grouping(['courseid' => $course->id]);
        groups_assign_grouping($grouping->id, $ga->id);
        $cm->groupingid = $grouping->id;
        $this->assertSame([$a->id => 'leader'], $team::picker_roles($cm, 0));
    }

    public function test_teacher_drag_respects_workflow_and_virtual_review(): void {
        global $DB;
        [, $teacher, $a, , $group, , $cm] = $this->create_kanban_data();
        $this->setUser($teacher);
        $api = \mod_kanban\external\card_api::class;
        $columns = kanban_get_workflow_column_ids($cm->instance);
        $cardid = $DB->insert_record('kanban_cards', [
            'kanbanid' => $cm->instance, 'columnid' => $columns['todo'], 'groupid' => $group->id,
            'creatorid' => $teacher->id, 'title' => 'Drag', 'assigned_to' => $a->id,
            'workflow_state' => 'notstarted', 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $review = $DB->insert_record('kanban_columns', [
            'kanbanid' => $cm->instance, 'title' => 'Legacy review', 'statekey' => 'review', 'sortorder' => 8,
        ]);
        foreach ([$columns['done'] => 'invaliddonemove', $review => 'reviewmoveblocked'] as $target => $error) {
            try {
                $api::move_card($cardid, $target, $cm->id);
                $this->fail('Invalid transition accepted');
            } catch (\moodle_exception $e) {
                $this->assertSame($error, $e->errorcode);
            }
            $card = $DB->get_record('kanban_cards', ['id' => $cardid]);
            $this->assertEquals($columns['todo'], $card->columnid);
            $this->assertSame('notstarted', $card->workflow_state);
        }
        $api::move_card($cardid, $columns['inprogress'], $cm->id);
        $this->assertSame('inprogress', $DB->get_field('kanban_cards', 'workflow_state', ['id' => $cardid]));
        try {
            $api::move_card($cardid, $columns['done'], $cm->id);
            $this->fail('Even teachers must use the review action');
        } catch (\moodle_exception $e) {
            $this->assertSame('invaliddonemove', $e->errorcode);
        }
        $this->assertSame('inprogress', $DB->get_field('kanban_cards', 'workflow_state', ['id' => $cardid]));
    }

    public function test_select_submission_cover_and_remove_without_deleting(): void {
        [$course, $teacher, $studenta, $studentb, $groupa, $groupb, $cm, $column1] = $this->create_kanban_data();
        global $DB, $SESSION;

        $cardid = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $cm->instance,
            'columnid' => $column1->id,
            'groupid' => $groupa->id,
            'creatorid' => $teacher->id,
            'title' => 'Teacher assignment',
            'description' => '',
            'assigned_to' => $studenta->id,
            'duedate' => time() + DAYSECS,
            'sortorder' => 0,
            'submission_url' => '',
            'workflow_state' => 'inprogress', 'group_leaderid' => $studenta->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$studenta->id]);
        $this->setUser($studenta);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $groupa->id;
        $context = \context_module::instance($cm->id);
        $api = \mod_kanban\external\card_api::class;
        foreach (['card_attachments', 'submission_files'] as $area) {
            $file = get_file_storage()->create_file_from_string([
                'contextid' => $context->id, 'component' => 'mod_kanban', 'filearea' => $area,
                'itemid' => $cardid, 'filepath' => '/', 'filename' => 'photo.png',
            ], base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
            $hashes[$area] = $file->get_pathnamehash();
        }
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_kanban', 'filearea' => 'card_attachments',
            'itemid' => $cardid, 'filepath' => '/', 'filename' => 'another.png',
        ], $file->get_content());
        $files = $api::get_card_files($cardid, $cm->id)['files'];
        $selected = array_filter($files, static fn($entry) => $entry['iscover']);
        $this->assertSame([$hashes['card_attachments']], array_column($selected, 'hash'));
        $cover = function () use ($cm, $context, $groupa, $cardid) {
            $data = \mod_kanban\local\board_repository::load_board_batch($cm->instance, $context, $groupa->id);
            return $data['covers'][$cardid] ?? '';
        };
        $this->assertStringContainsString('photo.png', $cover());
        $this->setUser($teacher);
        $api::set_card_cover($cardid, $cm->id, $hashes['submission_files'], false);
        $this->assertStringContainsString('submission_files', $cover());
        $api::set_card_cover($cardid, $cm->id, $hashes['submission_files'], true);
        $this->assertSame('', $cover());
        $this->assertCount(3, $api::get_card_files($cardid, $cm->id)['files']);
        $this->setUser($studenta);
        try {
            $api::set_card_cover($cardid, $cm->id, $hashes['card_attachments'], false);
            $this->fail('Leader cannot set a task attachment');
        } catch (\required_capability_exception $e) {
            $this->assertSame('', $cover());
        }
        $this->setUser($teacher);
        $api::set_card_cover($cardid, $cm->id, $hashes['card_attachments'], false);
        $this->assertStringContainsString('card_attachments', $cover());
    }

    public function test_board_leader_confirms_only_own_review_and_deadline_locks_students(): void {
        global $DB, $SESSION;
        [$course, $teacher, $a, $b, $group, $other, $cm, $todo, $doing] = $this->create_kanban_data();
        $team = \mod_kanban\local\board_team::class;
        $api = \mod_kanban\external\card_api::class;
        $this->setUser($teacher);
        $team::save($cm, $group->id, $a->id, []);
        $this->setUser($a);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $group->id;
        $this->assertTrue($team::is_leader($cm, $group->id));
        $this->assertFalse($team::is_leader($cm, $other->id));
        try {
            $team::save($cm, $group->id, $a->id, [$b->id]);
            $this->fail('Cross-group member');
        } catch (\moodle_exception $e) {
            $this->assertSame('teamdenied', $e->errorcode);
        }
        groups_remove_member($other->id, $b->id);
        groups_add_member($group->id, $b->id);
        $team::save($cm, $group->id, $a->id, [$b->id]);
        $this->assertTrue($DB->record_exists('kanban_members', ['userid' => $b->id, 'student_role' => 'member']));
        try {
            $team::save($cm, $group->id, $b->id, []);
            $this->fail('Leader cannot transfer role');
        } catch (\moodle_exception $e) {
            $this->assertSame('teamdenied', $e->errorcode);
        }
        try {
            $team::set_deadline($cm, time() + 600);
            $this->fail('Leader cannot change deadline');
        } catch (\required_capability_exception $e) {
            $this->assertFalse(has_capability('mod/kanban:managecards', \context_module::instance($cm->id)));
        }
        $cardid = $DB->insert_record('kanban_cards', [
            'kanbanid' => $cm->instance, 'columnid' => $doing->id, 'groupid' => $group->id,
            'creatorid' => $teacher->id, 'title' => 'Review', 'assigned_to' => $b->id,
            'group_leaderid' => $b->id, 'workflow_state' => 'review', 'submission_url' => 'https://example.test/work',
            'timecreated' => time(), 'timemodified' => time(),
        ]);
        kanban_set_card_assignees($cardid, [$b->id]);
        kanban_log_card_change($cardid, 'created_internal', 'Internal');
        $this->setUser($b);
        try {
            $api::transition_card($cardid, $cm->id, 'completed');
            $this->fail('Card representative cannot approve');
        } catch (\required_capability_exception $e) {
            $this->assertFalse($team::is_leader($cm, $group->id));
        }
        $this->setUser($teacher);
        $team::set_deadline($cm, time() - 30);
        $this->setUser($a);
        try {
            $api::transition_card($cardid, $cm->id, 'completed');
            $this->fail('Deadline must block approval');
        } catch (\moodle_exception $e) {
            $this->assertSame('boardclosed', $e->errorcode);
        }
        $this->setUser($teacher);
        $team::set_deadline($cm, time() + 600);
        $this->setUser($a);
        $api::transition_card($cardid, $cm->id, 'completed');
        $card = $DB->get_record('kanban_cards', ['id' => $cardid]);
        $this->assertSame('completed', $card->workflow_state);
        $this->assertEquals($a->id, $card->reviewedby);
        $this->assertSame('https://example.test/work', $card->submission_url);
    }

    /**
     * A leader's own work needs independent review, even on a private board.
     */
    public function test_leader_work_and_stale_review_in_both_modes(): void {
        global $DB, $SESSION;
        [$course, $teacher, $leader, , $group, , $cm, $todo] = $this->create_kanban_data();
        $api = \mod_kanban\external\card_api::class;
        $this->setUser($teacher);
        \mod_kanban\local\board_team::save($cm, $group->id, $leader->id, []);
        foreach ([0, 1] as $shared) {
            $DB->set_field('kanban', 'sharedwork', $shared, ['id' => $cm->instance]);
            $this->setUser($leader);
            $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $group->id;
            $id = $api::create_card(
                $cm->instance,
                $todo->id,
                $cm->id,
                'Internal',
                '',
                time() + DAYSECS,
                '',
                [$leader->id]
            )['cardid'];
            $api::update_progress($id, $cm->id, 'inprogress');
            $work = $api::save_subtask($id, $cm->id, 0, 'My work', $leader->id)['id'];
            $old = $DB->get_field('kanban_cards', 'timemodified', ['id' => $id]);
            $api::submit_member_work($work, $cm->id, 'Version one', '', $old);
            try {
                $api::review_member_work($work, $cm->id, 'accepted');
                $this->fail('Self-review must fail');
            } catch (\required_capability_exception $e) {
                $this->assertSame('submitted', $DB->get_field('kanban_card_subtasks', 'status', ['id' => $work]));
            }
            $this->setUser($teacher);
            try {
                $api::review_member_work($work, $cm->id, 'accepted', '', $old);
                $this->fail('Stale review must fail');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_conflict', $e->errorcode);
            }
            $api::review_member_work($work, $cm->id, 'accepted');
            $this->setUser($leader);
            $api::update_progress($id, $cm->id, 'review', 'https://example.test/result');
            try {
                $api::transition_card($id, $cm->id, 'completed');
                $this->fail('A leader cannot approve their own submission');
            } catch (\required_capability_exception $e) {
                $this->assertSame('review', $DB->get_field('kanban_cards', 'workflow_state', ['id' => $id]));
            }
            $this->setUser($teacher);
            $api::transition_card($id, $cm->id, 'completed');
            $this->assertEquals($teacher->id, $DB->get_field('kanban_cards', 'reviewedby', ['id' => $id]));
        }
    }

    public function test_stale_leader_approval_preserves_teacher_revision(): void {
        global $DB, $SESSION;
        [$course, $teacher, $leader, , $group, , $cm, , $doing] = $this->create_kanban_data();
        $this->setUser($teacher);
        \mod_kanban\local\board_team::save($cm, $group->id, $leader->id, []);
        $cardid = $DB->insert_record('kanban_cards', [
            'kanbanid' => $cm->instance, 'columnid' => $doing->id, 'groupid' => $group->id,
            'creatorid' => $teacher->id, 'title' => 'Review', 'assigned_to' => $leader->id,
            'workflow_state' => 'review', 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $snapshot = $DB->get_record('kanban_cards', ['id' => $cardid]);
        $board = $DB->get_record('kanban', ['id' => $cm->instance]);
        $GLOBALS['PAGE'] = new \moodle_page();
        \mod_kanban\external\card_api::request_revision($cardid, $cm->id, 'Please revise', $snapshot->timemodified);
        $this->setUser($leader);
        $SESSION->activegroup[$course->id][SEPARATEGROUPS][0] = $group->id;
        try {
            \mod_kanban\local\workflow_service::apply_transition(
                $snapshot,
                $board,
                $cm,
                \context_module::instance($cm->id),
                'completed'
            );
            $this->fail('A stale approval must be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_conflict', $e->errorcode);
        }
        $current = $DB->get_record('kanban_cards', ['id' => $cardid]);
        $this->assertSame('revision', $current->workflow_state);
        $this->assertGreaterThan($snapshot->timemodified, $current->timemodified);
    }

    public function test_team_navigation_membership_capacity_and_appointment_notice(): void {
        global $OUTPUT;
        [$course, $teacher, $a, $b, $group, $other, $cm] = $this->create_kanban_data();
        $team = \mod_kanban\local\board_team::class;
        groups_remove_member($other->id, $b->id);
        groups_add_member($group->id, $b->id);
        set_config('enablenotifications', 1, 'mod_kanban');
        $sink = $this->redirectMessages();
        $this->setUser($teacher);
        $this->assertSame(get_string('boardteam', 'mod_kanban'), $team::navigation($cm, $group->id)['teamtitle']);
        $this->assertTrue($team::save($cm, $group->id, $a->id, [], 1));
        $this->assertCount(1, $team::members($cm, $group->id));
        $team::save($cm, $group->id, $a->id, [], 1);
        $this->setUser($b);
        $this->assertSame([], $team::members($cm, $group->id));
        $this->assertSame(get_string('myteam', 'mod_kanban'), $team::navigation($cm, $group->id)['teamtitle']);
        $this->setUser($a);
        $nav = $team::navigation($cm, $group->id);
        $this->assertSame(get_string('managemine', 'mod_kanban'), $nav['teamtitle']);
        $html = $OUTPUT->render_from_template('mod_kanban/navigation', $nav + ['cmid' => $cm->id, 'teamactive' => true]);
        $this->assertSame(2, substr_count($html, 'team.php?'));
        $this->assertSame(2, substr_count($html, 'aria-current="page"'));
        try {
            $team::save($cm, $group->id, $a->id, [$b->id], 5);
            $this->fail('Leader cannot increase team size');
        } catch (\moodle_exception $e) {
            $this->assertSame('teamfull', $e->errorcode);
        }
        $this->setUser($teacher);
        $team::save($cm, $group->id, $a->id, [], 2);
        $this->setUser($a);
        $team::save($cm, $group->id, $a->id, [$b->id]);
        $this->setUser($b);
        $this->assertCount(2, $team::members($cm, $group->id));
        $messages = $sink->get_messages();
        $this->assertCount(2, $messages);
        $this->assertEquals($b->id, $messages[1]->useridto);
        $this->assertEquals($a->id, $messages[0]->useridto);
        $this->assertSame('teamappointed', $messages[0]->eventtype);
        $this->assertSame($nav['teamurl'], $messages[0]->contexturl);
        $this->setUser($teacher);
        $team::save($cm, $group->id, $b->id, [$a->id]);
        $this->assertCount(4, $sink->get_messages());
        $sink->close();
    }

    /**
     * The limit belongs to a board group even before an appointment and after a revocation.
     */
    public function test_team_limit_and_direct_links(): void {
        global $DB;
        [$course, $teacher, $a, $b, $group, $other, $cm] = $this->create_kanban_data();
        $team = \mod_kanban\local\board_team::class;
        $scope = ['kanbanid' => $cm->instance, 'groupid' => $group->id];
        set_config('enablenotifications', 0, 'mod_kanban');
        $this->setUser($teacher);
        $this->assertSame(0, $team::resolve_group($cm, 0));
        $team::save($cm, $group->id, 0, [], 3);
        $this->assertEquals(3, $DB->get_field('kanban_team_limits', 'teamlimit', $scope));
        $team::save($cm, $other->id, 0, [], 5);
        $team::save($cm, $group->id, $a->id, []);
        $this->setUser($a);
        $this->assertEquals($group->id, $team::resolve_group($cm, 0));
        $this->assertTrue($team::navigation($cm, $team::resolve_group($cm, 0))['teamleader']);
        $team::save($cm, $group->id, $a->id, [], 99);
        $this->setUser($teacher);
        $team::save($cm, $group->id, 0, []);
        $this->assertEquals(3, $DB->get_field('kanban_team_limits', 'teamlimit', $scope));
        $this->assertEquals(5, $DB->get_field('kanban_team_limits', 'teamlimit', ['groupid' => $other->id]));
        $team::save($cm, $group->id, 0, [], 0);
        $this->assertEquals(0, $DB->get_field('kanban_team_limits', 'teamlimit', $scope));
        $this->setUser($b);
        $this->assertEquals($other->id, $team::resolve_group($cm, 0));
        groups_remove_member($other->id, $b->id);
        $this->assertSame(0, $team::resolve_group($cm, 0));
    }

    /**
     * Spreadsheet formula prefixes must be escaped even after leading whitespace.
     */
    public function test_csv_formula_prefixes(): void {
        require_once(__DIR__ . '/../lib.php');
        foreach (['=1', '+1', '-1', '@a', " \t=1"] as $cell) {
            $this->assertSame("'" . $cell, kanban_csv_safe_cell($cell));
        }
        $this->assertSame('Plain text', kanban_csv_safe_cell('Plain text'));
    }
}
