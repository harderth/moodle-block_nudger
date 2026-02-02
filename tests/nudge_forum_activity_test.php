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

defined('MOODLE_INTERNAL') || die();

namespace block_nudger;

use block_nudger\nudge\forum_activity;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

/**
 * Mock trigger class for testing from_trigger method.
 *
 * @package    block_nudger
 */
class mock_forum_activity_trigger extends trigger {
    /**
     * User ID for the trigger.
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
     * Returns the user ID for this trigger.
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

    /**
     * Test that get_template_data returns complete context.
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
     */
    public function test_get_template_data_returns_complete_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum_activity nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        // Verify required fields.
        $this->assertArrayHasKey('nudgeid', $context);
        $this->assertArrayHasKey('courseid', $context);
        $this->assertArrayHasKey('userid', $context);
        $this->assertArrayHasKey('nudgetype', $context);
        $this->assertArrayHasKey('icon', $context);
        $this->assertArrayHasKey('title', $context);
        $this->assertArrayHasKey('triggerdate', $context);
        $this->assertArrayHasKey('stats_prefix', $context);
        $this->assertArrayHasKey('reads', $context);
        $this->assertArrayHasKey('reads_label', $context);
        $this->assertArrayHasKey('reads_suffix', $context);
        $this->assertArrayHasKey('question', $context);
        $this->assertArrayHasKey('options', $context);
        $this->assertArrayHasKey('forumurl', $context);
        $this->assertArrayHasKey('infocontext_json', $context);

