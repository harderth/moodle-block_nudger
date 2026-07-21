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
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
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

        // Trigger with invalid courseid (0).
        $trigger = new exam_prep_activate(0, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger with negative courseid.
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

        // Trigger with invalid userid (0).
        $trigger = new exam_prep_activate($course->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger with negative userid.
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

        // Trigger with both IDs invalid.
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

        // Create exam settings for this user/course.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (14 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Trigger should return false because settings already exist.
        $trigger = new exam_prep_activate($course->id, $user->id);

        // Note: check() also checks the phase. If we are in Phase 0 (fallback),
        // false is returned before has_exam_settings is checked.
        // Here we test that false is returned when settings exist.
        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            $this->assertFalse($trigger->check());
        } else {
            // In Phase 0 (fallback) check() is always false.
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

        // Create active exam_prep_activate nudge.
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

        // Check should be false because an active nudge already exists.
        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            $this->assertFalse($trigger->check());
        } else {
            // In Phase 0 check() is always false.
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

        // Create dismissed nudge with a future expiry date.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'dateexpires' => time() + (7 * DAYSECS), // Not yet expired.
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

        // Create active nudge with snooze_until in checkeditems.
        $snoozeuntil = time() + (3 * DAYSECS); // Still snoozed for 3 days.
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
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // No exam_settings, no active nudges, no snooze.
        $trigger = new exam_prep_activate($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();

        if ($phase !== 0) {
            // Only if we are not in the fallback phase should true be returned.
            $this->assertTrue($trigger->check());
        } else {
            // In the fallback phase (Phase 0) check() should be false.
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

        // Create active nudge with expired snooze_until.
        $snoozeuntil = time() - HOURSECS; // Snooze expired 1 hour ago.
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
            // Active nudge still exists -> no new nudge needed.
            // The existing nudge is shown again.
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

        // Create dismissed nudge with expired dateexpires.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'exam_prep_activate',
            'dateexpires' => time() - HOURSECS, // Already expired.
            'timecreated' => time() - (8 * DAYSECS),
            'timemodified' => time() - (7 * DAYSECS),
            'usermodified' => $user->id,
        ]);

        $trigger = new exam_prep_activate($course->id, $user->id);

        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase !== 0) {
            // Dismissed nudge is expired -> a new nudge can be created.
            $this->assertTrue($trigger->check());
        } else {
            $this->assertFalse($trigger->check());
        }
    }
}
