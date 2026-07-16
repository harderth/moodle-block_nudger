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
 * Unified CLI script to trigger any nudge type for testing and development.
 *
 * This script consolidates all trigger/testing functionality into a single tool.
 * It can trigger any of the 13 nudge types via their trigger classes, with support
 * for batch mode, cleanup, test data generation, and comprehensive state inspection.
 *
 * Usage:
 *   php trigger_nudge.php --type=early_questions --userid=2 --courseid=3
 *   php trigger_nudge.php --type=next_steps -u 2 -c 3 --setup
 *   php trigger_nudge.php --all --userid=2 --courseid=3
 *   php trigger_nudge.php --list
 *   php trigger_nudge.php --info --userid=2
 *   php trigger_nudge.php --cleanup --type=welcome_back --userid=2 --force
 *
 * Options:
 *   -t, --type=NAME      Nudge type to trigger (use --list to see all)
 *   -u, --userid=N       Target user ID (required for most operations)
 *   -c, --courseid=N     Course ID (required for most nudge types)
 *   -g, --groupid=N      Group ID (required for group nudges)
 *       --all            Batch mode: try all applicable nudge types
 *   -f, --force          Force trigger (bypass check() validation)
 *       --cleanup        Delete existing nudges matching criteria
 *       --cleanup-before Delete existing nudges before triggering
 *       --cleanup-all    Delete ALL nudges for user/course
 *   -i, --info           Show current nudge state without triggering
 *   -s, --status         Show priority & queue status
 *   -l, --list           List all available nudge types
 *   -v, --verbose        Show detailed debug information
 *   -h, --help           Show this help
 *
 * Test Data Generation:
 *       --setup          Generate test data before triggering
 *       --setup-only     Generate test data without triggering
 *       --create-user    Create test user if userid=0 or missing
 *       --create-course  Create test course if courseid=0 or missing
 *       --create-group   Create test group if groupid=0 or missing
 *       --create-all     Create all missing entities
 *
 * Examples:
 *   # List all nudge types
 *   php trigger_nudge.php --list
 *
 *   # Trigger a specific nudge
 *   php trigger_nudge.php --type=early_questions --userid=2 --courseid=3
 *
 *   # Generate test data and trigger naturally
 *   php trigger_nudge.php --type=next_steps -u 2 -c 3 --setup
 *
 *   # Force trigger (bypass validation)
 *   php trigger_nudge.php --type=exam_prep_activate -u 2 -c 3 -f
 *
 *   # Full test setup with entity creation
 *   php trigger_nudge.php --type=next_steps --create-all --setup
 *
 *   # Batch mode: try all nudges
 *   php trigger_nudge.php --all --userid=2 --courseid=3
 *
 *   # Show nudge state for a user
 *   php trigger_nudge.php --info --userid=2
 *
 *   # Cleanup nudges
 *   php trigger_nudge.php --cleanup --type=welcome_back --courseid=3 --force
 *
 *   # Group nudge with setup
 *   php trigger_nudge.php --type=create_team -u 2 -c 3 -g 5 --setup
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

/**
 * Maps nudge types to their trigger configuration.
 *
 * Each entry defines:
 * - trigger_class: Fully qualified trigger class name
 * - nudge_class: Fully qualified nudge class name
 * - params: Array of constructor parameter names in order
 * - special_handling: Optional function name for custom instantiation
 * - description: Human-readable description
 */
const NUDGE_TYPE_MAP = [
    'welcome_back' => [
        'trigger_class' => \block_nudger\trigger\user_inactivity::class,
        'nudge_class' => \block_nudger\nudge\welcome_back::class,
        'params' => ['courseid', 'userid'],
        'special_handling' => 'create_welcome_back_trigger',
        'description' => 'Welcome back nudge showing new materials and forum posts (>5 days inactivity)',
    ],
    'next_steps' => [
        'trigger_class' => \block_nudger\trigger\user_inactivity::class,
        'nudge_class' => \block_nudger\nudge\next_steps::class,
        'params' => ['courseid', 'userid'],
        'special_handling' => 'create_next_steps_trigger',
        'description' => 'Next steps guidance with semester progress and assignments (>10 days inactivity)',
    ],
    'early_questions' => [
        'trigger_class' => \block_nudger\trigger\early_questions::class,
        'nudge_class' => \block_nudger\nudge\early_questions::class,
        'params' => ['courseid', 'userid'],
        'description' => 'Encourages asking questions early (semester weeks 4 and 9)',
    ],
    'exam_prep_activate' => [
        'trigger_class' => \block_nudger\trigger\exam_prep_activate::class,
        'nudge_class' => \block_nudger\nudge\exam_prep_activate::class,
        'params' => ['courseid', 'userid'],
        'description' => 'Invitation to activate exam preparation features',
    ],
    'exam_personal' => [
        'trigger_class' => \block_nudger\trigger\exam_personal::class,
        'nudge_class' => \block_nudger\nudge\exam_personal::class,
        'params' => ['courseid', 'userid'],
        'description' => 'Personalized exam preparation (T-14 and T-3 milestones)',
    ],
    'exam_generic' => [
        'trigger_class' => \block_nudger\trigger\exam_generic::class,
        'nudge_class' => \block_nudger\nudge\exam_generic::class,
        'params' => ['courseid', 'userid'],
        'description' => 'Generic exam preparation (fallback from week 12+)',
    ],
    'forum_stats' => [
        'trigger_class' => \block_nudger\trigger\forum_stats::class,
        'nudge_class' => \block_nudger\nudge\forum_stats::class,
        'params' => ['courseid', 'userid'],
        'description' => 'Aggregated forum activity statistics (7-day window)',
    ],
    'forum_activity' => [
        'trigger_class' => \block_nudger\trigger\forum_activity::class,
        'nudge_class' => \block_nudger\nudge\forum_activity::class,
        'params' => ['courseid', 'userid'],
        'description' => 'Motivates forum engagement after silent reading',
    ],
    'forum_reaction' => [
        'trigger_class' => \block_nudger\trigger\forum_reaction::class,
        'nudge_class' => \block_nudger\nudge\forum_reaction::class,
        'params' => ['courseid', 'userid'],
        'special_handling' => 'create_forum_reaction_trigger',
        'description' => 'Encourages responding to repeatedly viewed discussions',
    ],
    'lecture_active' => [
        'trigger_class' => \block_nudger\trigger\lecture_active::class,
        'nudge_class' => \block_nudger\nudge\lecture_active::class,
        'params' => ['courseid', 'userid', 'postdata'],
        'special_handling' => 'create_lecture_active_trigger',
        'description' => 'Notifies when teacher is active in forum (24h expiry)',
    ],
    'create_team' => [
        'trigger_class' => \block_nudger\trigger\group_member_added::class,
        'nudge_class' => \block_nudger\nudge\create_team::class,
        'params' => ['groupid', 'userid', 'courseid'],
        'description' => 'Prompts creation of team agreement after group formation',
    ],
    'group_activity_reminder' => [
        'trigger_class' => \block_nudger\trigger\group_inactivity::class,
        'nudge_class' => \block_nudger\nudge\group_activity_reminder::class,
        'params' => ['groupid', 'userid', 'courseid'],
        'description' => 'Reminds group members about inactivity (7+ days)',
    ],
];

