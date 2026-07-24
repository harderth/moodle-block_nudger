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
 * Unit tests for the exam_generic nudge class.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\exam_generic;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// Load the mock trigger class.
require_once(__DIR__ . '/../../fixtures/exam_generic_mock_trigger.php');
// phpcs:enable moodle.Files.MoodleInternal.MoodleInternalGlobalState

use block_nudger\tests\fixtures\exam_generic_mock_trigger;

/**
 * Unit tests for the exam_generic nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\exam_generic
 */
final class nudge_exam_generic_test extends \advanced_testcase {
    /**
     * Test that get_priority returns HIGH priority.
     *
     * @covers \block_nudger\nudge\exam_generic::get_priority
     */
    public function test_get_priority(): void {
        // Exam_generic should return PRIORITY_HIGH (30).
        $priority = exam_generic::get_priority();

        $this->assertEquals(nudge::PRIORITY_HIGH, $priority);
        $this->assertEquals(30, $priority);
    }

    /**
     * Test from_trigger creates a nudge with correct properties.
     *
     * Note: exam_generic uses dynamic properties (not declared in class),
     * so we test by writing to DB and reading back.
     *
     * @covers \block_nudger\nudge\exam_generic::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set the user (from_trigger uses global $USER).
        $this->setUser($user);

        // Create mock trigger.
        $trigger = new exam_generic_mock_trigger($course->id, $user->id);

        // Create nudge via factory method and write to DB.
        $nudge = exam_generic::from_trigger($trigger);
        $nudgeid = $nudge->write_to_db();

        // Check that the nudge was created.
        $this->assertNotFalse($nudgeid);
        $this->assertGreaterThan(0, $nudgeid);

        // Read record from DB and check values.
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($record);

        $this->assertEquals($user->id, $record->userid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals(nudge::STATE_ACTIVE, $record->state);
        $this->assertEquals('exam_generic_mock_trigger', $record->triggerinfo);
        $this->assertEquals('exam_generic', $record->nudgetype);

        // Check that dateexpires is set to 7 days.
        $this->assertNotNull($record->dateexpires);
        $this->assertEqualsWithDelta(time() + (7 * DAYSECS), (int)$record->dateexpires, 5);
    }

    /**
     * Test that is_cancelled always returns false.
     *
     * This nudge is phase-based (week 12+) so no frequency limits needed.
     *
     * @covers \block_nudger\nudge\exam_generic::is_cancelled
     */
    public function test_is_cancelled(): void {
        // Is_cancelled should always return false for exam_generic.
        $result = exam_generic::is_cancelled();

        $this->assertFalse($result);
    }

