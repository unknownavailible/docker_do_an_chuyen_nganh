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

defined('MOODLE_INTERNAL') || die();

/**
 * Card moved event.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_moved extends \core\event\base {
    /**
     * Initialize this event.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'kanban_cards';
    }

    /**
     * Return the event name.
     */
    public static function get_name() {
        return get_string('eventcardmoved', 'mod_kanban');
    }

    /**
     * Return a description of this event.
     */
    public function get_description() {
        return "The user with id '{$this->userid}' moved the card with id '{$this->objectid}' " .
            "from column '{$this->other['fromcolumnid']}' to column '{$this->other['tocolumnid']}' " .
            "at position '{$this->other['newposition']}'.";
    }

    /**
     * Return the URL for this event.
     */
    public function get_url() {
        return new \moodle_url('/mod/kanban/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Return the object ID mapping for restore.
     */
    public static function get_objectid_mapping() {
        return ['db' => 'kanban_cards', 'restore' => 'kanban_card'];
    }
}
