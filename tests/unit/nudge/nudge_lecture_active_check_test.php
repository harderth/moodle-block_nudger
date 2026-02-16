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
 * Unit tests for the lecture_active nudge class - check and creation tests.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\lecture_active;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// Load the mock trigger class.
require_once(__DIR__ . '/../../fixtures/mock_lecture_active_trigger.php');
// phpcs:enable moodle.Files.MoodleInternal.MoodleInternalGlobalState

use block_nudger\tests\fixtures\mock_lecture_active_trigger;

/**
 * Unit tests for the lecture_active nudge class - check and creation tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\lecture_active
 */
final class nudge_lecture_active_check_test extends \advanced_testcase {
    /**
     * Test that get_priority returns NORMAL priority (20).
     *
     * @covers \block_nudger\nudge\lecture_active::get_priority
     */
    public function test_get_priority_returns_normal(): void {
        $priority = lecture_active::get_priority();

        $this->assertEquals(nudge::PRIORITY_NORMAL, $priority);
        $this->assertEquals(50, $priority);
    }

    /**
     * Test that get_nudgetype returns correct type.
     *
     * @covers \block_nudger\nudge\lecture_active::get_nudgetype
     */
    public function test_get_nudgetype(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_lecture_active_trigger($user->id, $course->id);
        $nudge = lecture_active::from_trigger($trigger);

        // Use reflection to access protected method.
        $reflection = new \ReflectionClass($nudge);
        $method = $reflection->getMethod('get_nudgetype');
        $method->setAccessible(true);

        $type = $method->invoke(null);
        $this->assertEquals('lecture_active', $type);
    }

    /**
     * Test that from_trigger creates nudge correctly.
     *
     * @covers \block_nudger\nudge\lecture_active::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_lecture_active_trigger($user->id, $course->id);
        $nudge = lecture_active::from_trigger($trigger);

        $this->assertInstanceOf(lecture_active::class, $nudge);

        // Persist and verify.
        $nudgeid = $nudge->write_to_db();
        $this->assertGreaterThan(0, $nudgeid);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals($user->id, $record->userid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals('lecture_active', $record->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $record->state);
    }

    /**
     * Test that from_trigger sets 24h expiry.
     *
     * @covers \block_nudger\nudge\lecture_active::from_trigger
     */
    public function test_from_trigger_sets_24h_expiry(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $beforetime = time();
        $trigger = new mock_lecture_active_trigger($user->id, $course->id);
        $nudge = lecture_active::from_trigger($trigger);
        $nudgeid = $nudge->write_to_db();
        $aftertime = time();

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        // Dateexpires should be approximately now + 24 hours.
        $expected24h = 24 * HOURSECS;
        $this->assertGreaterThanOrEqual($beforetime + $expected24h, $record->dateexpires);
        $this->assertLessThanOrEqual($aftertime + $expected24h, $record->dateexpires);
    }

    /**
     * Test that from_trigger stores teacher data in checkeditems.
     *
     * @covers \block_nudger\nudge\lecture_active::from_trigger
     */
    public function test_from_trigger_stores_teacher_data(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $teacherdata = [
            'teachername' => 'Prof. Test',
            'postcreated' => time() - HOURSECS,
            'discussionid' => 123,
            'forumid' => 456,
        ];

        $trigger = new mock_lecture_active_trigger($user->id, $course->id, $teacherdata);
        $nudge = lecture_active::from_trigger($trigger);
        $nudgeid = $nudge->write_to_db();

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $storeddata = json_decode($record->checkeditems, true);

        $this->assertEquals('Prof. Test', $storeddata['teachername']);
        $this->assertEquals(123, $storeddata['discussionid']);
        $this->assertEquals(456, $storeddata['forumid']);
        $this->assertArrayHasKey('postcreated', $storeddata);
    }

    /**
     * Test that is_cancelled returns false initially (no logs).
     *
     * @covers \block_nudger\nudge\lecture_active::is_cancelled
     */
    public function test_is_cancelled_returns_false_initially(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $this->setUser($user);

        $cancelled = lecture_active::is_cancelled();

        $this->assertFalse($cancelled);
    }

    /**
     * Test that is_cancelled returns true after MAX_TRIGGERED (2) weekly triggers.
     *
     * @covers \block_nudger\nudge\lecture_active::is_cancelled
     */
    public function test_is_cancelled_after_two_weekly_triggers(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Insert 2 log entries for lecture_active nudge triggered in past week.
        for ($i = 0; $i < 2; $i++) {
            $logdata = [
                'eventname' => '\\block_nudger\\event\\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => $i + 1,
                'crud' => 'c',
                'edulevel' => 0,
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'userid' => $user->id,
                'courseid' => $course->id,
                'relateduserid' => null,
                'anonymous' => 0,
                'other' => json_encode(['nudgetype' => 'lecture_active']),
                'timecreated' => time() - ($i * DAYSECS),
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'realuserid' => null,
            ];
            $DB->insert_record('logstore_standard_log', $logdata);
        }

        $cancelled = lecture_active::is_cancelled();

        $this->assertTrue($cancelled);
    }

    /**
     * Test that get_info_context returns correct structure with data_section having 2 items.
     *
     * @covers \block_nudger\nudge\lecture_active::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = lecture_active::get_info_context();

        $this->assertIsArray($context);
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Data section should have title and items.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
        $this->assertCount(2, $context['data_section']['items']);

        // Purpose section should have title and content.
        $this->assertArrayHasKey('title', $context['purpose_section']);
        $this->assertArrayHasKey('content', $context['purpose_section']);

        // Notice section should have title and content.
        $this->assertArrayHasKey('title', $context['notice_section']);
        $this->assertArrayHasKey('content', $context['notice_section']);
    }
}