[$options, $unrecognized] = cli_get_params([
    'help' => false,
    'type' => null,
    'userid' => null,
    'courseid' => null,
    'groupid' => null,
    'all' => false,
    'force' => false,
    'cleanup' => false,
    'cleanup-before' => false,
    'cleanup-all' => false,
    'info' => false,
    'list' => false,
    'verbose' => false,
    'status' => false,
    'days' => 3,
    'quiz' => false,
    'setup' => false,
    'setup-only' => false,
    'create-user' => false,
    'create-course' => false,
    'create-group' => false,
    'create-all' => false,
], [
    'h' => 'help',
    't' => 'type',
    'u' => 'userid',
    'c' => 'courseid',
    'g' => 'groupid',
    'f' => 'force',
    'i' => 'info',
    'l' => 'list',
    'v' => 'verbose',
    's' => 'status',
]);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error("Unrecognized options:\n  $unrecognized");
}


/**
 * Validates that a user exists and returns the user record.
 *
 * @param int $userid User ID to validate
 * @return stdClass User record
 */
function validate_user(int $userid): stdClass {
    global $DB;
    $user = $DB->get_record('user', ['id' => $userid], '*', IGNORE_MISSING);
    if (!$user) {
        cli_error("User with ID $userid does not exist.");
    }
    return $user;
}

/**
 * Validates that a course exists and returns the course record.
 *
 * @param int $courseid Course ID to validate
 * @return stdClass Course record
 */
function validate_course(int $courseid): stdClass {
    global $DB;
    $course = $DB->get_record('course', ['id' => $courseid], '*', IGNORE_MISSING);
    if (!$course) {
        cli_error("Course with ID $courseid does not exist.");
    }
    return $course;
}

/**
 * Validates that a group exists and returns the group record.
 *
 * @param int $groupid Group ID to validate
 * @return stdClass Group record
 */
function validate_group(int $groupid): stdClass {
    global $DB;
    $group = $DB->get_record('groups', ['id' => $groupid], '*', IGNORE_MISSING);
    if (!$group) {
        cli_error("Group with ID $groupid does not exist.");
    }
    return $group;
}

/**
 * Sets the global $USER context for frequency checks.
 * Required for nudge is_cancelled() methods.
 *
 * @param int $userid User ID to set as context
 * @return void
 */
function set_user_context(int $userid): void {
    global $USER;
    $USER = get_complete_user_data('id', $userid);
    if (!$USER) {
        cli_error("Could not load complete user data for user ID $userid.");
    }
}

/**
 * Resolves constructor parameters for a trigger based on CLI options.
 *
 * @param string $type Nudge type key
 * @param array $config Configuration array from NUDGE_TYPE_MAP
 * @param array $options CLI options
 * @return array Ordered array of constructor parameters
 *
 */
function resolve_trigger_params(string $type, array $config, array $options): array {
    $params = [];

    foreach ($config['params'] as $param) {
        switch ($param) {
            case 'userid':
                if (empty($options['userid'])) {
                    cli_error("--userid is required for $type");
                }
                $params[] = (int)$options['userid'];
                break;

            case 'courseid':
                if (empty($options['courseid'])) {
                    cli_error("--courseid is required for $type");
                }
                $params[] = (int)$options['courseid'];
                break;

            case 'groupid':
                if (empty($options['groupid'])) {
                    cli_error("--groupid is required for $type");
                }
                $params[] = (int)$options['groupid'];
                break;

            case 'interval':
                // Special handling for old_login DateInterval.
                // This will be handled by special_handling function.
                break;

            case 'postdata':
                // Special handling for lecture_active.
                // This will be handled by special_handling function.
                break;

            default:
                cli_error("Unknown parameter type: $param");
        }
    }

    return $params;
}

/**
 * Instantiates a trigger object based on type and options.
 *
 * @param string $type Nudge type key
 * @param array $config Configuration array from NUDGE_TYPE_MAP
 * @param array $options CLI options
 * @return \block_nudger\trigger\trigger Trigger instance
 */
function instantiate_trigger(string $type, array $config, array $options): \block_nudger\trigger\trigger {
    // Check for special handling.
    if (isset($config['special_handling'])) {
        $handler = $config['special_handling'];
        return $handler($options);
    }

    // Standard instantiation.
    $params = resolve_trigger_params($type, $config, $options);
    $class = $config['trigger_class'];

    return new $class(...$params);
}


/**
 * Creates a lecture_active trigger with empty postdata.
 *
 * @param array $options CLI options
 * @return \block_nudger\trigger\lecture_active Trigger instance
 */
function create_lecture_active_trigger(array $options): \block_nudger\trigger\lecture_active {
    if (empty($options['courseid']) || empty($options['userid'])) {
        cli_error("--courseid and --userid are required for lecture_active");
    }
    $courseid = (int)$options['courseid'];
    $userid = (int)$options['userid'];
    // Empty postdata array for CLI usage (real data comes from observer).
    $postdata = [];
    return new \block_nudger\trigger\lecture_active($courseid, $userid, $postdata);
}

/**
 * Creates a forum_reaction trigger with discussion info pre-populated.
 *
 * In force mode, check() is skipped so discussioninfo is never set.
 * This function finds the first discussion in the course and injects it
 * into the trigger via set_discussioninfo().
 *
 * @param array $options CLI options with 'courseid' and 'userid'.
 * @return \block_nudger\trigger\forum_reaction Trigger instance
 */
function create_forum_reaction_trigger(array $options): \block_nudger\trigger\forum_reaction {
    global $DB;

    if (empty($options['courseid']) || empty($options['userid'])) {
        cli_error("--courseid and --userid are required for forum_reaction");
    }
    $courseid = (int)$options['courseid'];
    $userid = (int)$options['userid'];

    $trigger = new \block_nudger\trigger\forum_reaction($courseid, $userid);

    // Find the first discussion in this course to populate discussioninfo.
    $sql = "SELECT fd.id AS discussionid, fd.forum AS forumid
              FROM {forum_discussions} fd
              JOIN {forum} f ON f.id = fd.forum
             WHERE f.course = :courseid
          ORDER BY fd.timemodified DESC";
    $discussion = $DB->get_record_sql($sql, ['courseid' => $courseid], IGNORE_MULTIPLE);

    if ($discussion) {
        $trigger->set_discussioninfo([
            'discussionid' => (int)$discussion->discussionid,
            'forumid' => (int)$discussion->forumid,
            'viewcount' => 3,
        ]);
    }

    return $trigger;
}

/**
 * Creates a CLI-friendly wrapper for the welcome_back inactivity trigger.
 *
 * The user_inactivity trigger uses check_welcome_back() / trigger_welcome_back()
 * instead of the generic check() / trigger_nudge(). This wrapper adapts it to
 * the standard trigger interface expected by the CLI script.
 *
 * @param array $options CLI options with 'courseid' and 'userid'
 * @return object Wrapper object implementing check() and trigger_nudge()
 */
function create_welcome_back_trigger(array $options): object {
    if (empty($options['courseid']) || empty($options['userid'])) {
        cli_error("--courseid and --userid are required for welcome_back");
    }
    $trigger = new \block_nudger\trigger\user_inactivity(
        (int)$options['courseid'],
        (int)$options['userid']
    );
    return new class ($trigger) extends \block_nudger\trigger\trigger {
        /** @var \block_nudger\trigger\user_inactivity Inner trigger this wrapper delegates to. */
        private \block_nudger\trigger\user_inactivity $inner;

        /**
         * Constructor.
         *
         * @param \block_nudger\trigger\user_inactivity $t Inner trigger to delegate to.
         */
        public function __construct(\block_nudger\trigger\user_inactivity $t) {
            $this->inner = $t;
        }

        /**
         * Check whether the welcome_back nudge should be triggered.
         *
         * @return bool
         */
        public function check(): bool {
            return $this->inner->check_welcome_back();
        }

        /**
         * Trigger the welcome_back nudge.
         *
         * @return int|false
         */
        public function trigger_nudge(): int|false {
            return $this->inner->trigger_welcome_back();
        }
    };
}

