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

use block_nudger\local\group_resolver;
use block_nudger\trigger\trigger;
use DateTimeImmutable;
use stdClass;

/**
 * Nudge for creating team agreements after group creation.
 *
 * @package     block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_team extends nudge {
    /**
     * Maximum number of avatars to display.
     */
    private const MAX_AVATARS = 3;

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
        global $PAGE, $USER;

        $nudgecontext = [];
        $nudgecontext['nudgeid'] = $nudgerecord->id;
        $nudgecontext['userid'] = $nudgerecord->userid;
        $nudgecontext['nudgetype'] = self::get_nudgetype();
        $nudgecontext['groupid'] = (int)($nudgerecord->groupid ?? 0);
        $loginmarker = isset($USER->currentlogin)
            ? (int)$USER->currentlogin
            : (int)($USER->lastlogin ?? 0);
        $nudgecontext['snoozekey'] = $loginmarker;
        $nudgecontext['icon'] = '👥';

        $nudgecontext['triggerdate'] = parent::format_trigger_date((int)$nudgerecord->timecreated);

        $groupname = self::get_group_name($nudgerecord);
        $nudgecontext['groupname'] = $groupname;
        $nudgecontext['success_text'] = get_string('create_team_success', 'block_nudger', $groupname);

        $groupid = (int)($nudgerecord->groupid ?? 0);
        $nudgecontext += self::build_title_context($groupid, $groupname, $nudgerecord);
        $nudgecontext += self::build_member_context($groupid, $PAGE);
        $nudgecontext += self::build_agreement_context($nudgerecord);

        $nudgecontext['visible_hint'] = get_string('create_team_visible_hint', 'block_nudger');

        $infocontext = self::get_info_context();
        $nudgecontext['infocontext_json'] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

        return $nudgecontext;
    }

    /**
     * Resolve the group name for a nudge record.
     *
     * @param stdClass $nudgerecord Nudge record
     * @return string Group name or empty string
     */
    private static function get_group_name(stdClass $nudgerecord): string {
        global $DB;

        $groupname = '';
        if (!empty($nudgerecord->groupid)) {
            $group = $DB->get_record('groups', ['id' => $nudgerecord->groupid], 'id,name', IGNORE_MISSING);
            if ($group) {
                $groupname = $group->name;
            }
        }
        return $groupname;
    }

    /**
     * Build the title-related template context depending on group size.
     *
     * @param int $groupid Group ID
     * @param string $groupname Group name
     * @param stdClass $nudgerecord Nudge record (for the course URL in large groups)
     * @return array Context keys: is_small_group, title, and for large groups
     *               large_group_subtitle, large_group_cta_label, course_url
     */
    private static function build_title_context(int $groupid, string $groupname, stdClass $nudgerecord): array {
        $issmallgroup = self::is_small_group($groupid);
        $context = ['is_small_group' => $issmallgroup];

        if ($issmallgroup) {
            $context['title'] = get_string('create_team_title', 'block_nudger');
        } else {
            $context['title'] = get_string('create_team_large_group_title', 'block_nudger', $groupname);
            $context['large_group_subtitle'] = get_string('create_team_large_group_subtitle', 'block_nudger');
            $context['large_group_cta_label'] = get_string('create_team_large_group_cta', 'block_nudger');
            $context['course_url'] = (new \moodle_url(
                '/course/view.php',
                ['id' => (int)($nudgerecord->courseid ?? 0)]
            ))->out(false);
        }
        return $context;
    }

    /**
     * Build the member list template context including last-member marker
     * and overflow badge data.
     *
     * @param int $groupid Group ID
     * @param \moodle_page $page Global page object (for user pictures)
     * @return array Context keys: members, totalmembercount, moremembercount, hasmoremembercount
     */
    private static function build_member_context(int $groupid, $page): array {
        $totalmembercount = self::get_total_member_count($groupid);
        $members = self::get_group_members($groupid, $page);
        $moremembercount = $totalmembercount - count($members);
        $hasmoremembercount = $moremembercount > 0;

        // Mark last member and pass badge data to each for template access.
        $membercount = count($members);
        for ($i = 0; $i < $membercount; $i++) {
            $members[$i]['islast'] = ($i === $membercount - 1);
            $members[$i]['hasmoremembercount'] = $hasmoremembercount;
            $members[$i]['moremembercount'] = $moremembercount;
        }

        return [
            'members' => $members,
            'totalmembercount' => $totalmembercount,
            'moremembercount' => $moremembercount,
            'hasmoremembercount' => $hasmoremembercount,
        ];
    }

    /**
     * Build the team agreement template context (notes, next meeting, last edited).
     *
     * @param stdClass $nudgerecord Nudge record
     * @return array Context keys: notes, next_meeting_value, next_meeting_display,
     *               next_meeting_suggestion, last_edited_text
     */
    private static function build_agreement_context(stdClass $nudgerecord): array {
        global $DB;

        $agreement = null;
        if (!empty($nudgerecord->groupid)) {
            $agreement = $DB->get_record('block_nudger_team_agreements', ['groupid' => $nudgerecord->groupid]);
        }

        $context = [];
        $context['notes'] = ($agreement && !empty($agreement->notes)) ? $agreement->notes : '';
        [$meetingvalue, $meetingdisplay] = self::normalize_next_meeting(
            ($agreement && !empty($agreement->nextmeeting)) ? $agreement->nextmeeting : ''
        );
        $context['next_meeting_value'] = $meetingvalue;
        $context['next_meeting_display'] = $meetingdisplay;
        $context['next_meeting_suggestion'] = self::get_next_meeting_suggestion();

        $context['last_edited_text'] = '';
        if ($agreement && !empty($agreement->last_edited_by)) {
            $context['last_edited_text'] = \block_nudger\external\read_team_agreement::format_last_edited_text($agreement);
        }
        return $context;
    }

    /**
     * Check if a group qualifies as a small group (eligible for team agreement).
     *
     * @param int $groupid
     * @return bool True if group has <= MAX_SMALL_GROUP members
     */
    private static function is_small_group(int $groupid): bool {
        return group_resolver::is_small_group($groupid);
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

        // Normalize datetime-local format (2026-03-15T14:30 → 2026-03-15 14:30).
        $normalized = str_replace('T', ' ', $raw);
        $timestamp = strtotime($normalized);
        if (!$timestamp) {
            return ['', $raw];
        }

        // Use date() instead of userdate() — datetime-local inputs require zero-padded ISO format.
        $value = date('Y-m-d\TH:i', $timestamp);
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
}
