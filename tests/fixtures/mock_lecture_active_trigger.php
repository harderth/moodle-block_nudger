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

namespace block_nudger\tests\fixtures;

use block_nudger\trigger\trigger;

/**
 * Mock trigger for lecture_active nudge testing.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mock_lecture_active_trigger extends trigger {
    /**
     * User ID for the trigger.
     *
     * @var int
     */
    protected int $userid;

    /**
     * Data to return from get_data().
     *
     * @var array
     */
    private array $data = [];

    /**
     * Constructor.
     *
     * @param int $userid
     * @param int $courseid
     * @param array $data Optional data for the trigger
     */
    public function __construct(int $userid, int $courseid, array $data = []) {
        $this->userid = $userid;
        $this->courseid = $courseid;
        $this->data = $data;
    }

    /**
     * Get the user ID.
     *
     * @return int
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * Get the trigger data.
     *
     * @return array
     */
    public function get_data(): array {
        return $this->data;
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
