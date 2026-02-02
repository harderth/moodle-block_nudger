@block @block_nudger @block_nudger_logging @javascript
Feature: Group activity reminder nudge action logging
  In order to analyze student engagement
  As a researcher
  I need all user interactions with the group activity reminder nudge to be logged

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
      | user     | course | nudgetype               | state  |
      | student1 | C1     | group_activity_reminder | active |

  Scenario: Info button click is logged
    Given I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    When I click on "[id^='block_nudger_nudge_info_button']" "css_element" in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And I wait until the page is ready
    Then a nudge action "info" should be logged for user "student1"
    And a nudge action "info" for nudge type "group_activity_reminder" should be logged for user "student1"

  Scenario: Coordinate in forum button click is logged as primary click
    Given I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    When I click on ".block_nudger_btn--primary" "css_element" in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And I wait until the page is ready
    Then a nudge action "primary_click" should be logged for user "student1"
    And a nudge action "primary_click" for nudge type "group_activity_reminder" should be logged for user "student1"

  Scenario: Remind me later button click is logged as snooze
    Given I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    When I click on ".block_nudger_btn--secondary" "css_element" in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And I wait until the page is ready
    Then a nudge action "snooze" should be logged for user "student1"
    And a nudge action "snooze" for nudge type "group_activity_reminder" should be logged for user "student1"
