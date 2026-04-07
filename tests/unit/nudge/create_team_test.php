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

/**
 * Unit tests for the create_team nudge class.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\create_team;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// Load the mock trigger class.
require_once(__DIR__ . '/../../fixtures/mock_create_team_trigger.php');
// phpcs:enable moodle.Files.MoodleInternal.MoodleInternalGlobalState

use block_nudger\tests\fixtures\mock_create_team_trigger;

/**
 * Unit tests for the create_team nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\create_team
 * @runTestsInSeparateProcesses
 */
final class create_team_test extends \advanced_testcase {
    /**
     * Test that get_priority returns HIGH priority (30).
     *
     * @covers \block_nudger\nudge\create_team::get_priority
     */
    public function test_get_priority_returns_high(): void {
        $priority = create_team::get_priority();

        $this->assertEquals(nudge::PRIORITY_HIGH, $priority);
        $this->assertEquals(30, $priority);
    }

    /**
     * Test that get_nudgetype returns correct type.
     *
     * @covers \block_nudger\nudge\create_team::get_nudgetype
     */
    public function test_get_nudgetype(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_create_team_trigger($user->id, $course->id, $group->id);
        $nudge = create_team::from_trigger($trigger);
        $nudge->write_to_db();

        global $DB;
        $record = $DB->get_record('block_nudger_nudges', ['userid' => $user->id], '*', MUST_EXIST);
        $this->assertEquals('create_team', $record->nudgetype);
    }

    /**
     * Test that from_trigger creates nudge correctly with groupid.
     *
     * @covers \block_nudger\nudge\create_team::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Test Group']);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        $trigger = new mock_create_team_trigger($user->id, $course->id, $group->id);
        $nudge = create_team::from_trigger($trigger);

        $this->assertInstanceOf(create_team::class, $nudge);

        // Persist and verify.
        $nudgeid = $nudge->write_to_db();
        $this->assertGreaterThan(0, $nudgeid);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals($user->id, $record->userid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals($group->id, $record->groupid);
        $this->assertEquals('create_team', $record->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $record->state);
    }

    /**
     * Test that is_cancelled always returns false for create_team.
     *
     * @covers \block_nudger\nudge\create_team::is_cancelled
     */
    public function test_is_cancelled_always_returns_false(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $this->setUser($user);

        $cancelled = create_team::is_cancelled();

        $this->assertFalse($cancelled);
    }

    /**
     * Test that get_info_context returns correct structure with 2 data items.
     *
     * @covers \block_nudger\nudge\create_team::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = create_team::get_info_context();

        $this->assertIsArray($context);
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Data section should have title and items.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
        $this->assertCount(2, $context['data_section']['items']); // 2 data items for create_team.

        // Purpose section should have title and content.
        $this->assertArrayHasKey('title', $context['purpose_section']);
        $this->assertArrayHasKey('content', $context['purpose_section']);

        // Notice section should have title and content.
        $this->assertArrayHasKey('title', $context['notice_section']);
        $this->assertArrayHasKey('content', $context['notice_section']);
    }

    /**
     * Test that get_template_data returns complete context including groupid, groupname, members.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_get_template_data_returns_complete_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Test Team']);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Create a create_team nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging(); // Clear expected debugging about missing user fields.

        // Verify required fields.
        $this->assertArrayHasKey('nudgeid', $context);
        $this->assertArrayHasKey('userid', $context);
        $this->assertArrayHasKey('nudgetype', $context);
        $this->assertArrayHasKey('groupid', $context);
        $this->assertArrayHasKey('groupname', $context);
        $this->assertArrayHasKey('members', $context);
        $this->assertArrayHasKey('icon', $context);
        $this->assertArrayHasKey('title', $context);
        $this->assertArrayHasKey('triggerdate', $context);
        $this->assertArrayHasKey('infocontext_json', $context);
        $this->assertArrayHasKey('success_text', $context);

        $this->assertEquals($nudgeid, $context['nudgeid']);
        $this->assertEquals($group->id, $context['groupid']);
        $this->assertEquals('Test Team', $context['groupname']);
        $this->assertEquals('create_team', $context['nudgetype']);
    }

    /**
     * Test that is_small_group flag is true for group with <= 6 members.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_template_data_is_small_group_true_for_small_group(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Small Group']);

        // Add exactly 6 members.
        $users = [];
        for ($i = 0; $i < 6; $i++) {
            $u = $generator->create_user();
            $generator->enrol_user($u->id, $course->id, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $u->id]);
            $users[] = $u;
        }

        $this->setUser($users[0]);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $users[0]->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging();

        $this->assertArrayHasKey('is_small_group', $context);
        $this->assertTrue($context['is_small_group']);
    }

    /**
     * Test that is_small_group flag is false for group with > 6 members.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_template_data_is_small_group_false_for_large_group(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Large Group']);

        // Add 7 members (> 6).
        $users = [];
        for ($i = 0; $i < 7; $i++) {
            $u = $generator->create_user();
            $generator->enrol_user($u->id, $course->id, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $u->id]);
            $users[] = $u;
        }

        $this->setUser($users[0]);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $users[0]->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging();

        $this->assertArrayHasKey('is_small_group', $context);
        $this->assertFalse($context['is_small_group']);
    }

    /**
     * Test that large group nudge has correct title and course url.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_template_data_large_group_has_info_title_and_course_url(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'ITD-HCD']);

        $users = [];
        for ($i = 0; $i < 7; $i++) {
            $u = $generator->create_user();
            $generator->enrol_user($u->id, $course->id, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $u->id]);
            $users[] = $u;
        }

        $this->setUser($users[0]);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $users[0]->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $users[0]->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging();

        $this->assertFalse($context['is_small_group']);
        $this->assertArrayHasKey('course_url', $context);
        $this->assertNotEmpty($context['course_url']);
        // Title should be the large-group info title, not the team agreement title.
        $this->assertNotEquals(get_string('create_team_title', 'block_nudger'), $context['title']);
    }

    /**
     * Test that members array has correct structure with fullname, firstname, initials, avatarurl.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_group_members_array(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user1 = $generator->create_user(['firstname' => 'Alice', 'lastname' => 'Smith']);
        $user2 = $generator->create_user(['firstname' => 'Bob', 'lastname' => 'Jones']);
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Test Team']);

        $generator->enrol_user($user1->id, $course->id, 'student');
        $generator->enrol_user($user2->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user1->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user2->id]);

        $this->setUser($user1);

        // Create a create_team nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging(); // Clear expected debugging about missing user fields.

        // Members should be an array with correct structure.
        $this->assertIsArray($context['members']);
        $this->assertGreaterThanOrEqual(2, count($context['members']));

        // Each member should have required fields.
        foreach ($context['members'] as $member) {
            $this->assertArrayHasKey('fullname', $member);
            $this->assertArrayHasKey('firstname', $member);
            $this->assertArrayHasKey('initials', $member);
            $this->assertArrayHasKey('avatarurl', $member);
        }

        // Check first member has valid initials (first letter of firstname).
        $firstmember = $context['members'][0];
        $this->assertNotEmpty($firstmember['initials']);
        $this->assertEquals(1, strlen($firstmember['initials']));
    }
}
