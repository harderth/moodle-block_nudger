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
use block_nudger\nudge\welcome_back;

/**
 * Trigger for user inactivity checks run by the scheduled task.
 *
 * Unlike course_viewed trigger, this runs outside a web request
 * so user_lastaccess is not yet updated — no race condition.
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_inactivity extends trigger {
    /** @var int Days of inactivity to trigger welcome_back */
    private const WELCOME_BACK_DAYS = 5;

    /** @var int Days of inactivity to trigger next_steps */
    private const NEXT_STEPS_DAYS = 10;

    /** @var int */
    private int $userid;

    /**
     * Constructor.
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
     */
    public function check(): bool {
        throw new \coding_exception(
            'user_inactivity trigger does not support check() — use check_welcome_back() or check_next_steps()'
        );
    }

    /**
     * Check if welcome_back nudge should be triggered for this user/course.
     *
     * Conditions:
     * 1. User was inactive for > 5 days
     * 2. At least 1 new unopened material exists
     * 3. No active welcome_back nudge exists
     * 4. Weekly limit not exceeded
     *
     * @return bool
     */
    public function check_welcome_back(): bool {
        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        if (!$this->is_inactive_for_days(self::WELCOME_BACK_DAYS)) {
            return false;
        }

        if (welcome_back::calculate_new_materials_count($this->userid, $this->courseid) === 0) {
            return false;
        }

        if ($this->has_active_nudge('welcome_back')) {
            return false;
        }

        return !welcome_back::is_cancelled_for_user($this->userid);
    }

    /**
     * Check if next_steps nudge should be triggered for this user/course.
     *
     * Conditions:
     * 1. User was inactive for > 10 days
     * 2. No active next_steps nudge exists
     * 3. No active welcome_back nudge exists (exclusion rule)
     * 4. Weekly limit not exceeded
     * 5. At least one item to show
     *
     * Note: Deadline check happens at render time, not here.
     *
     * @return bool
     */
    public function check_next_steps(): bool {
        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        if (!$this->is_inactive_for_days(self::NEXT_STEPS_DAYS)) {
            return false;
        }

        if ($this->has_active_nudge('next_steps')) {
            return false;
        }

        // Exclusion: don't create next_steps if welcome_back is active.
        if ($this->has_active_nudge('welcome_back')) {
            return false;
        }

        if (next_steps::is_cancelled_for_user($this->userid)) {
            return false;
        }

        return next_steps::has_items($this->courseid, $this->userid);
    }

    /**
     * {@inheritDoc}
     *
     * Not used — call trigger_welcome_back() or trigger_next_steps() directly.
     */
    public function trigger_nudge(): int|false {
        throw new \coding_exception(
            'user_inactivity trigger does not support trigger_nudge() — use trigger_welcome_back() or trigger_next_steps()'
        );
    }

    /**
     * Create a welcome_back nudge for this user/course.
     *
     * @return int|false Nudge ID or false on failure
     */
    public function trigger_welcome_back(): int|false {
        $nudge = welcome_back::from_task($this->userid, $this->courseid);
        $id = $nudge->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }

    /**
     * Create a next_steps nudge for this user/course.
     *
     * @return int|false Nudge ID or false on failure
     */
    public function trigger_next_steps(): int|false {
        $nudge = next_steps::from_task($this->userid, $this->courseid);
        $id = $nudge->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }

    /**
     * Check if user has been inactive for more than $days days in this course.
     *
     * @param int $days Minimum days of inactivity required
     * @return bool
     */
    public function is_inactive_for_days(int $days): bool {
        global $DB;

        $lastaccess = $DB->get_field('user_lastaccess', 'timeaccess', [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
        ]);

        if (!$lastaccess) {
            return false;
        }

        $daysinactive = (time() - $lastaccess) / DAYSECS;
        return $daysinactive > $days;
    }

    /**
     * Check if an active nudge of the given type already exists.
     *
     * @param string $nudgetype
     * @return bool
     */
    private function has_active_nudge(string $nudgetype): bool {
        global $DB;

        $sql = "SELECT id FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state";

        return $DB->record_exists_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => $nudgetype,
            'state' => nudge::STATE_ACTIVE,
        ]);
    }
}
