@block @block_nudger @block_nudger_early_questions
Feature: Early questions nudge display
  In order to encourage timely forum participation
  As a student in the course
  I need to see the early questions nudge with motivational content and forum link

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
  Scenario: Student sees early questions nudge
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype       | state  |
      | student1 | C1     | early_questions | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--early_questions" "css_element" should exist
    And I should see "Asking questions early pays off!" in the ".block_nudger" "css_element"

  @javascript
  Scenario: Nudge encourages forum participation
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype       | state  |
      | student1 | C1     | early_questions | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--early_questions" "css_element" should exist
    And I should see "Asking questions early often means:" in the ".block_nudger_nudge--early_questions" "css_element"
    And ".block_nudger_recommended_steps" "css_element" should exist in the ".block_nudger_nudge--early_questions" "css_element"
    And ".block_nudger_nudge_note" "css_element" should exist in the ".block_nudger_nudge--early_questions" "css_element"

  @javascript
  Scenario: Nudge has CTA to open forum
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype       | state  |
      | student1 | C1     | early_questions | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--early_questions" "css_element" should exist
    And "Ask a question in the forum" "link" should exist in the ".block_nudger_nudge--early_questions" "css_element"
    And "[data-action='early-questions-forum']" "css_element" should exist in the ".block_nudger_nudge--early_questions" "css_element"
