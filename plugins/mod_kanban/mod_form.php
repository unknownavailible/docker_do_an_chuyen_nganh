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
 * Mod form implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Form cấu hình khi tạo/chỉnh sửa hoạt động Kanban.
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_kanban_mod_form extends moodleform_mod {
    /**
     * Định nghĩa các trường dữ liệu trên Form.
     */
    public function definition() {
        $mform = $this->_form;

        // 1. Tên bài tập Kanban
        $mform->addElement('text', 'name', get_string('kanbanname', 'mod_kanban'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        // 2. Phần mô tả / Yêu cầu đề bài (Tích hợp sẵn bộ soạn thảo rich text của Moodle)
        $this->standard_intro_elements();
        $mform->addElement('static', 'activitybriefhint', '', get_string('activitybriefhint', 'mod_kanban'));
        $mform->addElement(
            'filemanager',
            'activityfiles',
            get_string('activityfiles', 'mod_kanban'),
            null,
            ['subdirs' => false, 'maxfiles' => -1]
        );

        // 2b. Liên kết bài tập (mod_assign) trong cùng khóa học.
        $assignoptions = [0 => get_string('nolinkedassignment', 'mod_kanban')];
        $courseid = !empty($this->_course->id) ? $this->_course->id : 0;
        if ($courseid && class_exists('cm_info')) {
            try {
                $modinfo = get_fast_modinfo($courseid);
                foreach ($modinfo->get_instances_of('assign') as $cm) {
                    $assignoptions[$cm->instance] = format_string($cm->name);
                }
            } catch (Exception $e) {
                debugging('Could not load linked assignment options: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $mform->addElement('select', 'assignmentid', get_string('linkedassignment', 'mod_kanban'), $assignoptions);
        $mform->setType('assignmentid', PARAM_INT);
        $mform->setDefault('assignmentid', 0);
        $mform->addHelpButton('assignmentid', 'linkedassignment', 'mod_kanban');

        $submissionpolicyoptions = [
            'leader' => get_string('finalsubmission_leader', 'mod_kanban'),
            'members' => get_string('finalsubmission_members', 'mod_kanban'),
        ];
        $mform->addElement(
            'select',
            'finalsubmissionpolicy',
            get_string('finalsubmission_policy', 'mod_kanban'),
            $submissionpolicyoptions
        );
        $mform->setType('finalsubmissionpolicy', PARAM_ALPHA);
        $mform->setDefault('finalsubmissionpolicy', 'leader');
        $mform->addElement('advcheckbox', 'sharedwork', get_string('sharedwork', 'mod_kanban'));
        $mform->setDefault('sharedwork', 0);
        $mform->addHelpButton('finalsubmissionpolicy', 'finalsubmission_policy', 'mod_kanban');

        // 3. Các cài đặt chung của Moodle (Nhóm sinh viên, Ẩn/Hiện, Điều kiện hoàn thành...)
        $this->standard_coursemodule_elements();

        // 4. Nút bấm Lưu và Hủy
        $this->add_action_buttons();
    }

    /**
     * Prepare activity settings and files for editing.
     *
     * @param array $defaultvalues
     */
    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        $draftid = file_get_submitted_draft_itemid('activityfiles');
        file_prepare_draft_area($draftid, $this->context->id, 'mod_kanban', 'activityfiles', 0);
        $defaultvalues['activityfiles'] = $draftid;
    }
}
