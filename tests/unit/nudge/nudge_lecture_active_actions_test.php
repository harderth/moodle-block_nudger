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
 * Unit tests for the lecture_active nudge class - template data and actions tests.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\lecture_active;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

/**
 * Unit tests for the lecture_active nudge class - template data and actions tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\lecture_active
 */
final class nudge_lecture_active_actions_test extends \advanced_testcase {
    /**
     * Test that get_template_data returns complete context with all required fields.
     *
     * @covers \block_nudger\nudge\lecture_active::get_template_data
     */
    public function test_get_template_data_returns_complete_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $teacherdata = [
            'teachername' => 'Prof. Example',
            'postcreated' => time() - (2 * HOURSECS),
            'discussionid' => 100,
            'forumid' => 200,
        ];

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'checkeditems' => json_encode($teacherdata),
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = lecture_active::get_template_data($nudgerecord);

        // Verify required fields.
        $this->assertArrayHasKey('nudgeid', $context);
        $this->assertArrayHasKey('courseid', $context);
        $this->assertArrayHasKey('userid', $context);
        $this->assertArrayHasKey('nudgetype', $context);
        $this->assertArrayHasKey('icon', $context);
        $this->assertArrayHasKey('title', $context);
        $this->assertArrayHasKey('triggerdate', $context);
        $this->assertArrayHasKey('teachername', $context);
        $this->assertArrayHasKey('hourssince', $context);
        $this->assertArrayHasKey('forumurl', $context);
        $this->assertArrayHasKey('discussionurl', $context);
        $this->assertArrayHasKey('showdiscussionbutton', $context);
        $this->assertArrayHasKey('infocontext_json', $context);

        $this->assertEquals($nudgeid, $context['nudgeid']);
        $this->assertEquals($course->id, $context['courseid']);
        $this->assertEquals('lecture_active', $context['nudgetype']);
    }

    /**
     * Test that template context contains teacher name.
     *
     * @covers \block_nudger\nudge\lecture_active::get_template_data
     */
    public function test_template_contains_teacher_name(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $teacherdata = [
            'teachername' => 'Dr. Smith',
            'postcreated' => time(),
            'discussionid' => 0,
            'forumid' => 0,
        ];

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'checkeditems' => json_encode($teacherdata),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = lecture_active::get_template_data($nudgerecord);

        $this->assertEquals('Dr. Smith', $context['teachername']);
    }

    /**
     * Test hourssince calculation is correct.
     *
     * @covers \block_nudger\nudge\lecture_active::get_template_data
     */
    public function test_hourssince_calculation(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $hoursago = 5;
        $teacherdata = [
            'teachername' => 'Prof. Time',
            'postcreated' => time() - ($hoursago * HOURSECS),
            'discussionid' => 0,
            'forumid' => 0,
        ];

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'checkeditems' => json_encode($teacherdata),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = lecture_active::get_template_data($nudgerecord);

        $this->assertEquals($hoursago, $context['hourssince']);
    }

    /**
     * Test forumurl points to forum when forum exists.
     *
     * @covers \block_nudger\nudge\lecture_active::get_template_data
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

        $teacherdata = [
            'teachername' => 'Prof. Forum',
            'postcreated' => time(),
            'discussionid' => 0,
            'forumid' => $forum->id,
        ];

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'checkeditems' => json_encode($teacherdata),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = lecture_active::get_template_data($nudgerecord);

        // With a forum, should point to forum view.
        $this->assertStringContainsString('/mod/forum/view.php?id=', $context['forumurl']);
    }

    /**
     * Test discussionurl points to discussion when discussion exists.
     *
     * @covers \block_nudger\nudge\lecture_active::get_template_data
     */
    public function test_discussionurl_with_discussion(): void {
        global $DB, $CFG;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        $discussionid = 999;
        $teacherdata = [
            'teachername' => 'Prof. Discussion',
            'postcreated' => time(),
            'discussionid' => $discussionid,
            'forumid' => 0,
        ];

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'checkeditems' => json_encode($teacherdata),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = lecture_active::get_template_data($nudgerecord);

        // With a discussion, should point to discussion view.
        $this->assertStringContainsString('/mod/forum/discuss.php?d=' . $discussionid, $context['discussionurl']);
    }

    /**
     * Test showdiscussionbutton is true when URLs are different.
     *
     * @covers \block_nudger\nudge\lecture_active::get_template_data
     */
    public function test_showdiscussionbutton_flag(): void {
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

        $discussionid = 888;
        $teacherdata = [
            'teachername' => 'Prof. Buttons',
            'postcreated' => time(),
            'discussionid' => $discussionid,
            'forumid' => $forum->id,
        ];

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'checkeditems' => json_encode($teacherdata),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = lecture_active::get_template_data($nudgerecord);

        // When both forum and discussion exist, showdiscussionbutton should be true.
        $this->assertTrue($context['showdiscussionbutton']);
        $this->assertNotEquals($context['forumurl'], $context['discussionurl']);
    }

    /**
     * Test that infocontext_json is valid JSON.
     *
     * @covers \block_nudger\nudge\lecture_active::get_template_data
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
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'checkeditems' => json_encode([]),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $context = lecture_active::get_template_data($nudgerecord);

        // Verify JSON is valid and contains expected keys.
        $decoded = json_decode($context['infocontext_json'], true);
        $this->assertNotNull($decoded);
        $this->assertArrayHasKey('data_section', $decoded);
        $this->assertArrayHasKey('purpose_section', $decoded);
        $this->assertArrayHasKey('notice_section', $decoded);
    }
}
