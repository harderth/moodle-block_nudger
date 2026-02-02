@block @block_nudger @block_nudger_forum_stats
Feature: Forum stats nudge display
  In order to see forum activity in my course
  As a student
  I need to see aggregated forum statistics in the forum stats nudge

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
  Scenario: Student sees forum stats nudge
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype   | state  |
      | student1 | C1     | forum_stats | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--forum_stats" "css_element" should exist
    And I should see "Forum activity this week" in the ".block_nudger" "css_element"

  @javascript
  Scenario: Nudge shows forum statistics
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype   | state  |
      | student1 | C1     | forum_stats | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--forum_stats" "css_element" should exist
    And ".block_nudger_stats" "css_element" should exist in the ".block_nudger_nudge--forum_stats" "css_element"
    And ".block_nudger_motivation_box" "css_element" should exist in the ".block_nudger_nudge--forum_stats" "css_element"

  @javascript
  Scenario: Nudge has CTA to open forum
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype   | state  |
      | student1 | C1     | forum_stats | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--forum_stats" "css_element" should exist
    And ".block_nudger_btn--primary" "css_element" should exist in the ".block_nudger_nudge--forum_stats" "css_element"
    And I should see "Open forum" in the ".block_nudger_nudge--forum_stats" "css_element"
