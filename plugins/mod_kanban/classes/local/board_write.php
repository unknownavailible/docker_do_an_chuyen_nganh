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
 * Scope a Moodle lock to one write, including WIP checks across different cards.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class board_write {
    /** @var \core\lock\lock Board write lock. */
    private $lock;

    /**
     * Acquire the lock for writes to this board.
     *
     * @param int $boardid
     */
    public function __construct(int $boardid) {
        $this->lock = \core\lock\lock_config::get_lock_factory('mod_kanban')->get_lock('cards:' . $boardid, 10);
        if (!$this->lock) {
            throw new \moodle_exception('error_conflict', 'mod_kanban');
        }
    }

    /**
     * Release the board write lock.
     */
    public function __destruct() {
        $this->lock->release();
    }
}
