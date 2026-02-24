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

namespace block_nudger\external;

defined('MOODLE_INTERNAL') || die();

use context_course;
use external_api;
use external_function_parameters;
use external_value;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for fetching the current team agreement.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class read_team_agreement extends external_api {
    /**
     * Execute the service, fetching agreement data for the user's current group.
     *
     * @return string JSON encoded result
     */
    public static function execute(): string {
        global $COURSE, $DB, $PAGE, $USER;

        self::validate_parameters(self::execute_parameters(), []);

        $courseid = (int)($COURSE->id ?? 0);
        $groupcontext = self::resolve_group_context($courseid, $USER->id);
        $contextcourseid = $groupcontext['courseid'] ?? $courseid;

        // Security checks.
        if ($contextcourseid > 0) {
            $context = context_course::instance($contextcourseid);
            self::validate_context($context);
            require_capability('block/nudger:readnudge', $context);
        }

        if (!$groupcontext) {
            return json_encode(['hasagreement' => false]);
        }

        $groupid = $groupcontext['groupid'];

        // Load only the current user's agreement for this group.
        $agreement = $DB->get_record('block_nudger_team_agreements', [
            'userid' => $USER->id,
            'groupid' => $groupid,
        ]);
        if (!$agreement) {
            return json_encode(['hasagreement' => false]);
        }

        if ($agreement->status !== 'saved') {
            $revivalwindow = 14 * DAYSECS;
            if (!($agreement->status === 'dismissed' && ($agreement->timemodified + $revivalwindow) <= time())) {
                return json_encode(['hasagreement' => false]);
            }

            $agreement->status = 'saved';
            $agreement->timemodified = time();
            $agreement->usermodified = $USER->id;
            $DB->update_record('block_nudger_team_agreements', $agreement);
        }

        $group = $DB->get_record('groups', ['id' => $groupid], 'id,name', IGNORE_MISSING);
        $groupname = $group ? $group->name : '';

        $members = self::get_group_members($groupid, $PAGE);
        $lastactivity = self::get_group_last_activity($contextcourseid, $groupid);
        $lastactivitytext = self::format_activity_text($lastactivity);
        $loginmarker = isset($USER->currentlogin)
            ? (int)$USER->currentlogin
            : (int)($USER->lastlogin ?? 0);

        [$meetingvalue, $meetingdisplay] = self::normalize_next_meeting($agreement->nextmeeting ?? '');

        $infocontext = self::get_info_context();

        $payload = [
            'hasagreement' => true,
            'uniqid' => $groupid,
            'groupid' => $groupid,
            'groupname' => $groupname,
            'goal' => $agreement->goal ?? '',
            'responsibilities' => $agreement->responsibilities ?? '',
            'next_meeting_value' => $meetingvalue,
            'next_meeting_display' => $meetingdisplay,
            'next_meeting_suggestion' => self::get_next_meeting_suggestion(),
            'members' => $members,
            'last_activity_text' => $lastactivitytext,
            'collapsed' => true,
            'loginmarker' => $loginmarker,
            'infocontext_json' => json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG),
        ];

        return json_encode($payload);
    }

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Describes the return structure of the service.
     *
     * @return external_value
     */
    public static function execute_returns(): external_value {
        return new external_value(PARAM_RAW);
    }

    /**
     * Get the most recent group membership for the user in the course.
     *
     * @param int $courseid
     * @param int $userid
     * @return int|null
     */
    private static function get_current_group_id(int $courseid, int $userid): ?int {
        global $DB;

        $sql = "SELECT gm.groupid
                  FROM {groups_members} gm
                  JOIN {groups} g ON g.id = gm.groupid
                 WHERE gm.userid = :userid
                   AND g.courseid = :courseid
                 ORDER BY gm.timeadded DESC";

        $record = $DB->get_record_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
        ], IGNORE_MULTIPLE);

        return $record ? (int)$record->groupid : null;
    }

    /**
     * Resolve the group context for the current request.
     *
     * @param int $courseid
     * @param int $userid
     * @return array|null
     */
    private static function resolve_group_context(int $courseid, int $userid): ?array {
        $groupid = null;

        if ($courseid > 0 && $courseid !== SITEID) {
            $groupid = self::get_current_group_id($courseid, $userid);
        }

        if ($groupid) {
            return [
                'groupid' => $groupid,
                'courseid' => $courseid,
            ];
        }

        $fallback = self::get_latest_agreement_group($userid);
        if ($fallback) {
            // Verify the user is still a member of the fallback group.
            if (!groups_is_member($fallback->groupid, $userid)) {
                return null;
            }
            return [
                'groupid' => (int)$fallback->groupid,
                'courseid' => (int)$fallback->courseid,
            ];
        }

        if ($courseid > 0 && $courseid === SITEID) {
            $groupid = self::get_current_group_id($courseid, $userid);
            if ($groupid) {
                return [
                    'groupid' => $groupid,
                    'courseid' => $courseid,
                ];
            }
        }

        return null;
    }

    /**
     * Get information context for the info modal.
     * This method defines what data/purpose/privacy info is shown to users.
     *
     * @return array Context for info modal template
     */
    private static function get_info_context(): array {
        return [
            'data_section' => [
                'title' => get_string('info_modal_data_title', 'block_nudger'),
                'items' => [
                    get_string('team_agreement_info_data_1', 'block_nudger'),
                    get_string('team_agreement_info_data_2', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('team_agreement_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('team_agreement_info_notice', 'block_nudger'),
            ],
            'dismiss_section' => [
                'title' => get_string('create_team_action_dismiss', 'block_nudger'),
                'content' => get_string('team_agreement_info_dismiss', 'block_nudger'),
            ],
        ];
    }

    /**
     * Find the most recently modified agreement for a user across all groups.
     *
     * @param int $userid
     * @return \stdClass|null
     */
    private static function get_latest_agreement_group(int $userid): ?\stdClass {
        global $DB;

        // Find the user's own most recent agreement.
        $sql = "SELECT ta.groupid, ta.courseid
                  FROM {block_nudger_team_agreements} ta
                 WHERE ta.userid = :userid
                   AND ta.status = :status
                 ORDER BY ta.timemodified DESC";

        $record = $DB->get_record_sql($sql, [
            'userid' => $userid,
            'status' => 'saved',
        ], IGNORE_MULTIPLE);

        return $record ?: null;
    }

    /**
     * Build member avatars for a group.
     *
     * @param int $groupid
     * @param \moodle_page $page
     * @return array
     */
    private static function get_group_members(int $groupid, \moodle_page $page): array {
        global $DB;

        $sql = "SELECT u.id, u.firstname, u.lastname, u.picture, u.email
                  FROM {user} u
                  JOIN {groups_members} gm ON gm.userid = u.id
                 WHERE gm.groupid = :groupid
                 ORDER BY gm.timeadded ASC";

        $records = $DB->get_records_sql($sql, ['groupid' => $groupid], 0, 3);
        $members = [];
        foreach ($records as $record) {
            // Create user object with all required name fields to avoid debugging warnings.
            $user = (object)[
                'id' => $record->id,
                'firstname' => $record->firstname,
                'lastname' => $record->lastname,
                'firstnamephonetic' => '',
                'lastnamephonetic' => '',
                'middlename' => '',
                'alternatename' => '',
                'picture' => $record->picture,
                'email' => $record->email,
            ];

            $nameforinitial = trim((string)$record->firstname);
            if ($nameforinitial === '') {
                $nameforinitial = (string)$record->lastname;
            }
            $initials = strtoupper(\core_text::substr($nameforinitial, 0, 1));

            $avatarurl = null;
            if (!empty($record->picture)) {
                $userpicture = new \user_picture($user);
                $userpicture->size = 32;
                $avatarurl = $userpicture->get_url($page)->out(false);
            }

            $members[] = [
                'userid' => $record->id,
                'fullname' => fullname($user),
                'initials' => $initials,
                'avatarurl' => $avatarurl,
            ];
        }

        return $members;
    }

    /**
     * Get the latest logstore activity timestamp for group members in the course.
     *
     * @param int $courseid
     * @param int $groupid
     * @return int|null
     */
    private static function get_group_last_activity(int $courseid, int $groupid): ?int {
        global $DB;

        $sql = "SELECT MAX(l.timecreated)
                  FROM {logstore_standard_log} l
                  JOIN {groups_members} gm ON gm.userid = l.userid
                 WHERE l.courseid = :courseid
                   AND gm.groupid = :groupid";

        $lastactivity = $DB->get_field_sql($sql, [
            'courseid' => $courseid,
            'groupid' => $groupid,
        ]);
        return $lastactivity ? (int)$lastactivity : null;
    }

    /**
     * Normalize next meeting string into input value and display text.
     *
     * @param string $nextmeeting
     * @return array
     */
    private static function normalize_next_meeting(string $nextmeeting): array {
        $raw = trim($nextmeeting);
        if ($raw === '') {
            return ['', ''];
        }

        $timestamp = strtotime($raw);
        if (!$timestamp) {
            return ['', $raw];
        }

        $value = userdate($timestamp, '%Y-%m-%dT%H:%M');
        $display = self::format_meeting_display($timestamp);

        return [$value, $display];
    }

    /**
     * Format next meeting display with localized weekday.
     *
     * @param int $timestamp
     * @return string
     */
    private static function format_meeting_display(int $timestamp): string {
        $weekday = userdate($timestamp, '%A');
        $datepart = userdate($timestamp, '%d.%m., %H:%M');
        $oclock = get_string('time_oclock', 'block_nudger');

        return trim($weekday . ', ' . $datepart) . ' ' . $oclock;
    }

    /**
     * Get suggestion for next meeting (one week from now).
     *
     * @return string
     */
    private static function get_next_meeting_suggestion(): string {
        $timestamp = time() + WEEKSECS;
        return self::format_meeting_display($timestamp);
    }

    /**
     * Format activity text for the UI.
     *
     * @param int|null $lastactivity
     * @return string
     */
    private static function format_activity_text(?int $lastactivity): string {
        if (empty($lastactivity)) {
            return get_string(
                'create_team_last_activity',
                'block_nudger',
                get_string('create_team_no_activity', 'block_nudger')
            );
        }

        $now = time();
        $diff = max(0, $now - $lastactivity);
        $minutes = (int)floor($diff / 60);
        $hours = (int)floor($diff / 3600);
        $days = (int)floor($diff / DAYSECS);

        if ($minutes < 60) {
            $value = max(1, $minutes);
            $key = ($value == 1) ? 'time_minute_singular' : 'time_minute_plural';
            $timestr = get_string($key, 'block_nudger', $value);
        } else if ($hours < 24) {
            $value = max(1, $hours);
            $key = ($value == 1) ? 'time_hour_singular' : 'time_hour_plural';
            $timestr = get_string($key, 'block_nudger', $value);
        } else {
            $value = max(1, $days);
            $key = ($value == 1) ? 'time_day_singular' : 'time_day_plural';
            $timestr = get_string($key, 'block_nudger', $value);
        }

        $ago = get_string('time_ago_short', 'block_nudger', $timestr);
        return get_string('create_team_last_activity', 'block_nudger', $ago);
    }
}
