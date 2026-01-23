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

namespace block_nudger\nudge;

use block_nudger\trigger\trigger;

defined('MOODLE_INTERNAL') || die();

/**
 * Exam Personal Nudge (5.1) - Personalized exam preparation.
 *
 * Displays personalized exam preparation support with T-14 and T-3 milestones.
 * Shows countdown, progress tracking, pending assignments, and exam-type-specific tips.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exam_personal extends nudge {

    /**
     * Returns the nudge type identifier.
     *
     * @return string Nudge type
     */
    public static function get_nudgetype(): string {
        return 'exam_personal';
    }

    /**
     * Checks if the nudge should be cancelled based on frequency limits.
     *
     * This nudge is milestone-based (T-14, T-3) so no frequency limits needed.
     *
     * @return bool Always returns false (no cancellation)
     */
    public static function is_cancelled(): bool {
        return false;
    }

    /**
     * Returns the priority level for exam_personal nudges.
     * HIGH priority by default (can be CRITICAL at T-3 phase).
     * TODO: Implement dynamic priority based on exam phase (T-3 vs T-14).
     *
     * @return int PRIORITY_HIGH (30)
     */
    public static function get_priority(): int {
        return self::PRIORITY_HIGH;
    }

    /**
     * Creates a new exam_personal nudge from a trigger.
     *
     * @param trigger $trigger Trigger instance
     * @return self New nudge instance
     */
    public static function from_trigger(trigger $trigger): self {
        global $DB;

        $now = time();
        $nudge = new self();
        $nudge->userid = $trigger->get_userid();
        $nudge->courseid = $trigger->get_courseid();
        $nudge->triggerinfo = $trigger::get_triggertype();

        // Set expiry to end of exam day (T=0).
        $settings = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $nudge->userid,
            'courseid' => $nudge->courseid,
        ]);

        if ($settings && $settings->exam_date) {
            // Expire at end of exam day (exam_date + 1 day - 1 second = 23:59:59 on exam day).
            $nudge->dateexpires = $settings->exam_date + DAYSECS - 1;
        } else {
            // Fallback: no expiry if exam settings are missing (should not happen).
            $nudge->dateexpires = null;
        }

        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $trigger->get_userid();
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;
        return $nudge;
    }

    /**
     * Retrieves template data for this nudge.
     *
     * @param \stdClass $nudgerecord Nudge database record
     * @return array Template context data
     */
    public static function get_t_data(\stdClass $nudgerecord): array {
        global $DB;

        // Load exam settings.
        $settings = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $nudgerecord->userid,
            'courseid' => $nudgerecord->courseid,
        ]);

        if (!$settings || !$settings->exam_date) {
            // Fallback if settings are missing (should not happen).
            return [
                'title' => get_string('exam_personal_title', 'block_nudger'),
                'icon' => "\xF0\x9F\x93\x9A",  // 📚.
                'error' => 'Exam settings not found',
            ];
        }

        // Calculate countdown.
        $now = time();
        $daysleft = (int) floor(($settings->exam_date - $now) / DAYSECS);

        // Determine phase (1 = T-14, 2 = T-3).
        $phase = ($daysleft <= 3) ? 2 : 1;

        // Calculate progress using helper.
        $progress = \block_nudger\helpers\assignment_progress::calculate_progress(
            $nudgerecord->userid,
            $nudgerecord->courseid
        );

        // Get exam type-specific tips.
        $examtype = $settings->exam_type;
        $tips = self::get_tips_for_type($examtype, $phase);
        $tiptitle = self::get_tip_title($examtype);

        // Get phase-specific recommended steps.
        $recommendedsteps = self::get_recommended_steps($phase);

        // Determine countdown banner variant.
        $countdownvariant = ($phase === 2) ? 'red' : 'orange';
        $countdowntext = get_string('exam_personal_countdown_text', 'block_nudger', $daysleft);

        // Calculate time since trigger.
        $then = new \DateTimeImmutable("@$nudgerecord->timecreated");
        $now = new \DateTimeImmutable("now");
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
        $triggerdate = $value . ' ' . $unit;

        $nudgecontext = [
            'nudgeid' => $nudgerecord->id,
            'courseid' => $nudgerecord->courseid,
            'userid' => $nudgerecord->userid,
            'nudgetype' => 'exam_personal',
            'title' => get_string('exam_personal_title', 'block_nudger'),
            'icon' => "\xF0\x9F\x93\x9A",  // 📚.
            'triggerdate' => $triggerdate,
            'days_left' => $daysleft,
            'countdown_text' => $countdowntext,
            'countdown_variant' => $countdownvariant,
            'progress' => $progress,
            'recommended_steps' => $recommendedsteps,
            'pending_items' => $progress['pending_items'],
            'has_pending_items' => !empty($progress['pending_items']),
            'tip_box' => [
                'variant' => 'blue',
                'icon' => '💡',
                'header' => $tiptitle,
                'content' => $tips,
            ],
        ];

        // Add info modal context.
        $infocontext = self::get_info_context();
        $nudgecontext["infocontext_json"] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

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
            'data_section' => [
                'title' => get_string('info_modal_data_title', 'block_nudger'),
                'items' => [
                    get_string('exam_personal_info_data_1', 'block_nudger'),
                    get_string('exam_personal_info_data_2', 'block_nudger'),
                    get_string('exam_personal_info_data_3', 'block_nudger'),
                    get_string('exam_personal_info_data_4', 'block_nudger'),
                    get_string('exam_personal_info_data_5', 'block_nudger'),
                    get_string('exam_personal_info_data_6', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('exam_personal_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('exam_personal_info_notice', 'block_nudger'),
            ],
        ];
    }

    /**
     * Returns exam-type and phase-specific tips.
     *
     * @param string $type Exam type ('klausur' or 'portfolio')
     * @param int $phase Phase (1 = T-14, 2 = T-3)
     * @return string Tip text
     */
    private static function get_tips_for_type(string $type, int $phase): string {
        if ($type === 'klausur') {
            return $phase === 1
                ? get_string('exam_personal_tip_klausur_t14', 'block_nudger')
                : get_string('exam_personal_tip_klausur_t3', 'block_nudger');
        } else {  // Portfolio.
            return $phase === 1
                ? get_string('exam_personal_tip_portfolio_t14', 'block_nudger')
                : get_string('exam_personal_tip_portfolio_t3', 'block_nudger');
        }
    }

    /**
     * Returns exam-type-specific tip title.
     *
     * @param string $type Exam type ('klausur' or 'portfolio')
     * @return string Tip title
     */
    private static function get_tip_title(string $type): string {
        if ($type === 'klausur') {
            return get_string('exam_personal_tip_klausur_title', 'block_nudger');
        } else {
            return get_string('exam_personal_tip_portfolio_title', 'block_nudger');
        }
    }

    /**
     * Returns phase-specific recommended steps.
     *
     * @param int $phase Phase (1 = T-14, 2 = T-3)
     * @return array Array of recommended step strings
     */
    private static function get_recommended_steps(int $phase): array {
        if ($phase === 1) {  // T-14.
            return [
                get_string('exam_personal_step_t14_1', 'block_nudger'),
                get_string('exam_personal_step_t14_2', 'block_nudger'),
            ];
        } else {  // T-3.
            return [
                get_string('exam_personal_step_t3_1', 'block_nudger'),
                get_string('exam_personal_step_t3_2', 'block_nudger'),
            ];
        }
    }
}
