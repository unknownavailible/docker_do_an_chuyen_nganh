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
 * Central workflow state machine and transition service for Kanban cards.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class workflow_service {
    /** @var string[] Valid workflow states. */
    public const STATES = ['notstarted', 'inprogress', 'review', 'revision', 'completed'];

    /**
     * Return allowed target states for the current user on a card.
     *
     * @param \stdClass $card Card record.
     * @param \stdClass $cm Course module.
     * @param \context_module $context Module context.
     * @return string[]
     */
    public static function get_allowed_transitions(\stdClass $card, \stdClass $cm, \context_module $context): array {
        global $USER;
        $current = $card->workflow_state ?? 'notstarted';
        $canmanage = has_capability('mod/kanban:managecards', $context);
        $canupdate = \kanban_can_update_card_progress($card, $cm, $context);
        $cansubmit = \kanban_can_submit_group_work($card, $cm, $context);

        $allowed = [];
        switch ($current) {
            case 'notstarted':
                if ($canupdate || $canmanage) {
                    $allowed[] = 'inprogress';
                }
                break;
            case 'inprogress':
            case 'revision':
                if (($cansubmit || $canmanage) && kanban_ready_for_review($card->id)) {
                    $allowed[] = 'review';
                    if ($canmanage) {
                        $allowed[] = 'completed';
                    }
                }
                break;
            case 'review':
                $ownsubmission = (int)($card->submittedby ?? 0) === (int)$USER->id;
                if (
                    !$ownsubmission && ($canmanage || board_team::is_leader($cm, (int)$card->groupid)) &&
                    kanban_ready_for_review($card->id)
                ) {
                    $allowed[] = 'completed';
                }
                if ($canmanage && !$ownsubmission) {
                    $allowed[] = 'revision';
                }
                if ($cansubmit || $canmanage) {
                    $allowed[] = 'inprogress';
                }
                break;
            case 'completed':
                if ($canmanage) {
                    $allowed[] = 'inprogress';
                }
                break;
        }

        return array_values(array_unique($allowed));
    }

    /**
     * Apply a workflow state transition atomically with WIP, optimistic locking, and audit logging.
     *
     * @param \stdClass $card Card record.
     * @param \stdClass $kanban Kanban record.
     * @param \stdClass $cm Course module.
     * @param \context_module $context Module context.
     * @param string $tostate Target workflow state.
     * @param int $expectedmodified Expected timemodified for optimistic locking (0 to skip).
     * @param string $comment Optional/required comment (required for revision).
     * @param string|null $submissionurl Optional submission URL.
     * @return \stdClass Updated card record.
     */
    public static function apply_transition(
        \stdClass $card,
        \stdClass $kanban,
        \stdClass $cm,
        \context_module $context,
        string $tostate,
        int $expectedmodified = 0,
        string $comment = '',
        ?string $submissionurl = null
    ): \stdClass {
        $factory = \core\lock\lock_config::get_lock_factory('mod_kanban');
        $lock = $factory->get_lock('card-transition:' . $card->id, 10);
        if (!$lock) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
        try {
            $capability = $tostate === 'revision' ? 'mod/kanban:managecards' : 'mod/kanban:updateprogress';
            $fresh = \kanban_validate_and_get_card($card->id, $cm, $kanban, $capability);
            if (
                (int)$fresh->timemodified !== (int)$card->timemodified ||
                $fresh->workflow_state !== $card->workflow_state ||
                (int)$fresh->groupid !== (int)$card->groupid
            ) {
                throw new \moodle_exception('error_conflict', 'mod_kanban');
            }
            return self::apply_locked_transition(
                $fresh,
                $kanban,
                $cm,
                $context,
                $tostate,
                $expectedmodified,
                $comment,
                $submissionurl
            );
        } finally {
            $lock->release();
        }
    }

    /**
     * Validate and commit a transition while holding the card lock.
     *
     * @param \stdClass $card
     * @param \stdClass $kanban
     * @param \stdClass $cm
     * @param \context_module $context
     * @param string $tostate
     * @param int $expectedmodified
     * @param string $comment
     * @param string|null $submissionurl
     */
    private static function apply_locked_transition(
        \stdClass $card,
        \stdClass $kanban,
        \stdClass $cm,
        \context_module $context,
        string $tostate,
        int $expectedmodified = 0,
        string $comment = '',
        ?string $submissionurl = null
    ): \stdClass {
        global $DB, $USER;

        board_team::require_open($kanban, $context);
        if ($tostate === 'completed' && !kanban_ready_for_review($card->id)) {
            throw new \moodle_exception('reviewblocked', 'mod_kanban');
        }
        if (!in_array($tostate, self::STATES, true)) {
            throw new \invalid_parameter_exception('Invalid workflow state');
        }

        if ($expectedmodified > 0 && (int)$card->timemodified !== $expectedmodified) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }

        if ($tostate === 'review' && !kanban_ready_for_review($card->id)) {
            throw new \moodle_exception('reviewblocked', 'mod_kanban');
        }
        $allowed = self::get_allowed_transitions($card, $cm, $context);
        if (!in_array($tostate, $allowed, true)) {
            throw new \required_capability_exception($context, 'mod/kanban:updateprogress', 'nopermissions', '');
        }

        $trimmedcomment = trim($comment);
        $fromstate = $card->workflow_state ?? 'notstarted';
        $wasnotstarted = ($card->workflow_state ?? 'notstarted') === 'notstarted';
        if ($tostate === 'revision' && $trimmedcomment === '') {
            throw new \moodle_exception('revisioncommentrequired', 'mod_kanban');
        }

        if ($tostate === 'review') {
            $effectiveurl = $submissionurl !== null ? trim($submissionurl) : trim((string)($card->submission_url ?? ''));
            $hasfiles = count(get_file_storage()->get_area_files(
                $context->id,
                'mod_kanban',
                'submission_files',
                $card->id,
                'id',
                false
            )) > 0;
            if ($effectiveurl === '' && !$hasfiles) {
                throw new \moodle_exception('error_submission_required', 'mod_kanban');
            }
        }

        $transaction = $DB->start_delegated_transaction();

        $workflowcolumns = \kanban_get_workflow_column_ids($kanban->id);
        $targetcolumnid = (int)$card->columnid;
        if ($workflowcolumns) {
            if ($tostate === 'notstarted') {
                $targetcolumnid = $workflowcolumns['todo'];
            } else if ($tostate === 'inprogress' || $tostate === 'revision') {
                $targetcolumnid = $workflowcolumns['inprogress'];
            } else if ($tostate === 'review') {
                $targetcolumnid = $workflowcolumns['review'] ?? $workflowcolumns['inprogress'];
            } else if ($tostate === 'completed') {
                $targetcolumnid = $workflowcolumns['done'];
            }
        }

        if ($targetcolumnid !== (int)$card->columnid) {
            $targetcolumn = $DB->get_record('kanban_columns', [
                'id' => $targetcolumnid,
                'kanbanid' => $kanban->id,
            ], '*', MUST_EXIST);
            if (!\kanban_check_wip_limit($targetcolumn, $kanban->id, $card->groupid)) {
                throw new \moodle_exception('errorwiplimit', 'mod_kanban', '', (object)[
                    'column' => format_string($targetcolumn->title),
                    'limit' => (int)$targetcolumn->wip_limit,
                ]);
            }
            $card->columnid = $targetcolumnid;
        }

        $now = time();
        $card->workflow_state = $tostate;
        if ($submissionurl !== null && $tostate !== 'completed') {
            $card->submission_url = trim($submissionurl);
        }
        if ($tostate === 'review') {
            $card->submittedby = (int)$USER->id;
            $card->submittedtime = $now;
        } else if ($tostate === 'completed' || $tostate === 'revision') {
            $card->reviewedby = (int)$USER->id;
            $card->reviewedtime = $now;
            if ($tostate === 'revision') {
                $card->revisioncount = (int)($card->revisioncount ?? 0) + 1;
            }
        }
        // Distinguish consecutive decisions made in the same second.
        $card->timemodified = max($now, (int)$card->timemodified + 1);
        $DB->update_record('kanban_cards', $card);
        burndown::change($card, $fromstate, $tostate);

        $commentid = 0;
        if ($trimmedcomment !== '' && $DB->get_manager()->table_exists('kanban_card_comments')) {
            $commentrecord = (object)[
                'cardid' => $card->id,
                'userid' => (int)$USER->id,
                'comment' => $trimmedcomment,
                'timecreated' => $now,
            ];
            $commentid = $DB->insert_record('kanban_card_comments', $commentrecord);
            \mod_kanban\event\comment_created::create([
                'objectid' => $commentid,
                'context' => $context,
                'other' => ['cardid' => $card->id, 'kanbanid' => $kanban->id],
            ])->trigger();
        }

        if ($tostate === 'review') {
            \kanban_log_card_change($card->id, 'submission_due', '0:' . $now . ':' . (int)$card->duedate);
        }
        $eventid = \kanban_log_card_change($card->id, $tostate === 'revision' ? 'revision' : 'progress', $tostate);
        $transaction->allow_commit();

        if ($fromstate !== $tostate && in_array($tostate, ['review', 'revision', 'completed'], true)) {
            \kanban_notify_group_work_transition($card, $cm, $tostate, (int)$eventid, (int)$commentid);
        }
        if ($wasnotstarted && $tostate === 'inprogress') {
            \kanban_notify_task_started($card, $cm);
        }
        if (!in_array($tostate, ['review', 'revision', 'completed'], true)) {
            \kanban_notify_card_assignees($card, $cm, 'updated');
        }

        return $card;
    }
}
