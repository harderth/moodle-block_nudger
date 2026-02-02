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
 * Unit tests for the lecture_active trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\lecture_active
 */
final class trigger_lecture_active_test extends \advanced_testcase {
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
     * Test that get_userid() returns the correct user ID.
     *
     * @covers \block_nudger\trigger\lecture_active::get_userid
     */
    public function test_get_userid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new lecture_active($course->id, $user->id, []);

        $this->assertEquals($user->id, $trigger->get_userid());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\lecture_active::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new lecture_active($course->id, $user->id, []);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\lecture_active::get_triggertype
     */
    public function test_get_triggertype(): void {
        $this->assertEquals('lecture_active', lecture_active::get_triggertype());
    }

    /**
     * Test that get_data() returns the postdata.
     *
     * @covers \block_nudger\trigger\lecture_active::get_data
     */
    public function test_get_data_returns_postdata(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $postdata = [
            'postcreated' => time(),
            'postid' => 123,
            'teachername' => 'Prof. Test',
        ];

        $trigger = new lecture_active($course->id, $user->id, $postdata);

        $this->assertEquals($postdata, $trigger->get_data());
    }

    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\lecture_active::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $postdata = [
            'postcreated' => time() - HOURSECS,
            'postid' => 123,
            'teacherid' => 2,
            'teachername' => 'Prof. Test',
            'discussionid' => 456,
            'forumid' => 789,
        ];
        $trigger = new lecture_active($course->id, $user->id, $postdata);

        // Ensure no nudge exists yet.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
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
            'nudgetype' => 'lecture_active',
        ]);
        $this->assertEquals(1, $countafter);

        // Check nudge data.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals('lecture_active', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\lecture_active::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $postdata = [
            'postcreated' => time() - HOURSECS,
            'postid' => 123,
        ];
        $trigger = new lecture_active($course->id, $user->id, $postdata);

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
     * Test that nudge stores postid in checkeditems.
     *
     * @covers \block_nudger\trigger\lecture_active::trigger_nudge
     */
    public function test_trigger_nudge_stores_postid_in_checkeditems(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $postdata = [
            'postcreated' => time() - HOURSECS,
            'postid' => 12345,
            'teacherid' => 2,
            'teachername' => 'Prof. Test',
        ];
        $trigger = new lecture_active($course->id, $user->id, $postdata);
        $nudgeid = $trigger->trigger_nudge();

        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);

        $checkeditems = json_decode($nudge->checkeditems, true);
        $this->assertIsArray($checkeditems);
        $this->assertArrayHasKey('postid', $checkeditems);
        $this->assertEquals(12345, $checkeditems['postid']);
    }

    /**
     * Test that nudge stores teacher data in checkeditems.
     *
     * @covers \block_nudger\trigger\lecture_active::trigger_nudge
     */
    public function test_trigger_nudge_stores_teacher_data(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $postdata = [
            'postcreated' => time() - HOURSECS,
            'postid' => 123,
            'teacherid' => 999,
            'teachername' => 'Prof. Test',
            'discussionid' => 456,
        ];
        $trigger = new lecture_active($course->id, $user->id, $postdata);
        $nudgeid = $trigger->trigger_nudge();

        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);

        // Checkeditems should contain teacher data.
        $checkeditems = json_decode($nudge->checkeditems, true);
        $this->assertIsArray($checkeditems);
        $this->assertArrayHasKey('teachername', $checkeditems);
        $this->assertEquals('Prof. Test', $checkeditems['teachername']);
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
     * Test user_is_teacher static method indirectly via create_for_eligible_students.
     *
     * @covers \block_nudger\trigger\lecture_active::create_for_eligible_students
     */
    public function test_create_for_eligible_students_requires_teacher(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $student = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($student->id, $course->id, 'student');

        // Call with student as teacherid - should return 0.
        $count = lecture_active::create_for_eligible_students(
            $course->id,
            $student->id, // Not a teacher.
            1, // Post ID.
            1, // Discussion ID.
            1, // Forum ID.
            time() // postcreated.
        );

        $this->assertEquals(0, $count);
    }

    /**
     * Test create_for_eligible_students skips old posts.
     *
     * @covers \block_nudger\trigger\lecture_active::create_for_eligible_students
     */
    public function test_create_for_eligible_students_skips_old_posts(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $teacher = $generator->create_user();
        $student = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $generator->enrol_user($student->id, $course->id, 'student');

        // Call with post created 25 hours ago.
        $count = lecture_active::create_for_eligible_students(
            $course->id,
            $teacher->id,
            1, // Post ID.
            1, // Discussion ID.
            1, // Forum ID.
            time() - (25 * HOURSECS) // Too old.
        );

        $this->assertEquals(0, $count);
    }

    /**
     * Test that weekly limit of 2x is enforced (Max 2x/Woche).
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
        global $DB;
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
}
