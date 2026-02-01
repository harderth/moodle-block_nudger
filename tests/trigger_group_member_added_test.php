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
use block_nudger\trigger\group_member_added;

defined('MOODLE_INTERNAL') || die();

/**
 * Unit tests for the group_member_added trigger class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\group_member_added
 */
final class trigger_group_member_added_test extends \advanced_testcase {

    /**
     * Add a user to a group without triggering the event observer.
     *
     * This bypasses the event system to avoid the observer creating nudges automatically.
     *
     * @param int $groupid The group ID
     * @param int $userid The user ID
     * @return void
     */
    private function add_group_member_silent(int $groupid, int $userid): void {
        global $DB;
        $record = new \stdClass();
        $record->groupid = $groupid;
        $record->userid = $userid;
        $record->timeadded = time();
        $record->component = '';
        $record->itemid = 0;
        $DB->insert_record('groups_members', $record);
    }

    /**
     * Test that check() returns false for invalid groupid (0).
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_false_for_invalid_groupid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Trigger with invalid groupid (0).
        $trigger = new group_member_added(0, $user->id, $course->id);
        $this->assertFalse($trigger->check());

        // Trigger with negative groupid.
        $trigger = new group_member_added(-1, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false for invalid userid (0).
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_false_for_invalid_userid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Trigger with invalid userid (0).
        $trigger = new group_member_added($group->id, 0, $course->id);
        $this->assertFalse($trigger->check());

        // Trigger with negative userid.
        $trigger = new group_member_added($group->id, -1, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false for invalid courseid (0).
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_false_for_invalid_courseid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Trigger with invalid courseid (0).
        $trigger = new group_member_added($group->id, $user->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger with negative courseid.
        $trigger = new group_member_added($group->id, $user->id, -1);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when group does not exist.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_false_when_group_not_exists(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Trigger with non-existent group id.
        $nonexistentgroupid = 999999;
        $trigger = new group_member_added($nonexistentgroupid, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when group belongs to a different course.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_false_when_group_in_different_course(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();

        // Create group in course A.
        $group = $generator->create_group(['courseid' => $coursea->id]);

        // Add user to the group silently.
        $this->add_group_member_silent($group->id, $user->id);

        // Trigger with course B (different from group's course).
        $trigger = new group_member_added($group->id, $user->id, $courseb->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user is not a member of the group.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_false_when_user_not_member(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // User is not added to the group.
        $trigger = new group_member_added($group->id, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when a create_team nudge already exists for this user/group.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_false_when_create_team_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Add user to the group silently.
        $this->add_group_member_silent($group->id, $user->id);

        // Create existing create_team nudge for this user/group.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'group_member_added',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new group_member_added($group->id, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when a team agreement already exists for this user/group.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_false_when_team_agreement_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Add user to the group silently.
        $this->add_group_member_silent($group->id, $user->id);

        // Create existing team agreement for this user/group.
        $DB->insert_record('block_nudger_team_agreements', [
            'userid' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'goal' => 'Test goal',
            'responsibilities' => 'Test responsibilities',
            'nextmeeting' => '',
            'status' => 'saved',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $trigger = new group_member_added($group->id, $user->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns true for a valid new group member with no existing nudge or agreement.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_true_for_valid_new_member(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Add user to the group silently to avoid event observer.
        $this->add_group_member_silent($group->id, $user->id);

        $trigger = new group_member_added($group->id, $user->id, $course->id);
        $this->assertTrue($trigger->check());
    }

    /**
     * Test that get_triggertype() returns 'group_member_added'.
     *
     * @covers \block_nudger\trigger\group_member_added::get_triggertype
     */
    public function test_get_triggertype(): void {
        $this->assertEquals('group_member_added', group_member_added::get_triggertype());
    }

    /**
     * Test that get_groupid() returns the correct group ID.
     *
     * @covers \block_nudger\trigger\group_member_added::get_groupid
     */
    public function test_get_groupid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        $trigger = new group_member_added($group->id, $user->id, $course->id);

