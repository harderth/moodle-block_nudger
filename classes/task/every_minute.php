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

use core\task\scheduled_task;

/**
 * Example task that gets triggred by moodle cron every minute.
 * Currently unused, but could be used to check triggers.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class every_minute extends scheduled_task {
    /**
     * {@inheritDoc}
     */
    public function get_name() {
        return "everyminute"; // Replace this with a lang-string.
    }

    /**
     * {@inheritDoc}
     */
    public function execute() {
        // Code goes here!
    }
}
