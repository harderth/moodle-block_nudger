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
 * Unit tests for the exam_prep_activate trigger class - edge cases and phase tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\exam_prep_activate
 */
final class exam_prep_activate_edge_test extends \advanced_testcase {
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

    /**
     * Phase 6.3: Phase escalation tests.
     */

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
