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
 * block_nudger data generator class.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_nudger_generator extends testing_block_generator {
    /**
     * Create a nudge record.
     *
     * @param array $data Nudge data
     * @return stdClass The created nudge record
     */
    public function create_nudge(array $data): stdClass {
        global $DB;

        $now = time();
        $defaults = [
            'state' => \block_nudger\nudge\nudge::STATE_ACTIVE,
            'triggerinfo' => 'behat_generator',
            'timecreated' => $now,
            'timemodified' => $now,
        ];

        $data = array_merge($defaults, $data);

        // Set usermodified if not provided.
        if (!isset($data['usermodified'])) {
            $data['usermodified'] = $data['userid'];
        }

        $id = $DB->insert_record('block_nudger_nudges', $data);
        return $DB->get_record('block_nudger_nudges', ['id' => $id]);
    }

    /**
     * Create exam settings record.
     *
     * @param array $data Exam settings data
     * @return stdClass The created exam settings record
     */
    public function create_exam_settings(array $data): stdClass {
        global $DB;

        $now = time();
        $defaults = [
            'exam_type' => 'klausur',
            'timecreated' => $now,
            'timemodified' => $now,
        ];

        $data = array_merge($defaults, $data);

        // Set usermodified if not provided.
        if (!isset($data['usermodified'])) {
            $data['usermodified'] = $data['userid'];
        }

        $id = $DB->insert_record('block_nudger_exam_settings', $data);
        return $DB->get_record('block_nudger_exam_settings', ['id' => $id]);
    }
}
