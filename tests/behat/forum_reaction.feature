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

@block @block_nudger @block_nudger_forum_reaction
Feature: Forum reaction nudge display
  In order to encourage participation in forum discussions
  As a student who has viewed a discussion multiple times
  I need to see helpful tips and a link to join the discussion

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
    And the following "activities" exist:
      | activity | name       | course | idnumber |
      | forum    | Test Forum | C1     | forum1   |
    And the following "mod_forum > discussions" exist:
      | forum  | name                  | subject               | message                                                       | user     |
      | forum1 | How does caching work | How does caching work | I have been trying to understand how caching works in Moodle. | teacher1 |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | nudger    | Course       | C1        | course-view-*   | side-pre      |

  @javascript
  Scenario: Nudge shows anonymized title, preview card and discussion link
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | forum_reaction | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--forum_reaction" "css_element" should exist
    And I should see "multiple times" in the ".block_nudger" "css_element"
    And ".block_nudger_preview_card" "css_element" should exist in the ".block_nudger_nudge--forum_reaction" "css_element"
    And I should see "How does caching work" in the ".block_nudger_preview_card" "css_element"
    And ".block_nudger_btn--primary" "css_element" should exist in the ".block_nudger_nudge--forum_reaction" "css_element"
    And I should see "Go to discussion" in the ".block_nudger_nudge--forum_reaction" "css_element"

  @javascript
  Scenario: Nudge shows entry points tips
    Given the following "block_nudger > nudges" exist:
      | user     | course | nudgetype      | state  |
      | student1 | C1     | forum_reaction | active |
    When I am on the "Course 1" course page logged in as student1
    Then ".block_nudger_nudge--forum_reaction" "css_element" should exist
    And ".block_nudger_recommended_steps" "css_element" should exist in the ".block_nudger_nudge--forum_reaction" "css_element"
    And I should see "Easy entry points" in the ".block_nudger_nudge--forum_reaction" "css_element"
    And ".block_nudger_checklist" "css_element" should exist in the ".block_nudger_nudge--forum_reaction" "css_element"
