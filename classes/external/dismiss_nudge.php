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
            throw new \moodle_exception('error:cannotdismissnudge', 'block_nudger');
        }

        // Security checks using the nudge's course context.
        $context = context_course::instance($nudge->courseid);
        self::validate_context($context);
        require_capability('block/nudger:editnudge', $context);

        // Special handling for exam_prep_activate: phase-based expiry.
        $dateexpires = null;
        if ($nudge->nudgetype === 'exam_prep_activate') {
            $dateexpires = self::calculate_exam_prep_activate_expiry();
        }

        $DB->update_record('block_nudger_nudges', [
            'id' => $nudgeid,
            'state' => nudge::STATE_INACTIVE,
            'dateexpires' => $dateexpires,
            'timemodified' => time(),
        ]);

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

        if ($phase === 1) {
            // Phase 1: expire at start of week 7.
            $targetweek = 7;
        } else {
            // Phase 2 or later: expire at start of week 12.
            $targetweek = 12;
        }

        // Calculate weeks to wait.
        $weekstowait = max(0, $targetweek - $currentweek);

        return time() + ($weekstowait * 7 * DAYSECS);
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
