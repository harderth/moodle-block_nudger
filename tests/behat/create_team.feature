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

@block @block_nudger @block_nudger_create_team
Feature: Create team nudge display
  In order to manage my team agreements after joining a group
  As a student
  I need to see the create team nudge with group members and agreement form

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | student2 | Student   | Two      | student2@example.com |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "groups" exist:
      | name    | course | idnumber |
      | Group A | C1     | G1       |
    And the following "group members" exist:
      | user     | group |
      | student1 | G1    |
      | student2 | G1    |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | nudger    | Course       | C1        | course-view-*   | side-pre      |

  @javascript
  Scenario: Nudge shows group members and team agreement form
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype   | state  |
      | student1 | C1     | create_team | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--create_team" "css_element" should exist
    And I should see "Successfully assigned!" in the ".block_nudger" "css_element"
    And ".block_nudger_members_box" "css_element" should exist in the ".block_nudger_nudge--create_team" "css_element"
    And I should see "Your team members" in the ".block_nudger_nudge--create_team" "css_element"
    And ".block_nudger_member_list" "css_element" should exist in the ".block_nudger_nudge--create_team" "css_element"
    And I click on ".block_nudger_accordion_summary" "css_element" in the ".block_nudger_nudge--create_team" "css_element"
    And ".block_nudger_form" "css_element" should exist in the ".block_nudger_nudge--create_team" "css_element"
    And I should see "When is your next meeting?" in the ".block_nudger_nudge--create_team" "css_element"
    And I should see "Shared notes for your team" in the ".block_nudger_nudge--create_team" "css_element"

  @javascript
  Scenario: Student can interact with team agreement buttons
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype   | state  |
      | student1 | C1     | create_team | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--create_team" "css_element" should exist
    And I click on ".block_nudger_accordion_summary" "css_element" in the ".block_nudger_nudge--create_team" "css_element"
    And "button[data-action='save']" "css_element" should exist in the ".block_nudger_nudge--create_team" "css_element"
    And I should see "Save" in the ".block_nudger_nudge--create_team" "css_element"
    And I click on "button[data-action='save']" "css_element" in the ".block_nudger_nudge--create_team" "css_element"
    And I wait until the page is ready
    And a nudge action "form_submit" with context "team_agreement" should be logged for user "student1"
