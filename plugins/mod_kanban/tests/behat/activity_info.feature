@mod @mod_kanban @javascript
Feature: Board-wide activity information
  Scenario: Editing teachers update the description for students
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
    When I am on the "Project" "kanban activity" page logged in as "teacher1"
    Then I should not see "First brief"
    When I press "Activity information"
    Then I should see "First brief"
    When I press "Edit activity information"
    And I wait until the page is ready
    And I set the field "introeditor[text]" to "Revised brief"
    And I click on "Save changes" "button" in the ".modal.show" "css_element"
    And I wait until the page is ready
    And I am on the "Project" "kanban activity editing" page
    And I press "Save and display"
    And I wait until the page is ready
    And I log out
    And I am on the "Project" "kanban activity" page logged in as "student1"
    And I press "Activity information"
    Then I should see "Revised brief"
    And I should not see "Edit activity information"
