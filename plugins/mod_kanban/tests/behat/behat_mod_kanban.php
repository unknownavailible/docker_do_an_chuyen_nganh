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

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Behat steps for Kanban group permissions and WIP limits.
 *
 * @package mod_kanban
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @copyright 2026 Huynh Thanh
 */
class behat_mod_kanban extends behat_base {
    /** @var stdClass */
    private $course;

    /** @var stdClass */
    private $module;

    /** @var stdClass */
    private $cm;

    /** @var array */
    private $groups = [];

    /** @var array */
    private $users = [];

    /** @var array */
    private $columns = [];

    /** @var int */
    private $cardid;

    /** @var int */
    private $cardcolumnbefore;

    /** @var int */
    private $cardcountbefore;

    /** @var array|null */
    private $lastajaxresult;

    /**
     * Create a separate-groups board fixture and log in as its student.
     *
     * @Given /^I am logged in as a student in group "(?P<groupname>[^"]*)"$/
     * @param string $groupname
     */
    public function i_am_logged_in_as_a_student_in_group(string $groupname): void {
        $this->create_fixture();
        $this->login_and_open_board($this->get_student_username($groupname));
    }

    /**
     * Check the board has the requested columns.
     *
     * @Given /^I have a kanban activity with columns "(?P<first>[^"]*)" and "(?P<second>[^"]*)"$/
     * @param string $first
     * @param string $second
     */
    public function i_have_a_kanban_activity_with_columns(string $first, string $second): void {
        $this->assert_column_title($first);
        $this->assert_column_title($second);
    }

    /**
     * Create a card for the specified group.
     *
     * @Given /^a card exists in "(?P<column>[^"]*)" for group "(?P<group>[^"]*)"$/
     * @param string $column
     * @param string $group
     */
    public function a_card_exists_in_column_for_group(string $column, string $group): void {
        $this->cardid = $this->create_card($column, $group, 'Behat Kanban card');
        $this->reload_board();
    }

    /**
     * Move the current card using the registered Moodle AJAX service.
     *
     * @When /^I move the card to "(?P<column>[^"]*)"$/
     * @param string $column
     */
    public function i_move_the_card_to_column(string $column): void {
        $this->lastajaxresult = $this->call_ajax('mod_kanban_move_card', [
            'cardid' => $this->cardid,
            'targetcolumnid' => $this->get_column_id($column),
            'cmid' => (int)$this->cm->id,
            'newposition' => 0,
        ]);
        if (empty($this->lastajaxresult['ok'])) {
            throw new ExpectationException('Kanban card move failed: ' .
                ($this->lastajaxresult['error'] ?? 'Unknown AJAX error'), $this->getSession());
        }
        $this->reload_board();
    }

    /**
     * Try moving a card across group boundaries.
     *
     * @When /^I try to move that card$/
     */
    public function i_try_to_move_that_card(): void {
        global $DB;

        $this->cardcountbefore = $DB->count_records('kanban_cards', ['kanbanid' => $this->module->id]);
        $this->lastajaxresult = $this->call_ajax('mod_kanban_move_card', [
            'cardid' => $this->cardid,
            'targetcolumnid' => $this->get_column_id('In Progress'),
            'cmid' => (int)$this->cm->id,
            'newposition' => 0,
        ]);
    }

    /**
     * Confirm the card is rendered in its destination column.
     *
     * @Then /^the card should be in the "(?P<column>[^"]*)" column$/
     * @param string $column
     */
    public function the_card_should_be_in_column(string $column): void {
        $cardid = (int)$this->cardid;
        $columnid = $this->get_column_id($column);
        $found = $this->getSession()->wait(10000, sprintf(
            "document.querySelector('.kanban-card-list[data-columnid=\"%d\"] .kanban-card[data-cardid=\"%d\"]') !== null",
            $columnid,
            $cardid
        ));
        if (!$found) {
            throw new ExpectationException("Card {$cardid} was not rendered in column {$column}.", $this->getSession());
        }
    }

