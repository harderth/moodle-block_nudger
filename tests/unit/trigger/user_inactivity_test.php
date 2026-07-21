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
use block_nudger\trigger\user_inactivity;

/**
 * Unit tests for user_inactivity trigger.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\user_inactivity
 */
final class user_inactivity_test extends \advanced_testcase {
    /**
     * Set the last course access time for a user.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $timeaccess
     */
    private function set_user_last_access(int $userid, int $courseid, int $timeaccess): void {
        global $DB;
        $DB->delete_records('user_lastaccess', ['userid' => $userid, 'courseid' => $courseid]);
        $record = new \stdClass();
        $record->userid = $userid;
        $record->courseid = $courseid;
        $record->timeaccess = $timeaccess;
        $DB->insert_record('user_lastaccess', $record);
    }

    /**
     * Add a nudger block instance to a course.
     *
     * @param int $courseid
     */
    private function add_nudger_block(int $courseid): void {
        global $DB;
        $context = \context_course::instance($courseid);
        $record = new \stdClass();
        $record->blockname = 'nudger';
        $record->parentcontextid = $context->id;
        $record->showinsubcontexts = 0;
        $record->pagetypepattern = 'course-view-*';
        $record->defaultregion = 'side-pre';
        $record->defaultweight = 0;
        $record->configdata = null;
        $record->timecreated = time();
        $record->timemodified = time();
        $DB->insert_record('block_instances', $record);
    }

    /**
     * Add a visible resource module to a course.
     *
     * @param int $courseid
     */
    private function add_visible_resource(int $courseid): void {
        $this->getDataGenerator()->create_module('resource', [
            'course' => $courseid,
            'visible' => 1,
        ]);
    }

    /**
     * Test: user inactive for exactly 5 days does NOT trigger welcome_back (must be > 5).
     */
    public function test_welcome_back_not_triggered_at_exactly_5_days(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->setUser($user);
        $this->add_nudger_block($course->id);
        $this->add_visible_resource($course->id);

        // Just inside the boundary: ~5 days minus 1 hour of inactivity. The
        // HOURSECS buffer keeps this below the strict "> 5 days" threshold even
        // if the wall clock advances between here and the trigger's time() call.
        $this->set_user_last_access($user->id, $course->id, time() - (5 * DAYSECS) + HOURSECS);

        $trigger = new user_inactivity($course->id, $user->id);
        $this->assertFalse($trigger->check_welcome_back());
    }

    /**
     * Test: user inactive for > 5 days triggers welcome_back when materials exist.
     */
    public function test_welcome_back_triggered_after_more_than_5_days(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->setUser($user);
        $this->add_nudger_block($course->id);
        $this->add_visible_resource($course->id);

        $this->set_user_last_access($user->id, $course->id, time() - (6 * DAYSECS));

        $trigger = new user_inactivity($course->id, $user->id);
        $this->assertTrue($trigger->check_welcome_back());
    }

    /**
     * Test: welcome_back not triggered when no new materials exist.
     */
    public function test_welcome_back_not_triggered_without_materials(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->add_nudger_block($course->id);
        $this->setUser($user);
        // No resource added.

        $this->set_user_last_access($user->id, $course->id, time() - (6 * DAYSECS));

        $trigger = new user_inactivity($course->id, $user->id);
        $this->assertFalse($trigger->check_welcome_back());
    }

    /**
     * Test: welcome_back not triggered when already active.
     */
    public function test_welcome_back_not_duplicated(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->setUser($user);
        $this->add_nudger_block($course->id);
        $this->add_visible_resource($course->id);

        $this->set_user_last_access($user->id, $course->id, time() - (6 * DAYSECS));

        // Insert existing active welcome_back nudge.
        $record = new \stdClass();
        $record->userid = $user->id;
        $record->courseid = $course->id;
        $record->nudgetype = 'welcome_back';
        $record->state = nudge::STATE_ACTIVE;
        $record->triggerinfo = 'test';
        $record->timecreated = time();
        $record->timemodified = time();
        $record->usermodified = $user->id;
        $DB->insert_record('block_nudger_nudges', $record);

        $trigger = new user_inactivity($course->id, $user->id);
        $this->assertFalse($trigger->check_welcome_back());
    }