/**
 * Creates a CLI-friendly wrapper for the next_steps inactivity trigger.
 *
 * @param array $options CLI options with 'courseid' and 'userid'
 * @return object Wrapper object implementing check() and trigger_nudge()
 */
function create_next_steps_trigger(array $options): object {
    if (empty($options['courseid']) || empty($options['userid'])) {
        cli_error("--courseid and --userid are required for next_steps");
    }
    $trigger = new \block_nudger\trigger\user_inactivity(
        (int)$options['courseid'],
        (int)$options['userid']
    );
    return new class ($trigger) extends \block_nudger\trigger\trigger {
        /** @var \block_nudger\trigger\user_inactivity Inner trigger this wrapper delegates to. */
        private \block_nudger\trigger\user_inactivity $inner;

        /**
         * Constructor.
         *
         * @param \block_nudger\trigger\user_inactivity $t Inner trigger to delegate to.
         */
        public function __construct(\block_nudger\trigger\user_inactivity $t) {
            $this->inner = $t;
        }

        /**
         * Check whether the next_steps nudge should be triggered.
         *
         * @return bool
         */
        public function check(): bool {
            return $this->inner->check_next_steps();
        }

        /**
         * Trigger the next_steps nudge.
         *
         * @return int|false
         */
        public function trigger_nudge(): int|false {
            return $this->inner->trigger_next_steps();
        }
    };
}

/**
 * Checks if a nudge type can be attempted with given options.
 *
 * @param array $config Configuration array from NUDGE_TYPE_MAP
 * @param array $options CLI options
 * @return bool True if type can be attempted
 */
function can_attempt_type(array $config, array $options): bool {
    foreach ($config['params'] as $param) {
        if ($param === 'groupid' && empty($options['groupid'])) {
            return false;
        }
        if ($param === 'courseid' && empty($options['courseid'])) {
            return false;
        }
    }
    return true;
}

/**
 * Lists all available nudge types with descriptions.
 *
 * @return void
 */
function list_nudge_types(): void {
    cli_heading("Available Nudge Types");
    cli_writeln("");

    foreach (NUDGE_TYPE_MAP as $type => $config) {
        cli_writeln($type);
        cli_writeln("  Description: {$config['description']}");
        cli_writeln("  Trigger: {$config['trigger_class']}");
        cli_writeln("  Parameters: " . implode(', ', $config['params']));
        cli_writeln("");
    }

    cli_writeln("Usage:");
    cli_writeln("  php trigger_nudge.php --type=TYPE --userid=N --courseid=N [options]");
    cli_writeln("");
}

/**
 * Builds a WHERE clause and params array from CLI filter options.
 *
 * @param array $options CLI options
 * @return array [$where, $params] pair
 */
function build_nudge_filter(array $options): array {
    global $DB;

    $conditions = [];
    $params = [];

    if (!empty($options['userid'])) {
        $conditions[] = 'userid = :userid';
        $params['userid'] = (int)$options['userid'];
    }

    if (!empty($options['courseid'])) {
        $conditions[] = 'courseid = :courseid';
        $params['courseid'] = (int)$options['courseid'];
    }

    if (!empty($options['groupid'])) {
        $conditions[] = 'groupid = :groupid';
        $params['groupid'] = (int)$options['groupid'];
    }

    if (!empty($options['type'])) {
        $conditions[] = $DB->sql_compare_text('nudgetype') . ' = :nudgetype';
        $params['nudgetype'] = $options['type'];
    }

    $where = !empty($conditions) ? implode(' AND ', $conditions) : '1=1';

    return [$where, $params];
}

/**
 * Displays current nudge state filtered by options.
 *
 * @param array $options CLI options
 * @return void
 *
 */
function display_nudge_state(array $options): void {
    global $DB;

    [$where, $params] = build_nudge_filter($options);

    $nudges = $DB->get_records_select('block_nudger_nudges', $where, $params, 'timecreated DESC');

    cli_heading("CURRENT NUDGE STATE");
    cli_writeln("");
    cli_writeln("Filters: " . (!empty($params) ? implode(', ', array_keys($params)) : 'none (all nudges)'));
    cli_writeln("Total: " . count($nudges));
    cli_writeln("");

    if (empty($nudges)) {
        cli_writeln("No nudges found.");
        return;
    }

    foreach ($nudges as $nudge) {
        cli_writeln("ID: $nudge->id");
        cli_writeln("  Type: $nudge->nudgetype");
        cli_writeln("  User: $nudge->userid");
        cli_writeln("  Course: " . ($nudge->courseid ?? 'N/A'));
        cli_writeln("  Group: " . ($nudge->groupid ?? 'N/A'));
        cli_writeln("  State: " . ($nudge->state == 1 ? 'Active' : 'Inactive'));
        cli_writeln("  Created: " . userdate($nudge->timecreated));
        if (!empty($nudge->dateexpires)) {
            cli_writeln("  Expires: " . userdate($nudge->dateexpires));
        }
        cli_writeln("");
    }
}

/**
 * Deletes nudges based on criteria.
 *
 * @param array $options CLI options
 * @return int Number of deleted nudges
 */
function execute_cleanup(array $options): int {
    global $DB;

    [$where, $params] = build_nudge_filter($options);

    if ($where === '1=1') {
        cli_error("Cleanup requires at least one filter: --type, --userid, --courseid, or --groupid");
    }

    // Count matching records.
    $count = $DB->count_records_select('block_nudger_nudges', $where, $params);

    if ($count === 0) {
        cli_writeln("No nudges found matching criteria.");
        return 0;
    }

    cli_writeln("Found $count nudge(s) matching criteria:");
    foreach ($params as $key => $value) {
        cli_writeln("  $key: $value");
    }
    cli_writeln("");

    // Require --force to confirm deletion.
    if (!$options['force']) {
        cli_writeln("Use --force to confirm deletion.");
        return 0;
    }

    // Delete records.
    $DB->delete_records_select('block_nudger_nudges', $where, $params);
    cli_writeln("✓ Deleted $count nudge(s).");

    return $count;
}

/**
 * Executes batch mode - tries all applicable nudge types.
 *
 * @param array $options CLI options
 * @return array Results summary
 */
function execute_batch_mode(array $options): array {
    $results = [
        'attempted' => 0,
        'check_passed' => 0,
        'triggered' => 0,
        'skipped' => 0,
        'failed' => 0,
        'details' => [],
    ];

    $userid = (int)$options['userid'];

    cli_heading("BATCH MODE: Testing all nudge types for user $userid");
    cli_writeln("");

    // Set $USER context for frequency checks.
    set_user_context($userid);

    foreach (NUDGE_TYPE_MAP as $type => $config) {
        // Skip types with missing required params.
        if (!can_attempt_type($config, $options)) {
            cli_writeln("⊘ Skipping $type (missing required parameters)");
            $results['skipped']++;
            continue;
        }

        $results['attempted']++;
        cli_separator();
        cli_writeln("Testing: $type");
        cli_writeln("  " . $config['description']);

        try {
            $trigger = instantiate_trigger($type, $config, $options);
            $checkresult = $trigger->check();

            if ($checkresult) {
                $results['check_passed']++;
                cli_writeln("  ✓ Check passed");

                if (!$options['info']) {
                    $nudgeid = $trigger->trigger_nudge();
                    if ($nudgeid) {
                        $results['triggered']++;
                        cli_writeln("  ✓ Triggered successfully (ID: $nudgeid)");
                        $results['details'][$type] = ['success' => true, 'id' => $nudgeid];
                    } else {
                        $results['failed']++;
                        cli_writeln("  ✗ Trigger failed");
                        $results['details'][$type] = ['success' => false, 'reason' => 'trigger_nudge returned false'];
                    }
                }
            } else {
                cli_writeln("  ✗ Check failed (conditions not met)");
                $results['details'][$type] = ['success' => false, 'reason' => 'check failed'];
            }
        } catch (Exception $e) {
            $results['failed']++;
            cli_writeln("  ✗ Error: " . $e->getMessage());
            $results['details'][$type] = ['success' => false, 'reason' => $e->getMessage()];
        }
    }

    return $results;
}

