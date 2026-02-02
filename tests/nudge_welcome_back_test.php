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
 * Unit tests for the welcome_back nudge class.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

namespace block_nudger;

use block_nudger\nudge\welcome_back;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

/**
 * Mock trigger class for testing from_trigger method.
 *
 * @package    block_nudger
 */
class mock_trigger extends trigger {
    /**
     * Constructor.
     * @param int $courseid
     */
    public function __construct(int $courseid) {
        $this->courseid = $courseid;
    }

    /**
     * Check if trigger conditions are met (always true for mock).
     * @return bool
     */
    public function check(): bool {
        return true;
    }

    /**
     * Trigger the nudge (not implemented for mock).
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        return false;
    }
}

/**
 * Unit tests for the welcome_back nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\welcome_back
 */
final class nudge_welcome_back_test extends \advanced_testcase {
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
        global $USER;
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

    // =========================================================================
    // Extended tests for more complex methods.
    // =========================================================================

    /**
     * Test from_trigger creates a nudge with correct properties.
     *
     * @covers \block_nudger\nudge\welcome_back::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Set user (from_trigger uses global $USER).
        $this->setUser($user);

        // Create mock trigger.
        $trigger = new mock_trigger($course->id);

        // Create nudge via factory method.
        $nudge = welcome_back::from_trigger($trigger);

        // Check properties via reflection (since properties are private).
        $reflection = new \ReflectionClass($nudge);

        $useridprop = $reflection->getProperty('userid');
        $useridprop->setAccessible(true);
        $this->assertEquals($user->id, $useridprop->getValue($nudge));

        $courseidprop = $reflection->getProperty('courseid');
        $courseidprop->setAccessible(true);
        $this->assertEquals($course->id, $courseidprop->getValue($nudge));

        $stateprop = $reflection->getProperty('state');
        $stateprop->setAccessible(true);
        $this->assertEquals(nudge::STATE_ACTIVE, $stateprop->getValue($nudge));

        $triggerinfoprop = $reflection->getProperty('triggerinfo');
        $triggerinfoprop->setAccessible(true);
        $this->assertEquals('mock_trigger', $triggerinfoprop->getValue($nudge));
    }

    /**
     * Test get_detail_context returns correct structure for materials type.
     *
     * @covers \block_nudger\nudge\welcome_back::get_detail_context
     */
    public function test_get_detail_context_materials_structure(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set the user.
        $this->setUser($user);

        // Simulate user_lastaccess (2 hours ago).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        // Create resources (will be recognized as new since created after lastaccess).
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Material 1']);
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Material 2']);

        // Create nudge record (as stdClass like from database).
        $nudgerecord = (object)[
            'id' => 1,
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'timecreated' => time() - HOURSECS,
        ];

        // Get detail context for materials.
        $context = welcome_back::get_detail_context($nudgerecord, 'materials');

        // Check structure.
        $this->assertArrayHasKey('type', $context);
        $this->assertArrayHasKey('title', $context);
        $this->assertArrayHasKey('items', $context);
        $this->assertArrayHasKey('hasitems', $context);
        $this->assertArrayHasKey('emptystring', $context);

        // Check type flags.
        $this->assertTrue($context['type']['materials']);
        $this->assertFalse($context['type']['forum']);

        // Check that items are present (new materials since lastaccess).
        $this->assertTrue($context['hasitems']);
        $this->assertGreaterThanOrEqual(2, count($context['items']));

        // Check item structure.
        $firstitem = $context['items'][0];
        $this->assertObjectHasProperty('name', $firstitem);
        $this->assertObjectHasProperty('url', $firstitem);
    }

    /**
     * Test get_detail_context returns correct structure for forum type.
     *
     * @covers \block_nudger\nudge\welcome_back::get_detail_context
     */
    public function test_get_detail_context_forum_structure(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        // Suppress debugging() messages from user_picture (missing fields).
        $PAGE->set_context(\context_system::instance());

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Set the user.
        $this->setUser($user);

        // Simulate user_lastaccess (2 hours ago).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        // Create forum with discussion and posts.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id, 'name' => 'Test Forum']);

        // Create discussion as other user (after lastaccess, so it is new).
        $this->setUser($otheruser);
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
            'name' => 'Test Discussion',
            'message' => 'Test message content',
        ]);

        // Switch back to the test user.
        $this->setUser($user);

        // Create nudge record.
        $nudgerecord = (object)[
            'id' => 1,
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'timecreated' => time() - HOURSECS,
        ];

        // Get detail context for forum (debugging messages may occur).
        $this->resetDebugging();
        $context = welcome_back::get_detail_context($nudgerecord, 'forum');
        $this->resetDebugging(); // Ignore debugging messages.

        // Check structure.
        $this->assertArrayHasKey('type', $context);
        $this->assertTrue($context['type']['forum']);
        $this->assertFalse($context['type']['materials']);

