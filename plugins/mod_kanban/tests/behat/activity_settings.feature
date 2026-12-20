@mod @mod_kanban
Feature: Shared board settings
  Scenario: A teacher edits the shared description from module settings
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username |
      | teacher1 |
      | student1 |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name    | intro       |
      | kanban   | C1     | Project | First brief |
    When I am on the "Project" "kanban activity editing" page logged in as "teacher1"
    And I set the field "Description" to "Revised brief"
    And I press "Save and display"
    Then I should see "Revised brief" in the "#kb-info" "css_element"
    And "Edit activity information" "button" should exist
    When I log out
    And I am on the "Project" "kanban activity" page logged in as "student1"
    Then "Activity information" "button" should exist
    And "Edit activity information" "button" should not exist
    And ".btn-add-column" "css_element" should not exist
    And I should see "Revised brief" in the "#kb-info" "css_element"
