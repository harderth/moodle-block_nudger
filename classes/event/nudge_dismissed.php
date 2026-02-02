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

use context_course;
use context_system;

/**
 * Event that fires when a nudge is dismissed.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class nudge_dismissed extends \core\event\base {
    /**
     * Creates a new event from nudge data. The most common way to create this event.
     *
     * @param int $nudgeid
     * @return \core\event\base
     */
    public static function create_from_nudge(int $nudgeid) {
        global $DB;
        $nudgerec = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid], 'courseid, nudgetype');
        if (!$nudgerec) {
            throw new \coding_exception("Nudge with id {$nudgeid} does not exist");
        }
        if ($nudgerec->courseid == null) {
            $data['contextid'] = context_system::instance()->id;
        } else {
            $data['contextid'] = context_course::instance($nudgerec->courseid)->id;
        }
        $data['objectid'] = $nudgeid;
        $data['other'] = [
            'nudgetype' => $nudgerec->nudgetype,
        ];
        return self::create($data);
    }

    /**
     * Access the name of this event.
     *
     * @return \lang_string|string
     */
    public static function get_name() {
        return get_string('event_nudge_dismissed', 'block_nudger');
    }

    /**
     * Provides a description of this event.
     *
     * @return string
     */
    public function get_description() {
        $nudgetype = $this->data['other']['nudgetype'] ?? 'unknown';
        return "User {$this->userid} dismissed nudge '{$nudgetype}' (id: {$this->objectid}).";
    }

    /**
     * Set data for every event.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'block_nudger_nudges';
    }
}
