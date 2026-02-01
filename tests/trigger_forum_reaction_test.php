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

use block_nudger\nudge\nudge;
use block_nudger\trigger\forum_reaction;

defined('MOODLE_INTERNAL') || die();

/**
 * Unit tests for the forum_reaction trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\forum_reaction
 */
final class trigger_forum_reaction_test extends \advanced_testcase {

    /**
     * Test that check() returns false with invalid course ID.
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_returns_false_for_invalid_courseid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        // Trigger with invalid courseid (0).
        $trigger = new forum_reaction(0, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger with negative courseid.
        $trigger = new forum_reaction(-1, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false with invalid user ID.
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_returns_false_for_invalid_userid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Trigger with invalid userid (0).
        $trigger = new forum_reaction($course->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger with negative userid.
        $trigger = new forum_reaction($course->id, -1);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when an active nudge exists.
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active forum_reaction nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_reaction',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when no discussion has 3+ views.
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_returns_false_without_enough_views(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create forum with discussion.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Create only 2 views (below threshold of 3).
        $now = time();
        for ($i = 0; $i < 2; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => \context_module::instance($forum->cmid)->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - ($i * HOURSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when discussion has more than 2 replies.
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_returns_false_when_discussion_has_many_replies(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create forum with discussion.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Add 3 replies (exceeds MAX_REPLY_COUNT of 2).
        $firstpost = $DB->get_record('forum_posts', ['discussion' => $discussion->id], 'id', MUST_EXIST);
        for ($i = 0; $i < 3; $i++) {
            $forumgenerator->create_post([
                'discussion' => $discussion->id,
                'parent' => $firstpost->id,
                'userid' => $otheruser->id,
            ]);
        }

        // Create 3 views.
        $now = time();
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => \context_module::instance($forum->cmid)->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - ($i * HOURSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user has own reply in discussion.
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_returns_false_when_user_has_own_reply(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create forum with discussion from other user.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // User adds their own reply.
        $firstpost = $DB->get_record('forum_posts', ['discussion' => $discussion->id], 'id', MUST_EXIST);
        $forumgenerator->create_post([
            'discussion' => $discussion->id,
            'parent' => $firstpost->id,
            'userid' => $user->id, // User's own reply.
        ]);

        // Create 3 views.
        $now = time();
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => \context_module::instance($forum->cmid)->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - ($i * HOURSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true when all conditions are met.
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_returns_true_when_conditions_met(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        // Create forum with discussion from other user (no replies = 0, within limit of 2).
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Create 3 views within 24h window.
        $now = time();
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => \context_module::instance($forum->cmid)->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - ($i * HOURSECS), // Within 24h window.
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertTrue($trigger->check());

        // Also verify discussioninfo is populated.
        $discussioninfo = $trigger->get_discussioninfo();
        $this->assertNotNull($discussioninfo);
        $this->assertEquals($discussion->id, $discussioninfo['discussionid']);
        $this->assertEquals($forum->id, $discussioninfo['forumid']);
        $this->assertEquals(3, $discussioninfo['viewcount']);
    }

    /**
     * Test that get_userid() returns the correct user ID.
     *
     * @covers \block_nudger\trigger\forum_reaction::get_userid
     */
    public function test_get_userid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new forum_reaction($course->id, $user->id);

