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

defined('MOODLE_INTERNAL') || die();

/**
 * Floating Kanban overview widget for the site home and user Dashboard.
 *
 * @package    block_buttonkb
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_buttonkb extends block_base {
    /**
     * Initialise the block title.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_buttonkb');
    }

    /**
     * The floating widget has its own heading.
     *
     * @return bool
     */
    public function hide_header() {
        return true;
    }

    /**
     * Only one copy of the widget is required on each page.
     *
     * @return bool
     */
    public function instance_allow_multiple() {
        return false;
    }

    /**
     * Restrict placement to the site home and personal pages.
     *
     * @return array
     */
    public function applicable_formats() {
        return [
            'my' => true,
            'site-index' => true,
        ];
    }

    /**
     * Return the current user's Kanban summary widget.
     *
     * @return stdClass
     */
    public function get_content() {
        global $CFG, $OUTPUT, $USER;

        if (isset($this->content)) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        if (isguestuser() || empty($USER->id)) {
            return $this->content;
        }

        $courses = enrol_get_users_courses($USER->id, true, 'id, fullname', 'fullname ASC');
        $courseids = array_keys($courses);
        if (!class_exists(\mod_kanban\local\contribution\ledger::class)) {
            return $this->content;
        }
        require_once($CFG->dirroot . '/mod/kanban/lib.php');
        [$assignmentcount, $tasks, $deadlines] = $this->personal_work($courses);

        $widgetid = 'buttonkb-' . (int)$this->instance->id;
        $this->page->requires->js_call_amd('block_buttonkb/button', 'init', [$widgetid]);

        $calendarimage = html_writer::empty_tag('img', [
            'src' => $OUTPUT->image_url('calendar', 'block_buttonkb')->out(false),
            'class' => 'buttonkb-calendar-icon',
            'alt' => '',
            'aria-hidden' => 'true',
        ]);
        $button = html_writer::tag(
            'button',
            $calendarimage,
            [
                'type' => 'button',
                'class' => 'buttonkb-trigger',
                'aria-expanded' => 'false',
                'aria-controls' => $widgetid . '-panel',
                'aria-label' => get_string('open_widget', 'block_buttonkb'),
            ]
        );

        $this->content->text = html_writer::div(
            $button . $this->render_panel($widgetid, $assignmentcount, count($courseids), $deadlines, $tasks),
            'buttonkb-widget',
            ['id' => $widgetid]
        );
        return $this->content;
    }

    /** Resolve each activity in the current user's course, capability and grouping context. */
    private function personal_work(array $courses): array {
        global $DB, $USER;
        $count = 0;
        $tasks = '';
        $deadlines = [];
        foreach ($courses as $course) {
            $info = get_fast_modinfo($course->id);
            foreach ($info->get_instances_of('kanban') as $cm) {
                $context = context_module::instance($cm->id);
                if (!$cm->uservisible || !has_capability('mod/kanban:view', $context) ||
                        !has_capability('mod/kanban:updateprogress', $context) ||
                        has_capability('mod/kanban:viewdashboard', $context)) {
                    continue;
                }
                $board = $DB->get_record('kanban', ['id' => $cm->instance, 'course' => $course->id]);
                if (!$board) {
                    continue;
                }
                $data = \mod_kanban\local\contribution\ledger::load($cm, $board, 0, true, false, true);
                if (!$data['groups']) {
                    continue;
                }
                $linked = kanban_get_linked_assignment_info($board);
                if (!empty($linked['cmid']) && $linked['duedate'] > time() &&
                        $info->get_cm($linked['cmid'])->uservisible &&
                        has_capability('mod/assign:view', context_module::instance($linked['cmid']))) {
                    $deadlines[$linked['cmid']] = [
                        'url' => $linked['url'], 'coursename' => format_string($course->fullname),
                        'assignmentname' => $linked['name'], 'duedate' => $linked['duedate'],
                        'remaining' => format_time($linked['duedate'] - time()),
                    ];
                }
                foreach ($data['groups'] as $gid => $group) {
                    $stat = $data['stats'][$gid][$USER->id] ?? [];
                    $count += $stat['count'] ?? 0;
                    $mine = $queue = '';
                    foreach ($data['rows'] as $row) {
                        if ($row['gid'] !== $gid || $row['done']) {
                            continue;
                        }
                        $label = $row['status'];
                        if ($row['urgency']) {
                            $label .= ' · ' . get_string('g4' . $row['urgency'], 'mod_kanban');
                        }
                        if ($row['due']) {
                            $label .= ' · ' . userdate($row['due']);
                        }
                        $item = html_writer::tag('li', html_writer::link($row['url'], s($row['title'])) .
                            html_writer::div(s($label), 'small'));
                        if ($row['queue']) {
                            $queue .= $item;
                        } else {
                            $mine .= $item;
                        }
                    }
                    if (!$stat && !$queue) {
                        continue;
                    }
                    $path = !empty($board->contrib_show_students) ? 'report' : 'view';
                    $link = new moodle_url('/mod/kanban/' . $path . '.php', ['id' => $cm->id, 'group' => $gid]);
                    $heading = format_string($course->fullname) . ' · ' . format_string($board->name) . ' · ' . $group;
                    $tasks .= html_writer::tag('h3', html_writer::link($link, $heading), ['class' => 'h6 mt-3']);
                    if ($stat) {
                        $tasks .= html_writer::div(get_string('g4completion', 'mod_kanban') . ' · ' .
                            $stat['done'] . '/' . $stat['count'] . ' (' . $stat['completion'] . '%)');
                    }
                    if ($mine) {
                        $tasks .= html_writer::tag('ul', $mine);
                    }
                    if ($queue) {
                        $tasks .= html_writer::tag('strong', get_string('g4reviewer', 'mod_kanban')) .
                            html_writer::tag('ul', $queue);
                    }
                }
            }
        }
        usort($deadlines, static fn($a, $b) => $a['duedate'] <=> $b['duedate']);
        return [$count, $tasks, array_slice($deadlines, 0, 3)];
    }

    /**
     * Render the accessible widget panel.
     *
     * @param string $widgetid Widget ID.
     * @param int $assignmentcount User's Kanban card count.
     * @param int $coursecount User's enrolled course count.
     * @param array $deadlines Upcoming deadlines.
     * @return string
     */
    private function render_panel($widgetid, $assignmentcount, $coursecount, array $deadlines, string $tasks) {
        $stats = html_writer::div(
            html_writer::tag('span', get_string('total_assignments', 'block_buttonkb'), ['class' => 'buttonkb-stat-label']) .
            html_writer::tag('strong', (string)$assignmentcount, ['class' => 'buttonkb-stat-value']),
            'buttonkb-stat'
        );
        $stats .= html_writer::div(
            html_writer::tag('span', get_string('joined_courses', 'block_buttonkb'), ['class' => 'buttonkb-stat-label']) .
            html_writer::tag('strong', (string)$coursecount, ['class' => 'buttonkb-stat-value']),
            'buttonkb-stat'
        );

        $items = '';
        foreach ($deadlines as $deadline) {
            $courseurl = $deadline['url'];
            $name = html_writer::tag('span', $deadline['coursename'], ['class' => 'buttonkb-course-name']);
            $assignment = html_writer::tag('span', $deadline['assignmentname'], ['class' => 'buttonkb-assignment-name']);
            $remaining = html_writer::tag(
                'span',
                get_string('time_remaining', 'block_buttonkb', $deadline['remaining']),
                ['class' => 'buttonkb-time-remaining']
            );
            $items .= html_writer::tag(
                'li',
                html_writer::link($courseurl, $name . $assignment) . $remaining,
                ['class' => 'buttonkb-deadline-item']
            );
        }

        if ($items === '') {
            $items = html_writer::tag('li', get_string('no_upcoming_deadlines', 'block_buttonkb'), [
                'class' => 'buttonkb-empty',
            ]);
        }
        $deadlinecontent = html_writer::tag('ul', $items, ['class' => 'buttonkb-deadline-list']);

        $closebutton = html_writer::tag('button', get_string('close_widget', 'block_buttonkb'), [
            'type' => 'button',
            'class' => 'buttonkb-close',
            'aria-label' => get_string('close_widget', 'block_buttonkb'),
        ]);
        $header = html_writer::tag(
            'div',
            html_writer::tag(
                'h2',
                get_string('widget_title', 'block_buttonkb'),
                [
                    'id' => $widgetid . '-title',
                    'class' => 'buttonkb-title',
                ]
            ) . $closebutton,
            ['class' => 'buttonkb-panel-header']
        );
        $coursebutton = html_writer::link(
            new moodle_url('/my/courses.php'),
            get_string('view_all_courses', 'block_buttonkb'),
            ['class' => 'buttonkb-courses-link']
        );

        return html_writer::tag(
            'section',
            $header .
                html_writer::div($stats, 'buttonkb-stats') .
                html_writer::start_div('buttonkb-scroll') . html_writer::div($tasks, 'px-3') .
                html_writer::tag(
                    'h3',
                    get_string('nearest_deadlines', 'block_buttonkb'),
                    [
                        'class' => 'buttonkb-section-title',
                    ]
                ) .
                $deadlinecontent . html_writer::end_div() .
                html_writer::div($coursebutton, 'buttonkb-panel-footer'),
            [
                'id' => $widgetid . '-panel',
                'class' => 'buttonkb-panel',
                'role' => 'dialog',
                'aria-modal' => 'false',
                'aria-labelledby' => $widgetid . '-title',
                'hidden' => 'hidden',
            ]
        );
    }
}
