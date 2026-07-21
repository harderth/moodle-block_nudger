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

use block_nudger\local\nudge_rules;
use context_course;
use external_api;
use external_function_parameters;
use external_value;
use external_single_structure;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for updating user nudge settings (enable/disable per course).
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_user_settings extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course ID', VALUE_REQUIRED),
            'disabled' => new external_value(PARAM_BOOL, 'Disable state (1=disabled, 0=enabled)', VALUE_REQUIRED),
        ]);
    }

    /**
     * Execute the service, updating user nudge preferences.
     *
     * @param int $courseid Course ID
     * @param bool $disabled Disabled state
     * @return array Result with success status
     */
    public static function execute(int $courseid, bool $disabled): array {
        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'disabled' => $disabled,
        ]);

        // Validate context and capability.
        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('block/nudger:readnudge', $context);

        // Set preference.
        nudge_rules::set_disabled($USER->id, $params['courseid'], $params['disabled']);

        // Fire preference changed event.
        \block_nudger\event\nudges_preference_changed::create_from_preference(
            $params['courseid'],
            $params['disabled']
        )->trigger();

        return [
            'success' => true,
            'disabled' => $params['disabled'],
        ];
    }

    /**
     * Describes the return structure of the service.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Success status'),
            'disabled' => new external_value(PARAM_BOOL, 'New disabled state'),
        ]);
    }
}