/**
 * Displays batch mode summary.
 *
 * @param array $results Results from execute_batch_mode
 * @return void
 */
function display_batch_summary(array $results): void {
    cli_separator();
    cli_heading("BATCH MODE SUMMARY");
    cli_writeln("");
    cli_writeln("Attempted: {$results['attempted']}");
    cli_writeln("Skipped: {$results['skipped']}");
    cli_writeln("Check Passed: {$results['check_passed']}");
    cli_writeln("Triggered Successfully: {$results['triggered']}");
    cli_writeln("Failed: {$results['failed']}");
    cli_writeln("");

    if (!empty($results['details'])) {
        cli_writeln("Details:");
        foreach ($results['details'] as $type => $detail) {
            if ($detail['success']) {
                cli_writeln("  ✓ $type (ID: {$detail['id']})");
            } else {
                cli_writeln("  ✗ $type ({$detail['reason']})");
            }
        }
    }
}


/**
 * Checks if the maximum active nudges limit (2) has been reached.
 *
 * @param int $userid User ID
 * @param int $courseid Course ID
 * @param array $status Status array (modified in place)
 * @return bool True if this check blocks the nudge
 */
function check_max_active_limit(int $userid, int $courseid, array &$status): bool {
    $activecount = \block_nudger\local\nudge_rules::count_active_nudges($userid, $courseid);

    if ($activecount >= 2) {
        $status['can_display'] = false;
        $status['queued'] = true;
        $status['reason'] = 'Maximum limit of 2 active nudges reached';
        $status['queue_position'] = \block_nudger\local\nudge_rules::get_next_queue_position($userid, $courseid);
        return true;
    }
    return false;
}

/**
 * Checks if a global cooldown (72h after any dismiss) is active.
 *
 * @param int $userid User ID
 * @param int $courseid Course ID
 * @param array $status Status array (modified in place)
 * @return bool True if this check blocks the nudge
 */
function check_global_cooldown(int $userid, int $courseid, array &$status): bool {
    if (\block_nudger\local\nudge_rules::has_cooldown($userid, $courseid)) {
        $cooldownkey = "block_nudger_cooldown_{$courseid}";
        $cooldownuntil = get_user_preferences($cooldownkey, 0, $userid);
        $remaininghours = ceil(((int)$cooldownuntil - time()) / HOURSECS);
        $status['can_display'] = false;
        $status['queued'] = true;
        $status['reason'] = "Global cooldown active (expires in ~{$remaininghours}h)";
        $status['queue_position'] = \block_nudger\local\nudge_rules::get_next_queue_position($userid, $courseid);
        return true;
    }
    return false;
}

/**
 * Checks if the inactivity group blocks this nudge (welcome_back blocks next_steps).
 *
 * @param string $type Nudge type
 * @param int $userid User ID
 * @param int $courseid Course ID
 * @param array $status Status array (modified in place)
 * @return bool True if this check blocks the nudge
 */
function check_inactivity_group(string $type, int $userid, int $courseid, array &$status): bool {
    global $DB;

    if ($type !== 'next_steps') {
        return false;
    }

    $welcomeback = $DB->get_record_sql(
        "SELECT id, nudgetype FROM {block_nudger_nudges}
         WHERE userid = :userid
           AND courseid = :courseid
           AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
           AND state = :state
           AND (queueposition = 0 OR queueposition IS NULL)",
        [
            'userid' => $userid,
            'courseid' => $courseid,
            'nudgetype' => 'welcome_back',
            'state' => \block_nudger\nudge\nudge::STATE_ACTIVE,
        ]
    );

    if ($welcomeback) {
        $status['can_display'] = false;
        $status['queued'] = true;
        $status['blocked_by'][] = 'welcome_back';
        $status['reason'] = 'Queued behind welcome_back (inactivity group priority)';
        $status['queue_position'] = \block_nudger\local\nudge_rules::get_next_queue_position($userid, $courseid);
        return true;
    }
    return false;
}

/**
 * Checks if the exam group blocks this nudge (mutually exclusive).
 *
 * @param string $type Nudge type
 * @param int $userid User ID
 * @param int $courseid Course ID
 * @param array $status Status array (modified in place)
 * @return bool True if this check blocks the nudge
 */
function check_exam_group(string $type, int $userid, int $courseid, array &$status): bool {
    global $DB;

    $examgroups = ['exam_prep_activate', 'exam_personal', 'exam_generic'];
    if (!in_array($type, $examgroups)) {
        return false;
    }

    foreach ($examgroups as $examtype) {
        if ($examtype === $type) {
            continue;
        }
        $examexists = $DB->get_record_sql(
            "SELECT id, nudgetype FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
               AND state = :state",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'nudgetype' => $examtype,
                'state' => \block_nudger\nudge\nudge::STATE_ACTIVE,
            ]
        );
        if ($examexists) {
            $status['can_display'] = false;
            $status['blocked_by'][] = $examtype;
            $status['reason'] = "Blocked by $examtype (exam group - only one allowed)";
            return true;
        }
    }
    return false;
}

/**
 * Checks if the forum group blocks this nudge (max 1 visible at a time).
 *
 * @param string $type Nudge type
 * @param int $userid User ID
 * @param int $courseid Course ID
 * @param array $status Status array (modified in place)
 * @return bool True if this check blocks the nudge
 */
function check_forum_group(string $type, int $userid, int $courseid, array &$status): bool {
    global $DB;

    $forumgroups = ['forum_stats', 'forum_activity', 'forum_reaction', 'early_questions', 'lecture_active'];
    if (!in_array($type, $forumgroups)) {
        return false;
    }

    $typeconditions = implode(' OR ', array_map(
        fn($t) => $DB->sql_compare_text('nudgetype') . " = '" . $t . "'",
        $forumgroups
    ));

    $activeforum = $DB->get_record_sql(
        "SELECT id, nudgetype FROM {block_nudger_nudges}
         WHERE userid = :userid
           AND courseid = :courseid
           AND state = :state
           AND (queueposition = 0 OR queueposition IS NULL)
           AND ($typeconditions)",
        [
            'userid' => $userid,
            'courseid' => $courseid,
            'state' => \block_nudger\nudge\nudge::STATE_ACTIVE,
        ]
    );

    if ($activeforum) {
        $status['can_display'] = false;
        $status['queued'] = true;
        $status['blocked_by'][] = $activeforum->nudgetype;
        $status['reason'] = "Queued behind {$activeforum->nudgetype} (forum group - max 1 visible)";
        $status['queue_position'] = \block_nudger\local\nudge_rules::get_next_forum_queue_position($userid, $courseid);
        return true;
    }
    return false;
}

