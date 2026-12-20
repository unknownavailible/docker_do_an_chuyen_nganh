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

namespace mod_kanban\local;

/**
 * Shared task and deliverable policies. Roles come from the activity, not a form.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class task_policy {
    /**
     * A leader can change their own internal requirements until review.
     *
     * @param \stdClass $card
     * @param \stdClass $cm
     * @param \context $context
     * @param string|null $type
     */
    public static function editable($card, $cm, $context, ?string $type = null): bool {
        global $USER;
        if ($card->workflow_state === 'archived') {
            return false;
        }
        if (has_capability('mod/kanban:managecards', $context)) {
            return true;
        }
        return (int)$card->creatorid === (int)$USER->id && self::working($card) &&
            board_team::is_leader($cm, (int)$card->groupid) &&
            ($type ?? task_type::for_cards([$card->id])[$card->id]) === task_type::INTERNAL;
    }

    /**
     * Check whether work on this card is still editable.
     *
     * @param \stdClass $card
     */
    public static function working($card): bool {
        return in_array($card->workflow_state, ['notstarted', 'inprogress', 'revision'], true);
    }

    /**
     * An internal task submitted by the leader needs independent teacher review.
     *
     * @param \stdClass $card
     * @param \stdClass $cm
     * @param \context $context
     * @param string|null $type
     */
    public static function reviewer($card, $cm, $context, ?string $type = null): bool {
        global $USER;
        if (has_capability('mod/kanban:managecards', $context)) {
            return true;
        }
        return (int)($card->submittedby ?? 0) !== (int)$USER->id &&
            board_team::is_leader($cm, (int)$card->groupid) &&
            ($type ?? task_type::for_cards([$card->id])[$card->id]) === task_type::INTERNAL;
    }

    /**
     * An old card representative is not necessarily the appointed leader.
     *
     * @param \stdClass $cm
     * @param \stdClass $card
     */
    public static function leader($cm, $card): int {
        global $DB;
        $id = (int)$DB->get_field('kanban_members', 'userid', [
            'kanbanid' => $cm->instance, 'groupid' => $card->groupid, 'student_role' => 'leader',
        ]);
        return $id && (!$card->groupid || groups_is_member($card->groupid, $id)) &&
            is_enrolled(\context_module::instance($cm->id), $id, 'mod/kanban:updateprogress', true) ? $id : 0;
    }

    /**
     * Private teacher access is limited to the submission they must independently assess.
     *
     * @param \stdClass $work
     * @param int $leader
     * @param \context $context
     */
    public static function teacher_work($work, int $leader, $context): bool {
        return has_capability('mod/kanban:reviewmemberwork', $context) &&
            (!$leader || (int)$work->assigneeid === $leader || (int)$work->submittedbyid === $leader) &&
            in_array($work->status, ['submitted', 'accepted'], true);
    }

    /**
     * Check review permissions for the current user and submission.
     *
     * @param \stdClass $work
     * @param int $leader
     * @param \context $context
     */
    public static function can_review($work, int $leader, $context): bool {
        global $USER;
        $uid = (int)$USER->id;
        if (in_array($uid, [(int)$work->assigneeid, (int)$work->submittedbyid], true)) {
            return false;
        }
        return ($uid === $leader && !has_capability('mod/kanban:managecards', $context)) ||
            self::teacher_work($work, $leader, $context);
    }

    /**
     * Guard every write against archived tasks, stale versions and closed boards.
     *
     * @param \stdClass $card
     * @param \stdClass $kanban
     * @param \context $context
     * @param int $expected
     * @param bool $working
     */
    public static function check($card, $kanban, $context, int $expected = 0, bool $working = false): void {
        board_team::require_open($kanban, $context, (int)$card->groupid);
        if ($expected && (int)$card->timemodified !== $expected) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        if ($card->workflow_state === 'archived' || ($working && !self::working($card))) {
            throw new \moodle_exception('taskreadonly', 'mod_kanban');
        }
    }

    /**
     * Require permission to edit the current version of the task.
     *
     * @param \stdClass $card
     * @param \stdClass $cm
     * @param \stdClass $kanban
     * @param \context $context
     * @param int $expected
     */
    public static function require_edit($card, $cm, $kanban, $context, int $expected = 0): void {
        self::check($card, $kanban, $context, $expected);
        if (!self::editable($card, $cm, $context)) {
            throw new \required_capability_exception($context, 'mod/kanban:managecards', 'nopermissions', '');
        }
    }

    /**
     * Advance the card modification timestamp after a change.
     *
     * @param \stdClass $card
     */
    public static function touch($card): int {
        global $DB;
        $card->timemodified = max(time(), (int)$card->timemodified + 1);
        $DB->set_field('kanban_cards', 'timemodified', $card->timemodified, ['id' => $card->id]);
        return $card->timemodified;
    }

    /**
     * Only untouched drafts can be physically removed.
     *
     * @param \stdClass $card
     * @param \context $context
     */
    public static function has_evidence($card, $context): bool {
        global $DB;
        if (
            $card->workflow_state !== 'notstarted' || !empty($card->submission_url) || !empty($card->task_url) ||
                !empty($card->submittedtime) || !empty($card->reviewedtime) || !empty($card->time_spent)
        ) {
            return true;
        }
        foreach (
            ['kanban_card_comments', 'kanban_card_subtasks', 'kanban_time_log',
                'kanban_contrib_adjust', 'kanban_contrib_adjust_history'] as $table
        ) {
            if ($DB->record_exists($table, ['cardid' => $card->id])) {
                return true;
            }
        }
        foreach (['card_attachments', 'submission_files'] as $area) {
            if (get_file_storage()->get_area_files($context->id, 'mod_kanban', $area, $card->id, 'id', false)) {
                return true;
            }
        }
        foreach ($DB->get_fieldset_select('kanban_card_history', 'action', 'cardid = ?', [$card->id]) as $action) {
            if (
                !preg_match(
                    '/^(created|created_required|created_internal|notification_sent|(users|whole)_[a-f0-9]{24})$/D',
                    $action
                )
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check for evidence that must survive reassignment or removal.
     *
     * @param \stdClass $work
     * @param \context $context
     */
    public static function has_work_evidence($work, $context): bool {
        global $DB;
        return $work->status !== 'inprogress' || !empty($work->submittedtime) || !empty($work->reviewedtime) ||
            !empty($work->submissioncontent) || !empty($work->submissionurl) ||
            $DB->record_exists('kanban_member_work_messages', ['subtaskid' => $work->id]) ||
            (bool)get_file_storage()->get_area_files($context->id, 'mod_kanban', 'member_work_submission', $work->id, 'id', false);
    }
}
