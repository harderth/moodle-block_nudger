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

use block_nudger\nudge\exam_prep_activate as exam_prep_activate_nudge;
use block_nudger\nudge\nudge;
use block_nudger\trigger\exam_generic;

/**
 * Unit tests for the exam_generic trigger class - accessor and action method tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\exam_generic
 */
final class exam_generic_actions_test extends \advanced_testcase {
    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\exam_generic::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new exam_generic($course->id, $user->id);

        // Make sure no nudge exists yet.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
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
            'nudgetype' => 'exam_generic',
        ]);
        $this->assertEquals(1, $countafter);

        // Check nudge data.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals('exam_generic', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
        $this->assertEquals('exam_generic', $nudge->triggerinfo);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\exam_generic::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new exam_generic($course->id, $user->id);

        // Capture events.
        $sink = $this->redirectEvents();

        // Trigger nudge.
        $nudgeid = $trigger->trigger_nudge();

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Look for nudge_triggered event.
        $triggeredevents = array_filter($events, function ($event) {
            return $event instanceof \block_nudger\event\nudge_triggered;
        });

        $this->assertNotEmpty($triggeredevents);
        $event = array_values($triggeredevents)[0];
        $this->assertEquals($nudgeid, $event->objectid);
    }

    /**
     * Test that check() for one user is not affected by another user's settings or nudges.
     *
     * User A has exam settings, User B should still be able to trigger (in Phase 0).
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_not_affected_by_other_users(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $usera = $generator->create_user();
        $userb = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($usera->id, $course->id, 'student');
        $generator->enrol_user($userb->id, $course->id, 'student');

        // User A has exam settings.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $usera->id,
            'courseid' => $course->id,
            'exam_date' => time() + (14 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $usera->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // User A also has an active exam_generic nudge (actually illogical, but for testing).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $usera->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_generic',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $usera->id,
        ]);

        // Trigger for User A should be false due to settings/nudge.
        $triggera = new exam_generic($course->id, $usera->id);
        $this->assertFalse($triggera->check());

        // Trigger for User B should not be affected by User A's settings/nudge.
        $triggerb = new exam_generic($course->id, $userb->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            $this->assertTrue($triggerb->check());
        } else {
            // In phases 1-3 exam_generic is not active.
            $this->assertFalse($triggerb->check());
        }
    }

    /**
     * Test check() with nudge in different course.
     *
     * Active nudge in Course A should not affect trigger for Course B.
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_not_affected_by_other_course_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();
        $generator->enrol_user($user->id, $coursea->id, 'student');
        $generator->enrol_user($user->id, $courseb->id, 'student');

        // Active nudge in course A.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $coursea->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_generic',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Trigger for course A should be false.
        $triggera = new exam_generic($coursea->id, $user->id);
        $this->assertFalse($triggera->check());

        // Trigger for course B should not be affected.
        $triggerb = new exam_generic($courseb->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            $this->assertTrue($triggerb->check());
        } else {
            $this->assertFalse($triggerb->check());
        }
    }

    /**
     * Test that exam settings in a different course do not affect the trigger.
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_not_affected_by_other_course_settings(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();
        $generator->enrol_user($user->id, $coursea->id, 'student');
        $generator->enrol_user($user->id, $courseb->id, 'student');

        // Exam settings only for course A.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $coursea->id,
            'exam_date' => time() + (14 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Trigger for course A should be false due to settings.
        $triggera = new exam_generic($coursea->id, $user->id);
        $this->assertFalse($triggera->check());

        // Trigger for course B should not be affected by course A's settings.
        $triggerb = new exam_generic($courseb->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            $this->assertTrue($triggerb->check());
        } else {
            $this->assertFalse($triggerb->check());
        }
    }
}
