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
 * Migration script: deactivate create_team nudges for large groups and create new
 * nudges for the user's preferred small group.
 *
 * Background: Before the is_small_group check was introduced in group_member_added,
 * users could receive create_team nudges for large groups (> 6 members). Users who
 * are also enrolled in a small group will never receive a correct nudge via the
 * normal trigger flow, because the group_member_added event already fired in the past.
 *
 * This script:
 *   1. Finds all active create_team nudges where the group has > MAX_SMALL_GROUP members
 *   2. Sets those nudges to STATE_INACTIVE (preserves audit trail)
 *   3. For each affected user: creates a new nudge for their preferred small group
 *      (if eligible: small group exists, no nudge yet, no team agreement yet)
 *
 * Usage:
 *   php migrate_large_group_nudges.php --dry-run
 *   php migrate_large_group_nudges.php --execute
 *   php migrate_large_group_nudges.php --execute --userid=2
 *   php migrate_large_group_nudges.php --execute --courseid=3
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use block_nudger\local\group_resolver;
use block_nudger\nudge\create_team;
use block_nudger\trigger\group_member_added;

[$options, $unrecognized] = cli_get_params([
    'help'     => false,
    'dry-run'  => false,
    'execute'  => false,
    'userid'   => null,
    'courseid' => null,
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
Migration script: deactivate create_team nudges for large groups,
create new nudges for preferred small groups.

By default runs in dry-run mode (no changes). Use --execute to apply.

Options:
      --dry-run      Show what would happen without making changes (default)
      --execute      Actually perform the migration
  -u, --userid=N    Only migrate nudges for this specific user (optional)
  -c, --courseid=N  Only migrate nudges in this specific course (optional)
  -h, --help        Show this help

Examples:
  php migrate_large_group_nudges.php --dry-run
  php migrate_large_group_nudges.php --execute
  php migrate_large_group_nudges.php --execute --userid=2
  php migrate_large_group_nudges.php --execute --courseid=3

HELP;
    exit(0);
}

$dryrun = !$options['execute'];

if ($dryrun) {
    cli_writeln("=== DRY-RUN MODE – no changes will be made ===");
    cli_writeln("Run with --execute to apply the migration.");
    cli_writeln("");
} else {
    cli_writeln("=== EXECUTE MODE – changes will be written to the database ===");
    cli_writeln("");
}

// Find all active create_team nudges where the group has > MAX_SMALL_GROUP members.
$maxsmall = group_resolver::MAX_SMALL_GROUP;

$whereclauses = [
    $DB->sql_compare_text('n.nudgetype') . " = :nudgetype",
    "n.state = :state",
    "(SELECT COUNT(*) FROM {groups_members} gm WHERE gm.groupid = n.groupid) > :maxsmall",
];
$params = [
    'nudgetype' => 'create_team',
    'state'     => 1, // STATE_ACTIVE.
    'maxsmall'  => $maxsmall,
];

if (!empty($options['userid'])) {
    $whereclauses[] = "n.userid = :userid";
    $params['userid'] = (int)$options['userid'];
}
if (!empty($options['courseid'])) {
    $whereclauses[] = "n.courseid = :courseid";
    $params['courseid'] = (int)$options['courseid'];
}

$sql = "SELECT n.*
          FROM {block_nudger_nudges} n
         WHERE " . implode(" AND ", $whereclauses) . "
         ORDER BY n.userid ASC, n.id ASC";

$affectednudges = $DB->get_records_sql($sql, $params);
$count = count($affectednudges);

cli_writeln("Found $count active create_team nudge(s) for large groups (> $maxsmall members).");

if ($count === 0) {
    cli_writeln("Nothing to migrate. All done.");
    exit(0);
}

cli_writeln("");

$deactivated = 0;
$created     = 0;
$skipped     = 0;

foreach ($affectednudges as $nudgerecord) {
    $userid   = (int)$nudgerecord->userid;
    $courseid = (int)$nudgerecord->courseid;
    $groupid  = (int)$nudgerecord->groupid;

    $membercount = (int)$DB->count_records('groups_members', ['groupid' => $groupid]);
    $groupname   = $DB->get_field('groups', 'name', ['id' => $groupid]) ?: "group $groupid";

    cli_writeln("User $userid: nudge #{$nudgerecord->id} → '$groupname' ($membercount members, LARGE)");

    // Step A: Deactivate the large-group nudge (STATE_INACTIVE = 0).
    if (!$dryrun) {
        $DB->set_field('block_nudger_nudges', 'state', 0, ['id' => $nudgerecord->id]);
        $DB->set_field('block_nudger_nudges', 'timemodified', time(), ['id' => $nudgerecord->id]);
    }
    $deactivated++;
    $prefix = $dryrun ? '  [DRY] Would deactivate' : '  Deactivated';
    cli_writeln("$prefix nudge #{$nudgerecord->id} (large group '$groupname')");

    // Step B: Find preferred small group for this user in this course.
    $preferredgroupid = group_resolver::get_preferred_small_group_id($courseid, $userid);
    if (!$preferredgroupid) {
        cli_writeln("  → No eligible small group for user $userid in course $courseid. No new nudge.");
        $skipped++;
        cli_writeln("");
        continue;
    }

    // Step C: Skip if create_team nudge already exists for this user + small group.
    $existssql = "SELECT 1
                    FROM {block_nudger_nudges}
                   WHERE userid = :userid
                     AND groupid = :groupid
                     AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
    if (
        $DB->record_exists_sql($existssql, [
        'userid'    => $userid,
        'groupid'   => $preferredgroupid,
        'nudgetype' => 'create_team',
        ])
    ) {
        cli_writeln("  → Nudge for small group $preferredgroupid already exists. No duplicate created.");
        $skipped++;
        cli_writeln("");
        continue;
    }

    // Step D: Skip if a team agreement already exists for the small group.
    if ($DB->record_exists('block_nudger_team_agreements', ['groupid' => $preferredgroupid])) {
        cli_writeln("  → Team agreement already exists for small group $preferredgroupid. No new nudge needed.");
        $skipped++;
        cli_writeln("");
        continue;
    }

    // Step E: Create new nudge for the preferred small group.
    $smallgroupname = $DB->get_field('groups', 'name', ['id' => $preferredgroupid]) ?: "group $preferredgroupid";
    $smallmembercount = (int)$DB->count_records('groups_members', ['groupid' => $preferredgroupid]);

    if (!$dryrun) {
        // Set $USER context – required by create_team::from_trigger() which reads $USER->id.
        $USER = get_complete_user_data('id', $userid);
        $trigger = new group_member_added($preferredgroupid, $userid, $courseid);
        $newid = create_team::from_trigger($trigger)->write_to_db();
        cli_writeln("  → Created new nudge #$newid for small group $preferredgroupid " .
            "('$smallgroupname', $smallmembercount members)");
    } else {
        cli_writeln("  → [DRY] Would create nudge for small group $preferredgroupid " .
            "('$smallgroupname', $smallmembercount members)");
    }
    $created++;
    cli_writeln("");
}

cli_writeln("=== Migration " . ($dryrun ? "preview" : "complete") . " ===");
cli_writeln("  Nudges deactivated : $deactivated");
cli_writeln("  New nudges created : $created");
cli_writeln("  Skipped            : $skipped  (no small group / nudge exists / agreement exists)");

if ($dryrun) {
    cli_writeln("");
    cli_writeln("Run with --execute to apply these changes.");
}
