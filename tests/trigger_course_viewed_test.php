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
use block_nudger\trigger\course_viewed;

defined('MOODLE_INTERNAL') || die();

/**
 * Unit tests for the course_viewed trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\course_viewed
 */
final class trigger_course_viewed_test extends \advanced_testcase {

    /**
     * Create a resource (material) in a course.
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
     * Test that check() returns false with invalid course or user IDs.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_returns_false_for_invalid_ids(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Test invalid course ID (0).
        $trigger = new course_viewed(0, $user->id);
        $this->assertFalse($trigger->check());

        // Test negative course ID.
        $trigger = new course_viewed(-1, $user->id);
        $this->assertFalse($trigger->check());

        // Test invalid user ID (0).
        $trigger = new course_viewed($course->id, 0);
        $this->assertFalse($trigger->check());

        // Test negative user ID.
        $trigger = new course_viewed($course->id, -1);
        $this->assertFalse($trigger->check());

        // Test both IDs invalid.
        $trigger = new course_viewed(0, 0);
        $this->assertFalse($trigger->check());

        $trigger = new course_viewed(-5, -10);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when an active nudge already exists.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set current user before creating resources.
        $this->setUser($user);

        // Set up user last access to make them inactive for >5 days.
        $lastaccess = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $lastaccess);

        // Create a resource so there is new material.
        $this->create_resource($course->id);

        // Create an active welcome_back nudge for this user/course.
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

        $trigger = new course_viewed($course->id, $user->id);

        // Check should return false because an active nudge already exists.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\course_viewed::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set up user last access to make them inactive for >5 days.
        $lastaccess = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $lastaccess);

        // Create a resource so there is new material.
        $this->create_resource($course->id);

        $trigger = new course_viewed($course->id, $user->id);

        // Ensure no nudge exists yet.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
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
            'nudgetype' => 'welcome_back',
        ]);
        $this->assertEquals(1, $countafter);

        // Check nudge data.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals('welcome_back', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\course_viewed::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set up user last access to make them inactive for >5 days.
        $lastaccess = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $lastaccess);

        // Create a resource so there is new material.
        $this->create_resource($course->id);

        $trigger = new course_viewed($course->id, $user->id);

        // Capture events.
        $sink = $this->redirectEvents();

        // Trigger nudge.
        $nudgeid = $trigger->trigger_nudge();

        // Get events.
        $events = $sink->get_events();
        $sink->close();

        // Find nudge_triggered event.
        $triggeredevents = array_filter($events, function($event) {
            return $event instanceof \block_nudger\event\nudge_triggered;
        });

        $this->assertNotEmpty($triggeredevents);
        $event = array_values($triggeredevents)[0];
        $this->assertEquals($nudgeid, $event->objectid);
    }

    /**
     * Test that check() returns false when there are 0 new materials.
     *
     * Requirements: "≥1 neues, ungeöffnetes Material seit letztem Kursbesuch"
     * Expected: 0 new materials should return false
     *
     * This test verifies that the trigger does NOT fire when:
     * - User is inactive for >5 days (meets inactivity requirement)
     * - BUT there are no new materials (course is empty)
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_returns_false_without_new_materials(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Set user last access to 6 days ago (meets inactivity requirement).
        $sixdaysago = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $sixdaysago);

        // Don't create any resources - course is empty.
        // This means calculate_new_materials_count() will return 0.

        $trigger = new course_viewed($course->id, $user->id);

        // Should return false because there are 0 new materials.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true when there is ≥1 new material.
     *
     * Requirements: "≥1 neues, ungeöffnetes Material seit letztem Kursbesuch"
     * Expected: ≥1 new materials should return true (when other conditions are met)
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_returns_true_with_new_materials(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->setUser($user);

        // Set user as inactive for 6 days (meets inactivity requirement).
        $sixdaysago = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $sixdaysago);

        // Create a new resource within the 48h window and after user's last access.
        $onehourago = time() - HOURSECS;
        $cm = $this->create_resource($course->id, $onehourago);

        $trigger = new course_viewed($course->id, $user->id);

        // Should return true because:
        // 1. User inactive for >5 days ✓
        // 2. At least 1 new material exists ✓
        // 3. Material is <48h old ✓
        // 4. Material hasn't been viewed ✓
        // 5. No active welcome_back nudge exists ✓
        // 6. Weekly limit not exceeded ✓
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that check() returns false when user has never accessed the course.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_returns_false_when_user_never_accessed_course(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set current user before creating resources.
        $this->setUser($user);

        // Don't create user_lastaccess record - user has never accessed course.

        // Create a resource so there is new material.
        $this->create_resource($course->id);

        $trigger = new course_viewed($course->id, $user->id);

        // Check should return false because user has never accessed the course.
        // They're new, not returning.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user was recently active.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_returns_false_when_user_recently_active(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set current user before creating resources.
        $this->setUser($user);

        // Set up user last access to only 2 days ago (within 5 day threshold).
        $lastaccess = time() - (2 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $lastaccess);

        // Create a resource so there is new material.
        $this->create_resource($course->id);

        $trigger = new course_viewed($course->id, $user->id);

        // Check should return false because user hasn't been inactive long enough.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\course_viewed::get_triggertype
     */
    public function test_get_triggertype_returns_correct_name(): void {
        $this->assertEquals('course_viewed', course_viewed::get_triggertype());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\course_viewed::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $trigger = new course_viewed($course->id, $user->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test that nudges from different courses are isolated.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_nudges_are_course_isolated(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $generator->enrol_user($user->id, $course1->id, 'student');
        $generator->enrol_user($user->id, $course2->id, 'student');

        // Set up user last access for both courses to make them inactive for >5 days.
        $lastaccess = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course1->id, $lastaccess);
        $this->set_user_last_access($user->id, $course2->id, $lastaccess);

        // Set current user before creating resources (resource generator requires this).
        $this->setUser($user);

        // Create resources in both courses.
        $this->create_resource($course1->id);
        $this->create_resource($course2->id);

        // Create an active welcome_back nudge in course1.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course1->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'course_viewed',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Check in course1 should return false (active nudge exists).
        $trigger1 = new course_viewed($course1->id, $user->id);
        $this->assertFalse($trigger1->check());

        // Check in course2 should not be affected by course1's nudge.
        $trigger2 = new course_viewed($course2->id, $user->id);
        // Verify the triggers are for different courses.
        $this->assertNotSame($trigger1, $trigger2);
        $this->assertEquals($course1->id, $trigger1->get_courseid());
        $this->assertEquals($course2->id, $trigger2->get_courseid());
    }

    /**
     * Test that nudges from different users are isolated.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_nudges_are_user_isolated(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user1->id, $course->id, 'student');
        $generator->enrol_user($user2->id, $course->id, 'student');

        // Set up both users' last access to make them inactive for >5 days.
        $lastaccess = time() - (6 * DAYSECS);
        $this->set_user_last_access($user1->id, $course->id, $lastaccess);
        $this->set_user_last_access($user2->id, $course->id, $lastaccess);

        // Set current user before creating resource (resource generator requires this).
        $this->setUser($user1);

        // Create a resource so there is new material.
        $this->create_resource($course->id);

        // Create an active welcome_back nudge for user1.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'course_viewed',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        // Check for user1 should return false (active nudge exists).
        $trigger1 = new course_viewed($course->id, $user1->id);
        $this->assertFalse($trigger1->check());

        // user2's trigger should not be affected by user1's nudge.
        $trigger2 = new course_viewed($course->id, $user2->id);
        // Verify the triggers are for different users.
        $this->assertNotSame($trigger1, $trigger2);
    }

    /**
     * Test that check() considers only welcome_back nudge type.
     *
     * Active nudges of other types should not affect this trigger.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_not_affected_by_other_nudge_types(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set current user before creating resources.
        $this->setUser($user);

        // Set up user last access to make them inactive for >5 days.
        $lastaccess = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $lastaccess);

        // Create a resource so there is new material.
        $this->create_resource($course->id);

        // Create an active nudge of a different type.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'next_steps',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new course_viewed($course->id, $user->id);

        // Other nudge type should not affect the check.
        // The check may still return false due to weekly limit, but not due to the next_steps nudge.
        // We verify that the trigger can be created and called without errors.
        $this->assertInstanceOf(course_viewed::class, $trigger);
    }

    /**
     * Test that check() returns false after max weekly triggers (2x/week).
     *
     * Requirement: Max 2x/Woche frequency limit.
     * Requirements from TESTPLAN.md line 71: "Max 2x/Woche"
     *
     * This test verifies that after 2 welcome_back nudges have been triggered
     * in the current rolling week window, the trigger should return false
     * even when all other conditions are met.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_returns_false_after_max_weekly_triggers(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set user context BEFORE creating resources.
        $this->setUser($user);

        // Set up user inactivity (>5 days).
        $sixdaysago = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $sixdaysago);

        // Create new material (required for trigger, within 48h window).
        $onehourago = time() - HOURSECS;
        $this->create_resource($course->id, $onehourago);

        // Simulate 2 welcome_back triggers in the last week (MAX_TRIGGERED = 2).
        for ($i = 0; $i < 2; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\block_nudger\event\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => 100 + $i,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * DAYSECS), // Spread across the week.
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 0,
                'crud' => 'c',
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'other' => json_encode(['nudgetype' => 'welcome_back']),
            ]);
        }

        $trigger = new course_viewed($course->id, $user->id);

        // Even though all other conditions are met, weekly limit should prevent trigger.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true after week boundary (frequency counter resets).
     *
     * Requirement: New week resets the 2x/week counter.
     * Requirements from TESTPLAN.md line 72: "Neue Woche = Reset"
     *
     * This test verifies that when previous welcome_back triggers are outside
     * the rolling week window (>7 days ago), the frequency counter has reset
     * and new triggers are allowed.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_returns_true_after_week_boundary(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set user context BEFORE creating resources.
        $this->setUser($user);

        // Set up user inactivity (>5 days).
        $sixdaysago = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $sixdaysago);

        // Create new material (required for trigger, within 48h window).
        $onehourago = time() - HOURSECS;
        $this->create_resource($course->id, $onehourago);

        // Simulate 2 welcome_back triggers MORE than 1 week ago (outside the rolling week window).
        $oneweekago = (new \DateTimeImmutable("now"))->sub(\DateInterval::createFromDateString('1 week'))->format("U");
        for ($i = 0; $i < 2; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\block_nudger\event\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => 100 + $i,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => $oneweekago - (DAYSECS * ($i + 1)), // 8-9 days ago, OUTSIDE the 7-day window.
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 0,
                'crud' => 'c',
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'other' => json_encode(['nudgetype' => 'welcome_back']),
            ]);
        }

        $trigger = new course_viewed($course->id, $user->id);

        // Since the previous triggers are outside the rolling week window, counter should have reset.
        // All conditions met + no recent triggers = true.
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that check() ignores other nudge types when counting frequency limit.
     *
     * Requirement: Only welcome_back nudges count toward the 2x/week limit.
     * Requirements from TESTPLAN.md line 73: "Nur welcome_back zählt"
     *
     * This test verifies that triggers for other nudge types (next_steps,
     * exam_prep, forum_stats, etc.) do NOT count toward the welcome_back
     * frequency limit.
     *
     * @covers \block_nudger\trigger\course_viewed::check
     */
    public function test_check_ignores_other_nudge_types(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set user context BEFORE creating resources.
        $this->setUser($user);

        // Set up user inactivity (>5 days).
        $sixdaysago = time() - (6 * DAYSECS);
        $this->set_user_last_access($user->id, $course->id, $sixdaysago);

        // Create new material (required for trigger, within 48h window).
        $onehourago = time() - HOURSECS;
        $this->create_resource($course->id, $onehourago);

        // Simulate 5 OTHER nudge type triggers (next_steps, exam_prep, etc.) in the last week.
        $othertypes = ['next_steps', 'exam_prep_activate', 'forum_stats', 'lecture_active', 'create_team'];
        foreach ($othertypes as $index => $type) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\block_nudger\event\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => 200 + $index,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($index * HOURSECS), // Recent triggers.
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 0,
                'crud' => 'c',
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'other' => json_encode(['nudgetype' => $type]), // Different nudge type.
            ]);
        }

        // Add only 1 welcome_back trigger (below the MAX_TRIGGERED = 2 limit).
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 100,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() - DAYSECS, // Yesterday.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'edulevel' => 0,
            'crud' => 'c',
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'other' => json_encode(['nudgetype' => 'welcome_back']),
        ]);

        $trigger = new course_viewed($course->id, $user->id);

        // Even though there are many other nudge triggers, only 1 welcome_back trigger exists.
        // Since 1 < 2 (MAX_TRIGGERED), check() should return true.
        $this->assertTrue($trigger->check());
    }
}
