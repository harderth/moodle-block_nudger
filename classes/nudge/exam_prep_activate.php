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
 * This nudge has three phases:
 * - Phase 1 (Weeks 1-6): Friendly invitation with blue info box (1x/week)
 * - Phase 2a (Weeks 7-9): Urgent reminder with orange warning box (1x/week)
 * - Phase 2b (Weeks 10-11): Daily login trigger with red warning box (max 1x/day)
 * - Phase 0 (Week 12+): Fallback to generic mode (Nudge 5.2)
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exam_prep_activate extends nudge {
    // Note: SEMESTER_START and SEMESTER_WEEKS are inherited from parent::nudge.

    /**
     * Last week of Phase 1 (friendly invitation).
     */
    private const PHASE1_END_WEEK = 6;

    /**
     * Last week of Phase 2a (weekly warning).
     */
    private const PHASE2A_END_WEEK = 9;

    /**
     * Week when fallback to generic mode (Nudge 5.2) occurs.
     */
    private const FALLBACK_WEEK = 12;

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

    // Note: get_current_semester_week() is inherited from parent::nudge.

    /**
     * Determine which phase to show based on current semester week.
     *
     * @param int|null $timestamp Optional timestamp for testing (defaults to current time)
     * @return int 1 for Phase 1 (weeks 1-6), 2 for Phase 2a (weeks 7-9),
     *             3 for Phase 2b (weeks 10-11), 0 for fallback (week 12+)
     */
    public static function get_current_phase(?int $timestamp = null): int {
        $week = self::get_current_semester_week($timestamp);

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
        if ($week <= self::PHASE2A_END_WEEK) {
            return 2; // Phase 2a (weeks 7-9).
        }
        return 3; // Phase 2b (weeks 10-11).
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

        // Calculate snooze timestamp based on phase.
        // Phase 1/2a: 7 days, Phase 2b: 1 day.
        $snooze_days = ($phase === 3) ? 1 : 7;
        $snoozeuntil = time() + ($snooze_days * DAYSECS);

        $nudgecontext = [];
        $nudgecontext['nudgeid'] = $nudgerecord->id;
        $nudgecontext['userid'] = $nudgerecord->userid;
        $nudgecontext['nudgetype'] = self::get_nudgetype();
        $nudgecontext['courseid'] = (int)($nudgerecord->courseid ?? 0);
        $nudgecontext['snoozeuntil'] = $snoozeuntil;
        $nudgecontext['triggerdate'] = parent::format_trigger_date((int)$nudgerecord->timecreated);

        // Phase-specific UI elements.
        $nudgecontext['phase'] = $phase;
        $nudgecontext['is_phase1'] = ($phase === 1);
        // Phase 2a and 2b use the same UI (is_phase2 = true for both).
        $nudgecontext['is_phase2'] = ($phase === 2 || $phase === 3);

        // Titles and icons based on phase.
        // Note: Phase 2b (week 10-11) uses the same UI as Phase 2a, only frequency differs.
        if ($phase === 1) {
            $nudgecontext['title'] = get_string('exam_prep_activate_title_phase1', 'block_nudger');
            $nudgecontext['icon'] = "\xF0\x9F\x94\xA7"; // Wrench emoji.
            $nudgecontext['tip_box'] = [
                'variant' => 'blue',
                'icon' => '💡',
                'content' => get_string('exam_prep_activate_info_phase1', 'block_nudger'),
            ];
        } else {
            // Phase 2a (week 7-9) and Phase 2b (week 10-11): same orange warning UI.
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

    // Note: format_trigger_date() is inherited from parent::nudge.
}
