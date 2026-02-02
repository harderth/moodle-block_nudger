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
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

namespace block_nudger;

use block_nudger\nudge\exam_prep_activate;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

/**
 * Mock trigger class for testing from_trigger method.
 *
 * @package    block_nudger
 */
class exam_prep_mock_trigger extends trigger {
    /**
     * User ID for this trigger.
     * @var int
     */
    private int $userid;

    /**
     * Constructor.
     * @param int $courseid
     * @param int $userid
     */
    public function __construct(int $courseid, int $userid) {
        $this->courseid = $courseid;
        $this->userid = $userid;
    }

    /**
     * Get the user ID for this trigger.
     * @return int
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * Check if trigger conditions are met (always true for mock).
     * @return bool
     */
    public function check(): bool {
        return true;
    }

    /**
     * Trigger the nudge (not implemented for mock).
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        return false;
    }
}

/**
 * Unit tests for the exam_prep_activate nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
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

    /**
     * Test that get_template_data returns complete context for rendering.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_t_data
     */
    public function test_get_template_data_returns_complete_context(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        // Set $PAGE->context to avoid errors.
        $PAGE->set_context(\context_system::instance());

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge record in database.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        // Get template data via public method.
        $templatedata = nudge::get_template_data($nudgerecord);

        // Check base fields.
        $this->assertArrayHasKey('nudgeid', $templatedata);
        $this->assertArrayHasKey('userid', $templatedata);
        $this->assertArrayHasKey('nudgetype', $templatedata);
        $this->assertArrayHasKey('courseid', $templatedata);
        $this->assertEquals('exam_prep_activate', $templatedata['nudgetype']);

        // Check phase-related fields.
        $this->assertArrayHasKey('phase', $templatedata);
        $this->assertContains($templatedata['phase'], [0, 1, 2, 3]);

        // Check phase flags.
        $this->assertArrayHasKey('is_phase1', $templatedata);
        $this->assertArrayHasKey('is_phase2', $templatedata);

        // Check UI elements.
        $this->assertArrayHasKey('title', $templatedata);
        $this->assertArrayHasKey('icon', $templatedata);

        // Check trigger date.
        $this->assertArrayHasKey('triggerdate', $templatedata);

        // Check info context JSON.
        $this->assertArrayHasKey('infocontext_json', $templatedata);
        $infocontext = json_decode($templatedata['infocontext_json'], true);
        $this->assertArrayHasKey('purpose_section', $infocontext);
    }

    /**
     * Test that get_template_data contains tip_box with correct structure.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_t_data
     */
    public function test_get_template_data_contains_tip_box(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge record.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $templatedata = nudge::get_template_data($nudgerecord);

        // Check tip_box structure.
        $this->assertArrayHasKey('tip_box', $templatedata);
        $this->assertArrayHasKey('variant', $templatedata['tip_box']);
        $this->assertArrayHasKey('icon', $templatedata['tip_box']);
        $this->assertArrayHasKey('content', $templatedata['tip_box']);

        // Variant should be 'blue' or 'orange'.
        $this->assertContains($templatedata['tip_box']['variant'], ['blue', 'orange']);
    }

    /**
     * Test that snoozeuntil is set in template data.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_t_data
     */
    public function test_snooze_until_is_set_in_template_data(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge record.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $templatedata = nudge::get_template_data($nudgerecord);

        // Check that snoozeuntil is set.
        $this->assertArrayHasKey('snoozeuntil', $templatedata);

        // The snoozeuntil should be in the future.
        $this->assertGreaterThan(time(), $templatedata['snoozeuntil']);

        // The snoozeuntil should be either 1 day (Phase 2b) or 7 days (Phase 1/2a) in the future.
        $diffdays = ($templatedata['snoozeuntil'] - time()) / DAYSECS;
        // Tolerance: 0.9 to 7.1 days (to account for rounding errors in seconds).
        $this->assertGreaterThanOrEqual(0.9, $diffdays);
        $this->assertLessThanOrEqual(7.1, $diffdays);
    }

    /**
     * Test tip_box variant corresponds to phase.
     *
     * Phase 1: blue, Phase 2a/2b: orange
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_t_data
     */
    public function test_tip_box_variant_matches_phase(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge record.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $templatedata = nudge::get_template_data($nudgerecord);

        $phase = $templatedata['phase'];
        $variant = $templatedata['tip_box']['variant'];

        // Check consistency between phase and variant.
        if ($phase === 1) {
            $this->assertEquals('blue', $variant, 'Phase 1 should have blue tip_box.');
            $this->assertTrue($templatedata['is_phase1']);
            $this->assertFalse($templatedata['is_phase2']);
        } else if ($phase === 2 || $phase === 3) {
            $this->assertEquals('orange', $variant, 'Phase 2a/2b should have orange tip_box.');
            $this->assertFalse($templatedata['is_phase1']);
            $this->assertTrue($templatedata['is_phase2']);
        }
        // Phase 0 (fallback) is not tested as the nudge should not be active then.
    }

    /**
     * Test phase flags are mutually exclusive (is_phase1 XOR is_phase2).
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_t_data
     */
    public function test_phase_flags_are_mutually_exclusive(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge record.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $templatedata = nudge::get_template_data($nudgerecord);

        // If not phase 0, the flags should be XOR.
        if ($templatedata['phase'] !== 0) {
            $this->assertNotEquals(
                $templatedata['is_phase1'],
                $templatedata['is_phase2'],
                'The is_phase1 and is_phase2 should not both be true or both be false.'
            );
        }
    }

    /**
     * Test triggerdate formatting works correctly.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::get_t_data
     */
    public function test_triggerdate_formatting(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Test 1: Nudge created 30 minutes ago should show "Minuten".
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time() - (30 * 60), // 30 minutes.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $data = nudge::get_template_data($record);
        $this->assertStringContainsString('Minuten', $data['triggerdate']);

        // Test 2: Nudge created 5 hours ago should show "Stunden".
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (5 * HOURSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $data = nudge::get_template_data($record);
        $this->assertStringContainsString('Stunden', $data['triggerdate']);

        // Test 3: Nudge created 3 days ago should show "Tage".
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (3 * DAYSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $data = nudge::get_template_data($record);
        $this->assertStringContainsString('Tage', $data['triggerdate']);
    }
}
