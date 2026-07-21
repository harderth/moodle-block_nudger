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
use block_nudger\trigger\exam_personal;

/**
 * Unit tests for the exam_personal trigger class - dismiss, expiry, and milestone re-trigger tests.
 *
 * Tests dismissed nudge expiry logic, T-14/T-3 window transitions, and re-triggering behavior.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\exam_personal
 */
final class exam_personal_milestones_test extends \advanced_testcase {
    /**
     * Pin "now" to semester week 4 (phase 1) so phase-dependent
     * trigger logic behaves deterministically regardless of the real date.
     */
    protected function setUp(): void {
        parent::setUp();
        nudge::set_test_now(strtotime('2026-04-15 10:00:00'));
    }

    /**
     * Reset the pinned "now" timestamp.
     */
    protected function tearDown(): void {
        nudge::set_test_now(null);
        parent::tearDown();
    }

    /**
     * Test that inactive/dismissed nudge does not block new trigger.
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

        // Inactive nudge without unexpired dateexpires should not block a new trigger.
        $this->assertTrue(
            $trigger->check(),
            'Trigger should fire when the previous nudge is dismissed without pending expiry'
        );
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
        $this->assertFalse(
            $trigger->check(),
            'Trigger should return false when dismissed nudge has not expired yet'
        );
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
        $this->assertTrue(
            $trigger->check(),
            'Trigger should return true when dismissed nudge has expired'
        );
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
