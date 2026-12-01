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
 * Unit tests for the assignment progress helper.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\helpers\assignment_progress;

/**
 * The progress counts assignments and quizzes correctly and without debugging output.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\helpers\assignment_progress
 */
final class assignment_progress_test extends \advanced_testcase {
    /** @var \stdClass The course under test. */
    private \stdClass $course;

    /** @var \stdClass The student whose progress is calculated. */
    private \stdClass $student;

    /**
     * Create a course with one enrolled student.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Create an assignment due in a week.
     *
     * @return \stdClass Assignment record.
     */
    private function create_assignment(): \stdClass {
        return $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'duedate' => time() + WEEKSECS,
        ]);
    }

    /**
     * Create a quiz closing in a week.
     *
     * @return \stdClass Quiz record.
     */
    private function create_quiz(): \stdClass {
        return $this->getDataGenerator()->create_module('quiz', [
            'course' => $this->course->id,
            'timeclose' => time() + WEEKSECS,
        ]);
    }

    /**
     * Create an assignment and a quiz that share the same instance ID, as happens in real courses.
     */
    private function create_assignment_and_quiz_with_same_id(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $assign = $this->create_assignment();
        $DB->set_field('assign', 'id', $quiz->id, ['id' => $assign->id]);
        $DB->set_field('course_modules', 'instance', $quiz->id, ['id' => $assign->cmid]);
    }

    /**
     * Add an attempt of the student to a quiz.
     *
     * @param \stdClass $quiz Quiz record.
     * @param int $number Attempt number.
     */
    private function add_quiz_attempt(\stdClass $quiz, int $number): void {
        global $DB;
        $now = time();
        $DB->insert_record('quiz_attempts', [
            'quiz' => $quiz->id,
            'userid' => $this->student->id,
            'attempt' => $number,
            'uniqueid' => 900000 + $number,
            'layout' => '',
            'currentpage' => 0,
            'preview' => 0,
            'state' => 'finished',
            'timestart' => $now,
            'timefinish' => $now,
            'timemodified' => $now,
            'timemodifiedoffline' => 0,
        ]);
    }

    /**
     * Add a submitted attempt of the student to an assignment.
     *
     * @param \stdClass $assign Assignment record.
     * @param int $number Attempt number.
     */
    private function add_submission(\stdClass $assign, int $number): void {
        global $DB;
        $now = time();
        $DB->insert_record('assign_submission', [
            'assignment' => $assign->id,
            'userid' => $this->student->id,
            'timecreated' => $now,
            'timemodified' => $now,
            'status' => 'submitted',
            'groupid' => 0,
            'attemptnumber' => $number,
            'latest' => 0,
        ]);
    }

    /**
     * An assignment and a quiz with the same instance ID are both counted.
     */
    public function test_assignment_and_quiz_with_same_id_are_both_counted(): void {
        $this->create_assignment_and_quiz_with_same_id();

        $progress = assignment_progress::calculate_progress($this->student->id, $this->course->id);

        $this->assertSame(2, $progress['total']);
        $this->assertSame(0, $progress['completed']);
    }

    /**
     * A quiz with several finished attempts counts once and causes no debugging output.
     */
    public function test_quiz_with_several_finished_attempts_counts_once(): void {
        $quiz = $this->create_quiz();
        $this->add_quiz_attempt($quiz, 1);
        $this->add_quiz_attempt($quiz, 2);

        $progress = assignment_progress::calculate_progress($this->student->id, $this->course->id);

        $this->assertSame(1, $progress['total']);
        $this->assertSame(1, $progress['completed']);
    }

    /**
     * An assignment with several submitted attempts counts once and causes no debugging output.
     */
    public function test_assignment_with_several_submitted_attempts_counts_once(): void {
        $assign = $this->create_assignment();
        $this->add_submission($assign, 0);
        $this->add_submission($assign, 1);

        $progress = assignment_progress::calculate_progress($this->student->id, $this->course->id);

        $this->assertSame(1, $progress['total']);
        $this->assertSame(1, $progress['completed']);
    }
}
