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
 * Derive the setup checklist from the same visible cards and recipients as the board.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class setup_guide {
    /**
     * Prepare setup steps applicable to the current viewer.
     *
     * @param \stdClass $cm
     * @param \stdClass $course
     * @param int $group
     * @param array $view
     * @param array $batch
     * @param array|null $picker
     * @param array $settings
     */
    public static function build($cm, $course, int $group, array $view, array $batch, ?array $picker, array $settings): array {
        global $USER;
        $context = \context_module::instance($cm->id);
        $grouped = (bool)groups_get_activity_groupmode($cm);
        if (!has_capability('mod/kanban:managecards', $context)) {
            if (
                !$grouped || $group || !has_capability('mod/kanban:updateprogress', $context) ||
                    board_groups::visible($cm, $USER->id)
            ) {
                return [];
            }
            $closed = !empty($view['boardlocked']) ||
                ($settings['registration'] && time() >= $settings['registration']);
            return ['student' => true, 'registration' => $settings['registration'] ? userdate($settings['registration']) : '',
                'advice' => get_string($closed ? 'setupclosed' : 'setupstudent', 'mod_kanban')];
        }

        $targets = $picker['targets'] ?? [];
        if ($group) {
            $targets = array_filter($targets, static fn($item) => (int)$item['id'] === $group);
        }
        $hasgroup = !empty($targets);
        $haspeople = $grouped ? array_sum(array_column($targets, 'count')) > 0 : !empty($view['assignee_members']);
        $leader = $grouped ? $hasgroup && !in_array(0, array_column($targets, 'leader'), true)
            : (bool)task_policy::leader($cm, (object)['groupid' => 0]);
        $assigned = false;
        foreach ($batch['cards'] as $card) {
            if (
                $card->workflow_state !== 'archived' && (!$group || (int)$card->groupid === $group) &&
                    ($card->assigned_to || !empty($batch['assignees'][$card->id]))
            ) {
                $assigned = true;
                break;
            }
        }
        $create = has_capability('moodle/course:managegroups', \context_course::instance($cm->course)) &&
            $view['caneditinfo'];
        $forced = $course->groupmodeforce && (int)$course->groupmode !== SEPARATEGROUPS;
        $createurl = (new \moodle_url(
            '/mod/kanban/team.php',
            ['id' => $cm->id, 'setupcreate' => 1],
            'kb-roster'
        ))->out(false);
        $teamurl = $view['teamurl'] . '#kb-roster';
        $steps = [];
        $add = static function (
            string $key,
            string $label,
            bool $done,
            bool $optional,
            string $url = '',
            string $hint = ''
        ) use (&$steps): void {
            $steps[] = [
                'key' => $key, 'label' => get_string($label, 'mod_kanban'), 'done' => $done,
                'skip' => !$done && $optional, 'url' => $url, 'info' => $key === 'info',
                'assign' => $key === 'assign' && !$hint && !$done,
                'plain' => !$url && $key !== 'info' && ($key !== 'assign' || $hint || $done),
                'hint' => $hint ? get_string($hint, 'mod_kanban') : '',
            ];
        };
        $add(
            'info',
            'setupbrief',
            !empty($view['intro']) || !empty($view['activityfiles']),
            true,
            '',
            $view['caneditinfo'] ? '' : 'setupreadonly'
        );
        $add('dates', 'setboarddeadline', !empty($view['infodates']), true, $view['deadlineurl']);
        $add(
            'group',
            $hasgroup ? 'setupgroups' : 'teamcreate',
            $hasgroup,
            !$grouped,
            $hasgroup ? $teamurl : ($create && !$forced ? $createurl : ''),
            $hasgroup ? '' : (!$create ? 'setuppermission' : ($forced ? 'teamforcedmode' :
            (!$grouped ? 'setuppersonal' : '')))
        );
        $add(
            'leader',
            'setupleader',
            $leader,
            true,
            !$grouped || $hasgroup ? $teamurl : '',
            $leader ? '' : (!$haspeople ? 'setupmembers' : 'setuppeople')
        );
        $add('assign', 'setupassign', $assigned, false, '', $assigned ? '' :
            (!$haspeople ? 'setupmembers' : (empty($view['first_column_id']) ? 'setupcolumn' : '')));
        return ['steps' => $steps, 'expanded' => !$assigned, 'scope' => $group];
    }
}
