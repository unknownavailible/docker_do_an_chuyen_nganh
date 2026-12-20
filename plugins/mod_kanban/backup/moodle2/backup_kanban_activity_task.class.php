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
 * Backup kanban activity task class implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/kanban/backup/moodle2/backup_kanban_stepslib.php');

/**
 * Backup task for the Kanban activity.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_kanban_activity_task extends backup_activity_task {
    /**
     * Define settings for the backup task.
     */
    protected function define_my_settings() {
    }

    /**
     * Add the Kanban activity structure step.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_kanban_activity_structure_step('kanban_structure', 'kanban.xml'));
    }

    /**
     * Encode links in backed-up content.
     *
     * @param string $content
     */
    public static function encode_content_links($content) {
        global $CFG;

        $base = preg_quote($CFG->wwwroot . '/mod/kanban', '#');
        return preg_replace("#($base)/view\.php\?id=(\d+)#", '$1/view.php?id=$2', $content);
    }
}
