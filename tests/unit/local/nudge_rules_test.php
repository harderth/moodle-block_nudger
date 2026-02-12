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
 * Unit tests for the nudge_rules class.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\local\nudge_rules;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the nudge_rules class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\local\nudge_rules
 */
final class nudge_rules_test extends \advanced_testcase {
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

    // -------------------------------------------------------------------------
    // 1. count_active_nudges()
    // -------------------------------------------------------------------------

    /**
     * Test count_active_nudges returns 0 when no nudges exist.
     *
     * @covers \block_nudger\local\nudge_rules::count_active_nudges
     */
    public function test_count_active_nudges_zero_when_none(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->assertEquals(0, nudge_rules::count_active_nudges($user->id, $course->id));
    }

    /**
     * Test count_active_nudges counts pos=0 and NULL, ignores pos>0 and INACTIVE.
     *
     * @covers \block_nudger\local\nudge_rules::count_active_nudges
     */
    public function test_count_active_nudges_counts_pos_zero_and_null(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Active, pos=0 -> counted.
        $this->insert_nudge($user->id, $course->id, 'welcome_back', ['queueposition' => 0]);
        // Active, pos=NULL -> counted.
        $this->insert_nudge($user->id, $course->id, 'next_steps', ['queueposition' => null]);
        // Active, pos>0 -> NOT counted (queued).
        $this->insert_nudge($user->id, $course->id, 'forum_stats', ['queueposition' => 1]);
        // Inactive, pos=0 -> NOT counted.
        $this->insert_nudge($user->id, $course->id, 'exam_generic', [
            'queueposition' => 0,
            'state' => nudge::STATE_INACTIVE,
        ]);

        $this->assertEquals(2, nudge_rules::count_active_nudges($user->id, $course->id));
    }

    /**
     * Test count_active_nudges is scoped to user and course.
     *
     * @covers \block_nudger\local\nudge_rules::count_active_nudges
     */
    public function test_count_active_nudges_scoped_to_user_and_course(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();

        // User1/Course1: 1 nudge.
        $this->insert_nudge($user1->id, $course1->id, 'welcome_back');
        // User2/Course1: should not count for user1.
        $this->insert_nudge($user2->id, $course1->id, 'welcome_back');
        // User1/Course2: should not count for course1.
        $this->insert_nudge($user1->id, $course2->id, 'welcome_back');

        $this->assertEquals(1, nudge_rules::count_active_nudges($user1->id, $course1->id));
        $this->assertEquals(1, nudge_rules::count_active_nudges($user2->id, $course1->id));
        $this->assertEquals(1, nudge_rules::count_active_nudges($user1->id, $course2->id));
    }

    // -------------------------------------------------------------------------
    // 2. can_trigger()
    // -------------------------------------------------------------------------

    /**
     * Test can_trigger returns true when below max active nudges.
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_true_below_max(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // 0 active -> true.
        $this->assertTrue(nudge_rules::can_trigger('welcome_back', $user->id, $course->id));

        // 1 active -> true (use exam_generic so it doesn't conflict with exam_personal).
        $this->insert_nudge($user->id, $course->id, 'exam_generic');
        $this->assertTrue(nudge_rules::can_trigger('welcome_back', $user->id, $course->id));
    }

    /**
     * Test can_trigger returns 'queue' when at max active nudges.
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_queue_at_max(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // 2 active nudges (max).
        $this->insert_nudge($user->id, $course->id, 'welcome_back');
        $this->insert_nudge($user->id, $course->id, 'exam_generic');

        $this->assertEquals('queue', nudge_rules::can_trigger('forum_stats', $user->id, $course->id));
    }

    /**
     * Test can_trigger queues next_steps when welcome_back is active at pos=0.
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_queue_next_steps_with_welcome_back(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Welcome_back active at pos=0.
        $this->insert_nudge($user->id, $course->id, 'welcome_back', ['queueposition' => 0]);

        $this->assertEquals('queue', nudge_rules::can_trigger('next_steps', $user->id, $course->id));
    }

    /**
     * Test can_trigger allows next_steps when no welcome_back is active.
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_true_next_steps_without_welcome_back(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // No welcome_back at all.
        $this->assertTrue(nudge_rules::can_trigger('next_steps', $user->id, $course->id));

        // Welcome_back exists but is inactive.
        $this->insert_nudge($user->id, $course->id, 'welcome_back', [
            'state' => nudge::STATE_INACTIVE,
        ]);

        $this->assertTrue(nudge_rules::can_trigger('next_steps', $user->id, $course->id));
    }

    /**
     * Test can_trigger returns false for exam nudge when another exam type is active (including queued).
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_false_exam_when_other_exam_active(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Exam_generic active.
        $this->insert_nudge($user->id, $course->id, 'exam_generic');

        // Exam_personal should be blocked.
        $this->assertFalse(nudge_rules::can_trigger('exam_personal', $user->id, $course->id));

        // Exam_prep_activate should also be blocked.
        $this->assertFalse(nudge_rules::can_trigger('exam_prep_activate', $user->id, $course->id));
    }

    /**
     * Test can_trigger returns true for exam nudge same type (doesn't block itself).
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_true_exam_same_type(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Exam_personal active.
        $this->insert_nudge($user->id, $course->id, 'exam_personal');

        // Same type should not block itself.
        $this->assertTrue(nudge_rules::can_trigger('exam_personal', $user->id, $course->id));
    }

    /**
     * Test can_trigger returns true for forum nudges (handled separately).
     *
     * @covers \block_nudger\local\nudge_rules::can_trigger
     */
    public function test_can_trigger_true_for_forum(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // 1 active nudge, below max.
        $this->insert_nudge($user->id, $course->id, 'welcome_back');

        // Forum nudges pass can_trigger (handled via should_queue_forum_nudge).
        $this->assertTrue(nudge_rules::can_trigger('forum_stats', $user->id, $course->id));
        $this->assertTrue(nudge_rules::can_trigger('forum_activity', $user->id, $course->id));
    }

