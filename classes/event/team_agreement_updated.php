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

namespace block_nudger\event;

use coding_exception;
use context_course;
use core\event\base;

/**
 * Event that fires when a team agreement is updated or dismissed.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class team_agreement_updated extends base {
    /**
     * Valid action types.
     */
    private const VALID_ACTIONS = ['edited', 'dismissed'];

    /**
     * Creates a new event from agreement data.
     *
     * @param int $groupid The group ID
     * @param string $action The action performed (edited or dismissed)
     * @return base
     */
    public static function create_from_agreement(int $groupid, string $action): base {
        global $DB;

        if (!in_array($action, self::VALID_ACTIONS, true)) {
            throw new coding_exception("Invalid action: {$action}");
        }

        $group = $DB->get_record('groups', ['id' => $groupid], 'id,courseid', MUST_EXIST);

        $data = [];
        $data['contextid'] = context_course::instance($group->courseid)->id;
        $data['objectid'] = $groupid;
        $data['other'] = [
            'groupid' => $groupid,
            'action' => $action,
        ];
        return self::create($data);
    }

    /**
     * Access the name of this event.
     *
     * @return \lang_string|string
     */
    public static function get_name() {
        return get_string('event_team_agreement_updated', 'block_nudger');
    }

    /**
     * Provides a description of this event.
     *
     * @return string
     */
    public function get_description() {
        $action = $this->data['other']['action'];
        $actionlabel = ($action === 'edited') ? 'saved' : 'dismissed';
        return "User {$this->userid} {$actionlabel} team agreement for group (id: {$this->objectid}).";
    }

    /**
     * Set data for every event.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'groups';
    }
}
