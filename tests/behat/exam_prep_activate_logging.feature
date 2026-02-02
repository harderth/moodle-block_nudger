@block @block_nudger @block_nudger_logging @javascript
Feature: Exam prep activate nudge action logging
  In order to analyze student engagement
  As a researcher
  I need all user interactions with the exam prep activate nudge to be logged

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | nudger    | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | exam_prep_activate | active |

  Scenario: Info button click is logged
    Given I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I click on "[id^='block_nudger_nudge_info_button']" "css_element" in the ".block_nudger_nudge--exam_prep_activate" "css_element"
    And I wait until the page is ready
    Then a nudge action "info" should be logged for user "student1"
    And a nudge action "info" for nudge type "exam_prep_activate" should be logged for user "student1"

  Scenario: Form submit is logged with exam type
    Given I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I set the field with xpath "//input[@name='exam_date']" to "2026-03-15"
    And I click on "input[value='klausur']" "css_element" in the ".block_nudger" "css_element"
    And I click on "Save" "button" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then a nudge action "form_submit" should be logged for user "student1"
    And a nudge action "form_submit" for nudge type "exam_prep_activate" should be logged for user "student1"

  Scenario: Snooze action is logged
    Given I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I click on "Fill in later" "button" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then a nudge action "snooze" should be logged for user "student1"
    And a nudge action "snooze" for nudge type "exam_prep_activate" should be logged for user "student1"
