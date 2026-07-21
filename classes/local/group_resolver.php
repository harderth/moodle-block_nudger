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

/**
 * Resolve preferred user groups for create_team and team agreement flows.
 *
 * The plugin only supports team agreements for small groups. When a user is in
 * multiple groups in one course, we consistently prefer the most recently added
 * small group instead of relying on event order or arbitrary group iteration.
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_resolver {
    /**
     * Maximum group size eligible for the team agreement flow.
     */
    public const MAX_SMALL_GROUP = 6;

    /**
     * Return the preferred small group for a user in a course.
     *
     * Preference order:
     * - only groups in the given course
     * - only groups with <= MAX_SMALL_GROUP members
     * - most recently joined group first
     *
     * @param int $courseid Course ID
     * @param int $userid User ID
     * @return int|null Preferred group ID or null if no eligible small group exists
     */
    public static function get_preferred_small_group_id(int $courseid, int $userid): ?int {
        global $DB;

        if ($courseid <= 0 || $userid <= 0) {
            return null;
        }

        $sql = "SELECT gm.groupid
                  FROM {groups_members} gm
                  JOIN {groups} g ON g.id = gm.groupid
                 WHERE gm.userid = :userid
                   AND g.courseid = :courseid
                   AND (
                       SELECT COUNT(*)
                         FROM {groups_members} gm2
                        WHERE gm2.groupid = gm.groupid
                   ) <= :maxsize
                 ORDER BY gm.timeadded DESC, gm.groupid ASC";

        $record = $DB->get_record_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
            'maxsize' => self::MAX_SMALL_GROUP,
        ], IGNORE_MULTIPLE);

        return $record ? (int)$record->groupid : null;
    }

    /**
     * Check whether a group currently qualifies as a small group.
     *
     * @param int $groupid Group ID
     * @return bool
     */
    public static function is_small_group(int $groupid): bool {
        global $DB;

        if ($groupid <= 0) {
            return false;
        }

        $count = (int)$DB->count_records('groups_members', ['groupid' => $groupid]);
        return $count <= self::MAX_SMALL_GROUP;
    }
}
