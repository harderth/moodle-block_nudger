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
 * Unit tests for the exam_personal nudge class.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\exam_personal;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// Load the mock trigger class.
require_once(__DIR__ . '/../../fixtures/exam_personal_mock_trigger.php');
// phpcs:enable moodle.Files.MoodleInternal.MoodleInternalGlobalState

use block_nudger\tests\fixtures\exam_personal_mock_trigger;

/**
 * Unit tests for the exam_personal nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\exam_personal
 */
final class nudge_exam_personal_test extends \advanced_testcase {
    /**
     * Test that get_priority returns HIGH priority.
     *
     * @covers \block_nudger\nudge\exam_personal::get_priority
     */
    public function test_get_priority_returns_high(): void {
        // Exam_personal should return PRIORITY_HIGH (30).
        $priority = exam_personal::get_priority();

        $this->assertEquals(nudge::PRIORITY_HIGH, $priority);
        $this->assertEquals(30, $priority);
    }

    /**
     * Test from_trigger creates a nudge with correct properties.
     *
     * Note: exam_personal uses dynamic properties (not declared in class),
     * so we test by writing to DB and reading back.
     *
     * @covers \block_nudger\nudge\exam_personal::from_trigger
     */
    public function test_from_trigger_creates_nudge_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle Exam-Settings (wird von from_trigger benötigt).
        $examdate = time() + (14 * DAYSECS);
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Setze User (from_trigger nutzt global $USER).
        $this->setUser($user);

        // Erstelle Mock-Trigger.
        $trigger = new exam_personal_mock_trigger($course->id, $user->id);

        // Erstelle Nudge via Factory-Methode und schreibe in DB.
        $nudge = exam_personal::from_trigger($trigger);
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
        $this->assertEquals('exam_personal_mock_trigger', $record->triggerinfo);
        $this->assertEquals('exam_personal', $record->nudgetype);

        // Prüfe dateexpires (sollte auf Ende des Prüfungstages gesetzt sein).
        $expectedexpires = $examdate + DAYSECS - 1;
        $this->assertEquals($expectedexpires, $record->dateexpires);
    }

    /**
     * Test from_trigger sets dateexpires to null when exam settings are missing.
     *
     * @covers \block_nudger\nudge\exam_personal::from_trigger
     */
    public function test_from_trigger_without_exam_settings(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten ohne Exam-Settings.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Erstelle Mock-Trigger.
        $trigger = new exam_personal_mock_trigger($course->id, $user->id);

        // Erstelle Nudge via Factory-Methode und schreibe in DB.
        $nudge = exam_personal::from_trigger($trigger);
        $nudgeid = $nudge->write_to_db();

        // Lese Record aus DB und prüfe dass dateexpires null ist.
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertNull($record->dateexpires);
    }

    /**
     * Test that is_cancelled always returns false.
     *
     * The exam_personal nudge is milestone-based (T-14, T-3) so no frequency limits are needed.
     *
     * @covers \block_nudger\nudge\exam_personal::is_cancelled
     */
    public function test_is_cancelled(): void {
        // Is_cancelled should always return false for exam_personal.
        $result = exam_personal::is_cancelled();

        $this->assertFalse($result);
    }

    /**
     * Test get_info_context returns expected structure.
     *
     * @covers \block_nudger\nudge\exam_personal::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = exam_personal::get_info_context();

        // Prüfe, dass die erwarteten Sections vorhanden sind.
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Prüfe die Struktur der data_section.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
        $this->assertCount(6, $context['data_section']['items']);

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
     * @covers \block_nudger\nudge\exam_personal::get_t_data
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

        // Erstelle Exam-Settings (wird von get_t_data benötigt).
        $examdate = time() + (10 * DAYSECS);
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Erstelle Nudge-Record in DB.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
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
        $this->assertEquals('exam_personal', $templatedata['nudgetype']);

        // Prüfe Countdown-Felder.
        $this->assertArrayHasKey('days_left', $templatedata);
        $this->assertArrayHasKey('countdown_text', $templatedata);
        $this->assertArrayHasKey('countdown_variant', $templatedata);

        // Prüfe UI-Elemente.
        $this->assertArrayHasKey('title', $templatedata);
        $this->assertArrayHasKey('icon', $templatedata);

        // Prüfe Progress-Felder.
        $this->assertArrayHasKey('progress', $templatedata);
        $this->assertArrayHasKey('recommended_steps', $templatedata);
        $this->assertArrayHasKey('pending_items', $templatedata);
        $this->assertArrayHasKey('has_pending_items', $templatedata);

        // Prüfe Trigger-Datum.
        $this->assertArrayHasKey('triggerdate', $templatedata);

        // Prüfe tip_box Struktur.
        $this->assertArrayHasKey('tip_box', $templatedata);
        $this->assertArrayHasKey('variant', $templatedata['tip_box']);
        $this->assertArrayHasKey('icon', $templatedata['tip_box']);
        $this->assertArrayHasKey('header', $templatedata['tip_box']);
        $this->assertArrayHasKey('content', $templatedata['tip_box']);

        // Prüfe Info-Context JSON.
        $this->assertArrayHasKey('infocontext_json', $templatedata);
        $infocontext = json_decode($templatedata['infocontext_json'], true);
        $this->assertArrayHasKey('data_section', $infocontext);
        $this->assertArrayHasKey('purpose_section', $infocontext);
        $this->assertArrayHasKey('notice_section', $infocontext);
    }

    /**
     * Test that get_template_data works with klausur exam type.
     *
     * @covers \block_nudger\nudge\exam_personal::get_t_data
     */
    public function test_get_template_data_with_klausur_type(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Erstelle Exam-Settings mit Klausur-Typ (10 Tage -> Phase 1).
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (10 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Erstelle Nudge-Record.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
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

        // Prüfe Klausur-spezifische tip_box.
        $this->assertArrayHasKey('tip_box', $templatedata);
        $this->assertEquals('blue', $templatedata['tip_box']['variant']);

        // Prüfe dass tip_box header Klausur-spezifisch ist.
        $this->assertStringContainsString(
            get_string('exam_personal_tip_klausur_title', 'block_nudger'),
            $templatedata['tip_box']['header']
        );
    }

    /**
     * Test that get_template_data works with portfolio exam type.
     *
     * @covers \block_nudger\nudge\exam_personal::get_t_data
     */
    public function test_get_template_data_with_portfolio_type(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Erstelle Exam-Settings mit Portfolio-Typ (10 Tage -> Phase 1).
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (10 * DAYSECS),
            'exam_type' => 'portfolio',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Erstelle Nudge-Record.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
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

        // Prüfe Portfolio-spezifische tip_box.
        $this->assertArrayHasKey('tip_box', $templatedata);

        // Prüfe dass tip_box header Portfolio-spezifisch ist.
        $this->assertStringContainsString(
            get_string('exam_personal_tip_portfolio_title', 'block_nudger'),
            $templatedata['tip_box']['header']
        );
    }
}
