@block @block_nudger @block_nudger_next_steps
Feature: Next steps nudge functionality
  In order to stay on top of my coursework
  As a student
  I need to see upcoming assignments and new materials in the next steps nudge

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | nudger    | Course       | C1        | course-view-*   | side-pre      |

  @javascript
  Scenario: Student sees next steps nudge when active
    Given the following "activities" exist:
      | activity | course | idnumber | name            | duedate          |
      | assign   | C1     | assign1  | Test Assignment | ## +3 days ##    |
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype  | state  |
      | student1 | C1     | next_steps | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--next_steps" "css_element" should exist
    And I should see "Your current tasks" in the ".block_nudger" "css_element"

  @javascript
  Scenario: Nudge shows semester progress section
    Given the following "activities" exist:
      | activity | course | idnumber | name            | duedate          |
      | assign   | C1     | assign1  | Test Assignment | ## +3 days ##    |
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype  | state  |
      | student1 | C1     | next_steps | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--next_steps" "css_element" should exist
    And ".block_nudger_progress_section" "css_element" should exist
    And ".block_nudger_progress_bar" "css_element" should exist

  @javascript
  Scenario: Nudge is not shown when no upcoming deadline exists
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype  | state  |
      | student1 | C1     | next_steps | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--next_steps" "css_element" should not exist

  @javascript
  Scenario: Nudge shows upcoming assignment with deadline
    Given the following "activities" exist:
      | activity | course | idnumber | name            | duedate          |
      | assign   | C1     | assign1  | Test Assignment | ## +3 days ##    |
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype  | state  |
      | student1 | C1     | next_steps | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--next_steps" "css_element" should exist
    And ".block_nudger_item_box--task" "css_element" should exist
    And I should see "Test Assignment" in the ".block_nudger_item_box--task" "css_element"
    And I should see "ASSIGNMENT" in the ".block_nudger_item_box--task" "css_element"

  @javascript
  Scenario: Nudge link to assignment works correctly
    Given the following "activities" exist:
      | activity | course | idnumber | name            | duedate          |
      | assign   | C1     | assign1  | Test Assignment | ## +3 days ##    |
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype  | state  |
      | student1 | C1     | next_steps | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--next_steps" "css_element" should exist
    When I click on "Open" "link" in the ".block_nudger_nudge--next_steps" "css_element"
    Then I should see "Test Assignment"
    And I should see "Submission status"
    And a nudge action "primary_click" for nudge type "next_steps" should be logged for user "student1"
