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
 * Mock trigger for forum_reaction nudge testing.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mock_forum_reaction_trigger extends trigger {
    /**
     * User ID for this trigger.
     *
     * @var int
     */
    protected int $userid;

    /**
     * Discussion info array.
     *
     * @var array|null
     */
    private ?array $discussioninfo = null;

    /**
     * Constructor.
     *
     * @param int $userid
     * @param int $courseid
     */
    public function __construct(int $userid, int $courseid) {
        $this->userid = $userid;
        $this->courseid = $courseid;
    }

    /**
     * Set discussion info for the trigger.
     *
     * @param array $discussioninfo
     * @return void
     */
    public function set_discussioninfo(array $discussioninfo): void {
        $this->discussioninfo = $discussioninfo;
    }

    /**
     * Get discussion info.
     *
     * @return array|null
     */
    public function get_discussioninfo(): ?array {
        return $this->discussioninfo;
    }

    /**
     * Get user ID.
     *
     * @return int
     */
    public function get_userid(): int {
        return $this->userid;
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
