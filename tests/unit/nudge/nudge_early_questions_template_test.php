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
 * Unit tests for the early_questions nudge class - template data tests.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\early_questions;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the early_questions nudge class - template data tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\early_questions
 */
final class nudge_early_questions_template_test extends \advanced_testcase {
    /**
     * Test that advantages array has 3 items.
     *
     * @covers \block_nudger\nudge\early_questions::get_template_data
     */
    public function test_advantages_array(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create an early_questions nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = early_questions::get_template_data($nudgerecord);

        // Advantages should have 3 items.
        $this->assertIsArray($context['advantages']);
        $this->assertCount(3, $context['advantages']);
    }

    /**
     * Test that forum_url points to forum when forum exists.
     *
     * @covers \block_nudger\nudge\early_questions::get_template_data
     */
    public function test_forum_url_with_forum(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum in the course.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forumgenerator->create_instance(['course' => $course->id]);

        // Create an early_questions nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = early_questions::get_template_data($nudgerecord);

        // With a forum, should point to forum view.
        $this->assertStringContainsString('/mod/forum/view.php?id=', $context['forum_url']);
    }

    /**
     * Test that forum_url falls back to course page when no forum exists.
     *
     * @covers \block_nudger\nudge\early_questions::get_template_data
     */
    public function test_forum_url_fallback(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create an early_questions nudge (no forum in course).
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = early_questions::get_template_data($nudgerecord);

        // Without a forum, should fallback to course page.
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $context['forum_url']);
    }

    /**
     * Test that teacher_profile_url returns teacher profile when teacher exists.
     *
     * @covers \block_nudger\nudge\early_questions::get_template_data
     */
    public function test_teacher_profile_url(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $student = $generator->create_user();
        $teacher = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($student->id, $course->id, 'student');
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');

        $this->setUser($student);

        // Create an early_questions nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $student->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $student->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = early_questions::get_template_data($nudgerecord);

        // With a teacher, should point to teacher profile.
        $this->assertStringContainsString('/user/profile.php?id=' . $teacher->id, $context['teacher_profile_url']);
    }

    /**
     * Test that teacher_profile_url is empty when no teacher exists.
     *
     * @covers \block_nudger\nudge\early_questions::get_template_data
     */
    public function test_teacher_profile_url_empty_when_no_teacher(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create an early_questions nudge (no teacher in course).
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = early_questions::get_template_data($nudgerecord);

        // Without a teacher, should be empty.
        $this->assertEmpty($context['teacher_profile_url']);
    }

    /**
     * Test that has_teacher flag is correct.
     *
     * @covers \block_nudger\nudge\early_questions::get_template_data
     */
    public function test_has_teacher_flag(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $student = $generator->create_user();
        $teacher = $generator->create_user();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $generator->enrol_user($student->id, $course1->id, 'student');
        $generator->enrol_user($student->id, $course2->id, 'student');
        $generator->enrol_user($teacher->id, $course1->id, 'editingteacher');
        // No teacher in course2.

        $this->setUser($student);

        // Create nudge in course with teacher.
        $nudgeid1 = $DB->insert_record('block_nudger_nudges', [
            'userid' => $student->id,
            'courseid' => $course1->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $student->id,
        ]);

        // Create nudge in course without teacher.
        $nudgeid2 = $DB->insert_record('block_nudger_nudges', [
            'userid' => $student->id,
            'courseid' => $course2->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $student->id,
        ]);

        $nudgerecord1 = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid1]);
        $context1 = early_questions::get_template_data($nudgerecord1);

        $nudgerecord2 = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid2]);
        $context2 = early_questions::get_template_data($nudgerecord2);

        // Course with teacher should have has_teacher = true.
        $this->assertTrue($context1['has_teacher']);

        // Course without teacher should have has_teacher = false.
        $this->assertFalse($context2['has_teacher']);
    }

    /**
     * Test that infocontext_json is valid JSON.
     *
     * @covers \block_nudger\nudge\early_questions::get_template_data
     */
    public function test_infocontext_json_is_valid(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = early_questions::get_template_data($nudgerecord);

        // Verify JSON is valid and contains expected keys.
        $decoded = json_decode($context['infocontext_json'], true);
        $this->assertNotNull($decoded);
        $this->assertArrayHasKey('data_section', $decoded);
        $this->assertArrayHasKey('purpose_section', $decoded);
        $this->assertArrayHasKey('notice_section', $decoded);
    }
}
