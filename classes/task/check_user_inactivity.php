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

namespace block_nudger\task;

use block_nudger\local\nudge_rules;
use block_nudger\trigger\user_inactivity;
use core\task\scheduled_task;

/**
 * Scheduled task to check user inactivity and create welcome_back / next_steps nudges.
 *
 * Runs daily at 03:00. Reads user_lastaccess directly — no race condition
 * with the course_viewed observer.
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_user_inactivity extends scheduled_task {
    /**
     * {@inheritDoc}
     */
    public function get_name() {
        return get_string('task_check_user_inactivity', 'block_nudger');
    }

    /**
     * {@inheritDoc}
     *
     * Iterates over all enrolled users in all active courses with the nudger block.
     * For each user/course, checks inactivity and creates nudges if conditions are met.
     */
    public function execute() {
        global $DB;

        if (\block_nudger\nudge\nudge::get_current_semester_week() === 0) {
            mtrace('Semester has not started yet — skipping inactivity checks.');
            return;
        }

        // Get all active courses with nudger block.
        $sql = "SELECT DISTINCT c.id as courseid
                  FROM {course} c
                  JOIN {context} ctx ON ctx.instanceid = c.id
                       AND ctx.contextlevel = :contextlevel
                  JOIN {block_instances} bi ON bi.parentcontextid = ctx.id
                       AND bi.blockname = :blockname
                 WHERE c.visible = 1
                   AND (c.enddate > :now OR c.enddate = 0)";

        $courses = $DB->get_records_sql($sql, [
            'now' => time(),
            'contextlevel' => CONTEXT_COURSE,
            'blockname' => 'nudger',
        ]);

        if (empty($courses)) {
            mtrace('No active courses with nudger block found.');
            return;
        }

        mtrace('Checking inactivity for ' . count($courses) . ' courses...');

        $checkedusers = 0;
        $triggerednudges = 0;
        $starttime = time();

        foreach ($courses as $courserow) {
            if (time() - $starttime > 3000) {
                mtrace("Timeout reached after 50 minutes, stopping gracefully.");
                break;
            }

            $result = $this->check_course((int)$courserow->courseid);
            $checkedusers += $result['users'];
            $triggerednudges += $result['nudges'];
        }

        mtrace("Checked {$checkedusers} user/course combinations, triggered {$triggerednudges} nudges.");
    }

    /**
     * Check all enrolled students in a course for inactivity.
     *
     * Students are identified by excluding users who have the teacher capability
     * (moodle/grade:viewall), matching the established pattern in lecture_active trigger.
     *
     * @param int $courseid
     * @return array{users: int, nudges: int}
     */
    private function check_course(int $courseid): array {
        $context = \context_course::instance($courseid);
        $students = $this->get_students($context);

        if (empty($students)) {
            return ['users' => 0, 'nudges' => 0];
        }

        $nudgecount = 0;
        foreach ($students as $student) {
            $nudgecount += $this->process_student((int)$student->id, $courseid);
        }

        return ['users' => count($students), 'nudges' => $nudgecount];
    }

    /**
     * Get all enrolled students in a course context, excluding teachers
     * (moodle/grade:viewall).
     *
     * @param \context_course $context Course context
     * @return array Enrolled student records keyed by user ID
     */
    private function get_students(\context_course $context): array {
        $enrolledusers = get_enrolled_users($context, '', 0, 'u.id', null, 0, 0, true);

        $students = [];
        foreach ($enrolledusers as $userid => $user) {
            if (!has_capability('moodle/grade:viewall', $context, $userid)) {
                $students[$userid] = $user;
            }
        }
        return $students;
    }

    /**
     * Check inactivity for a single student and create at most one nudge.
     * welcome_back has priority; next_steps only triggers if welcome_back didn't.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of nudges created (0 or 1)
     */
    private function process_student(int $userid, int $courseid): int {
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return 0;
        }

        $trigger = new user_inactivity($courseid, $userid);

        // 1. welcome_back has priority.
        if (nudge_rules::can_trigger('welcome_back', $userid, $courseid) === true && $trigger->check_welcome_back()) {
            if ($trigger->trigger_welcome_back()) {
                return 1;
            }
        }

        // 2. next_steps only if welcome_back did not trigger.
        if (nudge_rules::can_trigger('next_steps', $userid, $courseid) === true && $trigger->check_next_steps()) {
            if ($trigger->trigger_next_steps()) {
                return 1;
            }
        }

        return 0;
    }
}
