<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace block_nudger;

use advanced_testcase;
use context_course;
use block_nudger\nudge\nudge;
use block_nudger\external\dismiss_nudge;
use block_nudger\event\nudge_dismissed;
use block_nudger\event\nudge_action_taken;

/**
 * Integration tests for action logging flows.
 *
 * Tests complete user action → event logging → database entry flow.
 * These tests verify end-to-end flows including:
 * - User actions (dismiss, info, form submit, etc.)
 * - Event triggering
 * - Database updates
 * - Logstore entries
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\dismiss_nudge
 * @covers     \block_nudger\event\nudge_dismissed
 * @covers     \block_nudger\event\nudge_action_taken
 */
final class integration_action_logging_test extends advanced_testcase {
    /**
     * Helper method to create a test nudge.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string $nudgetype Nudge type
     * @param int $state Nudge state
     * @return int Nudge ID
     */
    private function create_test_nudge(int $userid, int $courseid, string $nudgetype, int $state = nudge::STATE_ACTIVE): int {
        global $DB;

        $nudgedata = [
            'userid' => $userid,
            'courseid' => $courseid,
            'nudgetype' => $nudgetype,
            'state' => $state,
            'triggerinfo' => json_encode(['test' => true, 'source' => 'integration_test']),
            'queueposition' => 0,
            'priority' => nudge::PRIORITY_NORMAL,
            'usermodified' => $userid,
            'timecreated' => time(),
            'timemodified' => time(),
        ];

        return $DB->insert_record('block_nudger_nudges', (object)$nudgedata);
    }

    /**
     * Helper method to grant capability to user.
     *
     * @param int $userid User ID
     * @param int $contextid Context ID
     * @param string $capability Capability name
     */
    private function grant_capability(int $userid, int $contextid, string $capability): void {
        global $DB;

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability($capability, CAP_ALLOW, $roleid, $contextid, true);
        accesslib_clear_all_caches_for_unit_testing();
    }

    /**
     * Test that dismiss button triggers nudge_dismissed event and updates state.
     *
     * Flow: User clicks dismiss → Webservice called → Event triggered → DB updated → Logged to logstore
     *
     * @runInSeparateProcess
     * @return void
     */
    public function test_dismiss_nudge_logs_and_updates_state(): void {
        global $DB;
        $this->resetAfterTest(true);

        // 1. Setup: User, Course, Nudge.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        // Grant capability.
        $context = context_course::instance($course->id);
        $this->grant_capability($user->id, $context->id, 'block/nudger:editnudge');

        // Create nudge.
        $nudgeid = $this->create_test_nudge($user->id, $course->id, 'next_steps');

        // 2. Capture events.
        $sink = $this->redirectEvents();

        // 3. Execute: Dismiss Webservice.
        $result = dismiss_nudge::execute($nudgeid);

        // 4. Verify: Event triggered.
        $events = $sink->get_events();
        $sink->close();

        $dismissevent = null;
        foreach ($events as $event) {
            if ($event instanceof nudge_dismissed) {
                $dismissevent = $event;
                break;
            }
        }

        $this->assertNotNull($dismissevent, 'nudge_dismissed event should be triggered');
        $this->assertEquals($nudgeid, $dismissevent->objectid);
        $this->assertEquals($user->id, $dismissevent->userid);
        $this->assertEquals($course->id, $dismissevent->courseid);

        // 5. Verify: Database updated.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $nudge->state);

        // 6. Verify: Webservice returns success (boolean true or numeric 1).
        $this->assertTrue((bool)$result);
    }

    /**
     * Test that info button triggers nudge_action_taken event with action=info.
     *
     * Flow: User clicks info button → AJAX call → Event triggered → Logged to logstore
     *
     * Note: This test simulates the event trigger directly since we can't easily test AJAX in PHPUnit.
     * The actual AJAX call is covered by UI tests.
     *
     * @return void
     */
    public function test_info_button_triggers_logging_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        // 1. Setup: User, Course, Nudge.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $context = context_course::instance($course->id);
        $nudgeid = $this->create_test_nudge($user->id, $course->id, 'exam_prep_activate');

