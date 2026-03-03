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
 * Unit tests for the forum_stats nudge class - core checks.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\forum_stats;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// Load the mock trigger class.
require_once(__DIR__ . '/../../fixtures/mock_forum_stats_trigger.php');
// phpcs:enable moodle.Files.MoodleInternal.MoodleInternalGlobalState

use block_nudger\tests\fixtures\mock_forum_stats_trigger;

/**
 * Unit tests for the forum_stats nudge class - core checks.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\forum_stats
 */
final class nudge_forum_stats_check_test extends \advanced_testcase {
    /**
     * Test that get_priority returns NORMAL priority (default).
     *
     * @covers \block_nudger\nudge\forum_stats::get_priority
     */
    public function test_get_priority_returns_normal(): void {
        $priority = forum_stats::get_priority();

        $this->assertEquals(nudge::PRIORITY_NORMAL, $priority);
        $this->assertEquals(50, $priority);
    }

    /**
     * Test that nudge type is forum_stats by checking template data.
     *
     * @covers \block_nudger\nudge\forum_stats
     */
    public function test_get_nudgetype(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_forum_stats_trigger($user->id, $course->id);
        $nudge = forum_stats::from_trigger($trigger);
        $nudgeid = $nudge->write_to_db();

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals('forum_stats', $record->nudgetype);
    }

    /**
     * Test that from_trigger creates nudge correctly.
     *
     * @covers \block_nudger\nudge\forum_stats::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_forum_stats_trigger($user->id, $course->id);
        $nudge = forum_stats::from_trigger($trigger);

        $this->assertInstanceOf(forum_stats::class, $nudge);

        // Persist and verify.
        $nudgeid = $nudge->write_to_db();
        $this->assertGreaterThan(0, $nudgeid);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals($user->id, $record->userid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals('forum_stats', $record->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $record->state);

        // Verify dateexpires is set to ~7 days from now.
        $this->assertNotNull($record->dateexpires);
        $this->assertEqualsWithDelta(
            time() + (7 * DAYSECS),
            (int)$record->dateexpires,
            5,
            'forum_stats dateexpires should be ~7 days from now'
        );
    }

    /**
     * Test that is_cancelled always returns false for forum_stats.
     *
     * @covers \block_nudger\nudge\forum_stats::is_cancelled
     */
    public function test_is_cancelled_returns_false(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $this->setUser($user);

        $cancelled = forum_stats::is_cancelled();

        $this->assertFalse($cancelled);
    }

    /**
     * Test that get_info_context returns correct structure.
     *
     * @covers \block_nudger\nudge\forum_stats::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = forum_stats::get_info_context();

        $this->assertIsArray($context);
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Data section should have title and items.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
        $this->assertCount(6, $context['data_section']['items']); // 6 data items.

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
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_get_template_data_returns_complete_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum_stats nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_stats::get_template_data($nudgerecord);

        // Verify required fields.
        $this->assertArrayHasKey('nudgeid', $context);
        $this->assertArrayHasKey('courseid', $context);
        $this->assertArrayHasKey('userid', $context);
        $this->assertArrayHasKey('nudgetype', $context);
        $this->assertArrayHasKey('icon', $context);
        $this->assertArrayHasKey('title', $context);
        $this->assertArrayHasKey('triggerdate', $context);
        $this->assertArrayHasKey('stats', $context);
        $this->assertArrayHasKey('motivation_text', $context);
        $this->assertArrayHasKey('forumurl', $context);
        $this->assertArrayHasKey('infocontext_json', $context);

        $this->assertEquals($nudgeid, $context['nudgeid']);
        $this->assertEquals($course->id, $context['courseid']);
        $this->assertEquals('forum_stats', $context['nudgetype']);
        $this->assertEquals('forum_stats', $context['nudgetype']);
    }

    /**
     * Test that stats array has correct structure with 4 stat items.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_stats_array_structure(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum_stats nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_stats::get_template_data($nudgerecord);

        // Stats should have 3 items: questions, answers, response time.
        $this->assertIsArray($context['stats']);
        $this->assertCount(3, $context['stats']);

        // Each stat should have variant, value, label.
        foreach ($context['stats'] as $stat) {
            $this->assertArrayHasKey('variant', $stat);
            $this->assertArrayHasKey('value', $stat);
            $this->assertArrayHasKey('label', $stat);
        }

        // Verify stat variants.
        $this->assertEquals('blue', $context['stats'][0]['variant']); // Questions.
        $this->assertEquals('green', $context['stats'][1]['variant']); // Answers.
        $this->assertEquals('blue', $context['stats'][2]['variant']); // Response time.
    }
}
