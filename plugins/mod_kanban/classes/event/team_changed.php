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

namespace mod_kanban\event;

/**
 * Team membership changed event.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class team_changed extends \core\event\base {
    /**
     * Record board-specific role changes in Moodle's configured log stores.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'kanban';
    }

    /**
     * Event name for Moodle reports.
     */
    public static function get_name() {
        return get_string('tdrolechange', 'mod_kanban');
    }

    /**
     * Describe the actor and the affected group.
     */
    public function get_description() {
        return "User {$this->userid} updated team {$this->other['groupid']} on board {$this->objectid}.";
    }

    /**
     * Restore the board reference.
     */
    public static function get_objectid_mapping() {
        return ['db' => 'kanban', 'restore' => 'kanban'];
    }

    /**
     * Restore the group reference.
     */
    public static function get_other_mapping() {
        return ['groupid' => ['db' => 'groups', 'restore' => 'group']];
    }
}