        // Check that items are present (new posts since lastaccess).
        $this->assertTrue($context['hasitems']);
        $this->assertGreaterThanOrEqual(1, count($context['items']));
    }

    /**
     * Test get_detail_context returns empty for invalid type.
     *
     * @covers \block_nudger\nudge\welcome_back::get_detail_context
     */
    public function test_get_detail_context_invalid_type(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->setUser($user);

        // Create nudge record.
        $nudgerecord = (object)[
            'id' => 1,
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'timecreated' => time(),
        ];

        // Get detail context for invalid type.
        $context = welcome_back::get_detail_context($nudgerecord, 'invalid_type');

        // Should return empty items.
        $this->assertFalse($context['hasitems']);
        $this->assertEmpty($context['items']);
        $this->assertEmpty($context['title']);
    }

    /**
     * Helper method to create a complete test environment for get_t_data tests.
     *
     * @return array Array with user, course, and nudge record
     */
    private function create_full_test_environment(): array {
        global $DB;

        $generator = $this->getDataGenerator();

        // Create user and course.
        $user = $generator->create_user([
            'firstname' => 'Test',
            'lastname' => 'User',
        ]);
        $course = $generator->create_course(['fullname' => 'Test Course']);
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set the user.
        $this->setUser($user);

        // Simulate last course access 3 days ago.
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (3 * DAYSECS),
        ]);

        // Create resources.
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Lecture Notes']);

        // Create forum with posts.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id]);

        // Create nudge record in database.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - (2 * HOURSECS), // Created 2 hours ago.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        return [
            'user' => $user,
            'course' => $course,
            'nudgerecord' => $nudgerecord,
        ];
    }

    /**
     * Test that get_template_data returns complete context for rendering.
     *
     * Note: get_t_data is protected, so we test via the public get_template_data
     * method from the parent class which calls get_t_data internally.
     *
     * @covers \block_nudger\nudge\welcome_back::get_t_data
     */
    public function test_get_template_data_returns_complete_context(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        // Set $PAGE->context to avoid errors.
        $PAGE->set_context(\context_system::instance());

        // Create complete test environment.
        $env = $this->create_full_test_environment();

        // Get template data via public method.
        // The get_template_data is in the base class and calls get_t_data.
        // The debugging() calls are expected (test log, assignment_progress).
        $this->resetDebugging();
        $templatedata = nudge::get_template_data($env['nudgerecord']);
        $this->resetDebugging(); // Ignore debugging messages.

        // Check base fields.
        $this->assertArrayHasKey('nudgeid', $templatedata);
        $this->assertArrayHasKey('userid', $templatedata);
        $this->assertArrayHasKey('nudgetype', $templatedata);
        $this->assertEquals('welcome_back', $templatedata['nudgetype']);

        // Check user-related fields.
        $this->assertArrayHasKey('userfullname', $templatedata);
        $this->assertArrayHasKey('title', $templatedata);

        // Check trigger date.
        $this->assertArrayHasKey('triggerdate', $templatedata);
        $this->assertStringContainsString('Stunden', $templatedata['triggerdate']);

        // Check absence-related fields.
        $this->assertArrayHasKey('absence_days', $templatedata);
        $this->assertArrayHasKey('absence_plural', $templatedata);

        // Check recommendation.
        $this->assertArrayHasKey('recommendation', $templatedata);
        $this->assertArrayHasKey('icon', $templatedata['recommendation']);
        $this->assertArrayHasKey('label', $templatedata['recommendation']);

        // Check list items (materials and forum).
        $this->assertArrayHasKey('list_items', $templatedata);
        $this->assertCount(2, $templatedata['list_items']);

        // Check first item (materials).
        $materialsitem = $templatedata['list_items'][0];
        $this->assertEquals('materials', $materialsitem['type']);
        $this->assertArrayHasKey('counter', $materialsitem);
        $this->assertGreaterThanOrEqual(1, $materialsitem['counter']);

        // Check second item (forum).
        $forumitem = $templatedata['list_items'][1];
        $this->assertEquals('forum', $forumitem['type']);

        // Check info context JSON.
        $this->assertArrayHasKey('infocontext_json', $templatedata);
        $infocontext = json_decode($templatedata['infocontext_json'], true);
        $this->assertArrayHasKey('data_section', $infocontext);
    }

    /**
     * Test triggerdate formatting for different time spans.
     *
     * @covers \block_nudger\nudge\welcome_back::get_t_data
     */
    public function test_triggerdate_formatting(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Test 1: Nudge created 30 minutes ago should show "Minuten".
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time() - (30 * 60), // 30 minutes.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging(); // Ignore debugging messages.
        $this->assertStringContainsString('Minuten', $data['triggerdate']);

        // Test 2: Nudge created 5 hours ago should show "Stunden".
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (5 * HOURSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();
        $this->assertStringContainsString('Stunden', $data['triggerdate']);

        // Test 3: Nudge created 3 days ago should show "Tage".
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (3 * DAYSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();
        $this->assertStringContainsString('Tage', $data['triggerdate']);
    }

    /**
     * Test absence_days calculation based on user_lastaccess.
     *
     * @covers \block_nudger\nudge\welcome_back::get_t_data
     */
    public function test_absence_days_calculation(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Simulate last access 5 days ago.
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (5 * DAYSECS),
        ]);

        // Create nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging(); // Ignore debugging messages.

        // Should show 5 days absence.
        $this->assertEquals(5, $data['absence_days']);
        $this->assertTrue($data['absence_plural']); // 5 is not equal to 1, so plural.
    }
}
