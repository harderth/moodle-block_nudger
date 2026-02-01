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

use block_nudger\external\get_welcome_back_detail;
use block_nudger\nudge\nudge;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');
require_once($CFG->dirroot . '/mod/forum/lib.php');

/**
 * Unit tests for the get_welcome_back_detail webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\get_welcome_back_detail
 * @runTestsInSeparateProcesses
 */
final class external_get_welcome_back_detail_test extends \advanced_testcase {

    /**
     * Test that execute returns a materials list with correct JSON structure.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_returns_materials_list(): void {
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

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        $result = get_welcome_back_detail::execute($nudgeid, 'materials');

        // Verify JSON structure.
        $this->assertIsString($result);
        $decoded = json_decode($result, true);
        $this->assertNotNull($decoded);
        $this->assertArrayHasKey('type', $decoded);
        $this->assertArrayHasKey('items', $decoded);
        $this->assertArrayHasKey('hasitems', $decoded);
        $this->assertTrue($decoded['type']['materials']);
        $this->assertFalse($decoded['type']['forum']);
    }

    /**
     * Test that execute returns a forum posts list with correct JSON structure.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_returns_forum_posts_list(): void {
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

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        $result = get_welcome_back_detail::execute($nudgeid, 'forum');

        // Verify JSON structure.
        $this->assertIsString($result);
        $decoded = json_decode($result, true);
        $this->assertNotNull($decoded);
        $this->assertArrayHasKey('type', $decoded);
        $this->assertArrayHasKey('items', $decoded);
        $this->assertArrayHasKey('hasitems', $decoded);
        $this->assertFalse($decoded['type']['materials']);
        $this->assertTrue($decoded['type']['forum']);
    }

    /**
     * Test that execute rejects invalid type parameter.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_rejects_invalid_type(): void {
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

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Try with invalid type.
        $this->expectException(\moodle_exception::class);
        get_welcome_back_detail::execute($nudgeid, 'invalidtype');
    }

    /**
     * Test that execute validates nudge ownership.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_validates_nudge_ownership(): void {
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
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        // Set user2 as current user.
        $this->setUser($user2);

        // Should throw exception because user2 doesn't own the nudge.
        $this->expectException(\moodle_exception::class);
        get_welcome_back_detail::execute($nudgeid, 'materials');
    }

    /**
     * Test that execute requires the readnudge capability.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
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
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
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
        get_welcome_back_detail::execute($nudgeid, 'materials');
    }

    /**
     * Test that execute fires nudge_action_taken event with action='detail_expand'.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_fires_action_taken_event(): void {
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

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice.
        get_welcome_back_detail::execute($nudgeid, 'materials');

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

        $this->assertNotNull($actionevent, 'nudge_action_taken event should be triggered');

        // Verify action is 'detail_expand'.
        $data = $actionevent->get_data();
        $this->assertEquals('detail_expand', $data['other']['action']);
    }

    /**
     * Test that event contains type context (materials or forum).
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_event_contains_type_context(): void {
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

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Capture events.
        $sink = $this->redirectEvents();

        // Execute webservice with 'forum' type.
        get_welcome_back_detail::execute($nudgeid, 'forum');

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

        // Verify event context contains the type.
        $data = $actionevent->get_data();
        $this->assertEquals('forum', $data['other']['actioncontext']);
    }

    /**
     * Test that execute returns empty materials list when none exist.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_returns_empty_materials(): void {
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

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice (no materials exist).
        $result = get_welcome_back_detail::execute($nudgeid, 'materials');

        // Verify empty result.
        $decoded = json_decode($result, true);
        $this->assertIsArray($decoded['items']);
        $this->assertEmpty($decoded['items']);
        $this->assertFalse($decoded['hasitems']);
    }

    /**
     * Test that execute returns empty forum list when no posts exist.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_returns_empty_forum(): void {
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

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice (no forum posts exist).
        $result = get_welcome_back_detail::execute($nudgeid, 'forum');

        // Verify empty result.
        $decoded = json_decode($result, true);
        $this->assertIsArray($decoded['items']);
        $this->assertEmpty($decoded['items']);
        $this->assertFalse($decoded['hasitems']);
    }

    /**
     * Test that materials list respects 48h boundary.
     * Materials older than 48h should be excluded.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_materials_respects_48h_boundary(): void {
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

        // Set lastaccess for user in this course (3 days ago).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (3 * DAYSECS),
        ]);

        // Create an old resource (> 48h) - should be excluded.
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $oldresource = $resourcegenerator->create_instance([
            'course' => $course->id,
            'name' => 'Old Resource',
        ]);
        // Update timemodified to 3 days ago.
        $DB->set_field('resource', 'timemodified', time() - (3 * DAYSECS), ['id' => $oldresource->id]);

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        $result = get_welcome_back_detail::execute($nudgeid, 'materials');

        // Verify the old resource is not included.
        $decoded = json_decode($result, true);
        $this->assertEmpty($decoded['items']);
        $this->assertFalse($decoded['hasitems']);
    }

    /**
     * Test that materials excludes already viewed resources.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_materials_excludes_viewed(): void {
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

        // Set lastaccess for user in this course (1 day ago).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - DAYSECS,
        ]);

        // Create a new resource (within 48h).
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resource = $resourcegenerator->create_instance([
            'course' => $course->id,
            'name' => 'New Resource',
        ]);
        // Set timemodified to 1 hour ago.
        $DB->set_field('resource', 'timemodified', time() - HOURSECS, ['id' => $resource->id]);

        // Get the course module.
        $cm = get_coursemodule_from_instance('resource', $resource->id, $course->id);

        // Log that the user viewed this resource.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_resource\event\course_module_viewed',
            'component' => 'mod_resource',
            'action' => 'viewed',
            'target' => 'course_module',
            'objecttable' => 'resource',
            'objectid' => $resource->id,
            'contextid' => \context_module::instance($cm->id)->id,
            'contextinstanceid' => $cm->id,
            'contextlevel' => CONTEXT_MODULE,
            'userid' => $user->id,
            'courseid' => $course->id,
            'timecreated' => time(),
            'edulevel' => \core\event\base::LEVEL_PARTICIPATING,
            'crud' => 'r',
        ]);

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Execute webservice.
        $result = get_welcome_back_detail::execute($nudgeid, 'materials');

        // Verify the viewed resource is not included.
        $decoded = json_decode($result, true);
        $this->assertEmpty($decoded['items']);
        $this->assertFalse($decoded['hasitems']);
    }

    /**
     * Test that forum list excludes user's own posts.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_forum_excludes_own_posts(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Set lastaccess for user in this course (1 day ago).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - DAYSECS,
        ]);

        // Create a forum.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id]);

        // Create a discussion by the current user (should be excluded).
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);

        // Update the post time to be after lastaccess.
        $DB->set_field('forum_posts', 'created', time() - HOURSECS, ['discussion' => $discussion->id]);

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Set required $PAGE values for user_picture output.
        $PAGE->set_context($coursecontext);
        $PAGE->set_url('/blocks/nudger/test.php');

        // Execute webservice.
        $result = get_welcome_back_detail::execute($nudgeid, 'forum');

        // Verify user's own post is not included.
        $decoded = json_decode($result, true);
        $this->assertEmpty($decoded['items']);
        $this->assertFalse($decoded['hasitems']);
    }

    /**
     * Test that forum list only includes posts after lastaccess.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_forum_respects_lastaccess(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $lastaccesstime = time() - DAYSECS;

        // Set lastaccess for user in this course (1 day ago).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => $lastaccesstime,
        ]);

        // Create a forum.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id]);

        // Create a discussion by another user BEFORE lastaccess (should be excluded).
        $olddiscussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);
        // Update the post time to be before lastaccess.
        $DB->set_field('forum_posts', 'created', $lastaccesstime - HOURSECS, ['discussion' => $olddiscussion->id]);

        // Create a welcome_back nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Set required $PAGE values.
        $PAGE->set_context($coursecontext);
        $PAGE->set_url('/blocks/nudger/test.php');

        // Execute webservice.
        $result = get_welcome_back_detail::execute($nudgeid, 'forum');

        // Verify the old post is not included.
        $decoded = json_decode($result, true);
        $this->assertEmpty($decoded['items']);
        $this->assertFalse($decoded['hasitems']);
    }

    /**
     * Test that execute fails for non-existent nudge.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_fails_for_nonexistent_nudge(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        $this->setUser($user);

        // Use non-existent nudge ID.
        $this->expectException(\dml_exception::class);
        get_welcome_back_detail::execute(999999, 'materials');
    }

    /**
     * Test that execute validates course context.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute
     */
    public function test_execute_validates_course_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        // Do NOT enrol user in the course.

        $this->setUser($user);

        // Create a nudge for this user (even though not enrolled).
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Should throw exception because user is not enrolled.
        $this->expectException(\require_login_exception::class);
        get_welcome_back_detail::execute($nudgeid, 'materials');
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = get_welcome_back_detail::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('nudgeid', $keys);
        $this->assertArrayHasKey('type', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['nudgeid']);
        $this->assertInstanceOf(\external_value::class, $keys['type']);
    }

    /**
     * Test that execute_returns returns correct structure.
     *
     * @covers \block_nudger\external\get_welcome_back_detail::execute_returns
     */
    public function test_execute_returns_structure(): void {
        $returns = get_welcome_back_detail::execute_returns();

        $this->assertInstanceOf(\external_value::class, $returns);
    }
}
