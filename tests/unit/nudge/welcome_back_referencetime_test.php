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
 * Unit tests for the welcome_back reference-time behaviour.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\nudge\welcome_back;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the welcome_back reference-time behaviour.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\welcome_back
 */
final class welcome_back_referencetime_test extends \advanced_testcase {
    /**
     * Build a welcome_back nudge whose reference time is six days ago, add two
     * new materials and three new forum posts, then set user_lastaccess to
     * "now" (as happens when the student opens the course).
     *
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass} [user, course, nudge record]
     */
    private function create_absence_scenario(): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $other = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($other->id, $course->id, 'student');
        $this->setUser($user);

        $sixdaysago = time() - (6 * DAYSECS);
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => $sixdaysago,
        ]);
        $nudgeid = welcome_back::from_task($user->id, $course->id)->write_to_db();

        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'R1']);
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'R2']);

        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgen = $generator->get_plugin_generator('mod_forum');
        for ($i = 0; $i < 3; $i++) {
            $forumgen->create_discussion((object)[
                'course' => $course->id,
                'forum' => $forum->id,
                'userid' => $other->id,
            ]);
        }

        $DB->set_field('user_lastaccess', 'timeaccess', time(), [
            'userid' => $user->id,
            'courseid' => $course->id,
        ]);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid], '*', MUST_EXIST);
        return [$user, $course, $record];
    }

    /**
     * An explicit reference time is used instead of the live user_lastaccess.
     *
     * @covers \block_nudger\nudge\welcome_back::calculate_new_materials_count
     */
    public function test_materials_count_honours_explicit_reference_time(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'R1']);
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'R2']);

        // Set lastaccess later than the materials.
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() + DAYSECS,
        ]);

        // Reference time earlier than the materials.
        $since = time() - DAYSECS;
        $count = welcome_back::calculate_new_materials_count($user->id, $course->id, $since);

        $this->assertEquals(2, $count);
    }

    /**
     * Without a reference time the live user_lastaccess is used.
     *
     * @covers \block_nudger\nudge\welcome_back::calculate_new_materials_count
     */
    public function test_materials_count_falls_back_to_live_lastaccess(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'R1']);
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'R2']);

        $count = welcome_back::calculate_new_materials_count($user->id, $course->id);

        $this->assertGreaterThanOrEqual(2, $count);
    }

    /**
     * from_task() stores the current user_lastaccess as the reference time.
     *
     * @covers \block_nudger\nudge\welcome_back::from_task
     */
    public function test_from_task_freezes_reference_time(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $sixdaysago = time() - (6 * DAYSECS);
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => $sixdaysago,
        ]);

        $nudgeid = welcome_back::from_task($user->id, $course->id)->write_to_db();
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid], '*', MUST_EXIST);

        $this->assertEquals($sixdaysago, (int)$record->referencetime);
    }

    /**
     * The shared trigger path (scheduled task and CLI) persists the reference
     * time on the created nudge.
     *
     * @covers \block_nudger\trigger\user_inactivity::trigger_welcome_back
     */
    public function test_trigger_welcome_back_persists_reference_time(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        $sixdaysago = time() - (6 * DAYSECS);
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => $sixdaysago,
        ]);

        $trigger = new \block_nudger\trigger\user_inactivity($course->id, $user->id);
        $nudgeid = $trigger->trigger_welcome_back();
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid], '*', MUST_EXIST);

        $this->assertEquals($sixdaysago, (int)$record->referencetime);
    }

    /**
     * calculate_new_forum_posts_count() honours an explicit reference time.
     *
     * @covers \block_nudger\nudge\welcome_back::calculate_new_forum_posts_count
     */
    public function test_forum_count_honours_explicit_reference_time(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $other = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($other->id, $course->id, 'student');

        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgen = $generator->get_plugin_generator('mod_forum');
        $forumgen->create_discussion((object)[
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $other->id,
        ]);

        // Set lastaccess later than the post.
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() + DAYSECS,
        ]);

        $since = time() - DAYSECS;
        $count = welcome_back::calculate_new_forum_posts_count($user->id, $course->id, $since);

        $this->assertEquals(1, $count);
    }

    /**
     * get_template_data() computes the counters against the stored reference
     * time, even after user_lastaccess has been updated to "now".
     *
     * @covers \block_nudger\nudge\welcome_back::get_t_data
     */
    public function test_template_data_uses_stored_reference_time(): void {
        $this->resetAfterTest(true);

        [$user, $course, $record] = $this->create_absence_scenario();

        $context = nudge::get_template_data($record);

        $this->assertEquals(
            get_string('welcome_back_list_materials_title', 'block_nudger', 2),
            $context['list_items'][0]['title']
        );
        $this->assertEquals(
            get_string('welcome_back_list_forum_title', 'block_nudger', 3),
            $context['list_items'][1]['title']
        );
    }

    /**
     * get_template_data() derives the absence text from the stored reference
     * time, even after user_lastaccess has been updated to "now".
     *
     * @covers \block_nudger\nudge\welcome_back::get_t_data
     */
    public function test_template_data_absence_text_uses_reference_time(): void {
        $this->resetAfterTest(true);

        [$user, $course, $record] = $this->create_absence_scenario();

        $context = nudge::get_template_data($record);

        $this->assertEquals(
            get_string('welcome_back_absence_last_week', 'block_nudger'),
            $context['absence_text']
        );
    }

    /**
     * get_detail_context() lists items against the stored reference time,
     * even after user_lastaccess has been updated to "now".
     *
     * @covers \block_nudger\nudge\welcome_back::get_detail_context
     */
    public function test_detail_context_uses_stored_reference_time(): void {
        $this->resetAfterTest(true);

        [$user, $course, $record] = $this->create_absence_scenario();

        $materials = welcome_back::get_detail_context($record, 'materials');
        $this->assertTrue($materials['hasitems']);
        $this->assertCount(2, $materials['items']);

        $forum = welcome_back::get_detail_context($record, 'forum');
        $this->assertTrue($forum['hasitems']);
        $this->assertCount(3, $forum['items']);
    }
}
