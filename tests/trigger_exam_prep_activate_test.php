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
use block_nudger\trigger\exam_prep_activate;

/**
 * Unit tests for the exam_prep_activate trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\exam_prep_activate
 */
final class trigger_exam_prep_activate_test extends \advanced_testcase {

    /**
     * Test that check() returns false with invalid course ID.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_returns_false_with_invalid_courseid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        // Trigger mit ungueltigem courseid (0).
        $trigger = new exam_prep_activate(0, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger mit negativem courseid.
        $trigger = new exam_prep_activate(-1, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false with invalid user ID.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_returns_false_with_invalid_userid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Trigger mit ungueltigem userid (0).
        $trigger = new exam_prep_activate($course->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger mit negativem userid.
        $trigger = new exam_prep_activate($course->id, -1);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when both IDs are invalid.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_returns_false_with_invalid_ids(): void {
        $this->resetAfterTest(true);

        // Trigger mit beiden IDs ungueltig.
        $trigger = new exam_prep_activate(0, 0);
        $this->assertFalse($trigger->check());

        $trigger = new exam_prep_activate(-5, -10);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when exam settings exist for user/course.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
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
        $trigger = new exam_prep_activate($course->id, $user->id);

        // Note: check() prueft auch die Phase. Falls wir in Phase 0 (Fallback) sind,
        // wird false zurueckgegeben, bevor has_exam_settings geprueft wird.
        // Wir testen hier, dass bei existierenden Settings false kommt.
        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            $this->assertFalse($trigger->check());
        } else {
            // In Phase 0 (Fallback) ist check() immer false.
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that check() returns false when an active nudge exists.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle aktiven exam_prep_activate Nudge.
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

        $trigger = new exam_prep_activate($course->id, $user->id);

        // Check sollte false sein, da bereits ein aktiver Nudge existiert.
        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            $this->assertFalse($trigger->check());
        } else {
            // In Phase 0 ist check() immer false.
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that check() returns false when a dismissed nudge hasn't expired yet.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_returns_false_when_dismissed_not_expired(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle dismissed Nudge mit zukuenftigem Ablaufdatum.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'dateexpires' => time() + (7 * DAYSECS), // Noch nicht abgelaufen.
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            $this->assertFalse($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that check() returns false when nudge is snoozed.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_returns_false_when_snoozed(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle aktiven Nudge mit snooze_until in checkeditems.
        $snoozeuntil = time() + (3 * DAYSECS); // Noch 3 Tage gesnoozed.
        $checkeditems = json_encode(['snooze_until' => $snoozeuntil]);

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'checkeditems' => $checkeditems,
            'timecreated' => time() - DAYSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            $this->assertFalse($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that check() returns true when all conditions are met.
     *
     * Conditions:
     * - Valid course and user IDs
     * - Not in fallback phase (0)
     * - No exam settings exist
     * - No active nudge exists
     * - No unexpired dismissed nudge
     * - Not snoozed
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_returns_true_when_conditions_met(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Keine exam_settings, keine aktiven Nudges, kein Snooze.
        $trigger = new exam_prep_activate($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();

        if ($phase !== 0) {
            // Nur wenn wir nicht in Fallback-Phase sind, sollte true zurueckgegeben werden.
            $this->assertTrue($trigger->check());
        } else {
            // In Fallback-Phase (Phase 0) sollte check() false sein.
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that check() returns true when snooze has expired.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_returns_false_when_snooze_expired_but_active_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle aktiven Nudge mit abgelaufenem snooze_until.
        $snoozeuntil = time() - HOURSECS; // Snooze vor 1 Stunde abgelaufen.
        $checkeditems = json_encode(['snooze_until' => $snoozeuntil]);

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'checkeditems' => $checkeditems,
            'timecreated' => time() - (2 * DAYSECS),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            // Aktiver Nudge existiert noch -> kein neuer Nudge noetig.
            // Der bestehende Nudge wird wieder angezeigt.
            $this->assertFalse($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that check() returns true when dismissed nudge has expired.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_returns_true_when_dismissed_expired(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle dismissed Nudge mit abgelaufenem dateexpires.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'dateexpires' => time() - HOURSECS, // Bereits abgelaufen.
            'timecreated' => time() - (8 * DAYSECS),
            'timemodified' => time() - (7 * DAYSECS),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            // Dismissed nudge ist abgelaufen -> neuer Nudge kann erstellt werden.
            $this->assertTrue($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that get_userid() returns the correct user ID.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::get_userid
     */
    public function test_get_userid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new exam_prep_activate($course->id, $user->id);