/**
 * Analyzes the priority context for a nudge and determines its status.
 *
 * @param string $type Nudge type
 * @param int $userid User ID
 * @param int $courseid Course ID
 * @return array Status information with keys: can_display, blocked_by, queued, reason
 */
function analyze_nudge_priority(string $type, int $userid, int $courseid): array {
    $status = [
        'can_display' => true,
        'blocked_by' => [],
        'queued' => false,
        'queue_position' => 0,
        'reason' => '',
    ];

    if (check_max_active_limit($userid, $courseid, $status)) {
        return $status;
    }

    if (check_global_cooldown($userid, $courseid, $status)) {
        return $status;
    }

    if (check_inactivity_group($type, $userid, $courseid, $status)) {
        return $status;
    }

    if (check_exam_group($type, $userid, $courseid, $status)) {
        return $status;
    }

    if (check_forum_group($type, $userid, $courseid, $status)) {
        return $status;
    }

    return $status;
}

/**
 * Displays active nudges and their blocking relationships.
 *
 * @param int $userid User ID
 * @param int $courseid Course ID
 * @return void
 *
 */
function display_priority_context(int $userid, int $courseid): void {
    global $DB;

    cli_separator();
    cli_writeln("PRIORITY CONTEXT");
    cli_writeln("");

    // Get all active nudges.
    $activenudges = $DB->get_records_sql(
        "SELECT id, nudgetype, queueposition, timecreated
         FROM {block_nudger_nudges}
         WHERE userid = :userid
           AND courseid = :courseid
           AND state = :state
         ORDER BY queueposition ASC, timecreated DESC",
        [
            'userid' => $userid,
            'courseid' => $courseid,
            'state' => \block_nudger\nudge\nudge::STATE_ACTIVE,
        ]
    );

    if (empty($activenudges)) {
        cli_writeln("No active nudges found.");
        cli_writeln("");
        return;
    }

    // Separate displayed vs queued.
    $displayed = [];
    $queued = [];

    foreach ($activenudges as $nudge) {
        if (empty($nudge->queueposition) || $nudge->queueposition == 0) {
            $displayed[] = $nudge;
        } else {
            $queued[] = $nudge;
        }
    }

    // Display active nudges.
    cli_writeln("Currently Displayed: " . count($displayed) . "/2");
    if (!empty($displayed)) {
        foreach ($displayed as $nudge) {
            cli_writeln("  • {$nudge->nudgetype} (ID: {$nudge->id}, created: " . userdate($nudge->timecreated) . ")");
        }
    }
    cli_writeln("");

    // Display queue.
    if (!empty($queued)) {
        cli_writeln("Queued Nudges: " . count($queued));
        foreach ($queued as $nudge) {
            cli_writeln("  • {$nudge->nudgetype} (Position: {$nudge->queueposition}, ID: {$nudge->id})");
        }
        cli_writeln("");
    }

    // Check global cooldown.
    $cooldownuntil = get_user_preferences("block_nudger_cooldown_{$courseid}", 0, $userid);
    if ($cooldownuntil > time()) {
        $remaininghours = ceil(($cooldownuntil - time()) / HOURSECS);
        cli_writeln("Global Cooldown: Active (expires in ~{$remaininghours}h, 72h after last dismiss)");
        cli_writeln("");
    }
}

/**
 * Queries and displays nudges for a specific group of nudge types.
 *
 * @param int $userid User ID
 * @param int $courseid Course ID
 * @param array $types Array of nudge type strings
 * @param string $label Display label for this group
 * @param string $description Description of the group rules
 * @return void
 */
function display_nudge_group(int $userid, int $courseid, array $types, string $label, string $description): void {
    global $DB;

    $typeconditions = implode(' OR ', array_map(
        fn($t) => $DB->sql_compare_text('nudgetype') . " = '" . $t . "'",
        $types
    ));

    $nudges = $DB->get_records_sql(
        "SELECT id, nudgetype, queueposition, timecreated
         FROM {block_nudger_nudges}
         WHERE userid = :userid
           AND courseid = :courseid
           AND state = :state
           AND ($typeconditions)
         ORDER BY queueposition ASC, timecreated ASC",
        [
            'userid' => $userid,
            'courseid' => $courseid,
            'state' => \block_nudger\nudge\nudge::STATE_ACTIVE,
        ]
    );

    cli_writeln("$label ($description):");
    if (empty($nudges)) {
        cli_writeln("  No " . strtolower($label));
    } else {
        foreach ($nudges as $nudge) {
            $isvisible = (empty($nudge->queueposition) || $nudge->queueposition == 0);
            $statuslabel = $isvisible ? 'VISIBLE' : "Queue #{$nudge->queueposition}";
            cli_writeln("  • {$nudge->nudgetype} - $statuslabel (ID: {$nudge->id})");
        }
    }
    cli_writeln("");
}

/**
 * Displays queue status for all nudge groups.
 *
 * @param int $userid User ID
 * @param int $courseid Course ID
 * @return void
 */
function display_queue_status(int $userid, int $courseid): void {
    cli_separator();
    cli_writeln("QUEUE STATUS");
    cli_writeln("");

    display_nudge_group(
        $userid,
        $courseid,
        ['forum_stats', 'forum_activity', 'forum_reaction', 'early_questions', 'lecture_active'],
        'Forum Nudges',
        'max 1 visible, max 5 in queue'
    );

    display_nudge_group(
        $userid,
        $courseid,
        ['welcome_back', 'next_steps'],
        'Inactivity Nudges',
        'welcome_back has priority, next_steps queued'
    );

    display_nudge_group(
        $userid,
        $courseid,
        ['exam_prep_activate', 'exam_personal', 'exam_generic'],
        'Exam Nudges',
        'mutually exclusive - only 1 allowed'
    );
}

/**
 * Displays trigger check results.
 *
 * @param string $type Nudge type
 * @param bool $result Check result
 * @param array $options CLI options
 * @return void
 */
function display_check_results(string $type, bool $result, array $options): void {
    cli_separator();
    cli_writeln("TRIGGER CHECK RESULTS");
    cli_writeln("");
    cli_writeln("Nudge Type: $type");
    cli_writeln("Result: " . ($result ? '✓ PASS' : '✗ FAIL'));

    if ($options['verbose'] && !$result) {
        cli_writeln("");
        display_failure_hints($type, $options);
    }
}

/**
 * Displays context-aware hints for check failure.
 *
 * @param string $type Nudge type
 * @param array $options CLI options
 * @return void
 *
 */