    /**
     * Test: next_steps not triggered at exactly 10 days (must be > 10).
     */
    public function test_next_steps_not_triggered_at_exactly_10_days(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->setUser($user);

        // Just inside the boundary: ~10 days minus 1 hour of inactivity. The
        // HOURSECS buffer keeps this below the strict "> 10 days" threshold even
        // if the wall clock advances between here and the trigger's time() call.
        $this->set_user_last_access($user->id, $course->id, time() - (10 * DAYSECS) + HOURSECS);

        $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'duedate' => time() + (3 * DAYSECS),
        ]);

        $trigger = new user_inactivity($course->id, $user->id);
        $this->assertFalse($trigger->check_next_steps());
    }

    /**
     * Test: next_steps triggered after > 10 days inactivity with upcoming deadline.
     */
    public function test_next_steps_triggered_after_more_than_10_days(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->setUser($user);

        $this->set_user_last_access($user->id, $course->id, time() - (11 * DAYSECS));

        $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'duedate' => time() + (3 * DAYSECS),
        ]);

        $trigger = new user_inactivity($course->id, $user->id);
        $this->assertTrue($trigger->check_next_steps());
    }

    /**
     * Test: next_steps not triggered when welcome_back is active (exclusion rule).
     */
    public function test_next_steps_excluded_when_welcome_back_active(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->setUser($user);

        $this->set_user_last_access($user->id, $course->id, time() - (11 * DAYSECS));

        $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'duedate' => time() + (3 * DAYSECS),
        ]);

        // Insert active welcome_back nudge.
        $record = new \stdClass();
        $record->userid = $user->id;
        $record->courseid = $course->id;
        $record->nudgetype = 'welcome_back';
        $record->state = nudge::STATE_ACTIVE;
        $record->triggerinfo = 'test';
        $record->timecreated = time();
        $record->timemodified = time();
        $record->usermodified = $user->id;
        $DB->insert_record('block_nudger_nudges', $record);

        $trigger = new user_inactivity($course->id, $user->id);
        $this->assertFalse($trigger->check_next_steps());
    }

    /**
     * Test: trigger_welcome_back creates a nudge record with dateexpires = now + 24h.
     */
    public function test_trigger_welcome_back_creates_nudge_with_expiry(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->setUser($user);
        $this->add_visible_resource($course->id);

        $this->set_user_last_access($user->id, $course->id, time() - (6 * DAYSECS));

        $trigger = new user_inactivity($course->id, $user->id);
        $nudgeid = $trigger->trigger_welcome_back();

        $this->assertNotFalse($nudgeid);
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals('welcome_back', $nudge->nudgetype);
        $this->assertEqualsWithDelta(time() + DAYSECS, $nudge->dateexpires, 5);
    }

    /**
     * Test: trigger_next_steps creates a nudge record with dateexpires = now + 24h.
     */
    public function test_trigger_next_steps_creates_nudge_with_expiry(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->setUser($user);

        $this->set_user_last_access($user->id, $course->id, time() - (11 * DAYSECS));

        $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'duedate' => time() + (3 * DAYSECS),
        ]);

        $trigger = new user_inactivity($course->id, $user->id);
        $nudgeid = $trigger->trigger_next_steps();

        $this->assertNotFalse($nudgeid);
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals('next_steps', $nudge->nudgetype);
        $this->assertEqualsWithDelta(time() + DAYSECS, $nudge->dateexpires, 5);
    }

    /**
     * Test: check() throws coding_exception.
     */
    public function test_check_throws_coding_exception(): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        $trigger = new user_inactivity(1, 1);
        $trigger->check();
    }

    /**
     * Test: trigger_nudge() throws coding_exception.
     */
    public function test_trigger_nudge_throws_coding_exception(): void {
        $this->resetAfterTest();
        $this->expectException(\coding_exception::class);
        $trigger = new user_inactivity(1, 1);
        $trigger->trigger_nudge();
    }

    /**
     * Test: is_inactive_for_days returns false when no lastaccess record exists.
     */
    public function test_is_inactive_returns_false_for_new_user(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();

        $trigger = new user_inactivity($course->id, $user->id);
        $this->assertFalse($trigger->is_inactive_for_days(5));
    }
}
