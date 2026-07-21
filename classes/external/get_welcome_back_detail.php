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
use block_nudger\nudge\welcome_back;
use context_course;
use external_api;
use external_function_parameters;
use external_value;
use moodle_exception;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for fetching welcome_back detail data (materials, forum posts).
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_welcome_back_detail extends external_api {
    /**
     * Execute the service, fetching detail items for welcome_back nudge.
     *
     * @param int $nudgeid The nudge ID
     * @param string $type The type of items (materials, forum)
     * @return string JSON encoded result
     */
    public static function execute(int $nudgeid, string $type): string {
        global $DB, $USER;

        self::validate_parameters(self::execute_parameters(), [
            'nudgeid' => $nudgeid,
            'type' => $type,
        ]);

        // Validate type.
        $validtypes = ['materials', 'forum'];
        if (!in_array($type, $validtypes)) {
            throw new moodle_exception('invalidtype', 'block_nudger');
        }

        // Get nudge and verify ownership.
        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid], '*', MUST_EXIST);
        if ($nudge->userid != $USER->id) {
            throw new moodle_exception('nopermission', 'block_nudger');
        }

        // Security checks.
        $context = context_course::instance($nudge->courseid);
        self::validate_context($context);
        require_capability('block/nudger:readnudge', $context);

        // Get detail data via the public API method.
        $detailcontext = welcome_back::get_detail_context($nudge, $type);

        // Fire action tracking event for detail expansion.
        \block_nudger\event\nudge_action_taken::create_from_action(
            $nudgeid,
            $nudge->nudgetype,
            'detail_expand',
            $type
        )->trigger();

        return json_encode($detailcontext);
    }

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'nudgeid' => new external_value(
                PARAM_INT,
                'ID of the nudge',
                VALUE_REQUIRED
            ),
            'type' => new external_value(
                PARAM_ALPHA,
                'Type of detail items: materials or forum',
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
        return new external_value(PARAM_RAW);
    }
}
