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
use block_nudger\nudge\group_activity_reminder;

/**
 * Trigger for group inactivity detection.
 *
 * Triggers when a group has been inactive for more than 7 days.
 * Frequency limit: max 1x per week per group.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_inactivity extends trigger {
    /**
     * Inactivity threshold in days.
     */
    private const INACTIVITY_DAYS = 7;

    /**
     * Group ID for the inactive group.
     *
     * @var int
     */
    private int $groupid;

    /**
     * User who will receive the nudge.
     *
     * @var int
     */
    private int $userid;

    /**
     * Create a trigger instance for a specific group and user.
     *
     * @param int $groupid
     * @param int $userid
     * @param int $courseid
     */
    public function __construct(int $groupid, int $userid, int $courseid) {
        $this->groupid = $groupid;
        $this->userid = $userid;
        $this->courseid = $courseid;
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
     * Return the user id associated with the trigger.
     *
     * @return int
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * {@inheritDoc}
     *
     * Checks all conditions for group_activity_reminder nudge:
     * - Valid group/user/course IDs
     * - Group belongs to course
     * - User is member of the group
     * - Group has been inactive for >7 days
     * - No existing active nudge for this user+group
     * - Frequency limit not exceeded (max 1x per week per group)
     * - User has not snoozed this nudge
     *
     * @return bool
     */
    public function check(): bool {
        // 1. Validate IDs.
        if ($this->groupid <= 0 || $this->userid <= 0 || $this->courseid <= 0) {
            return false;
        }

        // 2./3. Group must belong to the course and the user must be a member.
        if (!$this->is_valid_group_member()) {
            return false;
        }

        // 4. Check group inactivity (>7 days).
        if (!$this->check_group_inactivity()) {
            return false;
        }

        // 5. Skip if an active nudge already exists for this user+group combination.
        if ($this->has_active_nudge()) {
            return false;
        }

        // 6. Check per-group frequency limit (max 1x per week).
        if ($this->check_frequency_limit()) {
            return false;
        }

        // 7. Check if user has snoozed this nudge.
        if ($this->check_user_snooze()) {
            return false;
        }

        return true;
    }

    /**
     * Check that the group belongs to the trigger's course and the user
     * is a member of the group.
     *
     * @return bool
     */
    private function is_valid_group_member(): bool {
        global $DB;

        if (!$DB->record_exists('groups', ['id' => $this->groupid, 'courseid' => $this->courseid])) {
            return false;
        }

        return $DB->record_exists('groups_members', ['groupid' => $this->groupid, 'userid' => $this->userid]);
    }

    /**
     * Check whether an active group_activity_reminder nudge already exists
     * for this user+group combination.
     *
     * @return bool
     */
    private function has_active_nudge(): bool {
        global $DB;

        $sql = "SELECT 1
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND groupid = :groupid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state";
        return $DB->record_exists_sql($sql, [
            'userid' => $this->userid,
            'groupid' => $this->groupid,
            'nudgetype' => 'group_activity_reminder',
            'state' => 1, // STATE_ACTIVE.
        ]);
    }

    /**
     * Check if group has been inactive for more than INACTIVITY_DAYS.
     *
     * Only counts relevant group activities:
     * - Forum posts (eventname = '\mod_forum\event\post_created')
     * - File uploads (target = 'course_module', action = 'created', component like 'mod_%')
     *
     * @return bool True if group is inactive (should trigger), false otherwise
     */
    private function check_group_inactivity(): bool {
        global $DB;

        // Query logstore for last relevant activity by any group member in this course.
        // Only count forum posts and file uploads (e.g., assignments, resources).
        // Subquery on groups_members first (small table) so the DB can use the
        // logstore index on (courseid, userid) instead of joining the full logstore.
        $sql = "SELECT MAX(l.timecreated)
                  FROM {logstore_standard_log} l
                 WHERE l.courseid = :courseid
                   AND l.userid IN (
                       SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid = :groupid
                   )
                   AND (
                       " . $DB->sql_compare_text('l.eventname') . " = :forumpost
                       OR (l.target = :cmtarget AND l.action = :created AND l.component LIKE :modcomponent)
                   )";

        $lastactivity = $DB->get_field_sql($sql, [
            'courseid' => $this->courseid,
            'groupid' => $this->groupid,
            'forumpost' => '\mod_forum\event\post_created',
            'cmtarget' => 'course_module',
            'created' => 'created',
            'modcomponent' => 'mod_%',
        ]);

        if (!$lastactivity) {
            // No relevant activity ever - treat as inactive.
            return true;
        }

        $daysinactive = (time() - $lastactivity) / DAYSECS;
        return $daysinactive > self::INACTIVITY_DAYS;
    }

    /**
     * Check if frequency limit has been exceeded for this group.
     *
     * Frequency limit is per-group (not per-user): max 1 trigger per week per group.
     * This prevents spamming all group members multiple times in the same week.
     *
     * @return bool True if frequency limit exceeded (should NOT trigger), false otherwise
     */
    private function check_frequency_limit(): bool {
        global $DB;

        $oneweekago = time() - WEEKSECS;

        // Count how many nudges were created for this group in the last 7 days.
        // Include all states (active, dismissed, expired) — once the limit is hit
        // it should hold for the full week regardless of cleanup tasks deactivating nudges.
        $count = $DB->count_records_sql(
            "SELECT COUNT(*)
               FROM {block_nudger_nudges}
              WHERE groupid = :groupid
                AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                AND timecreated > :oneweekago",
            [
                'groupid' => $this->groupid,
                'nudgetype' => 'group_activity_reminder',
                'oneweekago' => $oneweekago,
            ]
        );

        return $count >= 1; // Max 1 per week.
    }

    /**
     * Check if this user has snoozed this nudge.
     *
     * Time-based snooze: user can snooze for 3 days.
     *
     * @return bool True if snoozed (should NOT trigger), false otherwise
     */
    private function check_user_snooze(): bool {
        global $DB;

        // Check if user has an existing nudge for this group with active snooze.
        $sql = "SELECT checkeditems
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND groupid = :groupid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";

        $nudge = $DB->get_record_sql($sql, [
            'userid' => $this->userid,
            'groupid' => $this->groupid,
            'nudgetype' => 'group_activity_reminder',
        ], IGNORE_MULTIPLE);

        if ($nudge && !empty($nudge->checkeditems)) {
            $checkeditems = json_decode($nudge->checkeditems, true);
            if (json_last_error() === JSON_ERROR_NONE && isset($checkeditems['snooze_until'])) {
                $snoozeuntil = (int)$checkeditems['snooze_until'];
                if (time() < $snoozeuntil) {
                    return true; // Still snoozed.
                }
            }
        }

        return false; // Not snoozed.
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new group_activity_reminder nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = group_activity_reminder::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }
}
