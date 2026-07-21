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
 * Unit tests for the "course has nudger block" guard on event_observer handlers.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\local\event_observer;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the "course has nudger block" guard on event_observer handlers.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\local\event_observer
 */
final class event_observer_guard_test extends \advanced_testcase {
    /**
     * Reset the nudger block cache before each test to avoid cross-test pollution.
     */
    protected function setUp(): void {
        parent::setUp();
        $ref = new \ReflectionProperty(event_observer::class, 'nudgerblockcoursecache');
        $ref->setAccessible(true);
        $ref->setValue(null, []);
    }

    /**
     * Insert an active nudge record into the database.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string $type Nudge type
     * @return int The inserted record ID
     */
    private function insert_active_nudge(int $userid, int $courseid, string $type): int {
        global $DB;

        return $DB->insert_record('block_nudger_nudges', [
            'userid' => $userid,
            'courseid' => $courseid,
            'nudgetype' => $type,
            'state' => nudge::STATE_ACTIVE,
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'triggerinfo' => 'test',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $userid,
        ]);
    }

    /**
     * Test that group_member_added does not create a create_team nudge for courses
     * without the nudger block.
     *
     * @covers \block_nudger\local\event_observer::group_member_added
     */
    public function test_group_member_added_skips_courses_without_nudger_block(): void {
        global $DB;
        $this->resetAfterTest(true);
        nudge::set_test_now(strtotime('2026-04-01'));

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);

        // No nudger block added to this course.
        $event = \core\event\group_member_added::create([
            'objectid' => $group->id,
            'relateduserid' => $user->id,
            'context' => \context_course::instance($course->id),
            'other' => ['groupid' => $group->id, 'component' => '', 'itemid' => 0],
        ]);
        event_observer::group_member_added($event);

        $count = $DB->count_records_select(
            'block_nudger_nudges',
            'userid = :userid AND ' . $DB->sql_compare_text('nudgetype') . ' = :nudgetype',
            ['userid' => $user->id, 'nudgetype' => 'create_team']
        );
        $this->assertEquals(0, $count);
    }

    /**
     * Test that forum_post_created does not create lecture_active nudges for courses
     * without the nudger block, even when the poster is a teacher.
     *
     * @covers \block_nudger\local\event_observer::forum_post_created
     */
    public function test_forum_post_created_skips_courses_without_nudger_block(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');

        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('forum', $forum->id, $course->id);

        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $teacher->id,
        ]);
        $post = $DB->get_record('forum_posts', ['discussion' => $discussion->id]);

        // No nudger block added to this course.
        $event = \mod_forum\event\post_created::create([
            'objectid' => $post->id,
            'context' => \context_module::instance($cm->id),
            'userid' => $teacher->id,
            'other' => [
                'discussionid' => $discussion->id,
                'forumid' => $forum->id,
                'forumtype' => 'general',
            ],
        ]);
        event_observer::forum_post_created($event);

        $count = $DB->count_records_select(
            'block_nudger_nudges',
            'courseid = :courseid AND ' . $DB->sql_compare_text('nudgetype') . ' = :nudgetype',
            ['courseid' => $course->id, 'nudgetype' => 'lecture_active']
        );
        $this->assertEquals(0, $count);
    }

    /**
     * Test that course_module_viewed does not deactivate welcome_back nudges for courses
     * without the nudger block.
     *
     * @covers \block_nudger\local\event_observer::course_module_viewed
     */
    public function test_course_module_viewed_skips_courses_without_nudger_block(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('page', $page->id, $course->id);

        $nudgeid = $this->insert_active_nudge($user->id, $course->id, 'welcome_back');

        // No nudger block added to this course.
        $event = \mod_page\event\course_module_viewed::create([
            'objectid' => $page->id,
            'courseid' => $course->id,
            'context' => \context_module::instance($cm->id),
            'userid' => $user->id,
        ]);
        event_observer::course_module_viewed($event);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, (int)$record->state);
    }

    /**
     * Test that submission_created does not deactivate welcome_back nudges for courses
     * without the nudger block.
     *
     * @covers \block_nudger\local\event_observer::submission_created
     */
    public function test_submission_created_skips_courses_without_nudger_block(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('assign', $assign->id, $course->id);

        $nudgeid = $this->insert_active_nudge($user->id, $course->id, 'welcome_back');

        // No nudger block added to this course.
        $event = \mod_assign\event\assessable_submitted::create([
            'objectid' => $assign->id,
            'context' => \context_module::instance($cm->id),
            'userid' => $user->id,
            'other' => ['submission_editable' => true],
        ]);
        event_observer::submission_created($event);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, (int)$record->state);
    }
}
