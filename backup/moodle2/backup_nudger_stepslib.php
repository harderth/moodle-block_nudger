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
 * Backup steps for the nudger block.
 *
 * @package     block_nudger
 * @category    backup
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Structure step that backs up the course-scoped plugin data.
 *
 * All plugin data belongs to users or groups, so it is only included when user data
 * is part of the backup. The data is stored once per course, on the first nudger
 * block instance of the course page.
 */
class backup_nudger_block_structure_step extends backup_block_structure_step {
    /**
     * Define the backup structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $nudger = new backup_nested_element('nudger', ['id'], null);

        $examsettings = new backup_nested_element('exam_settings');
        $examsetting = new backup_nested_element('exam_setting', ['id'], [
            'userid', 'exam_date', 'exam_type', 'usermodified', 'timecreated', 'timemodified',
        ]);

        $teamagreements = new backup_nested_element('team_agreements');
        $teamagreement = new backup_nested_element('team_agreement', ['id'], [
            'groupid', 'last_edited_by', 'notes', 'nextmeeting', 'status', 'usermodified',
            'timecreated', 'timemodified',
        ]);

        $nudges = new backup_nested_element('nudges');
        $nudge = new backup_nested_element('nudge', ['id'], [
            'userid', 'groupid', 'nudgetype', 'triggerinfo', 'dateexpires', 'state', 'usermodified',
            'timecreated', 'timemodified', 'checkeditems', 'referencetime', 'priority', 'queueposition',
        ]);

        $nudger->add_child($examsettings);
        $examsettings->add_child($examsetting);
        $nudger->add_child($teamagreements);
        $teamagreements->add_child($teamagreement);
        $nudger->add_child($nudges);
        $nudges->add_child($nudge);

        $nudger->set_source_array([(object)['id' => $this->task->get_blockid()]]);

        if ($this->get_setting_value('users') && $this->is_primary_course_instance()) {
            $courseparams = ['courseid' => backup::VAR_COURSEID];
            $examsetting->set_source_table('block_nudger_exam_settings', $courseparams, 'id ASC');
            $teamagreement->set_source_table('block_nudger_team_agreements', $courseparams, 'id ASC');
            $nudge->set_source_table('block_nudger_nudges', $courseparams, 'id ASC');
        }

        $examsetting->annotate_ids('user', 'userid');
        $examsetting->annotate_ids('user', 'usermodified');
        $teamagreement->annotate_ids('group', 'groupid');
        $teamagreement->annotate_ids('user', 'last_edited_by');
        $teamagreement->annotate_ids('user', 'usermodified');
        $nudge->annotate_ids('user', 'userid');
        $nudge->annotate_ids('group', 'groupid');
        $nudge->annotate_ids('user', 'usermodified');

        return $this->prepare_block_structure($nudger);
    }

    /**
     * Check whether this block is the first nudger block on the course page.
     *
     * The plugin data is course-wide, so it is written only once per course backup.
     *
     * @return bool
     */
    protected function is_primary_course_instance(): bool {
        global $DB;

        $coursecontext = context_course::instance($this->get_courseid());
        $firstid = $DB->get_field_sql(
            "SELECT MIN(id)
               FROM {block_instances}
              WHERE blockname = :blockname
                AND parentcontextid = :parentcontextid",
            [
                'blockname' => 'nudger',
                'parentcontextid' => $coursecontext->id,
            ]
        );

        return (int)$firstid === (int)$this->task->get_blockid();
    }
}
