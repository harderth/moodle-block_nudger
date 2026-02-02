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
 * Unit tests for the forum_reaction nudge class.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

namespace block_nudger;

use block_nudger\nudge\forum_reaction;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

/**
 * Mock trigger class for testing from_trigger method with discussioninfo.
 *
 * @package    block_nudger
 */
class mock_forum_reaction_trigger extends trigger {
    /**
     * User ID for this trigger.
     *
     * @var int
     */
    protected int $userid;

    /**
     * Discussion info array.
     *
     * @var array|null
     */
    private ?array $discussioninfo = null;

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
     * Set discussion info for the trigger.
     *
     * @param array $discussioninfo
     * @return void
     */
    public function set_discussioninfo(array $discussioninfo): void {
        $this->discussioninfo = $discussioninfo;
    }

    /**
     * Get discussion info.
     *
     * @return array|null
     */
    public function get_discussioninfo(): ?array {
        return $this->discussioninfo;
    }

    /**
     * Get user ID.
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
 * Unit tests for the forum_reaction nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\forum_reaction
 */
final class nudge_forum_reaction_test extends \advanced_testcase {
    /**
     * Test that get_priority returns PRIORITY_NORMAL (20).
     *
     * @covers \block_nudger\nudge\forum_reaction::get_priority
     */
    public function test_get_priority_returns_normal(): void {
        $priority = forum_reaction::get_priority();

        $this->assertEquals(nudge::PRIORITY_NORMAL, $priority);
        $this->assertEquals(50, $priority);
    }

    /**
     * Test that get_nudgetype returns correct type.
     *
     * @covers \block_nudger\nudge\forum_reaction::get_nudgetype
     */
    public function test_get_nudgetype(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_forum_reaction_trigger($user->id, $course->id);
        $nudge = forum_reaction::from_trigger($trigger);

        // Persist and check the nudgetype.
        global $DB;
        $nudgeid = $nudge->write_to_db();
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        $this->assertEquals('forum_reaction', $record->nudgetype);
    }

    /**
     * Test that from_trigger creates nudge correctly.
     *
     * @covers \block_nudger\nudge\forum_reaction::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $trigger = new mock_forum_reaction_trigger($user->id, $course->id);
        $nudge = forum_reaction::from_trigger($trigger);

        $this->assertInstanceOf(forum_reaction::class, $nudge);

        // Persist and verify.
        $nudgeid = $nudge->write_to_db();
        $this->assertGreaterThan(0, $nudgeid);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals($user->id, $record->userid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals('forum_reaction', $record->nudgetype);
        $this->assertEquals(nudge::STATE_ACTIVE, $record->state);
    }

    /**
     * Test that from_trigger stores discussioninfo in checkeditems.
     *
     * @covers \block_nudger\nudge\forum_reaction::from_trigger
     */
    public function test_from_trigger_stores_discussioninfo(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a real forum_reaction trigger to test discussioninfo storage.
        $trigger = new \block_nudger\trigger\forum_reaction($course->id, $user->id);

        // Use reflection to set discussioninfo directly.
        $reflection = new \ReflectionClass($trigger);
        $property = $reflection->getProperty('discussioninfo');
        $property->setAccessible(true);
        $property->setValue($trigger, [
            'discussionid' => 123,
            'forumid' => 456,
            'viewcount' => 5,
        ]);

        $nudge = forum_reaction::from_trigger($trigger);
        $nudgeid = $nudge->write_to_db();

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotEmpty($record->checkeditems);

        $checkeditems = json_decode($record->checkeditems, true);
        $this->assertEquals(123, $checkeditems['discussionid']);
        $this->assertEquals(456, $checkeditems['forumid']);
        $this->assertEquals(5, $checkeditems['viewcount']);
    }

    /**
     * Test that is_cancelled returns false initially (no recent logs).
     *
     * @covers \block_nudger\nudge\forum_reaction::is_cancelled
     */
    public function test_is_cancelled_returns_false_initially(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $this->setUser($user);

        $cancelled = forum_reaction::is_cancelled();

        $this->assertFalse($cancelled);
    }

    /**
     * Test that is_cancelled returns true after 1 trigger per week.
     *
     * @covers \block_nudger\nudge\forum_reaction::is_cancelled
     */
    public function test_is_cancelled_after_weekly_trigger(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $this->setUser($user);

        // Insert a log entry for a forum_reaction nudge triggered within the last week.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\\block_nudger\\event\\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 1,
            'crud' => 'c',
            'edulevel' => 0,
            'contextid' => 1,
            'contextlevel' => 50,
            'contextinstanceid' => 1,
            'userid' => $user->id,
            'courseid' => 0,
            'relateduserid' => null,
            'anonymous' => 0,
            'other' => json_encode(['nudgetype' => 'forum_reaction']),
            'timecreated' => time() - DAYSECS, // 1 day ago.
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'realuserid' => null,
        ]);

        $cancelled = forum_reaction::is_cancelled();