    /**
     * Test get_info_context returns expected structure.
     *
     * @covers \block_nudger\nudge\exam_generic::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = exam_generic::get_info_context();

        // Check that the expected sections are present.
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Check the structure of the data_section.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
        $this->assertCount(4, $context['data_section']['items']);

        // Check the structure of the purpose_section.
        $this->assertArrayHasKey('title', $context['purpose_section']);
        $this->assertArrayHasKey('content', $context['purpose_section']);

        // Check the structure of the notice_section.
        $this->assertArrayHasKey('title', $context['notice_section']);
        $this->assertArrayHasKey('content', $context['notice_section']);
    }

    /**
     * Test that get_template_data returns complete context for rendering.
     *
     * @covers \block_nudger\nudge\exam_generic::get_t_data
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

        // Create nudge record in DB.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        // Get template data via public method.
        // Ignore debugging() messages from assignment_progress helper.
        $this->resetDebugging();
        $templatedata = nudge::get_template_data($nudgerecord);
        $this->resetDebugging();

        // Check base fields.
        $this->assertArrayHasKey('nudgeid', $templatedata);
        $this->assertArrayHasKey('userid', $templatedata);
        $this->assertArrayHasKey('nudgetype', $templatedata);
        $this->assertArrayHasKey('courseid', $templatedata);
        $this->assertEquals('exam_generic', $templatedata['nudgetype']);

        // Check UI elements.
        $this->assertArrayHasKey('title', $templatedata);
        $this->assertArrayHasKey('icon', $templatedata);

        // Check trigger date.
        $this->assertArrayHasKey('triggerdate', $templatedata);

        // Check progress data.
        $this->assertArrayHasKey('progress', $templatedata);

        // Check recommended steps.
        $this->assertArrayHasKey('recommended_steps', $templatedata);
        $this->assertIsArray($templatedata['recommended_steps']);

        // Check pending items.
        $this->assertArrayHasKey('pending_items', $templatedata);
        $this->assertArrayHasKey('has_pending_items', $templatedata);

        // Check info-context JSON.
        $this->assertArrayHasKey('infocontext_json', $templatedata);
        $infocontext = json_decode($templatedata['infocontext_json'], true);
        $this->assertArrayHasKey('data_section', $infocontext);
        $this->assertArrayHasKey('purpose_section', $infocontext);
        $this->assertArrayHasKey('notice_section', $infocontext);
    }

    /**
     * Test that template data contains generic exam content (no specific exam settings).
     *
     * The exam_generic nudge is shown when user hasn't entered an exam date.
     * It should show generic recommendations without countdown.
     *
     * @covers \block_nudger\nudge\exam_generic::get_t_data
     */
    public function test_requires_no_exam_settings_context(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        // Create test data (WITHOUT exam settings).
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create nudge record.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $templatedata = nudge::get_template_data($nudgerecord);
        $this->resetDebugging();

        // Check that tip_box is present with generic tips.
        $this->assertArrayHasKey('tip_box', $templatedata);
        $this->assertArrayHasKey('variant', $templatedata['tip_box']);
        $this->assertArrayHasKey('icon', $templatedata['tip_box']);
        $this->assertArrayHasKey('header', $templatedata['tip_box']);
        $this->assertArrayHasKey('content', $templatedata['tip_box']);

        // Tip box should be blue.
        $this->assertEquals('blue', $templatedata['tip_box']['variant']);

        // Check that recommended_steps contains generic steps.
        $this->assertArrayHasKey('recommended_steps', $templatedata);
        $this->assertCount(2, $templatedata['recommended_steps']);
    }

    /**
     * Test triggerdate formatting works correctly.
     *
     * @covers \block_nudger\nudge\exam_generic::get_t_data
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

        // Test 1: Nudge created 30 minutes ago -> should show "minutes".
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time() - (30 * 60), // 30 minutes.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();
        $this->assertStringContainsString('minutes', $data['triggerdate']);

        // Test 2: Nudge created 5 hours ago -> should show "hours".
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (5 * HOURSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();
        $this->assertStringContainsString('hours', $data['triggerdate']);

        // Test 3: Nudge created 3 days ago -> should show "days".
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (3 * DAYSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();
        $this->assertStringContainsString('days', $data['triggerdate']);
    }

    /**
     * Test tip_box content changes based on semester phase.
     *
     * Phase early (week < 14): early tip
     * Phase late (week >= 14): late tip
     *
     * @covers \block_nudger\nudge\exam_generic::get_t_data
     */
    public function test_tip_box_content_varies_by_phase(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Create nudge record.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $templatedata = nudge::get_template_data($nudgerecord);
        $this->resetDebugging();

        // Check that tip_box content is not empty.
        $this->assertArrayHasKey('tip_box', $templatedata);
        $this->assertArrayHasKey('content', $templatedata['tip_box']);
        $this->assertNotEmpty($templatedata['tip_box']['content']);

        // The content should be either the early or late tip.
        $earlytip = get_string('exam_generic_tip_early', 'block_nudger');
        $latetip = get_string('exam_generic_tip_late', 'block_nudger');

        $this->assertTrue(
            $templatedata['tip_box']['content'] === $earlytip ||
            $templatedata['tip_box']['content'] === $latetip,
            'Tip content should be either the early or the late tip'
        );
    }
}
