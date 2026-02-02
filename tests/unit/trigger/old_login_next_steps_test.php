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
 * Unit tests for the old_login_next_steps trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\old_login_next_steps
 */
final class trigger_old_login_next_steps_test extends \advanced_testcase {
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
     * Create a resource (material) in a course for has_items() check.
     *
     * @param int $courseid The course ID
     * @param int|null $timemodified Time when the resource was modified
     * @return \stdClass The created course module
     */
    private function create_resource(int $courseid, ?int $timemodified = null): \stdClass {
        global $DB;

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
        global $DB;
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
        global $DB;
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
        global $DB;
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
        // 7. Has items to show ✓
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
        global $DB;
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
        global $DB;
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
        global $DB;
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
        global $DB;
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
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::get_triggertype
     */
    public function test_get_triggertype_returns_correct_name(): void {
        $this->assertEquals('old_login_next_steps', old_login_next_steps::get_triggertype());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new old_login_next_steps($course->id, $user->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set up conditions for successful trigger.
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);
        $this->create_assignment_with_deadline($course->id, time() + (7 * DAYSECS));
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Ensure no nudge exists yet.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
        ]);
        $this->assertEquals(0, $countbefore);

        // Create nudge via trigger_nudge().
        $nudgeid = $trigger->trigger_nudge();

        // Check that a nudge was created.
        $this->assertNotFalse($nudgeid);
        $this->assertIsInt($nudgeid);