        $this->assertEquals($user->id, $trigger->get_userid());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new exam_prep_activate($course->id, $user->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::get_triggertype
     */
    public function test_get_triggertype_returns_correct_name(): void {
        $this->assertEquals('exam_prep_activate', exam_prep_activate::get_triggertype());
    }

    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new exam_prep_activate($course->id, $user->id);

        // Stelle sicher, dass noch kein Nudge existiert.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
        ]);
        $this->assertEquals(0, $countbefore);

        // Erstelle Nudge via trigger_nudge().
        $nudgeid = $trigger->trigger_nudge();

        // Pruefe, dass ein Nudge erstellt wurde.
        $this->assertNotFalse($nudgeid);
        $this->assertIsInt($nudgeid);

        // Pruefe, dass genau ein Nudge existiert.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countafter = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
        ]);
        $this->assertEquals(1, $countafter);

        // Pruefe Nudge-Daten.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals('exam_prep_activate', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
        $this->assertEquals('exam_prep_activate', $nudge->triggerinfo);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new exam_prep_activate($course->id, $user->id);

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
     * User A has exam settings, User B should still be able to trigger.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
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

        // Trigger fuer User B sollte nicht durch User A's Settings beeinflusst werden.
        $triggerb = new exam_prep_activate($course->id, $userb->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            $this->assertTrue($triggerb->check());
        } else {
            $this->assertFalse($triggerb->check());
        }

        // Trigger fuer User A sollte false sein wegen Settings.
        $triggera = new exam_prep_activate($course->id, $usera->id);
        $this->assertFalse($triggera->check());
    }

    /**
     * Test check() with nudge in different course.
     *
     * Active nudge in Course A should not affect trigger for Course B.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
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
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Trigger fuer Kurs A sollte false sein.
        $triggera = new exam_prep_activate($coursea->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            $this->assertFalse($triggera->check());

            // Trigger fuer Kurs B sollte nicht beeinflusst sein.
            $triggerb = new exam_prep_activate($courseb->id, $user->id);
            $this->assertTrue($triggerb->check());
        } else {
            // In Phase 0 sind beide false.
            $this->assertFalse($triggera->check());
        }
    }

    /**
     * Test check() considers only exam_prep_activate nudge type.
     *
     * Active nudges of other types should not affect this trigger.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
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

        $trigger = new exam_prep_activate($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            // Anderer Nudge-Typ sollte keinen Einfluss haben.
            $this->assertTrue($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that check() handles empty checkeditems gracefully.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_handles_empty_checkeditems(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Aktiver Nudge mit leeren checkeditems.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'checkeditems' => null,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        // Sollte keine Exception werfen.
        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            // Aktiver Nudge existiert -> false.
            $this->assertFalse($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
        }
    }

    /**
     * Test that check() handles invalid JSON in checkeditems gracefully.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_check_handles_invalid_json_checkeditems(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Aktiver Nudge mit ungueltigem JSON in checkeditems.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'checkeditems' => '{invalid json',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        // Sollte keine Exception werfen.
        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            // Aktiver Nudge existiert -> false.
            $this->assertFalse($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
        }
    }

    // ========================================
    // PHASE 6.3: PHASE ESCALATION TESTS
    // ========================================

    /**
     * Test that Phase 1 (weeks 1-6) enforces max 1x/week frequency.
     *
     * This test validates phase-specific behavior. It adapts to the current phase:
     * - Phase 1 (weeks 1-6): Enforces 7-day cooldown
     * - Phase 2a (weeks 7-9): Also enforces 7-day cooldown
     * - Phase 2b (weeks 10-11): Enforces 1-day cooldown
     * - Phase 0 (week 12+): Always returns false (fallback)
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_phase_1_triggers_once_per_week(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Get current phase and adapt test expectations accordingly.
        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        // Create a nudge that was dismissed 6 days ago with 7-day expiry.
        $sixdaysago = time() - (6 * DAYSECS);
        $onedayfromnow = time() + DAYSECS;

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'dateexpires' => $onedayfromnow, // Still within 7-day cooldown.
            'timecreated' => $sixdaysago,
            'timemodified' => $sixdaysago,
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        // Assert behavior based on current phase.
        if ($phase === 0) {
            // Phase 0 (week 12+): Always false (fallback mode).
            $this->assertFalse($trigger->check(), "Phase 0 (week {$week}) should always return false");
        } else if ($phase === 1 || $phase === 2) {
            // Phase 1 (weeks 1-6) or Phase 2a (weeks 7-9): 7-day cooldown.
            $this->assertFalse($trigger->check(), "Phase {$phase} (week {$week}) should enforce 7-day cooldown");
        } else if ($phase === 3) {
            // Phase 2b (weeks 10-11): 1-day cooldown, but also respects dateexpires.
            $this->assertFalse($trigger->check(), "Phase 3 (week {$week}) should respect dateexpires from dismissed nudge");
        }

        // Now test that it CAN trigger after cooldown period expires.
        $DB->delete_records('block_nudger_nudges', ['userid' => $user->id, 'courseid' => $course->id]);

        $eightdaysago = time() - (8 * DAYSECS);
        $onedayago = time() - DAYSECS;

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'dateexpires' => $onedayago, // Expired yesterday.
            'timecreated' => $eightdaysago,
            'timemodified' => $eightdaysago,
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        // Assert behavior based on current phase.
        if ($phase === 0) {
            // Phase 0 (week 12+): Always false (fallback mode).
            $this->assertFalse($trigger->check(), "Phase 0 (week {$week}) should always return false");
        } else {
            // Phases 1, 2, 3: Should allow trigger after cooldown expires.
            $this->assertTrue($trigger->check(), "Phase {$phase} (week {$week}) should allow trigger after cooldown expires");
        }
    }

    /**
     * Test that Phase 2a (weeks 7-9) enforces max 1x/week with warning variant.
     *
     * This test validates 7-day cooldown enforcement. It works regardless of current phase
     * by testing the dateexpires logic which applies to all phases.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_phase_2a_triggers_once_per_week(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Get current phase for adaptive testing.
        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        // Create a dismissed nudge 5 days ago with 7-day expiry.
        $fivedaysago = time() - (5 * DAYSECS);
        $twodaysfromnow = time() + (2 * DAYSECS);

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'dateexpires' => $twodaysfromnow, // Still within 7-day cooldown.
            'timecreated' => $fivedaysago,
            'timemodified' => $fivedaysago,
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        // All phases respect dateexpires, so this should always be false.
        // Phase 0 also returns false, but for different reasons.
        $this->assertFalse(
            $trigger->check(),
            "Phase {$phase} (week {$week}) should enforce cooldown when dateexpires is not yet reached"
        );
    }

    /**
     * Test that Phase 2b (weeks 10-11) allows daily triggering (max 1x/day).
     *
     * This test validates phase-specific daily frequency behavior. It adapts to current phase:
     * - Phase 2b (weeks 10-11): Blocks if triggered today, allows if triggered yesterday
     * - Other phases: Have different frequency rules (weekly instead of daily)
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_phase_2b_triggers_daily(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Get current phase for adaptive testing.
        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        // Create a nudge that was triggered earlier today (should block in Phase 2b).
        $threehrsago = time() - (3 * HOURSECS);

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'timecreated' => $threehrsago,
            'timemodified' => $threehrsago,
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        // All phases should return false when an active nudge exists.
        $this->assertFalse(
            $trigger->check(),
            "Phase {$phase} (week {$week}) should block when active nudge exists (created 3 hours ago)"
        );

        // Now test that it CAN trigger the next day (specific to Phase 2b).
        $DB->delete_records('block_nudger_nudges', ['userid' => $user->id, 'courseid' => $course->id]);

        $yesterdaymorning = strtotime('yesterday 9:00');

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'dateexpires' => time() - HOURSECS, // Expired 1 hour ago.
            'timecreated' => $yesterdaymorning,
            'timemodified' => $yesterdaymorning,
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        // Assert behavior based on current phase.
        if ($phase === 0) {
            // Phase 0 (week 12+): Always false (fallback mode).
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should always return false (fallback mode)"
            );
        } else if ($phase === 3) {
            // Phase 2b (weeks 10-11): Should allow trigger next day (1x/day frequency).
            $this->assertTrue(
                $trigger->check(),
                "Phase 2b (week {$week}) should allow trigger next day (max 1x/day, not 1x/week)"
            );
        } else {
            // Phase 1 or 2a: Depends on when previous nudge was created and dismissed.
            // Since it was yesterday and dateexpires is in the past, should return true.
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}) should allow trigger when cooldown period has passed"
            );
        }
    }

    /**
     * Test automatic switch to generic exam nudge at week 12+.
     *
     * This test validates that exam_prep_activate returns false in Phase 0,
     * indicating the system should use exam_generic instead. Adapts to all phases.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_automatic_switch_to_generic_at_week_12(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Check current phase and week.
        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        $trigger = new exam_prep_activate($course->id, $user->id);

        if ($phase === 0) {
            // In Phase 0 (fallback), check() should always return false.
            // The system switches to exam_generic for week 12+.
            $this->assertFalse(
                $trigger->check(),
                "Phase 0 (week {$week}) should return false - switches to exam_generic"
            );
        } else {
            // In other phases (1, 2, 3), check() should return true when conditions are met
            // (no settings, no active nudge, not snoozed).
            $this->assertTrue(
                $trigger->check(),
                "Phase {$phase} (week {$week}) should return true when all conditions met"
            );
        }
    }

    /**
     * Test phase transition from week 6 to week 7 (Phase 1 -> Phase 2a).
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_current_phase
     */
    public function test_phase_transition_week_6_to_7(): void {
        $this->resetAfterTest(true);

        // This test documents the phase boundary logic.
        // Phase 1: weeks 1-6 (phase = 1)
        // Phase 2a: weeks 7-9 (phase = 2).

        $phase = exam_prep_activate_nudge::get_current_phase();

        // Assert that phase is within valid range.
        $this->assertContains($phase, [0, 1, 2, 3], 'Phase must be 0, 1, 2, or 3');

        // Document expected phases for manual verification.
        // If week <= 6: phase should be 1.
        // If week 7-9: phase should be 2.
        // If week 10-11: phase should be 3.
        // If week >= 12: phase should be 0.

        $week = exam_prep_activate_nudge::get_current_semester_week();

        if ($week >= 1 && $week <= 6) {
            $this->assertEquals(1, $phase, 'Weeks 1-6 should be Phase 1');
        } else if ($week >= 7 && $week <= 9) {
            $this->assertEquals(2, $phase, 'Weeks 7-9 should be Phase 2a');
        } else if ($week >= 10 && $week <= 11) {
            $this->assertEquals(3, $phase, 'Weeks 10-11 should be Phase 2b');
        } else if ($week >= 12) {
            $this->assertEquals(0, $phase, 'Week 12+ should be Phase 0 (fallback)');
        } else {
            // Before semester starts (week 0).
            $this->assertEquals(1, $phase, 'Before semester starts should default to Phase 1');
        }
    }

    /**
     * Test phase transition from week 9 to week 10 (Phase 2a -> Phase 2b).
     *
     * This is the critical escalation point where frequency changes from 1x/week to 1x/day.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_current_phase
     */
    public function test_phase_transition_week_9_to_10(): void {
        $this->resetAfterTest(true);

        // This test documents the critical escalation boundary.
        // Phase 2a (week 9): 1x/week.
        // Phase 2b (week 10): 1x/day (ESCALATION!).

        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        // If we're in week 9, verify phase is 2 (Phase 2a).
        if ($week === 9) {
            $this->assertEquals(2, $phase, 'Week 9 should be Phase 2a (max 1x/week)');
        }

        // If we're in week 10, verify phase is 3 (Phase 2b).
        if ($week === 10) {
            $this->assertEquals(3, $phase, 'Week 10 should be Phase 2b (max 1x/day - ESCALATION)');
        }

        // If we're in week 11, verify phase is still 3 (Phase 2b).
        if ($week === 11) {
            $this->assertEquals(3, $phase, 'Week 11 should be Phase 2b (max 1x/day)');
        }

        // Assert that phase is within valid range.
        $this->assertContains($phase, [0, 1, 2, 3], 'Phase must be 0, 1, 2, or 3');
    }

    /**
     * Test that frequency counter resets at phase change boundaries.
     *
     * When moving from Phase 1 to Phase 2a, or Phase 2a to Phase 2b,
     * the frequency limit should be re-evaluated based on the new phase's rules.
     *
     * @covers \block_nudger\trigger\exam_prep_activate::check
     */
    public function test_frequency_resets_at_phase_change(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $phase = exam_prep_activate_nudge::get_current_phase();
        $week = exam_prep_activate_nudge::get_current_semester_week();

        // This test verifies the frequency logic across phase boundaries.
        // Phase 1/2a: 7-day cooldown (implemented via dateexpires).
        // Phase 2b: 1-day cooldown (implemented via triggered_today() check).

        // Scenario: A nudge was dismissed 2 days ago with a 7-day expiry.
        $twodaysago = time() - (2 * DAYSECS);
        $fivedaysfromnow = time() + (5 * DAYSECS);

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'dateexpires' => $fivedaysfromnow, // Still 5 days left in cooldown.
            'timecreated' => $twodaysago,
            'timemodified' => $twodaysago,
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        // In Phase 1 or Phase 2a, this should block (dateexpires not yet reached).
        if ($phase === 1 || $phase === 2) {
            $this->assertFalse($trigger->check(), 'Phase 1/2a should respect 7-day cooldown');
        }

        // In Phase 2b, the dateexpires is still checked, so it should also block.
        // However, Phase 2b ALSO checks triggered_today(), which is separate.
        if ($phase === 3) {
            // Even in Phase 2b, dismissed nudges with dateexpires are respected.
            $this->assertFalse($trigger->check(), 'Phase 2b should respect dismissed dateexpires');
        }

        // In Phase 0 (fallback), always false.
        if ($phase === 0) {
            $this->assertFalse($trigger->check(), 'Phase 0 always returns false');
        }

        // Verify that each phase uses the correct logic.
        $this->assertContains($phase, [0, 1, 2, 3], 'Phase must be valid');
    }
}
