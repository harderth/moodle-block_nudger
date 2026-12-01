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
 * Plugin administration pages are defined here.
 *
 * @package     block_nudger
 * @category    admin
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    // Semester start date. Rendered as a native HTML5 date picker.
    // Default is intentionally empty: an empty value means "not configured",
    // which suppresses all time-based nudges and triggers the admin warning.
    $settings->add(new \block_nudger\admin\setting_configdate(
        'block_nudger/semesterstart',
        get_string('semesterstart', 'block_nudger'),
        get_string('semesterstart_desc', 'block_nudger'),
        ''
    ));

    // Semester length in weeks. Caps the semester-week calculation and drives
    // the progress indicator. Value is sanitised (>0, fallback 15) in code.
    $settings->add(new admin_setting_configtext(
        'block_nudger/semesterweeks',
        get_string('semesterweeks', 'block_nudger'),
        get_string('semesterweeks_desc', 'block_nudger'),
        15,
        PARAM_INT
    ));
}
