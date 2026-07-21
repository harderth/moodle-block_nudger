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

use block_nudger\event\nudge_action_taken;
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
 * Webservice for tracking user actions on nudges.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class track_nudge_action extends external_api {
    /**
     * Valid action types.
     */
    private const VALID_ACTIONS = [
        'primary_click',
        'checkbox',
        'form_submit',
        'snooze',
        'info',
        'detail_expand',
    ];

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'nudgeid' => new external_value(PARAM_INT, 'Nudge ID', VALUE_REQUIRED),
            'action' => new external_value(PARAM_ALPHANUMEXT, 'Action type', VALUE_REQUIRED),
            'context' => new external_value(PARAM_RAW, 'Optional context', VALUE_DEFAULT, null),
        ]);
    }

    /**
     * Execute the service, tracking a user action on a nudge.
     *
     * @param int $nudgeid The nudge ID
     * @param string $action The action type
     * @param string|null $context Optional context data
     * @return bool
     */
    public static function execute(int $nudgeid, string $action, ?string $context = null): bool {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'nudgeid' => $nudgeid,
            'action' => $action,
            'context' => $context,
        ]);

        if (!in_array($params['action'], self::VALID_ACTIONS, true)) {
            throw new invalid_parameter_exception('Invalid action type');
        }

        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $params['nudgeid']], '*', MUST_EXIST);

        if ($nudge->userid != $USER->id) {
            throw new moodle_exception('nopermission', 'block_nudger');
        }

        $ctx = $nudge->courseid
            ? context_course::instance((int)$nudge->courseid)
            : context_system::instance();
        self::validate_context($ctx);
        require_capability('block/nudger:readnudge', $ctx);

        nudge_action_taken::create_from_action(
            $params['nudgeid'],
            $nudge->nudgetype,
            $params['action'],
            $params['context']
        )->trigger();

        return true;
    }

    /**
     * Describes the return structure of the service.
     *
     * @return external_value
     */
    public static function execute_returns(): external_value {
        return new external_value(PARAM_BOOL, 'Success');
    }
}
