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

use block_nudger\external\dismiss_nudge;
use block_nudger\nudge\nudge;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the dismiss_nudge webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\dismiss_nudge
 * @runTestsInSeparateProcesses
 */
final class dismiss_nudge_test extends \advanced_testcase {
    /**
     * Test that execute sets nudge state to inactive.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_sets_inactive(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Verify nudge is active.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);

        // Execute webservice.
        $result = dismiss_nudge::execute($nudgeid);

        // Verify result (webservice returns string '1' or boolean true).
        $this->assertEquals(1, (int)$result);

        // Verify nudge is now inactive.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $nudge->state);
    }

    /**
     * Test that execute validates ownership and rejects other user's nudge.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_validates_ownership(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user1->id, $course->id, 'student');
        $generator->enrol_user($user2->id, $course->id, 'student');

        // Grant capability for user2.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create nudge belonging to user1.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        // Set user2 as current user (trying to dismiss user1's nudge).
        $this->setUser($user2);

        // Should throw exception.
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('You can only dismiss your own nudges');
        dismiss_nudge::execute($nudgeid);
    }

    /**
     * Test that execute sets 72h cooldown after dismissal.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_sets_cooldown(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Verify no cooldown exists.
        $this->assertFalse(\block_nudger\local\nudge_rules::has_cooldown($user->id, $course->id));

        // Create an active nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        dismiss_nudge::execute($nudgeid);

        // Verify cooldown is now set.
        $this->assertTrue(\block_nudger\local\nudge_rules::has_cooldown($user->id, $course->id));
    }

    /**
     * Test that execute triggers nudge_dismissed event.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_triggers_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice.
        dismiss_nudge::execute($nudgeid);

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Find the nudge_dismissed event.
        $dismissevent = null;
        foreach ($events as $event) {
            if ($event instanceof \block_nudger\event\nudge_dismissed) {
                $dismissevent = $event;
                break;
            }
        }

        $this->assertNotNull($dismissevent, 'nudge_dismissed event should be triggered');
        $this->assertEquals($nudgeid, $dismissevent->objectid);
    }

    /**
     * Test that execute handles exam_prep_activate phase-based expiry.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_handles_exam_prep_phases(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active exam_prep_activate nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        dismiss_nudge::execute($nudgeid);

        // Verify nudge was dismissed and has dateexpires set.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $nudge->state);
        // Dateexpires should be set for exam_prep_activate (phase-based).
        $this->assertNotNull($nudge->dateexpires);
        $this->assertGreaterThan(time(), $nudge->dateexpires);
    }

    /**
     * Test that execute fails for invalid nudge ID.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_fails_for_invalid_id(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Try to dismiss non-existent nudge.
        $this->expectException(\dml_missing_record_exception::class);
        dismiss_nudge::execute(999999);
    }

    /**
     * Test that execute fails for other user's nudge.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_fails_for_other_user(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user1->id, $course->id, 'student');
        $generator->enrol_user($user2->id, $course->id, 'student');

        // Grant capability for both users.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create nudge belonging to user1.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        // Try to dismiss as user2.
        $this->setUser($user2);

        $this->expectException(\moodle_exception::class);
        dismiss_nudge::execute($nudgeid);
    }

    /**
     * Test that dismiss of exam_personal at T-14 sets expiry to end of T-14 window.
     *
     * Dismissing at T-14 (13-15 days before exam) should set dateexpires to
     * 12 days before exam, so the T-3 milestone can still trigger later.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_exam_personal_t14_expires_at_window_end(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Exam is 14 days from now (T-14 window).
        $examdate = time() + (14 * DAYSECS);

        // Create exam settings.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Create active exam_personal nudge (as if triggered at T-14).
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'triggerinfo' => 'exam_personal',
            'dateexpires' => $examdate + DAYSECS - 1,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        dismiss_nudge::execute($nudgeid);

        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, (int)$nudge->state);
        $this->assertNotNull($nudge->dateexpires, 'dateexpires must be set after dismissal');

        // Expiry should be at 12 days before exam (end of T-14 window),
        // NOT at exam day. This allows T-3 to trigger later.
        $expectedexpiry = $examdate - (12 * DAYSECS);
        $this->assertEquals($expectedexpiry, (int)$nudge->dateexpires);

        // Verify: expiry is before T-3 window (4 days before exam).
        $t3windowstart = $examdate - (4 * DAYSECS);
        $this->assertLessThan(
            $t3windowstart,
            (int)$nudge->dateexpires,
            'T-14 expiry must end before T-3 window starts'
        );
    }

    /**
     * Test that dismiss of exam_personal at T-3 sets expiry to end of T-3 window.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_exam_personal_t3_expires_at_window_end(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Exam is 3 days from now (T-3 window).
        $examdate = time() + (3 * DAYSECS);

        // Create exam settings.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Create active exam_personal nudge (as if triggered at T-3).
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'triggerinfo' => 'exam_personal',
            'dateexpires' => $examdate + DAYSECS - 1,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        dismiss_nudge::execute($nudgeid);

        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, (int)$nudge->state);
        $this->assertNotNull($nudge->dateexpires, 'dateexpires must be set after dismissal');

        // Expiry should be at 1 day before exam (end of T-3 window).
        $expectedexpiry = $examdate - DAYSECS;
        $this->assertEquals($expectedexpiry, (int)$nudge->dateexpires);
    }

    /**
     * Test that dismissing an already-dismissed nudge is idempotent (no event, no error).
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_already_dismissed_is_idempotent(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // First dismiss — should succeed normally.
        $result1 = dismiss_nudge::execute($nudgeid);
        $this->assertEquals(1, (int)$result1);

        // Verify nudge is now inactive.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, (int)$nudge->state);

        // Start event sink before second dismiss.
        $sink = $this->redirectEvents();

        // Second dismiss — should return true without side effects.
        $result2 = dismiss_nudge::execute($nudgeid);
        $this->assertEquals(1, (int)$result2);

        // Verify no nudge_dismissed event was fired on second call.
        $events = $sink->get_events();
        $sink->close();

        $dismissevents = array_filter($events, function ($event) {
            return $event instanceof \block_nudger\event\nudge_dismissed;
        });
        $this->assertEmpty($dismissevents, 'No nudge_dismissed event should fire for already-dismissed nudge');

        // Verify state is still inactive.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, (int)$nudge->state);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = dismiss_nudge::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('nudgeid', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['nudgeid']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = dismiss_nudge::execute_returns();

        $this->assertInstanceOf(\external_value::class, $returns);
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_requires_capability(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Do NOT grant the capability - should fail.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_PROHIBIT, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        dismiss_nudge::execute($nudgeid);
    }

    /**
     * Test that execute updates timemodified.
     *
     * @covers \block_nudger\external\dismiss_nudge::execute
     */
    public function test_execute_updates_timemodified(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $oldtime = time() - DAYSECS;

        // Create an active nudge with old timemodified.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => $oldtime,
            'timemodified' => $oldtime,
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        dismiss_nudge::execute($nudgeid);

        // Verify timemodified was updated.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertGreaterThan($oldtime, $nudge->timemodified);
    }
}
