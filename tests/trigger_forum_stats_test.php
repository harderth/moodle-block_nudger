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
use block_nudger\trigger\forum_stats;

defined('MOODLE_INTERNAL') || die();

/**
 * Unit tests for the forum_stats trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\forum_stats
 */
final class trigger_forum_stats_test extends \advanced_testcase {

    /**
     * Test that check() returns false with invalid course ID.
     *
     * @covers \block_nudger\trigger\forum_stats::check
     */
    public function test_check_returns_false_for_invalid_courseid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        // Trigger with invalid courseid (0).
        $trigger = new forum_stats(0, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger with negative courseid.
        $trigger = new forum_stats(-1, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false with invalid user ID.
     *
     * @covers \block_nudger\trigger\forum_stats::check
     */
    public function test_check_returns_false_for_invalid_userid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Trigger with invalid userid (0).
        $trigger = new forum_stats($course->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger with negative userid.
        $trigger = new forum_stats($course->id, -1);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when forum has less than 3 posts per week.
     *
     * @covers \block_nudger\trigger\forum_stats::check
     */
    public function test_check_returns_false_for_inactive_forum(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create a forum with only 2 posts (below threshold of 3).
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        // Create 2 discussions (2 posts total - initial posts).
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);

        $trigger = new forum_stats($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when an active nudge exists.
     *
     * @covers \block_nudger\trigger\forum_stats::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create active forum with enough posts.
        $this->create_active_forum($generator, $course, $user);

        // Create an active forum_stats nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_stats',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new forum_stats($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true when user has 3+ forum visits and 0 posts.
     *
     * @covers \block_nudger\trigger\forum_stats::check
     */
    public function test_check_returns_true_with_visits_without_posts(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create active forum with 3+ posts from other user (to make forum active).
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        // Create 3 discussions from other user.
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $otheruser->id]);
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $otheruser->id]);
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $otheruser->id]);

        // Create 3 forum view log entries for user (without posts).
        $now = time();
        for ($i = 0; $i < 3; $i++) {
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
                'timecreated' => $now - ($i * DAYSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $trigger = new forum_stats($course->id, $user->id);
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that check() returns true when no nudge was triggered in the last 14 days.
     *
     * @covers \block_nudger\trigger\forum_stats::check
     */
    public function test_check_returns_true_after_14_day_interval(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create active forum.
        $this->create_active_forum($generator, $course, $user);

        // Create an old inactive forum_stats nudge (15 days old).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'forum_stats',
            'timecreated' => time() - (15 * DAYSECS),
            'timemodified' => time() - (15 * DAYSECS),
            'usermodified' => $user->id,
        ]);

        $trigger = new forum_stats($course->id, $user->id);
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that check() returns false when a nudge was triggered within the last 14 days.
     *
     * @covers \block_nudger\trigger\forum_stats::check
     */
    public function test_check_returns_false_within_14_day_interval(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create active forum.
        $this->create_active_forum($generator, $course, $user);

        // Create a recent inactive forum_stats nudge (10 days old - within 14 day window).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'forum_stats',
            'timecreated' => time() - (10 * DAYSECS),
            'timemodified' => time() - (10 * DAYSECS),
            'usermodified' => $user->id,
        ]);

        $trigger = new forum_stats($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\forum_stats::get_triggertype
     */
    public function test_get_triggertype(): void {
        $this->assertEquals('forum_stats', forum_stats::get_triggertype());
    }

    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\forum_stats::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new forum_stats($course->id, $user->id);

        // Ensure no nudge exists yet.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_stats',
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
            'nudgetype' => 'forum_stats',
        ]);
        $this->assertEquals(1, $countafter);

        // Check nudge data.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals('forum_stats', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
        $this->assertEquals('forum_stats', $nudge->triggerinfo);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\forum_stats::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new forum_stats($course->id, $user->id);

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
     * Test that a forum with exactly 3 posts per week is considered active.
     *
     * @covers \block_nudger\trigger\forum_stats::check
     */
    public function test_is_forum_active_threshold(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create a forum with exactly 3 posts (at threshold).
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        // Create 3 discussions (3 posts total - initial posts).
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);

        // Forum should be active with exactly 3 posts.
        // Since the user already has posts, no visit trigger occurs.
        // But the interval trigger should fire since no previous nudge exists.
        $trigger = new forum_stats($course->id, $user->id);
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that get_userid() returns the correct user ID.
     *
     * @covers \block_nudger\trigger\forum_stats::get_userid
     */
    public function test_get_userid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new forum_stats($course->id, $user->id);

        $this->assertEquals($user->id, $trigger->get_userid());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\forum_stats::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new forum_stats($course->id, $user->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Helper method to create an active forum with 3+ posts.
     *
     * @param \testing_data_generator $generator
     * @param object $course
     * @param object $user
     * @return object The created forum
     */
    private function create_active_forum($generator, $course, $user) {
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        // Create 3 discussions (3 posts total - initial posts).
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);
        $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);

        return $forum;
    }
}
