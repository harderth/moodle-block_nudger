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

use block_nudger\trigger\old_login;
use core_user\hook\after_login_completed;
use DateInterval;

/**
 * Class accepting hook callbacks registered in db/hooks.php
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Callback for login events
     *
     * @param after_login_completed $event
     */
    public static function user_loggedin(after_login_completed $event): void {
        // Legacy hook kept for reference; login has no reliable courseid context.
        return;

        if (during_initial_install()) {
            return;
        }
        if (!get_config('block_nudger', 'version')) {
            return;
        }
        $trigger = new old_login(DateInterval::createFromDateString('10 Seconds'));
        if ($trigger->check()) {
            $trigger->trigger_nudge();
        }
    }
}