    // -------------------------------------------------------------------------
    // 3. should_queue_forum_nudge()
    // -------------------------------------------------------------------------

    /**
     * Test should_queue_forum_nudge returns false for non-forum nudges.
     *
     * @covers \block_nudger\local\nudge_rules::should_queue_forum_nudge
     */
    public function test_should_queue_forum_false_non_forum(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->assertFalse(nudge_rules::should_queue_forum_nudge('next_steps', $user->id, $course->id));
        $this->assertFalse(nudge_rules::should_queue_forum_nudge('welcome_back', $user->id, $course->id));
    }

    /**
     * Test should_queue_forum_nudge returns true when cooldown is active.
     *
     * @covers \block_nudger\local\nudge_rules::should_queue_forum_nudge
     */
    public function test_should_queue_forum_true_cooldown(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        nudge_rules::set_forum_cooldown($user->id, $course->id);

        $this->assertTrue(nudge_rules::should_queue_forum_nudge('forum_stats', $user->id, $course->id));
    }

    /**
     * Test should_queue_forum_nudge returns true when a forum nudge is already displayed.
     *
     * @covers \block_nudger\local\nudge_rules::should_queue_forum_nudge
     */
    public function test_should_queue_forum_true_forum_displayed(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // Forum nudge displayed (pos=0).
        $this->insert_nudge($user->id, $course->id, 'forum_stats', ['queueposition' => 0]);

        $this->assertTrue(nudge_rules::should_queue_forum_nudge('forum_activity', $user->id, $course->id));
    }

    /**
     * Test should_queue_forum_nudge returns false when no cooldown and no active forum.
     *
     * @covers \block_nudger\local\nudge_rules::should_queue_forum_nudge
     */
    public function test_should_queue_forum_false_no_cooldown_no_active(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // No cooldown, no active forum nudge.
        $this->assertFalse(nudge_rules::should_queue_forum_nudge('forum_stats', $user->id, $course->id));
    }

    // -------------------------------------------------------------------------
    // 4. get_next_forum_queue_position()
    // -------------------------------------------------------------------------

    /**
     * Test get_next_forum_queue_position returns 1 when queue is empty.
     *
     * @covers \block_nudger\local\nudge_rules::get_next_forum_queue_position
     */
    public function test_next_forum_queue_pos_1_when_empty(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->assertEquals(1, nudge_rules::get_next_forum_queue_position($user->id, $course->id));
    }

    /**
     * Test get_next_forum_queue_position returns max+1.
     *
     * @covers \block_nudger\local\nudge_rules::get_next_forum_queue_position
     */
    public function test_next_forum_queue_pos_max_plus_one(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Queued forum nudges at positions 1 and 3.
        $this->insert_nudge($user->id, $course->id, 'forum_stats', ['queueposition' => 1]);
        $this->insert_nudge($user->id, $course->id, 'forum_activity', ['queueposition' => 3]);

        $this->assertEquals(4, nudge_rules::get_next_forum_queue_position($user->id, $course->id));
    }

