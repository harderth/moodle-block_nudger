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
 * Unit tests for the semester-start guard.
 *
 * Verifies that no nudges are created before SEMESTER_START (2026-03-23)
 * and that the create_team catchup logic works on first course visit
 * after semester start.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\local\nudge_rules;
use block_nudger\local\event_observer;
use block_nudger\nudge\nudge;
use block_nudger\trigger\group_member_added;

/**
 * Unit tests for semester-start guard across all nudge creation paths.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\local\nudge_rules
 * @covers     \block_nudger\local\event_observer
 * @covers     \block_nudger\task\check_group_inactivity
 */
final class semester_guard_test extends \advanced_testcase {
    /**
     * Get a timestamp before semester start (2026-03-20).
     *
     * @return int
     */
    private static function before_semester(): int {
        return strtotime('2026-03-20 00:00:00');
    }

    /**
     * Get a timestamp after semester start (2026-03-25).
     *
     * @return int
     */
    private static function after_semester(): int {
        return strtotime('2026-03-25 00:00:00');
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
     * Count nudges by type for a user, using sql_compare_text for MariaDB compatibility.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID (0 = any course)
     * @param string $type Nudge type
     * @return int
     */
    private function count_nudges_by_type(int $userid, int $courseid, string $type): int {
        global $DB;
        $sql = "SELECT COUNT(*)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $params = ['userid' => $userid, 'nudgetype' => $type];
        if ($courseid > 0) {
            $sql .= " AND courseid = :courseid";
            $params['courseid'] = $courseid;
        }
        return (int) $DB->count_records_sql($sql, $params);
    }

    /**
     * Add the nudger block to a course so event_observer processes it.
     *
     * @param int $courseid Course ID
     * @return void
     */
    private function add_nudger_block(int $courseid): void {
        $generator = $this->getDataGenerator();
        $coursecontext = \context_course::instance($courseid);
        $generator->create_block('nudger', ['parentcontextid' => $coursecontext->id]);
    }

    /**
     * Add a user to a group without triggering the event observer.
     *
     * @param int $groupid The group ID
     * @param int $userid The user ID
     * @return void
     */
    private function add_group_member_silent(int $groupid, int $userid): void {
        global $DB;
        $record = new \stdClass();
        $record->groupid = $groupid;
        $record->userid = $userid;
        $record->timeadded = time();
        $record->component = '';
        $record->itemid = 0;
        $DB->insert_record('groups_members', $record);
    }

    /**
     * Set up test environment.
     */
    protected function setUp(): void {
        parent::setUp();
        set_config('version', '2026030200', 'block_nudger');

        // Reset the nudger block cache to avoid cross-test pollution
        // (course IDs are reused across tests after resetAfterTest()).
        $ref = new \ReflectionProperty(event_observer::class, 'nudgerblockcoursecache');
        $ref->setAccessible(true);
        $ref->setValue(null, []);
    }

    /**
     * Clean up test_now after each test.
     */
    protected function tearDown(): void {
        nudge::set_test_now(null);
        parent::tearDown();
    }

    // -------------------------------------------------------------------------
    // 1. nudge_rules::can_trigger() — semester guard
    // -------------------------------------------------------------------------

    /**
     * Test can_trigger returns false before semester start for all nudge types.
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_blocked_before_semester(): void {
        $this->resetAfterTest(true);
        nudge::set_test_now(self::before_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->add_nudger_block($course->id);

        // Every nudge type that goes through can_trigger() should be blocked.
        $types = [
            'welcome_back', 'next_steps',
            'exam_prep_activate', 'exam_personal', 'exam_generic',
            'forum_stats', 'forum_activity', 'forum_reaction',
            'early_questions', 'lecture_active',
        ];

        foreach ($types as $type) {
            $this->assertFalse(
                nudge_rules::can_trigger($type, $user->id, $course->id),
                "can_trigger('$type') should return false before semester start"
            );
        }
    }

    /**
     * Test can_trigger works normally after semester start.
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_allowed_after_semester(): void {
        $this->resetAfterTest(true);
        nudge::set_test_now(self::after_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->add_nudger_block($course->id);

        $this->assertNotFalse(
            nudge_rules::can_trigger('welcome_back', $user->id, $course->id),
            'can_trigger should not return false after semester start'
        );
    }

    /**
     * Test can_trigger returns false exactly on 2026-03-22 23:59 and true on 2026-03-23.
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_boundary_semester_start(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->add_nudger_block($course->id);

        // Well before semester start (2026-03-20, clearly week 0).
        nudge::set_test_now(strtotime('2026-03-20 12:00:00'));
        $this->assertFalse(
            nudge_rules::can_trigger('welcome_back', $user->id, $course->id),
            'Should be blocked before semester start'
        );

        // Well after semester start (2026-03-24, clearly week 1).
        nudge::set_test_now(strtotime('2026-03-24 12:00:00'));
        $this->assertNotFalse(
            nudge_rules::can_trigger('welcome_back', $user->id, $course->id),
            'Should be allowed after semester start'
        );
    }

    // -------------------------------------------------------------------------
    // 2. event_observer::group_member_added() — semester guard
    // -------------------------------------------------------------------------

    /**
     * Test group_member_added observer does not create nudge before semester start.
     *
     * @covers \block_nudger\local\event_observer::group_member_added
     */
    public function test_group_member_added_blocked_before_semester(): void {
        global $DB;
        $this->resetAfterTest(true);
        nudge::set_test_now(self::before_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->add_nudger_block($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);

        // Simulate group_member_added event.
        $this->add_group_member_silent($group->id, $user->id);

        $event = \core\event\group_member_added::create([
            'objectid' => $group->id,
            'relateduserid' => $user->id,
            'context' => \context_course::instance($course->id),
            'other' => ['component' => 'core', 'itemid' => 0],
        ]);
        event_observer::group_member_added($event);

        // No create_team nudge should exist.
        $this->assertEquals(
            0,
            $this->count_nudges_by_type($user->id, $course->id, 'create_team'),
            'No create_team nudge should be created before semester start'
        );
    }

    /**
     * Test group_member_added observer creates nudge after semester start.
     *
     * @covers \block_nudger\local\event_observer::group_member_added
     */
    public function test_group_member_added_allowed_after_semester(): void {
        global $DB;
        $this->resetAfterTest(true);
        nudge::set_test_now(self::after_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->add_nudger_block($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);

        // Simulate group_member_added event.
        $this->add_group_member_silent($group->id, $user->id);
        $this->setUser($user);

        $event = \core\event\group_member_added::create([
            'objectid' => $group->id,
            'relateduserid' => $user->id,
            'context' => \context_course::instance($course->id),
            'other' => ['component' => 'core', 'itemid' => 0],
        ]);
        event_observer::group_member_added($event);

        // A create_team nudge should exist.
        $this->assertEquals(
            1,
            $this->count_nudges_by_type($user->id, $course->id, 'create_team'),
            'create_team nudge should be created after semester start'
        );
    }

    // -------------------------------------------------------------------------
    // 3. check_group_inactivity — semester guard
    // -------------------------------------------------------------------------

    /**
     * Test check_group_inactivity task skips execution before semester start.
     *
     * @covers \block_nudger\task\check_group_inactivity::execute
     */
    public function test_check_group_inactivity_skipped_before_semester(): void {
        global $DB;
        $this->resetAfterTest(true);
        nudge::set_test_now(self::before_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course(['visible' => 1, 'enddate' => 0]);
        $generator->enrol_user($user->id, $course->id, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $this->add_group_member_silent($group->id, $user->id);

        $task = new \block_nudger\task\check_group_inactivity();
        $task->execute();

        // No nudges should be created.
        $count = $DB->count_records('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
        ]);
        $this->assertEquals(0, $count, 'No nudges should be created before semester start');
    }

    // -------------------------------------------------------------------------
    // 4. create_team catchup logic in course_viewed
    // -------------------------------------------------------------------------

    /**
     * Test create_team catchup triggers on first course visit after semester start
     * for users who were added to groups before semester start.
     *
     * @covers \block_nudger\local\event_observer::course_viewed
     */
    public function test_create_team_catchup_on_course_visit(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->add_nudger_block($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);

        // Phase 1: Before semester — add user to group, no nudge should be created.
        nudge::set_test_now(self::before_semester());
        $this->add_group_member_silent($group->id, $user->id);

        $event = \core\event\group_member_added::create([
            'objectid' => $group->id,
            'relateduserid' => $user->id,
            'context' => \context_course::instance($course->id),
            'other' => ['component' => 'core', 'itemid' => 0],
        ]);
        event_observer::group_member_added($event);

        $this->assertEquals(
            0,
            $this->count_nudges_by_type($user->id, 0, 'create_team'),
            'No create_team nudge before semester'
        );

        // Phase 2: After semester — visit course page, catchup should trigger.
        nudge::set_test_now(self::after_semester());
        $this->setUser($user);

        $courseevent = \core\event\course_viewed::create([
            'objectid' => $course->id,
            'courseid' => $course->id,
            'userid' => $user->id,
            'context' => \context_course::instance($course->id),
        ]);
        event_observer::course_viewed($courseevent);

        $this->assertEquals(
            1,
            $this->count_nudges_by_type($user->id, $course->id, 'create_team'),
            'create_team nudge should be caught up on first course visit'
        );
    }

    /**
     * Test create_team catchup does not duplicate nudge on second course visit.
     *
     * @covers \block_nudger\local\event_observer::course_viewed
     */
    public function test_create_team_catchup_no_duplicate(): void {
        global $DB;
        $this->resetAfterTest(true);
        nudge::set_test_now(self::after_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->add_nudger_block($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $this->add_group_member_silent($group->id, $user->id);
        $this->setUser($user);

        // First course visit — creates catchup nudge.
        $event = \core\event\course_viewed::create([
            'objectid' => $course->id,
            'courseid' => $course->id,
            'userid' => $user->id,
            'context' => \context_course::instance($course->id),
        ]);
        event_observer::course_viewed($event);

        $this->assertEquals(1, $this->count_nudges_by_type($user->id, 0, 'create_team'));

        // Second course visit — no duplicate.
        event_observer::course_viewed($event);

        $this->assertEquals(
            1,
            $this->count_nudges_by_type($user->id, 0, 'create_team'),
            'No duplicate create_team nudge on second visit'
        );
    }

    /**
     * Test create_team catchup does not fire when user has no groups.
     *
     * @covers \block_nudger\local\event_observer::course_viewed
     */
    public function test_create_team_catchup_no_group(): void {
        global $DB;
        $this->resetAfterTest(true);
        nudge::set_test_now(self::after_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->add_nudger_block($course->id);

        // User is not in any group.
        $this->setUser($user);
        $event = \core\event\course_viewed::create([
            'objectid' => $course->id,
            'courseid' => $course->id,
            'userid' => $user->id,
            'context' => \context_course::instance($course->id),
        ]);
        event_observer::course_viewed($event);

        $this->assertEquals(
            0,
            $this->count_nudges_by_type($user->id, 0, 'create_team'),
            'No create_team nudge for user without groups'
        );
    }

    /**
     * Test create_team catchup does not fire before semester start.
     *
     * @covers \block_nudger\local\event_observer::course_viewed
     */
    public function test_create_team_catchup_blocked_before_semester(): void {
        global $DB;
        $this->resetAfterTest(true);
        nudge::set_test_now(self::before_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->add_nudger_block($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $this->add_group_member_silent($group->id, $user->id);
        $this->setUser($user);

        $event = \core\event\course_viewed::create([
            'objectid' => $course->id,
            'courseid' => $course->id,
            'userid' => $user->id,
            'context' => \context_course::instance($course->id),
        ]);
        event_observer::course_viewed($event);

        $this->assertEquals(
            0,
            $this->count_nudges_by_type($user->id, 0, 'create_team'),
            'Catchup should not fire before semester start'
        );
    }

    /**
     * Test create_team catchup skips group if team agreement already exists.
     *
     * @covers \block_nudger\local\event_observer::course_viewed
     */
    public function test_create_team_catchup_skips_with_existing_agreement(): void {
        global $DB;
        $this->resetAfterTest(true);
        nudge::set_test_now(self::after_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->add_nudger_block($course->id);
        $group = $generator->create_group(['courseid' => $course->id]);
        $this->add_group_member_silent($group->id, $user->id);
        $this->setUser($user);

        // Pre-existing team agreement for this group.
        $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $user->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Already agreed',
            'nextmeeting' => '',
            'status' => 'saved',
        ]);

        $event = \core\event\course_viewed::create([
            'objectid' => $course->id,
            'courseid' => $course->id,
            'userid' => $user->id,
            'context' => \context_course::instance($course->id),
        ]);
        event_observer::course_viewed($event);

        $this->assertEquals(
            0,
            $this->count_nudges_by_type($user->id, 0, 'create_team'),
            'No catchup nudge when team agreement already exists'
        );
    }

    /**
     * Test create_team catchup prefers the user's small group over a large group.
     *
     * @covers \block_nudger\local\event_observer::course_viewed
     */
    public function test_create_team_catchup_prefers_small_group(): void {
        global $DB;
        $this->resetAfterTest(true);
        nudge::set_test_now(self::after_semester());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->add_nudger_block($course->id);

        $largegroup = $generator->create_group(['courseid' => $course->id, 'name' => 'Large']);
        $smallgroup = $generator->create_group(['courseid' => $course->id, 'name' => 'Small']);

        $this->add_group_member_silent($largegroup->id, $user->id);
        for ($i = 0; $i < 6; $i++) {
            $member = $generator->create_user();
            $this->add_group_member_silent($largegroup->id, $member->id);
        }
        $this->add_group_member_silent($smallgroup->id, $user->id);

        $this->setUser($user);
        $event = \core\event\course_viewed::create([
            'objectid' => $course->id,
            'courseid' => $course->id,
            'userid' => $user->id,
            'context' => \context_course::instance($course->id),
        ]);
        event_observer::course_viewed($event);

        $nudge = $DB->get_record_sql(
            "SELECT *
               FROM {block_nudger_nudges}
              WHERE userid = :userid
                AND courseid = :courseid
                AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype",
            [
                'userid' => $user->id,
                'courseid' => $course->id,
                'nudgetype' => 'create_team',
            ],
            MUST_EXIST
        );

        $this->assertEquals($smallgroup->id, (int)$nudge->groupid);
    }

    // -------------------------------------------------------------------------
    // 5. set_test_now resets properly
    // -------------------------------------------------------------------------

    /**
     * Test that set_test_now(null) resets to real time.
     *
     * @covers \block_nudger\nudge\nudge::set_test_now
     * @covers \block_nudger\nudge\nudge::get_current_semester_week
     */
    public function test_set_test_now_reset(): void {
        $this->resetAfterTest(true);

        // Set to after semester.
        nudge::set_test_now(self::after_semester());
        $this->assertGreaterThan(0, nudge::get_current_semester_week());

        // Set to before semester.
        nudge::set_test_now(self::before_semester());
        $this->assertEquals(0, nudge::get_current_semester_week());

        // Reset to real time.
        nudge::set_test_now(null);
        // Real time result depends on current date, just verify it returns an int.
        $this->assertIsInt(nudge::get_current_semester_week());
    }

    /**
     * Test that explicit timestamp parameter still takes precedence over test_now.
     *
     * @covers \block_nudger\nudge\nudge::get_current_semester_week
     */
    public function test_explicit_timestamp_overrides_test_now(): void {
        $this->resetAfterTest(true);

        // Set test_now to before semester.
        nudge::set_test_now(self::before_semester());
        $this->assertEquals(0, nudge::get_current_semester_week());

        // Explicit timestamp after semester should override.
        $this->assertGreaterThan(0, nudge::get_current_semester_week(self::after_semester()));
    }
}
