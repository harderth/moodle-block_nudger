@block @block_nudger @block_nudger_lecture_active
Feature: Lecture active nudge display
  In order to know when my instructor is active in the forum
  As a student
  I need to see the lecture active nudge with teacher post information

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
  Scenario: Student sees lecture active nudge
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | lecture_active | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--lecture_active" "css_element" should exist
    And I should see "Instructor active in course" in the ".block_nudger" "css_element"

  @javascript
  Scenario: Nudge shows teacher post info
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | lecture_active | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--lecture_active" "css_element" should exist
    And ".block_nudger_team_activity" "css_element" should exist in the ".block_nudger_nudge--lecture_active" "css_element"
    And I should see "Instructor active" in the ".block_nudger_nudge--lecture_active" "css_element"

  @javascript
  Scenario: Nudge has CTA to open forum post
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | lecture_active | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--lecture_active" "css_element" should exist
    And ".block_nudger_btn--primary" "css_element" should exist in the ".block_nudger_nudge--lecture_active" "css_element"
    And I should see "Open forum" in the ".block_nudger_nudge--lecture_active" "css_element"
