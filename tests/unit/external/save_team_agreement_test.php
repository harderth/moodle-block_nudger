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

use block_nudger\external\save_team_agreement;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the save_team_agreement webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\save_team_agreement
 * @runTestsInSeparateProcesses
 */
final class save_team_agreement_test extends \advanced_testcase {
    /**
     * Test that execute creates a new agreement when none exists.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_creates_new_agreement(): void {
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

        // Verify no agreement exists yet.
        $existingcount = $DB->count_records('block_nudger_team_agreements', [
            'groupid' => $group->id,
        ]);
        $this->assertEquals(0, $existingcount);

        // Execute webservice.
        $notes = 'Complete project by end of semester';
        $nextmeeting = 'Monday 10:00';
        $result = save_team_agreement::execute($group->id, $notes, $nextmeeting);

        // Verify result.
        $this->assertTrue($result);

        // Verify record was created.
        $record = $DB->get_record('block_nudger_team_agreements', [
            'groupid' => $group->id,
        ]);
        $this->assertNotFalse($record);
        $this->assertEquals($notes, $record->notes);
        $this->assertEquals($nextmeeting, $record->nextmeeting);
    }

    /**
     * Test that execute updates existing agreement without creating a duplicate.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_updates_existing_agreement(): void {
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

        // Create initial agreement.
        $now = time();
        $insertid = $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Original notes',
            'nextmeeting' => 'Original meeting',
            'status' => 'saved',
            'timecreated' => $now - HOURSECS,
            'timemodified' => $now - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Execute webservice with updated values.
        $newnotes = 'Updated notes';
        $newnextmeeting = 'Updated meeting time';
        $result = save_team_agreement::execute($group->id, $newnotes, $newnextmeeting);

        // Verify result.
        $this->assertTrue($result);

        // Verify only one record exists (no duplicate).
        $count = $DB->count_records('block_nudger_team_agreements', [
            'groupid' => $group->id,
        ]);
        $this->assertEquals(1, $count);

        // Verify values were updated.
        $record = $DB->get_record('block_nudger_team_agreements', ['id' => $insertid]);
        $this->assertEquals($newnotes, $record->notes);
        $this->assertEquals($newnextmeeting, $record->nextmeeting);
    }

    /**
     * Test that execute requires group membership.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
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
        save_team_agreement::execute($group->id, 'Notes', 'Meeting');
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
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
        save_team_agreement::execute($group->id, 'Notes', 'Meeting');
    }

    /**
     * Test that execute fires team_agreement_updated event with action='edited'.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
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

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice.
        save_team_agreement::execute($group->id, 'Notes', 'Meeting');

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

        // Verify action is 'edited'.
        $data = $agreementevent->get_data();
        $this->assertEquals('edited', $data['other']['action']);
        $this->assertEquals($group->id, $data['other']['groupid']);
    }

    /**
     * Test that execute validates groupid and rejects invalid values.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_validates_groupid(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        $this->setUser($user);

        // Use invalid (zero) group ID.
        $this->expectException(\invalid_parameter_exception::class);
        save_team_agreement::execute(0, 'Notes', 'Meeting');
    }

    /**
     * Test that execute validates group exists.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_validates_group_exists(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        $this->setUser($user);

        // Use non-existent group ID.
        $this->expectException(\moodle_exception::class);
        save_team_agreement::execute(999999, 'Notes', 'Meeting');
    }

    /**
     * Test that execute stores all fields correctly.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_stores_all_fields(): void {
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

        // Execute webservice with specific values.
        $notes = 'Test notes with special chars: and umlauts äöü';
        $nextmeeting = 'Friday at 14:00 (remote)';
        save_team_agreement::execute($group->id, $notes, $nextmeeting);

        // Verify all fields were stored correctly.
        $record = $DB->get_record('block_nudger_team_agreements', [
            'groupid' => $group->id,
        ]);

        $this->assertEquals($notes, $record->notes);
        $this->assertEquals($nextmeeting, $record->nextmeeting);
        $this->assertEquals($user->id, $record->last_edited_by);
        $this->assertEquals($group->id, $record->groupid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals($user->id, $record->usermodified);
    }

    /**
     * Test that execute sets status to 'saved'.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_sets_status_to_saved(): void {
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

        // Execute webservice.
        save_team_agreement::execute($group->id, 'Notes', 'Meeting');

        // Verify status is 'saved'.
        $record = $DB->get_record('block_nudger_team_agreements', [
            'groupid' => $group->id,
        ]);
        $this->assertEquals('saved', $record->status);
    }

    /**
     * Test that execute updates timemodified.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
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

        // Create initial agreement with old timestamp.
        $oldtime = time() - DAYSECS;
        $insertid = $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Original notes',
            'nextmeeting' => 'Original meeting',
            'status' => 'saved',
            'timecreated' => $oldtime,
            'timemodified' => $oldtime,
            'usermodified' => $user->id,
        ]);

        $beforeupdate = time();

        // Execute webservice to update.
        save_team_agreement::execute($group->id, 'New notes', 'New meeting');

        // Verify timemodified was updated.
        $record = $DB->get_record('block_nudger_team_agreements', ['id' => $insertid]);
        $this->assertGreaterThanOrEqual($beforeupdate, $record->timemodified);
        $this->assertEquals($oldtime, $record->timecreated); // Timecreated should not change.
    }

    /**
     * Test that execute returns boolean true.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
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

        // Execute and verify return type.
        $result = save_team_agreement::execute($group->id, 'Notes', 'Meeting');

        $this->assertIsBool($result);
        $this->assertTrue($result);
    }

    /**
     * Test that execute can revive a dismissed agreement (status changes to 'saved').
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_can_revive_dismissed_agreement(): void {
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

        // Create a dismissed agreement.
        $insertid = $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Old notes',
            'nextmeeting' => 'Old meeting',
            'status' => 'dismissed',
            'timecreated' => time() - DAYSECS,
            'timemodified' => time() - DAYSECS,
            'usermodified' => $user->id,
        ]);

        // Execute webservice to revive the agreement.
        save_team_agreement::execute($group->id, 'Revived notes', 'Revived meeting');

        // Verify status changed back to 'saved'.
        $record = $DB->get_record('block_nudger_team_agreements', ['id' => $insertid]);
        $this->assertEquals('saved', $record->status);
        $this->assertEquals('Revived notes', $record->notes);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\save_team_agreement::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = save_team_agreement::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('groupid', $keys);
        $this->assertArrayHasKey('notes', $keys);
        $this->assertArrayHasKey('nextmeeting', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['groupid']);
        $this->assertInstanceOf(\external_value::class, $keys['notes']);
        $this->assertInstanceOf(\external_value::class, $keys['nextmeeting']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\save_team_agreement::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = save_team_agreement::execute_returns();

        $this->assertInstanceOf(\external_value::class, $returns);
    }

    /**
     * Test that saving agreement for large group (>6 members) throws exception.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_rejects_large_group(): void {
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

        $this->setUser($users[0]);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('Team agreements are only available for groups with up to 6 members.');
        save_team_agreement::execute($group->id, 'notes', '');
    }

    /**
     * Test that saving agreement for small group (<=6 members) succeeds.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_accepts_small_group(): void {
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

        $this->setUser($users[0]);

        $result = save_team_agreement::execute($group->id, 'notes', '');
        $this->assertTrue($result);
    }

    /**
     * Test that exactly 6 members (boundary) is accepted.
     *
     * @covers \block_nudger\external\save_team_agreement::execute
     */
    public function test_execute_accepts_boundary_6_members(): void {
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

        $this->setUser($users[0]);

        $result = save_team_agreement::execute($group->id, 'test notes', '');
        $this->assertTrue($result);
    }
}
