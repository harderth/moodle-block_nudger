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

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for fetching nudges from db.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class read_nudge extends external_api {
    /**
     * Execute the service,
     * fetching nudges from db.
     *
     * @param int $limit
     * @return string $result
     */
    public static function execute(int $limit): string {
        global $COURSE, $DB, $USER;
        self::validate_parameters(self::execute_parameters(), [
                'limit' => $limit,
        ]);

        // NOTE: Nudges are now created with a courseid via course_viewed events.
        
        // Security checks.
        $context = context_course::instance($COURSE->id);
        self::validate_context($context);
        require_capability('block/nudger:readnudge', $context);
        $nudges =
            $DB->get_records(
                'block_nudger_nudges',
                ['userid' => $USER->id, 'state' => nudge::STATE_ACTIVE],
                'timecreated DESC',
                '*',
                0,
                $limit
            );
        $result = [];
        foreach ($nudges as $nudge) {
            $result[] = nudge::get_template_data($nudge);
        }
        return json_encode($result);
    }

    /**
     * Describes the parameters.
     * limit is the number of nudges to load (less if there's less).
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
}
