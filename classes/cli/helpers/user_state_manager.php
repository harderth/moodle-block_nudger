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

/**
 * Helper class for managing user state.
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger\cli\helpers;

use stdClass;

/**
 * Helper for managing user state.
 */
class user_state_manager {
    /**
     * Set user's last access to course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $daysago Days ago
     * @param callable $logger Logger callback
     */
    public static function set_user_lastaccess(int $userid, int $courseid, int $daysago, callable $logger): void {
        global $DB;

        $timeaccess = time() - ($daysago * DAYSECS);

        $record = $DB->get_record('user_lastaccess', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        if (!$record) {
            $record = new stdClass();
            $record->userid = $userid;
            $record->courseid = $courseid;
            $record->timeaccess = $timeaccess;
            $DB->insert_record('user_lastaccess', $record);
        }

        if ($record) {
            $record->timeaccess = $timeaccess;
            $DB->update_record('user_lastaccess', $record);
        }

        $logger("Set user lastaccess to $daysago days ago", 'success');
    }

    /**
     * Set visibility timestamp for a course module in hours.
     *
     * @param int $cmid Course module ID
     * @param int $courseid Course ID
     * @param int $hoursago Hours ago
     * @param callable $logger Logger callback
     */
    public static function set_visibility_timestamp_hours(
        int $cmid,
        int $courseid,
        int $hoursago,
        callable $logger
    ): void {
        global $DB;

        $record = $DB->get_record('block_nudger_visibility', ['cmid' => $cmid]);

        $timevisible = time() - ($hoursago * HOURSECS);

        if (!$record) {
            $record = new stdClass();
            $record->cmid = $cmid;
            $record->courseid = $courseid;
            $record->timevisible = $timevisible;
            $DB->insert_record('block_nudger_visibility', $record);
        }

        if ($record) {
            $record->timevisible = $timevisible;
            $DB->update_record('block_nudger_visibility', $record);
        }

        $logger("Set visibility timestamp to $hoursago hours ago", 'success');
    }

    /**
     * Create exam settings for a user.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $examdate Exam date timestamp
     * @param callable $logger Logger callback
     */
    public static function create_exam_settings(int $userid, int $courseid, int $examdate, callable $logger): void {
        global $DB;

        $DB->delete_records('block_nudger_exam_settings', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        $settings = new stdClass();
        $settings->userid = $userid;
        $settings->courseid = $courseid;
        $settings->exam_date = $examdate;
        $settings->exam_type = 'klausur';
        $settings->usermodified = $userid;
        $settings->timecreated = time();
        $settings->timemodified = time();

        $DB->insert_record('block_nudger_exam_settings', $settings);

        $daysuntil = (int) (($examdate - time()) / DAYSECS);
        $logger("Created exam settings (exam in $daysuntil days)", 'success');
    }

    /**
     * Ensure user is member of a group.
     *
     * @param int $userid User ID
     * @param int $groupid Group ID
     * @param callable $logger Logger callback
     */
    public static function ensure_group_member(int $userid, int $groupid, callable $logger): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        if (!$DB->record_exists('groups_members', ['groupid' => $groupid, 'userid' => $userid])) {
            groups_add_member($groupid, $userid);
            $logger("Added user to group", 'success');
        } else {
            $logger("User already in group", 'info');
        }
    }
}
