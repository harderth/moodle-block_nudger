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
use block_nudger\nudge\welcome_back;
use DateInterval;
use DateTimeImmutable;

/**
 * Trigger for checking if $USER logged in recently.
 * Usually checked on login.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class old_login extends trigger {
    /**
     * Debug mode - always trigger nudge (for testing).
     * Set to true to bypass all checks.
     *
     * @var bool
     */
    private const DEBUG_MODE = true;  // TODO: Set to false for production!

    /**
     * The DateInterval used for checks (e.g, "3 days")).
     *
     * @var DateInterval
     */
    private DateInterval $interval;

    /**
     * Creates a trigger instance with the given interval.
     *
     * @param DateInterval $interval
     */
    public function __construct(DateInterval $interval) {
        $this->interval = $interval;
    }

    /**
     * {@inheritDoc}
     *
     * Checks if the login is old and the nudge has not hit its limit.
     *
     * @return bool
     */
    public function check(): bool {
        // DEBUG MODE: Always return true (bypass all checks).
        if (self::DEBUG_MODE) {
            return true;
        }

        global $USER;
        $now = new DateTimeImmutable('now');
        $loginisold = DateTimeImmutable::createFromFormat("U", $USER->lastlogin) < $now->sub($this->interval);
        return $loginisold && !welcome_back::is_cancelled();
    }

    /**
     * {@inheritDoc}
     *
     * Creates new nudge(s) and handles logging.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        // Write a new welcome_back nudge.
        $id = welcome_back::from_trigger($this)->write_to_db();
        // And trigger the corresponding event for logging.
        nudge_triggered::create_from_nudge($id)->trigger();
        return $id;
    }
}
