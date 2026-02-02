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
use context_system;
use external_api;
use external_function_parameters;
use external_value;
use invalid_parameter_exception;
use moodle_exception;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for updating checkbox state in a nudge.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_nudge_state extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'nudgeid' => new external_value(
                PARAM_INT,
                'ID of the nudge to update',
                VALUE_REQUIRED
            ),
            'checkeditems' => new external_value(
                PARAM_RAW,
                'JSON string of checked items',
                VALUE_REQUIRED
            ),
        ]);
    }

    /**
     * Execute the service, updating the checkbox state.
     *
     * @param int $nudgeid
     * @param string $checkeditems
     * @return bool
     */
    public static function execute(int $nudgeid, string $checkeditems): bool {
        global $DB, $USER;

        // Validate parameters.
        self::validate_parameters(self::execute_parameters(), [
            'nudgeid' => $nudgeid,
            'checkeditems' => $checkeditems,
        ]);

        // Security checks - verify user owns this nudge.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid], '*', MUST_EXIST);
        if ($nudge->userid != $USER->id) {
            throw new moodle_exception('nopermission', 'block_nudger');
        }

        $context = $nudge->courseid
            ? context_course::instance((int)$nudge->courseid)
            : context_system::instance();
        self::validate_context($context);
        require_capability('block/nudger:editnudge', $context);

        // Validate JSON.
        $decoded = json_decode($checkeditems, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new invalid_parameter_exception('Invalid JSON in checkeditems');
        }

        // Update record.
        $DB->update_record('block_nudger_nudges', [
            'id' => $nudgeid,
            'checkeditems' => $checkeditems,
            'timemodified' => time(),
        ]);

        // Fire action tracking event for checkbox update.
        \block_nudger\event\nudge_action_taken::create_from_action(
            $nudgeid,
            $nudge->nudgetype,
            'checkbox',
            $checkeditems
        )->trigger();

        return true;
    }

    /**
     * Describes the return structure of the service.
     *
     * @return external_value
     */
    public static function execute_returns(): external_value {
        return new external_value(PARAM_BOOL, 'Success status');
    }
}
