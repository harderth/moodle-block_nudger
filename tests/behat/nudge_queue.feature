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

@block @block_nudger @block_nudger_queue
Feature: Nudge queue and priority functionality
  In order to see the most important nudges first
  As a student
  I need nudges to be displayed in priority order with higher priority nudges shown first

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
  Scenario: Multiple nudges with different priorities are all displayed
    # Create nudges with different priorities to verify they are all shown
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | forum_stats        | active |
      | student1 | C1     | exam_prep_activate | active |
    When I am on the "Course 1" course page logged in as student1
    # Both nudges should be displayed in the block
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    And ".block_nudger_nudge--forum_stats" "css_element" should exist

  @javascript
  Scenario: Dismissing one nudge keeps the other nudge visible
    # Create two nudges with different priorities
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | forum_stats        | active |
      | student1 | C1     | exam_prep_activate | active |
    And I am on the "Course 1" course page logged in as student1
    # Both nudges should be visible initially
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    And ".block_nudger_nudge--forum_stats" "css_element" should exist
    # Dismiss the exam_prep_activate nudge
    When I click on "[id^='block_nudger_nudge_close_button']" "css_element" in the ".block_nudger_nudge--exam_prep_activate" "css_element"
    And I wait "2" seconds
    # The dismissed nudge should be gone, but the other one should remain
    Then ".block_nudger_nudge--exam_prep_activate" "css_element" should not exist
    And ".block_nudger_nudge--forum_stats" "css_element" should exist
