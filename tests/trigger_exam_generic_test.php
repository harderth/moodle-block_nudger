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
 * Unit tests for the exam_generic trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\exam_generic
 */
final class trigger_exam_generic_test extends \advanced_testcase {

    /**
     * Test that check() returns false with invalid IDs (both course and user).
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_returns_false_with_invalid_ids(): void {
        $this->resetAfterTest(true);

        // Trigger mit beiden IDs ungueltig (0).
        $trigger = new exam_generic(0, 0);
        $this->assertFalse($trigger->check());

        // Trigger mit negativen IDs.
        $trigger = new exam_generic(-5, -10);
        $this->assertFalse($trigger->check());

        // Trigger mit nur ungueltigem courseid.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $trigger = new exam_generic(0, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger mit nur ungueltigem userid.
        $course = $generator->create_course();
        $trigger = new exam_generic($course->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger mit negativem courseid.
        $trigger = new exam_generic(-1, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger mit negativem userid.
        $trigger = new exam_generic($course->id, -1);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when not in Phase 0.
     *
     * Phase 0 means week 12+ (end of semester). In Phase 1, 2, or 3 the trigger
     * should return false because exam_generic is only for late-semester fallback.
     * This test validates phase-specific behavior for all phases.
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_returns_false_when_not_phase_0(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $trigger = new exam_generic($course->id, $user->id);

        // Check current phase and validate appropriate behavior.
        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        if ($phase !== 0) {
            // In Phases 1, 2, 3: Should return false (exam_generic only for Phase 0).
            $this->assertFalse(
                $trigger->check(),
                "Phase {$phase} (week {$week}) should return false (exam_generic only for Phase 0)"
            );
        } else {
            // In Phase 0 (week 12+): Should return true when no settings or active nudge exist.
            $this->assertTrue(
                $trigger->check(),
                "Phase 0 (week {$week}) should return true when all conditions met"
            );
        }
    }

    /**
     * Test that check() returns false when exam settings exist for user/course.
     *
     * When a user has already configured exam settings, they should see the
     * exam_prep_detail nudge instead of exam_generic.
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_returns_false_when_exam_settings_exist(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle Exam-Settings fuer diesen User/Kurs.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (14 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Trigger sollte false zurueckgeben, da Settings bereits existieren.
        $trigger = new exam_generic($course->id, $user->id);

        // Unabhaengig von der Phase sollte false zurueckgegeben werden,
        // da check() die Settings VOR der aktiven Nudge-Pruefung checkt.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when an active exam_generic nudge exists.
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle aktiven exam_generic Nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_generic',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_generic($course->id, $user->id);

        // Check sollte false sein, da bereits ein aktiver Nudge existiert.
        // Dies ist unabhaengig von der Phase - wenn ein aktiver Nudge existiert,
        // soll kein weiterer erstellt werden.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true when all conditions are met.
     *
     * Conditions for true:
     * - Valid course and user IDs
     * - Phase 0 (week 12+)
     * - No exam settings exist
     * - No active exam_generic nudge exists
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_returns_true_when_all_conditions_met(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Keine exam_settings, keine aktiven Nudges.
        $trigger = new exam_generic($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();

        if ($phase === 0) {
            // Nur in Phase 0 (week 12+) sollte true zurueckgegeben werden.
            $this->assertTrue($trigger->check());
        } else {
            // In anderen Phasen (1, 2, 3) sollte check() false sein.
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that get_userid() returns the correct user ID.
     *
     * @covers \block_nudger\trigger\exam_generic::get_userid
     */
    public function test_get_userid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new exam_generic($course->id, $user->id);

