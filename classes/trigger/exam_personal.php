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

namespace block_nudger\trigger;

use block_nudger\nudge\nudge;
use block_nudger\nudge\exam_personal as exam_personal_nudge;

/**
 * Exam Personal Trigger (5.1) - Triggers personalized exam preparation nudge.
 *
 * Triggers at T-14 and T-3 days before the exam date stored in exam_settings.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exam_personal extends trigger {
    /**
     * User who viewed the course.
     *
     * @var int
     */
    private int $userid;

    /**
     * Create a trigger instance for a specific course and user.
     *
     * @param int $courseid
     * @param int $userid
     */
    public function __construct(int $courseid, int $userid) {
        $this->courseid = $courseid;
        $this->userid = $userid;
    }

    /**
     * Checks if the trigger conditions are met.
     *
     * Conditions:
     * - User has valid exam_settings (with exam_date)
     * - Not in Phase 0 (fallback week 12+)
     * - Countdown is at T-14 or T-3 (±1 day tolerance)
     * - No active exam_personal nudge already exists
     *
     * @return bool True if trigger should fire
     */
    public function check(): bool {
        global $DB;

        // 1. Valid IDs.
        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        // 2. Exam-Settings must exist.
        $settings = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
        ]);

        if (!$settings || !$settings->exam_date) {
            return false;
        }

        // 3. Phase must not be 0 (from week 12+ would use generic mode).
        $phase = \block_nudger\nudge\exam_prep_activate::get_current_phase();
        if ($phase === 0) {
            return false;
        }

        // 4. Countdown check: T-14 or T-3?
        $now = time();
        if (!$this->is_at_milestone((int)$settings->exam_date, $now)) {
            return false;
        }

        // 5./6. No active nudge and no unexpired dismissed nudge may exist.
        return !$this->has_blocking_nudge($now);
    }

    /**
     * Check whether the exam countdown is at the T-14 or T-3 milestone
     * (each with ±1 day tolerance).
     *
     * @param int $examdate Exam date timestamp
     * @param int $now Current timestamp
     * @return bool
     */
    private function is_at_milestone(int $examdate, int $now): bool {
        $daysleft = (int) floor(($examdate - $now) / DAYSECS);

        // T-14 ±1 day tolerance (13-15 days).
        $ist14 = ($daysleft >= 13 && $daysleft <= 15);

        // T-3 ±1 day tolerance (2-4 days).
        $ist3 = ($daysleft >= 2 && $daysleft <= 4);

        return $ist14 || $ist3;
    }

    /**
     * Check whether an active exam_personal nudge exists, or a dismissed one
     * whose expiry has not been reached yet (prevents immediate re-triggering
     * after dismiss).
     *
     * @param int $now Current timestamp
     * @return bool True if a blocking nudge exists
     */
    private function has_blocking_nudge(int $now): bool {
        global $DB;

        $sql = "SELECT id FROM {block_nudger_nudges}
                WHERE userid = :userid
                  AND courseid = :courseid
                  AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                  AND state = :state";
        $existing = $DB->get_record_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_ACTIVE,
        ], IGNORE_MULTIPLE);

        if ($existing) {
            return true;
        }

        // Only block if dateexpires exists AND hasn't been reached yet.
        $sql = "SELECT id, dateexpires FROM {block_nudger_nudges}
                WHERE userid = :userid
                  AND courseid = :courseid
                  AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                  AND state = :state
                  AND dateexpires IS NOT NULL
                  AND dateexpires > :now";
        $dismissed = $DB->get_record_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'exam_personal',
            'state' => nudge::STATE_INACTIVE,
            'now' => $now,
        ], IGNORE_MULTIPLE);

        return (bool)$dismissed;
    }

    /**
     * Triggers the exam_personal nudge.
     *
     * Creates a new exam_personal nudge and stores it in the database.
     *
     * @return int|false Nudge ID or false on failure
     */
    public function trigger_nudge(): int|false {
        $id = exam_personal_nudge::from_trigger($this)->write_to_db();
        if ($id) {
            \block_nudger\event\nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }

    /**
     * Returns the user ID for this trigger.
     *
     * @return int User ID
     */
    public function get_userid(): int {
        return $this->userid;
    }
}
