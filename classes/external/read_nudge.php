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
use moodle_exception;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for fetching nudges from db.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class read_nudge extends external_api {
    /**
     * Execute the service,
     * fetching nudges from db.
     *
     * @param int $limit
     * @param int $courseid
     * @return string $result
     */
    public static function execute(int $limit, int $courseid): string {
        global $DB, $USER;
        self::validate_parameters(self::execute_parameters(), [
                'limit' => $limit,
                'courseid' => $courseid,
        ]);

        self::validate_request($courseid);

        // Check if user has disabled nudges for this course.
        if (\block_nudger\local\nudge_rules::is_disabled($USER->id, $courseid)) {
            return json_encode([]); // Return empty array if disabled.
        }

        // Process global queue (dequeue if ready).
        self::process_queue($USER->id, $courseid);

        // Fetch nudges for the current user in the specified course.
        // Sort by priority (ASC: 10=Critical first), then by timecreated (ASC: oldest first).
        // Only include nudges that are displayed (queueposition = 0 or NULL).
        // Exclude expired nudges (dateexpires not null and <= now).
        $nudges = $DB->get_records_sql(
            "SELECT *
             FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND (queueposition = 0 OR queueposition IS NULL)
               AND (dateexpires IS NULL OR dateexpires > :now)
             ORDER BY priority ASC, timecreated ASC",
            [
                'userid' => $USER->id,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
                'now' => time(),
            ],
            0,
            $limit
        );

        $result = [];
        $loginmarker = isset($USER->currentlogin)
            ? (int)$USER->currentlogin
            : (int)($USER->lastlogin ?? 0);
        foreach ($nudges as $nudge) {
            if (self::is_snoozed($nudge, $loginmarker)) {
                continue;
            }
            if (!self::has_valid_exam_settings($nudge)) {
                continue;
            }
            $context = nudge::get_template_data($nudge);
            if (empty($context)) {
                continue;
            }
            if (!isset($context['uniqid'])) {
                $context['uniqid'] = $nudge->id;
            }
            $result[] = $context;

            self::mark_first_view($nudge);
        }
        return json_encode($result);
    }

    /**
     * Validate course ID, context and capability for the request.
     *
     * @param int $courseid Course ID
     * @return void
     * @throws invalid_parameter_exception If the course ID is not positive
     * @throws moodle_exception If the course does not exist
     */
    private static function validate_request(int $courseid): void {
        global $DB;

        // Validate course ID before creating context.
        if ($courseid <= 0) {
            throw new invalid_parameter_exception('Invalid course ID');
        }

        if (!$DB->record_exists('course', ['id' => $courseid])) {
            throw new moodle_exception('invalidcourseid', 'error');
        }

        // Security checks.
        $context = context_course::instance($courseid);
        self::validate_context($context);
        require_capability('block/nudger:readnudge', $context);
    }

    /**
     * Check whether a nudge is currently snoozed via its checkeditems JSON.
     *
     * @param \stdClass $nudge Nudge record
     * @param int $loginmarker Current login timestamp used for login-based snooze
     * @return bool True if the nudge must be hidden
     */
    private static function is_snoozed(\stdClass $nudge, int $loginmarker): bool {
        if (empty($nudge->checkeditems)) {
            return false;
        }
        $checkeditems = json_decode($nudge->checkeditems, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }
        // Login-based snooze (for Nudge 3: create_team).
        if (
            isset($checkeditems['snooze_login']) &&
            (int)$checkeditems['snooze_login'] === $loginmarker
        ) {
            return true;
        }
        // Time-based snooze (for Nudge 4: group_activity_reminder).
        if (
            isset($checkeditems['snooze_until']) &&
            time() < (int)$checkeditems['snooze_until']
        ) {
            return true;
        }
        return false;
    }

    /**
     * For exam_personal nudges, verify that exam settings with a date exist.
     * All other nudge types pass unconditionally.
     *
     * @param \stdClass $nudge Nudge record
     * @return bool True if the nudge may be displayed
     */
    private static function has_valid_exam_settings(\stdClass $nudge): bool {
        global $DB;

        if (empty($nudge->nudgetype) || $nudge->nudgetype !== 'exam_personal') {
            return true;
        }
        $settings = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $nudge->userid,
            'courseid' => $nudge->courseid,
        ], 'id, exam_date', IGNORE_MISSING);

        return $settings && !empty($settings->exam_date);
    }

    /**
     * Log the first view of a nudge (timecreated === timemodified means never seen)
     * and bump timemodified so the event fires only once.
     *
     * @param \stdClass $nudge Nudge record
     * @return void
     */
    private static function mark_first_view(\stdClass $nudge): void {
        global $DB;

        if ((int)$nudge->timecreated !== (int)$nudge->timemodified) {
            return;
        }
        \block_nudger\event\nudge_viewed::create_from_nudge((int)$nudge->id)->trigger();
        $DB->set_field('block_nudger_nudges', 'timemodified', time(), ['id' => $nudge->id]);
    }

    /**
     * Describes the parameters.
     * limit is the number of nudges to load (less if there's less).
     * courseid is the course to fetch nudges for.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
                'limit' => new external_value(
                    PARAM_INT,
                    'number of nudges to get',
                    VALUE_REQUIRED
                ),
                'courseid' => new external_value(
                    PARAM_INT,
                    'course id to fetch nudges for',
                    VALUE_REQUIRED
                ),
        ]);
    }

    /**
     * Describes the return structure of the service
     * PARAM_RAW since it returns nudge data as JSON.
     *
     * @return external_value jsonobj
     */
    public static function execute_returns(): external_value {
        return new external_value(PARAM_RAW);
    }

    /**
     * Process global nudge queue: dequeue oldest if ready.
     * Checks cooldown, validates space available, re-validates trigger conditions.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private static function process_queue(int $userid, int $courseid): void {
        \block_nudger\local\nudge_rules::advance_queue($userid, $courseid);
    }
}
