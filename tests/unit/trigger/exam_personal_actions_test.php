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
use block_nudger\trigger\exam_personal;

/**
 * Unit tests for the exam_personal trigger class - getters, trigger_nudge, and isolation tests.
 *
 * Tests accessor methods, nudge creation, event firing, and cross-user/course isolation.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\exam_personal
 */
final class exam_personal_actions_test extends \advanced_testcase {
    /**
     * Test that check() returns false when an active exam_personal nudge exists.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Exam-Settings fuer T-14 Milestone.
        $examdate = time() + (14 * DAYSECS);
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Erstelle aktiven exam_personal Nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_personal',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            // Aktiver Nudge existiert -> kein neuer Nudge noetig.
            $this->assertFalse($trigger->check());
        } else {
            // In Phase 0 ist check() immer false.
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that get_userid() returns the correct user ID.
     *
     * @covers \block_nudger\trigger\exam_personal::get_userid
     */
    public function test_get_userid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new exam_personal($course->id, $user->id);

        $this->assertEquals($user->id, $trigger->get_userid());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\exam_personal::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new exam_personal($course->id, $user->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\exam_personal::get_triggertype
     */
    public function test_get_triggertype_returns_correct_name(): void {
        $this->assertEquals('exam_personal', exam_personal::get_triggertype());
    }

    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\exam_personal::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Exam-Settings erstellen (noetig fuer from_trigger).
        $examdate = time() + (14 * DAYSECS);
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        // Stelle sicher, dass noch kein Nudge existiert.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
        ]);
        $this->assertEquals(0, $countbefore);

        // Erstelle Nudge via trigger_nudge().
        $nudgeid = $trigger->trigger_nudge();

        // Pruefe, dass ein Nudge erstellt wurde.
        $this->assertNotFalse($nudgeid);
        $this->assertIsInt($nudgeid);

        // Pruefe, dass genau ein Nudge existiert.
        $countafter = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
        ]);
        $this->assertEquals(1, $countafter);

        // Pruefe Nudge-Daten.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals('exam_personal', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
        $this->assertEquals('exam_personal', $nudge->triggerinfo);

        // Pruefe dateexpires (sollte Ende des Pruefungstags sein).
        $expectedexpiry = $examdate + DAYSECS - 1;
        $this->assertEquals($expectedexpiry, $nudge->dateexpires);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\exam_personal::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Exam-Settings erstellen.
        $examdate = time() + (3 * DAYSECS);
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'portfolio',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        // Capture events.
        $sink = $this->redirectEvents();

        // Trigger nudge.
        $nudgeid = $trigger->trigger_nudge();

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Suche nach nudge_triggered Event.
        $triggeredevents = array_filter($events, function ($event) {
            return $event instanceof \block_nudger\event\nudge_triggered;
        });

        $this->assertNotEmpty($triggeredevents);
        $event = array_values($triggeredevents)[0];
        $this->assertEquals($nudgeid, $event->objectid);
    }

    /**
     * Test check() with different user having settings.
     *
     * User A has exam settings, User B without settings should return false.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_not_affected_by_other_users_settings(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $usera = $generator->create_user();
        $userb = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($usera->id, $course->id, 'student');
        $generator->enrol_user($userb->id, $course->id, 'student');

        // User A hat Exam-Settings mit T-14 Countdown.
        $examdate = time() + (14 * DAYSECS);
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $usera->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $usera->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Trigger fuer User B sollte false sein, da keine Settings existieren.
        $triggerb = new exam_personal($course->id, $userb->id);
        $this->assertFalse($triggerb->check());

        // Trigger fuer User A sollte funktionieren (wenn nicht in Phase 0).
        $triggera = new exam_personal($course->id, $usera->id);
        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            $this->assertTrue($triggera->check());
        } else {
            $this->assertFalse($triggera->check());
        }
    }

    /**
     * Test check() with nudge in different course.
     *
     * Active nudge in Course A should not affect trigger for Course B.
     * Adapts behavior based on current phase.
     *
     * @covers \block_nudger\trigger\exam_personal::check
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

        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        $examdate = time() + (14 * DAYSECS);

        // Exam-Settings for both courses.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $coursea->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $courseb->id,
            'exam_date' => $examdate,
            'exam_type' => 'portfolio',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Active nudge in Course A.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $coursea->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_personal',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Trigger for Course A should be false (active nudge exists).
        $triggera = new exam_personal($coursea->id, $user->id);
        $this->assertFalse($triggera->check());

        // Trigger for Course B should not be affected by Course A's nudge.
        $triggerb = new exam_personal($courseb->id, $user->id);

        if ($phase === 0) {
            // Phase 0: Always false.
            $this->assertFalse(
                $triggerb->check(),
                "Phase 0 (week {$week}) should return false even for course B"
            );
        } else {
            // Other phases: Should return true for course B (at T-14 milestone).
            $this->assertTrue(
                $triggerb->check(),
                "Phase {$phase} (week {$week}) should return true for course B at T-14 milestone"
            );
        }
    }

    /**
     * Test check() considers only exam_personal nudge type.
     *
     * Active nudges of other types should not affect this trigger.
     * Adapts behavior based on current phase.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_not_affected_by_other_nudge_types(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        $examdate = time() + (14 * DAYSECS);

        // Create exam settings.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Active nudge of a different type.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'welcome_back',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Active exam_prep_activate nudge (different type).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        // Other nudge types should not affect exam_personal trigger.
        if ($phase === 0) {
            // Phase 0: Always false.
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false"
            );
        } else {
            // Other phases: Should return true (at T-14 milestone, other nudge types don't block).
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}) should not be affected by other nudge types"
            );
        }
    }
}
