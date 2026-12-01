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
  Scenario: Disabled nudges stay hidden on page reload
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype          | state  |
      | student1 | C1     | exam_prep_activate | active |
    And I am on the "Course 1" course page logged in as student1
    And ".block_nudger_nudge--exam_prep_activate" "css_element" should exist
    # Disable nudges via settings
    When I click on "#block_nudger_wrapper_cog_button" "css_element"
    And I wait "3" seconds
    # The settings modal should now be visible - click the toggle row to disable
    And ".block_nudger_settings_modal" "css_element" should be visible
    And I click on ".block_nudger_toggle_row" "css_element"
    And I click on "[data-action='save-settings']" "css_element"
    And I wait "2" seconds
    # Verify the disabled state card is shown after disabling
    And ".block_nudger_wrapper--disabled" "css_element" should exist
    # Reload the page to verify setting persists
    And I reload the page
    And I wait until the page is ready
    Then ".block_nudger_wrapper--disabled" "css_element" should exist
