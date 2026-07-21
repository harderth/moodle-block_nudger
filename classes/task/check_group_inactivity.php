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

use block_nudger\trigger\group_inactivity;
use core\task\scheduled_task;

/**
 * Scheduled task to check for inactive groups and trigger reminders.
 *
 * Runs periodically (every 6 hours) to check all groups in all active courses.
 * For each group with >7 days of inactivity, creates a nudge for each member.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_group_inactivity extends scheduled_task {
    /**
     * {@inheritDoc}
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_check_group_inactivity', 'block_nudger');
    }

    /**
     * {@inheritDoc}
     *
     * Checks all groups in all active courses for inactivity.
     * For each inactive group, attempts to trigger nudges for all members.
     */
    public function execute() {
        global $DB;

        // Skip group inactivity checks before semester start.
        if (\block_nudger\nudge\nudge::get_current_semester_week() === 0) {
            return;
        }

        // Get all groups in active courses that have the nudger block installed.
        $sql = "SELECT DISTINCT g.id as groupid, g.courseid
                  FROM {groups} g
                  JOIN {course} c ON c.id = g.courseid
                  JOIN {context} ctx ON ctx.instanceid = c.id
                       AND ctx.contextlevel = :contextlevel
                  JOIN {block_instances} bi ON bi.parentcontextid = ctx.id
                       AND bi.blockname = :blockname
                 WHERE c.visible = 1
                   AND (c.enddate > :now OR c.enddate = 0)";

        $groups = $DB->get_records_sql($sql, [
            'now' => time(),
            'contextlevel' => CONTEXT_COURSE,
            'blockname' => 'nudger',
        ]);

        if (empty($groups)) {
            mtrace('No groups found to check.');
            return;
        }

        mtrace('Checking ' . count($groups) . ' groups for inactivity...');

        $checkedgroups = 0;
        $triggerednudges = 0;
        $starttime = time();

        foreach ($groups as $group) {
            if (time() - $starttime > 3000) {
                mtrace("Timeout reached after 50 minutes, stopping gracefully. Checked {$checkedgroups}/" .
                    count($groups) . " groups.");
                break;
            }
            $result = $this->check_group($group->groupid, $group->courseid);
            $checkedgroups++;
            $triggerednudges += $result;
        }

        mtrace("Checked {$checkedgroups} groups, triggered {$triggerednudges} nudges.");
    }

    /**
     * Check a single group for inactivity and trigger nudges for members.
     *
     * @param int $groupid
     * @param int $courseid
     * @return int Number of nudges triggered for this group
     */
    private function check_group(int $groupid, int $courseid): int {
        global $DB;

        // Get all group members.
        $members = $DB->get_records('groups_members', ['groupid' => $groupid], '', 'id, userid');

        if (empty($members)) {
            return 0;
        }

        $triggercount = 0;

        // For each member, check if trigger conditions are met.
        foreach ($members as $member) {
            // Check if user has disabled nudges for this course.
            if (\block_nudger\local\nudge_rules::is_disabled($member->userid, $courseid)) {
                continue; // Skip this user.
            }

            $trigger = new group_inactivity($groupid, $member->userid, $courseid);

            // The check() method validates all conditions:
            // - Group inactivity (>7 days)
            // - No existing active nudge for this user+group
            // - Frequency limit (max 1x per week per group)
            // - Snooze state (time-based).
            if ($trigger->check()) {
                $nudgeid = $trigger->trigger_nudge();
                if ($nudgeid) {
                    $triggercount++;
                }
            }
        }

        return $triggercount;
    }
}
