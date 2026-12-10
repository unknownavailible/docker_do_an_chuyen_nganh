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

    return true;
}
