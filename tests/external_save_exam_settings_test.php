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

use block_nudger\external\save_exam_settings;
use block_nudger\nudge\nudge;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Unit tests for the save_exam_settings webservice.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\external\save_exam_settings
 * @runTestsInSeparateProcesses
 */
final class external_save_exam_settings_test extends \advanced_testcase {

    /**
     * Test that execute creates new exam settings when none exist.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_creates_new_settings(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Set current user.
        $this->setUser($user);

        // Grant capability in course context.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Verify no exam settings exist yet.
        $existingcount = $DB->count_records('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
        ]);
        $this->assertEquals(0, $existingcount);

        // Execute webservice.
        $examdate = strtotime('+14 days midnight');
        $examtype = 'klausur';
        $result = save_exam_settings::execute($course->id, $examdate, $examtype);

        // Verify result.
        $this->assertTrue($result);

        // Verify record was created.
        $record = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
        ]);
        $this->assertNotFalse($record);
        $this->assertEquals($examdate, $record->exam_date);
        $this->assertEquals($examtype, $record->exam_type);
        $this->assertEquals($user->id, $record->usermodified);
        $this->assertGreaterThan(0, $record->timecreated);
        $this->assertGreaterThan(0, $record->timemodified);
    }

    /**
     * Test that execute updates existing exam settings.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_updates_existing_settings(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create initial exam settings.
        $initialdate = strtotime('+7 days midnight');
        $initialtype = 'klausur';
        $now = time();
        $insertid = $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'exam_date' => $initialdate,
            'exam_type' => $initialtype,
            'usermodified' => $user->id,
            'timecreated' => $now - HOURSECS,
            'timemodified' => $now - HOURSECS,
        ]);

        // Execute webservice with updated values.
        $newdate = strtotime('+21 days midnight');
        $newtype = 'portfolio';
        $result = save_exam_settings::execute($course->id, $newdate, $newtype);

        // Verify result.
        $this->assertTrue($result);

        // Verify record was updated (not a new one created).
        $count = $DB->count_records('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
        ]);
        $this->assertEquals(1, $count);

        // Verify values were updated.
        $record = $DB->get_record('block_nudger_exam_settings', ['id' => $insertid]);
        $this->assertEquals($newdate, $record->exam_date);
        $this->assertEquals($newtype, $record->exam_type);
        $this->assertGreaterThanOrEqual($now, $record->timemodified);
    }

    /**
     * Test that execute validates exam type and rejects invalid values.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_validates_exam_type(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $examdate = strtotime('+14 days midnight');

        // Test valid exam types.
        $result = save_exam_settings::execute($course->id, $examdate, 'klausur');
        $this->assertTrue($result);

        $result = save_exam_settings::execute($course->id, $examdate, 'portfolio');
        $this->assertTrue($result);

        // Test invalid exam type (must be alphabetic to pass PARAM_ALPHA validation).
        $this->expectException(\invalid_parameter_exception::class);
        $this->expectExceptionMessage('Invalid exam type');
        save_exam_settings::execute($course->id, $examdate, 'essay');
    }

    /**
     * Test that execute returns correct success structure (boolean true).
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     * @covers \block_nudger\external\save_exam_settings::execute_returns
     */
    public function test_execute_returns_success_structure(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $examdate = strtotime('+14 days midnight');
        $examtype = 'klausur';

        // Execute and verify return type.
        $result = save_exam_settings::execute($course->id, $examdate, $examtype);

        $this->assertIsBool($result);
        $this->assertTrue($result);

        // Verify the return definition.
        $returnsdescription = save_exam_settings::execute_returns();
        $this->assertInstanceOf(\external_value::class, $returnsdescription);
    }

    /**
     * Test that execute dismisses active exam_prep_activate nudge when present.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_dismisses_exam_prep_activate_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active exam_prep_activate nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Verify nudge is active.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);

        // Execute webservice.
        $examdate = strtotime('+14 days midnight');
        $result = save_exam_settings::execute($course->id, $examdate, 'klausur');
        $this->assertTrue($result);

        // Verify nudge was dismissed (state changed to inactive).
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $nudge->state);
    }

    /**
     * Test that execute also dismisses exam_generic nudge when present.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_dismisses_exam_generic_nudge(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active exam_generic nudge.
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_generic',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Verify nudge is active.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge->state);

        // Execute webservice.
        $examdate = strtotime('+14 days midnight');
        $result = save_exam_settings::execute($course->id, $examdate, 'klausur');
        $this->assertTrue($result);

        // Verify nudge was dismissed.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $this->assertEquals(nudge::STATE_INACTIVE, $nudge->state);
    }

    /**
     * Test that execute updates dateexpires for existing exam_personal nudges.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_updates_exam_personal_expiry(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create an active exam_personal nudge with old expiry.
        $oldexpiry = strtotime('+7 days midnight') + DAYSECS - 1;
        $nudgeid = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'dateexpires' => $oldexpiry,
            'timecreated' => time() - HOURSECS,
            'timemodified' => time() - HOURSECS,
            'usermodified' => $user->id,
        ]);

        // Execute webservice with new exam date.
        $newexamdate = strtotime('+21 days midnight');
        $result = save_exam_settings::execute($course->id, $newexamdate, 'klausur');
        $this->assertTrue($result);

        // Verify dateexpires was updated to end of new exam day.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
        $expectedexpiry = $newexamdate + DAYSECS - 1;
        $this->assertEquals($expectedexpiry, $nudge->dateexpires);
    }

    /**
     * Test that execute requires the correct capability.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_requires_capability(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Do NOT grant the capability - should fail.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_PROHIBIT, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        $examdate = strtotime('+14 days midnight');

        $this->expectException(\required_capability_exception::class);
        save_exam_settings::execute($course->id, $examdate, 'klausur');
    }

    /**
     * Test that execute rejects exam dates in the past.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_rejects_past_exam_date(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Try to set exam date in the past.
        $pastdate = strtotime('-1 day midnight');

        $this->expectException(\invalid_parameter_exception::class);
        $this->expectExceptionMessage('Exam date cannot be in the past');
        save_exam_settings::execute($course->id, $pastdate, 'klausur');
    }

    /**
     * Test that execute accepts today as a valid exam date.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_accepts_today_as_exam_date(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Set exam date to today (start of day).
        $today = strtotime('today midnight');

        $result = save_exam_settings::execute($course->id, $today, 'klausur');
        $this->assertTrue($result);

        // Verify record was created with today's date.
        $record = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course->id,
        ]);
        $this->assertEquals($today, $record->exam_date);
    }

    /**
     * Test that execute_parameters returns correct structure.
     *
     * @covers \block_nudger\external\save_exam_settings::execute_parameters
     */
    public function test_execute_parameters_structure(): void {
        $params = save_exam_settings::execute_parameters();

        $this->assertInstanceOf(\external_function_parameters::class, $params);

        $keys = $params->keys;
        $this->assertArrayHasKey('courseid', $keys);
        $this->assertArrayHasKey('examdate', $keys);
        $this->assertArrayHasKey('examtype', $keys);

        $this->assertInstanceOf(\external_value::class, $keys['courseid']);
        $this->assertInstanceOf(\external_value::class, $keys['examdate']);
        $this->assertInstanceOf(\external_value::class, $keys['examtype']);
    }

