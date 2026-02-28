@block @block_nudger @block_nudger_group_activity
Feature: Group activity reminder nudge display
  In order to stay connected with my group
  As a student
  I need to see a reminder when my group has been inactive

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
  Scenario: Student sees group activity reminder nudge
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype               | state  |
      | student1 | C1     | group_activity_reminder | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    And I should see "quick check-in?" in the ".block_nudger" "css_element"

  @javascript
  Scenario: Nudge shows inactivity information
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype               | state  |
      | student1 | C1     | group_activity_reminder | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    And ".block_nudger_nudge_intro" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And ".block_nudger_highlight--primary" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"

  @javascript
  Scenario: Nudge shows check-in questions in tip box
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype               | state  |
      | student1 | C1     | group_activity_reminder | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    And ".block_nudger_recommended_steps" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And ".block_nudger_checklist" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And I should see "A quick check-in (10 min) helps:" in the ".block_nudger_nudge--group_activity_reminder" "css_element"

  @javascript
  Scenario: Nudge has forum button
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype               | state  |
      | student1 | C1     | group_activity_reminder | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    And ".block_nudger_btn--primary" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And I should see "Coordinate in forum" in the ".block_nudger_nudge--group_activity_reminder" "css_element"
