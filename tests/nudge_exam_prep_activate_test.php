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

namespace block_nudger;

use block_nudger\nudge\exam_prep_activate;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

defined('MOODLE_INTERNAL') || die();

/**
 * Mock trigger class for testing from_trigger method.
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
        // exam_prep_activate sollte PRIORITY_HIGH (30) zurückgeben.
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

        // Phase sollte 0, 1, 2, oder 3 sein.
        $this->assertContains($phase, [0, 1, 2, 3]);
    }

    /**
     * Test that has_exam_settings returns false when no settings exist.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::has_exam_settings
     */
    public function test_has_exam_settings_returns_false_without_settings(): void {
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Ohne Exam-Settings sollte false zurückkommen.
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

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle Exam-Settings für diesen User/Kurs.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (14 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Mit Exam-Settings sollte true zurückkommen.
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

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Setze User (from_trigger nutzt global $USER).
        $this->setUser($user);

        // Erstelle Mock-Trigger.
        $trigger = new exam_prep_mock_trigger($course->id, $user->id);

        // Erstelle Nudge via Factory-Methode.
        $nudge = exam_prep_activate::from_trigger($trigger);

        // Prüfe die Eigenschaften via Reflection (da Properties private sind).
        $reflection = new \ReflectionClass($nudge);

        $useridProp = $reflection->getProperty('userid');
        $useridProp->setAccessible(true);
        $this->assertEquals($user->id, $useridProp->getValue($nudge));

        $courseidProp = $reflection->getProperty('courseid');
        $courseidProp->setAccessible(true);
        $this->assertEquals($course->id, $courseidProp->getValue($nudge));

        $stateProp = $reflection->getProperty('state');
        $stateProp->setAccessible(true);
        $this->assertEquals(nudge::STATE_ACTIVE, $stateProp->getValue($nudge));

        $triggerinfoProp = $reflection->getProperty('triggerinfo');
        $triggerinfoProp->setAccessible(true);
        $this->assertEquals('exam_prep_mock_trigger', $triggerinfoProp->getValue($nudge));
    }

    /**
     * Test that is_cancelled always returns false.
     *
     * This nudge uses snooze-based rate limiting instead of logstore-based cancellation.
     *
     * @covers \block_nudger\nudge\exam_prep_activate::is_cancelled
     */
    public function test_is_cancelled_always_returns_false(): void {
        // is_cancelled sollte immer false sein für exam_prep_activate.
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

        // Prüfe, dass die erwarteten Sections vorhanden sind.
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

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
     * @covers \block_nudger\nudge\exam_prep_activate::get_t_data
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
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        // Hole Template-Daten via öffentliche Methode.
        $templatedata = nudge::get_template_data($nudgerecord);

        // Prüfe Basis-Felder.
        $this->assertArrayHasKey('nudgeid', $templatedata);
        $this->assertArrayHasKey('userid', $templatedata);
        $this->assertArrayHasKey('nudgetype', $templatedata);
        $this->assertArrayHasKey('courseid', $templatedata);
        $this->assertEquals('exam_prep_activate', $templatedata['nudgetype']);

        // Prüfe Phase-bezogene Felder.
        $this->assertArrayHasKey('phase', $templatedata);
        $this->assertContains($templatedata['phase'], [0, 1, 2, 3]);

        // Prüfe Phase-Flags.
        $this->assertArrayHasKey('is_phase1', $templatedata);
        $this->assertArrayHasKey('is_phase2', $templatedata);

        // Prüfe UI-Elemente.
        $this->assertArrayHasKey('title', $templatedata);
        $this->assertArrayHasKey('icon', $templatedata);

        // Prüfe Trigger-Datum.
        $this->assertArrayHasKey('triggerdate', $templatedata);

        // Prüfe Info-Context JSON.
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

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Erstelle Nudge-Record.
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

        // Prüfe tip_box Struktur.
        $this->assertArrayHasKey('tip_box', $templatedata);
        $this->assertArrayHasKey('variant', $templatedata['tip_box']);
        $this->assertArrayHasKey('icon', $templatedata['tip_box']);
        $this->assertArrayHasKey('content', $templatedata['tip_box']);

        // Variant sollte 'blue' oder 'orange' sein.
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

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Erstelle Nudge-Record.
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

        // Prüfe dass snoozeuntil gesetzt ist.
        $this->assertArrayHasKey('snoozeuntil', $templatedata);

        // snoozeuntil sollte in der Zukunft liegen.
        $this->assertGreaterThan(time(), $templatedata['snoozeuntil']);

        // snoozeuntil sollte entweder 1 Tag (Phase 2b) oder 7 Tage (Phase 1/2a) in der Zukunft sein.
        $diffdays = ($templatedata['snoozeuntil'] - time()) / DAYSECS;
        // Toleranz: 0.9 bis 7.1 Tage (um Sekunden-Rundungsfehler zu berücksichtigen).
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

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Erstelle Nudge-Record.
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

        // Prüfe Konsistenz zwischen Phase und Variant.
        if ($phase === 1) {
            $this->assertEquals('blue', $variant, 'Phase 1 sollte blaue tip_box haben');
            $this->assertTrue($templatedata['is_phase1']);
            $this->assertFalse($templatedata['is_phase2']);
        } else if ($phase === 2 || $phase === 3) {
            $this->assertEquals('orange', $variant, 'Phase 2a/2b sollte orange tip_box haben');
            $this->assertFalse($templatedata['is_phase1']);
            $this->assertTrue($templatedata['is_phase2']);
        }
        // Phase 0 (Fallback) wird nicht getestet, da Nudge dann nicht aktiv sein sollte.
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

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Erstelle Nudge-Record.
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

        // Wenn nicht Phase 0, sollten die Flags XOR sein.
        if ($templatedata['phase'] !== 0) {
            $this->assertNotEquals(
                $templatedata['is_phase1'],
                $templatedata['is_phase2'],
                'is_phase1 und is_phase2 sollten nicht beide true oder beide false sein'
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

        // Test 1: Nudge vor 30 Minuten erstellt -> sollte "Minuten" zeigen.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time() - (30 * 60), // 30 Minuten.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $data = nudge::get_template_data($record);
        $this->assertStringContainsString('Minuten', $data['triggerdate']);

        // Test 2: Nudge vor 5 Stunden erstellt -> sollte "Stunden" zeigen.
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (5 * HOURSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $data = nudge::get_template_data($record);
        $this->assertStringContainsString('Stunden', $data['triggerdate']);

        // Test 3: Nudge vor 3 Tagen erstellt -> sollte "Tagen" zeigen.
        $DB->update_record('block_nudger_nudges', (object)[
            'id' => $nudgeid,
            'timecreated' => time() - (3 * DAYSECS),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $data = nudge::get_template_data($record);
        $this->assertStringContainsString('Tage', $data['triggerdate']);
    }
}