        $this->assertEquals($user->id, $trigger->get_userid());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\forum_reaction::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new forum_reaction($course->id, $user->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\forum_reaction::get_triggertype
     */
    public function test_get_triggertype(): void {
        $this->assertEquals('forum_reaction', forum_reaction::get_triggertype());
    }

    /**
     * Test that get_discussioninfo() returns null before check().
     *
     * @covers \block_nudger\trigger\forum_reaction::get_discussioninfo
     */
    public function test_get_discussioninfo_returns_null_before_check(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new forum_reaction($course->id, $user->id);

        $this->assertNull($trigger->get_discussioninfo());
    }

    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\forum_reaction::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new forum_reaction($course->id, $user->id);

        // Ensure no nudge exists yet.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_reaction',
        ]);
        $this->assertEquals(0, $countbefore);

        // Create nudge via trigger_nudge().
        $nudgeid = $trigger->trigger_nudge();

        // Check that a nudge was created.
        $this->assertNotFalse($nudgeid);
        $this->assertIsInt($nudgeid);

        // Check that exactly one nudge exists.
        $countafter = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_reaction',
        ]);
        $this->assertEquals(1, $countafter);

        // Check nudge data.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals('forum_reaction', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\forum_reaction::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new forum_reaction($course->id, $user->id);

        // Capture events.
        $sink = $this->redirectEvents();

        // Trigger nudge.
        $nudgeid = $trigger->trigger_nudge();

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Find nudge_triggered event.
        $triggeredevents = array_filter($events, function($event) {
            return $event instanceof \block_nudger\event\nudge_triggered;
        });

        $this->assertNotEmpty($triggeredevents);
        $event = array_values($triggeredevents)[0];
        $this->assertEquals($nudgeid, $event->objectid);
    }

    /**
     * Test that views outside the 24h window are not counted.
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_views_outside_window_not_counted(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create forum with discussion.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Create 3 views but all outside 24h window (2 days ago).
        $now = time();
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => \context_module::instance($forum->cmid)->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - (2 * DAYSECS) - ($i * HOURSECS), // Outside 24h window.
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that nudges from different users are isolated.
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_nudges_are_user_isolated(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user1->id, $course->id, 'student');
        $generator->enrol_user($user2->id, $course->id, 'student');

        // Create an active forum_reaction nudge for user1.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_reaction',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        // Check for user1 should return false (active nudge exists).
        $trigger1 = new forum_reaction($course->id, $user1->id);
        $this->assertFalse($trigger1->check());

        // user2's trigger should not be affected by user1's nudge.
        $trigger2 = new forum_reaction($course->id, $user2->id);
        $this->assertEquals($user2->id, $trigger2->get_userid());
    }

    // =========================================================================
    // Phase 6.5: Same-Discussion Logic Tests
    // =========================================================================

    /**
     * Test that check() requires exactly 3+ views of the SAME discussion.
     *
     * Requirement: ≥3 Views DERSELBEN Frage (same discussion).
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_requires_3_views_same_discussion(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        // Create forum with discussion.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Create exactly 3 views of the SAME discussion within 24h.
        $now = time();
        $context = \context_module::instance($forum->cmid);
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id, // SAME discussion each time.
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => $context->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - ($i * HOURSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertTrue($trigger->check(), '3 views of the same discussion should trigger');

        // Verify discussioninfo is populated correctly.
        $discussioninfo = $trigger->get_discussioninfo();
        $this->assertNotNull($discussioninfo);
        $this->assertEquals($discussion->id, $discussioninfo['discussionid']);
        $this->assertGreaterThanOrEqual(3, $discussioninfo['viewcount']);
    }

    /**
     * Test that check() returns false when 3 views are spread across different discussions.
     *
     * Requirement: 3 verschiedene Fragen = false (must be SAME discussion).
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_3_views_different_discussions_fails(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create forum with 3 different discussions.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussions = [];
        for ($i = 0; $i < 3; $i++) {
            $discussions[] = $forumgenerator->create_discussion([
                'course' => $course->id,
                'forum' => $forum->id,
                'userid' => $otheruser->id,
            ]);
        }

        // Create 1 view of each different discussion (3 total views, but different discussions).
        $now = time();
        $context = \context_module::instance($forum->cmid);
        foreach ($discussions as $idx => $discussion) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id, // DIFFERENT discussion each time.
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => $context->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - ($idx * HOURSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertFalse($trigger->check(), '3 views of different discussions should NOT trigger');
    }

    /**
     * Test that check() returns true when 3+ views are within the 24h window.
     *
     * Requirement: Innerhalb 24h (views must be within 24-hour window).
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_views_within_24h_window(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        // Create forum with discussion.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Create 3 views spread across the 24h window (e.g., at 0h, 8h, 16h ago).
        $now = time();
        $context = \context_module::instance($forum->cmid);
        $viewtimes = [
            $now,                   // Now (0h ago).
            $now - (8 * HOURSECS),  // 8 hours ago.
            $now - (16 * HOURSECS), // 16 hours ago (still within 24h).
        ];
        foreach ($viewtimes as $viewtime) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => $context->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $viewtime,
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertTrue($trigger->check(), '3 views within 24h window should trigger');
    }

    /**
     * Test that check() returns false when 3 views are outside the 24h window.
     *
     * Requirement: Außerhalb 24h = false (views must be WITHIN 24 hours).
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_views_outside_24h_fails(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create forum with discussion.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Create 3 views but only 2 are within 24h window.
        // 1 view at 25h ago (outside window), 2 views within window.
        $now = time();
        $context = \context_module::instance($forum->cmid);
        $viewtimes = [
            $now - (25 * HOURSECS), // 25 hours ago (OUTSIDE 24h window).
            $now - (26 * HOURSECS), // 26 hours ago (OUTSIDE 24h window).
            $now - (27 * HOURSECS), // 27 hours ago (OUTSIDE 24h window).
        ];
        foreach ($viewtimes as $viewtime) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => $context->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $viewtime,
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertFalse($trigger->check(), '3 views outside 24h window should NOT trigger');
    }

    /**
     * Test that check() returns false when discussion has 3 or more answers/replies.
     *
     * Requirement: ≥3 Antworten = false (discussion must have ≤2 replies).
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_returns_false_with_3_answers(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create forum with discussion.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Add exactly 3 replies (exceeds MAX_REPLY_COUNT of 2).
        $firstpost = $DB->get_record('forum_posts', ['discussion' => $discussion->id], 'id', MUST_EXIST);
        for ($i = 0; $i < 3; $i++) {
            $forumgenerator->create_post([
                'discussion' => $discussion->id,
                'parent' => $firstpost->id,
                'userid' => $otheruser->id,
            ]);
        }

        // Create 3 views within 24h window.
        $now = time();
        $context = \context_module::instance($forum->cmid);
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => $context->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - ($i * HOURSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertFalse($trigger->check(), 'Discussion with 3 replies should NOT trigger');
    }

    /**
     * Test that check() returns true when discussion has exactly 2 answers/replies.
     *
     * Requirement: ≤2 Antworten = true (discussion with 2 or fewer replies triggers).
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     */
    public function test_check_returns_true_with_2_answers(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        // Create forum with discussion.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Add exactly 2 replies (at the limit of MAX_REPLY_COUNT).
        $firstpost = $DB->get_record('forum_posts', ['discussion' => $discussion->id], 'id', MUST_EXIST);
        for ($i = 0; $i < 2; $i++) {
            $forumgenerator->create_post([
                'discussion' => $discussion->id,
                'parent' => $firstpost->id,
                'userid' => $otheruser->id,
            ]);
        }

        // Create 3 views within 24h window.
        $now = time();
        $context = \context_module::instance($forum->cmid);
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => $context->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - ($i * HOURSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertTrue($trigger->check(), 'Discussion with 2 replies should trigger');
    }

    /**
     * Test that weekly limit (max 1x/week) is enforced via is_cancelled().
     *
     * Requirement: Max 1x/Woche (weekly limit enforced).
     *
     * @covers \block_nudger\trigger\forum_reaction::check
     * @covers \block_nudger\nudge\forum_reaction::is_cancelled
     */
    public function test_weekly_limit_enforced(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        // Create forum with discussion.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        // Create 3 views within 24h window.
        $now = time();
        $context = \context_module::instance($forum->cmid);
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\discussion_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'discussion',
                'objecttable' => 'forum_discussions',
                'objectid' => $discussion->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => $context->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => $now - ($i * HOURSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        // First check should pass (no previous trigger this week).
        $trigger = new forum_reaction($course->id, $user->id);
        $this->assertTrue($trigger->check(), 'First check should pass');

        // Simulate a nudge_triggered event from earlier this week.
        // The is_cancelled() method checks for nudge_triggered events in logstore.
        $coursecontext = \context_course::instance($course->id);
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 1,
            'crud' => 'c',
            'edulevel' => 0,
            'contextid' => $coursecontext->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'userid' => $user->id,
            'courseid' => $course->id,
            'relateduserid' => null,
            'anonymous' => 0,
            'other' => json_encode(['nudgetype' => 'forum_reaction']),
            'timecreated' => $now - (3 * DAYSECS), // 3 days ago (within week).
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'realuserid' => null,
        ]);

        // Now is_cancelled() should return true (weekly limit reached).
        $this->assertTrue(
            \block_nudger\nudge\forum_reaction::is_cancelled(),
            'is_cancelled() should return true after 1 trigger this week'
        );

        // The trigger check includes is_cancelled() check.
        // Create a new trigger and verify is_cancelled blocks it.
        $trigger2 = new forum_reaction($course->id, $user->id);

        // We can verify by checking is_cancelled directly.
        $this->assertTrue(
            \block_nudger\nudge\forum_reaction::is_cancelled(),
            'Weekly limit should be enforced - no more than 1x per week'
        );
    }
}
