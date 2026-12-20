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

namespace mod_kanban;

use mod_kanban\local\board_team;
use mod_kanban\local\final_work;
use mod_kanban\local\project_schedule;

/**
 * Exercise the demo with Moodle-generated IDs and the PHPUnit file store only.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class demo_test extends \advanced_testcase {
    public function test_board_roles_and_final_delivery_are_scoped(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/kanban/lib.php');
        require_once($CFG->dirroot . '/group/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablenotifications', 0, 'mod_kanban');
        $demo = json_decode(file_get_contents(__DIR__ . '/fixtures/demo56.json'), true, 32, JSON_THROW_ON_ERROR);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $users = [];
        foreach ($demo['users'] as $person) {
            $key = $person['id'];
            $users[$key] = $generator->create_user(['firstname' => $person['name'], 'lastname' => 'Demo']);
            $generator->enrol_user($users[$key]->id, $course->id, $key === 1 ? 'editingteacher' : 'student');
        }
        $boards = [];
        $modules = [];
        foreach ($demo['boards'] as $row) {
            $key = $row['id'];
            $boards[$key] = $generator->create_module('kanban', ['name' => $row['name'], 'course' => $course->id,
                'groupmode' => $key === 10 ? SEPARATEGROUPS : NOGROUPS]);
            $modules[$key] = get_coursemodule_from_instance('kanban', $boards[$key]->id, $course->id, false, MUST_EXIST);
        }
        $groups = [0 => 0];
        foreach ($demo['teams'] as $team) {
            $key = $team['id'];
            if ($key) {
                $groups[$key] = $generator->create_group(['courseid' => $course->id, 'name' => $team['name']])->id;
            }
            foreach ($team['members'] as $member) {
                if ($key) {
                    groups_add_member($groups[$key], $users[$member]->id);
                }
                $DB->insert_record('kanban_members', ['kanbanid' => $boards[$team['board']]->id, 'groupid' => $groups[$key],
                    'userid' => $users[$member]->id, 'student_role' => $member === $team['leader'] ? 'leader' : 'member']);
            }
        }
        $now = time();
        $this->setUser($users[1]);
        foreach ($demo['cards'] as $task) {
            $board = $boards[$task['board']];
            $state = $task['state'];
            $column = in_array($state, ['revision', 'review'], true) ? 'inprogress' : $state;
            $columnid = $DB->get_field('kanban_columns', 'id', ['kanbanid' => $board->id, 'statekey' => $column], MUST_EXIST);
            $card = $generator->get_plugin_generator('mod_kanban')->create_card([
                'kanbanid' => $board->id, 'columnid' => $columnid, 'title' => $task['title'], 'creatorid' => $users[1]->id,
                'groupid' => $groups[$task['group']], 'workflow_state' => $state, 'duedate' => $now + $task['hours'] * HOURSECS,
                'revisioncount' => (int)($state === 'revision'),
                'submittedtime' => in_array($state, ['review', 'revision', 'completed'], true) ? $now - 600 : 0,
            ]);
            kanban_set_card_assignees($card->id, [$users[$task['owner']]->id]);
            kanban_log_card_change($card->id, 'created_required');
        }
        $cm = $modules[10];
        $context = \context_module::instance($cm->id);
        $this->setUser($users[2]);
        $this->assertTrue(board_team::is_leader($cm, $groups[44]));
        $this->assertFalse(board_team::is_leader($modules[20], 0));
        $this->assertSame('member', board_team::roles($modules[20], 0)[$users[2]->id]);
        $this->setUser($users[6]);
        $this->assertFalse(kanban_user_has_group_access($cm, $groups[44], $context));
        $this->assertFalse(kanban_user_has_group_access($cm, $groups[45], $context));
        $receipt = $demo['receipt'];
        $gid = $groups[$receipt['group']];
        $this->setUser($users[$receipt['author']]);
        $this->assertTrue(board_team::is_leader($cm, $gid));
        $settings = project_schedule::read($boards[10]);
        $gate = final_work::gate($boards[10], $gid, $settings, $now);
        $this->assertTrue($gate['allowed']);
        $this->assertFalse(final_work::gate($boards[10], $groups[44], $settings, $now)['allowed']);
        $path = make_request_directory() . '/demo.pdf';
        file_put_contents($path, "%PDF-1.4\n% fixture\n%%EOF\n");
        $this->assertSame(1, kanban_store_final_files(
            $context,
            $gid,
            [['name' => $receipt['filename'], 'tmpname' => $path]],
            ['required' => $gate['required'], 'time' => $now]
        ));
        $args = [$gid, $receipt['filename']];
        $this->assertNotFalse(kanban_get_accessible_card_attachment($course, $cm, $context, 'final_submissions', $args));
        $this->setUser($users[2]);
        $this->assertFalse(kanban_get_accessible_card_attachment($course, $cm, $context, 'final_submissions', $args));
    }
}
