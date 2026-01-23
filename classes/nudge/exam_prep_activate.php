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
 * Nudge 5.0: Prompts students to enter their exam date and type.
 *
 * This nudge has two phases:
 * - Phase 1 (Weeks 1-6): Friendly invitation with blue info box
 * - Phase 2 (Weeks 7-11): Urgent reminder with orange warning box
 * - Phase 0 (Week 12+): Fallback to generic mode (Nudge 5.2)
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exam_prep_activate extends nudge {
    /**
     * Semester start date (lecture period begins).
     * TODO: Make configurable via plugin settings (admin_setting_configtext).
     * Current: 2025-12-17 (5 weeks ago) for testing - allows testing week 4,5,9,12+ nudges.
     */
    private const SEMESTER_START = '2025-12-17';

    /**
     * Total weeks in the semester.
     */
    private const SEMESTER_WEEKS = 15;

    /**
     * Last week of Phase 1 (friendly invitation).
     */
    private const PHASE1_END_WEEK = 6;

    /**
     * Week when fallback to generic mode (Nudge 5.2) occurs.
     */
    private const FALLBACK_WEEK = 12;

    /**
     * Debug mode: when true, uses debug semester start date.
     */
    private const DEBUG_MODE = false;

    /**
     * User who triggered the nudge.
     *
     * @var int
     */
    private $userid;

    /**
     * The type of the trigger that triggered the nudge.
     *
     * @var string
     */
    private string $triggerinfo;

    /**
     * Timestamp, date at which the nudge should be disabled automatically.
     *
     * @var int|null
     */
    private $dateexpires;

    /**
     * The last time the nudge was modified.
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
     * Value representing the state a nudge is in.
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
     * Calculate the current semester week.
     *
     * @return int Current week number (0 if semester hasn't started, capped at SEMESTER_WEEKS)
     */
    public static function get_current_semester_week(): int {
        // TODO: Make SEMESTER_START configurable in plugin settings (admin_setting_configtext).
        $startdate = self::SEMESTER_START;
        $semesterstart = new DateTimeImmutable($startdate);
        $now = new DateTimeImmutable("now");

        $diff = $semesterstart->diff($now);
        $daysdiff = (int)$diff->format('%r%a');

        if ($daysdiff < 0) {
            return 0;
        }
        return min((int)floor($daysdiff / 7) + 1, self::SEMESTER_WEEKS);
    }

    /**
     * Determine which phase to show based on current semester week.
     *
     * @return int 1 for Phase 1 (weeks 1-6), 2 for Phase 2 (weeks 7-11), 0 for fallback (week 12+)
     */
    public static function get_current_phase(): int {
        $week = self::get_current_semester_week();

        if ($week === 0) {
            // Semester hasn't started yet - show Phase 1.
            return 1;
        }
        if ($week >= self::FALLBACK_WEEK) {
            return 0; // Fallback to Nudge 5.2.
        }
        if ($week <= self::PHASE1_END_WEEK) {
            return 1;
        }
        return 2;
    }

    /**
     * Check if user already has exam settings for this course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool True if exam settings exist
     */
    public static function has_exam_settings(int $userid, int $courseid): bool {
        global $DB;
        return $DB->record_exists('block_nudger_exam_settings', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);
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
        $now = time();
        $nudge = new self();
        $nudge->userid = $trigger->get_userid();
        $nudge->courseid = $trigger->get_courseid();
        $nudge->triggerinfo = $trigger::get_triggertype();
        $nudge->dateexpires = null;
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $trigger->get_userid();
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;
        return $nudge;
    }

    /**
     * {@inheritDoc}
     *
     * This nudge uses login-based snoozing, so frequency is controlled via checkeditems.
     * No additional logstore-based cancellation needed.
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        return false;
    }

    /**
     * Returns the priority level for exam_prep_activate nudges.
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
     * Provides data for rendering an exam_prep_activate nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        $phase = self::get_current_phase();

        // Calculate snooze timestamp (7 days from now for weekly frequency).
        $snoozeuntil = time() + (7 * DAYSECS);

        $nudgecontext = [];
        $nudgecontext['nudgeid'] = $nudgerecord->id;
        $nudgecontext['userid'] = $nudgerecord->userid;
        $nudgecontext['nudgetype'] = self::get_nudgetype();
        $nudgecontext['courseid'] = (int)($nudgerecord->courseid ?? 0);
        $nudgecontext['snoozeuntil'] = $snoozeuntil;
        $nudgecontext['triggerdate'] = self::format_trigger_date((int)$nudgerecord->timecreated);

        // Phase-specific UI elements.
        $nudgecontext['phase'] = $phase;
        $nudgecontext['is_phase1'] = ($phase === 1);
        $nudgecontext['is_phase2'] = ($phase === 2);

        // Titles and icons based on phase.
        if ($phase === 1) {
            $nudgecontext['title'] = get_string('exam_prep_activate_title_phase1', 'block_nudger');
            $nudgecontext['icon'] = "\xF0\x9F\x94\xA7"; // Wrench emoji.
            $nudgecontext['tip_box'] = [
                'variant' => 'blue',
                'icon' => '💡',
                'content' => get_string('exam_prep_activate_info_phase1', 'block_nudger'),
            ];
        } else {
            $nudgecontext['title'] = get_string('exam_prep_activate_title_phase2', 'block_nudger');
            $nudgecontext['icon'] = "\xE2\x9A\xA0\xEF\xB8\x8F"; // Warning emoji.
            $nudgecontext['tip_box'] = [
                'variant' => 'orange',
                'icon' => '⚠️',
                'content' => get_string('exam_prep_activate_info_phase2', 'block_nudger'),
            ];
        }

        // Add info modal context.
        $infocontext = self::get_info_context();
        $nudgecontext['infocontext_json'] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

        return $nudgecontext;
    }

    /**
     * Get information context for the info modal.
     * This method defines what data/purpose/privacy info is shown to users.
     *
     * @return array Context for info modal template
     */
    public static function get_info_context(): array {
        return [
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('exam_prep_activate_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('exam_prep_activate_info_notice', 'block_nudger'),
            ],
        ];
    }

    /**
     * Format a human readable trigger date string.
     *
     * @param int $timecreated Timestamp when nudge was created
     * @return string Human readable time difference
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
}
