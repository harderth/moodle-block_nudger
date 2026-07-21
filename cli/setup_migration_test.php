<?php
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
 * Test setup script: creates a "before migration" state for large-group nudge migration.
 *
 * Creates a large group (7 members) with an existing create_team nudge and
 * a small group (3 members) with no nudge – simulating the pre-migration DB state
 * where the old code created nudges for large groups before the is_small_group check existed.
 *
 * Usage:
 *   php setup_migration_test.php
 *   php setup_migration_test.php --userid=2 --courseid=3
 *   php setup_migration_test.php --cleanup --userid=2 --courseid=3
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params([
    'help'     => false,
    'userid'   => 2,
    'courseid' => 3,
    'cleanup'  => false,
], [
    'h' => 'help',
    'u' => 'userid',
    'c' => 'courseid',
]);

if ($unrecognized) {
    cli_error("Unrecognized options:\n  " . implode("\n  ", $unrecognized));
}

if ($options['help']) {
    echo <<<HELP
Test setup script: creates a pre-migration state for large-group nudge migration.

Creates a large group (7 members) with an old create_team nudge and a small group
(3 members) without a nudge – simulating users who got nudges for large groups
before the is_small_group check was introduced.

Options:
  -u, --userid=N     Target user ID (default: 2)
  -c, --courseid=N   Course ID (default: 3)
      --cleanup      Remove test groups and nudges created by this script
  -h, --help         Show this help

HELP;
    exit(0);
}

$userid   = (int)$options['userid'];
$courseid = (int)$options['courseid'];

// Validate user and course exist.
$user = $DB->get_record('user', ['id' => $userid], '*', IGNORE_MISSING);
if (!$user) {
    cli_error("User with ID $userid does not exist.");
}
$course = $DB->get_record('course', ['id' => $courseid], '*', IGNORE_MISSING);
if (!$course) {
    cli_error("Course with ID $courseid does not exist.");
}

// Cleanup mode: remove previously created test groups and nudges.
if ($options['cleanup']) {
    cli_writeln("Cleaning up test data for user $userid in course $courseid...");
    $testgroupnames = ['[TEST] Praktikumsgruppe (groß)', '[TEST] Gruppenarbeit (klein)'];
    foreach ($testgroupnames as $name) {
        $group = $DB->get_record('groups', ['courseid' => $courseid, 'name' => $name], 'id', IGNORE_MISSING);
        if ($group) {
            // Remove nudges for this group.
            $deleted = $DB->count_records('block_nudger_nudges', ['groupid' => $group->id]);
            $DB->delete_records('block_nudger_nudges', ['groupid' => $group->id]);
            $DB->delete_records('groups_members', ['groupid' => $group->id]);
            $DB->delete_records('groups', ['id' => $group->id]);
            cli_writeln("  Deleted group '$name' (id={$group->id}) and $deleted associated nudge(s).");
        } else {
            cli_writeln("  Group '$name' not found, skipping.");
        }
    }
    // Remove dummy users created by this script.
    $dummyusers = $DB->get_records_sql(
        "SELECT id FROM {user} WHERE username LIKE :pattern",
        ['pattern' => 'nudger_test_dummy_%']
    );
    foreach ($dummyusers as $du) {
        $DB->delete_records('user_enrolments', ['userid' => $du->id]);
        $DB->delete_records('user', ['id' => $du->id]);
    }
    if ($dummyusers) {
        cli_writeln("  Removed " . count($dummyusers) . " dummy user(s).");
    }
    cli_writeln("Cleanup complete.");
    exit(0);
}

/**
 * Create a dummy user and enrol them in the course. Returns the new user ID.
 *
 * @param int $courseid
 * @param int $index Unique index to differentiate usernames
 * @return int
 */
function create_dummy_user(int $courseid, int $index): int {
    global $DB, $CFG;
    require_once($CFG->dirroot . '/user/lib.php');

    $username = "nudger_test_dummy_{$index}_" . time();
    $user = new stdClass();
    $user->username    = $username;
    $user->password    = hash_internal_user_password('Test1234!');
    $user->firstname   = 'Dummy';
    $user->lastname    = "User$index";
    $user->email       = "$username@example.com";
    $user->confirmed   = 1;
    $user->mnethostid  = 1;
    $user->auth        = 'manual';
    $user->timecreated = time();
    $newuserid = $DB->insert_record('user', $user);

    // Enrol in course via manual enrolment plugin.
    $enrol = enrol_get_plugin('manual');
    $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', IGNORE_MISSING);
    if ($enrol && $instance) {
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], 'id', MUST_EXIST);
        $enrol->enrol_user($instance, $newuserid, $studentrole->id);
    }

    return $newuserid;
}

