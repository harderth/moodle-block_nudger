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

use block_nudger\external\read_nudge;
use block_nudger\nudge\nudge;
use block_nudger\task\cleanup_expired_nudges;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for nudge expiry behavior across read_nudge and cleanup task.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\read_nudge
 * @covers     \block_nudger\task\cleanup_expired_nudges
 * @runTestsInSeparateProcesses
 */
final class nudge_expiry_behavior_test extends \advanced_testcase {
    /**
     * Helper to create a user enrolled in a course with the readnudge capability.
     *
     * @return array{user: \stdClass, course: \stdClass}
     */
    private function create_enrolled_user_with_capability(): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:readnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        return ['user' => $user, 'course' => $course];
    }

    /**
     * Helper to insert a nudge record directly into the database.
     *
     * @param int $userid
     * @param int $courseid
     * @param string $nudgetype
     * @param int|null $dateexpires Timestamp or null for no expiry.
     * @param int $state
     * @return int The inserted record id.
     */
    private function insert_nudge(
        int $userid,
        int $courseid,
        string $nudgetype = 'exam_prep_activate',
        ?int $dateexpires = null,
        int $state = nudge::STATE_ACTIVE
    ): int {
        global $DB;

        $record = [
            'userid' => $userid,
            'courseid' => $courseid,
            'nudgetype' => $nudgetype,
            'state' => $state,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $userid,
        ];

        if ($dateexpires !== null) {
            $record['dateexpires'] = $dateexpires;
        }

        return $DB->insert_record('block_nudger_nudges', $record);
    }

    /**
     * Test that an expired nudge is not returned by read_nudge.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_expired_nudge_not_returned_by_read_nudge(): void {
        $this->resetAfterTest(true);

        ['user' => $user, 'course' => $course] = $this->create_enrolled_user_with_capability();
        $this->setUser($user);

        // Create a nudge that expired 1 hour ago.
        $this->insert_nudge($user->id, $course->id, 'exam_prep_activate', time() - HOURSECS);

        // Execute webservice.
        $this->resetDebugging();
        $result = read_nudge::execute(10, $course->id);
        $this->resetDebugging();
        $nudges = json_decode($result, true);

        // The expired nudge must not appear in the results.
        $this->assertIsArray($nudges);
        $this->assertCount(0, $nudges);
    }

    /**
     * Test that an active nudge with a future expiry date is returned by read_nudge.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_active_nudge_with_future_expiry_returned(): void {
        $this->resetAfterTest(true);

        ['user' => $user, 'course' => $course] = $this->create_enrolled_user_with_capability();
        $this->setUser($user);

        // Create a nudge that expires tomorrow.
        $this->insert_nudge($user->id, $course->id, 'exam_prep_activate', time() + DAYSECS);

        // Execute webservice.
        $this->resetDebugging();
        $result = read_nudge::execute(10, $course->id);
        $this->resetDebugging();
        $nudges = json_decode($result, true);

        // The nudge with future expiry must be returned.
        $this->assertIsArray($nudges);
        $this->assertCount(1, $nudges);
        $this->assertEquals('exam_prep_activate', $nudges[0]['nudgetype']);
    }

    /**
     * Test that a nudge without an expiry date (dateexpires = null) is returned by read_nudge.
     *
     * @covers \block_nudger\external\read_nudge::execute
     */
    public function test_nudge_without_expiry_returned(): void {
        $this->resetAfterTest(true);

        ['user' => $user, 'course' => $course] = $this->create_enrolled_user_with_capability();
        $this->setUser($user);

        // Create a nudge with no expiry (like create_team).
        $this->insert_nudge($user->id, $course->id, 'exam_prep_activate', null);

        // Execute webservice.
        $this->resetDebugging();
        $result = read_nudge::execute(10, $course->id);
        $this->resetDebugging();
        $nudges = json_decode($result, true);

        // The nudge with no expiry must be returned.
        $this->assertIsArray($nudges);
        $this->assertCount(1, $nudges);
        $this->assertEquals('exam_prep_activate', $nudges[0]['nudgetype']);
    }

    /**
     * Test that the cleanup task deactivates expired nudges.
     *
     * @covers \block_nudger\task\cleanup_expired_nudges::execute
     */
    public function test_cleanup_task_deactivates_expired_nudges(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active nudge that expired 1 hour ago.
        $nudgeid = $this->insert_nudge(
            $user->id,
            $course->id,
            'exam_prep_activate',
            time() - HOURSECS,
            nudge::STATE_ACTIVE
        );

        // Verify the nudge is still active before running the task.
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, (int)$record->state);

        // Run the cleanup task (mtrace output expected).
        $task = new cleanup_expired_nudges();
        $this->expectOutputRegex('/Cleaned up/');
        $task->execute();

        // Verify the nudge state has been set to INACTIVE.
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, (int)$record->state);
    }

    /**
     * Test that the cleanup task ignores nudges that have not yet expired.
     *
     * @covers \block_nudger\task\cleanup_expired_nudges::execute
     */
    public function test_cleanup_task_ignores_unexpired_nudges(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active nudge that expires tomorrow.
        $nudgeid = $this->insert_nudge(
            $user->id,
            $course->id,
            'exam_prep_activate',
            time() + DAYSECS,
            nudge::STATE_ACTIVE
        );

        // Verify the nudge is active before running the task.
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, (int)$record->state);

        // Run the cleanup task (mtrace output expected).
        $task = new cleanup_expired_nudges();
        $this->expectOutputRegex('/No expired nudges/');
        $task->execute();

        // Verify the nudge state is still ACTIVE.
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, (int)$record->state);
    }
}