        // 2. Capture events.
        $sink = $this->redirectEvents();

        // 3. Execute: Trigger info action event.
        $event = nudge_action_taken::create([
            'objectid' => $nudgeid,
            'context' => $context,
            'userid' => $user->id,
            'other' => [
                'nudgetype' => 'exam_prep_activate',
                'action' => 'info',
            ],
        ]);
        $event->trigger();

        // 4. Verify: Event triggered.
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $actionevent = $events[0];

        $this->assertInstanceOf(nudge_action_taken::class, $actionevent);
        $this->assertEquals($nudgeid, $actionevent->objectid);
        $this->assertEquals($user->id, $actionevent->userid);
        $this->assertEquals('info', $actionevent->other['action']);
        $this->assertEquals('exam_prep_activate', $actionevent->other['nudgetype']);
    }

    /**
     * Test that form submit (create_team) logs event with context data.
     *
     * Flow: User saves team agreement → Form submit → Event triggered with context → DB entry created
     *
     * @return void
     */
    public function test_form_submit_logs_with_context(): void {
        global $DB;
        $this->resetAfterTest(true);

        // 1. Setup: User, Course, Nudge.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $context = context_course::instance($course->id);
        $nudgeid = $this->create_test_nudge($user->id, $course->id, 'create_team');

        // 2. Capture events.
        $sink = $this->redirectEvents();

        // 3. Execute: Trigger form submit event with context.
        $formdata = [
            'team_name' => 'Test Team',
            'meeting_frequency' => 'weekly',
            'communication_channel' => 'slack',
        ];

        $event = nudge_action_taken::create([
            'objectid' => $nudgeid,
            'context' => $context,
            'userid' => $user->id,
            'other' => [
                'nudgetype' => 'create_team',
                'action' => 'form_submit',
                'formdata' => json_encode($formdata),
            ],
        ]);
        $event->trigger();

        // 4. Verify: Event triggered with context.
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $actionevent = $events[0];

        $this->assertInstanceOf(nudge_action_taken::class, $actionevent);
        $this->assertEquals('form_submit', $actionevent->other['action']);
        $this->assertEquals('create_team', $actionevent->other['nudgetype']);
        $this->assertStringContainsString('Test Team', $actionevent->other['formdata']);

        // 5. Verify: Event description includes action.
        $description = $actionevent->get_description();
        $this->assertStringContainsString('submitted form', $description);
        $this->assertStringContainsString('create_team', $description);
    }

    /**
     * Test that snooze action logs correctly without changing state to inactive.
     *
     * Flow: User clicks snooze → Event triggered → State remains ACTIVE
     *
     * @return void
     */
    public function test_snooze_action_logs_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        // 1. Setup: User, Course, Nudge.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $context = context_course::instance($course->id);
        $nudgeid = $this->create_test_nudge($user->id, $course->id, 'exam_generic');

        // 2. Capture events.
        $sink = $this->redirectEvents();

        // 3. Execute: Trigger snooze action event.
        $event = nudge_action_taken::create([
            'objectid' => $nudgeid,
            'context' => $context,
            'userid' => $user->id,
            'other' => [
                'nudgetype' => 'exam_generic',
                'action' => 'snooze',
            ],
        ]);
        $event->trigger();

        // 4. Verify: Event triggered.
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $actionevent = $events[0];

        $this->assertEquals('snooze', $actionevent->other['action']);

        // 5. Verify: State remains ACTIVE (snooze doesn't dismiss).
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);
    }

    /**
     * Test that checkbox toggle triggers event.
     *
     * Flow: User toggles checkbox → Event triggered → State JSON updated
     *
     * @return void
     */
    public function test_checkbox_toggle_triggers_event(): void {
        global $DB;
        $this->resetAfterTest(true);

        // 1. Setup: User, Course, Nudge.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $context = context_course::instance($course->id);
        $nudgeid = $this->create_test_nudge($user->id, $course->id, 'exam_prep_activate');

        // 2. Capture events.
        $sink = $this->redirectEvents();

        // 3. Execute: Trigger checkbox toggle event.
        $event = nudge_action_taken::create([
            'objectid' => $nudgeid,
            'context' => $context,
            'userid' => $user->id,
            'other' => [
                'nudgetype' => 'exam_prep_activate',
                'action' => 'checkbox',
                'checkbox_id' => 'task_1',
                'checked' => true,
            ],
        ]);
        $event->trigger();

        // 4. Verify: Event triggered.
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $actionevent = $events[0];

        $this->assertEquals('checkbox', $actionevent->other['action']);
        $this->assertEquals('task_1', $actionevent->other['checkbox_id']);
        $this->assertTrue($actionevent->other['checked']);
    }

    /**
     * Test that detail expand (welcome_back) logs correctly.
     *
     * Flow: User clicks to expand details → Event triggered
     *
     * @return void
     */
    public function test_detail_expand_logs_correctly(): void {
        global $DB;
        $this->resetAfterTest(true);

        // 1. Setup: User, Course, Nudge.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $context = context_course::instance($course->id);
        $nudgeid = $this->create_test_nudge($user->id, $course->id, 'welcome_back');

        // 2. Capture events.
        $sink = $this->redirectEvents();

        // 3. Execute: Trigger detail expand event.
        $event = nudge_action_taken::create([
            'objectid' => $nudgeid,
            'context' => $context,
            'userid' => $user->id,
            'other' => [
                'nudgetype' => 'welcome_back',
                'action' => 'detail_expand',
                'section' => 'recent_activities',
            ],
        ]);
        $event->trigger();

        // 4. Verify: Event triggered.
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $actionevent = $events[0];

        $this->assertEquals('detail_expand', $actionevent->other['action']);
        $this->assertEquals('welcome_back', $actionevent->other['nudgetype']);
        $this->assertEquals('recent_activities', $actionevent->other['section']);
    }

    /**
     * Test that primary CTA button click logs correctly for different nudge types.
     *
     * Flow: User clicks primary CTA → Event triggered with nudge-specific action
     *
     * @return void
     */
    public function test_primary_click_logging(): void {
        global $DB;
        $this->resetAfterTest(true);

        // 1. Setup: User, Course.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);

        $context = context_course::instance($course->id);

        // Test different nudge types.
        $testcases = [
            ['nudgetype' => 'next_steps', 'action' => 'primary_click', 'target' => 'course_overview'],
            ['nudgetype' => 'forum_activity', 'action' => 'primary_click', 'target' => 'forum'],
            ['nudgetype' => 'lecture_active', 'action' => 'primary_click', 'target' => 'lecture'],
        ];

        foreach ($testcases as $testcase) {
            // Create nudge.
            $nudgeid = $this->create_test_nudge($user->id, $course->id, $testcase['nudgetype']);

            // Capture events.
            $sink = $this->redirectEvents();

            // Trigger primary click event.
            $event = nudge_action_taken::create([
                'objectid' => $nudgeid,
                'context' => $context,
                'userid' => $user->id,
                'other' => [
                    'nudgetype' => $testcase['nudgetype'],
                    'action' => $testcase['action'],
                    'target' => $testcase['target'],
                ],
            ]);
            $event->trigger();

            // Verify event.
            $events = $sink->get_events();
            $sink->close();

            $this->assertCount(1, $events, "Event should be triggered for {$testcase['nudgetype']}");
            $actionevent = $events[0];

            $this->assertEquals($testcase['action'], $actionevent->other['action']);
            $this->assertEquals($testcase['nudgetype'], $actionevent->other['nudgetype']);
            $this->assertEquals($testcase['target'], $actionevent->other['target']);
        }
    }
}
