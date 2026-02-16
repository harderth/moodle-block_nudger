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
 * Unit tests for lecture_active trigger getters, trigger_nudge(), and create_for_eligible_students().
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\lecture_active
 */
final class lecture_active_actions_test extends \advanced_testcase {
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
            time() // Postcreated.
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
}
