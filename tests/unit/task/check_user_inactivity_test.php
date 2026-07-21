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
use block_nudger\task\check_user_inactivity;

/**
 * Unit tests for check_user_inactivity scheduled task.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\task\check_user_inactivity
 */
final class check_user_inactivity_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        // Reset test_now before each test so the real clock is not affected by previous tests.
        nudge::set_test_now(null);
    }

    protected function tearDown(): void {
        nudge::set_test_now(null);
        parent::tearDown();
    }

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
     * Move the simulated clock into an active semester week.
     */
    private function set_semester_active(): void {
        // SEMESTER_START constant is 2026-03-23; simulate being in week 3 (Wed 8 April 2026).
        nudge::set_test_now(strtotime('2026-04-08 10:00:00'));
    }

    /**
     * Execute the check_user_inactivity scheduled task, suppressing its output.
     */
    private function run_task(): void {
        $task = new check_user_inactivity();
        ob_start();
        $task->execute();
        ob_end_clean();
    }

    /**
     * Test: task creates welcome_back nudge for user inactive > 5 days.
     */
    public function test_task_creates_welcome_back_nudge(): void {
        global $DB;
        $this->resetAfterTest();
        $this->set_semester_active();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->add_nudger_block($course->id);
        $this->setUser($user);

        // Add a visible resource so welcome_back conditions are met.
        $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'visible' => 1]);
        $this->set_user_last_access($user->id, $course->id, time() - (6 * DAYSECS));

        $this->run_task();

        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
              WHERE userid = :userid AND courseid = :courseid
                AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                AND state = :state",
            ['userid' => $user->id, 'courseid' => $course->id,
             'nudgetype' => 'welcome_back', 'state' => nudge::STATE_ACTIVE]
        );
        $this->assertEquals(1, $count);
    }

    /**
     * Test: task creates next_steps nudge for user inactive > 10 days with upcoming deadline.
     */
    public function test_task_creates_next_steps_nudge(): void {
        global $DB;
        $this->resetAfterTest();
        $this->set_semester_active();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->add_nudger_block($course->id);
        $this->setUser($user);

        $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'duedate' => time() + (3 * DAYSECS),
        ]);
        $this->set_user_last_access($user->id, $course->id, time() - (11 * DAYSECS));

        $this->run_task();

        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
              WHERE userid = :userid AND courseid = :courseid
                AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                AND state = :state",
            ['userid' => $user->id, 'courseid' => $course->id,
             'nudgetype' => 'next_steps', 'state' => nudge::STATE_ACTIVE]
        );
        $this->assertEquals(1, $count);
    }

    /**
     * Test: welcome_back has priority — next_steps not created when welcome_back triggers.
     */
    public function test_welcome_back_has_priority_over_next_steps(): void {
        global $DB;
        $this->resetAfterTest();
        $this->set_semester_active();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->add_nudger_block($course->id);
        $this->setUser($user);

        // Both conditions met — resource for welcome_back, deadline for next_steps.
        $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'visible' => 1]);
        $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'duedate' => time() + (3 * DAYSECS),
        ]);
        // More than 10 days — both would qualify.
        $this->set_user_last_access($user->id, $course->id, time() - (11 * DAYSECS));

        $this->run_task();

        $welcomeback = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
              WHERE userid = :userid AND courseid = :courseid
                AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype",
            ['userid' => $user->id, 'courseid' => $course->id, 'nudgetype' => 'welcome_back']
        );
        $nextsteps = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
              WHERE userid = :userid AND courseid = :courseid
                AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype",
            ['userid' => $user->id, 'courseid' => $course->id, 'nudgetype' => 'next_steps']
        );

        $this->assertEquals(1, $welcomeback);
        $this->assertEquals(0, $nextsteps);
    }

    /**
     * Test: task does not create duplicate nudges on second run.
     */
    public function test_no_duplicate_nudges_on_second_run(): void {
        global $DB;
        $this->resetAfterTest();
        $this->set_semester_active();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->add_nudger_block($course->id);
        $this->setUser($user);

        $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'visible' => 1]);
        $this->set_user_last_access($user->id, $course->id, time() - (6 * DAYSECS));

        $this->run_task();
        $this->run_task(); // Second run.

        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
              WHERE userid = :userid AND courseid = :courseid
                AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                AND state = :state",
            ['userid' => $user->id, 'courseid' => $course->id,
             'nudgetype' => 'welcome_back', 'state' => nudge::STATE_ACTIVE]
        );
        $this->assertEquals(1, $count);
    }

    /**
     * Test: task skips before semester start.
     */
    public function test_task_skips_before_semester_start(): void {
        global $DB;
        $this->resetAfterTest();

        // Semester starts 2026-03-23; simulate being before it (2026-03-15).
        nudge::set_test_now(strtotime('2026-03-15 10:00:00'));

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id);
        $this->add_nudger_block($course->id);
        $this->setUser($user);

        $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'visible' => 1]);
        $this->set_user_last_access($user->id, $course->id, time() - (6 * DAYSECS));

        $this->run_task();

        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
              WHERE userid = :userid
                AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype",
            ['userid' => $user->id, 'nudgetype' => 'welcome_back']
        );
        $this->assertEquals(0, $count);
    }

    /**
     * Test: task does not trigger nudges for teachers.
     */
    public function test_task_skips_teachers(): void {
        global $DB;
        $this->resetAfterTest();
        $this->set_semester_active();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_user();
        // Enrol as teacher (editingteacher role).
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->add_nudger_block($course->id);
        $this->setUser($teacher);

        $this->getDataGenerator()->create_module('resource', ['course' => $course->id, 'visible' => 1]);
        $this->set_user_last_access($teacher->id, $course->id, time() - (6 * DAYSECS));

        $this->run_task();

        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
              WHERE userid = :userid
                AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype",
            ['userid' => $teacher->id, 'nudgetype' => 'welcome_back']
        );
        $this->assertEquals(0, $count);
    }
}
