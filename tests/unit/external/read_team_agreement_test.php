<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace block_nudger;

use block_nudger\external\read_team_agreement;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for read_team_agreement webservice — group size filtering.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\read_team_agreement
 * @runTestsInSeparateProcesses
 */
final class read_team_agreement_test extends \advanced_testcase {
    /**
     * Test that large group (>6 members) is excluded from team agreement area.
     *
     * @covers \block_nudger\external\read_team_agreement::execute
     */
    public function test_large_group_returns_no_agreement(): void {
        global $DB, $COURSE;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'ITD-HCD']);

        $users = [];
        for ($i = 0; $i < 7; $i++) {
            $u = $generator->create_user();
            $generator->enrol_user($u->id, $course->id, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $u->id]);
            $users[] = $u;
        }

        // Create a saved agreement for the large group.
        $DB->insert_record('block_nudger_team_agreements', [
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Test notes',
            'nextmeeting' => '',
            'status' => 'saved',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $this->setUser($users[0]);
        $COURSE = $course;

        $result = json_decode(read_team_agreement::execute(), true);

        $this->assertFalse($result['hasagreement']);
    }

    /**
     * Test that small group (<=6 members) is included in team agreement area.
     *
     * @covers \block_nudger\external\read_team_agreement::execute
     */
    public function test_small_group_returns_agreement(): void {
        global $DB, $COURSE;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'P1']);

        $users = [];
        for ($i = 0; $i < 4; $i++) {
            $u = $generator->create_user();
            $generator->enrol_user($u->id, $course->id, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $u->id]);
            $users[] = $u;
        }

        // Create a saved agreement for the small group.
        $DB->insert_record('block_nudger_team_agreements', [
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Test notes',
            'nextmeeting' => '',
            'status' => 'saved',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $this->setUser($users[0]);
        $COURSE = $course;

        $result = json_decode(read_team_agreement::execute(), true);

        $this->assertTrue($result['hasagreement']);
        $this->assertEquals($group->id, $result['groupid']);
    }

    /**
     * Test that exactly 6 members (boundary) is treated as small group.
     *
     * @covers \block_nudger\external\read_team_agreement::execute
     */
    public function test_boundary_6_members_is_small_group(): void {
        global $DB, $COURSE;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Boundary Group']);

        $users = [];
        for ($i = 0; $i < 6; $i++) {
            $u = $generator->create_user();
            $generator->enrol_user($u->id, $course->id, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $u->id]);
            $users[] = $u;
        }

        $DB->insert_record('block_nudger_team_agreements', [
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Test notes',
            'nextmeeting' => '',
            'status' => 'saved',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $this->setUser($users[0]);
        $COURSE = $course;

        $result = json_decode(read_team_agreement::execute(), true);

        $this->assertTrue($result['hasagreement']);
    }

    /**
     * Test that when user is in both large and small group, small group agreement is returned.
     *
     * @covers \block_nudger\external\read_team_agreement::execute
     */
    public function test_prefers_small_group_over_large_group(): void {
        global $DB, $COURSE;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Large group (7 members).
        $largegroup = $generator->create_group(['courseid' => $course->id, 'name' => 'ITD-HCD']);
        // Small group (3 members).
        $smallgroup = $generator->create_group(['courseid' => $course->id, 'name' => 'P1']);

        $users = [];
        for ($i = 0; $i < 7; $i++) {
            $u = $generator->create_user();
            $generator->enrol_user($u->id, $course->id, 'student');
            $generator->create_group_member(['groupid' => $largegroup->id, 'userid' => $u->id]);
            if ($i < 3) {
                $generator->create_group_member(['groupid' => $smallgroup->id, 'userid' => $u->id]);
            }
            $users[] = $u;
        }

        // Agreement exists only for small group.
        $DB->insert_record('block_nudger_team_agreements', [
            'groupid' => $smallgroup->id,
            'courseid' => $course->id,
            'notes' => 'Small group notes',
            'nextmeeting' => '',
            'status' => 'saved',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $this->setUser($users[0]);
        $COURSE = $course;

        $result = json_decode(read_team_agreement::execute(), true);

        $this->assertTrue($result['hasagreement']);
        $this->assertEquals($smallgroup->id, $result['groupid']);
    }
}
