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
use block_nudger\nudge\welcome_back;

/**
 * Trigger for course_viewed events.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_viewed extends trigger {
    /**
     * Debug mode - bypasses all checks except basic id validation.
     * Set to true for quick testing, then back to false.
     *
     * @var bool
     */
    private const DEBUG_MODE = true;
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
     * For now: only ensure we don't create duplicates and respect weekly limits.
     *
     * @return bool
     */
    public function check(): bool {
        global $DB;

        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        if (self::DEBUG_MODE) {
            return true;
        }

        $exists = $DB->record_exists('block_nudger_nudges', [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
        ]);
        if ($exists) {
            return false;
        }

        return !welcome_back::is_cancelled();
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new welcome_back nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = welcome_back::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }
}
