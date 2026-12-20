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

/**
 * Test editing information from the activity modal.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_info_test extends \advanced_testcase {
    public function test_modal_updates_intro_only(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $board = $generator->create_module('kanban', ['course' => $course->id, 'name' => 'Project']);
        $DB->set_field('kanban', 'boarddeadline', 2000000000, ['id' => $board->id]);
        $this->setUser($teacher);
        $text = '<p><a href="https://example.org/">Resources</a></p>';
        $_POST['sesskey'] = sesskey();
        $response = \core_form\external\dynamic_form::execute(form\activity_info::class, http_build_query([
            'cmid' => $board->cmid, 'sesskey' => sesskey(), '_qf__mod_kanban_form_activity_info' => 1,
            'activityfiles' => file_get_unused_draft_itemid(),
            'introeditor' => ['text' => $text, 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
        ], '', '&'));
        unset($_POST['sesskey']);
        $this->assertTrue($response['submitted']);
        $record = $DB->get_record('kanban', ['id' => $board->id]);
        $this->assertSame($text, $record->intro);
        $this->assertEquals(FORMAT_HTML, $record->introformat);
        $this->assertSame('Project', $record->name);
        $this->assertEquals(2000000000, $record->boarddeadline);
    }
    public function test_student_cannot_open_editor(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $board = $generator->create_module('kanban', ['course' => $course->id]);
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        new form\activity_info(null, null, 'post', '', [], true, ['cmid' => $board->cmid], true);
    }

    public function test_settings_files_survive_unrelated_updates_and_can_be_removed(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/kanban/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $board = $generator->create_module('kanban', ['course' => $course->id]);
        $context = \context_module::instance($board->cmid);
        $draft = file_get_unused_draft_itemid();
        $fs = get_file_storage();
        $fs->create_file_from_string(['contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft,
            'filepath' => '/', 'filename' => 'brief.txt'], 'Shared brief');
        $data = (object)['instance' => $board->id, 'coursemodule' => $board->cmid,
            'activityfiles' => $draft, 'intro' => '<a href="https://example.org/">Brief</a>', 'introformat' => FORMAT_HTML];
        kanban_update_instance($data);
        unset($data->activityfiles);
        kanban_update_instance($data);
        $file = $fs->get_file($context->id, 'mod_kanban', 'activityfiles', 0, '/', 'brief.txt');
        $this->assertSame('Shared brief', $file->get_content());
        $cm = get_coursemodule_from_id('kanban', $board->cmid, 0, false, MUST_EXIST);
        $record = $DB->get_record('kanban', ['id' => $board->id], '*', MUST_EXIST);
        $settings = ['registration' => 0, 'due' => 2000000000, 'close' => 2000100000,
            'extensions' => [10 => ['due' => 2000050000]]];
        $info = kanban_activity_info_context($record, $cm, $settings, 10, []);
        $this->assertStringContainsString('https://example.org/', $info['intro']);
        $this->assertSame('brief.txt', $info['activityfiles'][0]['name']);
        $this->assertStringContainsString('activityfiles', $info['activityfiles'][0]['url']);
        $this->assertFalse($info['infoextended']);
        $this->assertSame([userdate(2000000000), userdate(2000100000)], array_column($info['infodates'], 'date'));
        $this->assertTrue($info['caneditinfo']);
        $this->assertSame($data->intro, $DB->get_field('kanban', 'intro', ['id' => $board->id]));
        $data->activityfiles = file_get_unused_draft_itemid();
        kanban_update_instance($data);
        $this->assertFalse($fs->file_exists($context->id, 'mod_kanban', 'activityfiles', 0, '/', 'brief.txt'));
    }
}
