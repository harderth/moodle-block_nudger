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

use block_nudger\external\hide_nudge_permanently;
use block_nudger\nudge\nudge;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the hide_nudge_permanently webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\hide_nudge_permanently
 * @runTestsInSeparateProcesses
 */
final class hide_nudge_permanently_test extends \advanced_testcase {
    /**
     * Test that execute sets user preference to hide nudge type.
     *
     * @covers \block_nudger\external\hide_nudge_permanently::execute
     */
    public function test_execute_hides_nudge_type(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Execute webservice.
        hide_nudge_permanently::execute('next_steps', $course->id);

        // Verify user preference was set.
        $pref = get_user_preferences("block_nudger_hidden_next_steps_{$course->id}", null, $user->id);
        $this->assertEquals(1, $pref);
    }

    /**
     * Test that execute deactivates active nudges of the hidden type.
     *
     * @covers \block_nudger\external\hide_nudge_permanently::execute
     */
    public function test_execute_deactivates_active_nudges(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active nudge of this type.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'triggerinfo' => 'test_trigger',
            'state' => nudge::STATE_ACTIVE,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        hide_nudge_permanently::execute('next_steps', $course->id);

        // Verify nudge was deactivated.
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $record->state);
    }

    /**
     * Test that execute returns success structure.
     *
     * @covers \block_nudger\external\hide_nudge_permanently::execute
     */
    public function test_execute_returns_success(): void {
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
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $result = hide_nudge_permanently::execute('next_steps', $course->id);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        $this->assertTrue($result['success']);
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\hide_nudge_permanently::execute
     */
    public function test_execute_requires_capability(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Prohibit capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:readnudge', CAP_PROHIBIT, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->expectException(\required_capability_exception::class);
        hide_nudge_permanently::execute('next_steps', $course->id);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\hide_nudge_permanently::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = hide_nudge_permanently::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('nudgetype', $keys);
        $this->assertArrayHasKey('courseid', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['nudgetype']);
        $this->assertInstanceOf(\external_value::class, $keys['courseid']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\hide_nudge_permanently::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = hide_nudge_permanently::execute_returns();

        $this->assertInstanceOf(\external_single_structure::class, $returns);

        $keys = $returns->keys;
        $this->assertArrayHasKey('success', $keys);
        $this->assertInstanceOf(\external_value::class, $keys['success']);
    }
}
