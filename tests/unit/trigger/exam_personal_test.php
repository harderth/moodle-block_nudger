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
 * Unit tests for the exam_personal trigger class.
 *
 * Tests the trigger logic for personalized exam preparation nudges (5.1).
 * The trigger fires at T-14 (13-15 days) and T-3 (2-4 days) before exam date.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\exam_personal
 */
final class exam_personal_test extends \advanced_testcase {
    /**
     * Test that check() returns false with invalid IDs (course or user).
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_returns_false_with_invalid_ids(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Trigger mit ungueltigem courseid (0).
        $trigger = new exam_personal(0, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger mit negativem courseid.
        $trigger = new exam_personal(-1, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger mit ungueltigem userid (0).
        $trigger = new exam_personal($course->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger mit negativem userid.
        $trigger = new exam_personal($course->id, -1);
        $this->assertFalse($trigger->check());

        // Trigger mit beiden IDs ungueltig.
        $trigger = new exam_personal(0, 0);
        $this->assertFalse($trigger->check());

        $trigger = new exam_personal(-5, -10);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when no exam settings exist.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_returns_false_without_exam_settings(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Keine Exam-Settings vorhanden.
        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when exam_date is not set.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_returns_false_when_exam_date_not_set(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Exam-Settings ohne exam_date erstellen.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => null, // Kein Datum gesetzt.
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false in Phase 0 (fallback mode, week 12+).
     *
     * This test validates phase-specific behavior. It adapts to current phase:
     * - Phase 0 (week 12+): Always returns false (fallback mode, uses exam_generic instead)
     * - Other phases: Should return true when at T-14 milestone
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_returns_false_in_phase_0(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Exam-Settings with T-14 milestone (14 days before exam).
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

        // Get current phase and test appropriate behavior.
        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        if ($phase === 0) {
            // In Phase 0 (Fallback), check() should return false.
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false (uses exam_generic instead)"
            );
        } else {
            // In other phases, with exam settings at T-14, should return true.
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}) should return true at T-14 milestone"
            );
        }
    }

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
     * Test that check() returns true at T-14 milestone (13-15 days before exam).
     *
     * This test validates T-14 milestone detection. Adapts to current phase:
     * - Phase 0 (week 12+): Always returns false
     * - Other phases: Returns true when exam is 13-15 days away
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_returns_true_at_t14_milestone(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        // Test 14 days (in T-14 window: 13-15 days).
        $examdate14 = time() + (14 * DAYSECS);
        $settingsid = $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate14,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        if ($phase === 0) {
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false even at T-14"
            );
        } else {
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}): 14 days should be in T-14 window (13-15 days)"
            );
        }

        // Update to 13 days (lower boundary).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (13 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        if ($phase === 0) {
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false even at T-14"
            );
        } else {
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}): 13 days should be in T-14 window (13-15 days)"
            );
        }

        // Update to 15 days (upper boundary).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (15 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        if ($phase === 0) {
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false even at T-14"
            );
        } else {
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}): 15 days should be in T-14 window (13-15 days)"
            );
        }
    }

    /**
     * Test that check() returns true at T-3 milestone (2-4 days before exam).
     *
     * This test validates T-3 milestone detection. Adapts to current phase:
     * - Phase 0 (week 12+): Always returns false
     * - Other phases: Returns true when exam is 2-4 days away
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_returns_true_at_t3_milestone(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        // Test 3 days (in T-3 window: 2-4 days).
        $examdate3 = time() + (3 * DAYSECS);
        $settingsid = $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate3,
            'exam_type' => 'portfolio',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        if ($phase === 0) {
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false even at T-3"
            );
        } else {
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}): 3 days should be in T-3 window (2-4 days)"
            );
        }

        // Update to 2 days (lower boundary).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (2 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        if ($phase === 0) {
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false even at T-3"
            );
        } else {
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}): 2 days should be in T-3 window (2-4 days)"
            );
        }

        // Update to 4 days (upper boundary).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (4 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        if ($phase === 0) {
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false even at T-3"
            );
        } else {
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}): 4 days should be in T-3 window (2-4 days)"
            );
        }
    }

    /**
     * Test that check() returns false outside milestones (e.g. 10 days, 20 days).
     *
     * This test validates that triggers only fire at milestone windows.
     * Works in all phases - Phase 0 returns false always, other phases return false outside milestones.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_returns_false_outside_milestones(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        // Test 10 days (between T-14 and T-3 windows).
        $examdate10 = time() + (10 * DAYSECS);
        $settingsid = $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate10,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        // All phases should return false when outside milestone windows.
        $this->assertFalse(
            $trigger->check(),
            "Phase {$phase} (week {$week}): 10 days should be outside both T-14 and T-3 windows"
        );

        // Test 20 Tage (vor T-14 Fenster).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (20 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), '20 days should be before T-14 window');

        // Test 7 Tage (zwischen T-14 und T-3).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (7 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), '7 days should be outside both windows');

        // Test 12 Tage (knapp unter T-14 Fenster).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (12 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), '12 days should be just outside T-14 window');

        // Test 16 Tage (knapp ueber T-14 Fenster).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (16 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), '16 days should be just outside T-14 window');

        // Test 5 Tage (knapp ueber T-3 Fenster).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (5 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), '5 days should be just outside T-3 window');

        // Test 1 Tag (unter T-3 Fenster).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (1 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), '1 day should be below T-3 window');

        // Test 0 Tage (Pruefungstag).
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time(),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), '0 days (exam day) should be below T-3 window');
    }

    /**
     * Test that check() returns false when exam has already passed.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_returns_false_when_exam_passed(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Exam-Datum in der Vergangenheit.
        $examdatepast = time() - (5 * DAYSECS);
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdatepast,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time() - (20 * DAYSECS),
            'timemodified' => time(),
        ]);

        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), 'Exam date in past should return false');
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

    /**
     * Test that inactive/dismissed nudge does not block new trigger.
     *
     * Adapts behavior based on current phase.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_allows_new_nudge_when_previous_dismissed(): void {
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

        // Inactive (dismissed) exam_personal nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_personal',
            'timecreated' => time() - (7 * DAYSECS),
            'timemodified' => time() - (7 * DAYSECS),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_personal($course->id, $user->id);

        // Inactive nudge should not block new trigger (except in Phase 0).
        if ($phase === 0) {
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false"
            );
        } else {
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}) should allow new trigger when previous nudge is dismissed"
            );
        }
    }

    /**
     * Test check() returns false when dismissed nudge hasn't expired yet.
     *
     * Verifies that exam_personal doesn't re-trigger immediately after dismiss
     * if the nudge's dateexpires (set to end of milestone window) hasn't been reached yet.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_respects_dismissed_nudge_expiry(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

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

        // Create a dismissed nudge with dateexpires at end of T-14 window
        // (12 days before exam). This is what dismiss_nudge sets for T-14 dismissals.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_personal',
            'dateexpires' => $examdate - (12 * DAYSECS), // End of T-14 window.
            'timecreated' => time() - 3600, // Created 1 hour ago.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Trigger should not fire because dismissed nudge hasn't expired
        // (we're still at T-14, dateexpires is ~2 days in the future).
        $trigger = new exam_personal($course->id, $user->id);
        $phase = exam_prep_activate_nudge::get_current_phase();

        if ($phase === 0) {
            // Phase 0: Always false anyway.
            $this->assertFalse($trigger->check());
        } else {
            // In active phases: should respect dismissed nudge expiry.
            $this->assertFalse(
                $trigger->check(),
                'Trigger should return false when dismissed nudge has not expired yet'
            );
        }
    }

    /**
     * Test check() returns true when dismissed nudge has expired.
     *
     * Verifies that exam_personal can re-trigger after the dismissed nudge expires.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_check_allows_trigger_after_dismissed_nudge_expires(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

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

        // Create a dismissed nudge that has already expired.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_personal',
            'dateexpires' => time() - 3600, // Expired 1 hour ago.
            'timecreated' => time() - 7200, // Created 2 hours ago.
            'timemodified' => time() - 3600, // Modified (dismissed) 1 hour ago.
            'usermodified' => $user->id,
        ]);

        // Trigger should fire because dismissed nudge has expired.
        $trigger = new exam_personal($course->id, $user->id);
        $phase = exam_prep_activate_nudge::get_current_phase();

        if ($phase === 0) {
            // Phase 0: Always false.
            $this->assertFalse($trigger->check());
        } else {
            // In active phases: should allow re-trigger after expiry.
            $this->assertTrue(
                $trigger->check(),
                'Trigger should return true when dismissed nudge has expired'
            );
        }
    }

    /**
     * Test that T-14 dismiss does NOT block T-3 trigger (milestone window expiry).
     *
     * This is the key end-to-end test: a user dismisses at T-14, the dateexpires
     * is set to end of T-14 window (12 days before exam), and when T-3 comes
     * the trigger fires again because the old dismiss has expired.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_t14_dismiss_does_not_block_t3_trigger(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            $this->markTestSkipped('Test requires non-zero phase (semester not in week 12+)');
        }

        // Exam is 14 days away (T-14 window).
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

        // Step 1: T-14 triggers successfully.
        $trigger = new exam_personal($course->id, $user->id);
        $this->assertTrue($trigger->check(), 'T-14 should trigger');

        // Step 2: Simulate dismiss — dateexpires set to end of T-14 window (12 days before exam).
        // This is what dismiss_nudge::calculate_exam_personal_expiry() does.
        $t14windowend = $examdate - (12 * DAYSECS);
        $dismissedid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_personal',
            'dateexpires' => $t14windowend,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Step 3: Still at T-14, trigger should be blocked by the dismissed nudge.
        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), 'T-14 re-trigger should be blocked by dismiss');

        // Step 4: Simulate time passing — now at T-3 (3 days before exam).
        $settingsid = $DB->get_field('block_nudger_exam_settings', 'id', [
            'userid' => $user->id,
            'courseid' => $course->id,
        ]);
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + (3 * DAYSECS),
            'timemodified' => time(),
        ]);

        // The dismissed nudge's dateexpires (T-14 window end) is now in the past.
        $DB->update_record('block_nudger_nudges', [
            'id' => $dismissedid,
            'dateexpires' => time() - DAYSECS,
        ]);

        // Step 5: T-3 should trigger — the T-14 dismiss has expired.
        $trigger = new exam_personal($course->id, $user->id);
        $this->assertTrue($trigger->check(), 'T-3 should trigger after T-14 dismiss has expired');
    }

    /**
     * Test that T-3 dismiss blocks re-triggering within T-3 window.
     *
     * @covers \block_nudger\trigger\exam_personal::check
     */
    public function test_t3_dismiss_blocks_retrigger_within_window(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            $this->markTestSkipped('Test requires non-zero phase (semester not in week 12+)');
        }

        // Exam is 3 days away (T-3 window).
        $examdate = time() + (3 * DAYSECS);

        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Dismissed nudge with dateexpires at 1 day before exam (end of T-3 window).
        // This is what dismiss_nudge::calculate_exam_personal_expiry() sets for T-3.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_personal',
            'dateexpires' => $examdate - DAYSECS, // 1 day before exam.
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Should be blocked — still within T-3 window and dismiss hasn't expired.
        $trigger = new exam_personal($course->id, $user->id);
        $this->assertFalse($trigger->check(), 'T-3 re-trigger should be blocked after dismiss');
    }

    /**
     * Test that trigger creates nudge with correct expiry based on exam date.
     *
     * @covers \block_nudger\trigger\exam_personal::trigger_nudge
     */
    public function test_trigger_nudge_sets_correct_expiry(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Specifisches Exam-Datum.
        $examdate = strtotime('+14 days 10:00:00');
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
        $nudgeid = $trigger->trigger_nudge();

        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        // Expiry sollte am Ende des Pruefungstags sein (exam_date + 1 day - 1 second).
        $expectedexpiry = $examdate + DAYSECS - 1;
        $this->assertEquals($expectedexpiry, $nudge->dateexpires);
    }
}