/**
 * Create a Moodle group in a course and add the given user IDs as members.
 *
 * @param int $courseid
 * @param string $name Group name
 * @param int[] $userids
 * @return int New group ID
 */
function create_group_with_members(int $courseid, string $name, array $userids): int {
    global $DB;

    $group = new stdClass();
    $group->courseid     = $courseid;
    $group->name         = $name;
    $group->timecreated  = time();
    $group->timemodified = time();
    $groupid = $DB->insert_record('groups', $group);

    foreach ($userids as $uid) {
        $member = new stdClass();
        $member->groupid   = $groupid;
        $member->userid    = $uid;
        $member->timeadded = time();
        $DB->insert_record('groups_members', $member);
    }

    return $groupid;
}

cli_writeln("Setting up migration test scenario...");
cli_writeln("  User: $userid | Course: $courseid");
cli_writeln("");

// Create 8 dummy users: 6 extras for large group, 2 extras for small group.
cli_writeln("  Creating 8 dummy users...");
$dummyids = [];
for ($i = 1; $i <= 8; $i++) {
    $dummyids[] = create_dummy_user($courseid, $i);
}
cli_writeln("  Done.");
cli_writeln("");

// Large group: target user + 6 dummies = 7 members (> MAX_SMALL_GROUP of 6).
$largemembers = array_merge([$userid], array_slice($dummyids, 0, 6));
$largegroupid = create_group_with_members($courseid, '[TEST] Praktikumsgruppe (groß)', $largemembers);
cli_writeln("  Created large group '[TEST] Praktikumsgruppe (groß)'");
cli_writeln("    id=$largegroupid | members=" . count($largemembers) . " (> 6 = LARGE)");

// Insert old create_team nudge directly in DB – simulates old code without is_small_group check.
$now = time();
$nudge = new stdClass();
$nudge->userid        = $userid;
$nudge->courseid      = $courseid;
$nudge->groupid       = $largegroupid;
$nudge->nudgetype     = 'create_team';
$nudge->triggerinfo   = 'group_member_added';
$nudge->dateexpires   = null;
$nudge->state         = 1; // STATE_ACTIVE.
$nudge->usermodified  = $userid;
$nudge->timecreated   = $now - (8 * DAYSECS); // Simulates an 8-day-old nudge.
$nudge->timemodified  = $now - (8 * DAYSECS);
$nudge->priority      = 30; // PRIORITY_HIGH.
$nudge->queueposition = 0;
$nudgeid = $DB->insert_record('block_nudger_nudges', $nudge);
cli_writeln("  Inserted old create_team nudge (id=$nudgeid) for large group → STATE_ACTIVE");
cli_writeln("");

// Small group: target user + 2 dummies = 3 members (<= MAX_SMALL_GROUP of 6).
$smallmembers = array_merge([$userid], array_slice($dummyids, 6, 2));
$smallgroupid = create_group_with_members($courseid, '[TEST] Gruppenarbeit (klein)', $smallmembers);
cli_writeln("  Created small group '[TEST] Gruppenarbeit (klein)'");
cli_writeln("    id=$smallgroupid | members=" . count($smallmembers) . " (<= 6 = SMALL)");
cli_writeln("  No nudge created for small group  ← this is the problem state");
cli_writeln("");

cli_writeln("=== Setup complete ===");
cli_writeln("");
cli_writeln("Current state:");
cli_writeln("  User $userid has a create_team nudge for LARGE group $largegroupid");
cli_writeln("  User $userid is in SMALL group $smallgroupid but has NO nudge for it");
cli_writeln("");
cli_writeln("What to do next:");
cli_writeln("  1. Open Moodle in browser as user $userid in course $courseid");
cli_writeln("     → You should see the create_team nudge for the LARGE group");
cli_writeln("");
cli_writeln("  2. Dry-run the migration script:");
cli_writeln("     php migrate_large_group_nudges.php --dry-run --userid=$userid");
cli_writeln("");
cli_writeln("  3. Execute the migration:");
cli_writeln("     php migrate_large_group_nudges.php --execute --userid=$userid");
cli_writeln("");
cli_writeln("  4. Reload browser → you should now see the nudge for the SMALL group");
cli_writeln("");
cli_writeln("  5. Cleanup when done:");
cli_writeln("     php setup_migration_test.php --cleanup --userid=$userid --courseid=$courseid");
