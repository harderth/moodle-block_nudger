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

@block @block_nudger @block_nudger_exam_personal
Feature: Exam personal nudge display
  In order to receive personalized exam countdown support
  As a student
  I need to see the exam personal nudge with countdown and phase-appropriate styling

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
  Scenario: Nudge shows correct countdown text
    Given the following "block_nudger > exam_settings" exist:
      | user     | course | exam_date                  | exam_type |
      | student1 | C1     | ## +7 days ##%Y-%m-%d##    | klausur   |
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype     | state  |
      | student1 | C1     | exam_personal | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--exam_personal" "css_element" should exist
    And ".block_nudger_countdown_banner" "css_element" should exist
    And ".block_nudger_countdown_text" "css_element" should exist
    And I should see "Exam in" in the ".block_nudger_countdown_banner" "css_element"
    And I should see "days" in the ".block_nudger_countdown_banner" "css_element"

  @javascript
  Scenario: Phase 2 shows red variant for T-3 days
    Given the following "block_nudger > exam_settings" exist:
      | user     | course | exam_date                  | exam_type |
      | student1 | C1     | ## +3 days ##%Y-%m-%d##    | klausur   |
    And the following "block_nudger > nudges" exist:
      | user     | course | nudgetype     | state  |
      | student1 | C1     | exam_personal | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--exam_personal" "css_element" should exist
    And ".block_nudger_countdown_banner--red" "css_element" should exist
