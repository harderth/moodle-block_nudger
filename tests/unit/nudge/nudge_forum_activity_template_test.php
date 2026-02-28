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
 * Unit tests for the forum_activity nudge class - template data tests.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\nudge\forum_activity;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the forum_activity nudge class - template data, URL, and formatting tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\forum_activity
 */
final class nudge_forum_activity_template_test extends \advanced_testcase {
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
        $this->assertArrayHasKey('stats_text', $context);
        $this->assertArrayHasKey('disclaimer', $context);
        $this->assertArrayHasKey('question', $context);
        $this->assertArrayHasKey('options', $context);
        $this->assertArrayHasKey('forumurl', $context);
        $this->assertArrayHasKey('infocontext_json', $context);

        $this->assertEquals($nudgeid, $context['nudgeid']);
        $this->assertEquals($course->id, $context['courseid']);
        $this->assertEquals('forum_activity', $context['nudgetype']);
    }

    /**
     * Test stats_text contains anonymized activity description.
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
     */
    public function test_stats_text_contains_anonymized_text(): void {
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
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = forum_activity::get_template_data($nudgerecord);

        // Stats text should contain the anonymized activity description.
        $this->assertNotEmpty($context['stats_text']);
        $this->assertEquals(
            get_string('forum_activity_stats_anonymized', 'block_nudger'),
            $context['stats_text']
        );
    }

    /**
     * Test disclaimer text is present in template data.
     *
     * @covers \block_nudger\nudge\forum_activity::get_template_data
     */
    public function test_disclaimer_text_present(): void {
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

        // Disclaimer text should be present.
        $this->assertNotEmpty($context['disclaimer']);
        $this->assertEquals(
            get_string('forum_activity_disclaimer', 'block_nudger'),
            $context['disclaimer']
        );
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
        global $DB;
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
        $this->assertStringContainsString('hour', $context['triggerdate']);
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
