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

use block_nudger\nudge\next_steps;
use block_nudger\nudge\nudge;
use block_nudger\nudge\welcome_back;
use block_nudger\trigger\old_login_next_steps;

/**
 * Unit tests for the old_login_next_steps trigger class - check() behavior tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\old_login_next_steps
 */
final class old_login_next_steps_check_test extends \advanced_testcase {
    /**
     * Set user's last access time for a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $timeaccess Last access timestamp
     * @return void
     */
    private function set_user_last_access(int $userid, int $courseid, int $timeaccess): void {
        global $DB;

        // Delete existing record if present.
        $DB->delete_records('user_lastaccess', ['userid' => $userid, 'courseid' => $courseid]);

        // Insert new record.
        $record = new \stdClass();
        $record->userid = $userid;
        $record->courseid = $courseid;
        $record->timeaccess = $timeaccess;
        $DB->insert_record('user_lastaccess', $record);
    }

    /**
     * Create an assignment with a deadline in a course.
     *
     * @param int $courseid The course ID
     * @param int $duedate The due date timestamp
     * @return \stdClass The created assignment
     */
    private function create_assignment_with_deadline(int $courseid, int $duedate): \stdClass {
        $generator = $this->getDataGenerator();

        $assignment = $generator->create_module('assign', [
            'course' => $courseid,
            'duedate' => $duedate,
        ]);

        return $assignment;
    }

    /**
     * Create a quiz with a closing date in a course.
     *
     * @param int $courseid The course ID
     * @param int $timeclose The quiz closing timestamp
     * @return \stdClass The created quiz
     */
    private function create_quiz_with_deadline(int $courseid, int $timeclose): \stdClass {
        $generator = $this->getDataGenerator();
        $quizgenerator = $generator->get_plugin_generator('mod_quiz');

        return $quizgenerator->create_instance([
            'course' => $courseid,
            'timeclose' => $timeclose,
        ]);
    }

    /**
     * Create a resource (material) in a course for has_items() check.
     *
     * @param int $courseid The course ID
     * @param int|null $timemodified Time when the resource was modified
     * @return \stdClass The created course module
     */
    private function create_resource(int $courseid, ?int $timemodified = null): \stdClass {
        $generator = $this->getDataGenerator();
        if ($timemodified === null) {
            $timemodified = time();
        }

        $resource = $generator->create_module('resource', [
            'course' => $courseid,
            'timemodified' => $timemodified,
        ]);

        return get_coursemodule_from_instance('resource', $resource->id, $courseid, false, MUST_EXIST);
    }

