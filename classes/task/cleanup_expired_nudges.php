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

use block_nudger\event\nudge_dismissed;
use block_nudger\local\nudge_rules;
use block_nudger\nudge\nudge;
use core\task\scheduled_task;

/**
 * Scheduled task to clean up expired nudges.
 *
 * Sets state to STATE_INACTIVE for nudges where dateexpires <= now.
 * Runs every 15 minutes to ensure expired nudges are cleaned up promptly.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_expired_nudges extends scheduled_task {
    /**
     * {@inheritDoc}
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_cleanup_expired_nudges', 'block_nudger');
    }

    /**
     * {@inheritDoc}
     *
     * Finds all active nudges that have expired (dateexpires not null and <= now)
     * and sets their state to STATE_INACTIVE. This preserves the audit trail
     * while preventing expired nudges from being displayed.
     */
    public function execute() {
        global $DB;

        $now = time();

        // Find expired nudges (active AND dateexpires not null AND dateexpires <= now).
        // Fetch userid and courseid for advance_queue() after deactivation.
        $sql = "SELECT id, userid, courseid FROM {block_nudger_nudges}
                WHERE state = :state
                  AND dateexpires IS NOT NULL
                  AND dateexpires <= :now";

        $expirednudges = $DB->get_records_sql($sql, [
            'state' => nudge::STATE_ACTIVE,
            'now' => $now,
        ]);

        if (empty($expirednudges)) {
            mtrace('No expired nudges to clean up.');
            return;
        }

        $count = 0;
        foreach ($expirednudges as $nudge) {
            // Re-read to check if still active (race guard against dismiss_nudge).
            $current = $DB->get_record('block_nudger_nudges', ['id' => $nudge->id]);
            if (!$current || (int)$current->state !== nudge::STATE_ACTIVE) {
                continue; // Already handled by dismiss_nudge.
            }

            $current->state = nudge::STATE_INACTIVE;
            $current->timemodified = time();
            $DB->update_record('block_nudger_nudges', $current);

            nudge_dismissed::create_from_nudge($nudge->id)->trigger();
            nudge_rules::advance_queue((int)$current->userid, (int)$current->courseid);
            $count++;
        }

        mtrace("Cleaned up {$count} expired nudges.");
    }
}
