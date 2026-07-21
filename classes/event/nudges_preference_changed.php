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
use core\event\base;

/**
 * Event that fires when a user changes their nudge preferences for a course.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class nudges_preference_changed extends base {
    /**
     * Creates a new event from preference data.
     *
     * @param int $courseid The course ID
     * @param bool $disabled Whether nudges are now disabled
     * @return base
     */
    public static function create_from_preference(int $courseid, bool $disabled): base {
        $data = [];
        $data['contextid'] = context_course::instance($courseid)->id;
        $data['other'] = [
            'courseid' => $courseid,
            'disabled' => $disabled,
        ];
        return self::create($data);
    }

    /**
     * Access the name of this event.
     *
     * @return \lang_string|string
     */
    public static function get_name() {
        return get_string('event_nudges_preference_changed', 'block_nudger');
    }

    /**
     * Provides a description of this event.
     *
     * @return string
     */
    public function get_description() {
        $courseid = $this->data['other']['courseid'];
        if ($this->data['other']['disabled']) {
            return "User {$this->userid} disabled nudges for course (id: {$courseid}).";
        }
        return "User {$this->userid} enabled nudges for course (id: {$courseid}).";
    }

    /**
     * Set data for every event.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
    }
}
