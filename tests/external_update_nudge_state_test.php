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

use block_nudger\external\update_nudge_state;
use block_nudger\nudge\nudge;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the update_nudge_state webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\update_nudge_state
 * @runTestsInSeparateProcesses
 */
final class external_update_nudge_state_test extends \advanced_testcase {

    /**
     * Test that execute updates checkeditems JSON.
     *
     * @covers \block_nudger\external\update_nudge_state::execute
     */
    public function test_execute_updates_checkeditems(): void {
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
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'triggerinfo' => 'test_trigger',
            'checkeditems' => null,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice with new checkeditems.
        $checkeditems = json_encode(['step1' => true, 'step2' => false, 'step3' => true]);
        $result = update_nudge_state::execute($nudgeid, $checkeditems);

        // Verify result.
        $this->assertTrue($result);

        // Verify checkeditems was saved.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals($checkeditems, $nudge->checkeditems);

        $decoded = json_decode($nudge->checkeditems, true);
        $this->assertTrue($decoded['step1']);
        $this->assertFalse($decoded['step2']);
        $this->assertTrue($decoded['step3']);
    }

    /**
     * Test that execute validates JSON and rejects invalid input.
     *
     * @covers \block_nudger\external\update_nudge_state::execute
     */
    public function test_execute_validates_json(): void {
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
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Try to update with invalid JSON.
        $invalidjson = '{invalid: json, missing quotes}';

        $this->expectException(\invalid_parameter_exception::class);
        $this->expectExceptionMessage('Invalid JSON in checkeditems');
        update_nudge_state::execute($nudgeid, $invalidjson);
    }

    /**
     * Test that execute triggers nudge_action_taken event.
     *
     * @covers \block_nudger\external\update_nudge_state::execute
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
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice.
        $checkeditems = json_encode(['step1' => true]);
        update_nudge_state::execute($nudgeid, $checkeditems);

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Find the nudge_action_taken event.
        $actionevent = null;
        foreach ($events as $event) {
            if ($event instanceof \block_nudger\event\nudge_action_taken) {
                $actionevent = $event;
                break;
            }
        }

        $this->assertNotNull($actionevent, 'nudge_action_taken event should be triggered');
        $this->assertEquals($nudgeid, $actionevent->objectid);

        // The action should be 'checkbox'.
        $data = $actionevent->get_data();
        $this->assertEquals('checkbox', $data['other']['action']);
    }

    /**
     * Test that execute validates ownership.
     *
     * @covers \block_nudger\external\update_nudge_state::execute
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

        // Grant capability for both users.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create nudge belonging to user1.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        // Set user2 as current user.
        $this->setUser($user2);

        // Should throw exception.
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('You do not have permission');
        update_nudge_state::execute($nudgeid, '{"step1": true}');
    }

    /**
     * Test that execute preserves other nudge fields.
     *
     * @covers \block_nudger\external\update_nudge_state::execute
     */
    public function test_execute_preserves_other_fields(): void {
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

        $originaltime = time() - DAYSECS;
        $originalexpires = time() + WEEKSECS;

        // Create an active nudge with various fields set.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'dateexpires' => $originalexpires,
            'triggerinfo' => 'original_trigger_info',
            'checkeditems' => '{"old": true}',
            'timecreated' => $originaltime,
            'timemodified' => $originaltime,
            'usermodified' => $user->id,
        ]);

        // Execute webservice with new checkeditems.
        $newcheckeditems = json_encode(['new' => true, 'updated' => 'value']);
        update_nudge_state::execute($nudgeid, $newcheckeditems);

        // Verify other fields are preserved.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
        $this->assertEquals(0, $nudge->queueposition);
        $this->assertEquals(nudge::PRIORITY_HIGH, $nudge->priority);
        $this->assertEquals($originalexpires, $nudge->dateexpires);
        $this->assertEquals('original_trigger_info', $nudge->triggerinfo);
        $this->assertEquals($originaltime, $nudge->timecreated);

        // Only checkeditems and timemodified should change.
        $this->assertEquals($newcheckeditems, $nudge->checkeditems);
        $this->assertGreaterThan($originaltime, $nudge->timemodified);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\update_nudge_state::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = update_nudge_state::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('nudgeid', $keys);
        $this->assertArrayHasKey('checkeditems', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['nudgeid']);
        $this->assertInstanceOf(\external_value::class, $keys['checkeditems']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\update_nudge_state::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = update_nudge_state::execute_returns();

        $this->assertInstanceOf(\external_value::class, $returns);
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\update_nudge_state::execute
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
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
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
        update_nudge_state::execute($nudgeid, '{"step1": true}');
    }

    /**
     * Test that execute works with empty JSON object.
     *
     * @covers \block_nudger\external\update_nudge_state::execute
     */
    public function test_execute_accepts_empty_json_object(): void {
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
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'checkeditems' => '{"old": true}',
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice with empty JSON object.
        $result = update_nudge_state::execute($nudgeid, '{}');

        // Verify result.
        $this->assertTrue($result);

        // Verify checkeditems was updated.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals('{}', $nudge->checkeditems);
    }

    /**
     * Test that execute works with snooze_until field in checkeditems.
     *
     * @covers \block_nudger\external\update_nudge_state::execute
     */
    public function test_execute_handles_snooze_until(): void {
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
            'nudgetype' => 'group_activity_reminder',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice with snooze_until.
        $snoozeuntil = time() + (3 * DAYSECS);
        $checkeditems = json_encode(['snooze_until' => $snoozeuntil]);
        $result = update_nudge_state::execute($nudgeid, $checkeditems);

        // Verify result.
        $this->assertTrue($result);

        // Verify checkeditems contains snooze_until.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $decoded = json_decode($nudge->checkeditems, true);
        $this->assertEquals($snoozeuntil, $decoded['snooze_until']);
    }
}
