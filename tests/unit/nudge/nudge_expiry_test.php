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
 * Unit tests for nudge expiry dates (dateexpires) set by from_trigger().
 *
 * Verifies that each nudge type sets the correct expiry duration
 * when created via from_trigger().
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\nudge\nudge;
use block_nudger\nudge\welcome_back;
use block_nudger\nudge\next_steps;
use block_nudger\nudge\forum_stats;
use block_nudger\nudge\forum_reaction;
use block_nudger\nudge\early_questions;
use block_nudger\nudge\exam_generic;
use block_nudger\nudge\group_activity_reminder;
use block_nudger\nudge\exam_prep_activate;

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// Load mock trigger classes.
require_once(__DIR__ . '/../../fixtures/mock_trigger.php');
require_once(__DIR__ . '/../../fixtures/exam_prep_mock_trigger.php');
require_once(__DIR__ . '/../../fixtures/mock_group_activity_reminder_trigger.php');
// phpcs:enable moodle.Files.MoodleInternal.MoodleInternalGlobalState

use block_nudger\tests\fixtures\mock_trigger;
use block_nudger\tests\fixtures\exam_prep_mock_trigger;
use block_nudger\tests\fixtures\mock_group_activity_reminder_trigger;

/**
 * Unit tests for nudge expiry dates (dateexpires) set by from_trigger().
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\nudge
 */
final class nudge_expiry_test extends \advanced_testcase {
    /**
     * Timing tolerance in seconds for expiry assertions.
     */
    private const DELTA_SECONDS = 5;

    /**
     * Test user object.
     * @var \stdClass
     */
    private \stdClass $user;

    /**
     * Test course object.
     * @var \stdClass
     */
    private \stdClass $course;

    /**
     * Set up test fixtures.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $this->user = $generator->create_user();
        $this->course = $generator->create_course();
        $generator->enrol_user($this->user->id, $this->course->id, 'student');

        $this->setUser($this->user);
    }

    /**
     * Helper to read the dateexpires property from a nudge instance via reflection.
     *
     * @param nudge $nudge The nudge instance
     * @return int|null The dateexpires value
     */
    private function get_dateexpires(nudge $nudge): ?int {
        $reflection = new \ReflectionClass($nudge);
        $prop = $reflection->getProperty('dateexpires');
        $prop->setAccessible(true);
        return $prop->getValue($nudge);
    }

    /**
     * Test that welcome_back nudge expires after 2 days.
     *
     * @covers \block_nudger\nudge\welcome_back::from_trigger
     */
    public function test_welcome_back_expires_in_2_days(): void {
        $trigger = new mock_trigger($this->course->id);
        $before = time();
        $nudge = welcome_back::from_trigger($trigger);

        $dateexpires = $this->get_dateexpires($nudge);
        $this->assertNotNull($dateexpires);
        $this->assertEqualsWithDelta(
            $before + (2 * DAYSECS),
            $dateexpires,
            self::DELTA_SECONDS,
            'welcome_back dateexpires should be ~2 days from now'
        );
    }

    /**
     * Test that next_steps nudge expires after 3 days.
     *
     * @covers \block_nudger\nudge\next_steps::from_trigger
     */
    public function test_next_steps_expires_in_3_days(): void {
        $trigger = new mock_trigger($this->course->id);
        $before = time();
        $nudge = next_steps::from_trigger($trigger);

        $dateexpires = $this->get_dateexpires($nudge);
        $this->assertNotNull($dateexpires);
        $this->assertEqualsWithDelta(
            $before + (3 * DAYSECS),
            $dateexpires,
            self::DELTA_SECONDS,
            'next_steps dateexpires should be ~3 days from now'
        );
    }

    /**
     * Test that forum_stats nudge expires after 7 days.
     *
     * @covers \block_nudger\nudge\forum_stats::from_trigger
     */
    public function test_forum_stats_expires_in_7_days(): void {
        $trigger = new exam_prep_mock_trigger($this->course->id, $this->user->id);
        $before = time();
        $nudge = forum_stats::from_trigger($trigger);

        $dateexpires = $this->get_dateexpires($nudge);
        $this->assertNotNull($dateexpires);
        $this->assertEqualsWithDelta(
            $before + (7 * DAYSECS),
            $dateexpires,
            self::DELTA_SECONDS,
            'forum_stats dateexpires should be ~7 days from now'
        );
    }

    /**
     * Test that forum_reaction nudge expires after 3 days.
     *
     * @covers \block_nudger\nudge\forum_reaction::from_trigger
     */
    public function test_forum_reaction_expires_in_3_days(): void {
        $trigger = new exam_prep_mock_trigger($this->course->id, $this->user->id);
        $before = time();
        $nudge = forum_reaction::from_trigger($trigger);

        $dateexpires = $this->get_dateexpires($nudge);
        $this->assertNotNull($dateexpires);
        $this->assertEqualsWithDelta(
            $before + (3 * DAYSECS),
            $dateexpires,
            self::DELTA_SECONDS,
            'forum_reaction dateexpires should be ~3 days from now'
        );
    }

