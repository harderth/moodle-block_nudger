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
 * Unit tests for the forum_activity nudge class.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\forum_activity;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// Load the mock trigger class.
require_once(__DIR__ . '/../../fixtures/mock_forum_activity_trigger.php');
// phpcs:enable moodle.Files.MoodleInternal.MoodleInternalGlobalState

use block_nudger\tests\fixtures\mock_forum_activity_trigger;

/**
 * Unit tests for the forum_activity nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\forum_activity
 */
final class nudge_forum_activity_test extends \advanced_testcase {
    /**
     * Test that get_priority returns PRIORITY_NORMAL (20).
     *
     * @covers \block_nudger\nudge\forum_activity::get_priority
     */
    public function test_get_priority_returns_normal(): void {
        $priority = forum_activity::get_priority();

        $this->assertEquals(nudge::PRIORITY_NORMAL, $priority);
        $this->assertEquals(50, $priority);
    }

    /**
     * Test that get_nudgetype returns correct type.
     *
     * @covers \block_nudger\nudge\forum_activity::get_nudgetype
     */
    public function test_get_nudgetype(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->setUser($user);

        $trigger = new mock_forum_activity_trigger($user->id, $course->id);
        $nudge = forum_activity::from_trigger($trigger);

        // Use reflection to access the protected static method.
        $reflection = new \ReflectionClass($nudge);
        $method = $reflection->getMethod('get_nudgetype');
        $method->setAccessible(true);
        $type = $method->invoke(null);

        $this->assertEquals('forum_activity', $type);
    }

    /**
     * Test that from_trigger creates nudge correctly.
     *
     * @covers \block_nudger\nudge\forum_activity::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_forum_activity_trigger($user->id, $course->id);
        $nudge = forum_activity::from_trigger($trigger);

        $this->assertInstanceOf(forum_activity::class, $nudge);

        // Persist and verify.
        $nudgeid = $nudge->write_to_db();
        $this->assertGreaterThan(0, $nudgeid);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals($user->id, $record->userid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals('forum_activity', $record->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $record->state);
    }

    /**
     * Test that is_cancelled returns false initially (no logs).
     *
     * @covers \block_nudger\nudge\forum_activity::is_cancelled
     */
    public function test_is_cancelled_returns_false_initially(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $this->setUser($user);

        $cancelled = forum_activity::is_cancelled();

        $this->assertFalse($cancelled);
    }

    /**
     * Test that is_cancelled returns true after 1 trigger in semester (MAX_TRIGGERED=1).
     *
     * @covers \block_nudger\nudge\forum_activity::is_cancelled
     */
    public function test_is_cancelled_after_trigger(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->setUser($user);

        // Simulate 1 previous forum_activity trigger within the 15-week window.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() - DAYSECS, // Within semester window.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'edulevel' => 0,
            'crud' => 'c',
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'other' => json_encode(['nudgetype' => 'forum_activity']),
        ]);

        // After 1 trigger, should be cancelled (MAX_TRIGGERED=1).
        $result = forum_activity::is_cancelled();

        $this->assertTrue($result);
    }

    /**
     * Test that get_info_context returns correct structure.
     *
     * @covers \block_nudger\nudge\forum_activity::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = forum_activity::get_info_context();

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
}
