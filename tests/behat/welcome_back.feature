@block @block_nudger @block_nudger_welcome_back
Feature: Welcome back nudge functionality
  In order to catch up on course activity after being away
  As a student
  I need to see what materials and forum posts are new since my last visit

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
  Scenario: Student sees welcome back nudge after absence
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | welcome_back | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--welcome_back" "css_element" should exist
    And I should see "Welcome back" in the ".block_nudger" "css_element"

  @javascript
  Scenario: Welcome back nudge shows absence duration
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | welcome_back | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge_absence" "css_element" should exist

  @javascript
  Scenario: Welcome back nudge shows new materials count
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | welcome_back | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_listitem_container" "css_element" should exist
    And ".block_nudger_listitem_counter" "css_element" should exist

  @javascript
  Scenario: Welcome back nudge shows forum posts count
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | welcome_back | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_listitem_container" "css_element" should exist

  @javascript
  Scenario: Click on materials item opens detail view
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | welcome_back | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--welcome_back" "css_element" should exist
    When I click on ".block_nudger_listitem[data-type='materials']" "css_element" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_detail" "css_element" should be visible
    And ".block_nudger_back_button" "css_element" should exist

  @javascript
  Scenario: Click on forum item opens detail view
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | welcome_back | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--welcome_back" "css_element" should exist
    When I click on ".block_nudger_listitem[data-type='forum']" "css_element" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_detail" "css_element" should be visible

  @javascript
  Scenario: Back button returns to summary view from detail view
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | welcome_back | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--welcome_back" "css_element" should exist
    And I click on ".block_nudger_listitem[data-type='materials']" "css_element" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    And ".block_nudger_detail" "css_element" should be visible
    When I click on ".block_nudger_back_button" "css_element" in the ".block_nudger" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_view:not(.block_nudger_detail)" "css_element" should be visible
