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

// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Describes tasks defined my the plugin.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$tasks = [
        [
                'classname' => 'block_nudger\task\every_minute',
                'blocking' => 0,
                'minute' => '*',
                'hour' => '*',
                'day' => '*',
                'month' => '*',
                'dayofweek' => '*',
                'disabled' => 1,
        ],
        [
                'classname' => 'block_nudger\task\check_group_inactivity',
                'blocking' => 0,
                'minute' => '0',
                'hour' => '6',
                'day' => '*',
                'month' => '*',
                'dayofweek' => '*',
                'disabled' => 0,
        ],
        [
                'classname' => 'block_nudger\task\cleanup_expired_nudges',
                'blocking' => 0,
                'minute' => '*/15',
                'hour' => '*',
                'day' => '*',
                'month' => '*',
                'dayofweek' => '*',
                'disabled' => 0,
        ],
];
