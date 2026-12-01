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
use block_nudger\trigger\lecture_active;

/**
 * Unit tests for lecture_active trigger check() behavior.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\lecture_active
 */
final class lecture_active_check_test extends \advanced_testcase {
    /**
     * Test that check() returns false with invalid course ID.
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_check_returns_false_for_invalid_courseid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        // Trigger with invalid courseid (0).
        $trigger = new lecture_active(0, $user->id, []);
        $this->assertFalse($trigger->check());

        // Trigger with negative courseid.
        $trigger = new lecture_active(-1, $user->id, []);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false with invalid user ID.
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_check_returns_false_for_invalid_userid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Trigger with invalid userid (0).
        $trigger = new lecture_active($course->id, 0, []);
        $this->assertFalse($trigger->check());

        // Trigger with negative userid.
        $trigger = new lecture_active($course->id, -1, []);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when an active nudge exists.
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active lecture_active nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'lecture_active',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $postdata = ['postcreated' => time() - HOURSECS];
        $trigger = new lecture_active($course->id, $user->id, $postdata);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when post is too old (>24h).
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_check_returns_false_when_post_too_old(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Post created 25 hours ago (outside 24h window).
        $postdata = ['postcreated' => time() - (25 * HOURSECS)];
        $trigger = new lecture_active($course->id, $user->id, $postdata);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when postcreated is missing.
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_check_returns_false_when_postcreated_missing(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Empty postdata - no postcreated.
        $trigger = new lecture_active($course->id, $user->id, []);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when already nudged for same post.
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_check_returns_false_when_already_nudged_for_post(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $postid = 12345;

        // Create existing nudge with this postid in checkeditems.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'lecture_active',
            'checkeditems' => json_encode(['postid' => $postid]),
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        $postdata = [
            'postcreated' => time() - HOURSECS,
            'postid' => $postid,
        ];
        $trigger = new lecture_active($course->id, $user->id, $postdata);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true when conditions are met.
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_check_returns_true_when_conditions_met(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Post created 1 hour ago (within 24h window).
        $postdata = [
            'postcreated' => time() - HOURSECS,
            'postid' => 99999,
            'teacherid' => 2,
            'teachername' => 'Prof. Test',
        ];

        $trigger = new lecture_active($course->id, $user->id, $postdata);
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that nudges from different users are isolated.
     *
     * @covers \block_nudger\trigger\lecture_active::check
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

        // Create an active lecture_active nudge for user1.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'lecture_active',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        $postdata = ['postcreated' => time() - HOURSECS];

        // Check for user1 should return false (active nudge exists).
        $trigger1 = new lecture_active($course->id, $user1->id, $postdata);
        $this->assertFalse($trigger1->check());

        // User2's trigger should not be affected by user1's nudge.
        $trigger2 = new lecture_active($course->id, $user2->id, $postdata);
        $this->assertEquals($user2->id, $trigger2->get_userid());
    }

    /**
     * Test that weekly limit of 2x is enforced (Max 2x/week).
     *
     * Requirement: lecture_active nudge should not trigger more than 2 times per week.
     * This tests the frequency limit via is_cancelled() which is checked in check().
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_weekly_limit_2x_enforced(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Insert 2 log entries for lecture_active nudge triggered in the past week.
        // This simulates that the student already received 2 nudges this week.
        $context = \context_course::instance($course->id);
        for ($i = 0; $i < 2; $i++) {
            $logdata = [
                'eventname' => '\\block_nudger\\event\\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => $i + 100,
                'crud' => 'c',
                'edulevel' => 0,
                'contextid' => $context->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => json_encode(['nudgetype' => 'lecture_active']),
                'timecreated' => time() - ($i * DAYSECS), // Today and yesterday.
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ];
            $DB->insert_record('logstore_standard_log', $logdata);
        }

        // Try to trigger a new nudge - should fail due to weekly limit.
        $postdata = [
            'postcreated' => time() - HOURSECS,
            'postid' => 99998,
            'teacherid' => 2,
            'teachername' => 'Prof. Test',
        ];

        $trigger = new lecture_active($course->id, $user->id, $postdata);

        // The check() should return false because weekly limit (2x) is reached.
        $this->assertFalse(
            $trigger->check(),
            'Trigger should return false when weekly limit of 2x is reached'
        );
    }

    /**
     * Test that trigger only fires in first login session after teacher post.
     *
     * Requirement: lecture_active should only trigger on the student's first
     * session within 24 hours after the teacher post, not on subsequent sessions.
     *
     * This test verifies the is_first_session_after_post() logic by checking
     * that the trigger still works when conditions are met (post is recent,
     * and student is viewing the course for the first time after the post).
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_first_session_only_logic(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Scenario 1: Post created 1 hour ago, no previous logins after post.
        // This should be the "first session" scenario - trigger should work.
        $postcreated = time() - HOURSECS;
        $postdata = [
            'postcreated' => $postcreated,
            'postid' => 88888,
            'teacherid' => 2,
            'teachername' => 'Prof. First Session',
        ];

        $trigger = new lecture_active($course->id, $user->id, $postdata);

        // Should return true - this is the first session after the post.
        $this->assertTrue(
            $trigger->check(),
            'Trigger should return true for first session after teacher post'
        );

        // Scenario 2: Post is too old (outside 24h window).
        // Even if it's the "first session", post must be within 24h.
        $oldpostdata = [
            'postcreated' => time() - (25 * HOURSECS), // 25 hours ago - outside window.
            'postid' => 77777,
            'teacherid' => 2,
            'teachername' => 'Prof. Old Post',
        ];

        $triggerold = new lecture_active($course->id, $user->id, $oldpostdata);

        // Should return false - post is outside the 24h window.
        $this->assertFalse(
            $triggerold->check(),
            'Trigger should return false when post is older than 24 hours'
        );

        // Scenario 3: No postcreated timestamp provided.
        // Cannot determine if this is the first session without knowing when post was created.
        $notimedatapost = [
            'postid' => 66666,
            'teacherid' => 2,
            'teachername' => 'Prof. No Time',
        ];

        $triggernotime = new lecture_active($course->id, $user->id, $notimedatapost);

        // Should return false - cannot verify first session without postcreated.
        $this->assertFalse(
            $triggernotime->check(),
            'Trigger should return false when postcreated is missing'
        );
    }

    /**
     * Test that check() returns false when student already logged in after the post.
     *
     * Requirement: "only on the first login session after the post"
     * If the student has already had a login session after the teacher post,
     * subsequent sessions should NOT trigger the nudge.
     *
     * @covers \block_nudger\trigger\lecture_active::check
     */
    public function test_check_returns_false_when_not_first_session_after_post(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Post was created 2 hours ago.
        $postcreated = time() - (2 * HOURSECS);

        // Simulate that the student already logged in 1 hour after the post.
        $context = \context_system::instance();
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\core\event\user_loggedin',
            'component' => 'core',
            'action' => 'loggedin',
            'target' => 'user',
            'objecttable' => 'user',
            'objectid' => $user->id,
            'crud' => 'r',
            'edulevel' => 0,
            'contextid' => $context->id,
            'contextlevel' => CONTEXT_SYSTEM,
            'contextinstanceid' => 0,
            'userid' => $user->id,
            'courseid' => 0,
            'relateduserid' => null,
            'anonymous' => 0,
            'other' => null,
            'timecreated' => $postcreated + HOURSECS, // 1 hour after post.
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'realuserid' => null,
        ]);

        $postdata = [
            'postcreated' => $postcreated,
            'postid' => 55555,
            'teacherid' => 2,
            'teachername' => 'Prof. Test',
        ];

        $trigger = new lecture_active($course->id, $user->id, $postdata);

        // Should return false - student already had a session after the post.
        $this->assertFalse(
            $trigger->check(),
            'Trigger should return false when student already logged in after the post'
        );
    }
}