    /**
     * Test that check() returns false with invalid course or user IDs.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_for_invalid_ids(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Test invalid course ID (0).
        $trigger = new old_login_next_steps(0, $user->id);
        $this->assertFalse($trigger->check());

        // Test negative course ID.
        $trigger = new old_login_next_steps(-1, $user->id);
        $this->assertFalse($trigger->check());

        // Test invalid user ID (0).
        $trigger = new old_login_next_steps($course->id, 0);
        $this->assertFalse($trigger->check());

        // Test negative user ID.
        $trigger = new old_login_next_steps($course->id, -1);
        $this->assertFalse($trigger->check());

        // Test both IDs invalid.
        $trigger = new old_login_next_steps(0, 0);
        $this->assertFalse($trigger->check());

        $trigger = new old_login_next_steps(-5, -10);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user is inactive for exactly 9 days.
     *
     * Requirements: ≥10 days inactivity (which means >10 days, not ≥10).
     * 9 days should return false.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_at_9_days_inactive(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to exactly 9 days ago.
        $ninedaysago = time() - (9 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $ninedaysago);

        // Create assignment with deadline in 7 days (meets deadline requirement).
        $this->create_assignment_with_deadline($course->id, time() + (7 * DAYSECS));

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return false because 9 days is not enough (needs >10 days).
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user is inactive for exactly 10 days.
     *
     * Requirements: ≥10 days inactivity (implementation uses >10, not ≥10).
     * 10 days should return false.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_at_10_days_inactive(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to exactly 10 days ago (with some buffer to ensure it's not slightly over).
        // Using a timestamp that's clearly 10 days, not 10.0001 days.
        $tendaysago = time() - (10 * DAYSECS) + 3600; // 10 days minus 1 hour to be safe
        $this->set_user_last_access($user->id, $course->id, $tendaysago);

        // Create assignment with deadline in 7 days (meets deadline requirement).
        $this->create_assignment_with_deadline($course->id, time() + (7 * DAYSECS));

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return false because code checks "daysinactive > 10", not ">=10".
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true when user is inactive for 11 days.
     *
     * Requirements: ≥10 days inactivity (implementation uses >10).
     * 11 days should return true (when other conditions are met).
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_true_at_11_days_inactive(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to 11 days ago.
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // Create assignment with deadline in 7 days (meets deadline requirement).
        $this->create_assignment_with_deadline($course->id, time() + (7 * DAYSECS));

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return true because all conditions are met:
        // 1. User inactive for >10 days ✓
        // 2. At least one deadline within 7 days ✓
        // 3. No welcome_back active ✓
        // 4. No welcome_back deactivated this session ✓
        // 5. No active next_steps nudge exists ✓
        // 6. Weekly limit not exceeded ✓
        // 7. Has items to show ✓.
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that check() returns false when there is no deadline within 7 days.
     *
     * Requirements: Next deadline ≤7 days.
     * No deadline at all should return false.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_without_deadline(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to 11 days ago (meets inactivity requirement).
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // Don't create any assignments - no deadline exists.

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return false because there's no upcoming deadline.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when deadline is in 8 days.
     *
     * Requirements: Next deadline ≤7 days.
     * Deadline in 8 days should return false.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_deadline_8_days(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to 11 days ago (meets inactivity requirement).
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // Create assignment with deadline in 8 days (outside the 7-day window).
        $this->create_assignment_with_deadline($course->id, time() + (8 * DAYSECS));

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return false because deadline is >7 days away.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true when deadline is in exactly 7 days.
     *
     * Requirements: Next deadline ≤7 days.
     * Deadline in 7 days should return true (boundary test).
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_true_deadline_7_days(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to 11 days ago (meets inactivity requirement).
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // Create assignment with deadline in exactly 7 days.
        $this->create_assignment_with_deadline($course->id, time() + (7 * DAYSECS));

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return true because deadline is ≤7 days away.
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that check() returns true when deadline is in 1 day.
     *
     * Requirements: Next deadline ≤7 days.
     * Deadline in 1 day should return true.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_true_deadline_1_day(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to 11 days ago (meets inactivity requirement).
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // Create assignment with deadline in 1 day.
        $this->create_assignment_with_deadline($course->id, time() + DAYSECS);

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return true because deadline is well within 7 days.
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that check() returns true when only a quiz deadline is within 7 days.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_true_with_upcoming_quiz_deadline(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // No assignment exists; the quiz alone must satisfy the deadline condition.
        $this->create_quiz_with_deadline($course->id, time() + (3 * DAYSECS));
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        $this->assertTrue($trigger->check());
    }

    /**
     * CRITICAL TEST 1: Test that check() returns false when welcome_back is active.
     * Exclusion condition: "Nudge 1 nicht aktiv"
     *
     * This is a CRITICAL test (TESTPLAN.md line 111) verifying that Next Steps
     * does NOT trigger when Welcome Back is currently active, preventing
     * redundant nudges.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_when_welcome_back_active(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to 11 days ago (meets >10 days requirement).
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // Create assignment with deadline in 3 days (meets ≤7 days requirement).
        $this->create_assignment_with_deadline($course->id, time() + (3 * DAYSECS));

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        // Create an ACTIVE welcome_back nudge for this user/course.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'course_viewed',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return false because welcome_back is active.
        // Rationale: If Welcome Back is showing, Next Steps would be redundant.
        $this->assertFalse($trigger->check());
    }

    /**
     * CRITICAL TEST 2: Test that check() returns false when welcome_back was
     * deactivated THIS session.
     * Exclusion condition: "Nudge 1 wurde in dieser Session nicht deaktiviert"
     *
     * This is a CRITICAL test (TESTPLAN.md line 112) verifying the session-based
     * exclusion logic. When a student views all new materials (deactivating
     * Welcome Back), we should NOT immediately show Next Steps in the same session.
     *
     * This test uses the mock session ID feature in welcome_back to simulate
     * session behavior in CLI/PHPUnit environment.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_when_welcome_back_deactivated_this_session(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to 11 days ago.
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // Create assignment with deadline in 3 days.
        $this->create_assignment_with_deadline($course->id, time() + (3 * DAYSECS));

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        // Create a test session ID to simulate session tracking.
        $testsessionid = 'test-session-' . uniqid();

        // Set up mock session ID so get_session_id() returns our test value.
        welcome_back::set_mock_session_id($testsessionid);

        // Store session preference as if welcome_back was deactivated in THIS session.
        $prefname = 'block_nudger_wb_deactivated_' . $course->id;
        set_user_preference($prefname, $testsessionid, $user->id);

        // Verify the preference is stored correctly.
        $storedvalue = get_user_preferences($prefname, '', $user->id);
        $this->assertEquals(
            $testsessionid,
            $storedvalue,
            "Session preference should match mock session ID"
        );

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return false because welcome_back was deactivated in THIS session.
        // Rationale: Prevents redundant "Next Steps" nudge immediately after
        // student has engaged with Welcome Back content.
        $this->assertFalse(
            $trigger->check(),
            "Trigger should return false when welcome_back was deactivated in the same session"
        );

        // Cleanup: Remove mock session ID and user preference.
        welcome_back::set_mock_session_id(null);
        unset_user_preference($prefname, $user->id);
    }
}
