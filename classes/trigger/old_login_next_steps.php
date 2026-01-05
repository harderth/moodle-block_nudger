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
use block_nudger\nudge\nudge;
use block_nudger\nudge\next_steps;

/**
 * Trigger for next_steps nudge based on course inactivity (>5 days).
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class old_login_next_steps extends trigger {
    /**
     * User who viewed the course.
     *
     * @var int
     */
    private int $userid;

    /**
     * Minimum days of inactivity required to trigger next_steps nudge.
     */
    private const INACTIVITY_DAYS = 5;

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
     * Checks all conditions for next_steps nudge:
     * 1. Valid course and user IDs
     * 2. User was inactive in this course for >5 days
     * 3. No active next_steps nudge exists for this user/course
     * 4. No active welcome_back nudge exists (exclusion rule)
     * 5. Weekly limit not exceeded
     * 6. At least one task or material exists to show
     *
     * @return bool
     */
    public function check(): bool {
        global $DB;

        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        // Check if user was inactive for more than 5 days.
        if (!$this->is_user_inactive()) {
            return false;
        }

        // Check if an active next_steps nudge already exists for this user/course.
        $sql = "SELECT id FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state";
        $exists = $DB->record_exists_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
        ]);
        if ($exists) {
            return false;
        }

        // Exclusion: Check if an active welcome_back nudge exists.
        // If welcome_back is active, don't create next_steps.
        $wbexists = $DB->record_exists_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
        ]);
        if ($wbexists) {
            return false;
        }

        // Check weekly limit.
        if (next_steps::is_cancelled()) {
            return false;
        }

        // Check if there are any items to show.
        if (!next_steps::has_items($this->courseid, $this->userid)) {
            return false;
        }

        return true;
    }

    /**
     * Check if user has been inactive in this course for more than INACTIVITY_DAYS.
     *
     * @return bool True if user was inactive long enough to trigger nudge.
     */
    private function is_user_inactive(): bool {
        global $DB;

        // Get user's last access to this course.
        $lastaccess = $DB->get_field('user_lastaccess', 'timeaccess', [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
        ]);

        // If user has never accessed this course, don't trigger (they're new, not returning).
        if (!$lastaccess) {
            return false;
        }

        // Calculate days since last access.
        $now = time();
        $daysinactive = ($now - $lastaccess) / DAYSECS;

        return $daysinactive > self::INACTIVITY_DAYS;
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new next_steps nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = next_steps::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }
}
