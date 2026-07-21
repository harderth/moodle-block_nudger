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
 * Unit tests for the forum_stats nudge class - template data and actions.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\forum_stats;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

/**
 * Unit tests for the forum_stats nudge class - template data and actions.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\forum_stats
 */
final class nudge_forum_stats_actions_test extends \advanced_testcase {
    /**
     * Test that forumurl points to forum or course page.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_forumurl_fallback_to_course(): void {
        global $DB;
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
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create a forum in the course.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forumgenerator->create_instance(['course' => $course->id]);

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
        $this->assertStringContainsString('hour', $context['triggerdate']);
    }

    /**
     * Test triggerdate field shows minutes for recent nudges.
     *
     * @covers \block_nudger\nudge\forum_stats::get_template_data
     */
    public function test_triggerdate_formatting_minutes(): void {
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

        // Triggerdate should show minutes.
        $this->assertNotEmpty($context['triggerdate']);
        $this->assertStringContainsString('min', $context['triggerdate']);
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
        $this->assertCount(3, $context['stats']);
        $this->assertEquals(0, $context['stats'][0]['value']); // Questions.
        $this->assertEquals(0, $context['stats'][1]['value']); // Answers.
        $this->assertEquals('-', $context['stats'][2]['value']); // Response time (no data).
    }
}
