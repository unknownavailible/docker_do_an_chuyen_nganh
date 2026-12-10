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
 * Version implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'mod_kanban';     // Tên định danh chuẩn của plugin (bắt buộc bắt đầu bằng mod_).
$plugin->version   = 2026120801;       // Ngày phát triển dạng YYYYMMDDXX.
$plugin->requires  = 2022112800;       // Yêu cầu Moodle 4.1 trở lên.
$plugin->maturity  = MATURITY_ALPHA;   // Trạng thái phát triển (ALPHA, BETA, STABLE).
$plugin->release   = 'v0.1.0';         // Tên phiên bản hiển thị.
