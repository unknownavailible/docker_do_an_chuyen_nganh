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
 * Official destination, review gate and receipts shared by the page and upload endpoint.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class final_work {
    /**
     * Legacy cards keep their approval requirement. Internal work cannot block delivery.
     *
     * @param \stdClass $board
     * @param int $group
     * @param array $settings
     * @param int $now
     */
    public static function gate($board, int $group, array $settings, int $now): array {
        global $DB;
        $dates = project_schedule::dates($settings, $group);
        $cards = $DB->get_records('kanban_cards', ['kanbanid' => $board->id, 'groupid' => $group], 'id ASC');
        $types = task_type::for_cards(array_keys($cards));
        $items = [];
        $required = [];
        $blocked = false;
        foreach ($cards as $card) {
            if ($types[$card->id] === task_type::INTERNAL || $card->workflow_state === 'archived') {
                continue;
            }
            $required[$card->id] = [(int)$card->revisioncount, (int)$card->submittedtime];
            if ($card->workflow_state === 'completed') {
                continue;
            }
            $review = $card->workflow_state === 'review';
            $waiting = $review && $settings['pending'] && $card->submittedtime > 0 &&
                (!$dates['due'] || $card->submittedtime <= $dates['due']) && kanban_ready_for_review($card->id);
            $blocked = $blocked || !$waiting;
            $items[] = ['id' => (int)$card->id, 'title' => format_string($card->title),
                'owner' => $review ? 'finalteacher' : 'finalteam', 'waiting' => $waiting];
        }
        $closed = $dates['close'] && $now >= $dates['close'];
        $late = $dates['due'] && $now > $dates['due'];
        $ready = $required && !$blocked;
        return $dates + [
            'required' => $required, 'items' => $items, 'pending' => $ready && $items,
            'late' => $late, 'closed' => $closed, 'ready' => $ready,
            'allowed' => $ready && !$settings['assignment'] && !$closed && (!$late || $settings['late']),
        ];
    }

    /**
     * Approval can settle a waiting receipt without changing its timestamp.
     *
     * @param array $gate
     * @param array $latest
     * @param bool $hasfiles
     */
    public static function status(array $gate, array $latest, bool $hasfiles): string {
        if (!$hasfiles) {
            return 'final_group_pending';
        }
        if (empty($latest['required'])) {
            return 'finallegacy';
        }
        if (!$gate['ready'] || $latest['required'] !== $gate['required']) {
            return 'finalneedsupdate';
        }
        return $gate['pending'] ? 'finalpending' : 'finalconfirmed';
    }

    /**
     * No record is created in Assignment. Check the effective group and the actual latest attempt.
     *
     * @param \stdClass $board
     * @param \stdClass $cm
     * @param int $group
     * @param array $gate
     */
    public static function destination($board, $cm, int $group, array $gate): array {
        global $DB, $USER, $CFG;
        $invalid = ['issue' => 'assignmismatch'];
        $record = $DB->get_record('assign', ['id' => (int)$board->assignmentid, 'course' => $cm->course]);
        if (!$record) {
            return $invalid;
        }
        $link = get_coursemodule_from_instance('assign', $record->id, $cm->course, false, IGNORE_MISSING);
        if (!$link) {
            return $invalid;
        }
        $module = get_fast_modinfo($cm->course)->get_cm($link->id);
        $context = \context_module::instance($link->id);
        if (!$module->uservisible || !has_capability('mod/assign:view', $context)) {
            return ['issue' => 'assignunavailable'];
        }
        $teacher = has_capability('mod/kanban:managecards', \context_module::instance($cm->id));
        if (
            !$group || !$record->teamsubmission || (int)$record->teamsubmissiongroupingid !== (int)$cm->groupingid ||
                ($module->groupingid && (int)$module->groupingid !== (int)$cm->groupingid)
        ) {
            return $invalid;
        }
        if ($teacher) {
            if (
                !has_capability('mod/assign:grade', $context) ||
                    (!empty($record->blindmarking) && !has_capability('mod/assign:viewblinddetails', $context)) ||
                    (!has_capability('moodle/site:accessallgroups', $context) && !groups_is_member($group, $USER->id))
            ) {
                return ['issue' => 'assignunavailable'];
            }
        } else {
            if (!is_enrolled($context, $USER, 'mod/assign:submit', true) || !groups_is_member($group, $USER->id)) {
                return ['issue' => 'assignunavailable'];
            }
            require_once($CFG->dirroot . '/mod/assign/locallib.php');
            $assign = new \assign($context, $module, get_course($cm->course));
            $actual = $assign->get_submission_group($USER->id);
            if (!$actual || (int)$actual->id !== $group) {
                return $invalid;
            }
            $record = clone $assign->get_instance();
            $extension = (int)$DB->get_field('assign_user_flags', 'extensionduedate', [
                'assignment' => $record->id, 'userid' => $USER->id,
            ]);
            if ($extension) {
                $record->duedate = max($extension, $record->duedate);
                if ($record->cutoffdate) {
                    $record->cutoffdate = max($extension, $record->cutoffdate);
                }
            }
        }
        $submission = $DB->get_record('assign_submission', [
            'assignment' => $record->id, 'groupid' => $group, 'userid' => 0, 'latest' => 1,
        ]);
        $sent = $submission && $submission->status === 'submitted';
        $mismatch = $gate['due'] !== (int)$record->duedate || $gate['close'] !== (int)$record->cutoffdate;
        return [
            'url' => (new \moodle_url('/mod/assign/view.php', ['id' => $link->id]))->out(false),
            'issue' => $mismatch ? 'assigndates' : '',
            'status' => $sent ? 'assignconfirmed' : 'assignunconfirmed',
            'when' => $sent ? userdate($submission->timemodified) : '',
            'due' => $record->duedate ? userdate($record->duedate) : '',
            'cutoff' => $record->cutoffdate ? userdate($record->cutoffdate) : '',
        ];
    }

    /**
     * Validate content in addition to the untrusted browser extension.
     *
     * @param string $name
     * @param string $path
     */
    public static function valid_file(string $name, string $path): bool {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $head = file_get_contents($path, false, null, 0, 8192);
        if ($head === false || $head === '') {
            return false;
        }
        if ($ext === 'pdf') {
            return preg_match('/^%PDF-\d\.\d/', $head) &&
                strpos(file_get_contents($path, false, null, max(0, filesize($path) - 1024)), '%%EOF') !== false;
        }
        if ($ext === 'csv') {
            return strpos($head, "\0") === false && !preg_match('/^\s*<(?:\?|!|html|script)/i', $head);
        }
        if (in_array($ext, ['doc', 'ppt', 'xls'], true)) {
            return str_starts_with($head, "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1");
        }
        if ($ext === 'rar') {
            return str_starts_with($head, "Rar!\x1a\x07");
        }
        $parts = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'];
        if ($ext === 'zip' || isset($parts[$ext])) {
            if (!class_exists(\ZipArchive::class)) {
                return false;
            }
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) {
                return false;
            }
            $valid = $ext === 'zip' || ($zip->locateName('[Content_Types].xml') !== false &&
                $zip->locateName($parts[$ext]) !== false);
            $zip->close();
            return $valid;
        }
        $images = ['jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'gif' => 'gif', 'webp' => 'webp',
            'bmp' => 'bmp', 'tif' => 'tiff', 'tiff' => 'tiff'];
        return isset($images[$ext]) && (@getimagesize($path)['mime'] ?? '') === 'image/' . $images[$ext];
    }
}
