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

use block_nudger\nudge\next_steps;
use block_nudger\nudge\nudge;

defined('MOODLE_INTERNAL') || die();

/**
 * Unit tests for the next_steps nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\next_steps
 */
final class nudge_next_steps_test extends \advanced_testcase {

    /**
     * Test that get_priority returns HIGH priority.
     *
     * @covers \block_nudger\nudge\next_steps::get_priority
     */
    public function test_get_priority_returns_high(): void {
        // next_steps sollte PRIORITY_HIGH (30) zurückgeben.
        $priority = next_steps::get_priority();

        $this->assertEquals(nudge::PRIORITY_HIGH, $priority);
        $this->assertEquals(30, $priority);
    }

    /**
     * Test that has_items returns false when no items exist.
     *
     * @covers \block_nudger\nudge\next_steps::has_items
     */
    public function test_has_items_returns_false_when_empty(): void {
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Enrolle den User im Kurs.
        $generator->enrol_user($user->id, $course->id, 'student');

        // Ohne Assignments oder neue Materialien sollte has_items false sein.
        $result = next_steps::has_items($course->id, $user->id);

        $this->assertFalse($result);
    }

    /**
     * Test that has_items returns true when assignment exists with deadline in 7 days.
     *
     * @covers \block_nudger\nudge\next_steps::has_items
     */
    public function test_has_items_returns_true_with_upcoming_assignment(): void {
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Enrolle den User.
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle ein Assignment mit Deadline in 3 Tagen.
        $assigngenerator = $generator->get_plugin_generator('mod_assign');
        $assigngenerator->create_instance([
            'course' => $course->id,
            'name' => 'Test Assignment',
            'duedate' => time() + (3 * DAYSECS), // In 3 Tagen.
        ]);

        // Jetzt sollte has_items true sein.
        $result = next_steps::has_items($course->id, $user->id);

        $this->assertTrue($result);
    }

