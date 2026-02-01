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

use block_nudger\external\read_nudge;
use block_nudger\nudge\nudge;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the read_nudge webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\read_nudge
 * @runTestsInSeparateProcesses
 */
final class external_read_nudge_test extends \advanced_testcase {

    /**
     * Test that execute returns active nudges for a user.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_returns_active_nudges(): void {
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
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        $result = read_nudge::execute(10, $course->id);

        // Verify result is valid JSON.
        $nudges = json_decode($result, true);
        $this->assertIsArray($nudges);
        $this->assertCount(1, $nudges);
        $this->assertEquals('exam_prep_activate', $nudges[0]['nudgetype']);
    }

    /**
     * Test that execute respects the limit parameter.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_respects_limit(): void {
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

        // Create 3 active nudges.
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('block_nudger_nudges', [
                'userid' => $user->id,
                'courseid' => $course->id,
                'nudgetype' => 'exam_prep_activate',
                'state' => nudge::STATE_ACTIVE,
                'queueposition' => 0,
                'priority' => nudge::PRIORITY_NORMAL,
                'triggerinfo' => 'test_trigger_' . $i,
                'timecreated' => time() - HOURSECS + $i,
                'timemodified' => time() - HOURSECS + $i,
                'usermodified' => $user->id,
            ]);
        }

        // Request only 2 nudges.
        $result = read_nudge::execute(2, $course->id);

        // Verify only 2 nudges returned.
        $nudges = json_decode($result, true);
        $this->assertIsArray($nudges);
        $this->assertCount(2, $nudges);
    }

    /**
     * Test that execute filters by course.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_filters_by_course(): void {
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

        // Create nudges in both courses.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course1->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course2->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Request nudges for course1.
        $result = read_nudge::execute(10, $course1->id);
        $nudges = json_decode($result, true);

        // Verify only course1 nudge returned.
        $this->assertCount(1, $nudges);
        $this->assertEquals('exam_prep_activate', $nudges[0]['nudgetype']);
    }

    /**
     * Test that execute respects user disabled preference.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_respects_user_disabled(): void {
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
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Disable nudges for this user in this course.
        \block_nudger\local\nudge_rules::set_disabled($user->id, $course->id, true);

        // Execute webservice.
        $result = read_nudge::execute(10, $course->id);

        // Verify empty array returned when disabled.
        $nudges = json_decode($result, true);
        $this->assertIsArray($nudges);
        $this->assertCount(0, $nudges);
    }

    /**
     * Test that execute only returns nudges with queueposition 0 or NULL.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_handles_queue(): void {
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

        // Create a displayed nudge (queueposition = 0).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger_displayed',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Create a queued nudge (queueposition = 1).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 1,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger_queued',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        $result = read_nudge::execute(10, $course->id);
        $nudges = json_decode($result, true);

        // Verify only displayed nudge returned.
        $this->assertCount(1, $nudges);
        $this->assertEquals('exam_prep_activate', $nudges[0]['nudgetype']);
    }

    /**
     * Test that execute handles snooze_until correctly.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_handles_snooze(): void {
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

        // Create nudge with future snooze_until (should be hidden).
        $snoozedcheckeditems = json_encode(['snooze_until' => time() + HOURSECS]);
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'group_activity_reminder',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'checkeditems' => $snoozedcheckeditems,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Create nudge without snooze (should be visible).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        $result = read_nudge::execute(10, $course->id);
        $nudges = json_decode($result, true);

        // Verify only non-snoozed nudge returned.
        $this->assertCount(1, $nudges);
        $this->assertEquals('exam_prep_activate', $nudges[0]['nudgetype']);
    }

    /**
     * Test that execute excludes expired nudges.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_excludes_expired(): void {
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

        // Create an expired nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'dateexpires' => time() - HOURSECS, // Expired 1 hour ago.
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - DAYSECS,
            'timemodified' => time() - DAYSECS,
            'usermodified' => $user->id,
        ]);

        // Create a non-expired nudge (using exam_generic to avoid debug output).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH,
            'dateexpires' => time() + DAYSECS, // Expires tomorrow.
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice (reset debugging to ignore debug output from nudge classes).
        $this->resetDebugging();
        $result = read_nudge::execute(10, $course->id);
        $this->resetDebugging();
        $nudges = json_decode($result, true);

        // Verify only non-expired nudge returned.
        $this->assertCount(1, $nudges);
        $this->assertEquals('exam_generic', $nudges[0]['nudgetype']);
    }

    /**
     * Test that execute orders nudges by priority then by timecreated.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_orders_by_priority(): void {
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

        // Create nudges with different priorities (in wrong order).
        // Use exam_prep_activate (PRIORITY_NORMAL = 50) and exam_generic (PRIORITY_HIGH = 30).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL, // Lower priority (50).
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_HIGH, // Higher priority (30).
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice (reset debugging to ignore debug output from nudge classes).
        $this->resetDebugging();
        $result = read_nudge::execute(10, $course->id);
        $this->resetDebugging();
        $nudges = json_decode($result, true);

        // Verify high priority nudge comes first.
        $this->assertCount(2, $nudges);
        $this->assertEquals('exam_generic', $nudges[0]['nudgetype']);
        $this->assertEquals('exam_prep_activate', $nudges[1]['nudgetype']);
    }

    /**
     * Test that execute returns empty array when no nudges exist.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_returns_empty_for_no_nudges(): void {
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

        // Execute webservice (no nudges created).
        $result = read_nudge::execute(10, $course->id);

        // Verify empty array returned.
        $nudges = json_decode($result, true);
        $this->assertIsArray($nudges);
        $this->assertCount(0, $nudges);
    }

    /**
     * Test that execute throws exception for invalid course ID.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_rejects_invalid_course(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        $this->setUser($user);

        // Test with invalid course ID (0).
        $this->expectException(\invalid_parameter_exception::class);
        read_nudge::execute(10, 0);
    }

    /**
     * Test that execute throws exception for non-existent course.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_execute_rejects_nonexistent_course(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        $this->setUser($user);

        // Test with non-existent course ID.
        $this->expectException(\moodle_exception::class);
        read_nudge::execute(10, 999999);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\read_nudge::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = read_nudge::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('limit', $keys);
        $this->assertArrayHasKey('courseid', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['limit']);
        $this->assertInstanceOf(\external_value::class, $keys['courseid']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\read_nudge::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = read_nudge::execute_returns();

        $this->assertInstanceOf(\external_value::class, $returns);
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\read_nudge::execute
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
        read_nudge::execute(10, $course->id);
    }
}
