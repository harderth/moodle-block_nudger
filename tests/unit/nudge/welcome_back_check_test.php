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

/**
 * Unit tests for the welcome_back nudge class - check and state methods.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\welcome_back;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// Load the mock trigger class.
require_once(__DIR__ . '/../../fixtures/mock_trigger.php');
// phpcs:enable moodle.Files.MoodleInternal.MoodleInternalGlobalState

use block_nudger\tests\fixtures\mock_trigger;

/**
 * Unit tests for the welcome_back nudge class - check and state methods.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\welcome_back
 */
final class welcome_back_check_test extends \advanced_testcase {
    /**
     * Test that get_priority returns HIGH priority.
     *
     * @covers \block_nudger\nudge\welcome_back::get_priority
     */
    public function test_get_priority_returns_high(): void {
        // The welcome_back nudge should return PRIORITY_HIGH (30).
        $priority = welcome_back::get_priority();

        $this->assertEquals(nudge::PRIORITY_HIGH, $priority);
        $this->assertEquals(30, $priority);
    }

    /**
     * Test that calculate_new_materials_count returns count for course.
     *
     * Production mode: Only new materials (<48h, not viewed) since last access.
     *
     * @covers \block_nudger\nudge\welcome_back::calculate_new_materials_count
     */
    public function test_calculate_new_materials_count_with_resources(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set user BEFORE creating resources (generator needs logged-in user).
        $this->setUser($user);

        // Simulate user_lastaccess (2 hours ago).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        // Create resources in the course (will be recognized as new since created after lastaccess).
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Resource 1']);
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Resource 2']);

        // Count new materials (since last access, less than 48h old, not viewed).
        $count = welcome_back::calculate_new_materials_count($user->id, $course->id);

        // Should be at least 2 (our created resources).
        $this->assertGreaterThanOrEqual(2, $count);
    }

    /**
     * Test that calculate_new_materials_count returns 0 for empty course.
     *
     * @covers \block_nudger\nudge\welcome_back::calculate_new_materials_count
     */
    public function test_calculate_new_materials_count_empty_course(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // No content in the course.
        $count = welcome_back::calculate_new_materials_count($user->id, $course->id);

        $this->assertEquals(0, $count);
    }

    /**
     * Test that deactivate_on_interaction deactivates nudge when materials count is 0.
     *
     * @covers \block_nudger\nudge\welcome_back::deactivate_on_interaction
     */
    public function test_deactivate_on_interaction_with_no_new_materials(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Set user (needed for deactivate_on_interaction).
        $this->setUser($user);

        // Execute deactivation (no new materials = should deactivate).
        welcome_back::deactivate_on_interaction($user->id, $course->id);

        // Check the status.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $updatednudge->state);
    }

    /**
     * Test that deactivate_on_interaction keeps nudge active when new materials exist.
     *
     * Production mode: Materials are counted as new if they are <48h old,
     * created after last access, and not yet viewed.
     *
     * @covers \block_nudger\nudge\welcome_back::deactivate_on_interaction
     */
    public function test_deactivate_on_interaction_keeps_active_with_materials(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set user BEFORE creating resources (generator needs logged-in user).
        $this->setUser($user);

        // Simulate user_lastaccess (2 hours ago).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        // Create resources in the course (will be recognized as new since created after lastaccess).
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Resource']);

        // Create an active welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Set the user.
        $this->setUser($user);

        // Execute deactivation (with materials = should remain active).
        welcome_back::deactivate_on_interaction($user->id, $course->id);

        // Check the status - should still be active.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, $updatednudge->state);
    }

    /**
     * Test get_info_context returns expected structure.
     *
     * @covers \block_nudger\nudge\welcome_back::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = welcome_back::get_info_context();

        // Check that all expected sections are present.
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Check the structure of data_section.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);

        // Check the structure of purpose_section.
        $this->assertArrayHasKey('title', $context['purpose_section']);
        $this->assertArrayHasKey('content', $context['purpose_section']);
    }

    /**
     * Test was_deactivated_this_session returns false initially.
     *
     * @covers \block_nudger\nudge\welcome_back::was_deactivated_this_session
     */
    public function test_was_deactivated_this_session_returns_false_initially(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Set user for session context.
        $this->setUser($user);

        // Without prior deactivation, it should return false.
        $result = welcome_back::was_deactivated_this_session($user->id, $course->id);

        $this->assertFalse($result);
    }

    /**
     * Test is_cancelled returns false when no previous triggers exist.
     *
     * @covers \block_nudger\nudge\welcome_back::is_cancelled
     */
    public function test_is_cancelled_returns_false_without_previous_triggers(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        // Set the user.
        $this->setUser($user);

        // Without prior triggers, is_cancelled should be false.
        $result = welcome_back::is_cancelled();

        $this->assertFalse($result);
    }

    /**
     * Test is_cancelled returns true after MAX_TRIGGERED (2) triggers in a week.
     *
     * @covers \block_nudger\nudge\welcome_back::is_cancelled
     */
    public function test_is_cancelled_returns_true_after_max_triggers(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Set the user.
        $this->setUser($user);

        // Simulate 2 previous welcome_back triggers in the last week.
        for ($i = 0; $i < 2; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\block_nudger\event\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => 1,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * DAYSECS), // Within the last week.
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 0, // Other level - system level events.
                'crud' => 'c', // Create operation for triggering events.
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'other' => json_encode(['nudgetype' => 'welcome_back']),
            ]);
        }

        // After 2 triggers, is_cancelled should be true.
        $result = welcome_back::is_cancelled();

        $this->assertTrue($result);
    }

    /**
     * Test that calculate_new_materials_count excludes modules with deletioninprogress=1.
     *
     * @covers \block_nudger\nudge\welcome_back::calculate_new_materials_count
     */
    public function test_calculate_new_materials_count_excludes_deleted_modules(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set user BEFORE creating resources.
        $this->setUser($user);

        // Simulate user_lastaccess (2 hours ago).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        // Create 2 resources in the course.
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Active Resource']);
        $resource2 = $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Deleted Resource']);

        // Mark the second resource as deletion in progress.
        $cm2 = get_coursemodule_from_instance('resource', $resource2->id, $course->id);
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $cm2->id]);

        // Count new materials - should only count the active resource.
        $count = welcome_back::calculate_new_materials_count($user->id, $course->id);

        $this->assertEquals(1, $count);
    }

    /**
     * Test that multiple nudge types don't interfere with each other's rate limiting.
     *
     * @covers \block_nudger\nudge\welcome_back::is_cancelled
     */
    public function test_is_cancelled_ignores_other_nudge_types(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Set the user.
        $this->setUser($user);

        // Simulate 3 previous next_steps triggers (not welcome_back!).
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\block_nudger\event\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => 1,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * DAYSECS),
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 0,
                'crud' => 'c',
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'other' => json_encode(['nudgetype' => 'next_steps']), // Different type!
            ]);
        }

        // The welcome_back should NOT be cancelled (only next_steps triggers present).
        $result = welcome_back::is_cancelled();

        $this->assertFalse($result);
    }
}