        $this->assertEquals($user->id, $trigger->get_userid());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\exam_generic::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new exam_generic($course->id, $user->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\exam_generic::get_triggertype
     */
    public function test_get_triggertype_returns_correct_name(): void {
        $this->assertEquals('exam_generic', exam_generic::get_triggertype());
    }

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

        // Stelle sicher, dass noch kein Nudge existiert.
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

        // Erstelle Nudge via trigger_nudge().
        $nudgeid = $trigger->trigger_nudge();

        // Pruefe, dass ein Nudge erstellt wurde.
        $this->assertNotFalse($nudgeid);
        $this->assertIsInt($nudgeid);

        // Pruefe, dass genau ein Nudge existiert.
        $countafter = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
        ]);
        $this->assertEquals(1, $countafter);

        // Pruefe Nudge-Daten.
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
        global $DB;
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

        // Suche nach nudge_triggered Event.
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

        // User A hat Exam-Settings.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $usera->id,
            'courseid' => $course->id,
            'exam_date' => time() + (14 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $usera->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // User A hat auch einen aktiven exam_generic Nudge (eigentlich unlogisch, aber zum Testen).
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

        // Trigger fuer User A sollte false sein wegen Settings/Nudge.
        $triggera = new exam_generic($course->id, $usera->id);
        $this->assertFalse($triggera->check());

        // Trigger fuer User B sollte nicht durch User A's Settings/Nudge beeinflusst werden.
        $triggerb = new exam_generic($course->id, $userb->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            $this->assertTrue($triggerb->check());
        } else {
            // In Phasen 1-3 ist exam_generic nicht aktiv.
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

        // Aktiver Nudge in Kurs A.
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

        // Trigger fuer Kurs A sollte false sein.
        $triggera = new exam_generic($coursea->id, $user->id);
        $this->assertFalse($triggera->check());

        // Trigger fuer Kurs B sollte nicht beeinflusst sein.
        $triggerb = new exam_generic($courseb->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            $this->assertTrue($triggerb->check());
        } else {
            $this->assertFalse($triggerb->check());
        }
    }

    /**
     * Test check() considers only exam_generic nudge type.
     *
     * Active nudges of other types should not affect this trigger.
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_not_affected_by_other_nudge_types(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Aktiver Nudge eines anderen Typs.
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

        // Aktiver exam_prep_activate Nudge (anderer Exam-Typ).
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

        $trigger = new exam_generic($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            // Andere Nudge-Typen sollten keinen Einfluss haben.
            $this->assertTrue($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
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

        // Exam-Settings nur fuer Kurs A.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $coursea->id,
            'exam_date' => time() + (14 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Trigger fuer Kurs A sollte false sein wegen Settings.
        $triggera = new exam_generic($coursea->id, $user->id);
        $this->assertFalse($triggera->check());

        // Trigger fuer Kurs B sollte nicht durch Kurs A's Settings beeinflusst werden.
        $triggerb = new exam_generic($courseb->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            $this->assertTrue($triggerb->check());
        } else {
            $this->assertFalse($triggerb->check());
        }
    }

    /**
     * Test that an inactive (dismissed) nudge does not block new triggers.
     *
     * Unlike exam_prep_activate, exam_generic does NOT check for dismissed nudges
     * or dateexpires. A dismissed nudge should not block a new trigger.
     *
     * @covers \block_nudger\trigger\exam_generic::check
     */
    public function test_check_not_blocked_by_inactive_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle inaktiven (dismissed) exam_generic Nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_generic',
            'dateexpires' => time() + (7 * DAYSECS), // Noch nicht abgelaufen.
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_generic($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            // Inaktiver Nudge sollte keinen neuen Trigger blockieren.
            // exam_generic prueft nur auf STATE_ACTIVE.
            $this->assertTrue($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test multiple nudge creation is prevented by check().
     *
     * After trigger_nudge() creates a nudge, check() should return false
     * preventing duplicate nudges. Adapts behavior based on current phase.
     *
     * @covers \block_nudger\trigger\exam_generic::check
     * @covers \block_nudger\trigger\exam_generic::trigger_nudge
     */
    public function test_multiple_nudge_creation_prevented(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new exam_generic($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        if ($phase !== 0) {
            // In Phases 1-3, exam_generic should always return false.
            $this->assertFalse(
                $trigger->check(),
                "Phase {$phase} (week {$week}) should return false (exam_generic only for Phase 0)"
            );
            // Cannot test nudge creation in non-Phase 0, so test ends here.
            return;
        }

        // In Phase 0: Test duplicate prevention.
        // First check should be true.
        $this->assertTrue(
            $trigger->check(),
            "Phase 0 (week {$week}) first check should be true"
        );

        // Create nudge.
        $nudgeid = $trigger->trigger_nudge();
        $this->assertNotFalse($nudgeid);

        // Second check should be false (nudge already exists).
        $this->assertFalse(
            $trigger->check(),
            "Phase 0 (week {$week}) second check should be false (nudge exists)"
        );

        // Verify only one nudge exists.
        $count = $DB->count_records('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
        ]);
        $this->assertEquals(1, $count);
    }
}
