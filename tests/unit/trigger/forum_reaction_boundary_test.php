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
 * Unit tests for the forum_reaction trigger class - boundary and requirement tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\forum_reaction
 */
final class forum_reaction_boundary_test extends \advanced_testcase {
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
            $now, // Now (0h ago).
            $now - (8 * HOURSECS), // 8 hours ago.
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
}
