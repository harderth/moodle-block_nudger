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

/**
 * Define observers for Moodle events.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\course_viewed',
        'callback' => '\block_nudger\local\event_observer::course_viewed',
        'priority' => 9999,
    ],
    [
        'eventname' => '\core\event\course_module_viewed',
        'callback' => '\block_nudger\local\event_observer::course_module_viewed',
        'priority' => 9999,
    ],
    [
        'eventname' => '\core\event\group_member_added',
        'callback' => '\block_nudger\local\event_observer::group_member_added',
        'priority' => 9999,
    ],
    [
        'eventname' => '\mod_forum\event\post_created',
        'callback' => '\block_nudger\local\event_observer::forum_post_created',
        'priority' => 9999,
    ],
    [
        'eventname' => '\mod_assign\event\assessable_submitted',
        'callback' => '\block_nudger\local\event_observer::submission_created',
        'priority' => 9999,
    ],
    [
        'eventname' => '\core\event\course_module_updated',
        'callback' => '\block_nudger\local\event_observer::course_module_updated',
        'priority' => 9999,
    ],
    [
        'eventname' => '\core\event\group_member_removed',
        'callback' => '\block_nudger\local\event_observer::group_member_removed',
        'priority' => 9999,
    ],
    [
        'eventname' => '\core\event\user_deleted',
        'callback' => '\block_nudger\local\event_observer::user_deleted',
        'priority' => 9999,
    ],
    [
        'eventname' => '\core\event\course_deleted',
        'callback' => '\block_nudger\local\event_observer::course_deleted',
        'priority' => 9999,
    ],
    [
        'eventname' => '\core\event\group_deleted',
        'callback' => '\block_nudger\local\event_observer::group_deleted',
        'priority' => 9999,
    ],
];