    /**
     * Test that multiple users can have separate exam settings for the same course.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_handles_multiple_users(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user1->id, $course->id, 'student');
        $generator->enrol_user($user2->id, $course->id, 'student');

        // Grant capability for both users.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // User 1 sets exam settings.
        $this->setUser($user1);
        $examdate1 = strtotime('+14 days midnight');
        $result1 = save_exam_settings::execute($course->id, $examdate1, 'klausur');
        $this->assertTrue($result1);

        // User 2 sets different exam settings.
        $this->setUser($user2);
        $examdate2 = strtotime('+21 days midnight');
        $result2 = save_exam_settings::execute($course->id, $examdate2, 'portfolio');
        $this->assertTrue($result2);

        // Verify both records exist with correct values.
        $record1 = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $user1->id,
            'courseid' => $course->id,
        ]);
        $record2 = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $user2->id,
            'courseid' => $course->id,
        ]);

        $this->assertEquals($examdate1, $record1->exam_date);
        $this->assertEquals('klausur', $record1->exam_type);
        $this->assertEquals($examdate2, $record2->exam_date);
        $this->assertEquals('portfolio', $record2->exam_type);
    }

    /**
     * Test that same user can have different exam settings for different courses.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_handles_multiple_courses(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course1 = $generator->create_course();
        $course2 = $generator->create_course();
        $generator->enrol_user($user->id, $course1->id, 'student');
        $generator->enrol_user($user->id, $course2->id, 'student');

        $this->setUser($user);

        // Grant capability for both courses.
        $coursecontext1 = \context_course::instance($course1->id);
        $coursecontext2 = \context_course::instance($course2->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext1->id);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext2->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Set exam settings for course 1.
        $examdate1 = strtotime('+14 days midnight');
        $result1 = save_exam_settings::execute($course1->id, $examdate1, 'klausur');
        $this->assertTrue($result1);

        // Set exam settings for course 2.
        $examdate2 = strtotime('+28 days midnight');
        $result2 = save_exam_settings::execute($course2->id, $examdate2, 'portfolio');
        $this->assertTrue($result2);

        // Verify both records exist with correct values.
        $record1 = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course1->id,
        ]);
        $record2 = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $user->id,
            'courseid' => $course2->id,
        ]);

        $this->assertEquals($examdate1, $record1->exam_date);
        $this->assertEquals('klausur', $record1->exam_type);
        $this->assertEquals($examdate2, $record2->exam_date);
        $this->assertEquals('portfolio', $record2->exam_type);
    }

    /**
     * Test that only nudges belonging to the current user are dismissed.
     *
     * @covers \block_nudger\external\save_exam_settings::execute
     */
    public function test_execute_only_dismisses_own_nudges(): void {
        global $DB;
        $this->resetAfterTest(true);

        // Create test data.
        $generator = $this->getDataGenerator();
        $user1 = $generator->create_user();
        $user2 = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user1->id, $course->id, 'student');
        $generator->enrol_user($user2->id, $course->id, 'student');

        // Grant capability.
        $coursecontext = \context_course::instance($course->id);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('block/nudger:editnudge', CAP_ALLOW, $roleid, $coursecontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Create active exam_prep_activate nudges for both users.
        $nudgeid1 = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user1->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user1->id,
        ]);

        $nudgeid2 = $DB->insert_record('block_nudger_nudges', [
            'userid' => $user2->id,
            'courseid' => $course->id,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'test_trigger',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user2->id,
        ]);

        // User 1 saves exam settings.
        $this->setUser($user1);
        $examdate = strtotime('+14 days midnight');
        save_exam_settings::execute($course->id, $examdate, 'klausur');

        // Verify only user1's nudge was dismissed.
        $nudge1 = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid1]);
        $nudge2 = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid2]);

        $this->assertEquals(nudge::STATE_INACTIVE, $nudge1->state);
        $this->assertEquals(nudge::STATE_ACTIVE, $nudge2->state);
    }
}
