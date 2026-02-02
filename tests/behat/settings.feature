@block @block_nudger @block_nudger_settings
Feature: Nudge settings functionality
  In order to control my nudge preferences
  As a student
  I need to be able to enable and disable nudges for a course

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
  Scenario: Student sees nudges when enabled (default state)
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | exam_prep_activate | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should exist

  @javascript
  Scenario: Student can disable nudges via settings toggle
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | exam_prep_activate | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    # Click the settings gear button in the block header
    When I click on "#block_nudger_wrapper_cog_button" "css_element"
    And I wait until the page is ready
    # The settings modal should now be visible - click the toggle row to disable
    And ".block_nudger_settings_modal" "css_element" should be visible
    And I click on ".block_nudger_toggle_row" "css_element"
    # Click save button
    And I click on "[data-action='save-settings']" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should not exist

  @javascript
  Scenario: Disabled nudges stay hidden on page reload
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | exam_prep_activate | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    # Disable nudges via settings
    When I click on "#block_nudger_wrapper_cog_button" "css_element"
    And I wait until the page is ready
    And I click on ".block_nudger_toggle_row" "css_element"
    And I click on "[data-action='save-settings']" "css_element"
    And I wait "2" seconds
    # Verify the disabled state card is shown after disabling
    And ".block_nudger_wrapper--disabled" "css_element" should exist
    # Reload the page to verify setting persists
    And I reload the page
    And I wait until the page is ready
    Then ".block_nudger_wrapper--disabled" "css_element" should exist
