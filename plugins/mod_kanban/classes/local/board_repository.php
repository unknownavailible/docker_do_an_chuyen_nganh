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
 * Batch repository for Kanban board and dashboard data (eliminates N+1 queries).
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class board_repository {
    /**
     * Load all cards for a Kanban activity (optionally filtered by group) with batched metadata.
     *
     * @param int $kanbanid Kanban ID.
     * @param \context_module $context Module context.
     * @param int $groupid Optional selected group ID (0 = no specific selection).
     * @param array|null $allowedgroupids Optional visible group IDs; null means all groups.
     * @return array{cards: array, assignees: array, commentcounts: array, attachmentcounts: array, users: array, groups: array}
     */
    public static function load_board_batch(
        int $kanbanid,
        \context_module $context,
        int $groupid = 0,
        ?array $allowedgroupids = null
    ): array {
        global $DB;

        $params = ['kanbanid' => $kanbanid];
        if ($groupid > 0) {
            $params['groupid'] = $groupid;
            $cards = $DB->get_records_select(
                'kanban_cards',
                'kanbanid = :kanbanid AND groupid = :groupid',
                $params,
                'pinned DESC, sortorder ASC, id ASC'
            );
        } else if ($allowedgroupids !== null) {
            $groupids = array_values(array_unique(array_map('intval', $allowedgroupids)));
            if ($groupids) {
                [$groupsql, $groupparams] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, 'boardgroup');
                $cards = $DB->get_records_select(
                    'kanban_cards',
                    'kanbanid = :kanbanid AND (groupid = 0 OR groupid ' . $groupsql . ')',
                    array_merge($params, $groupparams),
                    'pinned DESC, sortorder ASC, id ASC'
                );
            } else {
                $cards = $DB->get_records(
                    'kanban_cards',
                    ['kanbanid' => $kanbanid, 'groupid' => 0],
                    'pinned DESC, sortorder ASC, id ASC'
                );
            }
        } else {
            $cards = $DB->get_records('kanban_cards', $params, 'pinned DESC, sortorder ASC, id ASC');
        }
        if (empty($cards)) {
            return [
                'cards' => [],
                'assignees' => [],
                'commentcounts' => [],
                'attachmentcounts' => [],
                'covers' => [],
                'users' => [],
                'groups' => [],
            ];
        }

        $cardids = array_keys($cards);
        [$insql, $inparams] = $DB->get_in_or_equal($cardids, SQL_PARAMS_NAMED, 'card');

        // 1. Batch assignees.
        $assignees = [];
        $userids = [];
        $assigneerecords = $DB->get_records_select('kanban_card_assignees', "cardid $insql", $inparams, 'id ASC');
        foreach ($assigneerecords as $rec) {
            $cid = (int)$rec->cardid;
            $uid = (int)$rec->userid;
            $assignees[$cid][] = $uid;
            $userids[$uid] = true;
        }

        foreach ($cards as $card) {
            if (!empty($card->creatorid)) {
                $userids[(int)$card->creatorid] = true;
            }
            if (!empty($card->group_leaderid) && (int)$card->group_leaderid > 0) {
                $userids[(int)$card->group_leaderid] = true;
            }
        }

        // 2. Batch comment counts.
        $commentcounts = [];
        if ($DB->get_manager()->table_exists('kanban_card_comments')) {
            $rows = $DB->get_records_sql(
                "SELECT cardid, COUNT(id) AS cnt FROM {kanban_card_comments} WHERE cardid $insql GROUP BY cardid",
                $inparams
            );
            foreach ($rows as $row) {
                $commentcounts[(int)$row->cardid] = (int)$row->cnt;
            }
        }

        // 3. Batch attachment counts (card_attachments + submission_files).
        $attachmentcounts = [];
        $filerows = $DB->get_records_sql(
            "SELECT itemid, COUNT(id) AS cnt
               FROM {files}
              WHERE contextid = :contextid
                AND component = :component
                AND filearea IN ('card_attachments', 'submission_files')
                AND filename <> '.'
                AND itemid $insql
           GROUP BY itemid",
            array_merge($inparams, ['contextid' => $context->id, 'component' => 'mod_kanban'])
        );
        foreach ($filerows as $row) {
            $attachmentcounts[(int)$row->itemid] = (int)$row->cnt;
        }

        // Only explicitly selected submission images can appear on visible cards.
        $covers = [];
        $images = $DB->get_records_sql(
            "SELECT id, itemid, filearea, filepath, filename FROM {files}
              WHERE contextid = :contextid AND component = 'mod_kanban'
                AND filearea IN ('card_attachments', 'submission_files') AND itemid $insql
                AND mimetype IN ('image/jpeg', 'image/png', 'image/webp')
           ORDER BY id",
            array_merge($inparams, ['contextid' => $context->id])
        );
        foreach ($images as $image) {
            if (!kanban_cover_matches($cards[$image->itemid], $image->filearea, $image->filepath, $image->filename)) {
                continue;
            }
            $covers[$image->itemid] ??= \moodle_url::make_pluginfile_url(
                $context->id,
                'mod_kanban',
                $image->filearea,
                $image->itemid,
                $image->filepath,
                $image->filename
            )->out(false);
        }

        // 4. Batch users.
        $users = [];
        if (!empty($userids)) {
            [$uinsql, $uinparams] = $DB->get_in_or_equal(array_keys($userids), SQL_PARAMS_NAMED, 'usr');
            $users = $DB->get_records_select(
                'user',
                "id $uinsql",
                $uinparams,
                '',
                implode(',', \core_user\fields::for_userpic()->get_required_fields())
            );
        }

        // 5. Batch groups.
        $groupids = [];
        foreach ($cards as $card) {
            if (!empty($card->groupid)) {
                $groupids[(int)$card->groupid] = true;
            }
        }
        $groups = [];
        if (!empty($groupids)) {
            [$ginsql, $ginparams] = $DB->get_in_or_equal(array_keys($groupids), SQL_PARAMS_NAMED, 'grp');
            $groups = $DB->get_records_select('groups', "id $ginsql", $ginparams, '', 'id, name');
        }

        return [
            'cards' => $cards,
            'assignees' => $assignees,
            'commentcounts' => $commentcounts,
            'attachmentcounts' => $attachmentcounts,
            'covers' => $covers,
            'users' => $users,
            'groups' => $groups,
        ];
    }
}
