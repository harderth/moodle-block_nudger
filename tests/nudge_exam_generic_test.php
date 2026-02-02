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
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

namespace block_nudger;

use block_nudger\nudge\exam_generic;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

/**
 * Mock trigger class for testing from_trigger method.
 *
 * @package    block_nudger
 */
class exam_generic_mock_trigger extends trigger {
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
 * Unit tests for the exam_generic nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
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

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Setze User (from_trigger nutzt global $USER).
        $this->setUser($user);

        // Erstelle Mock-Trigger.
        $trigger = new exam_generic_mock_trigger($course->id, $user->id);

        // Erstelle Nudge via Factory-Methode und schreibe in DB.
        $nudge = exam_generic::from_trigger($trigger);
        $nudgeid = $nudge->write_to_db();

        // Prüfe dass Nudge erstellt wurde.
        $this->assertNotFalse($nudgeid);
        $this->assertGreaterThan(0, $nudgeid);

        // Lese Record aus DB und prüfe Werte.
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNotFalse($record);

        $this->assertEquals($user->id, $record->userid);
        $this->assertEquals($course->id, $record->courseid);
        $this->assertEquals(nudge::STATE_ACTIVE, $record->state);
        $this->assertEquals('exam_generic_mock_trigger', $record->triggerinfo);
        $this->assertEquals('exam_generic', $record->nudgetype);

        // Prüfe dass dateexpires null ist (kein Ablaufdatum).
        $this->assertNull($record->dateexpires);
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

        // Prüfe, dass die erwarteten Sections vorhanden sind.
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Prüfe die Struktur der data_section.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
        $this->assertCount(4, $context['data_section']['items']);

        // Prüfe die Struktur der purpose_section.
        $this->assertArrayHasKey('title', $context['purpose_section']);
        $this->assertArrayHasKey('content', $context['purpose_section']);

        // Prüfe die Struktur der notice_section.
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

        // Setze $PAGE->context um Fehler zu vermeiden.
        $PAGE->set_context(\context_system::instance());

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Erstelle Nudge-Record in DB.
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

        // Hole Template-Daten via öffentliche Methode.
        // Ignoriere debugging()-Meldungen von assignment_progress helper.
        $this->resetDebugging();
        $templatedata = nudge::get_template_data($nudgerecord);
        $this->resetDebugging();

        // Prüfe Basis-Felder.
        $this->assertArrayHasKey('nudgeid', $templatedata);
        $this->assertArrayHasKey('userid', $templatedata);
        $this->assertArrayHasKey('nudgetype', $templatedata);
        $this->assertArrayHasKey('courseid', $templatedata);
        $this->assertEquals('exam_generic', $templatedata['nudgetype']);

        // Prüfe UI-Elemente.
        $this->assertArrayHasKey('title', $templatedata);
        $this->assertArrayHasKey('icon', $templatedata);

        // Prüfe Trigger-Datum.
        $this->assertArrayHasKey('triggerdate', $templatedata);

        // Prüfe Progress-Daten.
        $this->assertArrayHasKey('progress', $templatedata);

        // Prüfe Recommended Steps.
        $this->assertArrayHasKey('recommended_steps', $templatedata);
        $this->assertIsArray($templatedata['recommended_steps']);

        // Prüfe Pending Items.
        $this->assertArrayHasKey('pending_items', $templatedata);
        $this->assertArrayHasKey('has_pending_items', $templatedata);

        // Prüfe Info-Context JSON.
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

        // Erstelle Testdaten (OHNE Exam-Settings).
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Erstelle Nudge-Record.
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

        // Prüfe dass has_no_exam_date gesetzt ist.
        $this->assertArrayHasKey('has_no_exam_date', $templatedata);
        $this->assertTrue($templatedata['has_no_exam_date']);

        // Prüfe dass warning_text vorhanden ist (generische Warnung).
        $this->assertArrayHasKey('warning_text', $templatedata);
        $this->assertNotEmpty($templatedata['warning_text']);

        // Prüfe dass tip_box vorhanden ist mit generischen Tips.
        $this->assertArrayHasKey('tip_box', $templatedata);
        $this->assertArrayHasKey('variant', $templatedata['tip_box']);
        $this->assertArrayHasKey('icon', $templatedata['tip_box']);
        $this->assertArrayHasKey('header', $templatedata['tip_box']);
        $this->assertArrayHasKey('content', $templatedata['tip_box']);

        // Tip-Box sollte blau sein.
        $this->assertEquals('blue', $templatedata['tip_box']['variant']);

        // Prüfe dass recommended_steps generische Schritte enthält.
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

        // Test 1: Nudge vor 30 Minuten erstellt -> sollte "Minuten" zeigen.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time() - (30 * 60), // 30 Minuten.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();
        $this->assertStringContainsString('Minuten', $data['triggerdate']);

        // Test 2: Nudge vor 5 Stunden erstellt -> sollte "Stunden" zeigen.
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (5 * HOURSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();
        $this->assertStringContainsString('Stunden', $data['triggerdate']);

        // Test 3: Nudge vor 3 Tagen erstellt -> sollte "Tage" zeigen.
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (3 * DAYSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();
        $this->assertStringContainsString('Tage', $data['triggerdate']);
    }

    /**
     * Test that get_nudgetype returns the correct type string.
     *
     * @covers \block_nudger\nudge\exam_generic::get_nudgetype
     */
    public function test_get_nudgetype(): void {
        $this->resetAfterTest(true);

        // Erstelle eine Instanz über Reflection um get_nudgetype zu testen.
        $reflection = new \ReflectionClass(exam_generic::class);
        $method = $reflection->getMethod('get_nudgetype');
        $method->setAccessible(true);

        $nudgetype = $method->invoke(null);

        $this->assertEquals('exam_generic', $nudgetype);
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

        // Erstelle Nudge-Record.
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

        // Prüfe dass tip_box content nicht leer ist.
        $this->assertArrayHasKey('tip_box', $templatedata);
        $this->assertArrayHasKey('content', $templatedata['tip_box']);
        $this->assertNotEmpty($templatedata['tip_box']['content']);

        // Der Inhalt sollte entweder der early oder late tip sein.
        $earlytip = get_string('exam_generic_tip_early', 'block_nudger');
        $latetip = get_string('exam_generic_tip_late', 'block_nudger');

        $this->assertTrue(
            $templatedata['tip_box']['content'] === $earlytip ||
            $templatedata['tip_box']['content'] === $latetip,
            'Tip content sollte entweder early oder late tip sein'
        );
    }
}
