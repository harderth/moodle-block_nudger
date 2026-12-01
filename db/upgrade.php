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
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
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

    if ($oldversion < 2026012200) {
        // Add priority and queueposition fields for nudge prioritization and queue management.
        $table = new xmldb_table('block_nudger_nudges');

        // Add priority field.
        $priority = new xmldb_field(
            'priority',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '50',
            'checkeditems'
        );
        if (!$dbman->field_exists($table, $priority)) {
            $dbman->add_field($table, $priority);
        }

        // Add queueposition field.
        $queuepos = new xmldb_field(
            'queueposition',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            null,
            null,
            null,
            'priority'
        );
        if (!$dbman->field_exists($table, $queuepos)) {
            $dbman->add_field($table, $queuepos);
        }

        // Set priorities for existing nudges based on nudgetype mapping.
        $prioritymap = [
            'welcome_back' => 30, // HIGH.
            'next_steps' => 30, // HIGH (can be CRITICAL with deadline < 3 days).
            'create_team' => 30, // HIGH.
            'group_activity_reminder' => 30, // HIGH.
            'exam_prep_activate' => 30, // HIGH.
            'exam_personal' => 30, // HIGH (can be CRITICAL at T-3).
            'exam_generic' => 30, // HIGH.
            'forum_stats' => 50, // NORMAL.
            'forum_activity' => 50, // NORMAL.
            'forum_reaction' => 50, // NORMAL.
            'early_questions' => 50, // NORMAL.
            'lecture_active' => 50, // NORMAL.
        ];

        foreach ($prioritymap as $type => $prio) {
            $DB->execute(
                "UPDATE {block_nudger_nudges}
                 SET priority = ?
                 WHERE " . $DB->sql_compare_text('nudgetype') . " = ?",
                [$prio, $type]
            );
        }

        // Set queueposition=0 for all existing nudges (displayed immediately, not queued).
        $DB->execute(
            "UPDATE {block_nudger_nudges}
             SET queueposition = 0
             WHERE state = ?",
            [1]  // STATE_ACTIVE.
        );

        // Add index for efficient priority-based queries.
        $index1 = new xmldb_index(
            'userid_courseid_state_priority',
            XMLDB_INDEX_NOTUNIQUE,
            ['userid', 'courseid', 'state', 'priority']
        );
        if (!$dbman->index_exists($table, $index1)) {
            $dbman->add_index($table, $index1);
        }

        // Note: userid_nudgetype_state index removed due to TEXT field length limitations.
        // The main index userid_courseid_state_priority covers most query patterns.

        // Nudger savepoint reached.
        upgrade_block_savepoint(true, 2026012200, 'nudger');
    }

    if ($oldversion < 2026012204) {
        // Migrate team_agreements table to per-user storage.
        $table = new xmldb_table('block_nudger_team_agreements');

        // Step 1: Drop the old UNIQUE key on groupid only.
        $oldkey = new xmldb_key('groupid', XMLDB_KEY_UNIQUE, ['groupid']);
        if ($dbman->find_key_name($table, $oldkey)) {
            $dbman->drop_key($table, $oldkey);
        }

        // Step 2: Add userid field if it doesn't exist.
        $useridfield = new xmldb_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0, 'id');
        if (!$dbman->field_exists($table, $useridfield)) {
            $dbman->add_field($table, $useridfield);
        }

        // Step 3: Migrate existing records - set userid from usermodified (the user who last saved it).
        $DB->execute(
            "UPDATE {block_nudger_team_agreements}
             SET userid = usermodified
             WHERE userid = 0 AND usermodified > 0"
        );

        // Step 4: Add new UNIQUE key on (userid, groupid).
        $newkey = new xmldb_key('userid_groupid', XMLDB_KEY_UNIQUE, ['userid', 'groupid']);
        if (!$dbman->find_key_name($table, $newkey)) {
            $dbman->add_key($table, $newkey);
        }

        // Step 5: Add foreign key for userid.
        $userkey = new xmldb_key('user', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        if (!$dbman->find_key_name($table, $userkey)) {
            $dbman->add_key($table, $userkey);
        }

        // Nudger savepoint reached.
        upgrade_block_savepoint(true, 2026012204, 'nudger');
    }

    if ($oldversion < 2026013000) {
        // Create block_nudger_visibility table for tracking when course modules become visible.
        $table = new xmldb_table('block_nudger_visibility');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('timevisible', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('cmid', XMLDB_KEY_UNIQUE, ['cmid']);
            $table->add_key('course', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);

            $dbman->create_table($table);
        }

        // Nudger savepoint reached.
        upgrade_block_savepoint(true, 2026013000, 'nudger');
    }

    if ($oldversion < 2026022500) {
        // Migrate team_agreements table from per-user to shared (per-group) model.
        $table = new xmldb_table('block_nudger_team_agreements');

        // Step 1: Rename goal → notes.
        $goalfield = new xmldb_field('goal', XMLDB_TYPE_TEXT);
        if ($dbman->field_exists($table, $goalfield)) {
            $dbman->rename_field($table, $goalfield, 'notes');
        }

        // Step 2: Drop responsibilities field.
        $respfield = new xmldb_field('responsibilities', XMLDB_TYPE_TEXT);
        if ($dbman->field_exists($table, $respfield)) {
            $dbman->drop_field($table, $respfield);
        }

        // Step 3: Drop UNIQUE(userid, groupid) key.
        $oldkey = new xmldb_key('userid_groupid', XMLDB_KEY_UNIQUE, ['userid', 'groupid']);
        if ($dbman->find_key_name($table, $oldkey)) {
            $dbman->drop_key($table, $oldkey);
        }

        // Step 4: Drop foreign key on userid.
        $userkey = new xmldb_key('user', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        if ($dbman->find_key_name($table, $userkey)) {
            $dbman->drop_key($table, $userkey);
        }

        // Step 5: Per group, keep only the most recent entry (deduplication).
        $sql = "DELETE FROM {block_nudger_team_agreements}
                WHERE id NOT IN (
                    SELECT keep_id FROM (
                        SELECT MAX(id) AS keep_id
                        FROM {block_nudger_team_agreements}
                        GROUP BY groupid
                    ) subquery
                )";
        $DB->execute($sql);

        // Step 6: Rename userid → last_edited_by.
        $useridfield = new xmldb_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, 0);
        if ($dbman->field_exists($table, $useridfield)) {
            $dbman->rename_field($table, $useridfield, 'last_edited_by');
        }

        // Step 7: Add new UNIQUE key on groupid only.
        $newkey = new xmldb_key('groupid_unique', XMLDB_KEY_UNIQUE, ['groupid']);
        if (!$dbman->find_key_name($table, $newkey)) {
            $dbman->add_key($table, $newkey);
        }

        // Step 8: Add foreign key for last_edited_by.
        $editedbykey = new xmldb_key('last_edited_by', XMLDB_KEY_FOREIGN, ['last_edited_by'], 'user', ['id']);
        if (!$dbman->find_key_name($table, $editedbykey)) {
            $dbman->add_key($table, $editedbykey);
        }

        // Nudger savepoint reached.
        upgrade_block_savepoint(true, 2026022500, 'nudger');
    }

    if ($oldversion < 2026072400) {
        // Add referencetime field to block_nudger_nudges table.
        $table = new xmldb_table('block_nudger_nudges');
        $field = new xmldb_field('referencetime', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'checkeditems');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Nudger savepoint reached.
        upgrade_block_savepoint(true, 2026072400, 'nudger');
    }

    return true;
}
