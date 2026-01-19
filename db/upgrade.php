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
 * Plugin upgrade steps are defined here.
 *
 * @package     block_nudger
 * @category    upgrade
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute block_nudger upgrade from the given old version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_block_nudger_upgrade($oldversion) {
    global $CFG, $DB;

    $dbman = $DB->get_manager();

    // For further information please read {@link https://docs.moodle.org/dev/Upgrade_API}.
    //
    // You will also have to create the db/install.xml file by using the XMLDB Editor.
    // Documentation for the XMLDB Editor can be found at {@link https://docs.moodle.org/dev/XMLDB_editor}.

    if ($oldversion < 2026010501) {
        // Add checkeditems field to block_nudger_nudges table.
        $table = new xmldb_table('block_nudger_nudges');
        $field = new xmldb_field('checkeditems', XMLDB_TYPE_TEXT, null, null, false, null, null, 'timemodified');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Nudger savepoint reached.
        upgrade_block_savepoint(true, 2026010501, 'nudger');
    }

    if ($oldversion < 2026010502) {
        // Add groupid field to block_nudger_nudges table.
        $table = new xmldb_table('block_nudger_nudges');
        $field = new xmldb_field('groupid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'courseid');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Create block_nudger_team_agreements table.
        $table = new xmldb_table('block_nudger_team_agreements');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('goal', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('responsibilities', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('nextmeeting', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'saved');
            $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);

            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('groupid', XMLDB_KEY_UNIQUE, ['groupid']);
            $table->add_key('group', XMLDB_KEY_FOREIGN, ['groupid'], 'groups', ['id']);
            $table->add_key('course', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
            $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

            $dbman->create_table($table);
        }

        // Nudger savepoint reached.
        upgrade_block_savepoint(true, 2026010502, 'nudger');
    }

    if ($oldversion < 2026010600) {
        // Register updated external functions.
        require_once($CFG->libdir . '/externallib.php');
        external_update_descriptions('block_nudger');

        // Nudger savepoint reached.
        upgrade_block_savepoint(true, 2026010600, 'nudger');
    }

    if ($oldversion < 2026010702) {
        // Create block_nudger_exam_settings table.
        $table = new xmldb_table('block_nudger_exam_settings');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('exam_date', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
            $table->add_field('exam_type', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);

            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('user_course', XMLDB_KEY_UNIQUE, ['userid', 'courseid']);
            $table->add_key('user', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_key('course', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
            $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

            $dbman->create_table($table);
        }

        // Nudger savepoint reached.
        upgrade_block_savepoint(true, 2026010702, 'nudger');
    }

    return true;
}
