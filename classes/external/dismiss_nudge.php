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

use block_nudger\event\nudge_dismissed;
use block_nudger\nudge\nudge;
use context_course;
use external_api;
use external_function_parameters;
use external_value;
use moodle_exception;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for dismissing a nudge (moving it to history).
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dismiss_nudge extends external_api {
    /**
     * Describes the parameters.
     * Only param is the id of the nudge to be dismissed.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
                'nudgeid' => new external_value(
                    PARAM_INT,
                    'Id of the nudge dismissed',
                    VALUE_REQUIRED
                ),
        ]);
    }

    /**
     * Execute the service,
     * setting the nudge status to dismissed.
     *
     * @param int $nudgeid
     * @return string $result
     */
    public static function execute(int $nudgeid): string {
        global $COURSE, $DB, $USER;
        self::validate_parameters(self::execute_parameters(), [
                'nudgeid' => $nudgeid,
        ]);

        // Ownership check: verify the nudge belongs to the current user.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid], '*', MUST_EXIST);
        if ((int)$nudge->userid !== (int)$USER->id) {
            throw new moodle_exception('error:cannotdismissnudge', 'block_nudger');
        }

        // Security checks using the nudge's course context.
        $context = context_course::instance($nudge->courseid);
        self::validate_context($context);
        require_capability('block/nudger:editnudge', $context);

        // Race guard: re-read to check if already dismissed by concurrent request.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid], '*', MUST_EXIST);
        if ((int)$nudge->state !== nudge::STATE_ACTIVE) {
            return true;
        }

        // Build the update record.
        $update = [
            'id' => $nudgeid,
            'state' => nudge::STATE_INACTIVE,
            'timemodified' => time(),
        ];

        // Special handling for phase/milestone-based nudges: set expiry to end of current window.
        // This prevents re-triggering within the same window but allows the next milestone to fire.
        if ($nudge->nudgetype === 'exam_prep_activate') {
            $update['dateexpires'] = self::calculate_exam_prep_activate_expiry();
        } else if ($nudge->nudgetype === 'exam_personal') {
            $update['dateexpires'] = self::calculate_exam_personal_expiry($nudge);
        }

        $DB->update_record('block_nudger_nudges', $update);

        nudge_dismissed::create_from_nudge($nudgeid)->trigger();

        // Set 72h cooldown for ALL nudge types (global cooldown).
        \block_nudger\local\nudge_rules::set_cooldown($nudge->userid, $nudge->courseid);

        // Try to advance queue (will only succeed after cooldown expires).
        \block_nudger\local\nudge_rules::advance_queue($nudge->userid, $nudge->courseid);

        return true;
    }

    /**
     * Calculate expiry time for exam_prep_activate nudge based on semester phase.
     *
     * - Dismiss in Phase 1 (weeks 1-6): expires at start of week 7 (Phase 2 begins)
     * - Dismiss in Phase 2 (weeks 7-11): expires at start of week 12 (fallback to exam_generic)
     *
     * @return int Timestamp when the dismissed nudge should expire
     */
    private static function calculate_exam_prep_activate_expiry(): int {
        $phase = \block_nudger\nudge\exam_prep_activate::get_current_phase();
        $currentweek = \block_nudger\nudge\exam_prep_activate::get_current_semester_week();

        // Phase 1: expire at start of week 7.
        // Phase 2 or later: expire at start of week 12.
        $targetweek = ($phase === 1) ? 7 : 12;

        // Calculate weeks to wait.
        $weekstowait = max(0, $targetweek - $currentweek);

        return time() + ($weekstowait * 7 * DAYSECS);
    }

    /**
     * Calculate expiry time for exam_personal nudge based on current milestone window.
     *
     * Milestones (from trigger/exam_personal.php):
     * - T-14 window: 13-15 days before exam → expire when window ends (12 days before exam)
     * - T-3 window: 2-4 days before exam → expire when window ends (1 day before exam)
     *
     * This allows dismissing at T-14 without blocking the T-3 trigger.
     *
     * @param \stdClass $nudge The nudge record
     * @return int Timestamp when the dismissed nudge expires
     */
    private static function calculate_exam_personal_expiry(\stdClass $nudge): int {
        global $DB;

        $settings = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $nudge->userid,
            'courseid' => $nudge->courseid,
        ]);

        if (!$settings || !$settings->exam_date) {
            // Fallback: expire in 7 days if no exam settings found.
            return time() + (7 * DAYSECS);
        }

        $now = time();
        $daysleft = (int) floor(($settings->exam_date - $now) / DAYSECS);

        if ($daysleft >= 13) {
            // Currently in T-14 window (13-15 days) → expire at 12 days before exam.
            return $settings->exam_date - (12 * DAYSECS);
        }

        // Currently in T-3 window (2-4 days) or later → expire at 1 day before exam.
        return $settings->exam_date - DAYSECS;
    }

    /**
     * Describes the return structure of the service.
     * Bool indicating success.
     *
     * @return external_value jsonobj
     */
    public static function execute_returns(): external_value {
        return new external_value(PARAM_BOOL);
    }
}
