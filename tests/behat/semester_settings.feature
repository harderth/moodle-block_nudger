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

@block @block_nudger @block_nudger_semester_settings
Feature: Semester start configuration prompt
  In order to make the plugin work after installation
  As an administrator
  I need to be prompted to configure the semester start date

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "blocks" exist:
      | blockname | contextlevel | reference | pagetypepattern | defaultregion |
      | nudger    | Course       | C1        | course-view-*   | side-pre      |

  @javascript
  Scenario: Administrator is warned when the semester start date is not configured
    When I am on the "Course 1" course page logged in as admin
    Then I should see "semester start date has not been set" in the ".block_nudger" "css_element"

  @javascript
  Scenario: The warning disappears once the semester start date is configured
    Given the nudger semester start date is set to "2026-03-23"
    When I am on the "Course 1" course page logged in as admin
    Then I should not see "semester start date has not been set"

  @javascript
  Scenario: Students never see the configuration warning
    When I am on the "Course 1" course page logged in as student1
    Then I should not see "semester start date has not been set"

  @javascript
  Scenario: The semester start setting is available on the admin settings page
    When I log in as "admin"
    And I navigate to "Plugins > Blocks > Contextual Nudges for Students" in site administration
    Then I should see "Semester start date"
    And I should see "Semester length"
