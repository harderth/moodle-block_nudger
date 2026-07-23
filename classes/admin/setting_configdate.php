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
 * Admin setting rendering a native HTML5 date picker.
 *
 * @package     block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger\admin;

use admin_setting;

/**
 * A configurable date setting backed by an HTML5 `<input type="date">`.
 *
 * Moodle 4.1 does not ship a native admin date picker (admin_setting_configdate
 * was only introduced in 4.4), so this provides a real browser calendar picker
 * that is compatible with the plugin's minimum supported version. The value is
 * stored as an ISO date string (YYYY-MM-DD), or an empty string when unset.
 */
class setting_configdate extends admin_setting {
    /**
     * Return the current setting value.
     *
     * @return string The stored date (YYYY-MM-DD) or the empty string.
     */
    public function get_setting() {
        return $this->config_read($this->name);
    }

    /**
     * Store a submitted value.
     *
     * Accepts an empty value (setting is optional / "not configured") and any
     * valid YYYY-MM-DD date. Anything else is rejected with an error message.
     *
     * @param string $data The submitted date string.
     * @return string Empty string on success, or a localised error message.
     */
    public function write_setting($data) {
        $data = trim((string) $data);

        if ($data === '') {
            // Allow clearing the setting; empty means "not configured".
            return $this->config_write($this->name, '') ? '' : get_string('errorsetting', 'admin');
        }

        if (!self::is_valid_date($data)) {
            return get_string('semesterstart_invalid', 'block_nudger');
        }

        return $this->config_write($this->name, $data) ? '' : get_string('errorsetting', 'admin');
    }

    /**
     * Validate that a string is a real calendar date in YYYY-MM-DD format.
     *
     * @param string $data The candidate date string.
     * @return bool True if the string is a valid YYYY-MM-DD date.
     */
    public static function is_valid_date(string $data): bool {
        $date = \DateTime::createFromFormat('Y-m-d', $data);
        // The createFromFormat call is lenient (e.g. accepts 2026-02-31 and rolls
        // it over), so round-trip the parsed date to reject non-existent dates.
        return $date !== false && $date->format('Y-m-d') === $data;
    }

    /**
     * Build the HTML for the setting on the admin page.
     *
     * @param string $data The current value.
     * @param string $query Search query for highlighting (unused).
     * @return string The rendered setting row.
     */
    public function output_html($data, $query = '') {
        $default = $this->get_defaultsetting();

        $inputid = $this->get_id();
        $inputname = $this->get_full_name();
        $value = s($data);

        $input = \html_writer::empty_tag('input', [
            'type' => 'date',
            'id' => $inputid,
            'name' => $inputname,
            'value' => $value,
            'class' => 'form-control',
        ]);

        $element = \html_writer::div($input, 'form-text defaultsnext');

        return format_admin_setting(
            $this,
            $this->visiblename,
            $element,
            $this->description,
            true,
            '',
            $default,
            $query
        );
    }
}