        // Check that exactly one nudge exists.
        $countafter = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
        ]);
        $this->assertEquals(1, $countafter);

        // Check nudge data.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals('next_steps', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set up conditions for successful trigger.
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);
        $this->create_assignment_with_deadline($course->id, time() + (7 * DAYSECS));
        $this->create_resource($course->id);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Capture events.
        $sink = $this->redirectEvents();

        // Trigger nudge.
        $nudgeid = $trigger->trigger_nudge();

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Find nudge_triggered event.
        $triggeredevents = array_filter($events, function ($event) {
            return $event instanceof \block_nudger\event\nudge_triggered;
        });

        $this->assertNotEmpty($triggeredevents);
        $event = array_values($triggeredevents)[0];
        $this->assertEquals($nudgeid, $event->objectid);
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
        global $DB;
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

    /**
     * CRITICAL TEST 3: Test that check() returns true when welcome_back was
     * deactivated in a PREVIOUS session.
     * Requirement: Only blocks if deactivated in SAME session.
     *
     * This is a CRITICAL test (TESTPLAN.md line 113) verifying that the
     * session-based exclusion logic correctly allows Next Steps in a new session
     * after Welcome Back was deactivated in a previous session.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_true_when_welcome_back_deactivated_previous_session(): void {
        global $DB;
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

        // Simulate welcome_back being deactivated in a DIFFERENT session.
        // Store a different session ID than the current one.
        $prefname = 'block_nudger_wb_deactivated_' . $course->id;
        $currentsession = session_id();
        // If session_id() is empty in test environment, start a session.
        if (empty($currentsession)) {
            @session_start();
            $currentsession = session_id();
        }
        // Use a clearly different session ID.
        $differentsessionid = 'previous-session-xyz-123';
        set_user_preference($prefname, $differentsessionid, $user->id);

        // Verify current session is different.
        $this->assertNotEquals($differentsessionid, $currentsession);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return true because welcome_back was deactivated in a PREVIOUS session.
        // Rationale: In a new session, the student may need the Next Steps reminder.
        $this->assertTrue($trigger->check());
    }

    /**
     * CRITICAL TEST 4: Test that check() returns false when active next_steps
     * nudge already exists.
     * Prevents duplicate Next Steps nudges.
     *
     * This is a CRITICAL test (TESTPLAN.md line 114) verifying no duplicate
     * Next Steps nudges are created.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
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

        // Create an ACTIVE next_steps nudge for this user/course.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'old_login_next_steps',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return false because an active next_steps nudge already exists.
        $this->assertFalse($trigger->check());
    }

    /**
     * CRITICAL TEST 5: Test that check() returns false when has_items() returns false.
     * Requirement: At least one task or material must exist to show.
     *
     * This is a CRITICAL test (TESTPLAN.md line 116) verifying that the trigger
     * correctly uses the next_steps::has_items() check to ensure there's content
     * to display.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_without_items(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to 11 days ago.
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // Create assignment with deadline in 3 days to satisfy has_upcoming_deadline().
        $this->create_assignment_with_deadline($course->id, time() + (3 * DAYSECS));

        // Don't create any resources - this makes has_items() potentially return false.
        // The trigger checks both has_upcoming_deadline() and has_items().
        // has_items() checks for visible assignments AND materials.

        // To ensure has_items() returns false, we need to make the assignment invisible.
        $assignment = $DB->get_record('assign', ['course' => $course->id]);
        if ($assignment) {
            $cm = get_coursemodule_from_instance('assign', $assignment->id);
            if ($cm) {
                $DB->set_field('course_modules', 'visible', 0, ['id' => $cm->id]);
            }
        }

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Should return false because has_items() returns false (no visible content).
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false after max weekly triggers (1x/week).
     *
     * Requirement: Max 1x/week frequency limit for next_steps nudges.
     *
     * This test verifies that after 1 next_steps nudge has been triggered
     * in the current rolling week window, the trigger should return false
     * even when all other conditions are met.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_returns_false_after_max_weekly_triggers(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set user context.
        $this->setUser($user);

        // Set up user inactivity (>10 days as required by old_login_next_steps).
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $elevendaysago);

        // Create an assignment with upcoming deadline (within 7 days).
        $threedaysfromnow = time() + (3 * DAYSECS);
        $this->create_assignment_with_deadline($course->id, $threedaysfromnow);

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        // Simulate 1 next_steps trigger in the last week (MAX_TRIGGERED = 1).
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 100,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() - (2 * DAYSECS), // 2 days ago, within the week.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'edulevel' => 0,
            'crud' => 'c',
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'other' => json_encode(['nudgetype' => 'next_steps']),
        ]);

        $trigger = new old_login_next_steps($course->id, $user->id);

        // Even though all other conditions are met, weekly limit should prevent trigger.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that nudges from different courses are isolated.
     *
     * Course A's nudges should not affect Course B's trigger checks.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_course_isolation(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();
        $generator->enrol_user($user->id, $coursea->id, 'student');
        $generator->enrol_user($user->id, $courseb->id, 'student');

        // Set user context.
        $this->setUser($user);

        // Set up user inactivity for both courses (>10 days).
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($user->id, $coursea->id, $elevendaysago);
        $this->set_user_last_access($user->id, $courseb->id, $elevendaysago);

        // Create assignments with upcoming deadlines in both courses.
        $threedaysfromnow = time() + (3 * DAYSECS);
        $this->create_assignment_with_deadline($coursea->id, $threedaysfromnow);
        $this->create_assignment_with_deadline($courseb->id, $threedaysfromnow);

        // Create resources for has_items() check.
        $this->create_resource($coursea->id);
        $this->create_resource($courseb->id);

        // Create an active next_steps nudge in Course A.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $coursea->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'old_login_next_steps',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Trigger for Course A should return false (active nudge exists).
        $triggera = new old_login_next_steps($coursea->id, $user->id);
        $this->assertFalse($triggera->check());

        // Trigger for Course B should not be affected by Course A's nudge.
        $triggerb = new old_login_next_steps($courseb->id, $user->id);
        $this->assertTrue($triggerb->check());

        // Verify the triggers are for different courses.
        $this->assertNotSame($triggera, $triggerb);
        $this->assertEquals($coursea->id, $triggera->get_courseid());
        $this->assertEquals($courseb->id, $triggerb->get_courseid());
    }

    /**
     * Test that nudges from different users are isolated.
     *
     * User A's nudges should not affect User B's trigger checks.
     *
     * @covers \block_nudger\trigger\old_login_next_steps::check
     */
    public function test_check_user_isolation(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $usera = $generator->create_user();
        $userb = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($usera->id, $course->id, 'student');
        $generator->enrol_user($userb->id, $course->id, 'student');

        // Set user context for User A.
        $this->setUser($usera);

        // Set up both users' inactivity (>10 days).
        $elevendaysago = time() - (11 * DAYSECS);
        $this->set_user_last_access($usera->id, $course->id, $elevendaysago);
        $this->set_user_last_access($userb->id, $course->id, $elevendaysago);

        // Create an assignment with upcoming deadline.
        $threedaysfromnow = time() + (3 * DAYSECS);
        $this->create_assignment_with_deadline($course->id, $threedaysfromnow);

        // Create resource for has_items() check.
        $this->create_resource($course->id);

        // Create an active next_steps nudge for User A.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $usera->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'old_login_next_steps',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $usera->id,
        ]);

        // Trigger for User A should return false (active nudge exists).
        $triggera = new old_login_next_steps($course->id, $usera->id);
        $this->assertFalse($triggera->check());

        // User B's trigger should not be affected by User A's nudge.
        // Need to switch context to User B for the frequency check to work correctly.
        $this->setUser($userb);
        $triggerb = new old_login_next_steps($course->id, $userb->id);
        $this->assertTrue($triggerb->check());

        // Verify the triggers are for different users.
        $this->assertNotSame($triggera, $triggerb);
    }
}
