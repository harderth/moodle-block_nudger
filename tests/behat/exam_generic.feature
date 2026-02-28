@block @block_nudger @block_nudger_exam_generic
Feature: Exam generic nudge display
  In order to receive generic exam preparation support
  As a student without exam settings configured
  I need to see helpful tips and warnings in the generic exam nudge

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
  Scenario: Student sees exam generic nudge
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | exam_generic | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--exam_generic" "css_element" should exist
    And I should see "Exam preparation" in the ".block_nudger" "css_element"

  @javascript
  Scenario: Nudge shows warning text about missing exam date
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | exam_generic | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--exam_generic" "css_element" should exist
    And ".block_nudger_warning_box" "css_element" should exist in the ".block_nudger_nudge--exam_generic" "css_element"
    And I should see "generic recommendations" in the ".block_nudger_warning_box" "css_element"

  @javascript
  Scenario: Nudge shows generic tips
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | exam_generic | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--exam_generic" "css_element" should exist
    And ".block_nudger_accordion" "css_element" should exist in the ".block_nudger_nudge--exam_generic" "css_element"
    And I should see "Recommended next steps" in the ".block_nudger_nudge--exam_generic" "css_element"
    And I should see "Your current progress" in the ".block_nudger_nudge--exam_generic" "css_element"