function display_failure_hints(string $type, array $options): void {
    global $DB;

    cli_writeln("Possible reasons for failure:");

    $userid = $options['userid'] ?? null;
    $courseid = $options['courseid'] ?? null;

    // Check for active nudge.
    if ($courseid && $userid) {
        $sql = "SELECT id FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state";
        $exists = $DB->record_exists_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
            'nudgetype' => $type,
            'state' => 1,
        ]);

        if ($exists) {
            cli_writeln("  • Active nudge already exists for this user/course");
        }
    }

    // Type-specific hints.
    switch ($type) {
        case 'early_questions':
            cli_writeln("  • Must be semester week 4 or 9");
            cli_writeln("  • User must have zero forum posts in course");
            cli_writeln("  • Check DEBUG_MODE in classes/trigger/early_questions.php");
            break;

        case 'exam_personal':
            cli_writeln("  • User must have exam settings saved");
            cli_writeln("  • Must be T-14 or T-3 days before exam");
            break;

        case 'exam_generic':
            cli_writeln("  • Must be semester week 12 or later");
            break;

        case 'lecture_active':
            cli_writeln("  • Teacher must have posted within 6 hours");
            cli_writeln("  • User must have logged in within 48 hours");
            cli_writeln("  • Note: postdata is empty in CLI mode");
            break;

        case 'forum_activity':
            cli_writeln("  • User must have 15+ forum views");
            cli_writeln("  • User must have zero forum posts");
            cli_writeln("  • Minimum 3 weeks since first forum view");
            cli_writeln("  • Maximum 1 trigger per semester");
            break;

        case 'forum_reaction':
            cli_writeln("  • User must have viewed same discussion 2+ times");
            cli_writeln("  • Time gap of 4+ hours between views required");
            break;

        case 'next_steps':
            cli_writeln("  • User must be inactive for 5+ days");
            cli_writeln("  • Maximum 1 trigger per week");
            cli_writeln("  • --setup creates an assignment deadline within 7 days");
            cli_writeln("  • --setup --quiz creates a quiz deadline within 7 days instead");
            break;

        case 'welcome_back':
            cli_writeln("  • Maximum 2 triggers per week");
            break;

        case 'group_activity_reminder':
            cli_writeln("  • Group must be inactive for 7+ days");
            cli_writeln("  • Maximum 1 trigger per week per group");
            break;
    }

    cli_writeln("");
    cli_writeln("Use --force to bypass check() and create anyway.");
}

/**
 * Displays success output with next steps.
 *
 * @param string $type Nudge type
 * @param int $nudgeid Created nudge ID
 * @param array $options CLI options
 * @return void
 *
 */
function display_success(string $type, int $nudgeid, array $options): void {
    global $DB;

    cli_writeln("");
    cli_writeln("✓ SUCCESS: Nudge created with ID $nudgeid");
    cli_writeln("");

    // Fetch and display nudge details.
    $nudge = $DB->get_record('block_nudger_nudges', ['id' => $nudgeid]);
    if ($nudge) {
        cli_writeln("Nudge Details:");
        cli_writeln("  ID: $nudgeid");
        cli_writeln("  Type: $nudge->nudgetype");
        cli_writeln("  User ID: $nudge->userid");
        cli_writeln("  Course ID: " . ($nudge->courseid ?? 'N/A'));
        cli_writeln("  Group ID: " . ($nudge->groupid ?? 'N/A'));
        cli_writeln("  State: " . ($nudge->state == 1 ? 'Active' : 'Inactive'));
        cli_writeln("  Created: " . userdate($nudge->timecreated));

        if (!empty($nudge->dateexpires)) {
            cli_writeln("  Expires: " . userdate($nudge->dateexpires));
        }

        if (!empty($nudge->checkeditems)) {
            cli_writeln("  Checked Items: " . $nudge->checkeditems);
        }

        // Check if nudge is queued or blocked.
        if (!empty($nudge->queueposition) && $nudge->queueposition > 0) {
            cli_writeln("  Queue Position: #{$nudge->queueposition}");
            cli_writeln("");
            cli_writeln("⚠️  NUDGE IS QUEUED - Not immediately visible!");
            cli_writeln("");
        }

        // Show dynamic data preview for welcome_back nudge.
        if ($type === 'welcome_back') {
            display_welcome_back_preview($nudge);
        }

        // Show updated priority context after creation.
        if (!empty($nudge->courseid)) {
            cli_separator();
            cli_writeln("POST-TRIGGER STATUS");
            cli_writeln("");

            display_priority_context($nudge->userid, $nudge->courseid);
            display_queue_status($nudge->userid, $nudge->courseid);
        }
    }

    cli_writeln("");
    cli_writeln("Next Steps:");
    cli_writeln("  1. Log in as user ID {$options['userid']}");
    if (!empty($options['courseid'])) {
        cli_writeln("  2. Navigate to course ID {$options['courseid']}");
    }
    cli_writeln("  3. The nudge should appear in the nudger block");
    cli_writeln("  4. Test interactions (info modal, dismiss, etc.)");
}

/**
 * Displays a preview of the welcome_back nudge dynamic data.
 *
 * @param stdClass $nudge Nudge record from database
 * @return void
 *
 */
function display_welcome_back_preview(stdClass $nudge): void {
    global $DB, $USER;

    cli_writeln("");
    cli_writeln("Dynamic Data Preview (welcome_back):");
    cli_separator();

    $userid = (int)$nudge->userid;
    $courseid = (int)($nudge->courseid ?? 0);

    // Calculate absence days.
    $lastaccess = $DB->get_record('user_lastaccess', [
        'userid' => $userid,
        'courseid' => $courseid,
    ]);

    if ($lastaccess && $lastaccess->timeaccess > 0) {
        $lasttime = $lastaccess->timeaccess;
        $source = 'user_lastaccess';
    } else {
        $lasttime = $USER->lastlogin > 0 ? $USER->lastlogin : $USER->lastaccess;
        $source = 'user.lastlogin fallback';
    }

    if ($lasttime > 0) {
        $absencedays = (int) floor((time() - $lasttime) / DAYSECS);
        cli_writeln("  Absence Days: $absencedays (source: $source)");
        cli_writeln("  Last Access: " . userdate($lasttime));
    } else {
        cli_writeln("  Absence Days: 0 (no access data found)");
    }

    // Get recommendation data using assignment_progress helper.
    if ($courseid > 0) {
        $progress = \block_nudger\helpers\assignment_progress::calculate_progress($userid, $courseid);

        // Filter out overdue items (same logic as welcome_back.php).
        $upcomingitems = array_filter($progress['pending_items'], function ($item) {
            return $item['days_left'] >= 0;
        });

        if (empty($upcomingitems)) {
            cli_writeln("  Recommendation: ✅ Keine anstehenden Abgaben - weiter so!");
        } else {
            $next = array_values($upcomingitems)[0];
            $daysleft = $next['days_left'];

            if ($daysleft == 0) {
                $deadlinetext = 'Abgabe heute';
            } else if ($daysleft == 1) {
                $deadlinetext = 'Abgabe morgen';
            } else {
                $deadlinetext = "Abgabe in $daysleft Tagen";
            }

            cli_writeln("  Recommendation: ✨ EMPFEHLUNG");
            cli_writeln("    Title: {$next['title']}");
            cli_writeln("    Badge: [$deadlinetext]");
            cli_writeln("    URL: {$next['url']}");
        }

        $overduecount = count($progress['pending_items']) - count($upcomingitems);
        cli_writeln("  Upcoming Assignments: " . count($upcomingitems));
        if ($overduecount > 0) {
            cli_writeln("  Overdue (hidden): $overduecount");
        }
        cli_writeln("  Total Assignments: {$progress['total']} ({$progress['completed']} completed)");
    }

    cli_separator();
}


/**
 * Displays help text.
 *
 * @return void
 */
