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

defined('MOODLE_INTERNAL') || die();

/**
 * Unit tests for the group_inactivity trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\group_inactivity
 */
final class trigger_group_inactivity_test extends \advanced_testcase {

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

    /**
     * Test that check() returns false when user has snoozed.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_false_when_user_snoozed(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        // Create nudge with active snooze.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'group_activity_reminder',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'group_inactivity',
            'checkeditems' => json_encode(['snooze_until' => time() + DAYSECS]), // Snoozed until tomorrow.
            'timecreated' => time() - DAYSECS,
            'timemodified' => time() - DAYSECS,
            'usermodified' => $user->id,
        ]);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true when snooze has expired.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_check_returns_true_when_snooze_expired(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        // Create nudge with expired snooze.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'group_activity_reminder',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'group_inactivity',
            'checkeditems' => json_encode(['snooze_until' => time() - DAYSECS]), // Expired yesterday.
            'timecreated' => time() - (3 * DAYSECS),
            'timemodified' => time() - (3 * DAYSECS),
            'usermodified' => $user->id,
        ]);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that get_groupid() returns the correct group ID.
     *
     * @covers \block_nudger\trigger\group_inactivity::get_groupid
     */
    public function test_get_groupid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);

        $this->assertEquals($group->id, $trigger->get_groupid());
    }

    /**
     * Test that get_userid() returns the correct user ID.
     *
     * @covers \block_nudger\trigger\group_inactivity::get_userid
     */
    public function test_get_userid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);

        $this->assertEquals($user->id, $trigger->get_userid());
    }

    /**
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\group_inactivity::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test that get_triggertype() returns the correct type name.
     *
     * @covers \block_nudger\trigger\group_inactivity::get_triggertype
     */
    public function test_get_triggertype(): void {
        $this->assertEquals('group_inactivity', group_inactivity::get_triggertype());
    }

    /**
     * Test that trigger_nudge() creates a nudge in the database.
     *
     * @covers \block_nudger\trigger\group_inactivity::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);

        // Ensure no nudge exists yet.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND groupid = :groupid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'groupid' => $group->id,
            'nudgetype' => 'group_activity_reminder',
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
            'groupid' => $group->id,
            'nudgetype' => 'group_activity_reminder',
        ]);
        $this->assertEquals(1, $countafter);

        // Check nudge data.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals($group->id, $nudge->groupid);
        $this->assertEquals('group_activity_reminder', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\group_inactivity::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        $trigger = new group_inactivity($group->id, $user->id, $course->id);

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
     * Test that nudges from different groups are isolated.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
     */
    public function test_nudges_are_group_isolated(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group1->id, 'userid' => $user->id]);
        $generator->create_group_member(['groupid' => $group2->id, 'userid' => $user->id]);

        // Create an active nudge for group1.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $group1->id,
            'nudgetype' => 'group_activity_reminder',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'group_inactivity',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Check for group1 should return false (active nudge exists).
        $trigger1 = new group_inactivity($group1->id, $user->id, $course->id);
        $this->assertFalse($trigger1->check());

        // Check for group2 should return true (no active nudge for this group).
        $trigger2 = new group_inactivity($group2->id, $user->id, $course->id);
        $this->assertTrue($trigger2->check());
    }

    /**
     * Test that nudges from different users are isolated.
     *
     * @covers \block_nudger\trigger\group_inactivity::check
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

        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user1->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user2->id]);

        // Create an active nudge for user1.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'group_activity_reminder',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'group_inactivity',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        // Check for user1 should return false (active nudge exists).
        $trigger1 = new group_inactivity($group->id, $user1->id, $course->id);
        $this->assertFalse($trigger1->check());

        // Check for user2 should return true (no active nudge for this user).
        $trigger2 = new group_inactivity($group->id, $user2->id, $course->id);
        $this->assertTrue($trigger2->check());
    }
}
