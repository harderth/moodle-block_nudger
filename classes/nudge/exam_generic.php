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
 * Exam Generic Nudge (5.2) - Generic exam preparation.
 *
 * Displays generic exam preparation support for students who haven't entered
 * an exam date by week 12. Shows progress and generic tips without countdown.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exam_generic extends nudge {

    /**
     * Returns the nudge type identifier.
     *
     * @return string Nudge type
     */
    public static function get_nudgetype(): string {
        return 'exam_generic';
    }

    /**
     * Checks if the nudge should be cancelled based on frequency limits.
     *
     * This nudge is phase-based (week 12+) so no frequency limits needed.
     *
     * @return bool Always returns false (no cancellation)
     */
    public static function is_cancelled(): bool {
        return false;
    }

    /**
     * Returns the priority level for exam_generic nudges.
     * Always HIGH priority according to requirements.
     *
     * @return int PRIORITY_HIGH (30)
     */
    public static function get_priority(): int {
        return self::PRIORITY_HIGH;
    }

    /**
     * Creates a new exam_generic nudge from a trigger.
     *
     * @param trigger $trigger Trigger instance
     * @return self New nudge instance
     */
    public static function from_trigger(trigger $trigger): self {
        $now = time();
        $nudge = new self();
        $nudge->userid = $trigger->get_userid();
        $nudge->courseid = $trigger->get_courseid();
        $nudge->triggerinfo = $trigger::get_triggertype();
        $nudge->dateexpires = null; // No expiration.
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
        // Calculate progress using helper.
        $progress = \block_nudger\helpers\assignment_progress::calculate_progress(
            $nudgerecord->userid,
            $nudgerecord->courseid
        );

        // Determine phase (early = week 12-13, late = week 14+).
        $week = exam_prep_activate::get_current_semester_week();
        $phase = ($week >= 14) ? 'late' : 'early';

        // Get generic tip based on phase.
        $generictip = self::get_generic_tip($phase);

        // Get recommended steps (same for both phases).
        $recommendedsteps = self::get_recommended_steps();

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
            'nudgetype' => 'exam_generic',
            'title' => get_string('exam_generic_title', 'block_nudger'),
            'icon' => "\xF0\x9F\x93\x9A",  // 📚.
            'triggerdate' => $triggerdate,
            'has_no_exam_date' => true,
            'warning_text' => get_string('exam_generic_warning', 'block_nudger'),
            'progress' => $progress,
            'recommended_steps' => $recommendedsteps,
            'pending_items' => $progress['pending_items'],
            'has_pending_items' => !empty($progress['pending_items']),
            'tip_box' => [
                'variant' => 'blue',
                'icon' => '💡',
                'header' => get_string('exam_generic_tip_title', 'block_nudger'),
                'content' => $generictip,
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
                    get_string('exam_generic_info_data_1', 'block_nudger'),
                    get_string('exam_generic_info_data_2', 'block_nudger'),
                    get_string('exam_generic_info_data_3', 'block_nudger'),
                    get_string('exam_generic_info_data_4', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('exam_generic_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('exam_generic_info_notice', 'block_nudger'),
            ],
        ];
    }

    /**
     * Returns phase-specific generic tips.
     *
     * @param string $phase Phase ('early' or 'late')
     * @return string Tip text
     */
    private static function get_generic_tip(string $phase): string {
        return $phase === 'early'
            ? get_string('exam_generic_tip_early', 'block_nudger')
            : get_string('exam_generic_tip_late', 'block_nudger');
    }

    /**
     * Returns recommended steps (same for both phases).
     *
     * @return array Array of recommended step strings
     */
    private static function get_recommended_steps(): array {
        return [
            get_string('exam_generic_step_1', 'block_nudger'),
            get_string('exam_generic_step_2', 'block_nudger'),
        ];
    }
}