function display_help(): void {
    $help = <<<EOT
Unified CLI script to trigger any nudge type for testing and development.

Usage:
  php trigger_nudge.php [options]

Options:
  -t, --type=NAME      Nudge type to trigger (use --list to see all)
  -u, --userid=N       Target user ID (required for most operations)
  -c, --courseid=N     Course ID (required for most nudge types)
  -g, --groupid=N      Group ID (required for group nudges)
      --all            Batch mode: try all applicable nudge types
  -f, --force          Force trigger (bypass check() validation)
      --cleanup        Delete existing nudges matching criteria
      --cleanup-before Delete existing nudges before triggering
      --cleanup-all    Delete ALL nudges for user/course
  -i, --info           Show current nudge state without triggering
  -s, --status         Show priority & queue status (requires -u and -c)
  -l, --list           List all available nudge types
  -v, --verbose        Show detailed debug information
  -h, --help           Show this help

Test Data Generation:
      --setup          Generate test data before triggering (makes check() pass)
      --setup-only     Generate test data without triggering
      --quiz           Use quiz instead of assignment for next_steps setup
      --create-user    Create test user if userid=0 or missing
      --create-course  Create test course if courseid=0 or missing
      --create-group   Create test group if groupid=0 or missing
      --create-all     Create all missing entities (user, course, group)

Examples:
  # List all nudge types
  php trigger_nudge.php --list

  # Trigger a specific nudge
  php trigger_nudge.php --type=early_questions --userid=2 --courseid=3

  # Force trigger (bypass validation)
  php trigger_nudge.php --type=exam_prep_activate -u 2 -c 3 -f

  # Generate test data and trigger naturally (assignment deadline)
  php trigger_nudge.php --type=next_steps -u 2 -c 3 --setup

  # Generate test data with quiz deadline instead of assignment
  php trigger_nudge.php --type=next_steps -u 2 -c 3 --setup --quiz

  # Only generate test data (no trigger)
  php trigger_nudge.php --type=next_steps -u 2 -c 3 --setup-only

  # Full test setup with entity creation
  php trigger_nudge.php --type=next_steps --create-all --setup

  # Batch mode: try all nudges
  php trigger_nudge.php --all --userid=2 --courseid=3

  # Show nudge state for a user
  php trigger_nudge.php --info --userid=2

  # Show priority & queue status
  php trigger_nudge.php --status -u 2 -c 3

  # Analyze if specific nudge can be triggered
  php trigger_nudge.php --status --type=next_steps -u 2 -c 3

  # Cleanup nudges
  php trigger_nudge.php --cleanup --type=welcome_back --courseid=3 --force

  # Cleanup ALL nudges for user/course
  php trigger_nudge.php -u 2 -c 3 --cleanup-all

  # Group nudge with setup
  php trigger_nudge.php --type=create_team -u 2 -c 3 -g 5 --setup

Notes:
  - Most nudges require --userid and --courseid
  - Group nudges require --groupid
  - Use --force to bypass trigger check() validation
  - Use --setup to generate test data that makes check() pass naturally
  - Use --cleanup with --force to delete nudges
  - Batch mode (--all) tries all nudge types with available parameters
  - Use --status to see priority rules and queue state

EOT;
    echo $help;
}


/**
 * Creates a test user if userid is missing or zero.
 *
 * @param array $options CLI options (modified in place)
 * @return void
 */
function maybe_create_user(array &$options): void {
    if (!empty($options['userid']) && $options['userid'] != 0) {
        return;
    }

    cli_writeln("");
    cli_writeln("== Creating test entities ==");
    cli_writeln("");

    $generator = new \block_nudger\cli\test_data_generator(true);
    $user = $generator->create_test_user();
    $options['userid'] = $user->id;

    foreach ($generator->get_action_log() as $msg) {
        cli_writeln($msg);
    }
}

/**
 * Creates a test course if courseid is missing or zero, and enrols the user.
 *
 * @param array $options CLI options (modified in place)
 * @return void
 */
function maybe_create_course(array &$options): void {
    if (!empty($options['courseid']) && $options['courseid'] != 0) {
        return;
    }

    $generator = new \block_nudger\cli\test_data_generator(true);
    $course = $generator->create_test_course();
    $options['courseid'] = $course->id;

    foreach ($generator->get_action_log() as $msg) {
        cli_writeln($msg);
    }

    // Enrol user in course if we have a user.
    if (!empty($options['userid'])) {
        $generator = new \block_nudger\cli\test_data_generator(true);
        $generator->enrol_user($options['userid'], $options['courseid']);

        foreach ($generator->get_action_log() as $msg) {
            cli_writeln($msg);
        }
    }
}

/**
 * Creates a test group if groupid is missing or zero.
 *
 * @param array $options CLI options (modified in place)
 * @return void
 */
function maybe_create_group(array &$options): void {
    if (!empty($options['groupid']) && $options['groupid'] != 0) {
        return;
    }

    if (empty($options['courseid'])) {
        cli_error("Cannot create group without a course. Use --create-course or --courseid.");
    }

    $generator = new \block_nudger\cli\test_data_generator(true);
    $group = $generator->create_test_group($options['courseid']);
    $options['groupid'] = $group->id;

    foreach ($generator->get_action_log() as $msg) {
        cli_writeln($msg);
    }
}

/**
 * Handles entity creation (user, course, group) if needed.
 *
 * @param array $options CLI options (modified in place)
 * @return void
 */
function handle_entity_creation(array &$options): void {
    $createall = $options['create-all'];

    if ($createall || $options['create-user']) {
        maybe_create_user($options);
    }

    if ($createall || $options['create-course']) {
        maybe_create_course($options);
    }

    if ($createall || $options['create-group']) {
        maybe_create_group($options);
    }
}

/**
 * Executes test data setup for a nudge type.
 *
 * @param string $type Nudge type
 * @param array $options CLI options
 * @return bool True if setup succeeded
 */
function execute_setup(string $type, array $options): bool {
    $userid = (int)$options['userid'];
    $courseid = (int)$options['courseid'];
    $groupid = !empty($options['groupid']) ? (int)$options['groupid'] : null;

    $generator = new \block_nudger\cli\test_data_generator($options['verbose']);

    cli_writeln("");
    cli_separator();
    cli_writeln("SETTING UP TEST DATA FOR: $type");
    cli_separator();
    cli_writeln("");

    $usequiz = !empty($options['quiz']);
    $result = $generator->setup_for_nudge($type, $userid, $courseid, $groupid, $usequiz);

    // Display action log.
    foreach ($result['messages'] as $msg) {
        cli_writeln($msg);
    }

    cli_writeln("");

    if ($result['success']) {
        cli_writeln("✓ Test data setup completed successfully");

        // Display generated data summary.
        if (!empty($result['data'])) {
            cli_writeln("");
            cli_writeln("Generated data:");
            foreach ($result['data'] as $key => $value) {
                if (is_bool($value)) {
                    $value = $value ? 'true' : 'false';
                }
                cli_writeln("  $key: $value");
            }
        }
    } else {
        cli_writeln("✗ Test data setup failed: " . ($result['error'] ?? 'Unknown error'));
    }

    cli_writeln("");

    return $result['success'];
}

/**
 * Executes cleanup of all nudges for a user/course.
 *
 * @param array $options CLI options
 * @return void
 */
function execute_cleanup_all(array $options): void {
    if (empty($options['userid']) || empty($options['courseid'])) {
        cli_error("--cleanup-all requires --userid and --courseid");
    }

    $userid = (int)$options['userid'];
    $courseid = (int)$options['courseid'];

    $generator = new \block_nudger\cli\test_data_generator(true);

    cli_writeln("");
    cli_heading("CLEANUP ALL NUDGES");
    cli_writeln("");
    cli_writeln("User: $userid");
    cli_writeln("Course: $courseid");
    cli_writeln("");

    $count = $generator->cleanup_all_nudges($userid, $courseid);

    foreach ($generator->get_action_log() as $msg) {
        cli_writeln($msg);
    }

    if ($count === 0) {
        cli_writeln("No nudges found to delete.");
    }

    cli_writeln("");
}

// Handle --help.
if ($options['help']) {
    display_help();
    exit(0);
}

// Handle --list.
if ($options['list']) {
    list_nudge_types();
    exit(0);
}

// Handle --info mode.
if ($options['info'] && empty($options['type']) && empty($options['all'])) {
    display_nudge_state($options);
    exit(0);
}

