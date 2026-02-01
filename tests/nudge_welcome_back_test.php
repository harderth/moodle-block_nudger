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

use block_nudger\nudge\welcome_back;
use block_nudger\nudge\nudge;
use block_nudger\trigger\trigger;

defined('MOODLE_INTERNAL') || die();

/**
 * Mock trigger class for testing from_trigger method.
 */
class mock_trigger extends trigger {
    /**
     * Constructor.
     * @param int $courseid
     */
    public function __construct(int $courseid) {
        $this->courseid = $courseid;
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
 * Unit tests for the welcome_back nudge class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\nudge\welcome_back
 */
final class nudge_welcome_back_test extends \advanced_testcase {

    /**
     * Test that get_priority returns HIGH priority.
     *
     * @covers \block_nudger\nudge\welcome_back::get_priority
     */
    public function test_get_priority_returns_high(): void {
        // welcome_back sollte PRIORITY_HIGH (30) zurückgeben.
        $priority = welcome_back::get_priority();

        $this->assertEquals(nudge::PRIORITY_HIGH, $priority);
        $this->assertEquals(30, $priority);
    }

    /**
     * Test that calculate_new_materials_count returns count for course.
     *
     * Production mode: Only new materials (<48h, not viewed) since last access.
     *
     * @covers \block_nudger\nudge\welcome_back::calculate_new_materials_count
     */
    public function test_calculate_new_materials_count_with_resources(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Setze User VOR dem Erstellen von Ressourcen (Generator benötigt eingeloggten User).
        $this->setUser($user);

        // Simuliere user_lastaccess (vor 2 Stunden).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        // Erstelle Ressourcen im Kurs (werden als "neu" erkannt, da nach lastaccess erstellt).
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Resource 1']);
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Resource 2']);

        // Zähle neue Materialien (seit letztem Zugriff, < 48h alt, nicht angesehen).
        $count = welcome_back::calculate_new_materials_count($user->id, $course->id);

        // Sollte mindestens 2 sein (unsere erstellten Ressourcen).
        $this->assertGreaterThanOrEqual(2, $count);
    }

    /**
     * Test that calculate_new_materials_count returns 0 for empty course.
     *
     * @covers \block_nudger\nudge\welcome_back::calculate_new_materials_count
     */
    public function test_calculate_new_materials_count_empty_course(): void {
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Kein Inhalt im Kurs.
        $count = welcome_back::calculate_new_materials_count($user->id, $course->id);

        $this->assertEquals(0, $count);
    }

    /**
     * Test that deactivate_on_interaction deactivates nudge when materials count is 0.
     *
     * @covers \block_nudger\nudge\welcome_back::deactivate_on_interaction
     */
    public function test_deactivate_on_interaction_with_no_new_materials(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Erstelle einen aktiven welcome_back Nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Setze User (wird für deactivate_on_interaction benötigt).
        $this->setUser($user);

        // Führe Deaktivierung aus (keine neuen Materialien = sollte deaktivieren).
        welcome_back::deactivate_on_interaction($user->id, $course->id);

        // Prüfe den Status.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $updatednudge->state);
    }

    /**
     * Test that deactivate_on_interaction keeps nudge active when new materials exist.
     *
     * Production mode: Materials are counted as new if they are <48h old,
     * created after last access, and not yet viewed.
     *
     * @covers \block_nudger\nudge\welcome_back::deactivate_on_interaction
     */
    public function test_deactivate_on_interaction_keeps_active_with_materials(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Setze User VOR dem Erstellen von Ressourcen (Generator benötigt eingeloggten User).
        $this->setUser($user);

        // Simuliere user_lastaccess (vor 2 Stunden).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        // Erstelle Ressourcen im Kurs (werden als "neu" erkannt, da nach lastaccess erstellt).
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Resource']);

        // Erstelle einen aktiven welcome_back Nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        // Setze User.
        $this->setUser($user);

        // Führe Deaktivierung aus (mit Materialien = sollte aktiv bleiben).
        welcome_back::deactivate_on_interaction($user->id, $course->id);

        // Prüfe den Status - sollte weiterhin aktiv sein.
        $updatednudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, $updatednudge->state);
    }

    /**
     * Test get_info_context returns expected structure.
     *
     * @covers \block_nudger\nudge\welcome_back::get_info_context
     */
    public function test_get_info_context_structure(): void {
        $context = welcome_back::get_info_context();

        // Prüfe, dass alle erwarteten Sections vorhanden sind.
        $this->assertArrayHasKey('data_section', $context);
        $this->assertArrayHasKey('purpose_section', $context);
        $this->assertArrayHasKey('notice_section', $context);

        // Prüfe die Struktur der data_section.
        $this->assertArrayHasKey('title', $context['data_section']);
        $this->assertArrayHasKey('items', $context['data_section']);
        $this->assertIsArray($context['data_section']['items']);

        // Prüfe die Struktur der purpose_section.
        $this->assertArrayHasKey('title', $context['purpose_section']);
        $this->assertArrayHasKey('content', $context['purpose_section']);
    }

    /**
     * Test was_deactivated_this_session returns false initially.
     *
     * @covers \block_nudger\nudge\welcome_back::was_deactivated_this_session
     */
    public function test_was_deactivated_this_session_returns_false_initially(): void {
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Setze User für Session-Kontext.
        $this->setUser($user);

        // Ohne vorherige Deaktivierung sollte false zurückkommen.
        $result = welcome_back::was_deactivated_this_session($user->id, $course->id);

        $this->assertFalse($result);
    }

    /**
     * Test is_cancelled returns false when no previous triggers exist.
     *
     * @covers \block_nudger\nudge\welcome_back::is_cancelled
     */
    public function test_is_cancelled_returns_false_without_previous_triggers(): void {
        global $USER;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        // Setze User.
        $this->setUser($user);

        // Ohne vorherige Trigger sollte is_cancelled false sein.
        $result = welcome_back::is_cancelled();

        $this->assertFalse($result);
    }

    /**
     * Test is_cancelled returns true after MAX_TRIGGERED (2) triggers in a week.
     *
     * @covers \block_nudger\nudge\welcome_back::is_cancelled
     */
    public function test_is_cancelled_returns_true_after_max_triggers(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Setze User.
        $this->setUser($user);

        // Simuliere 2 vorherige welcome_back Trigger in der letzten Woche.
        for ($i = 0; $i < 2; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\block_nudger\event\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => 1,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * DAYSECS), // Innerhalb der letzten Woche.
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 0, // Other level.
                'crud' => 'c', // Create operation.
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'other' => json_encode(['nudgetype' => 'welcome_back']),
            ]);
        }

        // Nach 2 Triggern sollte is_cancelled true sein.
        $result = welcome_back::is_cancelled();

        $this->assertTrue($result);
    }

    /**
     * Test that multiple nudge types don't interfere with each other's rate limiting.
     *
     * @covers \block_nudger\nudge\welcome_back::is_cancelled
     */
    public function test_is_cancelled_ignores_other_nudge_types(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        // Setze User.
        $this->setUser($user);

        // Simuliere 3 vorherige next_steps Trigger (nicht welcome_back!).
        for ($i = 0; $i < 3; $i++) {
            $DB->insert_record('logstore_standard_log', [
                'eventname' => '\block_nudger\event\nudge_triggered',
                'component' => 'block_nudger',
                'action' => 'triggered',
                'target' => 'nudge',
                'objecttable' => 'block_nudger_nudges',
                'objectid' => 1,
                'courseid' => $course->id,
                'userid' => $user->id,
                'timecreated' => time() - ($i * DAYSECS),
                'contextid' => \context_course::instance($course->id)->id,
                'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id,
                'edulevel' => 0,
                'crud' => 'c',
                'origin' => 'web',
                'ip' => '127.0.0.1',
                'other' => json_encode(['nudgetype' => 'next_steps']), // Anderer Typ!
            ]);
        }

        // welcome_back sollte NICHT cancelled sein (nur next_steps Trigger vorhanden).
        $result = welcome_back::is_cancelled();

        $this->assertFalse($result);
    }

    // =========================================================================
    // Erweiterte Tests für komplexere Methoden
    // =========================================================================

    /**
     * Test from_trigger creates a nudge with correct properties.
     *
     * @covers \block_nudger\nudge\welcome_back::from_trigger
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
        $trigger = new mock_trigger($course->id);

        // Erstelle Nudge via Factory-Methode.
        $nudge = welcome_back::from_trigger($trigger);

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
        $this->assertEquals('mock_trigger', $triggerinfoProp->getValue($nudge));
    }

    /**
     * Test get_detail_context returns correct structure for materials type.
     *
     * @covers \block_nudger\nudge\welcome_back::get_detail_context
     */
    public function test_get_detail_context_materials_structure(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Setze User.
        $this->setUser($user);

        // Simuliere user_lastaccess (vor 2 Stunden).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        // Erstelle Ressourcen (werden als "neu" erkannt, da nach lastaccess erstellt).
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Material 1']);
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Test Material 2']);

        // Erstelle Nudge-Record (als stdClass wie aus DB).
        $nudgerecord = (object)[
            'id' => 1,
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'timecreated' => time() - HOURSECS,
        ];

        // Hole Detail-Kontext für Materials.
        $context = welcome_back::get_detail_context($nudgerecord, 'materials');

        // Prüfe Struktur.
        $this->assertArrayHasKey('type', $context);
        $this->assertArrayHasKey('title', $context);
        $this->assertArrayHasKey('items', $context);
        $this->assertArrayHasKey('hasitems', $context);
        $this->assertArrayHasKey('emptystring', $context);

        // Prüfe Type-Flags.
        $this->assertTrue($context['type']['materials']);
        $this->assertFalse($context['type']['forum']);

        // Prüfe dass Items vorhanden sind (neue Materials seit lastaccess).
        $this->assertTrue($context['hasitems']);
        $this->assertGreaterThanOrEqual(2, count($context['items']));

        // Prüfe Item-Struktur.
        $firstitem = $context['items'][0];
        $this->assertObjectHasProperty('name', $firstitem);
        $this->assertObjectHasProperty('url', $firstitem);
    }

    /**
     * Test get_detail_context returns correct structure for forum type.
     *
     * @covers \block_nudger\nudge\welcome_back::get_detail_context
     */
    public function test_get_detail_context_forum_structure(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        // Unterdrücke debugging()-Meldungen von user_picture (fehlende Felder).
        $PAGE->set_context(\context_system::instance());

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $otheruser = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Setze User.
        $this->setUser($user);

        // Simuliere user_lastaccess (vor 2 Stunden).
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (2 * HOURSECS),
        ]);

        // Erstelle Forum mit Diskussion und Posts.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id, 'name' => 'Test Forum']);

        // Erstelle Diskussion als anderer User (nach lastaccess, also "neu").
        $this->setUser($otheruser);
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
            'name' => 'Test Discussion',
            'message' => 'Test message content',
        ]);

        // Wechsle zurück zum Test-User.
        $this->setUser($user);

        // Erstelle Nudge-Record.
        $nudgerecord = (object)[
            'id' => 1,
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'timecreated' => time() - HOURSECS,
        ];

        // Hole Detail-Kontext für Forum (debugging-Meldungen können auftreten).
        $this->resetDebugging();
        $context = welcome_back::get_detail_context($nudgerecord, 'forum');
        $this->resetDebugging(); // Ignoriere debugging-Meldungen.

        // Prüfe Struktur.
        $this->assertArrayHasKey('type', $context);
        $this->assertTrue($context['type']['forum']);
        $this->assertFalse($context['type']['materials']);

        // Prüfe dass Items vorhanden sind (neue Posts seit lastaccess).
        $this->assertTrue($context['hasitems']);
        $this->assertGreaterThanOrEqual(1, count($context['items']));
    }

    /**
     * Test get_detail_context returns empty for invalid type.
     *
     * @covers \block_nudger\nudge\welcome_back::get_detail_context
     */
    public function test_get_detail_context_invalid_type(): void {
        $this->resetAfterTest(true);

        // Erstelle Testdaten.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $this->setUser($user);

        // Erstelle Nudge-Record.
        $nudgerecord = (object)[
            'id' => 1,
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'timecreated' => time(),
        ];

        // Hole Detail-Kontext für ungültigen Typ.
        $context = welcome_back::get_detail_context($nudgerecord, 'invalid_type');

        // Sollte leere Items zurückgeben.
        $this->assertFalse($context['hasitems']);
        $this->assertEmpty($context['items']);
        $this->assertEmpty($context['title']);
    }

    /**
     * Helper method to create a complete test environment for get_t_data tests.
     *
     * @return array Array with user, course, and nudge record
     */
    private function create_full_test_environment(): array {
        global $DB;

        $generator = $this->getDataGenerator();

        // Erstelle User und Kurs.
        $user = $generator->create_user([
            'firstname' => 'Test',
            'lastname' => 'User',
        ]);
        $course = $generator->create_course(['fullname' => 'Test Course']);
        $generator->enrol_user($user->id, $course->id, 'student');

        // Setze User.
        $this->setUser($user);

        // Simuliere letzten Kurs-Zugriff vor 3 Tagen.
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (3 * DAYSECS),
        ]);

        // Erstelle Ressourcen.
        $resourcegenerator = $generator->get_plugin_generator('mod_resource');
        $resourcegenerator->create_instance(['course' => $course->id, 'name' => 'Lecture Notes']);

        // Erstelle Forum mit Posts.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forum = $forumgenerator->create_instance(['course' => $course->id]);

        // Erstelle Nudge-Record in DB.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - (2 * HOURSECS), // Vor 2 Stunden erstellt.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $nudgerecord = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);

        return [
            'user' => $user,
            'course' => $course,
            'nudgerecord' => $nudgerecord,
        ];
    }

    /**
     * Test that get_template_data returns complete context for rendering.
     *
     * Note: get_t_data is protected, so we test via the public get_template_data
     * method from the parent class which calls get_t_data internally.
     *
     * @covers \block_nudger\nudge\welcome_back::get_t_data
     */
    public function test_get_template_data_returns_complete_context(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        // Setze $PAGE->context um Fehler zu vermeiden.
        $PAGE->set_context(\context_system::instance());

        // Erstelle vollständige Testumgebung.
        $env = $this->create_full_test_environment();

        // Hole Template-Daten via öffentliche Methode.
        // get_template_data ist in der Basis-Klasse und ruft get_t_data auf.
        // debugging()-Aufrufe werden erwartet (test log, assignment_progress).
        $this->resetDebugging();
        $templatedata = nudge::get_template_data($env['nudgerecord']);
        $this->resetDebugging(); // Ignoriere debugging-Meldungen.

        // Prüfe Basis-Felder.
        $this->assertArrayHasKey('nudgeid', $templatedata);
        $this->assertArrayHasKey('userid', $templatedata);
        $this->assertArrayHasKey('nudgetype', $templatedata);
        $this->assertEquals('welcome_back', $templatedata['nudgetype']);

        // Prüfe User-bezogene Felder.
        $this->assertArrayHasKey('userfullname', $templatedata);
        $this->assertArrayHasKey('title', $templatedata);

        // Prüfe Trigger-Datum.
        $this->assertArrayHasKey('triggerdate', $templatedata);
        $this->assertStringContainsString('Stunden', $templatedata['triggerdate']);

        // Prüfe Abwesenheits-Felder.
        $this->assertArrayHasKey('absence_days', $templatedata);
        $this->assertArrayHasKey('absence_plural', $templatedata);

        // Prüfe Recommendation.
        $this->assertArrayHasKey('recommendation', $templatedata);
        $this->assertArrayHasKey('icon', $templatedata['recommendation']);
        $this->assertArrayHasKey('label', $templatedata['recommendation']);

        // Prüfe List-Items (Materials + Forum).
        $this->assertArrayHasKey('list_items', $templatedata);
        $this->assertCount(2, $templatedata['list_items']);

        // Prüfe erstes Item (Materials).
        $materialsitem = $templatedata['list_items'][0];
        $this->assertEquals('materials', $materialsitem['type']);
        $this->assertArrayHasKey('counter', $materialsitem);
        $this->assertGreaterThanOrEqual(1, $materialsitem['counter']);

        // Prüfe zweites Item (Forum).
        $forumitem = $templatedata['list_items'][1];
        $this->assertEquals('forum', $forumitem['type']);

        // Prüfe Info-Context JSON.
        $this->assertArrayHasKey('infocontext_json', $templatedata);
        $infocontext = json_decode($templatedata['infocontext_json'], true);
        $this->assertArrayHasKey('data_section', $infocontext);
    }

    /**
     * Test triggerdate formatting for different time spans.
     *
     * @covers \block_nudger\nudge\welcome_back::get_t_data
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
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time() - (30 * 60), // 30 Minuten.
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging(); // Ignoriere debugging-Meldungen.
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
     * Test absence_days calculation based on user_lastaccess.
     *
     * @covers \block_nudger\nudge\welcome_back::get_t_data
     */
    public function test_absence_days_calculation(): void {
        global $DB, $PAGE;
        $this->resetAfterTest(true);

        $PAGE->set_context(\context_system::instance());

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Simuliere letzten Zugriff vor 5 Tagen.
        $DB->insert_record('user_lastaccess', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'timeaccess' => time() - (5 * DAYSECS),
        ]);

        // Erstelle Nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);
        $record = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->resetDebugging();
        $data = nudge::get_template_data($record);
        $this->resetDebugging(); // Ignoriere debugging-Meldungen.

        // Sollte 5 Tage Abwesenheit zeigen.
        $this->assertEquals(5, $data['absence_days']);
        $this->assertTrue($data['absence_plural']); // 5 != 1, also plural.
    }
}
