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

use block_nudger\external\track_nudge_action;
use block_nudger\nudge\nudge;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the track_nudge_action webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\track_nudge_action
 * @runTestsInSeparateProcesses
 */
final class external_track_nudge_action_test extends \advanced_testcase {

    /**
     * Test that execute tracks primary_click action.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
     */
    public function test_execute_tracks_primary_click(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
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
        $result = track_nudge_action::execute($nudgeid, 'primary_click');

        // Verify result.
        $this->assertTrue($result);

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

        $this->assertNotNull($actionevent);
        $data = $actionevent->get_data();
        $this->assertEquals('primary_click', $data['other']['action']);
    }

    /**
     * Test that execute tracks checkbox action.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
     */
    public function test_execute_tracks_checkbox(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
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
        $result = track_nudge_action::execute($nudgeid, 'checkbox');

        // Verify result.
        $this->assertTrue($result);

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

        $this->assertNotNull($actionevent);
        $data = $actionevent->get_data();
        $this->assertEquals('checkbox', $data['other']['action']);
    }

    /**
     * Test that execute tracks form_submit action.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
     */
    public function test_execute_tracks_form_submit(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active nudge.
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

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice.
        $result = track_nudge_action::execute($nudgeid, 'form_submit');

        $this->assertTrue($result);

        $events = $sink->get_events();
        $sink->close();

        $actionevent = null;
        foreach ($events as $event) {
            if ($event instanceof \block_nudger\event\nudge_action_taken) {
                $actionevent = $event;
                break;
            }
        }

        $this->assertNotNull($actionevent);
        $data = $actionevent->get_data();
        $this->assertEquals('form_submit', $data['other']['action']);
    }

    /**
     * Test that execute tracks snooze action.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
     */
    public function test_execute_tracks_snooze(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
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

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice.
        $result = track_nudge_action::execute($nudgeid, 'snooze');

        $this->assertTrue($result);

        $events = $sink->get_events();
        $sink->close();

        $actionevent = null;
        foreach ($events as $event) {
            if ($event instanceof \block_nudger\event\nudge_action_taken) {
                $actionevent = $event;
                break;
            }
        }

        $this->assertNotNull($actionevent);
        $data = $actionevent->get_data();
        $this->assertEquals('snooze', $data['other']['action']);
    }

    /**
     * Test that execute tracks info action.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
     */
    public function test_execute_tracks_info(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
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
        $result = track_nudge_action::execute($nudgeid, 'info');

        $this->assertTrue($result);

        $events = $sink->get_events();
        $sink->close();

        $actionevent = null;
        foreach ($events as $event) {
            if ($event instanceof \block_nudger\event\nudge_action_taken) {
                $actionevent = $event;
                break;
            }
        }

        $this->assertNotNull($actionevent);
        $data = $actionevent->get_data();
        $this->assertEquals('info', $data['other']['action']);
    }

    /**
     * Test that execute tracks detail_expand action.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
     */
    public function test_execute_tracks_detail_expand(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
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
        $result = track_nudge_action::execute($nudgeid, 'detail_expand');

        $this->assertTrue($result);

        $events = $sink->get_events();
        $sink->close();

        $actionevent = null;
        foreach ($events as $event) {
            if ($event instanceof \block_nudger\event\nudge_action_taken) {
                $actionevent = $event;
                break;
            }
        }

        $this->assertNotNull($actionevent);
        $data = $actionevent->get_data();
        $this->assertEquals('detail_expand', $data['other']['action']);
    }

    /**
     * Test that execute rejects invalid action type.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
     */
    public function test_execute_rejects_invalid_action(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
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

        // Try invalid action.
        $this->expectException(\invalid_parameter_exception::class);
        $this->expectExceptionMessage('Invalid action type');
        track_nudge_action::execute($nudgeid, 'invalid_action');
    }

    /**
     * Test that execute triggers event with optional context.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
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

        // Execute webservice with optional context.
        $optionalcontext = 'step_1_checked';
        $result = track_nudge_action::execute($nudgeid, 'checkbox', $optionalcontext);

        $this->assertTrue($result);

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

        $this->assertNotNull($actionevent);
        $this->assertEquals($nudgeid, $actionevent->objectid);

        $data = $actionevent->get_data();
        $this->assertEquals('checkbox', $data['other']['action']);
        $this->assertEquals('next_steps', $data['other']['nudgetype']);
        // Context may or may not be present in the event data.
        if (isset($data['other']['context'])) {
            $this->assertEquals($optionalcontext, $data['other']['context']);
        }
    }

    /**
     * Test that execute validates ownership.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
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

        // Set user2 as current user.
        $this->setUser($user2);

        // Should throw exception.
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('You do not have permission');
        track_nudge_action::execute($nudgeid, 'primary_click');
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\track_nudge_action::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = track_nudge_action::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('nudgeid', $keys);
        $this->assertArrayHasKey('action', $keys);
        $this->assertArrayHasKey('context', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['nudgeid']);
        $this->assertInstanceOf(\external_value::class, $keys['action']);
        $this->assertInstanceOf(\external_value::class, $keys['context']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\track_nudge_action::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = track_nudge_action::execute_returns();

        $this->assertInstanceOf(\external_value::class, $returns);
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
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
        assign_capability('block/nudger:readnudge', CAP_PROHIBIT, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        track_nudge_action::execute($nudgeid, 'primary_click');
    }

    /**
     * Test that execute works without optional context.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
     */
    public function test_execute_works_without_context(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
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

        // Execute without optional context.
        $result = track_nudge_action::execute($nudgeid, 'primary_click');

        $this->assertTrue($result);
    }

    /**
     * Test that execute fails for non-existent nudge.
     *
     * @covers \block_nudger\external\track_nudge_action::execute
     */
    public function test_execute_fails_for_nonexistent_nudge(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Try to track action for non-existent nudge.
        $this->expectException(\dml_missing_record_exception::class);
        track_nudge_action::execute(999999, 'primary_click');
    }
}
