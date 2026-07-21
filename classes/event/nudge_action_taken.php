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
use context_system;
use core\event\base;

/**
 * Event that fires when a user performs an action on a nudge.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class nudge_action_taken extends base {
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
     * Creates a new event from action data.
     *
     * @param int $nudgeid The nudge ID
     * @param string $nudgetype The type of nudge
     * @param string $action The action performed
     * @param string|null $context Optional context data
     * @return base
     */
    public static function create_from_action(
        int $nudgeid,
        string $nudgetype,
        string $action,
        ?string $context = null
    ): base {
        global $DB;

        if (!in_array($action, self::VALID_ACTIONS, true)) {
            throw new coding_exception("Invalid action: {$action}");
        }

        $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid], 'courseid', MUST_EXIST);

        $data = [];
        $data['contextid'] = $nudge->courseid
            ? context_course::instance($nudge->courseid)->id
            : context_system::instance()->id;
        $data['objectid'] = $nudgeid;
        $data['other'] = [
            'nudgetype' => $nudgetype,
            'action' => $action,
            'actioncontext' => $context,
        ];

        return self::create($data);
    }

    /**
     * Access the name of this event.
     *
     * @return \lang_string|string
     */
    public static function get_name() {
        return get_string('event_nudge_action_taken', 'block_nudger');
    }

    /**
     * Provides a description of this event.
     *
     * @return string
     */
    public function get_description() {
        $action = $this->data['other']['action'];
        $nudgetype = $this->data['other']['nudgetype'];
        $ctx = $this->data['other']['actioncontext'] ?? '';

        // Human-readable action descriptions.
        $actionlabels = [
            'primary_click' => 'clicked primary button',
            'checkbox' => 'toggled checkbox',
            'form_submit' => 'submitted form',
            'snooze' => 'snoozed',
            'info' => 'viewed info',
            'detail_expand' => 'expanded details',
        ];
        $actionlabel = $actionlabels[$action] ?? $action;

        $ctxstr = $ctx ? ": {$ctx}" : '';
        return "User {$this->userid} {$actionlabel} on nudge '{$nudgetype}' (id: {$this->objectid}){$ctxstr}.";
    }

    /**
     * Set data for every event.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'block_nudger_nudges';
    }
}