    /**
     * Set WIP limit on the requested column.
     *
     * @Given /^the "(?P<column>[^"]*)" column has a WIP limit of (?P<limit>\d+)$/
     * @param string $column
     * @param int $limit
     */
    public function the_column_has_a_wip_limit(string $column, int $limit): void {
        global $DB;

        $DB->set_field('kanban_columns', 'wip_limit', $limit, ['id' => $this->get_column_id($column)]);
        $this->reload_board();
    }

    /**
     * Add the card which fills the WIP-limited column.
     *
     * @Given /^the column already contains one card$/
     */
    public function the_column_already_contains_one_card(): void {
        $this->cardid = $this->create_card('To Do', 'Group A', 'Existing WIP card');
        $this->reload_board();
    }

    /**
     * Attempt to create a second card through the external AJAX service.
     *
     * @When /^I create another card in the same column$/
     */
    public function i_create_another_card_in_the_same_column(): void {
        global $DB;

        $this->cardcountbefore = $DB->count_records('kanban_cards', ['kanbanid' => $this->module->id]);
        $this->lastajaxresult = $this->call_ajax('mod_kanban_create_card', [
            'kanbanid' => (int)$this->module->id,
            'columnid' => $this->get_column_id('To Do'),
            'cmid' => (int)$this->cm->id,
            'title' => 'Card beyond WIP limit',
            'description' => '',
            'duedate' => 0,
            'submissionurl' => '',
            'assignees' => [],
        ]);
    }

    /**
     * Assert the service rejected a request and did not add a card.
     *
     * @Then /^I should be denied access$/
     * @Then /^the server should reject the request with an error$/
     */
    public function the_last_request_should_be_rejected(): void {
        global $DB;

        if (!empty($this->lastajaxresult['ok'])) {
            throw new ExpectationException('The Kanban AJAX request unexpectedly succeeded.', $this->getSession());
        }
        $this->assert_card_still_exists();
    }

    /**
     * Prepare teacher fixture.
     *
     * @Given /^I am logged in as a teacher$/
     */
    public function i_am_logged_in_as_a_teacher(): void {
        $this->create_fixture();
        $this->login_and_open_board('kanban_teacher');
    }

    /**
     * Confirm the test board exists.
     *
     * @Given /^I create a kanban activity in the course$/
     */
    public function i_create_a_kanban_activity_in_the_course(): void {
        $this->assert_column_title('To Do');
        $this->assert_column_title('In Progress');
    }

    /**
     * Confirm the fixture groups exist.
     *
     * @Given /^I create group "(?P<first>[^"]*)" and group "(?P<second>[^"]*)"$/
     * @param string $first
     * @param string $second
     */
    public function i_create_groups(string $first, string $second): void {
        $this->get_group_id($first);
        $this->get_group_id($second);
    }

    /**
     * Confirm each student belongs to a different group.
     *
     * @Given /^I assign two students to different groups$/
     */
    public function i_assign_two_students_to_different_groups(): void {
        global $DB;

        foreach (['Group A', 'Group B'] as $groupname) {
            $groupid = $this->get_group_id($groupname);
            $userid = $this->users[$groupname];
            if (!$DB->record_exists('groups_members', ['groupid' => $groupid, 'userid' => $userid])) {
                throw new ExpectationException("The student is not assigned to {$groupname}.", $this->getSession());
            }
        }
    }

    /**
     * Create a card for the teacher's selected group.
     *
     * @When /^I add a card to group "(?P<group>[^"]*)"$/
     * @param string $group
     */
    public function i_add_a_card_to_group(string $group): void {
        $this->cardid = $this->create_card('To Do', $group, 'Teacher-created group card');
        $this->reload_board();
    }

    /**
     * Verify the group member sees the card and can move it.
     *
     * @Then /^group "(?P<group>[^"]*)" can see and move it$/
     * @param string $group
     */
    public function group_can_see_and_move_card(string $group): void {
        $this->login_and_open_board($this->get_student_username($group));
        $this->assert_card_visible(true);
        $this->i_move_the_card_to_column('In Progress');
        $this->the_card_should_be_in_column('In Progress');
    }

