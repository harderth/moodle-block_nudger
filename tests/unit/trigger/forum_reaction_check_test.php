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

/**
 * Unit tests for the forum_reaction trigger class - basic check() behavior.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\forum_reaction
 */
final class forum_reaction_check_test extends \advanced_testcase {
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

        // User2's trigger should not be affected by user1's nudge.
        $trigger2 = new forum_reaction($course->id, $user2->id);
        $this->assertEquals($user2->id, $trigger2->get_userid());
    }
}
