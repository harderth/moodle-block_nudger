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

@block @block_nudger @block_nudger_info
Feature: Info modal functionality
  In order to understand why I receive nudges
  As a student
  I need to be able to view information about each nudge type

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
  Scenario: Info modal shows purpose section
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | exam_prep_activate | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I click on "[id^='block_nudger_nudge_info_button']" "css_element" in the ".block_nudger_nudge" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_info_modal" "css_element" should be visible
    # Verify the modal contains content sections
    And ".block_nudger_info_modal_section" "css_element" should exist in the ".block_nudger_info_modal" "css_element"

  @javascript
  Scenario: Student can close info modal
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | exam_prep_activate | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    When I click on "[id^='block_nudger_nudge_info_button']" "css_element" in the ".block_nudger_nudge" "css_element"
    And I wait until the page is ready
    And ".block_nudger_info_modal" "css_element" should be visible
    # Close the modal using the close button
    And I click on ".block_nudger_modal_close" "css_element" in the ".block_nudger_info_modal" "css_element"
    And I wait until the page is ready
    Then ".block_nudger_info_modal" "css_element" should not be visible
