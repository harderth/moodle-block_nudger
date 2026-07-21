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

/**
 * Unit tests for the group_member_added trigger class — check() behavior.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\group_member_added
 */
final class group_member_added_check_test extends \advanced_testcase {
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
     * Test that check() returns false when the group is too large.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_returns_false_for_large_group(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);

        $users = [];
        for ($i = 0; $i < 7; $i++) {
            $users[] = $generator->create_user();
        }

        foreach ($users as $user) {
            $this->add_group_member_silent($group->id, $user->id);
        }

        $trigger = new group_member_added($group->id, $users[0]->id, $course->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() prefers a small group over a large one for the same user.
     *
     * @covers \block_nudger\trigger\group_member_added::check
     */
    public function test_check_prefers_small_group_when_user_has_multiple_groups(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $largegroup = $generator->create_group(['courseid' => $course->id]);
        $smallgroup = $generator->create_group(['courseid' => $course->id]);

        $this->add_group_member_silent($largegroup->id, $user->id);
        for ($i = 0; $i < 6; $i++) {
            $member = $generator->create_user();
            $this->add_group_member_silent($largegroup->id, $member->id);
        }

        // Add the preferred small-group membership after the large one.
        $this->add_group_member_silent($smallgroup->id, $user->id);

        $largetrigger = new group_member_added($largegroup->id, $user->id, $course->id);
        $smalltrigger = new group_member_added($smallgroup->id, $user->id, $course->id);

        $this->assertFalse($largetrigger->check());
        $this->assertTrue($smalltrigger->check());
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
}
