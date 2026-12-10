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
 * Restore task for the nudger block.
 *
 * @package     block_nudger
 * @category    backup
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/blocks/nudger/backup/moodle2/restore_nudger_stepslib.php');

/**
 * Restore task for the nudger block.
 *
 * Restores the course-scoped plugin data (exam settings, team agreements and nudges)
 * into the target course.
 */
class restore_nudger_block_task extends restore_block_task {
    /**
     * Define block specific settings (none).
     */
    protected function define_my_settings() {
    }

    /**
     * Define the restore steps of this block.
     */
    protected function define_my_steps() {
        $this->add_step(new restore_nudger_block_structure_step('nudger_structure', 'nudger.xml'));
    }

    /**
     * Get the file areas used by this block.
     *
     * @return array
     */
    public function get_fileareas() {
        return [];
    }

    /**
     * Get the configdata attributes that need decoding.
     *
     * @return array
     */
    public function get_configdata_encoded_attributes() {
        return [];
    }

    /**
     * Define the contents that need link decoding.
     *
     * @return array
     */
    public static function define_decode_contents() {
        return [];
    }

    /**
     * Define the link decoding rules.
     *
     * @return array
     */
    public static function define_decode_rules() {
        return [];
    }
}
