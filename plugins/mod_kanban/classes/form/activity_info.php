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

namespace mod_kanban\form;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/formslib.php');

/**
 * Edit the board-wide description and resources without changing other settings.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_info extends \core_form\dynamic_form {
    /** @var \stdClass Cached course module. */
    private $cm;

    /**
     * Resolve the course module for this form.
     */
    private function cm() {
        return $this->cm ??= get_coursemodule_from_id('kanban', $this->optional_param('cmid', 0, PARAM_INT), 0, false, MUST_EXIST);
    }

    /**
     * Return the activity context for submission.
     */
    protected function get_context_for_dynamic_submission(): \context {
        return \context_module::instance($this->cm()->id);
    }

    /**
     * Check the permission to edit this activity.
     */
    protected function check_access_for_dynamic_submission(): void {
        $context = $this->get_context_for_dynamic_submission();
        require_capability('mod/kanban:view', $context);
        require_capability('moodle/course:manageactivities', $context);
    }

    /**
     * Return the board URL for the form.
     */
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/mod/kanban/view.php', ['id' => $this->cm()->id]);
    }

    /**
     * Define the description and file controls.
     */
    protected function definition() {
        global $CFG;
        $form = $this->_form;
        $form->addElement('hidden', 'cmid');
        $form->setType('cmid', PARAM_INT);
        $form->addElement('editor', 'introeditor', get_string('description'), null, [
            'context' => $this->get_context_for_dynamic_submission(), 'maxfiles' => -1,
            'subdirs' => true, 'noclean' => true,
        ]);
        $form->setType('introeditor', PARAM_RAW);
        if (!empty($CFG->requiremodintro)) {
            $form->addRule('introeditor', get_string('required'), 'required');
        }
        $form->addElement('static', 'activitybriefhint', '', get_string('activitybriefhint', 'mod_kanban'));
        $form->addElement(
            'filemanager',
            'activityfiles',
            get_string('activityfiles', 'mod_kanban'),
            null,
            ['subdirs' => false, 'maxfiles' => -1]
        );
    }

    /**
     * Load the current description and draft files.
     */
    public function set_data_for_dynamic_submission(): void {
        global $DB;
        $cm = $this->cm();
        $context = $this->get_context_for_dynamic_submission();
        $record = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
        $editorid = $this->optional_param('introeditor[itemid]', 0, PARAM_INT);
        $filesid = $this->optional_param('activityfiles', 0, PARAM_INT);
        $text = file_prepare_draft_area(
            $editorid,
            $context->id,
            'mod_kanban',
            'intro',
            0,
            ['subdirs' => true],
            $record->intro ?? ''
        );
        file_prepare_draft_area($filesid, $context->id, 'mod_kanban', 'activityfiles', 0);
        $this->set_data(['cmid' => $cm->id, 'activityfiles' => $filesid,
            'introeditor' => ['itemid' => $editorid, 'text' => $text, 'format' => $record->introformat]]);
    }

    /**
     * Persist the submitted activity information.
     */
    public function process_dynamic_submission() {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/kanban/lib.php');
        $this->check_access_for_dynamic_submission();
        $cm = $this->cm();
        $context = $this->get_context_for_dynamic_submission();
        $data = $this->get_data();
        $editor = $data->introeditor;
        $before = get_config('mod_kanban', 'enablenotifications') ? \mod_kanban\local\notices::brief($cm) : null;
        $transaction = $DB->start_delegated_transaction();
        $intro = file_save_draft_area_files(
            $editor['itemid'],
            $context->id,
            'mod_kanban',
            'intro',
            0,
            ['subdirs' => true],
            $editor['text']
        );
        $DB->update_record('kanban', (object)['id' => $cm->instance, 'intro' => $intro,
            'introformat' => $editor['format'], 'timemodified' => time()]);
        $data->coursemodule = $cm->id;
        kanban_save_activity_files($data);
        $transaction->allow_commit();
        rebuild_course_cache($cm->course, true);
        if ($before !== null && $before !== \mod_kanban\local\notices::brief($cm)) {
            $board = $DB->get_record('kanban', ['id' => $cm->instance], '*', MUST_EXIST);
            \mod_kanban\local\notices::board($cm, $board, 'brief');
        }
        return true;
    }
}