    /**
     * Test that early_questions nudge expires after 7 days.
     *
     * @covers \block_nudger\nudge\early_questions::from_trigger
     */
    public function test_early_questions_expires_in_7_days(): void {
        $trigger = new exam_prep_mock_trigger($this->course->id, $this->user->id);
        $before = time();
        $nudge = early_questions::from_trigger($trigger);

        $dateexpires = $this->get_dateexpires($nudge);
        $this->assertNotNull($dateexpires);
        $this->assertEqualsWithDelta(
            $before + (7 * DAYSECS),
            $dateexpires,
            self::DELTA_SECONDS,
            'early_questions dateexpires should be ~7 days from now'
        );
    }

    /**
     * Test that exam_generic nudge expires after 7 days.
     *
     * @covers \block_nudger\nudge\exam_generic::from_trigger
     */
    public function test_exam_generic_expires_in_7_days(): void {
        $trigger = new exam_prep_mock_trigger($this->course->id, $this->user->id);
        $before = time();
        $nudge = exam_generic::from_trigger($trigger);

        $dateexpires = $this->get_dateexpires($nudge);
        $this->assertNotNull($dateexpires);
        $this->assertEqualsWithDelta(
            $before + (7 * DAYSECS),
            $dateexpires,
            self::DELTA_SECONDS,
            'exam_generic dateexpires should be ~7 days from now'
        );
    }

    /**
     * Test that group_activity_reminder nudge expires after 5 days.
     *
     * @covers \block_nudger\nudge\group_activity_reminder::from_trigger
     */
    public function test_group_activity_reminder_expires_in_5_days(): void {
        // Create a group for the group_activity_reminder trigger.
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member([
            'userid' => $this->user->id,
            'groupid' => $group->id,
        ]);

        $trigger = new mock_group_activity_reminder_trigger(
            $this->user->id,
            $this->course->id,
            $group->id
        );
        $before = time();
        $nudge = group_activity_reminder::from_trigger($trigger);

        $dateexpires = $this->get_dateexpires($nudge);
        $this->assertNotNull($dateexpires);
        $this->assertEqualsWithDelta(
            $before + (5 * DAYSECS),
            $dateexpires,
            self::DELTA_SECONDS,
            'group_activity_reminder dateexpires should be ~5 days from now'
        );
    }

    /**
     * Test that exam_prep_activate nudge expires after 5 days in Phase 1 (weeks 1-6).
     *
     * Uses set_test_now() to simulate being in Phase 1 of the semester.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::from_trigger
     */
    public function test_exam_prep_activate_phase1_expires_in_5_days(): void {
        // Simulate Phase 1: week 3 of semester (SEMESTER_START + 2 weeks).
        $semesterstart = new \DateTimeImmutable(nudge::DEFAULT_SEMESTER_START);
        $phase1time = $semesterstart->modify('+2 weeks')->getTimestamp();
        nudge::set_test_now($phase1time);

        $trigger = new exam_prep_mock_trigger($this->course->id, $this->user->id);
        $before = time();
        $nudge = exam_prep_activate::from_trigger($trigger);

        $dateexpires = $this->get_dateexpires($nudge);
        $this->assertNotNull($dateexpires);
        $this->assertEqualsWithDelta(
            $before + (5 * DAYSECS),
            $dateexpires,
            self::DELTA_SECONDS,
            'exam_prep_activate Phase 1 dateexpires should be ~5 days from now'
        );

        // Reset test time.
        nudge::set_test_now(null);
    }

    /**
     * Test that exam_prep_activate nudge expires after 1 day in Phase 2b (weeks 10-11).
     *
     * Uses set_test_now() to simulate being in Phase 2b of the semester.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::from_trigger
     */
    public function test_exam_prep_activate_phase2b_expires_in_1_day(): void {
        // Simulate Phase 2b: week 10 of semester (SEMESTER_START + 9 weeks).
        $semesterstart = new \DateTimeImmutable(nudge::DEFAULT_SEMESTER_START);
        $phase2btime = $semesterstart->modify('+9 weeks')->getTimestamp();
        nudge::set_test_now($phase2btime);

        // Verify we are in Phase 2b (phase === 3).
        $this->assertEquals(
            3,
            exam_prep_activate::get_current_phase(),
            'Should be in Phase 2b (phase 3) at week 10'
        );

        $trigger = new exam_prep_mock_trigger($this->course->id, $this->user->id);
        $before = time();
        $nudge = exam_prep_activate::from_trigger($trigger);

        $dateexpires = $this->get_dateexpires($nudge);
        $this->assertNotNull($dateexpires);
        $this->assertEqualsWithDelta(
            $before + (1 * DAYSECS),
            $dateexpires,
            self::DELTA_SECONDS,
            'exam_prep_activate Phase 2b dateexpires should be ~1 day from now'
        );

        // Reset test time.
        nudge::set_test_now(null);
    }
}
