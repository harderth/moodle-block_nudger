@block @block_nudger @block_nudger_forum_activity
Feature: Forum activity nudge display
  In order to encourage forum participation
  As a student who actively reads forum posts
  I need to see a nudge that recognizes my activity and suggests contributing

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
  Scenario: Student sees forum activity nudge
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | forum_activity | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--forum_activity" "css_element" should exist
    And I should see "You are using the forum very actively!" in the ".block_nudger" "css_element"

  @javascript
  Scenario: Nudge shows activity comparison with peers
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | forum_activity | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--forum_activity" "css_element" should exist
    And ".block_nudger_nudge_praise" "css_element" should exist in the ".block_nudger_nudge--forum_activity" "css_element"
    And ".block_nudger_nudge_post_count" "css_element" should exist in the ".block_nudger_nudge--forum_activity" "css_element"
    And I should see "Would you like to contribute as well?" in the ".block_nudger_nudge--forum_activity" "css_element"

  @javascript
  Scenario: Nudge has CTA to open forum
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | forum_activity | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--forum_activity" "css_element" should exist
    And ".block_nudger_btn--primary" "css_element" should exist in the ".block_nudger_nudge--forum_activity" "css_element"
    And I should see "Open forum" in the ".block_nudger_nudge--forum_activity" "css_element"
