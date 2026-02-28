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

use block_nudger\external\unhide_nudge_type;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the unhide_nudge_type webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\unhide_nudge_type
 * @runTestsInSeparateProcesses
 */
final class unhide_nudge_type_test extends \advanced_testcase {
    /**
     * Test that execute unhides a previously hidden nudge type.
     *
     * @covers \block_nudger\external\unhide_nudge_type::execute
     */
    public function test_execute_unhides_hidden_type(): void {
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

        // First hide a nudge type.
        set_user_preference("block_nudger_hidden_next_steps_{$course->id}", 1, $user->id);

        // Verify it is hidden.
        $pref = get_user_preferences("block_nudger_hidden_next_steps_{$course->id}", null, $user->id);
        $this->assertEquals(1, $pref);

        // Execute unhide.
        unhide_nudge_type::execute('next_steps', $course->id);

        // Verify preference was removed.
        $pref = get_user_preferences("block_nudger_hidden_next_steps_{$course->id}", null, $user->id);
        $this->assertNull($pref);
    }

    /**
     * Test that execute is idempotent when type is not hidden.
     *
     * @covers \block_nudger\external\unhide_nudge_type::execute
     */
    public function test_execute_idempotent_when_not_hidden(): void {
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

        // Execute unhide on a type that was never hidden - should not throw.
        $result = unhide_nudge_type::execute('next_steps', $course->id);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        $this->assertTrue($result['success']);
    }

    /**
     * Test that execute returns success structure.
     *
     * @covers \block_nudger\external\unhide_nudge_type::execute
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

        // Hide then unhide.
        set_user_preference("block_nudger_hidden_next_steps_{$course->id}", 1, $user->id);
        $result = unhide_nudge_type::execute('next_steps', $course->id);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        $this->assertTrue($result['success']);
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\unhide_nudge_type::execute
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
        unhide_nudge_type::execute('next_steps', $course->id);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\unhide_nudge_type::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = unhide_nudge_type::execute_parameters();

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
     * @covers \block_nudger\external\unhide_nudge_type::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = unhide_nudge_type::execute_returns();

        $this->assertInstanceOf(\external_single_structure::class, $returns);

        $keys = $returns->keys;
        $this->assertArrayHasKey('success', $keys);
        $this->assertInstanceOf(\external_value::class, $keys['success']);
    }
}
