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
 * Upgrade implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Upgrade the Kanban database schema.
 *
 * @param int $oldversion
 */
function xmldb_kanban_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026082800) {
        $table = new xmldb_table('kanban_card_comments');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('cardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('comment', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('cardid_idx', XMLDB_INDEX_NOTUNIQUE, ['cardid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('kanban_card_history');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('cardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('action', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL);
        $table->add_field('details', XMLDB_TYPE_TEXT, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('cardid_time_idx', XMLDB_INDEX_NOTUNIQUE, ['cardid', 'timecreated']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026082800, 'kanban');
    }

    if ($oldversion < 2026090600) {
        $table = new xmldb_table('kanban_cards');
        $field = new xmldb_field('priority');
        if ($dbman->field_exists($table, $field)) {
            $dbman->drop_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026090600, 'kanban');
    }

    if ($oldversion < 2026090603) {
        $table = new xmldb_table('kanban');
        $field = new xmldb_field('creatorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'course');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026090603, 'kanban');
    }

    if ($oldversion < 2026091202) {
        $table = new xmldb_table('kanban_card_assignees');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('cardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('card_user_unique', XMLDB_INDEX_UNIQUE, ['cardid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026091202, 'kanban');
    }

    if ($oldversion < 2026091203) {
        // Backup/restore support is implemented without a schema change.
        upgrade_mod_savepoint(true, 2026091203, 'kanban');
    }

    if ($oldversion < 2026091601) {
        $table = new xmldb_table('kanban_columns');
        $field = new xmldb_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null, 'title');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026091601, 'kanban');
    }

    if ($oldversion < 2026091602) {
        // Notification providers and scheduled tasks do not require a schema change.
        upgrade_mod_savepoint(true, 2026091602, 'kanban');
    }

    if ($oldversion < 2026091604) {
        // The student archetype must not retain the teacher dashboard capability
        // from an earlier plugin version.
        $studentroles = $DB->get_records('role', ['archetype' => 'student'], '', 'id');
        foreach ($studentroles as $studentrole) {
            $DB->delete_records('role_capabilities', [
                'roleid' => $studentrole->id,
                'capability' => 'mod/kanban:viewdashboard',
            ]);
        }

        upgrade_mod_savepoint(true, 2026091604, 'kanban');
    }

    if ($oldversion < 2026091605) {
        $table = new xmldb_table('kanban');
        $field = new xmldb_field('assignmentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'course');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026091605, 'kanban');
    }

    if ($oldversion < 2026111600) {
        $table = new xmldb_table('kanban_cards');
        $fields = [
            new xmldb_field('creatorid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'groupid'),
            new xmldb_field('submission_url', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'task_url'),
            new xmldb_field('workflow_state', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'notstarted', 'submission_url'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        // Preserve the meaning of legacy cards that were already in the final column.
        foreach ($DB->get_records('kanban', null, '', 'id') as $kanban) {
            $lastcolumns = $DB->get_records(
                'kanban_columns',
                ['kanbanid' => $kanban->id],
                'sortorder DESC, id DESC',
                '*',
                0,
                1
            );
            $lastcolumn = reset($lastcolumns);
            if ($lastcolumn) {
                $DB->set_field('kanban_cards', 'workflow_state', 'completed', [
                    'kanbanid' => $kanban->id,
                    'columnid' => $lastcolumn->id,
                ]);
            }
        }

        // Remove the legacy broad student grant. New installs never receive it.
        $studentroles = $DB->get_records('role', ['archetype' => 'student'], '', 'id');
        foreach ($studentroles as $studentrole) {
            $DB->delete_records('role_capabilities', [
                'roleid' => $studentrole->id,
                'capability' => 'mod/kanban:managecards',
            ]);
        }
        upgrade_mod_savepoint(true, 2026111600, 'kanban');
    }

    if ($oldversion < 2026111601) {
        // The workflow-aware dashboard must keep legacy final-column cards completed.
        foreach ($DB->get_records('kanban', null, '', 'id') as $kanban) {
            $lastcolumns = $DB->get_records(
                'kanban_columns',
                ['kanbanid' => $kanban->id],
                'sortorder DESC, id DESC',
                '*',
                0,
                1
            );
            $lastcolumn = reset($lastcolumns);
            if ($lastcolumn) {
                $DB->set_field('kanban_cards', 'workflow_state', 'completed', [
                    'kanbanid' => $kanban->id,
                    'columnid' => $lastcolumn->id,
                    'workflow_state' => 'notstarted',
                ]);
            }
        }
        upgrade_mod_savepoint(true, 2026111601, 'kanban');
    }

    if ($oldversion < 2026120800) {
        $table = new xmldb_table('kanban_cards');
        $field = new xmldb_field('group_leaderid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'assigned_to');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026120800, 'kanban');
    }

    if ($oldversion < 2026120801) {
        foreach ($DB->get_records('kanban', null, '', 'id') as $kanban) {
            kanban_ensure_default_columns($kanban->id);
        }
        upgrade_mod_savepoint(true, 2026120801, 'kanban');
    }

    if ($oldversion < 2026121100) {
        $table = new xmldb_table('kanban_cards');
        $field = new xmldb_field('priority', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'medium', 'duedate');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $commentstable = new xmldb_table('kanban_card_comments');
        $commentsidx = new xmldb_index('cardid_idx', XMLDB_INDEX_NOTUNIQUE, ['cardid']);
        if (!$dbman->index_exists($commentstable, $commentsidx)) {
            $dbman->add_index($commentstable, $commentsidx);
        }

        $historytable = new xmldb_table('kanban_card_history');
        $historyidx = new xmldb_index('cardid_time_idx', XMLDB_INDEX_NOTUNIQUE, ['cardid', 'timecreated']);
        if (!$dbman->index_exists($historytable, $historyidx)) {
            $dbman->add_index($historytable, $historyidx);
        }

        $historyuseractionidx = new xmldb_index('card_user_action_idx', XMLDB_INDEX_NOTUNIQUE, ['cardid', 'userid', 'action']);
        if (!$dbman->index_exists($historytable, $historyuseractionidx)) {
            $dbman->add_index($historytable, $historyuseractionidx);
        }

        $kanbantable = new xmldb_table('kanban');
        $kanbanfields = [
            new xmldb_field('contrib_w_subtask', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, 50, 'assignmentid'),
            new xmldb_field('contrib_w_time', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, 30, 'contrib_w_subtask'),
            new xmldb_field('contrib_w_activity', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, 20, 'contrib_w_time'),
            new xmldb_field('contrib_show_students', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 1, 'contrib_w_activity'),
            new xmldb_field('contrib_silent_days', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, 7, 'contrib_show_students'),
        ];
        foreach ($kanbanfields as $kanbanfield) {
            if (!$dbman->field_exists($kanbantable, $kanbanfield)) {
                $dbman->add_field($kanbantable, $kanbanfield);
            }
        }

        upgrade_mod_savepoint(true, 2026121100, 'kanban');
    }

    if ($oldversion < 2026121101) {
        $coltable = new xmldb_table('kanban_columns');
        // Add as nullable first so existing rows can be safely populated without an empty-string default.
        $statekeyfield = new xmldb_field('statekey', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'wip_limit');
        if (!$dbman->field_exists($coltable, $statekeyfield)) {
            $dbman->add_field($coltable, $statekeyfield);
        }

        // Map existing columns to statekeys by sortorder.
        foreach ($DB->get_records('kanban', null, '', 'id') as $kanban) {
            $cols = array_values($DB->get_records('kanban_columns', ['kanbanid' => $kanban->id], 'sortorder ASC, id ASC'));
            if (count($cols) >= 3) {
                $DB->set_field('kanban_columns', 'statekey', 'notstarted', ['id' => $cols[0]->id]);
                $DB->set_field('kanban_columns', 'statekey', 'inprogress', ['id' => $cols[1]->id]);
                $DB->set_field('kanban_columns', 'statekey', 'completed', ['id' => $cols[count($cols) - 1]->id]);
            }
        }
        $DB->set_field_select('kanban_columns', 'statekey', '', 'statekey IS NULL');
        $statekeyfield = new xmldb_field(
            'statekey',
            XMLDB_TYPE_CHAR,
            '20',
            null,
            XMLDB_NOTNULL,
            null,
            null,
            'wip_limit'
        );
        $dbman->change_field_notnull($coltable, $statekeyfield);

        $cardtable = new xmldb_table('kanban_cards');
        $cardfields = [
            new xmldb_field('submittedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'workflow_state'),
            new xmldb_field('submittedtime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'submittedby'),
            new xmldb_field('reviewedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'submittedtime'),
            new xmldb_field('reviewedtime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'reviewedby'),
            new xmldb_field('revisioncount', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, 0, 'reviewedtime'),
        ];
        foreach ($cardfields as $field) {
            if (!$dbman->field_exists($cardtable, $field)) {
                $dbman->add_field($cardtable, $field);
            }
        }

        $notifiedtable = new xmldb_table('kanban_notified');
        $notifiedtable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $notifiedtable->add_field('cardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $notifiedtable->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $notifiedtable->add_field('type', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL);
        $notifiedtable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $notifiedtable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $notifiedtable->add_index('card_user_type_unique', XMLDB_INDEX_UNIQUE, ['cardid', 'userid', 'type']);
        if (!$dbman->table_exists($notifiedtable)) {
            $dbman->create_table($notifiedtable);
        }

        upgrade_mod_savepoint(true, 2026121101, 'kanban');
    }

    if ($oldversion < 2026121102) {
        $tables = [];
        $subtasks = new xmldb_table('kanban_card_subtasks');
        $subtasks->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $subtasks->add_field('cardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $subtasks->add_field('title', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
        $subtasks->add_field('assigneeid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $subtasks->add_field('weight', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, 1);
        $subtasks->add_field('done', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0);
        $subtasks->add_field('donebyid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $subtasks->add_field('donetime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $subtasks->add_field('sortorder', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, 0);
        $subtasks->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $subtasks->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        // An explicit index is sufficient for Moodle's query needs. Some supported
        // MariaDB/MySQL versions reject this FK name when XMLDB creates card_idx.
        $subtaskcardindex = new xmldb_index('card_idx', XMLDB_INDEX_NOTUNIQUE, ['cardid']);
        $subtasks->add_index('card_idx', XMLDB_INDEX_NOTUNIQUE, ['cardid']);
        $tables[] = $subtasks;

        $timelog = new xmldb_table('kanban_time_log');
        $timelog->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $timelog->add_field('cardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $timelog->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $timelog->add_field('minutes', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $timelog->add_field('note', XMLDB_TYPE_CHAR, '255', null, null);
        $timelog->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $timelog->add_field('source', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'manual');
        $timelog->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $timelog->add_key('fk_timelog_card', XMLDB_KEY_FOREIGN, ['cardid'], 'kanban_cards', ['id']);
        $timelog->add_index('card_user_idx', XMLDB_INDEX_NOTUNIQUE, ['cardid', 'userid']);
        $tables[] = $timelog;

        $adjust = new xmldb_table('kanban_contrib_adjust');
        $adjust->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $adjust->add_field('cardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $adjust->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $adjust->add_field('percent', XMLDB_TYPE_NUMBER, '5,2', null, XMLDB_NOTNULL, null, 0);
        $adjust->add_field('note', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $adjust->add_field('setby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $adjust->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $adjust->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $adjust->add_key('fk_adjust_card', XMLDB_KEY_FOREIGN, ['cardid'], 'kanban_cards', ['id']);
        $adjust->add_index('card_user_unique', XMLDB_INDEX_UNIQUE, ['cardid', 'userid']);
        $tables[] = $adjust;

        foreach ($tables as $newtable) {
            if (!$dbman->table_exists($newtable)) {
                $dbman->create_table($newtable);
            }
        }
        // Remove the legacy FK declaration if a partially completed attempt left it behind.
        $subtaskcardkey = new xmldb_key('fk_subtask_card', XMLDB_KEY_FOREIGN, ['cardid'], 'kanban_cards', ['id']);
        if (
            $dbman->table_exists($subtasks)
                && method_exists($dbman, 'key_exists')
                && $dbman->key_exists($subtasks, $subtaskcardkey)
        ) {
            $dbman->drop_key($subtasks, $subtaskcardkey);
        }
        // A failed earlier upgrade can leave the table present but without its index.
        if ($dbman->table_exists($subtasks) && !$dbman->index_exists($subtasks, $subtaskcardindex)) {
            $dbman->add_index($subtasks, $subtaskcardindex);
        }
        upgrade_mod_savepoint(true, 2026121102, 'kanban');
    }

    if ($oldversion < 2026121103) {
        // Evolve legacy weighted subtasks into member-owned deliverables.
        $deliverabletable = new xmldb_table('kanban_card_subtasks');
        $deliverablefields = [
            new xmldb_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null, 'timecreated'),
            new xmldb_field('duedate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'description'),
            new xmldb_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'unassigned', 'duedate'),
            new xmldb_field('submissioncontent', XMLDB_TYPE_TEXT, null, null, null, null, null, 'status'),
            new xmldb_field('submissionurl', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'submissioncontent'),
            new xmldb_field('submittedbyid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'submissionurl'),
            new xmldb_field('submittedtime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'submittedbyid'),
            new xmldb_field('reviewedbyid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'submittedtime'),
            new xmldb_field('reviewedtime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'reviewedbyid'),
            new xmldb_field('reviewcomment', XMLDB_TYPE_TEXT, null, null, null, null, null, 'reviewedtime'),
        ];
        foreach ($deliverablefields as $field) {
            if (!$dbman->field_exists($deliverabletable, $field)) {
                $dbman->add_field($deliverabletable, $field);
            }
        }

        // Preserve old completed checkboxes as accepted legacy records.
        $DB->set_field('kanban_card_subtasks', 'status', 'accepted', ['done' => 1]);
        $DB->set_field('kanban_card_subtasks', 'status', 'unassigned', ['assigneeid' => 0, 'done' => 0]);
        $DB->execute("UPDATE {kanban_card_subtasks}
                         SET submittedbyid = donebyid, submittedtime = donetime,
                             reviewedbyid = donebyid, reviewedtime = donetime
                       WHERE done = 1");

        $adjusthistory = new xmldb_table('kanban_contrib_adjust_history');
        $adjusthistory->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $adjusthistory->add_field('cardid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $adjusthistory->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $adjusthistory->add_field('percent', XMLDB_TYPE_NUMBER, '5,2', null, XMLDB_NOTNULL, null, 0);
        $adjusthistory->add_field('note', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $adjusthistory->add_field('setby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $adjusthistory->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $adjusthistory->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $adjusthistory->add_key('fk_adjusthist_card', XMLDB_KEY_FOREIGN, ['cardid'], 'kanban_cards', ['id']);
        $adjusthistory->add_index('card_user_time_idx', XMLDB_INDEX_NOTUNIQUE, ['cardid', 'userid', 'timecreated']);
        if (!$dbman->table_exists($adjusthistory)) {
            $dbman->create_table($adjusthistory);
        }

        // Seed an auditable history row for current teacher overrides.
        if ($DB->get_manager()->table_exists(new xmldb_table('kanban_contrib_adjust'))) {
            foreach ($DB->get_records('kanban_contrib_adjust') as $adjustment) {
                $exists = $DB->record_exists('kanban_contrib_adjust_history', [
                    'cardid' => $adjustment->cardid,
                    'userid' => $adjustment->userid,
                    'setby' => $adjustment->setby,
                    'timecreated' => $adjustment->timemodified,
                ]);
                if (!$exists) {
                    $DB->insert_record('kanban_contrib_adjust_history', (object)[
                        'cardid' => $adjustment->cardid,
                        'userid' => $adjustment->userid,
                        'percent' => $adjustment->percent,
                        'note' => $adjustment->note,
                        'setby' => $adjustment->setby,
                        'timecreated' => $adjustment->timemodified,
                    ]);
                }
            }
        }

        upgrade_mod_savepoint(true, 2026121103, 'kanban');
    }

    if ($oldversion < 2026121300) {
        $messages = new xmldb_table('kanban_member_work_messages');
        $messages->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $messages->add_field('subtaskid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $messages->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $messages->add_field('message', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $messages->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $messages->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $messages->add_index('subtask_time_idx', XMLDB_INDEX_NOTUNIQUE, ['subtaskid', 'timecreated']);
        if (!$dbman->table_exists($messages)) {
            $dbman->create_table($messages);
        } else {
            $messageindex = new xmldb_index('subtask_time_idx', XMLDB_INDEX_NOTUNIQUE, ['subtaskid', 'timecreated']);
            if (!$dbman->index_exists($messages, $messageindex)) {
                $dbman->add_index($messages, $messageindex);
            }
        }
        upgrade_mod_savepoint(true, 2026121300, 'kanban');
    }

    if ($oldversion < 2026121301) {
        // Refresh capability labels and the external service registry after UI/API policy changes.
        upgrade_mod_savepoint(true, 2026121301, 'kanban');
    }

    if ($oldversion < 2026121302) {
        // Remove invalid empty-string CHAR defaults and make optional submission URLs nullable.
        $coltable = new xmldb_table('kanban_columns');
        $statekeyfield = new xmldb_field('statekey', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null, 'wip_limit');
        if ($dbman->field_exists($coltable, $statekeyfield)) {
            $dbman->change_field_default($coltable, $statekeyfield);
        }

        $subtasktable = new xmldb_table('kanban_card_subtasks');
        $submissionurlfield = new xmldb_field('submissionurl', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'submissioncontent');
        if ($dbman->field_exists($subtasktable, $submissionurlfield)) {
            $dbman->change_field_notnull($subtasktable, $submissionurlfield);
            $dbman->change_field_default($subtasktable, $submissionurlfield);
        }
        upgrade_mod_savepoint(true, 2026121302, 'kanban');
    }

    if ($oldversion < 2026121303) {
        // Register the additional Phase 2 Moodle message providers.
        message_update_providers('mod_kanban');
        upgrade_mod_savepoint(true, 2026121303, 'kanban');
    }

    if ($oldversion < 2026121304) {
        // Register common-work submission, revision, and completion providers.
        message_update_providers('mod_kanban');
        upgrade_mod_savepoint(true, 2026121304, 'kanban');
    }

    if ($oldversion < 2026121600) {
        $table = new xmldb_table('kanban');
        $field = new xmldb_field(
            'finalsubmissionpolicy',
            XMLDB_TYPE_CHAR,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            'leader',
            'assignmentid'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026121600, 'kanban');
    }

    if ($oldversion < 2026121601) {
        $table = new xmldb_table('kanban_terms');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('name', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
        $table->add_field('academicyear', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, 0);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('term_year_unique', XMLDB_INDEX_UNIQUE, ['name', 'academicyear']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('kanban_term_courses');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('termid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('term_fk', XMLDB_KEY_FOREIGN, ['termid'], 'kanban_terms', ['id']);
        $table->add_index('course_term_unique', XMLDB_INDEX_UNIQUE, ['courseid']);
        $table->add_index('term_course_idx', XMLDB_INDEX_NOTUNIQUE, ['termid', 'courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026121601, 'kanban');
    }

    if ($oldversion < 2026121701) {
        upgrade_mod_savepoint(true, 2026121701, 'kanban');
    }

    if ($oldversion < 2026121702) {
        $table = new xmldb_table('kanban_cards');
        $field = new xmldb_field('pinned', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0, 'sortorder');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121702, 'kanban');
    }

    if ($oldversion < 2026121800) {
        $table = new xmldb_table('kanban');
        $field = new xmldb_field('sharedwork', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0, 'assignmentid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026121800, 'kanban');
    }

    if ($oldversion < 2026121801) {
        $table = new xmldb_table('kanban_cards');
        $field = new xmldb_field('coverkey', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'sortorder');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026121801, 'kanban');
    }

    if ($oldversion < 2026121802) {
        $table = new xmldb_table('kanban');
        $field = new xmldb_field('boarddeadline', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'assignmentid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026121802, 'kanban');
    }
    if ($oldversion < 2026121803) {
        $table = new xmldb_table('kanban_members');
        $field = new xmldb_field('teamlimit', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'groupid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026121803, 'kanban');
    }

    if ($oldversion < 2026121804) {
        $limits = new xmldb_table('kanban_team_limits');
        if (!$dbman->table_exists($limits)) {
            $limits->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $limits->add_field('kanbanid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $limits->add_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $limits->add_field('teamlimit', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $limits->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $limits->add_key('kanban_fk', XMLDB_KEY_FOREIGN, ['kanbanid'], 'kanban', ['id']);
            $limits->add_index('board_group', XMLDB_INDEX_UNIQUE, ['kanbanid', 'groupid']);
            $dbman->create_table($limits);
        }
        $members = new xmldb_table('kanban_members');
        $legacy = new xmldb_field('teamlimit');
        if ($dbman->field_exists($members, $legacy)) {
            // Ignore already migrated pairs if a previous upgrade stopped before dropping the field.
            $DB->execute("INSERT INTO {kanban_team_limits} (kanbanid, groupid, teamlimit)
                          SELECT m.kanbanid, COALESCE(m.groupid, 0), MAX(m.teamlimit)
                            FROM {kanban_members} m
                       LEFT JOIN {kanban_team_limits} l
                              ON l.kanbanid = m.kanbanid AND l.groupid = COALESCE(m.groupid, 0)
                           WHERE m.student_role = ? AND m.teamlimit > 0 AND l.id IS NULL
                        GROUP BY m.kanbanid, COALESCE(m.groupid, 0)", ['leader']);
            $dbman->drop_field($members, $legacy);
        }
        upgrade_mod_savepoint(true, 2026121804, 'kanban');
    }

    if ($oldversion < 2026122001) {
        $table = new xmldb_table('kanban_burndown');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('kanbanid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            foreach (['deadline', 'planned', 'total', 'remaining'] as $field) {
                $table->add_field($field, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            }
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('kanban_fk', XMLDB_KEY_FOREIGN, ['kanbanid'], 'kanban', ['id']);
            $table->add_index('board_group_time', XMLDB_INDEX_NOTUNIQUE, ['kanbanid', 'groupid', 'timecreated']);
            $dbman->create_table($table);
        }
        upgrade_mod_savepoint(true, 2026122001, 'kanban');
    }

    return true;
}
