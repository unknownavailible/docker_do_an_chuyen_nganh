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
 * Services implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_kanban_create_column' => [
        'classname' => 'mod_kanban\\external\\column_api',
        'methodname' => 'create_column',
        'description' => 'Tạo cột Kanban',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_kanban_update_column' => [
        'classname' => 'mod_kanban\\external\\column_api',
        'methodname' => 'update_column',
        'description' => 'Cập nhật cột Kanban',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_kanban_delete_column' => [
        'classname' => 'mod_kanban\\external\\column_api',
        'methodname' => 'delete_column',
        'description' => 'Xóa cột Kanban',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_kanban_reorder_columns' => [
        'classname' => 'mod_kanban\\external\\column_api',
        'methodname' => 'reorder_columns',
        'description' => 'Sắp xếp cột Kanban',
        'type' => 'write',
        'ajax' => true,
    ],
    // 1. Service di chuyển thẻ khi kéo thả
    'mod_kanban_move_card' => [
        'classname'   => 'mod_kanban\external\card_api',
        'methodname'  => 'move_card',
        'description' => 'Di chuyển thẻ sang cột khác',
        'type'        => 'write',
        'ajax'        => true,
    ],
    // 2. Service tạo thẻ công việc mới
    'mod_kanban_create_card' => [
        'classname'   => 'mod_kanban\external\card_api',
        'methodname'  => 'create_card',
        'description' => 'Tạo một thẻ công việc mới',
        'type'        => 'write',
        'ajax'        => true,
    ],
    'mod_kanban_update_card' => [
        'classname'   => 'mod_kanban\external\card_api',
        'methodname'  => 'update_card',
        'description' => 'Cập nhật thông tin một thẻ công việc',
        'type'        => 'write',
        'ajax'        => true,
    ],
    // 3. Service Xóa thẻ công việc (MỚI THÊM)
    'mod_kanban_delete_card' => [
        'classname'   => 'mod_kanban\external\card_api',
        'methodname'  => 'delete_card',
        'description' => 'Xóa một thẻ công việc',
        'type'        => 'write',
        'ajax'        => true,
    ],
    'mod_kanban_get_card_activity' => [
        'classname' => 'mod_kanban\\external\\card_api',
        'methodname' => 'get_card_activity',
        'description' => 'Lay binh luan va lich su cua the',
        'type' => 'read',
        'ajax' => true,
    ],
    'mod_kanban_add_comment' => [
        'classname' => 'mod_kanban\\external\\card_api',
        'methodname' => 'add_comment',
        'description' => 'Binh luan chung cua thanh vien tren the',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_kanban_add_teacher_comment' => [
        'classname' => 'mod_kanban\\external\\card_api',
        'methodname' => 'add_teacher_comment',
        'description' => 'Them binh luan cua giao vien vao the',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_kanban_get_card_files' => [
        'classname' => 'mod_kanban\\external\\card_api',
        'methodname' => 'get_card_files',
        'description' => 'Lấy danh sách file đính kèm của thẻ',
        'type' => 'read',
        'ajax' => true,
    ],
    'mod_kanban_delete_card_file' => [
        'classname' => 'mod_kanban\\external\\card_api',
        'methodname' => 'delete_card_file',
        'description' => 'Xóa file đính kèm khỏi thẻ',
        'type' => 'write',
        'ajax' => true,
    ],
    'mod_kanban_update_progress' => [
        'classname' => 'mod_kanban\\external\\card_api',
        'methodname' => 'update_progress',
        'description' => 'Cập nhật tiến độ và URL bài làm',
        'type' => 'write',
        'ajax' => true,
    ],
];