    /**
     * Verify a different group cannot see the card or move it.
     *
     * @Then /^group "(?P<group>[^"]*)" cannot see or operate on it$/
     * @param string $group
     */
    public function group_cannot_see_or_operate_on_card(string $group): void {
        $this->login_and_open_board($this->get_student_username($group));
        $this->assert_card_visible(false);
        $this->i_try_to_move_that_card();
        if (!empty($this->lastajaxresult['ok'])) {
            throw new ExpectationException('A user in another group moved the Kanban card.', $this->getSession());
        }
    }

    /**
     * Create a submitted card which should appear in the teacher review queue.
     *
     * @param string $group
     * @Given /^a submitted card is waiting for review in group "(?P<group>[^"]*)"$/
     */
    public function a_submitted_card_is_waiting_for_review(string $group): void {
        global $DB;

        $this->cardid = $this->create_card('In Progress', $group, 'Submission waiting for review');
        kanban_set_card_assignees($this->cardid, [$this->users[$group]]);
        $DB->set_field('kanban_cards', 'workflow_state', 'review', ['id' => $this->cardid]);
        $DB->set_field('kanban_cards', 'submittedby', $this->users[$group], ['id' => $this->cardid]);
        $DB->set_field('kanban_cards', 'submittedtime', time(), ['id' => $this->cardid]);
        $DB->set_field('kanban_cards', 'submission_url', 'https://example.test/submission', ['id' => $this->cardid]);
    }

    /**
     * SVG nodes use their own XML namespace in the browser.
     * @Then /^the Kanban burndown displays both lines$/
     */
    public function check_burndown(): void {
        $visible = $this->getSession()->evaluateScript(
            "Array.from(document.querySelectorAll('#kb-burndown svg polyline')).filter(" .
            "line => line.points.length > 1 && line.ownerSVGElement.getBoundingClientRect().width > 0).length === 2"
        );
        if (!$visible) {
            throw new ExpectationException('Missing actual or planned task line.', $this->getSession());
        }
    }

    /**
     * Use the ISO input value, independent of the browser's calendar locale.
     * @When /^I set the Kanban plan end date to next week$/
     */
    public function set_plan_end(): void {
        $date = gmdate('Y-m-d', time() + WEEKSECS);
        $this->getSession()->executeScript("document.querySelector('#kb-burndown input[name=planend]').value = '$date';");
    }

    /**
     * Open the dashboard review queue and click the action for the current card.
     *
     * @When /^I click the review action for that card$/
     */
    public function i_click_the_review_action_for_that_card(): void {
        $url = new moodle_url('/mod/kanban/dashboard.php', [
            'id' => $this->cm->id,
            'group' => $this->groups['Group A'],
        ]);
        $this->getSession()->visit($url->out(false));
        $selector = 'document.querySelector("a[href*=\\"cardid%3D' . $this->cardid .
            '\\"], a[href*=\\"cardid=' . $this->cardid . '\\"]") !== null';
        if (!$this->getSession()->wait(10000, $selector)) {
            throw new ExpectationException('The card was not present in the dashboard review queue.', $this->getSession());
        }
        $link = $this->getSession()->getPage()->find('css', 'a[href*="cardid=' . $this->cardid . '"]');
        if (!$link) {
            throw new ExpectationException('The review action link was not found.', $this->getSession());
        }
        $link->click();
    }

    /**
     * Confirm the dashboard deep link opened the requested card detail automatically.
     *
     * @Then /^the submitted card detail should open automatically$/
     */
    public function the_submitted_card_detail_should_open_automatically(): void {
        $cardid = (int)$this->cardid;
        $opened = $this->getSession()->wait(10000, sprintf(
            'document.querySelector("#modalCardDetail.show") !== null && ' .
            'document.querySelector("#modalCardDetail").dataset.cardid === "%d"',
            $cardid
        ));
        if (!$opened) {
            throw new ExpectationException(
                "Task Detail did not open automatically for card {$cardid}.",
                $this->getSession()
            );
        }
        $currenturl = $this->getSession()->getCurrentUrl();
        if (strpos($currenturl, 'cardid=' . $cardid) === false) {
            throw new ExpectationException('The Kanban URL does not identify the reviewed card.', $this->getSession());
        }
    }