// Handle --status mode (priority and queue analysis).
if ($options['status']) {
    if (empty($options['userid']) || empty($options['courseid'])) {
        cli_error("--status requires --userid and --courseid");
    }
    $userid = (int)$options['userid'];
    $courseid = (int)$options['courseid'];

    cli_heading("PRIORITY & QUEUE STATUS");
    cli_writeln("");
    cli_writeln("User: $userid");
    cli_writeln("Course: $courseid");
    cli_writeln("");

    display_priority_context($userid, $courseid);
    display_queue_status($userid, $courseid);

    // If type is specified, analyze that specific type.
    if (!empty($options['type'])) {
        $type = $options['type'];
        if (!array_key_exists($type, NUDGE_TYPE_MAP)) {
            cli_error("Unknown nudge type: $type. Use --list to see available types.");
        }

        cli_separator();
        cli_writeln("ANALYSIS FOR: $type");
        cli_writeln("");

        $analysis = analyze_nudge_priority($type, $userid, $courseid);

        if ($analysis['can_display']) {
            cli_writeln("✓ This nudge CAN be displayed immediately");
        } else {
            if ($analysis['queued']) {
                cli_writeln("⚠️  This nudge would be QUEUED (position #{$analysis['queue_position']})");
            } else {
                cli_writeln("✗ This nudge is BLOCKED from display");
            }
            cli_writeln("Reason: {$analysis['reason']}");

            if (!empty($analysis['blocked_by'])) {
                cli_writeln("Blocked by: " . implode(', ', $analysis['blocked_by']));
            }
        }
    }

    exit(0);
}

// Handle --cleanup mode.
if ($options['cleanup']) {
    execute_cleanup($options);
    exit(0);
}

// Handle --cleanup-all mode.
if ($options['cleanup-all']) {
    execute_cleanup_all($options);
    exit(0);
}

// Handle entity creation (--create-user, --create-course, --create-group, --create-all).
if ($options['create-all'] || $options['create-user'] || $options['create-course'] || $options['create-group']) {
    handle_entity_creation($options);
}

// Handle --cleanup-before.
if ($options['cleanup-before']) {
    cli_writeln("Cleaning up existing nudges before triggering...");
    execute_cleanup($options);
    cli_writeln("");
}

// Validate required base parameters for triggering.
$needsuserid = !$options['list'] && !$options['info'] && !$options['setup-only'];
if (empty($options['userid']) && $needsuserid) {
    cli_error("--userid is required for triggering nudges. Use --help for usage.");
}

// For setup-only mode, still need userid.
if (($options['setup'] || $options['setup-only']) && empty($options['userid'])) {
    cli_error("--userid is required for --setup. Use --create-user to create one.");
}

// Validate user exists.
$userid = (int)$options['userid'];
$user = validate_user($userid);

// Validate course if provided.
if (!empty($options['courseid'])) {
    $courseid = (int)$options['courseid'];
    $course = validate_course($courseid);
}

// Validate group if provided.
if (!empty($options['groupid'])) {
    $groupid = (int)$options['groupid'];
    $group = validate_group($groupid);
}

// Set global $USER context for frequency checks.
set_user_context($userid);

// Handle --all (batch mode).
if ($options['all']) {
    $results = execute_batch_mode($options);
    display_batch_summary($results);
    exit(0);
}

// Handle single type mode.
if (empty($options['type'])) {
    cli_error("--type is required for single nudge triggering. Use --list to see available types.");
}

$type = $options['type'];

// Validate type exists.
if (!array_key_exists($type, NUDGE_TYPE_MAP)) {
    cli_error("Unknown nudge type: $type. Use --list to see available types.");
}

$config = NUDGE_TYPE_MAP[$type];

// Handle --setup or --setup-only mode.
if ($options['setup'] || $options['setup-only']) {
    $setupsuccess = execute_setup($type, $options);

    if ($options['setup-only']) {
        if ($setupsuccess) {
            cli_writeln("Setup complete. Use --setup (without -only) to trigger after setup.");
        }
        exit($setupsuccess ? 0 : 1);
    }

    if (!$setupsuccess) {
        cli_writeln("⚠️  Setup failed, but continuing with trigger attempt...");
    }
}

// Display header.
cli_heading("Triggering Nudge: $type");
cli_writeln("");
cli_writeln("Description: {$config['description']}");
cli_writeln("User: " . fullname($user) . " (ID: $userid)");
if (!empty($options['courseid'])) {
    cli_writeln("Course: {$course->fullname} (ID: $courseid)");
}
if (!empty($options['groupid'])) {
    cli_writeln("Group: {$group->name} (ID: $groupid)");
}
cli_writeln("Force: " . ($options['force'] ? 'Yes' : 'No'));
if ($options['setup']) {
    cli_writeln("Setup: Yes (test data generated)");
}
cli_writeln("");

// Instantiate trigger.
try {
    $trigger = instantiate_trigger($type, $config, $options);
} catch (Exception $e) {
    cli_error("Error instantiating trigger: " . $e->getMessage());
}

// Show priority analysis BEFORE triggering.
$prioritystatus = null;
if (!empty($options['courseid'])) {
    cli_writeln("");
    cli_writeln("Analyzing priority rules...");
    $prioritystatus = analyze_nudge_priority($type, $userid, $options['courseid']);

    cli_separator();
    cli_writeln("PRIORITY PRE-CHECK");
    cli_writeln("");

    if ($prioritystatus['can_display']) {
        cli_writeln("✓ Priority Check: Nudge CAN be displayed immediately");
    } else {
        if ($prioritystatus['queued']) {
            cli_writeln("⚠️  Priority Check: Nudge will be QUEUED (position #{$prioritystatus['queue_position']})");
        } else {
            cli_writeln("✗ Priority Check: Nudge will be BLOCKED from display");
        }
        cli_writeln("Reason: {$prioritystatus['reason']}");

        if (!empty($prioritystatus['blocked_by'])) {
            cli_writeln("Blocked by: " . implode(', ', $prioritystatus['blocked_by']));
        }

        // If blocked and not force mode, stop here.
        if (!$options['force'] && !$prioritystatus['queued']) {
            cli_writeln("");
            cli_writeln("⚠️  Nudge creation ABORTED due to priority rules.");
            cli_writeln("Use --force to create anyway (nudge will exist in DB but won't be visible).");
            display_priority_context($userid, $options['courseid']);
            exit(1);
        }
    }

    display_priority_context($userid, $options['courseid']);
}

// Run check (unless --force).
if ($options['force']) {
    cli_separator();
    cli_writeln("[FORCE MODE] Bypassing trigger check()...");
    $checkresult = true;
} else {
    cli_writeln("");
    cli_writeln("Running trigger check...");
    $checkresult = $trigger->check();
    display_check_results($type, $checkresult, $options);
}

// Trigger nudge if check passed or force mode.
if ($checkresult || $options['force']) {
    cli_writeln("");
    cli_writeln("Creating nudge...");

    try {
        $nudgeid = $trigger->trigger_nudge();

        if ($nudgeid) {
            display_success($type, $nudgeid, $options);
        } else {
            cli_problem("trigger_nudge() returned false. Check logs for details.");
        }
    } catch (Exception $e) {
        cli_error("Error creating nudge: " . $e->getMessage());
    }
} else {
    cli_writeln("");
    cli_writeln("Trigger check failed. Nudge not created.");
    cli_writeln("Use --force to bypass check() and create anyway.");
}

cli_writeln("");
cli_writeln("Done.");
