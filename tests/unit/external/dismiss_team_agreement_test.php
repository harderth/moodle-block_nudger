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

use block_nudger\external\dismiss_team_agreement;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the dismiss_team_agreement webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\dismiss_team_agreement
 * @runTestsInSeparateProcesses
 */
final class dismiss_team_agreement_test extends \advanced_testcase {
    /**
     * Test that execute dismisses an existing agreement.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_dismisses_existing_agreement(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create group and add user.
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an existing agreement with status 'saved'.
        $insertid = $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Test notes',
            'nextmeeting' => 'Test meeting',
            'status' => 'saved',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Verify status is 'saved'.
        $record = $DB->get_record('block_nudger_team_agreements', ['id' => $insertid]);
        $this->assertEquals('saved', $record->status);

        // Execute webservice.
        $result = dismiss_team_agreement::execute($group->id);

        // Verify result.
        $this->assertTrue($result);

        // Verify status changed to 'dismissed'.
        $record = $DB->get_record('block_nudger_team_agreements', ['id' => $insertid]);
        $this->assertEquals('dismissed', $record->status);
    }

    /**
     * Test that execute is idempotent when no agreement exists.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_idempotent_when_no_agreement(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create group and add user.
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Verify no agreement exists.
        $existingcount = $DB->count_records('block_nudger_team_agreements', ['groupid' => $group->id]);
        $this->assertEquals(0, $existingcount);

        // Execute webservice - should return true even without existing agreement.
        $result = dismiss_team_agreement::execute($group->id);

        // Verify result is true (idempotent behavior).
        $this->assertTrue($result);
    }

    /**
     * Test that execute is idempotent when agreement is already dismissed.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_idempotent_when_already_dismissed(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create group and add user.
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an already dismissed agreement.
        $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Test notes',
            'nextmeeting' => 'Test meeting',
            'status' => 'dismissed',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Execute webservice multiple times.
        $result1 = dismiss_team_agreement::execute($group->id);
        $result2 = dismiss_team_agreement::execute($group->id);

        // Both should return true (idempotent).
        $this->assertTrue($result1);
        $this->assertTrue($result2);
    }

    /**
     * Test that execute requires group membership.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_requires_group_membership(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create group but do NOT add user to it.
        $group = $generator->create_group(['courseid' => $course->id]);

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Should throw exception because user is not a group member.
        $this->expectException(\moodle_exception::class);
        dismiss_team_agreement::execute($group->id);
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_requires_capability(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create group and add user.
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Do NOT grant the capability - should fail.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_PROHIBIT, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        dismiss_team_agreement::execute($group->id);
    }

    /**
     * Test that execute fires team_agreement_updated event with action='dismissed'.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_fires_team_agreement_updated_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create group and add user.
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an existing agreement.
        $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Test notes',
            'nextmeeting' => 'Test meeting',
            'status' => 'saved',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice.
        dismiss_team_agreement::execute($group->id);

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Find the team_agreement_updated event.
        $agreementevent = null;
        foreach ($events as $event) {
            if ($event instanceof \block_nudger\event\team_agreement_updated) {
                $agreementevent = $event;
                break;
            }
        }

        $this->assertNotNull($agreementevent, 'team_agreement_updated event should be triggered');

        // Verify action is 'dismissed'.
        $data = $agreementevent->get_data();
        $this->assertEquals('dismissed', $data['other']['action']);
        $this->assertEquals($group->id, $data['other']['groupid']);
    }

    /**
     * Test that execute validates groupid and rejects invalid values.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_validates_groupid(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        $this->setUser($user);

        // Use invalid (zero) group ID.
        $this->expectException(\invalid_parameter_exception::class);
        dismiss_team_agreement::execute(0);
    }

    /**
     * Test that execute validates group exists.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_validates_group_exists(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        $this->setUser($user);

        // Use non-existent group ID.
        $this->expectException(\dml_exception::class);
        dismiss_team_agreement::execute(999999);
    }

    /**
     * Test that execute updates timemodified.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_updates_timemodified(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create group and add user.
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an existing agreement with old timestamp.
        $oldtime = time() - DAYSECS;
        $insertid = $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Test notes',
            'nextmeeting' => 'Test meeting',
            'status' => 'saved',
            'timecreated' => $oldtime,
            'timemodified' => $oldtime,
            'usermodified' => $user->id,
        ]);

        $beforedismiss = time();

        // Execute webservice.
        dismiss_team_agreement::execute($group->id);

        // Verify timemodified was updated.
        $record = $DB->get_record('block_nudger_team_agreements', ['id' => $insertid]);
        $this->assertGreaterThanOrEqual($beforedismiss, $record->timemodified);
        $this->assertEquals($oldtime, $record->timecreated); // Timecreated should not change.
    }

    /**
     * Test that execute returns boolean true.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_returns_true(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create group and add user.
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an existing agreement.
        $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Test notes',
            'nextmeeting' => 'Test meeting',
            'status' => 'saved',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute and verify return type.
        $result = dismiss_team_agreement::execute($group->id);

        $this->assertIsBool($result);
        $this->assertTrue($result);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = dismiss_team_agreement::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('groupid', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['groupid']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = dismiss_team_agreement::execute_returns();

        $this->assertInstanceOf(\external_value::class, $returns);
    }

    /**
     * Test that dismissing agreement for large group (>6 members) throws exception.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_rejects_large_group(): void {
        global $DB;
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

        // Create an existing agreement for the large group.
        $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $users[0]->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => '',
            'nextmeeting' => '',
            'status' => 'saved',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $this->setUser($users[0]);

        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('Team agreements are only available for groups with up to 6 members.');
        dismiss_team_agreement::execute($group->id);
    }

    /**
     * Test that dismissing agreement for small group (<=6 members) succeeds.
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_accepts_small_group(): void {
        global $DB;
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

        $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $users[0]->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'notes',
            'nextmeeting' => '',
            'status' => 'saved',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $this->setUser($users[0]);

        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $result = dismiss_team_agreement::execute($group->id);
        $this->assertTrue($result);
    }

    /**
     * Test that boundary of exactly 6 members is accepted (small group).
     *
     * @covers \block_nudger\external\dismiss_team_agreement::execute
     */
    public function test_execute_accepts_boundary_6_members(): void {
        global $DB;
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
            'last_edited_by' => $users[0]->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'notes',
            'nextmeeting' => '',
            'status' => 'saved',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $this->setUser($users[0]);

        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $result = dismiss_team_agreement::execute($group->id);
        $this->assertTrue($result);
    }
}