        $this->assertEquals($nudgeid, $context['nudgeid']);
        $this->assertEquals($course->id, $context['courseid']);
        $this->assertEquals('forum_activity', $context['nudgetype']);
    }

    /**
     * Test stats_prefix contains weeks text.
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
     */
    public function test_stats_prefix_contains_weeks_text(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Simulate first forum visit 3 weeks ago.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_forum\event\discussion_viewed',
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'discussion',
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() - (3 * WEEKSECS),
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => 1,
            'edulevel' => 2,
            'crud' => 'r',
            'origin' => 'web',
            'ip' => '127.0.0.1',
        ]);

        // Create a forum_activity nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        // Stats prefix should contain the weeks text.
        $this->assertStringContainsString('3', $context['stats_prefix']);
        // Should contain 'weeks' (plural for 3).
        $this->assertStringContainsString('week', $context['stats_prefix']);
    }

    /**
     * Test reads_label singular vs plural ("Beitrag" vs "Beiträge").
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
     */
    public function test_reads_label_single_vs_plural(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Test with 0 reads (plural).
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        // With 0 reads, should be plural.
        $this->assertEquals(0, $context['reads']);
        $this->assertEquals(get_string('forum_activity_read_label_plural', 'block_nudger'), $context['reads_label']);

        // Add exactly 1 read log.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_forum\event\discussion_viewed',
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'discussion',
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time(),
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => 1,
            'edulevel' => 2,
            'crud' => 'r',
            'origin' => 'web',
            'ip' => '127.0.0.1',
        ]);

        $context = forum_activity::get_template_data($nudgerecord);

        // With 1 read, should be singular.
        $this->assertEquals(1, $context['reads']);
        $this->assertEquals(get_string('forum_activity_read_label_single', 'block_nudger'), $context['reads_label']);

        // Add another read to get 2 reads.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_forum\event\post_viewed',
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'post',
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() + 1,
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => 1,
            'edulevel' => 2,
            'crud' => 'r',
            'origin' => 'web',
            'ip' => '127.0.0.1',
        ]);

        $context = forum_activity::get_template_data($nudgerecord);

        // With 2 reads, should be plural.
        $this->assertEquals(2, $context['reads']);
        $this->assertEquals(get_string('forum_activity_read_label_plural', 'block_nudger'), $context['reads_label']);
    }

    /**
     * Test options array structure (two options with icon, title, url).
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
     */
    public function test_options_array_structure(): void {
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
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        // Options should have exactly 2 items.
        $this->assertIsArray($context['options']);
        $this->assertCount(2, $context['options']);

        // Each option should have icon, title, url.
        foreach ($context['options'] as $option) {
            $this->assertArrayHasKey('icon', $option);
            $this->assertArrayHasKey('title', $option);
            $this->assertArrayHasKey('url', $option);
            $this->assertNotEmpty($option['icon']);
            $this->assertNotEmpty($option['title']);
            $this->assertNotEmpty($option['url']);
        }

        // First option should be "Ask question".
        $this->assertEquals(get_string('forum_activity_option_question', 'block_nudger'), $context['options'][0]['title']);

        // Second option should be "Answer question".
        $this->assertEquals(get_string('forum_activity_option_answer', 'block_nudger'), $context['options'][1]['title']);
    }

    /**
     * Test forumurl points to forum when exists.
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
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

        // Create a forum_activity nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        // With a forum, should point to forum view.
        $this->assertStringContainsString('/mod/forum/view.php?id=', $context['forumurl']);
    }

    /**
     * Test forumurl falls back to course page when no forum exists.
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
     */
    public function test_forumurl_fallback_to_course(): void {
        global $DB, $CFG;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum_activity nudge (no forum in course).
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        // Without a forum, should fallback to course page.
        $this->assertStringContainsString('/course/view.php?id=' . $course->id, $context['forumurl']);
    }

    /**
     * Test that infocontext_json is valid JSON with correct structure.
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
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
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        // Verify JSON is valid and contains expected keys.
        $decoded = json_decode($context['infocontext_json'], true);
        $this->assertNotNull($decoded);
        $this->assertArrayHasKey('data_section', $decoded);
        $this->assertArrayHasKey('purpose_section', $decoded);
        $this->assertArrayHasKey('notice_section', $decoded);

        // Check data_section structure.
        $this->assertArrayHasKey('title', $decoded['data_section']);
        $this->assertArrayHasKey('items', $decoded['data_section']);
        $this->assertCount(2, $decoded['data_section']['items']);

        // Check purpose_section structure.
        $this->assertArrayHasKey('title', $decoded['purpose_section']);
        $this->assertArrayHasKey('content', $decoded['purpose_section']);

        // Check notice_section structure.
        $this->assertArrayHasKey('title', $decoded['notice_section']);
        $this->assertArrayHasKey('content', $decoded['notice_section']);
    }

    /**
     * Test that is_cancelled ignores triggers from other nudge types.
     *
     * @covers \block_nudger\nudge\forum_activity::is_cancelled
     */
    public function test_is_cancelled_ignores_other_nudge_types(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->setUser($user);

        // Simulate triggers for different nudge type (not forum_activity).
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\block_nudger\event\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => 1,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * DAYSECS),
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 0,
                'crud' => 'c',
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'other' => json_encode(['nudgetype' => 'forum_stats']), // Different type!
            ]);
        }

        // Forum_activity should NOT be cancelled (only forum_stats triggers present).
        $result = forum_activity::is_cancelled();

        $this->assertFalse($result);
    }

    /**
     * Test that old triggers (outside semester window) don't affect is_cancelled.
     *
     * @covers \block_nudger\nudge\forum_activity::is_cancelled
     */
    public function test_is_cancelled_ignores_old_triggers(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->setUser($user);

        // Simulate a forum_activity trigger from 16 weeks ago (outside 15-week window).
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() - (16 * WEEKSECS), // Outside 15-week window.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'edulevel' => 0,
            'crud' => 'c',
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'other' => json_encode(['nudgetype' => 'forum_activity']),
        ]);

        // Old trigger should be ignored, so is_cancelled should be false.
        $result = forum_activity::is_cancelled();

        $this->assertFalse($result);
    }

    /**
     * Test triggerdate formatting shows correct relative time.
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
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
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - (2 * HOURSECS),
            'timemodified' => time() - (2 * HOURSECS),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        // Triggerdate should show relative time (hours).
        $this->assertNotEmpty($context['triggerdate']);
        $this->assertStringContainsString('Stunde', $context['triggerdate']);
    }

    /**
     * Test icon is the speech bubble emoji.
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
     */
    public function test_icon_is_correct(): void {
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
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        $this->assertEquals("\u{1F4AC}", $context['icon']);
    }
}
