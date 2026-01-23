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

namespace block_nudger\nudge;

use block_nudger\trigger\trigger;
use DateTimeImmutable;
use stdClass;

/**
 * Nudge for creating team agreements after group creation.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_team extends nudge {
    /**
     * Maximum number of avatars to display.
     */
    private const MAX_AVATARS = 3;

    /**
     * User who triggered the nudge.
     *
     * @var int
     */
    private $userid;

    /**
     * Group ID the nudge belongs to.
     *
     * @var int
     */
    private int $groupid;

    /**
     * The type of the trigger that triggered the nudge.
     *
     * @var string
     */
    private string $triggerinfo;

    /**
     * Timestamp, date at which the nudge should be disabled automatically.
     * Currently unused!
     *
     * @var int|null
     */
    private $dateexpires;

    /**
     * The last time the nudge was modified. Required by db.
     *
     * @var int
     */
    private int $timemodified;

    /**
     * Time the nudge was created, set on creation.
     *
     * @var int
     */
    private int $timecreated;

    /**
     * The user who last modified the nudge.
     *
     * @var int
     */
    private $usermodified;

    /**
     * Value representing the state a nudge is in. Constants are defined in {@see nudge}.
     *
     * @var int
     */
    private int $state;

    /**
     * Private constructor used internally in static factory methods.
     */
    private function __construct() {
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new nudge based on trigger data.
     *
     * @param trigger $trigger
     * @return self
     */
    public static function from_trigger(trigger $trigger): self {
        global $USER;
        $now = time();
        $nudge = new self();
        $nudge->userid = $USER->id;
        $nudge->courseid = $trigger->get_courseid();
        $nudge->groupid = $trigger->get_groupid();
        $nudge->triggerinfo = $trigger::get_triggertype();
        $nudge->dateexpires = null;
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $USER->id;
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;
        return $nudge;
    }

    /**
     * {@inheritDoc}
     *
     * No frequency limits for this nudge beyond trigger checks.
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        return false;
    }

    /**
     * Returns the priority level for create_team nudges.
     * Always HIGH priority according to requirements.
     *
     * @return int PRIORITY_HIGH (30)
     */
    public static function get_priority(): int {
        return self::PRIORITY_HIGH;
    }

    /**
     * {@inheritDoc}
     *
     * Provides data for rendering a create_team nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        global $DB, $PAGE, $USER;

        $nudgecontext = [];
        $nudgecontext['nudgeid'] = $nudgerecord->id;
        $nudgecontext['userid'] = $nudgerecord->userid;
        $nudgecontext['nudgetype'] = self::get_nudgetype();
        $nudgecontext['groupid'] = (int)($nudgerecord->groupid ?? 0);
        $loginmarker = isset($USER->currentlogin)
            ? (int)$USER->currentlogin
            : (int)($USER->lastlogin ?? 0);
        $nudgecontext['snoozekey'] = $loginmarker;
        $nudgecontext['title'] = get_string('create_team_title', 'block_nudger');
        $nudgecontext['icon'] = '👥';

        $nudgecontext['triggerdate'] = self::format_trigger_date((int)$nudgerecord->timecreated);

        $groupname = '';
        if (!empty($nudgerecord->groupid)) {
            $group = $DB->get_record('groups', ['id' => $nudgerecord->groupid], 'id,name', IGNORE_MISSING);
            if ($group) {
                $groupname = $group->name;
            }
        }
        $nudgecontext['groupname'] = $groupname;
        $nudgecontext['success_text'] = get_string('create_team_success', 'block_nudger', $groupname);

        $groupid = (int)($nudgerecord->groupid ?? 0);
        $totalmembercount = self::get_total_member_count($groupid);
        $members = self::get_group_members($groupid, $PAGE);
        $moremembercount = $totalmembercount - count($members);
        $hasmoremembercount = $moremembercount > 0;

        // Mark last member and pass badge data to each for template access.
        $membercount = count($members);
        for ($i = 0; $i < $membercount; $i++) {
            $members[$i]['islast'] = ($i === $membercount - 1);
            $members[$i]['hasmoremembercount'] = $hasmoremembercount;
            $members[$i]['moremembercount'] = $moremembercount;
        }

        $nudgecontext['members'] = $members;
        $nudgecontext['totalmembercount'] = $totalmembercount;
        $nudgecontext['moremembercount'] = $moremembercount;
        $nudgecontext['hasmoremembercount'] = $hasmoremembercount;

        $agreement = null;
        if (!empty($nudgerecord->groupid)) {
            $agreement = $DB->get_record('block_nudger_team_agreements', ['groupid' => $nudgerecord->groupid]);
        }

        $nudgecontext['goal'] = $agreement->goal ?? '';
        $nudgecontext['responsibilities'] = $agreement->responsibilities ?? '';
        [$meetingvalue, $meetingdisplay] = self::normalize_next_meeting($agreement->nextmeeting ?? '');
        $nudgecontext['next_meeting_value'] = $meetingvalue;
        $nudgecontext['next_meeting_display'] = $meetingdisplay;
        $nudgecontext['next_meeting_suggestion'] = self::get_next_meeting_suggestion();

        // Add info modal context.
        $infocontext = self::get_info_context();
        $nudgecontext['infocontext_json'] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

        return $nudgecontext;
    }

    // TODO: Es gibt ganz viele Helperfunktions, die bestenfalls ausgelagert werden können. 

    /**
     * Format a human readable trigger date string.
     *
     * @param int $timecreated
     * @return string
     */
    private static function format_trigger_date(int $timecreated): string {
        $then = new DateTimeImmutable("@$timecreated");
        $now = new DateTimeImmutable("now");
        $diff = $now->diff($then, true);

        $totalminutes = $diff->days * 24 * 60 + $diff->h * 60 + $diff->i;
        $totalhours = $diff->days * 24 + $diff->h;

        if ($totalminutes < 60) {
            $value = $totalminutes;
            $unit = $totalminutes == 1 ? 'Minute' : 'Minuten';
        } else if ($totalhours < 24) {
            $value = $totalhours;
            $unit = $totalhours == 1 ? 'Stunde' : 'Stunden';
        } else {
            $value = $diff->days;
            $unit = $diff->days == 1 ? 'Tag' : 'Tage';
        }

        return $value . ' ' . $unit;
    }

    /**
     * Get information context for the info modal.
     * This method defines what data/purpose/privacy info is shown to users.
     *
     * @return array Context for info modal template
     */
    public static function get_info_context(): array {
        return [
            'data_section' => [
                'title' => get_string('info_modal_data_title', 'block_nudger'),
                'items' => [
                    get_string('create_team_info_data_1', 'block_nudger'),
                    get_string('create_team_info_data_2', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('create_team_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('create_team_info_notice', 'block_nudger'),
            ],
        ];
    }

    /**
     * Get total member count for a group.
     *
     * @param int $groupid
     * @return int
     */
    private static function get_total_member_count(int $groupid): int {
        global $DB;

        if ($groupid <= 0) {
            return 0;
        }

        return (int)$DB->count_records('groups_members', ['groupid' => $groupid]);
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

        if ($groupid <= 0) {
            return [];
        }

        $sql = "SELECT u.id, u.firstname, u.lastname, u.picture, u.email
                  FROM {user} u
                  JOIN {groups_members} gm ON gm.userid = u.id
                 WHERE gm.groupid = :groupid
                 ORDER BY gm.timeadded ASC";

        $records = $DB->get_records_sql($sql, ['groupid' => $groupid], 0, self::MAX_AVATARS);
        $members = [];
        foreach ($records as $record) {
            $user = (object)[
                'id' => $record->id,
                'firstname' => $record->firstname,
                'lastname' => $record->lastname,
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
                $userpicture->size = 40;
                $avatarurl = $userpicture->get_url($page)->out(false);
            }

            $members[] = [
                'fullname' => fullname($user),
                'firstname' => $record->firstname,
                'initials' => $initials,
                'avatarurl' => $avatarurl,
            ];
        }

        return $members;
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
     * Format next meeting display with German weekday.
     *
     * @param int $timestamp
     * @return string
     */
    private static function format_meeting_display(int $timestamp): string {
        $weekdayindex = (int)userdate($timestamp, '%w');
        $weekdays = [
            0 => 'Sonntag',
            1 => 'Montag',
            2 => 'Dienstag',
            3 => 'Mittwoch',
            4 => 'Donnerstag',
            5 => 'Freitag',
            6 => 'Samstag',
        ];
        $weekday = $weekdays[$weekdayindex] ?? '';
        $datepart = userdate($timestamp, '%d.%m., %H:%M');

        return trim($weekday . ', ' . $datepart) . ' Uhr';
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
}
