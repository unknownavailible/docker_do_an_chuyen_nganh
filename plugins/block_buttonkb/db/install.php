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
 * Install implementation for the block_buttonkb plugin.
 *
 * @package    block_buttonkb
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
defined('MOODLE_INTERNAL') || die();

/**
 * Add the button widget to the site front page and user dashboards.
 *
 * @return void
 */
function xmldb_block_buttonkb_install() {
    global $DB;

    $systemcontext = context_system::instance();
    if (
        !$DB->record_exists('block_instances', [
            'blockname' => 'buttonkb',
            'parentcontextid' => $systemcontext->id,
            'pagetypepattern' => 'site-index',
            'subpagepattern' => null,
        ])
    ) {
        $page = new moodle_page();
        $page->set_context($systemcontext);
        $page->blocks->add_region(BLOCK_POS_RIGHT);
        $page->blocks->add_block('buttonkb', BLOCK_POS_RIGHT, 0, false, 'site-index');
    }

    $defaultmypage = $DB->get_record('my_pages', [
        'userid' => null,
        'name' => '__default',
        'private' => 1,
    ]);
    $subpagepattern = $defaultmypage ? $defaultmypage->id : null;
    if (
        !$DB->record_exists('block_instances', [
            'blockname' => 'buttonkb',
            'parentcontextid' => $systemcontext->id,
            'pagetypepattern' => 'my-index',
            'subpagepattern' => $subpagepattern,
        ])
    ) {
        $page = new moodle_page();
        $page->set_context($systemcontext);
        $page->blocks->add_region(BLOCK_POS_RIGHT);
        $page->blocks->add_block('buttonkb', BLOCK_POS_RIGHT, 0, false, 'my-index', $subpagepattern);
    }

    $sql = "SELECT MIN(id) AS id, parentcontextid, subpagepattern
              FROM {block_instances}
             WHERE pagetypepattern = :pagetype
               AND blockname <> :blockname
               AND parentcontextid <> :systemcontext
          GROUP BY parentcontextid, subpagepattern";
    $existinginstances = $DB->get_records_sql($sql, [
        'pagetype' => 'my-index',
        'blockname' => 'buttonkb',
        'systemcontext' => $systemcontext->id,
    ]);
    $now = time();

    foreach ($existinginstances as $existinginstance) {
        if (
            $DB->record_exists('block_instances', [
                'blockname' => 'buttonkb',
                'parentcontextid' => $existinginstance->parentcontextid,
                'pagetypepattern' => 'my-index',
                'subpagepattern' => $existinginstance->subpagepattern,
            ])
        ) {
            continue;
        }

        $DB->insert_record('block_instances', (object)[
            'blockname' => 'buttonkb',
            'parentcontextid' => $existinginstance->parentcontextid,
            'showinsubcontexts' => 0,
            'pagetypepattern' => 'my-index',
            'subpagepattern' => $existinginstance->subpagepattern,
            'defaultregion' => BLOCK_POS_RIGHT,
            'defaultweight' => 0,
            'configdata' => '',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }
}
