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
use block_nudger\local\group_resolver;
use block_nudger\nudge\create_team;

/**
 * Trigger for group_member_added events.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_member_added extends trigger {
    /**
     * Group ID for the new membership.
     *
     * @var int
     */
    private int $groupid;

    /**
     * User who was added to the group.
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
     * {@inheritDoc}
     *
     * Checks all conditions for create_team nudge:
     * - Valid group/user/course
     * - Group belongs to course
     * - User is member of the group
     * - Group is the preferred small group for this user in the course
     * - No existing create_team nudge for this user in this group
     * - No saved agreement for this group
     *
     * @return bool
     */
    public function check(): bool {
        global $DB;

        if ($this->groupid <= 0 || $this->userid <= 0 || $this->courseid <= 0) {
            return false;
        }

        // Validate group belongs to the course.
        if (!$DB->record_exists('groups', ['id' => $this->groupid, 'courseid' => $this->courseid])) {
            return false;
        }

        // Ensure user is member of the group.
        if (!$DB->record_exists('groups_members', ['groupid' => $this->groupid, 'userid' => $this->userid])) {
            return false;
        }

        // Only small groups are eligible, and a user should get the nudge for the
        // preferred small group instead of an arbitrary larger/default group.
        $preferredgroupid = group_resolver::get_preferred_small_group_id($this->courseid, $this->userid);
        if ($preferredgroupid !== $this->groupid) {
            return false;
        }

        // Skip if this user already has a create_team nudge for this group.
        $sql = "SELECT 1
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND groupid = :groupid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $exists = $DB->record_exists_sql($sql, [
            'userid' => $this->userid,
            'groupid' => $this->groupid,
            'nudgetype' => 'create_team',
        ]);
        if ($exists) {
            return false;
        }

        // Skip if an agreement already exists for this group.
        if (
            $DB->record_exists('block_nudger_team_agreements', [
                'groupid' => $this->groupid,
            ])
        ) {
            return false;
        }

        return true;
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new create_team nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = create_team::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }
}
