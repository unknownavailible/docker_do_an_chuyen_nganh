@mod @mod_kanban @javascript
Feature: Kanban permissions and WIP enforcement
  In order to manage project tasks safely
  As a teacher or student in the right group
  I need to see only valid cards and be blocked by server-side WIP limits

  Scenario: A student in group A moves a card in the same group successfully
    Given I am logged in as a student in group "Group A"
    And I have a kanban activity with columns "To Do" and "In Progress"
    And a card exists in "To Do" for group "Group A"
    When I move the card to "In Progress"
    Then the card should be in the "In Progress" column

  Scenario: A student in group B cannot move a card from group A
    Given I am logged in as a student in group "Group B"
    And I have a kanban activity with columns "To Do" and "In Progress"
    And a card exists in "To Do" for group "Group A"
    When I try to move that card
    Then I should be denied access

  Scenario: Creating a card beyond the WIP limit is rejected server-side
    Given I am logged in as a student in group "Group A"
    And the "To Do" column has a WIP limit of 1
    And the column already contains one card
    When I create another card in the same column
    Then the server should reject the request with an error

  Scenario: A teacher creates a kanban activity with groups and tasks
    Given I am logged in as a teacher
    And I create a kanban activity in the course
    And I create group "Group A" and group "Group B"
    And I assign two students to different groups
    When I add a card to group "Group A"
    Then group "Group A" can see and move it
    And group "Group B" cannot see or operate on it

  @kanban_dashboard
  Scenario: Teacher opens the exact submitted card from the dashboard review queue
    Given I am logged in as a teacher
    And a submitted card is waiting for review in group "Group A"
    When I click the review action for that card
    Then the submitted card detail should open automatically
    And ".kb-reviewing .kb-decision" "css_element" should be visible
    When I click on "button[data-contrib-tab='feedback']" "css_element"
    Then "#detail-card-comment-input" "css_element" should be visible
    When I click on "button[data-contrib-tab='subtasks']" "css_element"
    Then "#detail-subtasks-pane" "css_element" should be visible
    When I click on "button[data-contrib-tab='overview']" "css_element"
    Then "#detail-approve" "css_element" should be visible
    And ".kb-review .kanban-card" "css_element" should exist
    And ".kb-review .kanban-card-list" "css_element" should not exist

  @kanban_dashboard
  Scenario: Teacher dashboard shows the selected group's review queue and export action
    Given I am logged in as a teacher
    And a submitted card is waiting for review in group "Group A"
    When I open the teacher dashboard for group "Group A"
    Then the dashboard shows the submitted card and CSV export link
    And ".kb-charts .kb-ring" "css_element" should be visible
    And ".kb-charts .kb-stack" "css_element" should be visible
    And ".kb-charts + #kb-members table" "css_element" should exist
    And ".kb-queues a[href*='cardid=']" "css_element" should exist
    When I click on ".kb-tabs a[href*='view.php']" "css_element"
    Then ".kb-review .kanban-card" "css_element" should be visible
    When I click on "button[data-kanban-filter='mine']" "css_element"
    Then ".kb-review" "css_element" should not be visible
    When I click on "button[data-kanban-filter='all']" "css_element"
    Then ".kb-review .kanban-card" "css_element" should be visible
    When I click on ".kb-controls .btn-open-modal" "css_element"
    Then "#card-title-input" "css_element" should be visible
    And "#card-assignee-input" "css_element" should exist

  @kanban_dashboard
  Scenario: Teacher filters the dashboard and approves a submission
    Given I am logged in as a teacher
    And a submitted card is waiting for review in group "Group A"
    When I open the teacher dashboard for group "Group A"
    And I click on ".kb-stat-students" "css_element"
    Then ".kb-report table a[href*='student=']" "css_element" should exist
    When I click on ".kb-report table a[href*='student=']" "css_element"
    Then I should see "Thảo" in the ".kb-profile" "css_element"
    And I should see "Submission waiting for review"
    When I click on ".kb-stat-tasks" "css_element"
    Then I should see "Submission waiting for review"
    When I click on ".kb-report a[href*='section=contribution']" "css_element"
    Then ".kb-report table tbody tr" "css_element" should exist
    When I click on ".kb-report a[href*='section=files']" "css_element"
    Then ".kb-report table tbody tr" "css_element" should exist
    When I click on ".kb-stat-review" "css_element"
    And I click on ".kb-report td summary" "css_element"
    And I click on ".kb-report button[value='completed']" "css_element"
    Then I should not see "Submission waiting for review"
    When I click on ".kb-stat-done" "css_element"
    Then I should see "Submission waiting for review"

  @kanban_dashboard @kanban_exports
  Scenario: Teacher downloads activity reports on a narrow screen
    Given I am logged in as a teacher
    And a submitted card is waiting for review in group "Group A"
    When I change viewport size to "390x844"
    And I open the teacher dashboard for group "Group A"
    And I click on ".kb-stat-tasks" "css_element"
    Then following "CSV" should download a file that:
      | Contains text | Submission waiting for review |
      | Contains text | Group A |
      | Contains text | Thảo |
    And following "Excel" should download a file that:
      | Contains file in zip | xl/worksheets/sheet1.xml |
    And following "PDF" should download a file that:
      | Has mimetype | application/pdf |

  @kanban_dashboard @kanban_burndown
  Scenario: A teacher plans the remaining tasks of one group
    Given I am logged in as a teacher
    And a submitted card is waiting for review in group "Group A"
    When I open the teacher dashboard for group "Group A"
    And I set the field "planned" to "20"
    And I set the Kanban plan end date to next week
    And I click on "#kb-burndown button" "css_element"
    And I should see "Plan and actual starting workload saved"
    Then I should see "20 → 0" in the "#kb-burndown" "css_element"
    And the Kanban burndown displays both lines
    When I open the teacher dashboard for group "Group B"
    Then I should see "No plan for this scope" in the "#kb-burndown" "css_element"

  Scenario: Appointed leader assigns work without teacher controls
    Given I open Kanban as the appointed leader of group A
    Then ".kb-lane .btn-open-modal" "css_element" should exist
    And ".btn-add-column" "css_element" should not exist
    When I assign a new Kanban card to my teammate
    Then I should see "Team assignment"

  Scenario: Teacher creates a Moodle group and appoints its leader in Kanban
    Given I manage Kanban groups as the course teacher
    When I click on "details summary" "css_element"
    And I set the field "kb-group-name" to "Design team"
    And I click on "details button[type=submit]" "css_element"
    Then I should see "Design team"
    And I should see "Available Student"
    When I click on "tr[data-student] input[type=radio]" "css_element"
    And I set the field "kb-limit" to "4"
    And I click on "form .mt-3 button[type=submit]" "css_element"
    Then I should see "Design team"
    And "tr[data-student] input[type=radio]:checked" "css_element" should exist
    When I set the field "kb-team-search" to "Design team"
    And I click on ".kb-team-grid article:not([hidden]) .btn-primary" "css_element"
    Then ".kb-team-dialog[open]" "css_element" should exist
    When I click on "#kb-tab-members" "css_element"
    Then I should see "Available Student" in the "#kb-panel-members" "css_element"
    When I click on "#kb-tab-tasks" "css_element"
    Then "#kb-panel-tasks:not([hidden])" "css_element" should exist
    When I click on "#kb-tab-history" "css_element"
    Then "#kb-panel-history:not([hidden])" "css_element" should exist
    And I should see "Appointed team leader" in the "#kb-panel-history" "css_element"
    When I click on "#kb-tab-info" "css_element"
    And I set the field "kb-rename" to "Design studio"
    And I click on ".kb-team-dialog button[type=submit]" "css_element"
    Then I should see "Design studio" in the "#kb-team-heading" "css_element"
