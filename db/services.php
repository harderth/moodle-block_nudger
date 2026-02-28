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
 * Webservices for this plugin are defined here.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
        'block_nudger_dismiss_nudge' => [
                'classname' => 'block_nudger\external\dismiss_nudge',
                'description' => 'Dismisses a nudge into history',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_read_nudge' => [
                'classname' => 'block_nudger\external\read_nudge',
                'description' => 'Gets nudge information.',
                'type' => 'read',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_get_welcome_back_detail' => [
                'classname' => 'block_nudger\external\get_welcome_back_detail',
                'description' => 'Gets detail items for welcome_back nudge (materials, forum).',
                'type' => 'read',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_update_nudge_state' => [
                'classname' => 'block_nudger\external\update_nudge_state',
                'description' => 'Update checkbox state for a nudge',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_read_team_agreement' => [
                'classname' => 'block_nudger\external\read_team_agreement',
                'description' => 'Gets team agreement data for the current group.',
                'type' => 'read',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_save_team_agreement' => [
                'classname' => 'block_nudger\external\save_team_agreement',
                'description' => 'Saves team agreement data for a group.',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_dismiss_team_agreement' => [
                'classname' => 'block_nudger\external\dismiss_team_agreement',
                'description' => 'Dismisses team agreement data for a group.',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_save_exam_settings' => [
                'classname' => 'block_nudger\external\save_exam_settings',
                'description' => 'Saves exam date and type for a user in a course.',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_update_user_settings' => [
                'classname' => 'block_nudger\external\update_user_settings',
                'description' => 'Update user nudge settings for a course (enable/disable)',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_track_nudge_action' => [
                'classname' => 'block_nudger\external\track_nudge_action',
                'description' => 'Track user actions on nudges for analytics',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_hide_nudge_permanently' => [
                'classname' => 'block_nudger\external\hide_nudge_permanently',
                'description' => 'Permanently hide a nudge type for a user in a course',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_unhide_nudge_type' => [
                'classname' => 'block_nudger\external\unhide_nudge_type',
                'description' => 'Unhide a previously hidden nudge type for a user in a course',
                'type' => 'write',
                'ajax' => true,
                'loginrequired' => true,
        ],
        'block_nudger_get_hidden_nudge_types' => [
                'classname' => 'block_nudger\external\get_hidden_nudge_types',
                'description' => 'Get all permanently hidden nudge types for a user in a course',
                'type' => 'read',
                'ajax' => true,
                'loginrequired' => true,
        ],
];