        $this->assertTrue($cancelled);
    }

    /**
     * Test that get_info_context returns correct structure.
     *
     * @covers \block_nudger\nudge\forum_reaction::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = forum_reaction::get_info_context();

        $this->assertIsArray($context);
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Data section should have title and items.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
        $this->assertCount(1, $context['data_section']['items']); // 1 data item.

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
     * @covers \block_nudger\nudge\forum_reaction::get_template_data
     */
    public function test_get_template_data_returns_complete_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum_reaction nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_reaction',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_reaction::get_template_data($nudgerecord);

        // Verify required fields.
        $this->assertArrayHasKey('nudgeid', $context);
        $this->assertArrayHasKey('courseid', $context);
        $this->assertArrayHasKey('userid', $context);
        $this->assertArrayHasKey('nudgetype', $context);
        $this->assertArrayHasKey('icon', $context);
        $this->assertArrayHasKey('title', $context);
        $this->assertArrayHasKey('triggerdate', $context);
        $this->assertArrayHasKey('motivation', $context);
        $this->assertArrayHasKey('entry_title', $context);
        $this->assertArrayHasKey('entry_points', $context);
        $this->assertArrayHasKey('discussionurl', $context);
        $this->assertArrayHasKey('askurl', $context);
        $this->assertArrayHasKey('infocontext_json', $context);

        $this->assertEquals($nudgeid, $context['nudgeid']);
        $this->assertEquals($course->id, $context['courseid']);
        $this->assertEquals('forum_reaction', $context['nudgetype']);
    }

    /**
     * Test that title contains view count (min 2).
     *
     * @covers \block_nudger\nudge\forum_reaction::get_template_data
     */
    public function test_title_contains_view_count(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge with checkeditems containing viewcount.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_reaction',
            'checkeditems' => json_encode(['discussionid' => 0, 'forumid' => 0, 'viewcount' => 5]),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_reaction::get_template_data($nudgerecord);

        // Title should contain the view count (5 in this case).
        $this->assertNotEmpty($context['title']);
        $this->assertStringContainsString('5', $context['title']);
    }

    /**
     * Test that entry_points array has 3 items.
     *
     * @covers \block_nudger\nudge\forum_reaction::get_template_data
     */
    public function test_entry_points_array(): void {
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
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_reaction',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_reaction::get_template_data($nudgerecord);

        $this->assertIsArray($context['entry_points']);
        $this->assertCount(3, $context['entry_points']);
    }

    /**
     * Test that discussionurl points to discussion when it exists.
     *
     * @covers \block_nudger\nudge\forum_reaction::get_template_data
     */
    public function test_discussionurl_with_discussion(): void {
        global $DB, $CFG;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum and discussion.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id]);
        $discussion = $forumgenerator->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);

        // Create nudge with checkeditems pointing to the discussion.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_reaction',
            'checkeditems' => json_encode([
                'discussionid' => $discussion->id,
                'forumid' => $forum->id,
                'viewcount' => 3,
            ]),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_reaction::get_template_data($nudgerecord);

        // Discussion URL should point to the specific discussion.
        $this->assertStringContainsString('/mod/forum/discuss.php?d=' . $discussion->id, $context['discussionurl']);
    }

    /**
     * Test that askurl points to forum post page when forum exists.
     *
     * @covers \block_nudger\nudge\forum_reaction::get_template_data
     */
    public function test_askurl_with_forum(): void {
        global $DB, $CFG;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id]);

        // Create nudge with checkeditems pointing to the forum.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_reaction',
            'checkeditems' => json_encode([
                'discussionid' => 0,
                'forumid' => $forum->id,
                'viewcount' => 3,
            ]),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_reaction::get_template_data($nudgerecord);

        // Ask URL should point to the forum post page.
        $this->assertStringContainsString('/mod/forum/post.php?forum=' . $forum->id, $context['askurl']);
    }

    /**
     * Test that checkeditems are parsed correctly from nudgerecord.
     *
     * @covers \block_nudger\nudge\forum_reaction::get_template_data
     */
    public function test_checkeditems_parsing(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $checkeditems = [
            'discussionid' => 789,
            'forumid' => 101,
            'viewcount' => 7,
        ];

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_reaction',
            'checkeditems' => json_encode($checkeditems),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_reaction::get_template_data($nudgerecord);

        // The viewcount should be used in the title (7 views).
        $this->assertStringContainsString('7', $context['title']);
    }

    /**
     * Test that infocontext_json is valid JSON.
     *
     * @covers \block_nudger\nudge\forum_reaction::get_template_data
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
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'forum_reaction',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_reaction::get_template_data($nudgerecord);

        // Verify JSON is valid and contains expected keys.
        $decoded = json_decode($context['infocontext_json'], true);
        $this->assertNotNull($decoded);
        $this->assertArrayHasKey('data_section', $decoded);
        $this->assertArrayHasKey('purpose_section', $decoded);
        $this->assertArrayHasKey('notice_section', $decoded);
    }
}
