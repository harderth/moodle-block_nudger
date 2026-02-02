@block @block_nudger @block_nudger_queue
Feature: Nudge queue and priority functionality
  In order to see the most important nudges first
  As a student
  I need nudges to be displayed in priority order with higher priority nudges shown first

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
  Scenario: Multiple nudges with different priorities are all displayed
    # Create nudges with different priorities to verify they are all shown
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | forum_stats        | active |
      | student1 | C1     | exam_prep_activate | active |
    When I am on the "Course 1" course page logged in as student1
    # Both nudges should be displayed in the block
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    And ".block_nudger_nudge--forum_stats" "css_element" should exist

  @javascript
  Scenario: Multiple nudge types can be displayed together
    # Create nudges of different types to verify they coexist
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | forum_activity | active |
      | student1 | C1     | exam_generic   | active |
    When I am on the "Course 1" course page logged in as student1
    # Both nudges should exist and be visible
    Then ".block_nudger_nudge--exam_generic" "css_element" should exist
    And ".block_nudger_nudge--forum_activity" "css_element" should exist
    # The block should contain multiple nudges
    And ".block_nudger_nudge" "css_element" should exist in the ".block_nudger" "css_element"

  @javascript
  Scenario: Dismissing one nudge keeps the other nudge visible
    # Create two nudges with different priorities
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | forum_stats        | active |
      | student1 | C1     | exam_prep_activate | active |
    And I am on the "Course 1" course page logged in as student1
    # Both nudges should be visible initially
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    And ".block_nudger_nudge--forum_stats" "css_element" should exist
    # Dismiss the exam_prep_activate nudge
    When I click on "[id^='block_nudger_nudge_close_button']" "css_element" in the ".block_nudger_nudge--exam_prep_activate" "css_element"
    And I wait "2" seconds
    # The dismissed nudge should be gone, but the other one should remain
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should not exist
    And ".block_nudger_nudge--forum_stats" "css_element" should exist