    /**
     * Open the teacher dashboard for one group.
     *
     * @When /^I open the teacher dashboard for group "(?P<groupname>[^"]*)"$/
     * @param string $groupname Group name.
     */
    public function i_open_the_teacher_dashboard_for_group(string $groupname): void {
        $url = new moodle_url('/mod/kanban/dashboard.php', [
            'id' => $this->cm->id,
            'group' => $this->get_group_id($groupname),
        ]);
        $this->getSession()->visit($url->out(false));
    }

    /**
     * Confirm the review card and CSV export link are rendered on the dashboard.
     *
     * @Then /^the dashboard shows the submitted card and CSV export link$/
     */
    public function the_dashboard_shows_the_submitted_card_and_csv_export_link(): void {
        $page = $this->getSession()->getPage();
        if (!$page->hasContent('Submission waiting for review')) {
            throw new ExpectationException('The submitted card is missing from the teacher dashboard.', $this->getSession());
        }
        $link = $page->find('css', 'a[href*="export=csv"]');
        if (!$link) {
            throw new ExpectationException('The contribution CSV export link is missing.', $this->getSession());
        }
        $href = (string)$link->getAttribute('href');
        if (strpos($href, 'sesskey=') === false) {
            throw new ExpectationException('The CSV export link does not include Moodle sesskey protection.', $this->getSession());
        }
    }

    /**
     * Create course, users, groups, board and columns for this scenario.
     */
    private function create_fixture(): void {
        global $DB;

        if ($this->course) {
            return;
        }

        $generator = testing_util::get_data_generator();
        $this->course = $generator->create_course();
        $this->users['Group A'] = $generator->create_user([
            'firstname' => 'Thảo', 'lastname' => 'Nguyễn',
            'username' => 'kanban_student_a',
            'password' => 'kanban_student_a',
        ])->id;
        $this->users['Group B'] = $generator->create_user([
            'username' => 'kanban_student_b',
            'password' => 'kanban_student_b',
        ])->id;
        $teacher = $generator->create_user([
            'username' => 'kanban_teacher',
            'password' => 'kanban_teacher',
        ]);
        $this->users['teacher'] = $teacher->id;

        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        $teacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        $generator->enrol_user($this->users['Group A'], $this->course->id, $studentrole->id);
        $generator->enrol_user($this->users['Group B'], $this->course->id, $studentrole->id);
        $generator->enrol_user($teacher->id, $this->course->id, $teacherrole->id);

        foreach (['Group A', 'Group B'] as $groupname) {
            $this->groups[$groupname] = $generator->create_group([
                'courseid' => $this->course->id,
                'name' => $groupname,
            ])->id;
            groups_add_member($this->groups[$groupname], $this->users[$groupname]);
        }

        $this->module = $generator->create_module('kanban', [
            'course' => $this->course->id,
            'name' => 'Kanban Behat board',
            'groupmode' => SEPARATEGROUPS,
        ]);
        $this->cm = get_coursemodule_from_instance('kanban', $this->module->id, $this->course->id, false, MUST_EXIST);
        $columns = $DB->get_records('kanban_columns', ['kanbanid' => $this->module->id], 'sortorder ASC');
        $columns = array_values($columns);
        $columns[0]->title = 'To Do';
        $columns[1]->title = 'In Progress';
        $DB->update_record('kanban_columns', $columns[0]);
        $DB->update_record('kanban_columns', $columns[1]);
        $this->columns = [
            'To Do' => (int)$columns[0]->id,
            'In Progress' => (int)$columns[1]->id,
        ];
    }

