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
 * Unit tests for the exam_personal nudge class - template data tests.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace block_nudger;

use block_nudger\nudge\exam_personal;
use block_nudger\nudge\nudge;

/**
 * Unit tests for the exam_personal nudge class - template data tests.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\exam_personal
 */
final class nudge_exam_personal_template_test extends \advanced_testcase {
    /**
     * Test countdown calculation and phase determination.
     *
     * Phase 1 (T-14): > 3 days left, orange countdown variant
     * Phase 2 (T-3): <= 3 days left, red countdown variant
     *
     * @covers \block_nudger\nudge\exam_personal::get_t_data
     */
    public function test_countdown_calculation(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Test 1: Phase 1 (T-14) - 10 Tage bis Prüfung.
        $examdate10 = time() + (10 * DAYSECS);
        $settingsid = $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $examdate10,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();

        $this->assertEquals(10, $data['days_left']);
        $this->assertEquals('orange', $data['countdown_variant']);
        $this->assertCount(2, $data['recommended_steps']); // T-14 has 2 steps.

        // Test 2: Phase 2 (T-3) - 2 Tage bis Prüfung.
        $examdate2 = time() + (2 * DAYSECS);
        $DB->update_record('block_nudger_exam_settings', (object)[
            'id' => $settingsid,
            'exam_date' => $examdate2,
            'timemodified' => time(),
        ]);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();

        $this->assertEquals(2, $data['days_left']);
        $this->assertEquals('red', $data['countdown_variant']);
        $this->assertCount(2, $data['recommended_steps']); // T-3 also has 2 steps.
    }

    /**
     * Test that countdown_variant changes at the T-3 boundary.
     *
     * @covers \block_nudger\nudge\exam_personal::get_t_data
     */
    public function test_countdown_variant_at_phase_boundary(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Test boundary: 4 days = Phase 1 (orange).
        // The HOURSECS buffer keeps floor(days_left) stable if the wall clock
        // crosses a second boundary between here and the internal time() call.
        $settingsid = $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (4 * DAYSECS) + HOURSECS,
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();

        $this->assertEquals(4, $data['days_left']);
        $this->assertEquals('orange', $data['countdown_variant'], '4 Tage sollte Phase 1 (orange) sein');

        // Test boundary: 3 days = Phase 2 (red).
        $DB->update_record('block_nudger_exam_settings', (object)[
            'id' => $settingsid,
            'exam_date' => time() + (3 * DAYSECS) + HOURSECS,
            'timemodified' => time(),
        ]);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging();

        $this->assertEquals(3, $data['days_left']);
        $this->assertEquals('red', $data['countdown_variant'], '3 Tage sollte Phase 2 (red) sein');
    }

    /**
     * Test get_template_data without exam settings returns error.
     *
     * @covers \block_nudger\nudge\exam_personal::get_t_data
     */
    public function test_get_template_data_without_exam_settings(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Erstelle Nudge-Record OHNE Exam-Settings.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $data = nudge::get_template_data($record);

        // Sollte Fallback-Daten mit error zurückgeben.
        $this->assertArrayHasKey('title', $data);
        $this->assertArrayHasKey('icon', $data);
        $this->assertArrayHasKey('error', $data);
        $this->assertEquals('Exam settings not found', $data['error']);
    }

    /**
     * Test triggerdate formatting works correctly.
     *
     * @covers \block_nudger\nudge\exam_personal::get_t_data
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

        // Erstelle Exam-Settings.
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (10 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Test 1: Nudge created 30 minutes ago -> should show "minutes".
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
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
     * Test that recommended steps differ between phases.
     *
     * @covers \block_nudger\nudge\exam_personal::get_t_data
     */
    public function test_recommended_steps_differ_by_phase(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Phase 1 (10 Tage).
        $settingsid = $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (10 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $dataphase1 = nudge::get_template_data($record);
        $this->resetDebugging();

        // Phase 2 (2 Tage).
        $DB->update_record('block_nudger_exam_settings', (object)[
            'id' => $settingsid,
            'exam_date' => time() + (2 * DAYSECS),
            'timemodified' => time(),
        ]);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $dataphase2 = nudge::get_template_data($record);
        $this->resetDebugging();

        // Prüfe dass sich die Steps unterscheiden.
        $this->assertNotEquals(
            $dataphase1['recommended_steps'],
            $dataphase2['recommended_steps'],
            'Recommended steps sollten sich zwischen Phase 1 und Phase 2 unterscheiden'
        );

        // Prüfe dass Phase 1 T-14 Steps enthält.
        $this->assertContains(
            get_string('exam_personal_step_t14_1', 'block_nudger'),
            $dataphase1['recommended_steps']
        );

        // Prüfe dass Phase 2 T-3 Steps enthält.
        $this->assertContains(
            get_string('exam_personal_step_t3_1', 'block_nudger'),
            $dataphase2['recommended_steps']
        );
    }

    /**
     * Test tips differ between exam types and phases.
     *
     * @covers \block_nudger\nudge\exam_personal::get_t_data
     */
    public function test_tips_differ_by_type_and_phase(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Klausur Phase 1.
        $settingsid = $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => time() + (10 * DAYSECS),
            'exam_type' => 'klausur',
            'usermodified' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $dataklausurt14 = nudge::get_template_data($record);
        $this->resetDebugging();

        // Klausur Phase 2.
        $DB->update_record('block_nudger_exam_settings', (object)[
            'id' => $settingsid,
            'exam_date' => time() + (2 * DAYSECS),
            'timemodified' => time(),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $dataklausurt3 = nudge::get_template_data($record);
        $this->resetDebugging();

        // Portfolio Phase 1.
        $DB->update_record('block_nudger_exam_settings', (object)[
            'id' => $settingsid,
            'exam_date' => time() + (10 * DAYSECS),
            'exam_type' => 'portfolio',
            'timemodified' => time(),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $dataportfoliot14 = nudge::get_template_data($record);
        $this->resetDebugging();

        // Portfolio Phase 2.
        $DB->update_record('block_nudger_exam_settings', (object)[
            'id' => $settingsid,
            'exam_date' => time() + (2 * DAYSECS),
            'timemodified' => time(),
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $dataportfoliot3 = nudge::get_template_data($record);
        $this->resetDebugging();

        // Alle vier Kombinationen sollten unterschiedliche Tips haben.
        $tips = [
            $dataklausurt14['tip_box']['content'],
            $dataklausurt3['tip_box']['content'],
            $dataportfoliot14['tip_box']['content'],
            $dataportfoliot3['tip_box']['content'],
        ];

        $uniquetips = array_unique($tips);
        $this->assertCount(4, $uniquetips, 'Alle 4 Kombinationen von Typ/Phase sollten unterschiedliche Tips haben');
    }
}
