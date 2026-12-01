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
use block_nudger\task\cleanup_expired_nudges;

/**
 * Unit tests for the cleanup_expired_nudges scheduled task.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\task\cleanup_expired_nudges
 */
final class cleanup_expired_nudges_test extends \advanced_testcase {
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
