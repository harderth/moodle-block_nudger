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
use external_single_structure;
use external_value;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for permanently hiding a nudge type for a user in a course.
 *
 * Sets a user preference so the nudge type is never shown again for the given course,
 * and deactivates all currently active nudges of that type.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hide_nudge_permanently extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'nudgetype' => new external_value(
                PARAM_ALPHANUMEXT,
                'The type of nudge to hide permanently',
                VALUE_REQUIRED
            ),
            'courseid' => new external_value(
                PARAM_INT,
                'The course id in which to hide the nudge type',
                VALUE_REQUIRED
            ),
        ]);
    }

    /**
     * Execute the service,
     * permanently hiding a nudge type for the current user in the given course.
     *
     * @param string $nudgetype The nudge type to hide.
     * @param int $courseid The course id.
     * @return array Result with success boolean.
     */
    public static function execute(string $nudgetype, int $courseid): array {
        global $DB, $USER;
        self::validate_parameters(self::execute_parameters(), [
            'nudgetype' => $nudgetype,
            'courseid' => $courseid,
        ]);

        // Security checks using the course context.
        $context = context_course::instance($courseid);
        self::validate_context($context);
        require_capability('block/nudger:readnudge', $context);

        // Set user preference to permanently hide this nudge type in this course.
        set_user_preference("block_nudger_hidden_{$nudgetype}_{$courseid}", 1);

        // Deactivate all active nudges of this type for this user in this course.
        $sql = "UPDATE {block_nudger_nudges}
                   SET state = :newstate
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND nudgetype = :nudgetype
                   AND state = :activestate";
        $DB->execute($sql, [
            'newstate' => nudge::STATE_INACTIVE,
            'userid' => $USER->id,
            'courseid' => $courseid,
            'nudgetype' => $nudgetype,
            'activestate' => nudge::STATE_ACTIVE,
        ]);

        return ['success' => true];
    }

    /**
     * Describes the return structure of the service.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the nudge type was successfully hidden'),
        ]);
    }
}
