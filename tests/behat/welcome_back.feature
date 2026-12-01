# This file is part of Moodle - https://moodle.org/
#
# Moodle is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# Moodle is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with Moodle.  If not, see <https://www.gnu.org/licenses/>.
#
# @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
# @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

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
    Then ".block_nudger_nudge_intro" "css_element" should exist

  @javascript
  Scenario: Welcome back nudge shows list items
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype    | state  |
      | student1 | C1     | welcome_back | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_listitem_container" "css_element" should exist
    And ".block_nudger_listitem_content" "css_element" should exist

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
    And a nudge action "detail_expand" with context "materials" should be logged for user "student1"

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
