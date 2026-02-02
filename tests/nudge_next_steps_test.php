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
 * Unit tests for the next_steps nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\next_steps
 */
final class nudge_next_steps_test extends \advanced_testcase {

    /**
     * Test that get_priority returns HIGH priority.
     *
     * @covers \block_nudger\nudge\next_steps::get_priority
     */
    public function test_get_priority_returns_high(): void {
        // The next_steps nudge should return PRIORITY_HIGH (30).
        $priority = next_steps::get_priority();

        $this->assertEquals(nudge::PRIORITY_HIGH, $priority);
        $this->assertEquals(30, $priority);
    }

    /**
     * Test that has_items returns false when no items exist.
     *
     * @covers \block_nudger\nudge\next_steps::has_items
     */
    public function test_has_items_returns_false_when_empty(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Enrol the user in the course.
        $generator->enrol_user($user->id, $course->id, 'student');

        // Without assignments or new materials, has_items should be false.
        $result = next_steps::has_items($course->id, $user->id);

        $this->assertFalse($result);
    }

    /**
     * Test that has_items returns true when assignment exists with deadline in 7 days.
     *
     * @covers \block_nudger\nudge\next_steps::has_items
     */
    public function test_has_items_returns_true_with_upcoming_assignment(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Enrol the user.
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an assignment with deadline in 3 days.
        $assigngenerator = $generator->get_plugin_generator('mod_assign');
        $assigngenerator->create_instance([
            'course' => $course->id,
            'name' => 'Test Assignment',
            'duedate' => time() + (3 * DAYSECS), // In 3 days.
        ]);

        // Now has_items should be true.
        $result = next_steps::has_items($course->id, $user->id);

        $this->assertTrue($result);
    }

    /**
     * Test that deactivate_after_page_views deactivates nudge after 5 views.
     *
     * @covers \block_nudger\nudge\next_steps::deactivate_after_page_views
     */
    public function test_deactivate_after_page_views(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active next_steps nudge directly in the database.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS, // Created one hour ago.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Simulate 5 course views after the nudge was created.
        for ($i = 0; $i < 5; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\core\event\course_viewed',
                'component' => 'core',
                'action' => 'viewed',
                'target' => 'course',
                'objecttable' => 'course',
                'objectid' => $course->id,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * 60), // Spread over the last hour.
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 2, // Participating level.
                'crud' => 'r', // Read operation.
                'origin' => 'web',
                'ip' => '127.0.0.1',
            ]);
        }

        // Execute the deactivation.
        next_steps::deactivate_after_page_views($user->id, $course->id);

        // Check that the nudge is now inactive.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $updatednudge->state);
    }

    /**
     * Test that deactivate_after_page_views does NOT deactivate with less than 5 views.
     *
     * @covers \block_nudger\nudge\next_steps::deactivate_after_page_views
     */
    public function test_deactivate_keeps_active_with_few_views(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active next_steps nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Simulate only 3 course views (less than 5).
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\core\event\course_viewed',
                'component' => 'core',
                'action' => 'viewed',
                'target' => 'course',
                'objecttable' => 'course',
                'objectid' => $course->id,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * 60),
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 2, // Participating level.
                'crud' => 'r', // Read operation.
                'origin' => 'web',
                'ip' => '127.0.0.1',
            ]);
        }

        // Execute the deactivation.
        next_steps::deactivate_after_page_views($user->id, $course->id);

        // Nudge should still be active.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, $updatednudge->state);
    }

    /**
     * Test get_info_context returns expected structure.
     *
     * @covers \block_nudger\nudge\next_steps::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = next_steps::get_info_context();

        // Check that all expected sections are present.
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Check the structure of the data_section.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
    }

    /**
     * Test that is_cancelled enforces max 1x/week frequency limit.
     *
     * @covers \block_nudger\nudge\next_steps::is_cancelled
     */
    public function test_is_cancelled_after_max_weekly(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set the current user.
        $this->setUser($user);

        // Simulate a next_steps nudge_triggered event within the last week.
        $nudgedata = new \stdClass();
        $nudgedata->nudgetype = 'next_steps';
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() - (3 * DAYSECS), // 3 days ago.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'edulevel' => 2,
            'crud' => 'c',
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'other' => json_encode(['nudgetype' => 'next_steps']),
        ]);

        // The is_cancelled method should return true since already triggered once in the last week.
        $result = next_steps::is_cancelled();
        $this->assertTrue($result);
    }

    /**
     * Test that is_cancelled respects week boundary (new week resets counter).
     *
     * @covers \block_nudger\nudge\next_steps::is_cancelled
     */
    public function test_is_cancelled_respects_week_boundary(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set the current user.
        $this->setUser($user);

        // Simulate a next_steps nudge_triggered event from 8 days ago (outside the week).
        $nudgedata = new \stdClass();
        $nudgedata->nudgetype = 'next_steps';
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() - (8 * DAYSECS), // 8 days ago (outside 7-day window).
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'edulevel' => 2,
            'crud' => 'c',
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'other' => json_encode(['nudgetype' => 'next_steps']),
        ]);

        // The is_cancelled method should return false since the trigger was over a week ago.
        $result = next_steps::is_cancelled();
        $this->assertFalse($result);
    }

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
}
