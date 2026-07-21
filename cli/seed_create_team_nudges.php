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
 * Seed create_team nudges for all eligible users in specific courses.
 *
 * Finds all users in small groups (<=6 members) in the given courses and
 * triggers the create_team nudge for them via the normal trigger check.
 *
 * Usage (from Moodle root):
 *   php blocks/nudger/cli/seed_create_team_nudges.php --courseids=915,757
 *   php blocks/nudger/cli/seed_create_team_nudges.php --courseids=915
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use block_nudger\trigger\group_member_added;

[$options, $unrecognized] = cli_get_params(
    ['courseids' => '915,757', 'help' => false],
    ['h' => 'help']
);

if ($options['help']) {
    echo "Seed create_team nudges for all eligible users in given courses.\n\n";
    echo "Usage:\n";
    echo "  php blocks/nudger/cli/seed_create_team_nudges.php --courseids=915,757\n\n";
    echo "Options:\n";
    echo "  --courseids=N,N   Comma-separated list of course IDs (default: 915,757)\n";
    echo "  -h, --help        Show this help\n";
    exit(0);
}

$courseids = array_map('intval', explode(',', $options['courseids']));

foreach ($courseids as $courseid) {
    echo "=== Course $courseid ===\n";

    // Get all groups in this course.
    $groups = $DB->get_records('groups', ['courseid' => $courseid], '', 'id, name');

    foreach ($groups as $group) {
        // Check if this is a small group (<=6 members).
        $membercount = $DB->count_records('groups_members', ['groupid' => $group->id]);
        if ($membercount > 6 || $membercount === 0) {
            echo "  Group {$group->name} (id={$group->id}): skipped ($membercount members)\n";
            continue;
        }

        echo "  Group {$group->name} (id={$group->id}): $membercount members\n";

        // Get all members of this group.
        $members = $DB->get_records('groups_members', ['groupid' => $group->id], '', 'userid');

        foreach ($members as $member) {
            $trigger = new group_member_added($group->id, $member->userid, $courseid);

            if (!$trigger->check()) {
                echo "    User {$member->userid}: skipped (check failed)\n";
                continue;
            }

            $nudgeid = $trigger->trigger_nudge();
            if ($nudgeid) {
                echo "    User {$member->userid}: nudge created (id=$nudgeid)\n";
            } else {
                echo "    User {$member->userid}: trigger_nudge returned false\n";
            }
        }
    }
}

echo "\nDone.\n";