    /**
     * Test that deactivate_after_page_views deactivates nudge after 5 views.
     *
     * @covers \block_nudger\nudge\next_steps::deactivate_after_page_views
     */
    public function test_deactivate_after_page_views(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle einen aktiven next_steps Nudge direkt in der DB.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS, // Vor einer Stunde erstellt.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Simuliere 5 Course-Views nach Erstellung des Nudges.
        for ($i = 0; $i < 5; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\core\event\course_viewed',
                'component' => 'core',
                'action' => 'viewed',
                'target' => 'course',
                'objecttable' => 'course',
                'objectid' => $course->id,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * 60), // Verteilt über die letzte Stunde.
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 2, // Participating level.
                'crud' => 'r', // Read operation.
                'origin' => 'web',
                'ip' => '127.0.0.1',
            ]);
        }

        // Führe die Deaktivierung aus.
        next_steps::deactivate_after_page_views($user->id, $course->id);

        // Prüfe, dass der Nudge jetzt inaktiv ist.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $updatednudge->state);
    }

    /**
     * Test that deactivate_after_page_views does NOT deactivate with less than 5 views.
     *
     * @covers \block_nudger\nudge\next_steps::deactivate_after_page_views
     */
    public function test_deactivate_keeps_active_with_few_views(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle einen aktiven next_steps Nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Simuliere nur 3 Course-Views (weniger als 5).
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\core\event\course_viewed',
                'component' => 'core',
                'action' => 'viewed',
                'target' => 'course',
                'objecttable' => 'course',
                'objectid' => $course->id,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * 60),
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 2, // Participating level.
                'crud' => 'r', // Read operation.
                'origin' => 'web',
                'ip' => '127.0.0.1',
            ]);
        }

        // Führe die Deaktivierung aus.
        next_steps::deactivate_after_page_views($user->id, $course->id);

        // Nudge sollte weiterhin aktiv sein.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, $updatednudge->state);
    }

    /**
     * Test get_info_context returns expected structure.
     *
     * @covers \block_nudger\nudge\next_steps::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = next_steps::get_info_context();

        // Prüfe, dass alle erwarteten Sections vorhanden sind.
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Prüfe die Struktur der data_section.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);
    }

    /**
     * Test that is_cancelled enforces max 1x/week frequency limit.
     *
     * @covers \block_nudger\nudge\next_steps::is_cancelled
     */
    public function test_is_cancelled_after_max_weekly(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Setze den aktuellen User.
        $this->setUser($user);

        // Simuliere einen next_steps nudge_triggered Event innerhalb der letzten Woche.
        $nudgedata = new \stdClass();
        $nudgedata->nudgetype = 'next_steps';
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() - (3 * DAYSECS), // Vor 3 Tagen.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'edulevel' => 2,
            'crud' => 'c',
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'other' => json_encode(['nudgetype' => 'next_steps']),
        ]);

        // is_cancelled sollte true zurückgeben, da bereits 1x in der letzten Woche getriggert.
        $result = next_steps::is_cancelled();
        $this->assertTrue($result);
    }

    /**
     * Test that is_cancelled respects week boundary (new week resets counter).
     *
     * @covers \block_nudger\nudge\next_steps::is_cancelled
     */
    public function test_is_cancelled_respects_week_boundary(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Setze den aktuellen User.
        $this->setUser($user);

        // Simuliere einen next_steps nudge_triggered Event vor 8 Tagen (außerhalb der Woche).
        $nudgedata = new \stdClass();
        $nudgedata->nudgetype = 'next_steps';
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\block_nudger\event\nudge_triggered',
            'component' => 'block_nudger',
            'action' => 'triggered',
            'target' => 'nudge',
            'objecttable' => 'block_nudger_nudges',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => time() - (8 * DAYSECS), // Vor 8 Tagen (außerhalb 7-Tage-Fenster).
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE,
            'contextinstanceid' => $course->id,
            'edulevel' => 2,
            'crud' => 'c',
            'origin' => 'web',
            'ip' => '127.0.0.1',
            'other' => json_encode(['nudgetype' => 'next_steps']),
        ]);

        // is_cancelled sollte false zurückgeben, da der Trigger über eine Woche her ist.
        $result = next_steps::is_cancelled();
        $this->assertFalse($result);
    }

    /**
     * Test that deactivate_after_page_views deactivates when user views assignment.
     *
     * @covers \block_nudger\nudge\next_steps::deactivate_after_page_views
     */
    public function test_deactivate_on_assignment_view(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle einen aktiven next_steps Nudge.
        $nudgecreated = time() - HOURSECS;
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => $nudgecreated,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Simuliere einen Assignment-View nach Erstellung des Nudges.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_assign\event\course_module_viewed',
            'component' => 'mod_assign',
            'action' => 'viewed',
            'target' => 'course_module',
            'objecttable' => 'assign',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => $nudgecreated + 60, // Eine Minute nach Nudge-Erstellung.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => 1,
            'edulevel' => 2,
            'crud' => 'r',
            'origin' => 'web',
            'ip' => '127.0.0.1',
        ]);

        // Führe die Deaktivierung aus.
        next_steps::deactivate_after_page_views($user->id, $course->id);

        // Prüfe, dass der Nudge jetzt inaktiv ist.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $updatednudge->state);
    }

    /**
     * Test that deactivate_after_page_views deactivates when user views material.
     *
     * @covers \block_nudger\nudge\next_steps::deactivate_after_page_views
     */
    public function test_deactivate_on_material_view(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle einen aktiven next_steps Nudge.
        $nudgecreated = time() - HOURSECS;
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => $nudgecreated,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Simuliere einen Resource-View nach Erstellung des Nudges.
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_resource\event\course_module_viewed',
            'component' => 'mod_resource',
            'action' => 'viewed',
            'target' => 'course_module',
            'objecttable' => 'resource',
            'objectid' => 1,
            'courseid' => $course->id,
            'userid' => $user->id,
            'timecreated' => $nudgecreated + 60, // Eine Minute nach Nudge-Erstellung.
            'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => 1,
            'edulevel' => 2,
            'crud' => 'r',
            'origin' => 'web',
            'ip' => '127.0.0.1',
        ]);

        // Führe die Deaktivierung aus.
        next_steps::deactivate_after_page_views($user->id, $course->id);

        // Prüfe, dass der Nudge jetzt inaktiv ist.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $updatednudge->state);
    }

    /**
     * Test that has_items returns true when assignment deadline is exactly 7 days away.
     *
     * @covers \block_nudger\nudge\next_steps::has_items
     */
    public function test_has_items_deadline_at_7_days(): void {
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Enrolle den User.
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle ein Assignment mit Deadline genau in 7 Tagen (Boundary-Test).
        $assigngenerator = $generator->get_plugin_generator('mod_assign');
        $assigngenerator->create_instance([
            'course' => $course->id,
            'name' => 'Test Assignment - 7 days',
            'duedate' => time() + (7 * DAYSECS),
        ]);

        // has_items sollte true sein (7 Tage ist innerhalb des 7-Tage-Fensters).
        $result = next_steps::has_items($course->id, $user->id);

        $this->assertTrue($result);
    }

    /**
     * Test that has_items returns false when assignment deadline is 8 days away.
     *
     * @covers \block_nudger\nudge\next_steps::has_items
     */
    public function test_has_items_deadline_at_8_days(): void {
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Enrolle den User.
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle ein Assignment mit Deadline in 8 Tagen (außerhalb des 7-Tage-Fensters).
        $assigngenerator = $generator->get_plugin_generator('mod_assign');
        $assigngenerator->create_instance([
            'course' => $course->id,
            'name' => 'Test Assignment - 8 days',
            'duedate' => time() + (8 * DAYSECS),
        ]);

        // has_items sollte false sein (8 Tage ist außerhalb des 7-Tage-Fensters).
        $result = next_steps::has_items($course->id, $user->id);

        $this->assertFalse($result);
    }
}
