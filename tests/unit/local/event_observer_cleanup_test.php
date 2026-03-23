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
 * Unit tests for event_observer cleanup methods (user/course/group deletion).
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\local\event_observer;
use block_nudger\nudge\nudge;

/**
 * Unit tests for event_observer cleanup methods.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\local\event_observer
 */
final class event_observer_cleanup_test extends \advanced_testcase {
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
     * Insert a nudge record into the database with sensible defaults.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string $type Nudge type
     * @param array $overrides Optional field overrides
     * @return int The inserted record ID
     */
    private function insert_nudge(int $userid, int $courseid, string $type, array $overrides = []): int {
        global $DB;

        $record = array_merge([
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
        ], $overrides);

        return $DB->insert_record('block_nudger_nudges', $record);
    }

    /**
     * Insert an exam settings record.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int The inserted record ID
     */
    private function insert_exam_settings(int $userid, int $courseid): int {
        global $DB;

        return $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $userid,
            'courseid' => $courseid,
            'exam_date' => time() + 86400,
            'exam_type' => 'klausur',
            'usermodified' => $userid,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Insert a team agreement record.
     *
     * @param int $groupid Group ID
     * @param int $courseid Course ID
     * @param int $userid User ID for last_edited_by
     * @return int The inserted record ID
     */
    private function insert_team_agreement(int $groupid, int $courseid, int $userid): int {
        global $DB;

        return $DB->insert_record('block_nudger_team_agreements', [
            'groupid' => $groupid,
            'courseid' => $courseid,
            'last_edited_by' => $userid,
            'notes' => 'test agreement',
            'status' => 'saved',
            'usermodified' => $userid,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Insert a visibility record.
     *
     * @param int $cmid Course module ID
     * @param int $courseid Course ID
     * @return int The inserted record ID
     */
    private function insert_visibility(int $cmid, int $courseid): int {
        global $DB;

        return $DB->insert_record('block_nudger_visibility', [
            'cmid' => $cmid,
            'courseid' => $courseid,
            'timevisible' => time(),
        ]);
    }

    /**
     * Test that user_deleted cleans nudges and exam settings for the deleted user
     * while leaving other users' records intact.
     *
     * @covers \block_nudger\local\event_observer::user_deleted
     */
    public function test_user_deleted_cleans_nudges_and_exam_settings(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();

        // Create records for both users.
        $this->insert_nudge($user1->id, $course->id, 'welcome_back');
        $this->insert_nudge($user1->id, $course->id, 'next_steps');
        $this->insert_nudge($user2->id, $course->id, 'welcome_back');
        $this->insert_exam_settings($user1->id, $course->id);
        $this->insert_exam_settings($user2->id, $course->id);

        // Trigger user_deleted event for user1.
        $event = \core\event\user_deleted::create([
            'objectid' => $user1->id,
            'relateduserid' => $user1->id,
            'context' => \context_system::instance(),
            'other' => [
                'username' => $user1->username,
                'email' => $user1->email,
                'idnumber' => $user1->idnumber,
                'picture' => $user1->picture,
                'mnethostid' => $user1->mnethostid,
            ],
        ]);
        event_observer::user_deleted($event);

        // User1's records should be gone.
        $this->assertEquals(0, $DB->count_records('block_nudger_nudges', ['userid' => $user1->id]));
        $this->assertEquals(0, $DB->count_records('block_nudger_exam_settings', ['userid' => $user1->id]));

        // User2's records should be intact.
        $this->assertEquals(1, $DB->count_records('block_nudger_nudges', ['userid' => $user2->id]));
        $this->assertEquals(1, $DB->count_records('block_nudger_exam_settings', ['userid' => $user2->id]));
    }

    /**
     * Test that course_deleted cleans all plugin tables for the deleted course
     * while leaving other courses' records intact.
     *
     * @covers \block_nudger\local\event_observer::course_deleted
     */
    public function test_course_deleted_cleans_all_tables(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $user = $generator->create_user();
        $group1 = $generator->create_group(['courseid' => $course1->id]);
        $group2 = $generator->create_group(['courseid' => $course2->id]);

        // Create records for both courses.
        $this->insert_nudge($user->id, $course1->id, 'welcome_back');
        $this->insert_nudge($user->id, $course1->id, 'create_team', ['groupid' => $group1->id]);
        $this->insert_nudge($user->id, $course2->id, 'welcome_back');
        $this->insert_exam_settings($user->id, $course1->id);
        $this->insert_exam_settings($user->id, $course2->id);
        $this->insert_team_agreement($group1->id, $course1->id, $user->id);
        $this->insert_team_agreement($group2->id, $course2->id, $user->id);
        $this->insert_visibility(101, $course1->id);
        $this->insert_visibility(102, $course2->id);

        // Trigger course_deleted event for course1.
        $event = \core\event\course_deleted::create([
            'objectid' => $course1->id,
            'context' => \context_system::instance(),
            'other' => [
                'shortname' => $course1->shortname,
                'fullname' => $course1->fullname,
                'idnumber' => $course1->idnumber,
            ],
        ]);
        event_observer::course_deleted($event);

        // Course1 records should be gone from all tables.
        $this->assertEquals(0, $DB->count_records('block_nudger_nudges', ['courseid' => $course1->id]));
        $this->assertEquals(0, $DB->count_records('block_nudger_exam_settings', ['courseid' => $course1->id]));
        $this->assertEquals(0, $DB->count_records('block_nudger_team_agreements', ['courseid' => $course1->id]));
        $this->assertEquals(0, $DB->count_records('block_nudger_visibility', ['courseid' => $course1->id]));

        // Course2 records should be intact.
        $this->assertEquals(1, $DB->count_records('block_nudger_nudges', ['courseid' => $course2->id]));
        $this->assertEquals(1, $DB->count_records('block_nudger_exam_settings', ['courseid' => $course2->id]));
        $this->assertEquals(1, $DB->count_records('block_nudger_team_agreements', ['courseid' => $course2->id]));
        $this->assertEquals(1, $DB->count_records('block_nudger_visibility', ['courseid' => $course2->id]));
    }

    /**
     * Test that course_module_updated does not write visibility record for courses without nudger block.
     *
     * @covers \block_nudger\local\event_observer::course_module_updated
     */
    public function test_course_module_updated_skips_courses_without_nudger_block(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();

        // Create a real course module (page) in the course.
        $page = $generator->create_module('page', ['course' => $course->id, 'visible' => 1]);
        $cm = get_coursemodule_from_instance('page', $page->id, $course->id);

        // No nudger block is added to this course.
        $before = $DB->count_records('block_nudger_visibility', ['courseid' => $course->id]);

        // Trigger course_module_updated event.
        $event = \core\event\course_module_updated::create([
            'objectid' => $cm->id,
            'courseid' => $course->id,
            'context' => \context_module::instance($cm->id),
            'other' => ['modulename' => 'page', 'instanceid' => $page->id, 'name' => 'Test page'],
        ]);
        event_observer::course_module_updated($event);

        // No visibility record should have been written.
        $this->assertEquals($before, $DB->count_records('block_nudger_visibility', ['courseid' => $course->id]));
    }

    /**
     * Test that course_module_updated writes visibility record for courses with nudger block.
     *
     * @covers \block_nudger\local\event_observer::course_module_updated
     */
    public function test_course_module_updated_writes_visibility_for_courses_with_nudger_block(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Add the nudger block to the course.
        $coursecontext = \context_course::instance($course->id);
        $generator->create_block('nudger', ['parentcontextid' => $coursecontext->id]);

        // Create a visible page module.
        $page = $generator->create_module('page', ['course' => $course->id, 'visible' => 1]);
        $cm = get_coursemodule_from_instance('page', $page->id, $course->id);

        // Trigger course_module_updated event.
        $event = \core\event\course_module_updated::create([
            'objectid' => $cm->id,
            'courseid' => $course->id,
            'context' => \context_module::instance($cm->id),
            'other' => ['modulename' => 'page', 'instanceid' => $page->id, 'name' => 'Test page'],
        ]);
        event_observer::course_module_updated($event);

        // A visibility record should have been written.
        $this->assertEquals(1, $DB->count_records('block_nudger_visibility', ['cmid' => $cm->id]));
    }

    /**
     * Test that group_deleted cleans nudges and team agreements for the deleted group
     * while leaving other groups' records intact.
     *
     * @covers \block_nudger\local\event_observer::group_deleted
     */
    public function test_group_deleted_cleans_nudges_and_agreements(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $group1 = $generator->create_group(['courseid' => $course->id]);
        $group2 = $generator->create_group(['courseid' => $course->id]);

        // Create records for both groups.
        $this->insert_nudge($user->id, $course->id, 'create_team', ['groupid' => $group1->id]);
        $this->insert_nudge($user->id, $course->id, 'group_activity_reminder', ['groupid' => $group1->id]);
        $this->insert_nudge($user->id, $course->id, 'create_team', ['groupid' => $group2->id]);
        $this->insert_team_agreement($group1->id, $course->id, $user->id);
        $this->insert_team_agreement($group2->id, $course->id, $user->id);

        // Also create a nudge without groupid — should NOT be affected.
        $this->insert_nudge($user->id, $course->id, 'welcome_back');

        // Trigger group_deleted event for group1.
        $event = \core\event\group_deleted::create([
            'objectid' => $group1->id,
            'context' => \context_course::instance($course->id),
            'other' => [
                'name' => 'Group 1',
            ],
        ]);
        event_observer::group_deleted($event);

        // Group1 records should be gone.
        $this->assertEquals(0, $DB->count_records('block_nudger_nudges', ['groupid' => $group1->id]));
        $this->assertEquals(0, $DB->count_records('block_nudger_team_agreements', ['groupid' => $group1->id]));

        // Group2 records should be intact.
        $this->assertEquals(1, $DB->count_records('block_nudger_nudges', ['groupid' => $group2->id]));
        $this->assertEquals(1, $DB->count_records('block_nudger_team_agreements', ['groupid' => $group2->id]));

        // Nudge without groupid should still exist (total minus group-associated).
        $nogroupnudges = $DB->count_records_select(
            'block_nudger_nudges',
            'userid = :userid AND groupid IS NULL',
            ['userid' => $user->id]
        );
        $this->assertEquals(1, $nogroupnudges);
    }
}
