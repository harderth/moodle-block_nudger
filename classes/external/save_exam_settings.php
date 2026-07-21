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

use block_nudger\nudge\nudge;
use context_course;
use external_api;
use external_function_parameters;
use external_value;
use invalid_parameter_exception;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for saving exam settings (date and type).
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_exam_settings extends external_api {
    /**
     * Valid exam types.
     */
    private const VALID_EXAM_TYPES = ['klausur', 'portfolio'];

    /**
     * Execute the service, saving exam settings for a user in a course.
     *
     * @param int $courseid Course ID
     * @param int $examdate Exam date as Unix timestamp
     * @param string $examtype Exam type (klausur or portfolio)
     * @return bool
     */
    public static function execute(int $courseid, int $examdate, string $examtype): bool {
        global $DB, $USER;

        self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'examdate' => $examdate,
            'examtype' => $examtype,
        ]);

        // Validate exam type.
        if (!in_array($examtype, self::VALID_EXAM_TYPES, true)) {
            throw new invalid_parameter_exception('Invalid exam type. Must be klausur or portfolio.');
        }

        // Validate exam date is not in the past (allow today).
        // Use start of today as the minimum allowed date.
        $todaystart = strtotime('today');
        if ($examdate < $todaystart) {
            throw new invalid_parameter_exception('Exam date cannot be in the past.');
        }

        // Security checks.
        $context = context_course::instance($courseid);
        self::validate_context($context);
        require_capability('block/nudger:editnudge', $context);

        $now = time();
        $existing = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $USER->id,
            'courseid' => $courseid,
        ]);

        if (!$existing) {
            $record = (object)[
                'userid' => $USER->id,
                'courseid' => $courseid,
                'exam_date' => $examdate,
                'exam_type' => $examtype,
                'timecreated' => $now,
                'timemodified' => $now,
                'usermodified' => $USER->id,
            ];
            $DB->insert_record('block_nudger_exam_settings', $record);
        }

        if ($existing) {
            $existing->exam_date = $examdate;
            $existing->exam_type = $examtype;
            $existing->timemodified = $now;
            $existing->usermodified = $USER->id;
            $DB->update_record('block_nudger_exam_settings', $existing);
        }

        self::handle_post_save_effects($courseid, $examdate, $examtype, $now);

        return true;
    }

    /**
     * Handle post-save side effects: event tracking, nudge dismissal, and expiry updates.
     *
     * @param int $courseid Course ID
     * @param int $examdate Exam date as Unix timestamp
     * @param string $examtype Exam type (klausur or portfolio)
     * @param int $now Current Unix timestamp
     */
    private static function handle_post_save_effects(int $courseid, int $examdate, string $examtype, int $now): void {
        global $DB, $USER;

        // Track form_submit action if nudge exists.
        $sql = "SELECT *
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state";
        $activenudge = $DB->get_record_sql($sql, [
            'userid' => $USER->id,
            'courseid' => $courseid,
            'nudgetype' => 'exam_prep_activate',
            'state' => nudge::STATE_ACTIVE,
        ]);
        if ($activenudge) {
            \block_nudger\event\nudge_action_taken::create_from_action(
                $activenudge->id,
                'exam_prep_activate',
                'form_submit',
                json_encode(['examdate' => $examdate, 'examtype' => $examtype])
            )->trigger();
        }

        // Dismiss any active exam_prep_activate or exam_generic nudge for this user/course.
        $sql = "UPDATE {block_nudger_nudges}
                   SET state = :newstate, timemodified = :now
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND (" . $DB->sql_compare_text('nudgetype') . " = :nudgetype1
                        OR " . $DB->sql_compare_text('nudgetype') . " = :nudgetype2)
                   AND state = :activestate";
        $DB->execute($sql, [
            'newstate' => nudge::STATE_INACTIVE,
            'now' => $now,
            'userid' => $USER->id,
            'courseid' => $courseid,
            'nudgetype1' => 'exam_prep_activate',
            'nudgetype2' => 'exam_generic',
            'activestate' => nudge::STATE_ACTIVE,
        ]);

        // Update dateexpires for any existing exam_personal nudges.
        // This ensures they expire at the end of the (new) exam day.
        $newexpiry = $examdate + DAYSECS - 1; // End of exam day (23:59:59).
        $sql = "UPDATE {block_nudger_nudges}
                   SET dateexpires = :newexpiry, timemodified = :now
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :activestate";
        $DB->execute($sql, [
            'newexpiry' => $newexpiry,
            'now' => $now,
            'userid' => $USER->id,
            'courseid' => $courseid,
            'nudgetype' => 'exam_personal',
            'activestate' => nudge::STATE_ACTIVE,
        ]);
    }

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(
                PARAM_INT,
                'Course ID',
                VALUE_REQUIRED
            ),
            'examdate' => new external_value(
                PARAM_INT,
                'Exam date as Unix timestamp',
                VALUE_REQUIRED
            ),
            'examtype' => new external_value(
                PARAM_ALPHA,
                'Exam type: klausur or portfolio',
                VALUE_REQUIRED
            ),
        ]);
    }

    /**
     * Describes the return structure of the service.
     *
     * @return external_value
     */
    public static function execute_returns(): external_value {
        return new external_value(PARAM_BOOL);
    }
}
