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
 * Unit tests for the exam_prep_activate nudge class.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\exam_prep_activate;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// Load the mock trigger class.
require_once(__DIR__ . '/../../fixtures/exam_prep_mock_trigger.php');
// phpcs:enable moodle.Files.MoodleInternal.MoodleInternalGlobalState

use block_nudger\tests\fixtures\exam_prep_mock_trigger;

/**
 * Unit tests for the exam_prep_activate nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\exam_prep_activate
 */
final class nudge_exam_prep_activate_test extends \advanced_testcase {
    /**
     * Test that get_priority returns HIGH priority.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_priority
     */
    public function test_get_priority_returns_high(): void {
        // The exam_prep_activate nudge should return PRIORITY_HIGH (30).
        $priority = exam_prep_activate::get_priority();

        $this->assertEquals(nudge::PRIORITY_HIGH, $priority);
        $this->assertEquals(30, $priority);
    }

    /**
     * Test that get_current_phase returns a valid phase value.
     *
     * Note: We cannot directly test specific phases since the method uses
     * a fixed SEMESTER_START date. We verify it returns a valid phase (0-3).
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_current_phase
     */
    public function test_get_current_phase_returns_valid_value(): void {
        $phase = exam_prep_activate::get_current_phase();

        // Phase should be 0, 1, 2, or 3.
        $this->assertContains($phase, [0, 1, 2, 3]);
    }

    /**
     * Test that has_exam_settings returns false when no settings exist.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::has_exam_settings
     */
    public function test_has_exam_settings_returns_false_without_settings(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Without exam settings, it should return false.
        $result = exam_prep_activate::has_exam_settings($user->id, $course->id);

        $this->assertFalse($result);
    }

    /**
     * Test that has_exam_settings returns true when settings exist.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::has_exam_settings
     */
    public function test_has_exam_settings_returns_true_with_settings(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create exam settings for this user/course.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (14 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // With exam settings, it should return true.
        $result = exam_prep_activate::has_exam_settings($user->id, $course->id);

        $this->assertTrue($result);
    }

    /**
     * Test from_trigger creates a nudge with correct properties.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Set user (from_trigger uses global $USER).
        $this->setUser($user);

        // Create mock trigger.
        $trigger = new exam_prep_mock_trigger($course->id, $user->id);

        // Create nudge via factory method.
        $nudge = exam_prep_activate::from_trigger($trigger);

        // Check properties via reflection (since properties are private).
        $reflection = new \ReflectionClass($nudge);

        $useridprop = $reflection->getProperty('userid');
        $useridprop->setAccessible(true);
        $this->assertEquals($user->id, $useridprop->getValue($nudge));

        $courseidprop = $reflection->getProperty('courseid');
        $courseidprop->setAccessible(true);
        $this->assertEquals($course->id, $courseidprop->getValue($nudge));

        $stateprop = $reflection->getProperty('state');
        $stateprop->setAccessible(true);
        $this->assertEquals(nudge::STATE_ACTIVE, $stateprop->getValue($nudge));

        $triggerinfoprop = $reflection->getProperty('triggerinfo');
        $triggerinfoprop->setAccessible(true);
        $this->assertEquals('exam_prep_mock_trigger', $triggerinfoprop->getValue($nudge));

        // Verify dateexpires is set (phase-dependent: 5 days for Phase 1/2a, 1 day for Phase 2b).
        $dateexpiresprop = $reflection->getProperty('dateexpires');
        $dateexpiresprop->setAccessible(true);
        $this->assertNotNull($dateexpiresprop->getValue($nudge));
    }

    /**
     * Test that is_cancelled always returns false.
     *
     * This nudge uses snooze-based rate limiting instead of logstore-based cancellation.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::is_cancelled
     */
    public function test_is_cancelled_always_returns_false(): void {
        // The is_cancelled method should always be false for exam_prep_activate.
        $result = exam_prep_activate::is_cancelled();

        $this->assertFalse($result);
    }

    /**
     * Test get_info_context returns expected structure.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = exam_prep_activate::get_info_context();

        // Check that expected sections are present.
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Check the structure of purpose_section.
        $this->assertArrayHasKey('title', $context['purpose_section']);
        $this->assertArrayHasKey('content', $context['purpose_section']);

        // Check the structure of notice_section.
        $this->assertArrayHasKey('title', $context['notice_section']);
        $this->assertArrayHasKey('content', $context['notice_section']);
    }
}
