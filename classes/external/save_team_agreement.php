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
use external_value;
use invalid_parameter_exception;
use moodle_exception;

global $CFG;
require_once($CFG->libdir . '/externallib.php');

/**
 * Webservice for saving team agreements.
 *
 * @package     block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_team_agreement extends external_api {
    /**
     * Maximum group size eligible for team agreement.
     */
    private const MAX_SMALL_GROUP = 6;

    /**
     * Execute the service, saving agreement data for a group.
     *
     * @param int $groupid
     * @param string $notes
     * @param string $nextmeeting
     * @return bool
     */
    public static function execute(int $groupid, string $notes, string $nextmeeting): bool {
        global $DB, $USER;

        self::validate_parameters(self::execute_parameters(), [
            'groupid' => $groupid,
            'notes' => $notes,
            'nextmeeting' => $nextmeeting,
        ]);

        if ($groupid <= 0) {
            throw new invalid_parameter_exception('Invalid group id.');
        }

        $group = $DB->get_record('groups', ['id' => $groupid], 'id,courseid', IGNORE_MISSING);
        if (!$group) {
            throw new moodle_exception('error:group_not_found', 'block_nudger');
        }
        $courseid = (int)$group->courseid;

        // Security checks.
        $context = context_course::instance($courseid);
        self::validate_context($context);
        require_capability('block/nudger:editnudge', $context);

        // Ensure user is member of the group.
        if (!$DB->record_exists('groups_members', ['groupid' => $groupid, 'userid' => $USER->id])) {
            throw new moodle_exception('nopermission', 'block_nudger');
        }

        // Reject large groups — team agreements are only for small groups (<=6 members).
        $membercount = (int)$DB->count_records('groups_members', ['groupid' => $groupid]);
        if ($membercount > self::MAX_SMALL_GROUP) {
            throw new moodle_exception('error:group_too_large', 'block_nudger', '', self::MAX_SMALL_GROUP);
        }

        $now = time();
        $existing = $DB->get_record('block_nudger_team_agreements', [
            'groupid' => $groupid,
        ]);

        if (!$existing) {
            try {
                $record = (object)[
                    'last_edited_by' => $USER->id,
                    'groupid' => $groupid,
                    'courseid' => $courseid,
                    'notes' => $notes,
                    'nextmeeting' => $nextmeeting,
                    'status' => 'saved',
                    'timecreated' => $now,
                    'timemodified' => $now,
                    'usermodified' => $USER->id,
                ];
                $DB->insert_record('block_nudger_team_agreements', $record);
            } catch (\dml_write_exception $e) {
                // Another request inserted first (race condition) — fall through to update.
                $existing = $DB->get_record('block_nudger_team_agreements', [
                    'groupid' => $groupid,
                ]);
            }
        }

        if ($existing) {
            $existing->notes = $notes;
            $existing->nextmeeting = $nextmeeting;
            $existing->status = 'saved';
            $existing->timemodified = $now;
            $existing->last_edited_by = $USER->id;
            $existing->usermodified = $USER->id;
            $DB->update_record('block_nudger_team_agreements', $existing);
        }

        // Fire team agreement updated event.
        \block_nudger\event\team_agreement_updated::create_from_agreement($groupid, 'edited')->trigger();

        return true;
    }

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'groupid' => new external_value(
                PARAM_INT,
                'Group ID',
                VALUE_REQUIRED
            ),
            'notes' => new external_value(
                PARAM_TEXT,
                'Shared team notes',
                VALUE_REQUIRED
            ),
            'nextmeeting' => new external_value(
                PARAM_TEXT,
                'Next meeting time',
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
