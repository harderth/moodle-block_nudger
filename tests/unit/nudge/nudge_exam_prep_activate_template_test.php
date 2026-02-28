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
 * Unit tests for the exam_prep_activate nudge class - template data tests.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\exam_prep_activate;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the exam_prep_activate nudge class - template data tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\exam_prep_activate
 */
final class nudge_exam_prep_activate_template_test extends \advanced_testcase {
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

        // Check phase-specific UI elements.
        $this->assertArrayHasKey('phase', $templatedata);
        $this->assertArrayHasKey('is_phase1', $templatedata);
        $this->assertArrayHasKey('is_phase2', $templatedata);
        $this->assertArrayHasKey('info_box_text', $templatedata);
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

        // Check consistency between phase and UI flags.
        if ($phase === 1) {
            $this->assertTrue($templatedata['is_phase1'], 'Phase 1 should have is_phase1 true.');
            $this->assertFalse($templatedata['is_phase2']);
        } else if ($phase === 2 || $phase === 3) {
            $this->assertFalse($templatedata['is_phase1']);
            $this->assertTrue($templatedata['is_phase2'], 'Phase 2a/2b should have is_phase2 true.');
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

        // Test 1: Nudge created 30 minutes ago should show "minutes".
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
        $this->assertStringContainsString('minutes', $data['triggerdate']);

        // Test 2: Nudge created 5 hours ago should show "hours".
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (5 * HOURSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $data = nudge::get_template_data($record);
        $this->assertStringContainsString('hours', $data['triggerdate']);

        // Test 3: Nudge created 3 days ago should show "days".
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (3 * DAYSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $data = nudge::get_template_data($record);
        $this->assertStringContainsString('days', $data['triggerdate']);
    }
}
