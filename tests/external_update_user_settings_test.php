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

use block_nudger\external\update_user_settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the update_user_settings webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\update_user_settings
 * @runTestsInSeparateProcesses
 */
final class external_update_user_settings_test extends \advanced_testcase {

    /**
     * Test that execute enables nudges when disabled=false.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     */
    public function test_execute_enables_nudges(): void {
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

        // First disable nudges.
        set_user_preference("block_nudger_disabled_{$course->id}", 1, $user->id);

        // Execute webservice to enable nudges.
        $result = update_user_settings::execute($course->id, false);

        // Verify result.
        $this->assertTrue($result['success']);
        $this->assertFalse($result['disabled']);

        // Verify preference was updated.
        $pref = get_user_preferences("block_nudger_disabled_{$course->id}", null, $user->id);
        $this->assertEquals(0, $pref);
    }

    /**
     * Test that execute disables nudges when disabled=true.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     */
    public function test_execute_disables_nudges(): void {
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

        // Execute webservice to disable nudges.
        $result = update_user_settings::execute($course->id, true);

        // Verify result.
        $this->assertTrue($result['success']);
        $this->assertTrue($result['disabled']);

        // Verify preference was set.
        $pref = get_user_preferences("block_nudger_disabled_{$course->id}", null, $user->id);
        $this->assertEquals(1, $pref);
    }

    /**
     * Test that execute stores the preference correctly.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     */
    public function test_execute_stores_preference(): void {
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

        // Verify no preference exists initially.
        $pref = get_user_preferences("block_nudger_disabled_{$course->id}", null, $user->id);
        $this->assertNull($pref);

        // Execute webservice.
        update_user_settings::execute($course->id, true);

        // Verify preference was stored with correct key format.
        $pref = get_user_preferences("block_nudger_disabled_{$course->id}", null, $user->id);
        $this->assertNotNull($pref);
        $this->assertEquals(1, $pref);
    }

    /**
     * Test that execute toggles preference correctly.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     */
    public function test_execute_toggles_preference(): void {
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

        // Toggle to disabled.
        $result1 = update_user_settings::execute($course->id, true);
        $this->assertTrue($result1['disabled']);

        // Toggle back to enabled.
        $result2 = update_user_settings::execute($course->id, false);
        $this->assertFalse($result2['disabled']);

        // Toggle to disabled again.
        $result3 = update_user_settings::execute($course->id, true);
        $this->assertTrue($result3['disabled']);

        // Verify final state.
        $pref = get_user_preferences("block_nudger_disabled_{$course->id}", null, $user->id);
        $this->assertEquals(1, $pref);
    }

    /**
     * Test that execute fires nudges_preference_changed event.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     */
    public function test_execute_fires_preference_changed_event(): void {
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

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice.
        update_user_settings::execute($course->id, true);

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Find the nudges_preference_changed event.
        $prefevent = null;
        foreach ($events as $event) {
            if ($event instanceof \block_nudger\event\nudges_preference_changed) {
                $prefevent = $event;
                break;
            }
        }

        $this->assertNotNull($prefevent, 'nudges_preference_changed event should be triggered');
    }

    /**
     * Test that execute requires the readnudge capability.
     *
     * @covers \block_nudger\external\update_user_settings::execute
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

        // Do NOT grant the capability - should fail.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:readnudge', CAP_PROHIBIT, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        update_user_settings::execute($course->id, true);
    }

    /**
     * Test that execute validates course context.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     */
    public function test_execute_validates_course_context(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        $this->setUser($user);

        // Use invalid course ID.
        $this->expectException(\dml_exception::class);
        update_user_settings::execute(999999, true);
    }

    /**
     * Test that execute returns correct structure.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     * @covers \block_nudger\external\update_user_settings::execute_returns
     */
    public function test_execute_returns_correct_structure(): void {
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

        // Execute and verify return structure.
        $result = update_user_settings::execute($course->id, true);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        $this->assertArrayHasKey('disabled', $result);
        $this->assertIsBool($result['success']);
        $this->assertIsBool($result['disabled']);
    }

    /**
     * Test that settings are isolated per course.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     */
    public function test_execute_course_isolation(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $generator->enrol_user($user->id, $course1->id, 'student');
        $generator->enrol_user($user->id, $course2->id, 'student');

        $this->setUser($user);

        // Grant capability for both courses.
        $coursecontext1 = \context_course::instance($course1->id);
        $coursecontext2 = \context_course::instance($course2->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext1->id);
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext2->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Disable nudges for course1 only.
        update_user_settings::execute($course1->id, true);

        // Verify course1 is disabled but course2 is not.
        $pref1 = get_user_preferences("block_nudger_disabled_{$course1->id}", 0, $user->id);
        $pref2 = get_user_preferences("block_nudger_disabled_{$course2->id}", 0, $user->id);

        $this->assertEquals(1, $pref1);
        $this->assertEquals(0, $pref2);
    }

    /**
     * Test that settings are isolated per user.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     */
    public function test_execute_user_isolation(): void {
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

        // User1 disables nudges.
        $this->setUser($user1);
        update_user_settings::execute($course->id, true);

        // User2 keeps nudges enabled.
        $this->setUser($user2);
        update_user_settings::execute($course->id, false);

        // Verify isolation.
        $pref1 = get_user_preferences("block_nudger_disabled_{$course->id}", 0, $user1->id);
        $pref2 = get_user_preferences("block_nudger_disabled_{$course->id}", 0, $user2->id);

        $this->assertEquals(1, $pref1);
        $this->assertEquals(0, $pref2);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\update_user_settings::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = update_user_settings::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('courseid', $keys);
        $this->assertArrayHasKey('disabled', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['courseid']);
        $this->assertInstanceOf(\external_value::class, $keys['disabled']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\update_user_settings::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = update_user_settings::execute_returns();

        $this->assertInstanceOf(\external_single_structure::class, $returns);

        $keys = $returns->keys;
        $this->assertArrayHasKey('success', $keys);
        $this->assertArrayHasKey('disabled', $keys);
    }

    /**
     * Test that event contains courseid and disabled state.
     *
     * @covers \block_nudger\external\update_user_settings::execute
     */
    public function test_execute_event_contains_disabled_state(): void {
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

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice to disable nudges.
        update_user_settings::execute($course->id, true);

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Find the nudges_preference_changed event.
        $prefevent = null;
        foreach ($events as $event) {
            if ($event instanceof \block_nudger\event\nudges_preference_changed) {
                $prefevent = $event;
                break;
            }
        }

        $this->assertNotNull($prefevent, 'Event should be triggered');

        // Verify event data contains courseid and disabled state.
        $data = $prefevent->get_data();
        $this->assertArrayHasKey('other', $data);
        $this->assertArrayHasKey('courseid', $data['other']);
        $this->assertArrayHasKey('disabled', $data['other']);
        $this->assertEquals($course->id, $data['other']['courseid']);
        $this->assertTrue($data['other']['disabled']);
    }
}
