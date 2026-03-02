@block @block_nudger @block_nudger_semester_guard
Feature: Semester start guard blocks nudge creation
  In order to avoid receiving nudges before the semester actually starts
  As a student
  I should not see any auto-created nudges before the semester start date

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
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | G1       |
    And the following "group members" exist:
      | user     | group |
      | student1 | G1    |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | nudger    | Course       | C1        | course-view-*   | side-pre      |

  @javascript
  Scenario: No create_team nudge is shown before semester start
    Given the nudger semester time is set to "2026-03-20"
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--create_team" "css_element" should not exist

  @javascript
  Scenario: Pre-existing nudge is still displayed regardless of semester guard
    Given the nudger semester time is set to "2026-03-20"
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype   | state  |
      | student1 | C1     | create_team | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--create_team" "css_element" should exist

  @javascript
  Scenario: Create team nudge is caught up after semester start for pre-enrolled group member
    Given the nudger semester time is set to "2026-04-01"
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--create_team" "css_element" should exist
    And I should see "Successfully assigned!" in the ".block_nudger" "css_element"
