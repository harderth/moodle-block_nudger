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

use block_nudger\nudge\next_steps;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the next_steps nudge class - deactivation and boundary tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\next_steps
 */
final class next_steps_template_test extends \advanced_testcase {
    /**
     * Test that deactivate_after_page_views deactivates when user views assignment.
     *
     * @covers \block_nudger\nudge\next_steps::deactivate_after_page_views
     */
    public function test_deactivate_on_assignment_view(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active next_steps nudge.
        $nudgecreated = time() - HOURSECS;
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => $nudgecreated,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Simulate an assignment view after the nudge was created.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_assign\event\course_module_viewed',
            'component' => 'mod_assign',
            'action' => 'viewed',
            'target' => 'course_module',
            'objecttable' => 'assign',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => $nudgecreated + 60, // One minute after nudge creation.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => 1,
            'edulevel' => 2,
            'crud' => 'r',
            'origin' => 'web',
            'ip' => '127.0.0.1',
        ]);

        // Execute the deactivation.
        next_steps::deactivate_after_page_views($user->id, $course->id);

        // Check that the nudge is now inactive.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $updatednudge->state);
    }

    /**
     * Test that deactivate_after_page_views deactivates when user views material.
     *
     * @covers \block_nudger\nudge\next_steps::deactivate_after_page_views
     */
    public function test_deactivate_on_material_view(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active next_steps nudge.
        $nudgecreated = time() - HOURSECS;
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => $nudgecreated,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Simulate a resource view after the nudge was created.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_resource\event\course_module_viewed',
            'component' => 'mod_resource',
            'action' => 'viewed',
            'target' => 'course_module',
            'objecttable' => 'resource',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => $nudgecreated + 60, // One minute after nudge creation.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => 1,
            'edulevel' => 2,
            'crud' => 'r',
            'origin' => 'web',
            'ip' => '127.0.0.1',
        ]);

        // Execute the deactivation.
        next_steps::deactivate_after_page_views($user->id, $course->id);

        // Check that the nudge is now inactive.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $updatednudge->state);
    }

    /**
     * Test that deactivate_after_page_views deactivates when user views a quiz.
     *
     * @covers \block_nudger\nudge\next_steps::deactivate_after_page_views
     */
    public function test_deactivate_on_quiz_view(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active next_steps nudge.
        $nudgecreated = time() - HOURSECS;
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => $nudgecreated,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Simulate a quiz view after the nudge was created.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_quiz\event\course_module_viewed',
            'component' => 'mod_quiz',
            'action' => 'viewed',
            'target' => 'course_module',
            'objecttable' => 'quiz',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => $nudgecreated + 60,
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => 1,
            'edulevel' => 2,
            'crud' => 'r',
            'origin' => 'web',
            'ip' => '127.0.0.1',
        ]);

        next_steps::deactivate_after_page_views($user->id, $course->id);

        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $updatednudge->state);
    }

    /**
     * Test that has_items returns true when assignment deadline is exactly 7 days away.
     *
     * @covers \block_nudger\nudge\next_steps::has_items
     */
    public function test_has_items_deadline_at_7_days(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Enrol the user.
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an assignment with deadline exactly in 7 days (boundary test).
        $assigngenerator = $generator->get_plugin_generator('mod_assign');
        $assigngenerator->create_instance([
            'course' => $course->id,
            'name' => 'Test Assignment - 7 days',
            'duedate' => time() + (7 * DAYSECS),
        ]);

        // The has_items method should be true (7 days is within the 7-day window).
        $result = next_steps::has_items($course->id, $user->id);

        $this->assertTrue($result);
    }

    /**
     * Test that has_items returns false when assignment deadline is 8 days away.
     *
     * @covers \block_nudger\nudge\next_steps::has_items
     */
    public function test_has_items_deadline_at_8_days(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Enrol the user.
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an assignment with deadline in 8 days (outside the 7-day window).
        $assigngenerator = $generator->get_plugin_generator('mod_assign');
        $assigngenerator->create_instance([
            'course' => $course->id,
            'name' => 'Test Assignment - 8 days',
            'duedate' => time() + (8 * DAYSECS),
        ]);

        // The has_items method should be false (8 days is outside the 7-day window).
        $result = next_steps::has_items($course->id, $user->id);

        $this->assertFalse($result);
    }

    /**
     * Test that get_template_data returns an empty array for a nudge without deadline.
     *
     * When deactivate_if_no_deadline kicks in, the returned context must stay
     * completely empty so read_nudge skips the nudge. If the base class enriches
     * the empty context (e.g. with courseid), the frontend renders a broken
     * template without nudgeid, causing a JS error in {{#js}}.
     *
     * @covers \block_nudger\nudge\nudge::get_template_data
     */
    public function test_get_template_data_empty_when_no_deadline(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Active next_steps nudge, but NO assignment with upcoming deadline exists.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = nudge::get_template_data($nudgerecord);

        // Context must be completely empty so the caller skips rendering.
        $this->assertSame([], $context);

        // The nudge itself must have been deactivated.
        $this->assertEquals(
            nudge::STATE_INACTIVE,
            $DB->get_field('block_nudger_nudges', 'state', ['id' => $nudgeid])
        );
    }
}
