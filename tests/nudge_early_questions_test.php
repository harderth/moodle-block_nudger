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
 * Unit tests for the early_questions nudge class.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

namespace block_nudger;

use block_nudger\nudge\early_questions;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

/**
 * Mock trigger class for testing from_trigger method.
 *
 * @package    block_nudger
 */
class mock_early_questions_trigger extends trigger {
    /**
     * User ID for this trigger.
     *
     * @var int
     */
    protected int $userid;

    /**
     * Constructor.
     *
     * @param int $userid
     * @param int $courseid
     */
    public function __construct(int $userid, int $courseid) {
        $this->userid = $userid;
        $this->courseid = $courseid;
    }

    /**
     * Get the user ID.
     *
     * @return int
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * Check if trigger conditions are met (always true for mock).
     *
     * @return bool
     */
    public function check(): bool {
        return true;
    }

    /**
     * Trigger the nudge (not implemented for mock).
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        return false;
    }
}

/**
 * Unit tests for the early_questions nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\early_questions
 */
final class nudge_early_questions_test extends \advanced_testcase {
    /**
     * Test that get_priority returns PRIORITY_NORMAL.
     *
     * @covers \block_nudger\nudge\early_questions::get_priority
     */
    public function test_get_priority_returns_normal(): void {
        $priority = early_questions::get_priority();

        $this->assertEquals(nudge::PRIORITY_NORMAL, $priority);
        $this->assertEquals(50, $priority);
    }

    /**
     * Test that get_nudgetype returns correct type.
     *
     * @covers \block_nudger\nudge\early_questions::get_nudgetype
     */
    public function test_get_nudgetype(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_early_questions_trigger($user->id, $course->id);
        $nudge = early_questions::from_trigger($trigger);

        // Use reflection to access protected method.
        $reflection = new \ReflectionClass(early_questions::class);
        $method = $reflection->getMethod('get_nudgetype');
        $method->setAccessible(true);

        $type = $method->invoke(null);
        $this->assertEquals('early_questions', $type);
    }

    /**
     * Test that from_trigger creates nudge correctly.
     *
     * @covers \block_nudger\nudge\early_questions::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_early_questions_trigger($user->id, $course->id);
        $nudge = early_questions::from_trigger($trigger);

        $this->assertInstanceOf(early_questions::class, $nudge);

        // Persist and verify.
        $nudgeid = $nudge->write_to_db();
        $this->assertGreaterThan(0, $nudgeid);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals($user->id, $record->userid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals('early_questions', $record->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $record->state);
    }

    /**
     * Test that from_trigger stores week in checkeditems.
     *
     * @covers \block_nudger\nudge\early_questions::from_trigger
     */
    public function test_from_trigger_stores_week_in_checkeditems(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_early_questions_trigger($user->id, $course->id);
        $nudge = early_questions::from_trigger($trigger);

        // Persist and verify checkeditems.
        $nudgeid = $nudge->write_to_db();
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        $this->assertNotEmpty($record->checkeditems);
        $checkeditems = json_decode($record->checkeditems, true);
        $this->assertIsArray($checkeditems);
        $this->assertArrayHasKey('week', $checkeditems);
        $this->assertIsInt($checkeditems['week']);
    }

    /**
     * Test that is_cancelled returns false initially.
     *
     * @covers \block_nudger\nudge\early_questions::is_cancelled
     */
    public function test_is_cancelled_returns_false_initially(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $this->setUser($user);

        $cancelled = early_questions::is_cancelled();

        $this->assertFalse($cancelled);
    }

    /**
     * Test that is_cancelled returns true after MAX_TRIGGERED (2) triggers per semester.
     *
     * @covers \block_nudger\nudge\early_questions::is_cancelled
     */
    public function test_is_cancelled_after_two_triggers(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->setUser($user);

        // Insert 2 trigger log entries (MAX_TRIGGERED = 2).
        for ($i = 0; $i < 2; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\block_nudger\event\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => $i + 1,
                'crud' => 'c',
                'edulevel' => 0,
                'contextid' => 1,
                'contextlevel' => 50,
                'contextinstanceid' => $course->id,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => json_encode(['nudgetype' => 'early_questions']),
                'timecreated' => time() - DAYSECS,
                'origin' => 'cli',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ]);
        }

        $cancelled = early_questions::is_cancelled();

        $this->assertTrue($cancelled);
    }

    /**
     * Test that get_info_context returns correct structure.
     *
     * @covers \block_nudger\nudge\early_questions::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = early_questions::get_info_context();

        $this->assertIsArray($context);
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Data section should have title and items.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
        $this->assertCount(2, $context['data_section']['items']); // 2 data items.

        // Purpose section should have title and content.
        $this->assertArrayHasKey('title', $context['purpose_section']);
        $this->assertArrayHasKey('content', $context['purpose_section']);

        // Notice section should have title and content.
        $this->assertArrayHasKey('title', $context['notice_section']);
        $this->assertArrayHasKey('content', $context['notice_section']);
    }

    /**
     * Test that get_template_data returns complete context.
     *
     * @covers \block_nudger\nudge\early_questions::get_template_data
     */
    public function test_get_template_data_returns_complete_context(): void {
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
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = early_questions::get_template_data($nudgerecord);

        // Verify required fields.
        $this->assertArrayHasKey('nudgeid', $context);
        $this->assertArrayHasKey('courseid', $context);
        $this->assertArrayHasKey('userid', $context);
        $this->assertArrayHasKey('nudgetype', $context);
        $this->assertArrayHasKey('icon', $context);
        $this->assertArrayHasKey('title', $context);
        $this->assertArrayHasKey('triggerdate', $context);
        $this->assertArrayHasKey('info_text', $context);
        $this->assertArrayHasKey('intro_text', $context);
        $this->assertArrayHasKey('advantages_title', $context);
        $this->assertArrayHasKey('advantages', $context);
        $this->assertArrayHasKey('motivation', $context);
        $this->assertArrayHasKey('forum_url', $context);
        $this->assertArrayHasKey('teacher_profile_url', $context);
        $this->assertArrayHasKey('has_teacher', $context);
        $this->assertArrayHasKey('infocontext_json', $context);

        $this->assertEquals($nudgeid, $context['nudgeid']);
        $this->assertEquals($course->id, $context['courseid']);
        $this->assertEquals('early_questions', $context['nudgetype']);
    }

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
