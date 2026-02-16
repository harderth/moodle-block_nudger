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
use block_nudger\trigger\group_inactivity;

/**
 * Unit tests for the group_inactivity trigger class - check() behavior.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\group_inactivity
 */
final class group_inactivity_check_test extends \advanced_testcase {
    /**
     * Test that check() returns false with invalid group ID.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_false_for_invalid_groupid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Trigger with invalid groupid (0).
        $trigger = new group_inactivity(0, $user->id, $course->id);
        $this->assertFalse($trigger->check());

        // Trigger with negative groupid.
        $trigger = new group_inactivity(-1, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false with invalid user ID.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_false_for_invalid_userid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Trigger with invalid userid (0).
        $trigger = new group_inactivity($group->id, 0, $course->id);
        $this->assertFalse($trigger->check());

        // Trigger with negative userid.
        $trigger = new group_inactivity($group->id, -1, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false with invalid course ID.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_false_for_invalid_courseid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Trigger with invalid courseid (0).
        $trigger = new group_inactivity($group->id, $user->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger with negative courseid.
        $trigger = new group_inactivity($group->id, $user->id, -1);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when group does not exist.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_false_when_group_not_exists(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Use a non-existent group ID.
        $trigger = new group_inactivity(999999, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when group belongs to different course.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_false_when_group_in_different_course(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $generator->enrol_user($user->id, $course1->id, 'student');
        $generator->enrol_user($user->id, $course2->id, 'student');

        // Create group in course1.
        $group = $generator->create_group(['courseid' => $course1->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        // Try to trigger with course2 (mismatch).
        $trigger = new group_inactivity($group->id, $user->id, $course2->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user is not a group member.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_false_when_user_not_member(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create group without adding user.
        $group = $generator->create_group(['courseid' => $course->id]);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when an active nudge exists.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        // Create an active group_activity_reminder nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'group_activity_reminder',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'group_inactivity',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when group has recent activity.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_false_when_group_has_recent_activity(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        // Create recent activity (3 days ago - within 7 day threshold).
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_forum\event\post_created',
            'component' => 'mod_forum',
            'action' => 'created',
            'target' => 'post',
            'objecttable' => 'forum_posts',
            'objectid' => 1,
            'crud' => 'c',
            'edulevel' => 2,
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'userid' => $user->id,
            'courseid' => $course->id,
            'relateduserid' => null,
            'anonymous' => 0,
            'other' => null,
            'timecreated' => time() - (3 * DAYSECS), // 3 days ago.
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'realuserid' => null,
        ]);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true when group is inactive for > 7 days.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_true_when_group_inactive(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        // No activity in logstore = inactive.
        $trigger = new group_inactivity($group->id, $user->id, $course->id);
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that check() returns true when activity is older than 7 days.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_true_when_activity_older_than_7_days(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        // Create old activity (10 days ago - outside 7 day threshold).
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_forum\event\post_created',
            'component' => 'mod_forum',
            'action' => 'created',
            'target' => 'post',
            'objecttable' => 'forum_posts',
            'objectid' => 1,
            'crud' => 'c',
            'edulevel' => 2,
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'userid' => $user->id,
            'courseid' => $course->id,
            'relateduserid' => null,
            'anonymous' => 0,
            'other' => null,
            'timecreated' => time() - (10 * DAYSECS), // 10 days ago.
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'realuserid' => null,
        ]);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);
        $this->assertTrue($trigger->check());
    }
}
