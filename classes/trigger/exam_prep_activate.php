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

namespace block_nudger\trigger;

use block_nudger\event\nudge_triggered;
use block_nudger\nudge\exam_prep_activate as exam_prep_activate_nudge;
use block_nudger\nudge\nudge;

/**
 * Trigger for exam_prep_activate nudge (Nudge 5.0).
 *
 * Triggers when:
 * - Semester week is 1-11 (not in fallback week 12+)
 * - User has no exam settings for this course
 * - No active exam_prep_activate nudge exists
 * - User hasn't snoozed (7 days for Phase 1/2a, 1 day for Phase 2b)
 * - For Phase 2b (weeks 10-11): max 1x per day
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exam_prep_activate extends trigger {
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
     * {@inheritDoc}
     *
     * Checks all conditions for exam_prep_activate nudge:
     * 1. Valid course and user IDs
     * 2. Current phase is 1, 2, or 3 (not fallback/0)
     * 3. No exam settings exist for this user/course
     * 4. No active exam_prep_activate nudge exists
     * 5. User hasn't snoozed (7 days for Phase 1/2a, 1 day for Phase 2b)
     * 6. For Phase 2b: hasn't triggered today yet
     *
     * @return bool
     */
    public function check(): bool {
        global $DB, $USER;

        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        // Check if we're in an active phase (1, 2, or 3), not fallback (0).
        $phase = exam_prep_activate_nudge::get_current_phase();
        if ($phase === 0) {
            return false;
        }

        // Check if exam settings already exist for this user/course.
        if (exam_prep_activate_nudge::has_exam_settings($this->userid, $this->courseid)) {
            return false;
        }

        // For Phase 2b: check daily limit.
        if ($phase === 3 && $this->triggered_today()) {
            return false;
        }

        // Check if an active exam_prep_activate nudge already exists.
        $sql = "SELECT id, checkeditems FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state";
        $existing = $DB->get_record_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
        ], IGNORE_MULTIPLE);

        // Also check if there's a dismissed nudge that hasn't expired yet.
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
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_INACTIVE,
            'now' => time(),
        ], IGNORE_MULTIPLE);

        if ($dismissed) {
            return false; // Still in dismiss period.
        }

        if ($existing) {
            // Check if user has snoozed.
            $checkeditems = !empty($existing->checkeditems)
                ? json_decode($existing->checkeditems, true)
                : [];

            // Check time-based snooze (7 days for Phase 1/2a, 1 day for Phase 2b).
            if (isset($checkeditems['snooze_until'])) {
                $snoozeuntil = (int)$checkeditems['snooze_until'];
                if (time() < $snoozeuntil) {
                    return false; // Still snoozed - don't show yet.
                }
            }

            // Active nudge exists but snooze has expired - no need to create new one.
            // The existing nudge will be shown again.
            return false;
        }

        return true;
    }

    /**
     * Check if an exam_prep_activate nudge was already triggered today.
     * Used for Phase 2b to enforce max 1x/day.
     *
     * @return bool True if already triggered today
     */
    private function triggered_today(): bool {
        global $DB;

        // Get the start of today (midnight).
        $todaystart = strtotime('today midnight');

        $sql = "SELECT 1
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND timecreated >= :todaystart";

        return $DB->record_exists_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'exam_prep_activate',
            'todaystart' => $todaystart,
        ]);
    }

    /**
     * Get the user ID for this trigger.
     *
     * @return int
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new exam_prep_activate nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = exam_prep_activate_nudge::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }
}
