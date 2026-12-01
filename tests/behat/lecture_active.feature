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

@block @block_nudger @block_nudger_lecture_active
Feature: Lecture active nudge display
  In order to know when my instructor is active in the forum
  As a student
  I need to see the lecture active nudge with teacher post information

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
  Scenario: Nudge shows teacher post info
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | lecture_active | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--lecture_active" "css_element" should exist
    And I should see "New reply from" in the ".block_nudger" "css_element"
    And ".block_nudger_notification_card" "css_element" should exist in the ".block_nudger_nudge--lecture_active" "css_element"
    And I should see "New replies" in the ".block_nudger_nudge--lecture_active" "css_element"
