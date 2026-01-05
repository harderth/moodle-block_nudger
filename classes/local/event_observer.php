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

namespace block_nudger\local;

use block_nudger\trigger\course_viewed;
use block_nudger\trigger\old_login_next_steps;
use core\event\course_viewed as course_viewed_event;

/**
 * Event observers for block_nudger.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class event_observer {
    /**
     * React to course_viewed events.
     *
     * @param course_viewed_event $event
     * @return void
     */
    public static function course_viewed(course_viewed_event $event): void {
        if (during_initial_install()) {
            return;
        }
        if (!get_config('block_nudger', 'version')) {
            return;
        }

        $courseid = (int)($event->courseid ?? $event->objectid ?? 0);
        $userid = (int)($event->userid ?? 0);
        if ($courseid <= 0 || $userid <= 0) {
            return;
        }

        // 1. Welcome-Back Trigger first (has priority).
        $trigger = new course_viewed($courseid, $userid);
        if ($trigger->check()) {
            $trigger->trigger_nudge();
            return; // Exclusion: Don't check next_steps if welcome_back triggered.
        }

        // 2. Next-Steps only if Welcome-Back did not trigger.
        $triggerns = new old_login_next_steps($courseid, $userid);
        if ($triggerns->check()) {
            $triggerns->trigger_nudge();
        }
    }
}
