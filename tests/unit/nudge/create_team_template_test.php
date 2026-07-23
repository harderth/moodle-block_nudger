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
 * Unit tests for the create_team nudge class - template data tests.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\create_team;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the create_team nudge class - template data tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\create_team
 * @runTestsInSeparateProcesses
 */
final class create_team_template_test extends \advanced_testcase {
    /**
     * Test moremembercount calculation when more than MAX_AVATARS members.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_moremembercount_calculation(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Large Team']);

        // Create 5 users (more than MAX_AVATARS = 3).
        $users = [];
        for ($i = 0; $i < 5; $i++) {
            $users[$i] = $generator->create_user(['firstname' => 'User' . $i, 'lastname' => 'Test']);
            $generator->enrol_user($users[$i]->id, $course->id, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $users[$i]->id]);
        }

        $this->setUser($users[0]);

        // Create a create_team nudge.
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
        $this->resetDebugging(); // Clear expected debugging about missing user fields.

        // With 5 members and MAX_AVATARS = 3, moremembercount should be 2.
        $this->assertEquals(5, $context['totalmembercount']);
        $this->assertCount(3, $context['members']);
        $this->assertEquals(2, $context['moremembercount']);
        $this->assertTrue($context['hasmoremembercount']);
    }

    /**
     * Test team agreement fields (notes, next_meeting) from agreement.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_team_agreement_fields(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Agreement Team']);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Create team agreement.
        $DB->insert_record('block_nudger_team_agreements', [
            'groupid' => $group->id,
            'courseid' => $course->id,
            'last_edited_by' => $user->id,
            'notes' => 'Complete project successfully',
            'nextmeeting' => '2026-03-15 14:00',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Create a create_team nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging(); // Clear expected debugging about missing user fields.

        // Verify agreement fields are included.
        $this->assertArrayHasKey('notes', $context);
        $this->assertArrayHasKey('next_meeting_value', $context);
        $this->assertArrayHasKey('next_meeting_display', $context);
        $this->assertArrayHasKey('visible_hint', $context);

        $this->assertEquals('Complete project successfully', $context['notes']);
    }

    /**
     * Test next meeting normalization for datetime strings.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_next_meeting_normalization(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Meeting Team']);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Create team agreement with specific meeting time.
        $DB->insert_record('block_nudger_team_agreements', [
            'groupid' => $group->id,
            'courseid' => $course->id,
            'last_edited_by' => $user->id,
            'notes' => 'Test notes',
            'nextmeeting' => '2026-03-20 10:30',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Create a create_team nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging(); // Clear expected debugging about missing user fields.

        // Next_meeting_value should be in ISO format for input.
        $this->assertNotEmpty($context['next_meeting_value']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $context['next_meeting_value']);

        // Next_meeting_display should contain weekday and localized 'o'clock'.
        $this->assertNotEmpty($context['next_meeting_display']);
        $this->assertStringContainsString('o\'clock', $context['next_meeting_display']);
    }

    /**
     * Test next meeting suggestion returns suggestion for next week.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_next_meeting_suggestion(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Suggestion Team']);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Create a create_team nudge (no agreement).
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'create_team',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging(); // Clear expected debugging about missing user fields.

        // Next_meeting_suggestion should be set and contain localized 'o'clock'.
        $this->assertArrayHasKey('next_meeting_suggestion', $context);
        $this->assertNotEmpty($context['next_meeting_suggestion']);
        $this->assertStringContainsString('o\'clock', $context['next_meeting_suggestion']);
    }

    /**
     * Test success_text contains group name.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_success_text_contains_groupname(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Success Team']);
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
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging(); // Clear expected debugging about missing user fields.

        // Success_text should contain the group name.
        $this->assertArrayHasKey('success_text', $context);
        $this->assertStringContainsString('Success Team', $context['success_text']);
    }

    /**
     * Test that infocontext_json is valid JSON.
     *
     * @covers \block_nudger\nudge\create_team::get_template_data
     */
    public function test_infocontext_json_is_valid(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'JSON Team']);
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
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = create_team::get_template_data($nudgerecord);
        $this->resetDebugging(); // Clear expected debugging about missing user fields.

        // Verify JSON is valid and contains expected keys.
        $decoded = json_decode($context['infocontext_json'], true);
        $this->assertNotNull($decoded);
        $this->assertArrayHasKey('data_section', $decoded);
        $this->assertArrayHasKey('purpose_section', $decoded);
        $this->assertArrayHasKey('notice_section', $decoded);
    }
}
