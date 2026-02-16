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
 * Unit tests for the exam_personal trigger class - basic check() behavior.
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
final class exam_personal_check_test extends \advanced_testcase {
    /**
     * Helper to create exam settings and assert check() returns false.
     *
     * @param int $settingsid The exam settings record ID to update.
     * @param int $daysuntilexam Number of days until exam.
     * @param exam_personal $trigger The trigger instance (will be re-created).
     * @param int $courseid The course ID.
     * @param int $userid The user ID.
     * @param string $message Assertion message.
     */
    private function assert_check_false_at_days(
        int $settingsid,
        int $daysuntilexam,
        int $courseid,
        int $userid,
        string $message
    ): void {
        global $DB;
        $DB->update_record('block_nudger_exam_settings', [
            'id' => $settingsid,
            'exam_date' => time() + ($daysuntilexam * DAYSECS),
            'timemodified' => time(),
        ]);
        $trigger = new exam_personal($courseid, $userid);
        $this->assertFalse($trigger->check(), $message);
    }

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

        // Test various days outside milestone windows using helper.
        $this->assert_check_false_at_days(
            $settingsid,
            20,
            $course->id,
            $user->id,
            '20 days should be before T-14 window'
        );
        $this->assert_check_false_at_days(
            $settingsid,
            7,
            $course->id,
            $user->id,
            '7 days should be outside both windows'
        );
        $this->assert_check_false_at_days(
            $settingsid,
            12,
            $course->id,
            $user->id,
            '12 days should be just outside T-14 window'
        );
        $this->assert_check_false_at_days(
            $settingsid,
            16,
            $course->id,
            $user->id,
            '16 days should be just outside T-14 window'
        );
        $this->assert_check_false_at_days(
            $settingsid,
            5,
            $course->id,
            $user->id,
            '5 days should be just outside T-3 window'
        );
        $this->assert_check_false_at_days(
            $settingsid,
            1,
            $course->id,
            $user->id,
            '1 day should be below T-3 window'
        );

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
}
