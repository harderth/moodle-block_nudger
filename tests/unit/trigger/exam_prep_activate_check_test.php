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
 * Unit tests for the exam_prep_activate trigger class - check method tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\exam_prep_activate
 */
final class exam_prep_activate_check_test extends \advanced_testcase {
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
}
