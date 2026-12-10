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
 * Backup and restore tests for the nudger block.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\nudge\nudge;

/**
 * Backup and restore tests for the nudger block.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_nudger_block_task
 * @covers     \backup_nudger_block_structure_step
 * @covers     \restore_nudger_block_task
 * @covers     \restore_nudger_block_structure_step
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Load the backup and restore libraries.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        parent::setUpBeforeClass();
    }

    /**
     * Create a course with a nudger block, a student in a group and plugin data.
     *
     * @return array Course, student and group
     */
    private function create_course_with_data(): array {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['shortname' => 'nudgersource']);
        $generator->create_block('nudger', [
            'parentcontextid' => \context_course::instance($course->id)->id,
            'pagetypepattern' => 'course-view-*',
        ]);

        $student = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Team A']);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);

        $nudgergenerator = $generator->get_plugin_generator('block_nudger');
        $nudgergenerator->create_exam_settings([
            'userid' => $student->id,
            'courseid' => $course->id,
            'exam_date' => 1800000000,
            'exam_type' => 'portfolio',
        ]);
        $nudgergenerator->create_nudge([
            'userid' => $student->id,
            'courseid' => $course->id,
            'groupid' => $group->id,
            'nudgetype' => 'welcome_back',
            'checkeditems' => json_encode(['materials' => 2]),
            'referencetime' => 1700000000,
            'priority' => 30,
            'queueposition' => 0,
        ]);

        $now = time();
        $DB->insert_record('block_nudger_team_agreements', [
            'last_edited_by' => $student->id,
            'groupid' => $group->id,
            'courseid' => $course->id,
            'notes' => 'Weekly sync',
            'nextmeeting' => 'Monday 10:00',
            'status' => 'saved',
            'usermodified' => $student->id,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        return [$course, $student, $group];
    }

    /**
     * Back up a course and restore it into a new course.
     *
     * @param \stdClass $course
     * @param bool $users Whether user data is included in the backup
     * @return int The id of the new course
     */
    private function backup_and_restore(\stdClass $course, bool $users): int {
        global $CFG, $USER;

        $CFG->keeptempdirectoriesonbackup = true;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();

        $newcourseid = \restore_dbops::create_new_course('Nudger copy', 'nudgercopy', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }

    /**
     * Plugin data is restored into the new course when user data is included.
     */
    public function test_restore_with_user_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $student] = $this->create_course_with_data();
        $newcourseid = $this->backup_and_restore($course, true);

        $newgroupid = (int)$DB->get_field('groups', 'id', ['courseid' => $newcourseid, 'name' => 'Team A'], MUST_EXIST);

        $exam = $DB->get_record('block_nudger_exam_settings', ['courseid' => $newcourseid, 'userid' => $student->id]);
        $this->assertNotFalse($exam);
        $this->assertEquals(1800000000, $exam->exam_date);
        $this->assertEquals('portfolio', $exam->exam_type);

        $agreement = $DB->get_record('block_nudger_team_agreements', ['courseid' => $newcourseid]);
        $this->assertNotFalse($agreement);
        $this->assertEquals($newgroupid, $agreement->groupid);
        $this->assertEquals('Weekly sync', $agreement->notes);
        $this->assertEquals('Monday 10:00', $agreement->nextmeeting);
        $this->assertEquals($student->id, $agreement->last_edited_by);

        $nudges = $DB->get_records_select(
            'block_nudger_nudges',
            'courseid = :courseid AND ' . $DB->sql_compare_text('nudgetype') . ' = :nudgetype',
            ['courseid' => $newcourseid, 'nudgetype' => 'welcome_back']
        );
        $this->assertCount(1, $nudges);
        $restored = reset($nudges);
        $this->assertEquals($student->id, $restored->userid);
        $this->assertEquals($newgroupid, $restored->groupid);
        $this->assertEquals(nudge::STATE_INACTIVE, $restored->state);
        $this->assertNull($restored->queueposition);
        $this->assertEquals(1700000000, $restored->referencetime);
        $this->assertEquals(30, $restored->priority);
    }

    /**
     * All nudges restored into a new course are inactive.
     */
    public function test_restored_nudges_are_inactive(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course] = $this->create_course_with_data();
        $newcourseid = $this->backup_and_restore($course, true);

        $this->assertTrue($DB->record_exists('block_nudger_nudges', ['courseid' => $newcourseid]));
        $this->assertFalse($DB->record_exists('block_nudger_nudges', [
            'courseid' => $newcourseid,
            'state' => nudge::STATE_ACTIVE,
        ]));
    }

    /**
     * No plugin data is restored when user data is excluded from the backup.
     */
    public function test_restore_without_user_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course] = $this->create_course_with_data();
        $newcourseid = $this->backup_and_restore($course, false);

        $this->assertTrue($DB->record_exists('block_instances', [
            'blockname' => 'nudger',
            'parentcontextid' => \context_course::instance($newcourseid)->id,
        ]));
        $this->assertFalse($DB->record_exists('block_nudger_exam_settings', ['courseid' => $newcourseid]));
        $this->assertFalse($DB->record_exists('block_nudger_team_agreements', ['courseid' => $newcourseid]));
        $this->assertFalse($DB->record_exists('block_nudger_nudges', ['courseid' => $newcourseid]));
    }

    /**
     * The original course data is left unchanged by backup and restore.
     */
    public function test_source_course_unchanged(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $student] = $this->create_course_with_data();
        $this->backup_and_restore($course, true);

        $this->assertTrue($DB->record_exists('block_nudger_exam_settings', [
            'courseid' => $course->id,
            'userid' => $student->id,
        ]));
        $this->assertTrue($DB->record_exists('block_nudger_nudges', [
            'courseid' => $course->id,
            'state' => nudge::STATE_ACTIVE,
        ]));
    }
}
