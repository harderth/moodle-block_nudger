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
use external_multiple_structure;
use external_single_structure;
use external_value;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for getting all permanently hidden nudge types for a user in a course.
 *
 * Returns a list of hidden nudge types with human-readable labels.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_hidden_nudge_types extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
                'courseid' => new external_value(
                    PARAM_INT,
                    'The course id to get hidden nudge types for',
                    VALUE_REQUIRED
                ),
        ]);
    }

    /**
     * Execute the service,
     * returning all permanently hidden nudge types for the current user in the given course.
     *
     * @param int $courseid The course id.
     * @return array List of hidden nudge types with type and label.
     */
    public static function execute(int $courseid): array {
        global $USER;
        self::validate_parameters(self::execute_parameters(), [
                'courseid' => $courseid,
        ]);

        // Security checks using the course context.
        $context = context_course::instance($courseid);
        self::validate_context($context);
        require_capability('block/nudger:readnudge', $context);

        $hiddentypes = \block_nudger\local\nudge_rules::get_hidden_nudge_types($USER->id, $courseid);

        $result = [];
        foreach ($hiddentypes as $type) {
            // Try to get a language string for the nudge type label, fall back to formatted type name.
            $stringid = "nudge_type_label_{$type}";
            $manager = get_string_manager();
            if ($manager->string_exists($stringid, 'block_nudger')) {
                $label = get_string($stringid, 'block_nudger');
            } else {
                $label = ucfirst(str_replace('_', ' ', $type));
            }
            $result[] = [
                'type' => $type,
                'label' => $label,
            ];
        }

        return $result;
    }

    /**
     * Describes the return structure of the service.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure([
                    'type' => new external_value(PARAM_ALPHANUMEXT, 'The nudge type identifier'),
                    'label' => new external_value(PARAM_TEXT, 'Human-readable label for the nudge type'),
            ])
        );
    }
}