        $this->assertEquals($group->id, $trigger->get_groupid());
    }

    /**
     * Test that trigger_nudge() creates a create_team nudge in the database.
     *
     * @covers \block_nudger\trigger\group_member_added::trigger_nudge
     */
    public function test_trigger_nudge_creates_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Add user to the group silently.
        $this->add_group_member_silent($group->id, $user->id);

        $this->setUser($user);

        $trigger = new group_member_added($group->id, $user->id, $course->id);

        // Ensure no nudge exists yet.
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND groupid = :groupid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $countbefore = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
        ]);
        $this->assertEquals(0, $countbefore);

        // Create nudge via trigger_nudge().
        $nudgeid = $trigger->trigger_nudge();

        // Verify a nudge was created.
        $this->assertNotFalse($nudgeid);
        $this->assertIsInt($nudgeid);

        // Verify exactly one nudge exists.
        $countafter = $DB->count_records_sql($sql, [
            'userid' => $user->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
        ]);
        $this->assertEquals(1, $countafter);

        // Verify nudge data.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($nudge);
        $this->assertEquals($user->id, $nudge->userid);
        $this->assertEquals($course->id, $nudge->courseid);
        $this->assertEquals($group->id, $nudge->groupid);
        $this->assertEquals('create_team', $nudge->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
        $this->assertEquals('group_member_added', $nudge->triggerinfo);
    }

    /**
     * Test that trigger_nudge() fires a nudge_triggered event.
     *
     * @covers \block_nudger\trigger\group_member_added::trigger_nudge
     */
    public function test_trigger_nudge_fires_event(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Add user to the group silently.
        $this->add_group_member_silent($group->id, $user->id);

        $this->setUser($user);

        $trigger = new group_member_added($group->id, $user->id, $course->id);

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
     * Test that get_courseid() returns the correct course ID.
     *
     * @covers \block_nudger\trigger\group_member_added::get_courseid
     */
    public function test_get_courseid_returns_correct_id(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        $trigger = new group_member_added($group->id, $user->id, $course->id);

        $this->assertEquals($course->id, $trigger->get_courseid());
    }

    /**
     * Test check() with different user having agreement.
     *
     * User A has team agreement, User B should still be able to trigger.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_not_affected_by_other_users_agreement(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $usera = $generator->create_user();
        $userb = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        // Add users to the group silently.
        $this->add_group_member_silent($group->id, $usera->id);
        $this->add_group_member_silent($group->id, $userb->id);

        // User A has team agreement.
        $DB->insert_record('block_nudger_team_agreements', [
            'userid' => $usera->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'goal' => 'Test goal',
            'responsibilities' => 'Test responsibilities',
            'nextmeeting' => '',
            'status' => 'saved',
            'usermodified' => $usera->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Trigger for User A should return false (has agreement).
        $triggera = new group_member_added($group->id, $usera->id, $course->id);
        $this->assertFalse($triggera->check());

        // Trigger for User B should return true (no agreement).
        $triggerb = new group_member_added($group->id, $userb->id, $course->id);
        $this->assertTrue($triggerb->check());
    }

    /**
     * Test check() considers only nudges for the same group.
     *
     * Nudge in Group A should not affect trigger for Group B.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_not_affected_by_other_group_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $groupa = $generator->create_group(['courseid' => $course->id]);
        $groupb = $generator->create_group(['courseid' => $course->id]);

        // Add user to both groups silently.
        $this->add_group_member_silent($groupa->id, $user->id);
        $this->add_group_member_silent($groupb->id, $user->id);

        // Create nudge for Group A.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $groupa->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'group_member_added',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Trigger for Group A should return false (nudge exists).
        $triggera = new group_member_added($groupa->id, $user->id, $course->id);
        $this->assertFalse($triggera->check());

        // Trigger for Group B should return true (no nudge for this group).
        $triggerb = new group_member_added($groupb->id, $user->id, $course->id);
        $this->assertTrue($triggerb->check());
    }
}
