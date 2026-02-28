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

use block_nudger\external\get_hidden_nudge_types;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the get_hidden_nudge_types webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\get_hidden_nudge_types
 * @runTestsInSeparateProcesses
 */
final class get_hidden_nudge_types_test extends \advanced_testcase {
    /**
     * Test that execute returns empty array when no types are hidden.
     *
     * @covers \block_nudger\external\get_hidden_nudge_types::execute
     */
    public function test_execute_returns_empty_when_none_hidden(): void {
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

        $result = get_hidden_nudge_types::execute($course->id);

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Test that execute returns hidden types.
     *
     * @covers \block_nudger\external\get_hidden_nudge_types::execute
     */
    public function test_execute_returns_hidden_types(): void {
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

        // Hide two nudge types.
        set_user_preference("block_nudger_hidden_next_steps_{$course->id}", 1, $user->id);
        set_user_preference("block_nudger_hidden_forum_stats_{$course->id}", 1, $user->id);

        $result = get_hidden_nudge_types::execute($course->id);

        $this->assertIsArray($result);
        $this->assertCount(2, $result);

        // Extract types from result.
        $types = array_column($result, 'type');
        $this->assertContains('next_steps', $types);
        $this->assertContains('forum_stats', $types);
    }

    /**
     * Test that execute returns correct labels (fallback format since no language strings exist).
     *
     * @covers \block_nudger\external\get_hidden_nudge_types::execute
     */
    public function test_execute_returns_correct_labels(): void {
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

        // Hide a nudge type.
        set_user_preference("block_nudger_hidden_next_steps_{$course->id}", 1, $user->id);

        $result = get_hidden_nudge_types::execute($course->id);

        $this->assertCount(1, $result);

        // Each entry should have 'type' and 'label' keys.
        $entry = $result[0];
        $this->assertArrayHasKey('type', $entry);
        $this->assertArrayHasKey('label', $entry);
        $this->assertEquals('next_steps', $entry['type']);
        // Label should be non-empty (either language string or fallback).
        $this->assertNotEmpty($entry['label']);
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\get_hidden_nudge_types::execute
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
        get_hidden_nudge_types::execute($course->id);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\get_hidden_nudge_types::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = get_hidden_nudge_types::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('courseid', $keys);
        $this->assertInstanceOf(\external_value::class, $keys['courseid']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\get_hidden_nudge_types::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = get_hidden_nudge_types::execute_returns();

        $this->assertInstanceOf(\external_multiple_structure::class, $returns);
    }
}