    /**
     * Create a card in a column and group.
     *
     * @param string $columnname
     * @param string $groupname
     * @param string $title
     * @return int
     */
    private function create_card(string $columnname, string $groupname, string $title): int {
        global $DB;

        $this->cardcolumnbefore = $this->get_column_id($columnname);
        $id = $DB->insert_record('kanban_cards', (object)[
            'kanbanid' => $this->module->id,
            'columnid' => $this->cardcolumnbefore,
            'groupid' => $this->get_group_id($groupname),
            'title' => $title,
            'description' => '',
            'assigned_to' => $this->users[$groupname],
            'duedate' => 0,
            'sortorder' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        return (int)$id;
    }

    /**
     * Log in and open the board directly.
     *
     * @param string $username
     */
    private function login_and_open_board(string $username): void {
        $url = new moodle_url('/mod/kanban/view.php', ['id' => $this->cm->id]);
        $this->execute('behat_auth::i_log_in_as', [$username, $url]);
    }

    /**
     * Make a Moodle external AJAX call in the current browser session.
     *
     * @param string $methodname
     * @param array $args
     * @return array
     */
    private function call_ajax(string $methodname, array $args): array {
        $request = json_encode([[
            'index' => 0,
            'methodname' => $methodname,
            'args' => $args,
        ]], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
        $this->getSession()->executeScript(
            'window.kanbanBehatAjaxResult = null;' .
            'require(["core/ajax"], function(ajax) {' .
            '  ajax.call(' . $request . ')[0]' .
            '    .done(function(result) { window.kanbanBehatAjaxResult = {ok: true, result: result}; })' .
            '    .fail(function(error) { window.kanbanBehatAjaxResult = {ok: false, error: error.message || String(error)}; });' .
            '});'
        );

        if (!$this->getSession()->wait(10000, 'window.kanbanBehatAjaxResult !== null')) {
            throw new ExpectationException('Timed out waiting for the Kanban AJAX response.', $this->getSession());
        }
        $result = $this->getSession()->evaluateScript('return JSON.stringify(window.kanbanBehatAjaxResult);');
        return json_decode($result, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Reload the board and wait for its root element.
     */
    private function reload_board(): void {
        $this->getSession()->reload();
        if (!$this->getSession()->wait(10000, 'document.querySelector(".kanban-board-container") !== null')) {
            throw new ExpectationException('Kanban board did not reload.', $this->getSession());
        }
    }

    /**
     * Check card visibility in the current browser page.
     *
     * @param bool $visible
     */
    private function assert_card_visible(bool $visible): void {
        $script = sprintf(
            'return document.querySelector(".kanban-card[data-cardid=\\"%d\\"]") !== null;',
            (int)$this->cardid
        );
        if ((bool)$this->getSession()->evaluateScript($script) !== $visible) {
            throw new ExpectationException(
                'Kanban card visibility did not match the group access expectation.',
                $this->getSession()
            );
        }
    }

    /**
     * Check the card remains in the database following a denied request.
     */
    private function assert_card_still_exists(): void {
        global $DB;

        $card = $DB->get_record('kanban_cards', ['id' => $this->cardid]);
        if (!$card || (int)$card->columnid !== $this->cardcolumnbefore) {
            throw new ExpectationException(
                'The denied request unexpectedly removed the Kanban card.',
                $this->getSession()
            );
        }
        if (
            $this->cardcountbefore !== null &&
                $DB->count_records('kanban_cards', ['kanbanid' => $this->module->id]) !== $this->cardcountbefore
        ) {
            throw new ExpectationException(
                'The rejected request changed the number of Kanban cards.',
                $this->getSession()
            );
        }
    }

    /**
     * Assert a column with the requested title exists on the board.
     *
     * @param string $title
     */
    private function assert_column_title(string $title): void {
        if (!isset($this->columns[$title])) {
            throw new ExpectationException(
                "Kanban column {$title} does not exist in this fixture.",
                $this->getSession()
            );
        }
        $columnid = $this->columns[$title];
        $actualtitle = $this->getSession()->evaluateScript(sprintf(
            'return document.querySelector(".kanban-column[data-columnid=\\"%d\\"] .card-title") ? ' .
                'document.querySelector(".kanban-column[data-columnid=\\"%d\\"] .card-title").textContent.trim() : null;',
            $columnid,
            $columnid
        ));
        if ($actualtitle !== $title) {
            throw new ExpectationException(
                "Kanban column {$title} is not visible on the board.",
                $this->getSession()
            );
        }
    }

    /**
     * Get a known column ID.
     *
     * @param string $title
     * @return int
     */
    private function get_column_id(string $title): int {
        $this->assert_column_title($title);
        return $this->columns[$title];
    }

    /**
     * Get a known group ID.
     *
     * @param string $name
     * @return int
     */
    private function get_group_id(string $name): int {
        if (!isset($this->groups[$name])) {
            throw new ExpectationException(
                "Kanban test group {$name} does not exist.",
                $this->getSession()
            );
        }
        return $this->groups[$name];
    }

    /**
     * Get the username for a group's student.
     *
     * @param string $groupname
     * @return string
     */
    private function get_student_username(string $groupname): string {
        $this->get_group_id($groupname);
        return $groupname === 'Group A' ? 'kanban_student_a' : 'kanban_student_b';
    }

    /**
     * Create a team and visit the board with its student leader account.
     *
     * @Given /^I open Kanban as the appointed leader of group A$/
     */
    public function open_as_appointed_leader(): void {
        global $DB;
        $this->create_fixture();
        $generator = testing_util::get_data_generator();
        $member = $generator->create_user(['firstname' => 'Demo', 'lastname' => 'Teammate']);
        $generator->enrol_user($member->id, $this->course->id, 'student');
        $groupid = $this->get_group_id('Group A');
        groups_add_member($groupid, $member->id);
        foreach ([$this->users['Group A'] => 'leader', $member->id => 'member'] as $userid => $role) {
            $DB->insert_record('kanban_members', [
                'kanbanid' => $this->cm->instance, 'userid' => $userid, 'groupid' => $groupid, 'student_role' => $role,
            ]);
        }
        $this->login_and_open_board('kanban_student_a');
    }

    /**
     * Exercise the assignment dialog and wait for the saved card.
     *
     * @When /^I assign a new Kanban card to my teammate$/
     */
    public function assign_new_card_to_teammate(): void {
        $session = $this->getSession();
        $session->getPage()->find('css', '.kb-controls .btn-open-modal')->click();
        $session->wait(5000, "document.getElementById('card-title-input').offsetWidth > 0");
        $session->executeScript(<<<JS
            document.getElementById('card-title-input').value = 'Team assignment';
            document.getElementById('card-duedate-input').value = '2099-05-01T12:00';
            const label = Array.from(document.querySelectorAll('#card-assignee-input label'))
                .find(el => el.textContent.includes('Teammate'));
            label.click();
            document.getElementById('btn-submit-card').click();
JS
        );
        if (!$session->wait(10000, "document.querySelector('.kanban-card[data-title=\"Team assignment\"]') !== null")) {
            $error = $session->getPage()->find('css', '#card-error-alert');
            throw new ExpectationException('Assignment failed: ' . ($error ? $error->getText() : ''), $session);
        }
    }

    /**
     * Open the team page as an editing teacher with an ungrouped learner available.
     *
     * @Given /^I manage Kanban groups as the course teacher$/
     */
    public function manage_kanban_groups(): void {
        $this->create_fixture();
        $generator = testing_util::get_data_generator();
        $member = $generator->create_user(['firstname' => 'Available', 'lastname' => 'Student']);
        $generator->enrol_user($member->id, $this->course->id, 'student');
        $url = new moodle_url('/mod/kanban/team.php', ['id' => $this->cm->id]);
        $this->execute('behat_auth::i_log_in_as', ['kanban_teacher', $url]);
    }
}
