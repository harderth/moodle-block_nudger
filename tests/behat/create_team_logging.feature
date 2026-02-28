@block @block_nudger @block_nudger_logging @javascript
Feature: Create team nudge action logging
  In order to analyze student engagement
  As a researcher
  I need all user interactions with the create team nudge to be logged

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | student2 | Student   | Two      | student2@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
      | student2 | C1     | student |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | G1       |
    And the following "group members" exist:
      | user     | group |
      | student1 | G1    |
      | student2 | G1    |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | nudger    | Course       | C1        | course-view-*   | side-pre      |
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype   | state  |
      | student1 | C1     | create_team | active |

  Scenario: Info button click is logged
    Given I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--create_team" "css_element" should exist
    When I click on "[id^='block_nudger_nudge_info_button']" "css_element" in the ".block_nudger_nudge--create_team" "css_element"
    And I wait until the page is ready
    Then a nudge action "info" should be logged for user "student1"
    And a nudge action "info" for nudge type "create_team" should be logged for user "student1"

  Scenario: Form submit is logged with context
    Given I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--create_team" "css_element" should exist
    And I click on ".block_nudger_accordion_summary" "css_element" in the ".block_nudger_nudge--create_team" "css_element"
    When I click on "button[data-action='save']" "css_element" in the ".block_nudger_nudge--create_team" "css_element"
    And I wait until the page is ready
    Then a nudge action "form_submit" should be logged for user "student1"
    And a nudge action "form_submit" with context "team_agreement" should be logged for user "student1"

  Scenario: Hide permanently removes nudge from view
    Given I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--create_team" "css_element" should exist
    When I click on ".block_nudger_hide_permanently" "css_element" in the ".block_nudger_nudge--create_team" "css_element"
    And I wait "3" seconds
    Then ".block_nudger_nudge--create_team" "css_element" should not exist
