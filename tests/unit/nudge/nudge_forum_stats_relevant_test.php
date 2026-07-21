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
 * Unit tests for the forum_stats nudge class - relevant discussions and motivation text.
 *
 * Tests the aggregated open-questions item (max 1 orange item) and
 * the bold-formatted motivation text.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\nudge\forum_stats;
use block_nudger\nudge\nudge;

/**
 * Unit tests for forum_stats relevant section and motivation text.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\forum_stats
 */
final class nudge_forum_stats_relevant_test extends \advanced_testcase {
    /**
     * Helper to create a forum_stats nudge record and return template data.
     *
     * @param int $userid
     * @param int $courseid
     * @return array Template context
     */
    private function get_forum_stats_context(int $userid, int $courseid): array {
        global $DB;

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $userid,
            'courseid' => $courseid,
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $userid,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        return forum_stats::get_template_data($nudgerecord);
    }

    /**
     * Test that multiple unanswered discussions produce exactly one aggregated orange item.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_unanswered_discussions_aggregated_as_single_item(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum with 3 unanswered discussions by the user.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);

        $context = $this->get_forum_stats_context($user->id, $course->id);

        // Should have exactly 1 relevant item (aggregated orange).
        $this->assertTrue($context['has_relevant_items']);
        $this->assertCount(1, $context['relevant_items']);

        $item = $context['relevant_items'][0];
        $this->assertTrue($item['is_open_question']);
        $this->assertFalse($item['is_new_reply']);

        // Subtitle should contain the count "3".
        $this->assertStringContainsString('3', $item['subtitle']);

        // URL should point to forum view (not a specific discussion).
        $this->assertStringContainsString('/mod/forum/view.php?id=', $item['url']);
    }

    /**
     * Test that a single unanswered discussion produces one aggregated item with count 1.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_single_unanswered_discussion_produces_one_item(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);

        $context = $this->get_forum_stats_context($user->id, $course->id);

        $this->assertTrue($context['has_relevant_items']);
        $this->assertCount(1, $context['relevant_items']);

        $item = $context['relevant_items'][0];
        $this->assertTrue($item['is_open_question']);
        $this->assertStringContainsString('1', $item['subtitle']);
    }

    /**
     * Test that new replies appear as a single aggregated green item alongside the aggregated orange item.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_new_replies_and_open_questions_combined(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        // Discussion with a new reply (green item).
        $discussion1 = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);
        $forumgenerator->create_post([
            'discussion' => $discussion1->id,
            'userid' => $otheruser->id,
            'parent' => $discussion1->firstpost,
        ]);

        // Unanswered discussion (orange item).
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);

        $context = $this->get_forum_stats_context($user->id, $course->id);

        $this->assertTrue($context['has_relevant_items']);

        // Should have 2 items: 1 green (aggregated new_reply) + 1 orange (aggregated open questions).
        $this->assertCount(2, $context['relevant_items']);

        $greenitems = array_filter($context['relevant_items'], fn($i) => $i['is_new_reply']);
        $orangeitems = array_filter($context['relevant_items'], fn($i) => $i['is_open_question']);

        $this->assertCount(1, $greenitems);
        $this->assertCount(1, $orangeitems);

        // Green item URL should point directly to the discussion (single discussion).
        $greenitem = array_values($greenitems)[0];
        $this->assertStringContainsString('/mod/forum/discuss.php?d=', $greenitem['url']);

        // Orange item URL should point to the forum view (aggregated).
        $orangeitem = array_values($orangeitems)[0];
        $this->assertStringContainsString('/mod/forum/view.php?id=', $orangeitem['url']);
    }

    /**
     * Test that no unanswered discussions results in no orange items.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_no_unanswered_discussions_no_orange_items(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        // Discussion with a reply (answered, not open).
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);
        $forumgenerator->create_post([
            'discussion' => $discussion->id,
            'userid' => $otheruser->id,
            'parent' => $discussion->firstpost,
        ]);

        $context = $this->get_forum_stats_context($user->id, $course->id);

        // Should have 1 green item, 0 orange items.
        $orangeitems = array_filter($context['relevant_items'], fn($i) => $i['is_open_question']);
        $this->assertCount(0, $orangeitems);
    }

    /**
     * Test that many discussions with replies are aggregated into a single green item.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_many_replied_discussions_produce_one_aggregated_item(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');

        // Create 4 discussions with replies.
        for ($i = 0; $i < 4; $i++) {
            $discussion = $forumgenerator->create_discussion([
                'course' => $course->id,
                'forum' => $forum->id,
                'userid' => $user->id,
            ]);
            $forumgenerator->create_post([
                'discussion' => $discussion->id,
                'userid' => $otheruser->id,
                'parent' => $discussion->firstpost,
            ]);
        }

        // Create 2 unanswered discussions.
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);

        $context = $this->get_forum_stats_context($user->id, $course->id);

        // Should have exactly 2 items: 1 aggregated green + 1 aggregated orange.
        $this->assertCount(2, $context['relevant_items']);

        $greenitems = array_filter($context['relevant_items'], fn($i) => $i['is_new_reply']);
        $orangeitems = array_filter($context['relevant_items'], fn($i) => $i['is_open_question']);

        $this->assertCount(1, $greenitems);
        $this->assertCount(1, $orangeitems);

        // Green item should reflect 4 discussions and 4 replies, with aggregated URL.
        $greenitem = array_values($greenitems)[0];
        $this->assertStringContainsString('4', $greenitem['subtitle']);
        $this->assertStringContainsString('/mod/forum/view.php?id=', $greenitem['url']);
    }

    /**
     * Test that motivation text contains bold formatting.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_motivation_text_contains_strong_tags(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create an unanswered discussion so count > 0.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);

        $context = $this->get_forum_stats_context($user->id, $course->id);

        // Motivation text should contain <strong> tags.
        $this->assertStringContainsString('<strong>', $context['motivation_text']);
        $this->assertStringContainsString('</strong>', $context['motivation_text']);
    }

    /**
     * Test that motivation text contains the unanswered count.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_motivation_text_contains_unanswered_count(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create 2 unanswered discussions.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);

        $context = $this->get_forum_stats_context($user->id, $course->id);

        // Should contain the number 2 within the strong tags.
        $this->assertStringContainsString('<strong>2', $context['motivation_text']);
    }

    /**
     * Test that no user discussions results in empty relevant items.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_no_user_discussions_empty_relevant(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        $this->setUser($user);

        // Create discussions by another user only.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
        ]);

        $context = $this->get_forum_stats_context($user->id, $course->id);

        $this->assertFalse($context['has_relevant_items']);
        $this->assertEmpty($context['relevant_items']);
    }
}
