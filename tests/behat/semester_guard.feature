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

@block @block_nudger @block_nudger_semester_guard
Feature: Semester start guard blocks nudge creation
  In order to avoid receiving nudges before the semester actually starts
  As a student
  I should not see any auto-created nudges before the semester start date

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
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | G1       |
    And the following "group members" exist:
      | user     | group |
      | student1 | G1    |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | nudger    | Course       | C1        | course-view-*   | side-pre      |

  @javascript
  Scenario: Pre-existing nudge is still displayed regardless of semester guard
    Given the nudger semester time is set to "2026-03-20"
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype   | state  |
      | student1 | C1     | create_team | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--create_team" "css_element" should exist

  @javascript
  Scenario: Create team nudge is caught up after semester start for pre-enrolled group member
    Given the nudger semester time is set to "2026-04-01"
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--create_team" "css_element" should exist
    And I should see "Successfully assigned!" in the ".block_nudger" "css_element"
