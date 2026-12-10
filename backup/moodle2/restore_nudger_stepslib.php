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
 * Restore steps for the nudger block.
 *
 * @package     block_nudger
 * @category    backup
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Structure step that restores the course-scoped plugin data.
 *
 * Records are only restored when their user or group exists in the target course.
 * Nudges are restored as inactive, because their content refers to items of the
 * original course.
 */
class restore_nudger_block_structure_step extends restore_structure_step {
    /**
     * Define the restore structure.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [];
        $paths[] = new restore_path_element('nudger', '/block/nudger');

        if ($this->get_setting_value('users')) {
            $paths[] = new restore_path_element('nudger_exam_setting', '/block/nudger/exam_settings/exam_setting');
            $paths[] = new restore_path_element('nudger_team_agreement', '/block/nudger/team_agreements/team_agreement');
            $paths[] = new restore_path_element('nudger_nudge', '/block/nudger/nudges/nudge');
        }

        return $paths;
    }

    /**
     * Process the block root element.
     *
     * @param array $data
     */
    public function process_nudger($data) {
    }

    /**
     * Restore an exam settings record.
     *
     * @param array $data
     */
    public function process_nudger_exam_setting($data) {
        global $DB;

        if (!$this->task->get_blockid()) {
            return;
        }

        $data = (object)$data;
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid) {
            return;
        }

        $courseid = $this->get_courseid();
        if ($DB->record_exists('block_nudger_exam_settings', ['userid' => $userid, 'courseid' => $courseid])) {
            return;
        }

        $data->userid = $userid;
        $data->courseid = $courseid;
        $data->usermodified = $this->get_mappingid('user', $data->usermodified, 0);

        $DB->insert_record('block_nudger_exam_settings', $data);
    }

    /**
     * Restore a team agreement record.
     *
     * @param array $data
     */
    public function process_nudger_team_agreement($data) {
        global $DB;

        if (!$this->task->get_blockid()) {
            return;
        }

        $data = (object)$data;
        $groupid = $this->get_mappingid('group', $data->groupid);
        if (!$groupid || $DB->record_exists('block_nudger_team_agreements', ['groupid' => $groupid])) {
            return;
        }

        $data->groupid = $groupid;
        $data->courseid = $this->get_courseid();
        $data->last_edited_by = $this->get_mappingid('user', $data->last_edited_by, 0);
        $data->usermodified = $this->get_mappingid('user', $data->usermodified, 0);

        $DB->insert_record('block_nudger_team_agreements', $data);
    }

    /**
     * Restore a nudge record as inactive.
     *
     * @param array $data
     */
    public function process_nudger_nudge($data) {
        global $DB;

        if (!$this->task->get_blockid()) {
            return;
        }

        $data = (object)$data;
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid) {
            return;
        }

        $data->userid = $userid;
        $data->courseid = $this->get_courseid();
        $data->groupid = !empty($data->groupid) ? ($this->get_mappingid('group', $data->groupid) ?: null) : null;
        $data->usermodified = $this->get_mappingid('user', $data->usermodified, 0);
        $data->state = \block_nudger\nudge\nudge::STATE_INACTIVE;
        $data->queueposition = null;

        $DB->insert_record('block_nudger_nudges', $data);
    }
}
