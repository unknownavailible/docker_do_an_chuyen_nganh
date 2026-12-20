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

namespace mod_kanban\local\contribution;

/**
 * One set of cells for HTML, spreadsheet and PDF. Never build exports from request data.
 *
 * @package mod_kanban
 * @copyright 2026 Huynh Thanh
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_table {
    /** Available report filters. */
    public const FILTERS = ['all', 'open', 'done', 'soon', 'late', 'waiting', 'revision', 'reviewer'];

    /**
     * Resolve the translated label for a report column.
     *
     * @param string $key
     */
    public static function label(string $key): string {
        return get_string('g4' . $key, 'mod_kanban');
    }

    /**
     * Format a percentage or indicate unavailable data.
     *
     * @param float|null $number
     */
    public static function percentage(?float $number): string {
        return $number === null ? self::label('empty') : $number . '%';
    }

    /**
     * Build the filtered contribution report sections.
     *
     * @param array $data
     * @param int $person
     * @param string $filter
     * @param bool $personal
     */
    public static function build(array $data, int $person, string $filter, bool $personal): array {
        global $USER;
        if (!in_array($filter, self::FILTERS, true)) {
            throw new \invalid_parameter_exception('Invalid report filter');
        }
        $rows = $summary = $adjustments = $selected = $included = [];
        $names = $data['names'];
        foreach ($data['rows'] as $row) {
            if (($person && $row['uid'] !== $person) || !ledger::matches($row, $filter)) {
                continue;
            }
            $selected[$row['cardid']] = true;
            $included[$row['gid']][$row['uid']] = true;
            $timing = !$row['sent'] || !$row['due'] ? '—' :
                get_string($row['sent'] <= $row['due'] ? 'finalontime' : 'finallate', 'mod_kanban');
            $rows[] = ['url' => $row['url'], 'cells' => [
                $row['group'], $row['name'], $row['title'], $row['status'],
                $row['weight'] ?: '—', $row['due'] ? userdate($row['due']) : '—',
                $row['sent'] ? userdate($row['sent']) : '—', $timing, $row['returns'],
                $row['quality'] ?: '—', $row['feedback'] ?: '—', $row['files'] ?: '—', $row['changes'] ?: '—',
            ]];
        }
        foreach ($data['stats'] as $gid => $members) {
            foreach ($members as $uid => $stat) {
                if (($person && $uid !== $person) || ($filter !== 'all' && empty($included[$gid][$uid]))) {
                    continue;
                }
                $summary[] = ['cells' => [
                    $data['groups'][$gid], $names[$uid] ?? get_string('deleteduser', 'mod_kanban'), $stat['earned'],
                    self::percentage($stat['share']), $stat['done'] . '/' . $stat['count'],
                    self::percentage($stat['completion']),
                    $stat['timed'] ? $stat['ontime'] . '/' . $stat['timed'] : '—', $stat['returns'],
                ]];
            }
        }
        foreach ($data['history'] as $entry) {
            if (
                $personal || ($person && $person !== (int)$entry->userid) ||
                    ($filter !== 'all' && !isset($selected[$entry->cardid]))
            ) {
                continue;
            }
            $card = $data['cards'][$entry->cardid];
            $unknown = get_string('deleteduser', 'mod_kanban');
            $adjustments[] = ['cells' => [
                $data['groups'][$card->groupid], $names[$entry->userid] ?? $unknown, $card->title,
                $entry->before === null ? '—' : (float)$entry->before . '%', (float)$entry->percent . '%',
                $entry->note, $names[$entry->setby] ?? $unknown, userdate($entry->timecreated),
            ]];
        }
        $sections = [
            ['summary', ['group', 'person', 'earned', 'share', 'donecount', 'completion', 'ontime', 'returns'], $summary],
            ['evidence', ['group', 'person', 'work', 'status', 'weight', 'due', 'sent', 'ontime', 'returns',
                'quality', 'feedback', 'files', 'changes'], $rows],
        ];
        if (!$personal) {
            $sections[] = ['audit', ['group', 'person', 'work', 'before', 'after', 'reason', 'by', 'when'], $adjustments];
        }
        return array_map(static fn($section) => [
            'title' => self::label($section[0]),
            'columns' => array_map([self::class, 'label'], $section[1]), 'rows' => $section[2],
        ], $sections);
    }
}
