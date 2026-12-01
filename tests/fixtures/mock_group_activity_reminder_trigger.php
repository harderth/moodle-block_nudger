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
 * Mock trigger class for testing group_activity_reminder nudge.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger\tests\fixtures;

use block_nudger\trigger\trigger;

/**
 * Mock trigger for group_activity_reminder nudge tests.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mock_group_activity_reminder_trigger extends trigger {
    /**
     * User who will receive the nudge.
     *
     * @var int
     */
    protected int $userid;

    /**
     * Group ID the nudge belongs to.
     *
     * @var int
     */
    protected int $groupid;

    /**
     * Constructor.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $groupid Group ID
     */
    public function __construct(int $userid, int $courseid, int $groupid) {
        $this->userid = $userid;
        $this->courseid = $courseid;
        $this->groupid = $groupid;
    }

    /**
     * Return the user id associated with the trigger.
     *
     * @return int
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * Return the group id associated with the trigger.
     *
     * @return int
     */
    public function get_groupid(): int {
        return $this->groupid;
    }

    /**
     * Check if trigger conditions are met (always true for mock).
     *
     * @return bool
     */
    public function check(): bool {
        return true;
    }

    /**
     * Trigger the nudge (not implemented for mock).
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        return false;
    }
}