    // -------------------------------------------------------------------------
    // 5. get_next_queue_position()
    // -------------------------------------------------------------------------

    /**
     * Test get_next_queue_position returns 1 when queue is empty.
     *
     * @covers \block_nudger\local\nudge_rules::get_next_queue_position
     */
    public function test_next_queue_pos_1_when_empty(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->assertEquals(1, nudge_rules::get_next_queue_position($user->id, $course->id));
    }

    /**
     * Test get_next_queue_position returns max+1.
     *
     * @covers \block_nudger\local\nudge_rules::get_next_queue_position
     */
    public function test_next_queue_pos_max_plus_one(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Queued nudges at positions 2 and 5.
        $this->insert_nudge($user->id, $course->id, 'welcome_back', ['queueposition' => 2]);
        $this->insert_nudge($user->id, $course->id, 'next_steps', ['queueposition' => 5]);

        $this->assertEquals(6, nudge_rules::get_next_queue_position($user->id, $course->id));
    }

    // -------------------------------------------------------------------------
    // 6. enforce_forum_queue_limit()
    // -------------------------------------------------------------------------

    /**
     * Test enforce_forum_queue_limit is noop when at limit (5).
     *
     * @covers \block_nudger\local\nudge_rules::enforce_forum_queue_limit
     */
    public function test_enforce_forum_limit_noop_at_5(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Insert 5 queued forum nudges.
        $forumtypes = ['forum_stats', 'forum_activity', 'forum_reaction', 'early_questions', 'lecture_active'];
        for ($i = 0; $i < 5; $i++) {
            $this->insert_nudge($user->id, $course->id, $forumtypes[$i], ['queueposition' => $i + 1]);
        }

        nudge_rules::enforce_forum_queue_limit($user->id, $course->id);

        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
             WHERE userid = :userid AND courseid = :courseid AND queueposition > 0",
            ['userid' => $user->id, 'courseid' => $course->id]
        );
        $this->assertEquals(5, $count);
    }

    /**
     * Test enforce_forum_queue_limit deletes oldest when above limit.
     *
     * @covers \block_nudger\local\nudge_rules::enforce_forum_queue_limit
     */
    public function test_enforce_forum_limit_deletes_oldest_at_6(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Insert 6 queued forum nudges; oldest has lowest timecreated.
        $basetime = time() - 600;
        $forumtypes = ['forum_stats', 'forum_activity', 'forum_reaction', 'early_questions', 'lecture_active', 'forum_stats'];
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            $ids[] = $this->insert_nudge($user->id, $course->id, $forumtypes[$i], [
                'queueposition' => $i + 1,
                'timecreated' => $basetime + ($i * 10),
            ]);
        }

        nudge_rules::enforce_forum_queue_limit($user->id, $course->id);
        $this->resetDebugging();

        // Oldest (first) should be deleted.
        $this->assertFalse($DB->record_exists('block_nudger_nudges', ['id' => $ids[0]]));
        // 5 should remain.
        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
             WHERE userid = :userid AND courseid = :courseid AND queueposition > 0",
            ['userid' => $user->id, 'courseid' => $course->id]
        );
        $this->assertEquals(5, $count);
    }

    /**
     * Test enforce_forum_queue_limit ignores non-forum nudges.
     *
     * @covers \block_nudger\local\nudge_rules::enforce_forum_queue_limit
     */
    public function test_enforce_forum_limit_ignores_non_forum(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Insert 6 queued non-forum nudges.
        for ($i = 0; $i < 6; $i++) {
            $this->insert_nudge($user->id, $course->id, 'welcome_back', ['queueposition' => $i + 1]);
        }

        nudge_rules::enforce_forum_queue_limit($user->id, $course->id);

        // All 6 should remain (non-forum).
        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
             WHERE userid = :userid AND courseid = :courseid AND queueposition > 0",
            ['userid' => $user->id, 'courseid' => $course->id]
        );
        $this->assertEquals(6, $count);
    }

    // -------------------------------------------------------------------------
    // 7. enforce_queue_limit()
    // -------------------------------------------------------------------------

    /**
     * Test enforce_queue_limit is noop when at limit (5).
     *
     * @covers \block_nudger\local\nudge_rules::enforce_queue_limit
     */
    public function test_enforce_queue_limit_noop_at_5(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        for ($i = 0; $i < 5; $i++) {
            $this->insert_nudge($user->id, $course->id, 'welcome_back', ['queueposition' => $i + 1]);
        }

        nudge_rules::enforce_queue_limit($user->id, $course->id);

        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
             WHERE userid = :userid AND courseid = :courseid AND queueposition > 0",
            ['userid' => $user->id, 'courseid' => $course->id]
        );
        $this->assertEquals(5, $count);
    }

    /**
     * Test enforce_queue_limit deletes oldest when above limit.
     *
     * @covers \block_nudger\local\nudge_rules::enforce_queue_limit
     */
    public function test_enforce_queue_limit_deletes_oldest_at_6(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $basetime = time() - 600;
        $ids = [];
        for ($i = 0; $i < 6; $i++) {
            $ids[] = $this->insert_nudge($user->id, $course->id, 'welcome_back', [
                'queueposition' => $i + 1,
                'timecreated' => $basetime + ($i * 10),
            ]);
        }

        nudge_rules::enforce_queue_limit($user->id, $course->id);
        $this->resetDebugging();

        $this->assertFalse($DB->record_exists('block_nudger_nudges', ['id' => $ids[0]]));
        $count = $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
             WHERE userid = :userid AND courseid = :courseid AND queueposition > 0",
            ['userid' => $user->id, 'courseid' => $course->id]
        );
        $this->assertEquals(5, $count);
    }

    // -------------------------------------------------------------------------
    // 8. Forum Cooldown
    // -------------------------------------------------------------------------

    /**
     * Test set_forum_cooldown then has_forum_cooldown returns true.
     *
     * @covers \block_nudger\local\nudge_rules::set_forum_cooldown
     * @covers \block_nudger\local\nudge_rules::has_forum_cooldown
     */
    public function test_set_has_forum_cooldown(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        nudge_rules::set_forum_cooldown($user->id, $course->id);
        $this->assertTrue(nudge_rules::has_forum_cooldown($user->id, $course->id));
    }

    /**
     * Test forum cooldown returns false when expired.
     *
     * @covers \block_nudger\local\nudge_rules::has_forum_cooldown
     */
    public function test_forum_cooldown_false_when_expired(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // Set cooldown to a past timestamp.
        set_user_preference("block_nudger_forum_cooldown_{$course->id}", time() - 1, $user->id);

        $this->assertFalse(nudge_rules::has_forum_cooldown($user->id, $course->id));
    }

    /**
     * Test clear_forum_cooldown resets cooldown.
     *
     * @covers \block_nudger\local\nudge_rules::clear_forum_cooldown
     */
    public function test_clear_forum_cooldown(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        nudge_rules::set_forum_cooldown($user->id, $course->id);
        $this->assertTrue(nudge_rules::has_forum_cooldown($user->id, $course->id));

        nudge_rules::clear_forum_cooldown($user->id, $course->id);
        $this->assertFalse(nudge_rules::has_forum_cooldown($user->id, $course->id));
    }

    /**
     * Test forum cooldown is scoped to course.
     *
     * @covers \block_nudger\local\nudge_rules::has_forum_cooldown
     */
    public function test_forum_cooldown_scoped_to_course(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $coursea = $generator->create_course();
        $courseb = $generator->create_course();
        $this->setUser($user);

        nudge_rules::set_forum_cooldown($user->id, $coursea->id);

        $this->assertTrue(nudge_rules::has_forum_cooldown($user->id, $coursea->id));
        $this->assertFalse(nudge_rules::has_forum_cooldown($user->id, $courseb->id));
    }

    // -------------------------------------------------------------------------
    // 9. Global Cooldown
    // -------------------------------------------------------------------------

    /**
     * Test set_cooldown then has_cooldown returns true.
     *
     * @covers \block_nudger\local\nudge_rules::set_cooldown
     * @covers \block_nudger\local\nudge_rules::has_cooldown
     */
    public function test_set_has_cooldown(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        nudge_rules::set_cooldown($user->id, $course->id);
        $this->assertTrue(nudge_rules::has_cooldown($user->id, $course->id));
    }

    /**
     * Test global cooldown returns false when expired.
     *
     * @covers \block_nudger\local\nudge_rules::has_cooldown
     */
    public function test_cooldown_false_when_expired(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // Set cooldown to a past timestamp.
        set_user_preference("block_nudger_cooldown_{$course->id}", time() - 1, $user->id);

        $this->assertFalse(nudge_rules::has_cooldown($user->id, $course->id));
    }

    /**
     * Test clear_cooldown resets cooldown.
     *
     * @covers \block_nudger\local\nudge_rules::clear_cooldown
     */
    public function test_clear_cooldown(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        nudge_rules::set_cooldown($user->id, $course->id);
        $this->assertTrue(nudge_rules::has_cooldown($user->id, $course->id));

        nudge_rules::clear_cooldown($user->id, $course->id);
        $this->assertFalse(nudge_rules::has_cooldown($user->id, $course->id));
    }

    // -------------------------------------------------------------------------
    // 10. Disabled
    // -------------------------------------------------------------------------

    /**
     * Test is_disabled returns false by default.
     *
     * @covers \block_nudger\local\nudge_rules::is_disabled
     */
    public function test_is_disabled_false_default(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->assertFalse(nudge_rules::is_disabled($user->id, $course->id));
    }

    /**
     * Test set_disabled enables and disables.
     *
     * @covers \block_nudger\local\nudge_rules::set_disabled
     * @covers \block_nudger\local\nudge_rules::is_disabled
     */
    public function test_set_disabled(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        nudge_rules::set_disabled($user->id, $course->id, true);
        $this->assertTrue(nudge_rules::is_disabled($user->id, $course->id));

        nudge_rules::set_disabled($user->id, $course->id, false);
        $this->assertFalse(nudge_rules::is_disabled($user->id, $course->id));
    }

    /**
     * Test clear_disabled resets to false.
     *
     * @covers \block_nudger\local\nudge_rules::clear_disabled
     */
    public function test_clear_disabled(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        nudge_rules::set_disabled($user->id, $course->id, true);
        $this->assertTrue(nudge_rules::is_disabled($user->id, $course->id));

        nudge_rules::clear_disabled($user->id, $course->id);
        $this->assertFalse(nudge_rules::is_disabled($user->id, $course->id));
    }

    // -------------------------------------------------------------------------
    // 11. advance_forum_queue()
    // -------------------------------------------------------------------------

    /**
     * Test advance_forum_queue returns false when cooldown is active.
     *
     * @covers \block_nudger\local\nudge_rules::advance_forum_queue
     */
    public function test_advance_forum_queue_false_cooldown(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // Set cooldown.
        nudge_rules::set_forum_cooldown($user->id, $course->id);

        // Queue a forum nudge.
        $this->insert_nudge($user->id, $course->id, 'forum_stats', ['queueposition' => 1]);

        $this->assertFalse(nudge_rules::advance_forum_queue($user->id, $course->id));
    }

    /**
     * Test advance_forum_queue returns false when a forum nudge is already displayed.
     *
     * @covers \block_nudger\local\nudge_rules::advance_forum_queue
     */
    public function test_advance_forum_queue_false_forum_displayed(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // Forum nudge displayed.
        $this->insert_nudge($user->id, $course->id, 'forum_stats', ['queueposition' => 0]);
        // Queued forum nudge.
        $this->insert_nudge($user->id, $course->id, 'forum_activity', ['queueposition' => 1]);

        $this->assertFalse(nudge_rules::advance_forum_queue($user->id, $course->id));
    }

    /**
     * Test advance_forum_queue promotes next queued nudge.
     *
     * @covers \block_nudger\local\nudge_rules::advance_forum_queue
     */
    public function test_advance_forum_queue_promotes(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // No displayed forum nudge, no cooldown.
        $queuedid = $this->insert_nudge($user->id, $course->id, 'forum_stats', ['queueposition' => 1]);

        $this->assertTrue(nudge_rules::advance_forum_queue($user->id, $course->id));

        $record = $DB->get_record('block_nudger_nudges', ['id' => $queuedid]);
        $this->assertEquals(0, (int)$record->queueposition);
    }

    /**
     * Test advance_forum_queue returns false when queue is empty.
     *
     * @covers \block_nudger\local\nudge_rules::advance_forum_queue
     */
    public function test_advance_forum_queue_false_empty(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        $this->assertFalse(nudge_rules::advance_forum_queue($user->id, $course->id));
    }

    // -------------------------------------------------------------------------
    // 12. advance_queue()
    // -------------------------------------------------------------------------

    /**
     * Test advance_queue returns false when global cooldown is active.
     *
     * @covers \block_nudger\local\nudge_rules::advance_queue
     */
    public function test_advance_queue_false_cooldown(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        nudge_rules::set_cooldown($user->id, $course->id);

        $this->insert_nudge($user->id, $course->id, 'welcome_back', ['queueposition' => 1]);

        $this->assertFalse(nudge_rules::advance_queue($user->id, $course->id));
    }

    /**
     * Test advance_queue returns false when max active nudges reached.
     *
     * @covers \block_nudger\local\nudge_rules::advance_queue
     */
    public function test_advance_queue_false_max_active(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // 2 active nudges (max).
        $this->insert_nudge($user->id, $course->id, 'welcome_back', ['queueposition' => 0]);
        $this->insert_nudge($user->id, $course->id, 'next_steps', ['queueposition' => 0]);

        // Queued nudge.
        $this->insert_nudge($user->id, $course->id, 'exam_generic', ['queueposition' => 1]);

        $this->assertFalse(nudge_rules::advance_queue($user->id, $course->id));
    }

    /**
     * Test advance_queue promotes nudge when trigger class does not exist.
     *
     * @covers \block_nudger\local\nudge_rules::advance_queue
     */
    public function test_advance_queue_promotes_no_trigger_class(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // Nudge with nonexistent trigger class -> direct promotion.
        $queuedid = $this->insert_nudge($user->id, $course->id, 'test_nonexistent', ['queueposition' => 1]);

        $this->assertTrue(nudge_rules::advance_queue($user->id, $course->id));

        $record = $DB->get_record('block_nudger_nudges', ['id' => $queuedid]);
        $this->assertEquals(0, (int)$record->queueposition);
    }

    /**
     * Test advance_queue deletes nudge when trigger check fails.
     *
     * @covers \block_nudger\local\nudge_rules::advance_queue
     */
    public function test_advance_queue_deletes_failed_trigger(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // Forum_stats trigger exists but check() will fail (no forum data).
        $queuedid = $this->insert_nudge($user->id, $course->id, 'forum_stats', ['queueposition' => 1]);

        $result = nudge_rules::advance_queue($user->id, $course->id);

        // Nudge should be deleted (trigger failed) and result is false (nothing to promote).
        $this->assertFalse($DB->record_exists('block_nudger_nudges', ['id' => $queuedid]));
        $this->assertFalse($result);
    }

    /**
     * Test advance_queue skips failed trigger and promotes next valid nudge.
     *
     * @covers \block_nudger\local\nudge_rules::advance_queue
     */
    public function test_advance_queue_skips_failed_promotes_next(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // First: forum_stats with existing trigger that will fail check().
        $failedid = $this->insert_nudge($user->id, $course->id, 'forum_stats', [
            'queueposition' => 1,
            'timecreated' => time() - 100,
        ]);
        // Second: nonexistent trigger class -> direct promotion.
        $promotedid = $this->insert_nudge($user->id, $course->id, 'test_nonexistent', [
            'queueposition' => 2,
            'timecreated' => time() - 50,
        ]);

        $this->resetDebugging();
        $this->assertTrue(nudge_rules::advance_queue($user->id, $course->id));
        $this->resetDebugging();

        // First should be deleted.
        $this->assertFalse($DB->record_exists('block_nudger_nudges', ['id' => $failedid]));
        // Second should be promoted.
        $record = $DB->get_record('block_nudger_nudges', ['id' => $promotedid]);
        $this->assertEquals(0, (int)$record->queueposition);
    }

    // -------------------------------------------------------------------------
    // 13. Edge Cases
    // -------------------------------------------------------------------------

    /**
     * Test forum and global cooldowns are independent.
     *
     * @covers \block_nudger\local\nudge_rules::has_forum_cooldown
     * @covers \block_nudger\local\nudge_rules::has_cooldown
     */
    public function test_cooldowns_independent(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        // Set only forum cooldown.
        nudge_rules::set_forum_cooldown($user->id, $course->id);

        $this->assertTrue(nudge_rules::has_forum_cooldown($user->id, $course->id));
        $this->assertFalse(nudge_rules::has_cooldown($user->id, $course->id));

        // Set only global cooldown and clear forum.
        nudge_rules::clear_forum_cooldown($user->id, $course->id);
        nudge_rules::set_cooldown($user->id, $course->id);

        $this->assertFalse(nudge_rules::has_forum_cooldown($user->id, $course->id));
        $this->assertTrue(nudge_rules::has_cooldown($user->id, $course->id));
    }

    /**
     * Test advance_queue returns false when queue is empty.
     *
     * @covers \block_nudger\local\nudge_rules::advance_queue
     */
    public function test_advance_queue_false_empty(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $this->setUser($user);

        $this->assertFalse(nudge_rules::advance_queue($user->id, $course->id));
    }
}
