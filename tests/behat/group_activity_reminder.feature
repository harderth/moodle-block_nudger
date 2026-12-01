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

@block @block_nudger @block_nudger_group_activity
Feature: Group activity reminder nudge display
  In order to stay connected with my group
  As a student
  I need to see a reminder when my group has been inactive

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
  Scenario: Nudge shows inactivity information
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype               | state  |
      | student1 | C1     | group_activity_reminder | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    And I should see "quick check-in?" in the ".block_nudger" "css_element"
    And ".block_nudger_nudge_intro" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And ".block_nudger_highlight--primary" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"

  @javascript
  Scenario: Nudge shows check-in questions in tip box
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype               | state  |
      | student1 | C1     | group_activity_reminder | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    And ".block_nudger_recommended_steps" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And ".block_nudger_checklist" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And I should see "A quick check-in (10 min) helps:" in the ".block_nudger_nudge--group_activity_reminder" "css_element"

  @javascript
  Scenario: Nudge has forum button
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype               | state  |
      | student1 | C1     | group_activity_reminder | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--group_activity_reminder" "css_element" should exist
    And ".block_nudger_btn--primary" "css_element" should exist in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And I should see "Coordinate in forum" in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And I click on ".block_nudger_btn--primary" "css_element" in the ".block_nudger_nudge--group_activity_reminder" "css_element"
    And I wait until the page is ready
    And a nudge action "primary_click" for nudge type "group_activity_reminder" should be logged for user "student1"
