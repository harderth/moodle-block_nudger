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
 * Unit tests for the forum post visibility in the welcome_back nudge.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\nudge\welcome_back;

/**
 * The welcome_back counter and detail list only contain posts the user may see.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\welcome_back
 */
final class welcome_back_forum_visibility_test extends \advanced_testcase {
    /** @var \stdClass The course under test. */
    private \stdClass $course;

    /** @var \stdClass The student who views the nudge. */
    private \stdClass $viewer;

    /** @var \stdClass A second student who writes posts. */
    private \stdClass $author;

    /**
     * Create a course with two enrolled students and act as the viewer.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest(true);
        $CFG->enableavailability = 1;

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->viewer = $generator->create_and_enrol($this->course, 'student');
        $this->author = $generator->create_and_enrol($this->course, 'student');
        $this->setUser($this->viewer);
    }

    /**
     * Create a forum in the test course.
     *
     * @param array $options Additional module settings.
     * @return \stdClass Forum record.
     */
    private function create_forum(array $options = []): \stdClass {
        return $this->getDataGenerator()->create_module('forum', ['course' => $this->course->id] + $options);
    }

    /**
     * Start a discussion and return it together with its first post ID.
     *
     * @param \stdClass $forum Forum record.
     * @param array $options Additional discussion settings.
     * @return \stdClass Discussion record from the database.
     */
    private function create_discussion(\stdClass $forum, array $options = []): \stdClass {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_forum');
        $discussion = $generator->create_discussion((object)($options + [
            'course' => $this->course->id,
            'forum' => $forum->id,
            'userid' => $this->author->id,
        ]));
        return $DB->get_record('forum_discussions', ['id' => $discussion->id], '*', MUST_EXIST);
    }

    /**
     * Reply to the first post of a discussion.
     *
     * @param \stdClass $discussion Discussion record.
     * @param array $options Additional post settings.
     * @return \stdClass Post record.
     */
    private function create_reply(\stdClass $discussion, array $options = []): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_forum');
        return $generator->create_post((object)($options + [
            'discussion' => $discussion->id,
            'parent' => $discussion->firstpost,
            'userid' => $this->author->id,
        ]));
    }

    /**
     * Assert that exactly the given posts are counted and listed for the viewer.
     *
     * @param int[] $expectedids Post IDs the viewer may see.
     */
    private function assert_visible_posts(array $expectedids): void {
        $since = time() - DAYSECS;
        $record = (object)['courseid' => $this->course->id, 'referencetime' => $since];

        $detail = welcome_back::get_detail_context($record, 'forum');
        $listed = array_map(static fn($item) => (int)$item->id, $detail['items']);
        $expected = array_map('intval', $expectedids);
        sort($listed);
        sort($expected);
        $this->assertSame($expected, $listed, 'Listed forum posts');

        $count = welcome_back::calculate_new_forum_posts_count($this->viewer->id, $this->course->id, $since);
        $this->assertSame(count($expected), $count, 'Counted forum posts');
    }

    /**
     * Posts in an open forum are counted and listed.
     */
    public function test_open_forum_posts_are_visible(): void {
        $discussion = $this->create_discussion($this->create_forum());
        $reply = $this->create_reply($discussion);

        $this->assert_visible_posts([$discussion->firstpost, $reply->id]);
    }

    /**
     * Posts of a foreign separate group are hidden.
     */
    public function test_separate_groups_posts_of_other_groups_are_hidden(): void {
        $generator = $this->getDataGenerator();
        $owngroup = $generator->create_group(['courseid' => $this->course->id]);
        $othergroup = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($owngroup, $this->viewer);
        groups_add_member($owngroup, $this->author);
        groups_add_member($othergroup, $this->author);

        $forum = $this->create_forum(['groupmode' => SEPARATEGROUPS]);
        $own = $this->create_discussion($forum, ['groupid' => $owngroup->id]);
        $this->create_discussion($forum, ['groupid' => $othergroup->id]);

        $this->assert_visible_posts([$own->firstpost]);
    }

    /**
     * Private replies addressed to somebody else are hidden.
     */
    public function test_private_reply_to_another_user_is_hidden(): void {
        $recipient = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $discussion = $this->create_discussion($this->create_forum(), ['userid' => $recipient->id]);
        $this->create_reply($discussion, ['privatereplyto' => $recipient->id]);

        $this->assert_visible_posts([$discussion->firstpost]);
    }

    /**
     * Posts in a forum with an unmet access restriction are hidden.
     */
    public function test_restricted_forum_posts_are_hidden(): void {
        $availability = json_encode([
            'op' => '&',
            'c' => [['type' => 'date', 'd' => '>=', 't' => time() + WEEKSECS]],
            'showc' => [false],
        ]);
        $this->create_discussion($this->create_forum(['availability' => $availability]));

        $this->assert_visible_posts([]);
    }

    /**
     * Posts in a hidden forum are hidden.
     */
    public function test_hidden_forum_posts_are_hidden(): void {
        $this->create_discussion($this->create_forum(['visible' => 0]));

        $this->assert_visible_posts([]);
    }

    /**
     * Posts of a timed discussion that has not started yet are hidden.
     */
    public function test_not_yet_released_timed_discussion_is_hidden(): void {
        global $CFG;
        $CFG->forum_enabletimedposts = 1;
        $this->create_discussion($this->create_forum(), ['timestart' => time() + WEEKSECS]);

        $this->assert_visible_posts([]);
    }

    /**
     * Deleted posts are hidden.
     */
    public function test_deleted_post_is_hidden(): void {
        $discussion = $this->create_discussion($this->create_forum());
        $this->create_reply($discussion, ['deleted' => 1]);

        $this->assert_visible_posts([$discussion->firstpost]);
    }

    /**
     * In a question and answer forum only the question is visible before the viewer has replied.
     */
    public function test_qanda_answers_are_hidden_before_own_reply(): void {
        $discussion = $this->create_discussion($this->create_forum(['type' => 'qanda']));
        $this->create_reply($discussion);

        $this->assert_visible_posts([$discussion->firstpost]);
    }
}
