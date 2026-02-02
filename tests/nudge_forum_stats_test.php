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
 * Unit tests for the forum_stats nudge class.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

namespace block_nudger;

use block_nudger\nudge\forum_stats;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

/**
 * Mock trigger class for testing from_trigger method.
 *
 * @package    block_nudger
 */
class mock_forum_stats_trigger extends trigger {
    /**
     * User ID.
     * @var int
     */
    private int $userid;

    /**
     * Constructor.
     * @param int $userid
     * @param int $courseid
     */
    public function __construct(int $userid, int $courseid) {
        $this->userid = $userid;
        $this->courseid = $courseid;
    }

    /**
     * Get the user ID.
     * @return int
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * Check if trigger conditions are met (always true for mock).
     * @return bool
     */
    public function check(): bool {
        return true;
    }

    /**
     * Trigger the nudge (not implemented for mock).
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        return false;
    }
}

/**
 * Unit tests for the forum_stats nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\forum_stats
 */
final class nudge_forum_stats_test extends \advanced_testcase {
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
        global $DB, $USER;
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
        $this->assertCount(4, $context['data_section']['items']); // 4 data items.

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
        $this->assertArrayHasKey('updated', $context);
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

        // Stats should have 4 items: reads, questions, answers, response time.
        $this->assertIsArray($context['stats']);
        $this->assertCount(4, $context['stats']);

        // Each stat should have icon, variant, value, label.
        foreach ($context['stats'] as $stat) {
            $this->assertArrayHasKey('icon', $stat);
            $this->assertArrayHasKey('variant', $stat);
            $this->assertArrayHasKey('value', $stat);
            $this->assertArrayHasKey('label', $stat);
        }

        // Verify stat variants.
        $this->assertEquals('blue', $context['stats'][0]['variant']); // Reads.
        $this->assertEquals('red', $context['stats'][1]['variant']); // Questions.
        $this->assertEquals('green', $context['stats'][2]['variant']); // Answers.
        $this->assertEquals('orange', $context['stats'][3]['variant']); // Response time.
    }

    /**
     * Test that forumurl points to forum or course page.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_forumurl_fallback_to_course(): void {
        global $DB, $CFG;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum_stats nudge (no forum in course).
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

        // Without a forum, should fallback to course page.
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $context['forumurl']);
    }

    /**
     * Test that forumurl points to forum when forum exists.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_forumurl_with_forum(): void {
        global $DB, $CFG;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum in the course.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id]);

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

        // With a forum, should point to forum view.
        $this->assertStringContainsString('/mod/forum/view.php?id=', $context['forumurl']);
    }

    /**
     * Test triggerdate formatting shows correct relative time.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_triggerdate_formatting(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge from 2 hours ago.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - (2 * HOURSECS),
            'timemodified' => time() - (2 * HOURSECS),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_stats::get_template_data($nudgerecord);

        // Triggerdate should show relative time (hours).
        $this->assertNotEmpty($context['triggerdate']);
        $this->assertStringContainsString('Stunde', $context['triggerdate']);
    }

    /**
     * Test updated field shows correct relative time.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_updated_formatting(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge from 30 minutes ago.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - (30 * MINSECS),
            'timemodified' => time() - (30 * MINSECS),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_stats::get_template_data($nudgerecord);

        // Updated should show minutes.
        $this->assertNotEmpty($context['updated']);
        $this->assertStringContainsString('Min.', $context['updated']);
    }

    /**
     * Test that infocontext_json is valid JSON.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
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
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_stats::get_template_data($nudgerecord);

        // Verify JSON is valid and contains expected keys.
        $decoded = json_decode($context['infocontext_json'], true);
        $this->assertNotNull($decoded);
        $this->assertArrayHasKey('data_section', $decoded);
        $this->assertArrayHasKey('purpose_section', $decoded);
        $this->assertArrayHasKey('notice_section', $decoded);
    }

    /**
     * Test stats with zero values when no forum activity.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_stats_with_no_activity(): void {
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
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_stats::get_template_data($nudgerecord);

        // With no activity, stats should be 0 or '-'.
        $this->assertEquals(0, $context['stats'][0]['value']); // Reads.
        $this->assertEquals(0, $context['stats'][1]['value']); // Questions.
        $this->assertEquals(0, $context['stats'][2]['value']); // Answers.
        $this->assertEquals('-', $context['stats'][3]['value']); // Response time (no data).
    }
}
