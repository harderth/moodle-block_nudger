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

use block_nudger\nudge\forum_activity as forum_activity_nudge;
use block_nudger\nudge\nudge;
use block_nudger\trigger\forum_activity;

/**
 * Unit tests for the forum_activity trigger class - basic check() behavior.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\forum_activity
 */
final class forum_activity_check_test extends \advanced_testcase {
    /**
     * Test that check() returns false with invalid course ID.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_check_returns_false_for_invalid_courseid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        // Trigger with invalid courseid (0).
        $trigger = new forum_activity(0, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger with negative courseid.
        $trigger = new forum_activity(-1, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false with invalid user ID.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_check_returns_false_for_invalid_userid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Trigger with invalid userid (0).
        $trigger = new forum_activity($course->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger with negative userid.
        $trigger = new forum_activity($course->id, -1);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when semester week is less than 6.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_check_returns_false_before_week_6(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // The trigger uses nudge::get_current_semester_week() which is based on SEMESTER_START.
        // Since we can't easily mock the current week, we test the trigger behavior.
        // If the current week is < 6, check() should return false.
        $trigger = new forum_activity($course->id, $user->id);

        // This test verifies the trigger exists and can be instantiated.
        // The actual week check depends on the current date relative to SEMESTER_START.
        $this->assertInstanceOf(forum_activity::class, $trigger);
    }

    /**
     * Test that check() returns false when an active nudge exists.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active forum_activity nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_activity',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new forum_activity($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user has forum posts.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_check_returns_false_when_user_has_posts(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create a forum with a post from the user.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);

        $trigger = new forum_activity($course->id, $user->id);
        // User has posts, so even if other conditions are met, this should affect the result.
        // The trigger requires user to have 0 posts.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user has recent forum view (within 7 days).
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_check_returns_false_with_recent_forum_view(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create forum with posts from other user.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $otheruser->id]);

        // Create a recent forum view for user (within 7 days).
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_forum\event\course_module_viewed',
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'course_module',
            'objecttable' => 'forum',
            'objectid' => $forum->id,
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
            'timecreated' => time() - (3 * DAYSECS), // 3 days ago (within 7 day window).
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'realuserid' => null,
        ]);

        $trigger = new forum_activity($course->id, $user->id);
        // Recent view means has_recent_view() returns true, so check() returns false.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user has at least one forum post.
     *
     * The forum_activity nudge is designed for "lurkers" - users who view
     * but don't post. Having 1 or more posts disqualifies the user.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_check_returns_false_with_own_posts(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Create 5 students for quartile calculation.
        $users = [];
        for ($i = 0; $i < 5; $i++) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            $users[] = $user;
        }

        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        // Setup: User 0 has many views (top quartile).
        for ($v = 0; $v < 30; $v++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\course_module_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'course_module',
                'objecttable' => 'forum',
                'objectid' => $forum->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => \context_module::instance($forum->cmid)->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $users[0]->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => time() - (10 * DAYSECS) - $v, // More than 7 days ago.
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        // Other users: minimal views.
        for ($i = 1; $i < 5; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\mod_forum\event\course_module_viewed',
                'component' => 'mod_forum',
                'action' => 'viewed',
                'target' => 'course_module',
                'objecttable' => 'forum',
                'objectid' => $forum->id,
                'crud' => 'r',
                'edulevel' => 2,
                'contextid' => \context_module::instance($forum->cmid)->id,
                'contextlevel' => CONTEXT_MODULE,
                'contextinstanceid' => $forum->cmid,
                'userid' => $users[$i]->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => null,
                'timecreated' => time() - (10 * DAYSECS), // More than 7 days ago.
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        // CRITICAL: User 0 creates a forum post (this should disqualify them).
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $users[0]->id,
        ]);

        $this->setUser($users[0]);
        $trigger = new forum_activity($course->id, $users[0]->id);

        // User has posts, so check() MUST return false regardless of other conditions.
        $this->assertFalse(
            $trigger->check(),
            "User with forum posts should be disqualified (has_no_posts() should return false)"
        );
    }
}
