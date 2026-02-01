@block @block_nudger @block_nudger_dismiss
Feature: Dismiss nudge functionality
  In order to manage my nudge notifications
  As a student
  I need to be able to dismiss nudges and have them respect a cooldown period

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
  Scenario: Student can dismiss a nudge using the close button
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | exam_prep_activate | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I click on "[id^='block_nudger_nudge_close_button']" "css_element" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should not exist

  @javascript
  Scenario: Dismissed nudge stays hidden on page reload within cooldown period
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | exam_prep_activate | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I click on "[id^='block_nudger_nudge_close_button']" "css_element" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should not exist
    # Reload the page to verify nudge stays dismissed
    And I reload the page
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should not exist

  @javascript
  Scenario: Student can dismiss different nudge types
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | exam_generic | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_generic" "css_element" should exist
    When I click on "[id^='block_nudger_nudge_close_button']" "css_element" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_nudge--exam_generic" "css_element" should not exist
