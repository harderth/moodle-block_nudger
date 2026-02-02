@block @block_nudger @block_nudger_exam
Feature: Exam preparation setup flow
  In order to receive personalized exam preparation support
  As a student
  I need to be able to enter my exam date and type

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
  Scenario: Student sees the nudger block on course page
    Given I am on the "Course 1" course page logged in as student1
    Then ".block_nudger" "css_element" should exist

  @javascript
  Scenario: Student sees exam prep activation nudge
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype           | state  |
      | student1 | C1     | exam_prep_activate  | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    And I should see "exam" in the ".block_nudger" "css_element"

  @javascript
  Scenario: Student enters exam date and type
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype           | state  |
      | student1 | C1     | exam_prep_activate  | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I set the field with xpath "//input[@name='exam_date']" to "2026-03-15"
    And I click on "input[value='klausur']" "css_element" in the ".block_nudger" "css_element"
    And I click on "Save" "button" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should not exist

  @javascript
  Scenario: Student can snooze the exam prep nudge
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype           | state  |
      | student1 | C1     | exam_prep_activate  | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I click on "Fill in later" "button" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should not exist

  @javascript
  Scenario: Student sees exam personal nudge with countdown
    Given the following "block_nudger > exam_settings" exist:
      | user     | course | exam_date                  | exam_type |
      | student1 | C1     | ## +10 days ##%Y-%m-%d##   | klausur   |
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype     | state  |
      | student1 | C1     | exam_personal | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge" "css_element" should exist

  @javascript
  Scenario: Student can dismiss a nudge via header button
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype           | state  |
      | student1 | C1     | exam_prep_activate  | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I click on "[id^='block_nudger_nudge_close_button']" "css_element" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should not exist
