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

use context_course;
use external_api;
use external_function_parameters;
use external_single_structure;
use external_value;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for unhiding a previously hidden nudge type for a user in a course.
 *
 * Removes the permanent hide preference so the nudge type can be shown again.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unhide_nudge_type extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
                'nudgetype' => new external_value(
                    PARAM_ALPHANUMEXT,
                    'The type of nudge to unhide',
                    VALUE_REQUIRED
                ),
                'courseid' => new external_value(
                    PARAM_INT,
                    'The course id in which to unhide the nudge type',
                    VALUE_REQUIRED
                ),
        ]);
    }

    /**
     * Execute the service,
     * unhiding a previously hidden nudge type for the current user in the given course.
     *
     * @param string $nudgetype The nudge type to unhide.
     * @param int $courseid The course id.
     * @return array Result with success boolean.
     */
    public static function execute(string $nudgetype, int $courseid): array {
        global $USER;
        self::validate_parameters(self::execute_parameters(), [
                'nudgetype' => $nudgetype,
                'courseid' => $courseid,
        ]);

        // Security checks using the course context.
        $context = context_course::instance($courseid);
        self::validate_context($context);
        require_capability('block/nudger:readnudge', $context);

        \block_nudger\local\nudge_rules::unhide_nudge_type($nudgetype, $USER->id, $courseid);

        return ['success' => true];
    }

    /**
     * Describes the return structure of the service.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
                'success' => new external_value(PARAM_BOOL, 'Whether the nudge type was successfully unhidden'),
        ]);
    }
}
