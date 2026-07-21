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
 * Unit tests for the group_activity_reminder nudge class - template data tests.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\nudge\group_activity_reminder;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the group_activity_reminder nudge class - template data tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\group_activity_reminder
 */
final class group_activity_reminder_template_test extends \advanced_testcase {
    /**
     * Test that groupname is correctly fetched from database.
     *
     * @covers \block_nudger\nudge\group_activity_reminder::get_template_data
     */
    public function test_groupname_from_database(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Alpha Team']);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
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

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = group_activity_reminder::get_template_data($nudgerecord);

        $this->assertEquals('Alpha Team', $context['groupname']);
    }

    /**
     * Test that title contains group name.
     *
     * @covers \block_nudger\nudge\group_activity_reminder::get_template_data
     */
    public function test_title_contains_groupname(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Beta Squad']);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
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

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = group_activity_reminder::get_template_data($nudgerecord);

        $this->assertStringContainsString('Beta Squad', $context['title']);
    }

    /**
     * Test that checkin_questions array contains 3 questions.
     *
     * @covers \block_nudger\nudge\group_activity_reminder::get_template_data
     */
    public function test_checkin_questions_array(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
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

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = group_activity_reminder::get_template_data($nudgerecord);

        $this->assertArrayHasKey('checkin_questions', $context);
        $this->assertIsArray($context['checkin_questions']);
        $this->assertCount(3, $context['checkin_questions']);
    }

    /**
     * Test that forumurl points to forum when a forum exists in the course.
     *
     * @covers \block_nudger\nudge\group_activity_reminder::get_template_data
     */
    public function test_forumurl_with_forum(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // Create a forum in the course.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forumgenerator->create_instance(['course' => $course->id]);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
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

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = group_activity_reminder::get_template_data($nudgerecord);

        // With a forum, should point to forum view.
        $this->assertStringContainsString('/mod/forum/view.php?id=', $context['forumurl']);
    }

    /**
     * Test that forumurl falls back to course page when no forum exists.
     *
     * @covers \block_nudger\nudge\group_activity_reminder::get_template_data
     */
    public function test_forumurl_fallback_to_course(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        // No forum in course.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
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

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = group_activity_reminder::get_template_data($nudgerecord);

        // Without a forum, should fallback to course page.
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $context['forumurl']);
    }

    /**
     * Test that infocontext_json is valid JSON.
     *
     * @covers \block_nudger\nudge\group_activity_reminder::get_template_data
     */
    public function test_infocontext_json_is_valid(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        $this->setUser($user);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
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

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = group_activity_reminder::get_template_data($nudgerecord);

        // Verify JSON is valid and contains expected keys.
        $decoded = json_decode($context['infocontext_json'], true);
        $this->assertNotNull($decoded);
        $this->assertArrayHasKey('data_section', $decoded);
        $this->assertArrayHasKey('purpose_section', $decoded);
        $this->assertArrayHasKey('notice_section', $decoded);
    }
}
