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
 * Unit tests for the forum_reaction nudge class - template data tests.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\nudge\forum_reaction;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the forum_reaction nudge class - template data and URL tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\forum_reaction
 */
final class nudge_forum_reaction_template_test extends \advanced_testcase {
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
        $this->assertArrayHasKey('preview', $context);
        $this->assertArrayHasKey('infocontext_json', $context);

        $this->assertEquals($nudgeid, $context['nudgeid']);
        $this->assertEquals($course->id, $context['courseid']);
        $this->assertEquals('forum_reaction', $context['nudgetype']);
    }

    /**
     * Test that title uses anonymized language string (no view count).
     *
     * @covers \block_nudger\nudge\forum_reaction::get_template_data
     */
    public function test_title_is_anonymized(): void {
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

        // Title should be the anonymized lang string (no view count).
        $this->assertNotEmpty($context['title']);
        $this->assertEquals(
            get_string('forum_reaction_title', 'block_nudger'),
            $context['title']
        );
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
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum and discussion.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id]);
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);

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
     * Test that discussionurl falls back to forum when no discussion exists.
     *
     * @covers \block_nudger\nudge\forum_reaction::get_template_data
     */
    public function test_discussionurl_fallback_to_forum(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id]);

        // Create nudge with no discussionid.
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

        // Without a discussion, should fall back to forum view.
        $this->assertStringContainsString('/mod/forum/view.php?id=', $context['discussionurl']);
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

        // Create a real forum and discussion so the record_exists check passes.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion(['course' => $course->id,
            'forum' => $forum->id, 'userid' => $user->id]);

        $checkeditems = [
            'discussionid' => $discussion->id,
            'forumid' => $forum->id,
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

        // The title should use the anonymized language string.
        $this->assertEquals(
            get_string('forum_reaction_title', 'block_nudger'),
            $context['title']
        );
        // The discussion URL should point to the specific discussion.
        $this->assertStringContainsString('/mod/forum/discuss.php?d=' . $discussion->id, $context['discussionurl']);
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
