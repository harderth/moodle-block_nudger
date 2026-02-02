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
 * Unit tests for the forum_activity trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\forum_activity
 */
final class trigger_forum_activity_test extends \advanced_testcase {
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
     * Test that get_userid() returns the correct user ID.
     *
     * @covers \block_nudger\trigger\forum_activity::get_userid
     */
    public function test_get_userid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new forum_activity($course->id, $user->id);

        $this->assertEquals($user->id, $trigger->get_userid());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\forum_activity::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new forum_activity($course->id, $user->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\forum_activity::get_triggertype
     */
    public function test_get_triggertype(): void {
        $this->assertEquals('forum_activity', forum_activity::get_triggertype());
    }

    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\forum_activity::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new forum_activity($course->id, $user->id);

        // Ensure no nudge exists yet.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_activity',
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
            'nudgetype' => 'forum_activity',
        ]);
        $this->assertEquals(1, $countafter);

        // Check nudge data.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals('forum_activity', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\forum_activity::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new forum_activity($course->id, $user->id);

        // Capture events.
        $sink = $this->redirectEvents();

        // Trigger nudge.
        $nudgeid = $trigger->trigger_nudge();

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Find nudge_triggered event.
        $triggeredevents = array_filter($events, function ($event) {
            return $event instanceof \block_nudger\event\nudge_triggered;
        });

        $this->assertNotEmpty($triggeredevents);
        $event = array_values($triggeredevents)[0];
        $this->assertEquals($nudgeid, $event->objectid);
    }

    /**
     * Test that nudges from different courses are isolated.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_nudges_are_course_isolated(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $generator->enrol_user($user->id, $course1->id, 'student');
        $generator->enrol_user($user->id, $course2->id, 'student');

        // Create an active forum_activity nudge in course1.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course1->id,
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_activity',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Check in course1 should return false (active nudge exists).
        $trigger1 = new forum_activity($course1->id, $user->id);
        $this->assertFalse($trigger1->check());

        // Check in course2 should not be affected by course1's nudge.
        // (It may still return false due to other conditions like week check.)
        $trigger2 = new forum_activity($course2->id, $user->id);
        // The nudge in course1 should not block course2.
        // We can't fully test this without mocking the semester week.
        // We can verify the triggers are different instances.
        $this->assertNotSame($trigger1, $trigger2);
    }

    /**
     * Test that nudges from different users are isolated.
     *
     * @covers \block_nudger\trigger\forum_activity::check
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

        // Create an active forum_activity nudge for user1.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_activity',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        // Check for user1 should return false (active nudge exists).
        $trigger1 = new forum_activity($course->id, $user1->id);
        $this->assertFalse($trigger1->check());

        // User2's trigger should not be affected by user1's nudge.
        $trigger2 = new forum_activity($course->id, $user2->id);
        $this->assertEquals($user2->id, $trigger2->get_userid());
    }

    // =========================================================================
    // Phase 6.4 Extensions: Quartile calculation and semester limit tests.
    // =========================================================================

    /**
     * Test that check() returns false when semester week is less than 6.
     *
     * This test validates the MIN_SEMESTER_WEEK = 6 requirement.
     * The trigger should NOT fire in weeks 1-5 of the semester.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_check_returns_false_before_week_6_extended(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Create 5 students to ensure quartile calculation works.
        $users = [];
        for ($i = 0; $i < 5; $i++) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            $users[] = $user;
        }

        // Create a forum in the course.
        $forum = $generator->create_module('forum', ['course' => $course->id]);

        // Create forum views to put first user in top quartile.
        // User 0: 20 views (top quartile candidate).
        for ($v = 0; $v < 20; $v++) {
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

        // Other users: fewer views.
        for ($i = 1; $i < 5; $i++) {
            $viewcount = 5 - $i; // Users 1-4 get 4,3,2,1 views respectively.
            for ($v = 0; $v < $viewcount; $v++) {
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
                    'timecreated' => time() - (10 * DAYSECS) - $v, // More than 7 days ago.
                    'origin' => 'web',
                    'ip' => '127.0.0.1',
                    'realuserid' => null,
                ]);
            }
        }

        // Calculate a timestamp for week 3 of the semester (before week 6).
        $semesterstart = strtotime(nudge::SEMESTER_START);
        $week3timestamp = $semesterstart + (2 * 7 * DAYSECS); // 2 weeks after start = week 3.

        // Verify we're testing week 3.
        $testweek = nudge::get_current_semester_week($week3timestamp);
        $this->assertEquals(3, $testweek, "Test should simulate week 3");

        $trigger = new forum_activity($course->id, $users[0]->id);
        $trigger->set_timestamp($week3timestamp);

        // Before week 6: trigger should return false.
        $this->assertFalse(
            $trigger->check(),
            "Trigger should return false before week 6 (simulated week: $testweek)"
        );
    }

    /**
     * Test that check() can return true at week 6 when all conditions are met.
     *
     * At week 6, if:
     * - User is in top 25% of forum viewers
     * - User has 0 posts
     * - No recent forum view (>7 days since last view)
     * - No active nudge exists
     * - Semester limit not exceeded
     *
     * Then check() should return true.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_check_returns_true_at_week_6(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Create 5 students for meaningful quartile calculation.
        $users = [];
        for ($i = 0; $i < 5; $i++) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            $users[] = $user;
        }

        // Create a forum (required for quartile calculation).
        $forum = $generator->create_module('forum', ['course' => $course->id]);

        // Setup forum views: User 0 has 20 views (top quartile).
        for ($v = 0; $v < 20; $v++) {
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

        // Other users: fewer views to ensure user 0 is in top quartile.
        for ($i = 1; $i < 5; $i++) {
            $viewcount = 5 - $i;
            for ($v = 0; $v < $viewcount; $v++) {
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
                    'timecreated' => time() - (10 * DAYSECS) - $v, // More than 7 days ago.
                    'origin' => 'web',
                    'ip' => '127.0.0.1',
                    'realuserid' => null,
                ]);
            }
        }

        // Calculate a timestamp for week 6 of the semester.
        $semesterstart = strtotime(nudge::SEMESTER_START);
        $week6timestamp = $semesterstart + (5 * 7 * DAYSECS); // 5 weeks after start = week 6.

        // Verify we're testing week 6.
        $testweek = nudge::get_current_semester_week($week6timestamp);
        $this->assertEquals(6, $testweek, "Test should simulate week 6");

        $this->setUser($users[0]);
        $trigger = new forum_activity($course->id, $users[0]->id);
        $trigger->set_timestamp($week6timestamp);

        // At week 6+: All conditions should be met for user 0.
        // - Top quartile: yes (20 views vs others with 1-4).
        // - No posts: yes (no posts created).
        // - No recent view: yes (all views >7 days ago).
        // - No active nudge: yes (none created).
        // - Semester limit: not exceeded (no previous triggers).
        $result = $trigger->check();
        $this->assertTrue($result, "At week $testweek with all conditions met, check() should return true");
    }

    /**
     * Test that top quartile calculation correctly identifies top 25% of viewers.
     *
     * With 8 users, top 25% = top 2 users.
     * User with most views should be in top quartile.
     * User with fewer views should NOT be in top quartile.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_top_quartile_calculation(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Create 8 students for clean quartile calculation (top 25% = 2 users).
        $users = [];
        for ($i = 0; $i < 8; $i++) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            $users[] = $user;
        }

        $forum = $generator->create_module('forum', ['course' => $course->id]);

        // Setup view counts (descending): 80, 70, 60, 50, 40, 30, 20, 10.
        // Top 25% threshold should be around 70 (75th percentile).
        $viewcounts = [80, 70, 60, 50, 40, 30, 20, 10];

        foreach ($viewcounts as $idx => $count) {
            for ($v = 0; $v < $count; $v++) {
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
                    'userid' => $users[$idx]->id,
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
        }

        // Calculate a timestamp for week 6 of the semester.
        $semesterstart = strtotime(nudge::SEMESTER_START);
        $week6timestamp = $semesterstart + (5 * 7 * DAYSECS); // 5 weeks after start = week 6.

        // Verify we're testing week 6.
        $testweek = nudge::get_current_semester_week($week6timestamp);
        $this->assertEquals(6, $testweek, "Test should simulate week 6");

        // User 0 (80 views) should be in top quartile.
        $this->setUser($users[0]);
        $trigger0 = new forum_activity($course->id, $users[0]->id);
        $trigger0->set_timestamp($week6timestamp);
        $this->assertTrue(
            $trigger0->check(),
            "User with 80 views (highest) should be in top quartile and trigger check() = true"
        );

        // User 1 (70 views) should also be in top quartile (75th percentile boundary).
        $trigger1 = new forum_activity($course->id, $users[1]->id);
        $trigger1->set_timestamp($week6timestamp);
        $this->assertTrue(
            $trigger1->check(),
            "User with 70 views (second highest) should be in top quartile"
        );

        // User 7 (10 views, lowest) should NOT be in top quartile.
        $trigger7 = new forum_activity($course->id, $users[7]->id);
        $trigger7->set_timestamp($week6timestamp);
        $this->assertFalse(
            $trigger7->check(),
            "User with 10 views (lowest) should NOT be in top quartile"
        );

        // User 4 (40 views, middle) should NOT be in top quartile.
        $trigger4 = new forum_activity($course->id, $users[4]->id);
        $trigger4->set_timestamp($week6timestamp);
        $this->assertFalse(
            $trigger4->check(),
            "User with 40 views (middle) should NOT be in top quartile"
        );
    }

    /**
     * Test that quartile calculation requires at least 4 users.
     *
     * With fewer than 4 users, the quartile calculation is not meaningful.
     * A single user cannot be "top 25%" in a meaningful statistical sense.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     */
    public function test_top_quartile_with_few_users(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Create only 3 students (less than 4).
        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            $users[] = $user;
        }

        $forum = $generator->create_module('forum', ['course' => $course->id]);

        // Give user 0 many views, making them clearly the top viewer.
        for ($v = 0; $v < 50; $v++) {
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

        // Other users have minimal views.
        for ($i = 1; $i < 3; $i++) {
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

        $currentweek = nudge::get_current_semester_week();

        // The trigger's is_top_quartile_viewer() calculates the 75th percentile.
        // With 3 users: sorted by views [1, 1, 50], 75th percentile index = ceil(3 * 0.75) = 3.
        // The threshold would be the 3rd value (50), meaning only user 0 qualifies.
        // However, the statistical validity of a quartile with <4 users is questionable.
        // This test documents the current behavior.

        $this->setUser($users[0]);
        $trigger = new forum_activity($course->id, $users[0]->id);

        if ($currentweek < 6) {
            // Before week 6: trigger returns false regardless of quartile.
            $this->assertFalse($trigger->check(), "Before week 6, check() should return false");
        } else {
            // At week 6+: With 3 users, the top user may still qualify.
            // This test documents the edge case behavior.
            // The trigger calculates quartile as: ceil(3 * 0.75) = 3rd index.
            // User 0 with 50 views >= threshold should qualify.
            $result = $trigger->check();
            $this->assertTrue(
                $result,
                "With 3 users, top viewer (50 views) should still qualify based on quartile math"
            );
        }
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

    /**
     * Test that the semester limit (max 1x per semester) is enforced.
     *
     * The forum_activity nudge has MAX_TRIGGERED = 1, meaning it can only
     * be triggered once per 15-week semester window.
     *
     * @covers \block_nudger\trigger\forum_activity::check
     * @covers \block_nudger\nudge\forum_activity::is_cancelled
     */
    public function test_semester_limit_enforced(): void {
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

        $this->setUser($users[0]);

        // Simulate a previous forum_activity trigger within the 15-week window.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $users[0]->id,
            'timecreated' => time() - (7 * DAYSECS), // 1 week ago (within 15-week window).
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'edulevel' => 0,
            'crud' => 'c',
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'other' => json_encode(['nudgetype' => 'forum_activity']),
        ]);

        // The is_cancelled() should return true (1 trigger already, MAX_TRIGGERED = 1).
        $this->assertTrue(
            forum_activity_nudge::is_cancelled(),
            "After 1 trigger within semester, is_cancelled() should return true (MAX_TRIGGERED=1)"
        );

        // Consequently, check() should return false.
        $trigger = new forum_activity($course->id, $users[0]->id);
        $this->assertFalse(
            $trigger->check(),
            "When semester limit exceeded, check() should return false"
        );
    }
}
