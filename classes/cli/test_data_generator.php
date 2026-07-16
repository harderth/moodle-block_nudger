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
 * Test data generator for nudge CLI testing.
 *
 * This class generates the necessary test data to make nudge triggers
 * pass their check() conditions without using --force.
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger\cli;

use stdClass;
use context_course;
use context_module;
use InvalidArgumentException;
use Exception;
use block_nudger\cli\helpers\entity_creator;
use block_nudger\cli\helpers\test_data_cleaner;
use block_nudger\cli\helpers\forum_activity_creator;
use block_nudger\cli\helpers\user_state_manager;

/**
 * Test data generator for nudge CLI testing.
 *
 * Generates the required test data for each nudge type to pass trigger validation.
 */
class test_data_generator {
    /** @var bool Whether to output verbose messages */
    private bool $verbose;

    /** @var array Log of actions taken */
    private array $actionlog = [];

    /**
     * Constructor.
     *
     * @param bool $verbose Whether to output verbose messages
     */
    public function __construct(bool $verbose = false) {
        $this->verbose = $verbose;
    }

    /**
     * Get the action log.
     *
     * @return array List of action messages
     */
    public function get_action_log(): array {
        return $this->actionlog;
    }

    /**
     * Log an action.
     *
     * @param string $message Action message
     * @param string $type Type of action (success, warning, info)
     */
    private function log(string $message, string $type = 'success'): void {
        $prefix = match ($type) {
            'success' => '  ✓',
            'warning' => '  ⚠️',
            'info' => '  ℹ️',
            'error' => '  ✗',
            default => '  •',
        };
        $this->actionlog[] = "$prefix $message";
    }

    /**
     * Get logger callable for helper classes.
     *
     * @return callable Logger function
     */
    private function get_logger(): callable {
        return function (string $message, string $type = 'success'): void {
            $this->log($message, $type);
        };
    }

    /**
     * Setup test data for a specific nudge type.
     *
     * @param string $type Nudge type
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $groupid Group ID (for group nudges)
     * @param bool $usequiz Whether to use a quiz activity instead of the default
     * @return array Setup result with 'success' and 'messages' keys
     */
    public function setup_for_nudge(string $type, int $userid, int $courseid, ?int $groupid = null, bool $usequiz = false): array {
        $this->actionlog = [];
        $logger = $this->get_logger();

        // First cleanup existing nudges of this type.
        $cleanedcount = test_data_cleaner::cleanup_existing_nudges($type, $userid, $courseid, $groupid, $logger);
        if ($cleanedcount > 0) {
            $this->log("Deleted $cleanedcount existing $type nudge(s)", 'success');
        }

        // Clean up global cooldown that might block display.
        test_data_cleaner::clear_cooldown($userid, $courseid, $logger);

        try {
            $result = match ($type) {
                'welcome_back' => $this->setup_welcome_back($userid, $courseid),
                'next_steps' => $this->setup_next_steps($userid, $courseid, $usequiz),
                'early_questions' => $this->setup_early_questions($userid, $courseid),
                'exam_prep_activate' => $this->setup_exam_prep_activate($userid, $courseid),
                'exam_personal' => $this->setup_exam_personal($userid, $courseid),
                'exam_generic' => $this->setup_exam_generic($userid, $courseid),
                'forum_stats' => $this->setup_forum_stats($userid, $courseid),
                'forum_activity' => $this->setup_forum_activity($userid, $courseid),
                'forum_reaction' => $this->setup_forum_reaction($userid, $courseid),
                'lecture_active' => $this->setup_lecture_active($userid, $courseid),
                'create_team' => $this->setup_create_team($userid, $courseid, $groupid),
                'group_activity_reminder' => $this->setup_group_activity_reminder($userid, $courseid, $groupid),
                default => throw new InvalidArgumentException("Unknown nudge type: $type"),
            };

            return [
                'success' => true,
                'messages' => $this->actionlog,
                'data' => $result,
            ];
        } catch (Exception $e) {
            $this->log($e->getMessage(), 'error');
            return [
                'success' => false,
                'messages' => $this->actionlog,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Setup data for welcome_back nudge.
     *
     * Requirements:
     * - User inactive for >5 days
     * - At least 1 new unopened material in course
     * - No active welcome_back nudge
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_welcome_back(int $userid, int $courseid): array {
        $logger = $this->get_logger();

        test_data_cleaner::cleanup_blocking_nudges('welcome_back', $userid, $courseid, $logger);
        test_data_cleaner::cleanup_trigger_logs('welcome_back', $userid, $logger);
        user_state_manager::set_user_lastaccess($userid, $courseid, 6, $logger);

        $resource = entity_creator::create_resource($courseid, 0, $logger);
        user_state_manager::set_visibility_timestamp_hours($resource->cmid, $courseid, 1, $logger);

        return [
            'lastaccess_days_ago' => 6,
            'resource_id' => $resource->id,
            'cmid' => $resource->cmid,
        ];
    }

    /**
     * Setup data for next_steps nudge.
     *
     * Requirements:
     * - User inactive for >10 days
     * - Assignment or quiz deadline within 7 days
     * - No active next_steps or welcome_back nudge
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param bool $usequiz Create a quiz deadline instead of an assignment deadline
     * @return array Created data
     */
    private function setup_next_steps(int $userid, int $courseid, bool $usequiz = false): array {
        $logger = $this->get_logger();

        test_data_cleaner::cleanup_blocking_nudges('next_steps', $userid, $courseid, $logger);
        test_data_cleaner::cleanup_trigger_logs('next_steps', $userid, $logger);
        user_state_manager::set_user_lastaccess($userid, $courseid, 11, $logger);

        if ($usequiz) {
            $quiz = entity_creator::create_quiz($courseid, 3, $logger);
            return [
                'lastaccess_days_ago' => 11,
                'quiz_id' => $quiz->id,
                'due_in_days' => 3,
                'item_type' => 'quiz',
            ];
        }

        $assignment = entity_creator::create_assignment($courseid, 3, $logger);
        return [
            'lastaccess_days_ago' => 11,
            'assignment_id' => $assignment->id,
            'due_in_days' => 3,
            'item_type' => 'assignment',
        ];
    }

    /**
     * Setup data for early_questions nudge.
     *
     * Requirements:
     * - Current week is 4 or 9 (semester-dependent)
     * - User has zero forum posts
     * - No active early_questions nudge
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_early_questions(int $userid, int $courseid): array {
        $logger = $this->get_logger();

        test_data_cleaner::cleanup_trigger_logs('early_questions', $userid, $logger);

        $currentweek = \block_nudger\nudge\nudge::get_current_semester_week();

        if (!in_array($currentweek, [4, 9])) {
            $this->log("Current semester week is $currentweek (needs week 4 or 9)", 'warning');
            $this->log("This nudge can only trigger naturally in weeks 4 or 9", 'info');
        } else {
            $this->log("Current semester week is $currentweek (valid for early_questions)", 'success');
        }

        $deleted = test_data_cleaner::cleanup_user_forum_posts($userid, $courseid, $logger);
        if ($deleted > 0) {
            $this->log("Deleted $deleted existing forum post(s)", 'success');
        } else {
            $this->log("User has no forum posts (good)", 'info');
        }

        $forum = entity_creator::ensure_forum_exists($courseid, $logger);

        return [
            'current_week' => $currentweek,
            'week_valid' => in_array($currentweek, [4, 9]),
            'forum_id' => $forum->id,
        ];
    }

    /**
     * Setup data for exam_prep_activate nudge.
     *
     * Requirements:
     * - Phase is 1, 2, or 3 (not 0)
     * - No exam settings exist for user
     * - No active exam_prep_activate nudge
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_exam_prep_activate(int $userid, int $courseid): array {
        $logger = $this->get_logger();

        test_data_cleaner::cleanup_exam_settings($userid, $courseid, $logger);

        $phase = \block_nudger\nudge\exam_prep_activate::get_current_phase();

        if ($phase === 0) {
            $this->log("Current phase is 0 (fallback) - nudge won't trigger naturally", 'warning');
            $this->log("Phase 0 occurs in week 12+ when generic exam nudge takes over", 'info');
        } else {
            $this->log("Current phase is $phase (valid for exam_prep_activate)", 'success');
        }

        return [
            'current_phase' => $phase,
            'phase_valid' => $phase !== 0,
            'exam_settings_cleared' => true,
        ];
    }

    /**
     * Setup data for exam_personal nudge.
     *
     * Requirements:
     * - Exam settings exist with exam_date
     * - T-14 (13-15 days) or T-3 (2-4 days) before exam
     * - Phase is not 0
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_exam_personal(int $userid, int $courseid): array {
        $logger = $this->get_logger();

        $examdate = time() + (14 * DAYSECS);
        user_state_manager::create_exam_settings($userid, $courseid, $examdate, $logger);

        $phase = \block_nudger\nudge\exam_prep_activate::get_current_phase();

        if ($phase === 0) {
            $this->log("Current phase is 0 - exam_personal won't trigger (use exam_generic)", 'warning');
        }

        return [
            'exam_date' => $examdate,
            'days_until_exam' => 14,
            'milestone' => 'T-14',
            'current_phase' => $phase,
        ];
    }

    /**
     * Setup data for exam_generic nudge.
     *
     * Requirements:
     * - No exam settings
     * - Semester week >= 12
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_exam_generic(int $userid, int $courseid): array {
        $logger = $this->get_logger();

        test_data_cleaner::cleanup_exam_settings($userid, $courseid, $logger);

        $currentweek = \block_nudger\nudge\nudge::get_current_semester_week();

        if ($currentweek < 12) {
            $this->log("Current semester week is $currentweek (needs week 12+)", 'warning');
            $this->log("exam_generic only triggers in week 12+ for students without exam settings", 'info');
        } else {
            $this->log("Current semester week is $currentweek (valid for exam_generic)", 'success');
        }

        return [
            'current_week' => $currentweek,
            'week_valid' => $currentweek >= 12,
            'exam_settings_cleared' => true,
        ];
    }

    /**
     * Setup data for forum_stats nudge.
     *
     * Requirements:
     * - Forum active (>=3 posts in last 7 days)
     * - User has 3+ views but 0 posts in last 14 days
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_forum_stats(int $userid, int $courseid): array {
        $logger = $this->get_logger();

        test_data_cleaner::cleanup_trigger_logs('forum_stats', $userid, $logger);
        test_data_cleaner::cleanup_user_forum_posts($userid, $courseid, $logger);

        $forum = entity_creator::ensure_forum_exists($courseid, $logger);

        // Create a separate replier user (must differ from target user for green items).
        // Enrol as student so the stats queries (which filter by student role) count the posts.
        $replier = entity_creator::create_test_user('nudge_replier', $logger);
        entity_creator::enrol_user($replier->id, $courseid, 'student', $logger);

        forum_activity_creator::create_log_entries($userid, $courseid, 'mod_forum', 'viewed', 5, 7, $logger);

        // Student discussions for stats (questions + answers + response time).
        // Replier (student) asks questions, target user answers some.
        $statsdiscussions = forum_activity_creator::create_user_discussions(
            $forum,
            $courseid,
            $replier->id,
            $userid,
            3,
            2,
            $logger
        );

        // User's own discussions for the relevant section:
        // 2 answered by replier (green items) + 2 unanswered (aggregated orange item).
        $discussions = forum_activity_creator::create_user_discussions(
            $forum,
            $courseid,
            $userid,
            $replier->id,
            2,
            2,
            $logger
        );

        return [
            'forum_id' => $forum->id,
            'replier_id' => $replier->id,
            'student_questions' => count($statsdiscussions['answered']) + count($statsdiscussions['unanswered']),
            'student_answered' => count($statsdiscussions['answered']),
            'user_views' => 5,
            'answered_discussions' => count($discussions['answered']),
            'unanswered_discussions' => count($discussions['unanswered']),
        ];
    }

    /**
     * Setup data for forum_activity nudge.
     *
     * Requirements:
     * - User in top quartile of views (15+ views)
     * - User has 0 posts
     * - Last view >7 days ago
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_forum_activity(int $userid, int $courseid): array {
        $logger = $this->get_logger();

        test_data_cleaner::cleanup_trigger_logs('forum_activity', $userid, $logger);
        test_data_cleaner::cleanup_user_forum_posts($userid, $courseid, $logger);

        $forum = entity_creator::ensure_forum_exists($courseid, $logger);
        forum_activity_creator::create_log_entries($userid, $courseid, 'mod_forum', 'viewed', 20, 21, $logger);

        return [
            'forum_id' => $forum->id,
            'user_views' => 20,
            'user_posts' => 0,
        ];
    }

    /**
     * Setup data for forum_reaction nudge.
     *
     * Requirements:
     * - Discussion with <=2 replies
     * - User viewed same discussion 2+ times with 4h gap
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_forum_reaction(int $userid, int $courseid): array {
        $logger = $this->get_logger();

        test_data_cleaner::cleanup_trigger_logs('forum_reaction', $userid, $logger);

        $forum = entity_creator::ensure_forum_exists($courseid, $logger);
        $discussion = forum_activity_creator::create_forum_discussion($forum, $courseid, 2, $logger);
        forum_activity_creator::create_discussion_view_logs($userid, $courseid, $discussion, 3, $logger);

        return [
            'forum_id' => $forum->id,
            'discussion_id' => $discussion->id,
            'reply_count' => 2,
            'user_views' => 3,
        ];
    }

    /**
     * Setup data for lecture_active nudge.
     *
     * Requirements:
     * - Teacher posted within 24h (simulated via postdata)
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_lecture_active(int $userid, int $courseid): array {
        $logger = $this->get_logger();

        $forum = entity_creator::ensure_forum_exists($courseid, $logger);

        $this->log("lecture_active requires real teacher post data from observer", 'warning');
        $this->log("Use --force to create nudge with simulated postdata", 'info');

        user_state_manager::set_user_lastaccess($userid, $courseid, 1, $logger);

        return [
            'forum_id' => $forum->id,
            'note' => 'Requires teacher post via observer - use --force',
        ];
    }

    /**
     * Setup data for create_team nudge.
     *
     * Requirements:
     * - User in group
     * - No team_agreement exists
     *
     * @param int $userid User ID
     * @param int $courseid Course ID (unused but kept for API compatibility)
     * @param int|null $groupid Group ID
     * @return array Created data
     */
    private function setup_create_team(int $userid, int $courseid, ?int $groupid): array {
        global $DB;
        $logger = $this->get_logger();

        if (empty($groupid)) {
            throw new InvalidArgumentException("--groupid is required for create_team setup");
        }

        $group = $DB->get_record('groups', ['id' => $groupid]);
        if (!$group) {
            throw new InvalidArgumentException("Group $groupid does not exist");
        }

        user_state_manager::ensure_group_member($userid, $groupid, $logger);

        $deleted = $DB->delete_records('block_nudger_team_agreements', [
            'userid' => $userid,
            'groupid' => $groupid,
        ]);
        if ($deleted) {
            $this->log("Deleted existing team agreement", 'success');
        }

        return [
            'group_id' => $groupid,
            'group_name' => $group->name,
            'user_is_member' => true,
        ];
    }

    /**
     * Setup data for group_activity_reminder nudge.
     *
     * Requirements:
     * - Group inactive for >7 days
     * - User in group
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $groupid Group ID
     * @return array Created data
     */
    private function setup_group_activity_reminder(int $userid, int $courseid, ?int $groupid): array {
        global $DB;
        $logger = $this->get_logger();

        if (empty($groupid)) {
            throw new InvalidArgumentException("--groupid is required for group_activity_reminder setup");
        }

        $group = $DB->get_record('groups', ['id' => $groupid]);
        if (!$group) {
            throw new InvalidArgumentException("Group $groupid does not exist");
        }

        test_data_cleaner::cleanup_trigger_logs('group_activity_reminder', $userid, $logger);
        user_state_manager::ensure_group_member($userid, $groupid, $logger);
        test_data_cleaner::cleanup_recent_group_activity($groupid, $courseid, $logger);

        return [
            'group_id' => $groupid,
            'group_name' => $group->name,
            'activity_cleared' => true,
        ];
    }

    /**
     * Create a test user.
     *
     * @param string $username Username
     * @return stdClass User record
     */
    public function create_test_user(string $username = 'nudgetest'): stdClass {
        return entity_creator::create_test_user($username, $this->get_logger());
    }

    /**
     * Create a test course.
     *
     * @param string $shortname Course shortname
     * @return stdClass Course record
     */
    public function create_test_course(string $shortname = 'NUDGETEST'): stdClass {
        return entity_creator::create_test_course($shortname, $this->get_logger());
    }

    /**
     * Create a test group.
     *
     * @param int $courseid Course ID
     * @param string $name Group name
     * @return stdClass Group record
     */
    public function create_test_group(int $courseid, string $name = 'Test Group'): stdClass {
        return entity_creator::create_test_group($courseid, $name, $this->get_logger());
    }

    /**
     * Enrol a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string $role Role shortname
     */
    public function enrol_user(int $userid, int $courseid, string $role = 'student'): void {
        entity_creator::enrol_user($userid, $courseid, $role, $this->get_logger());
    }





    /**
     * Clean up existing nudges of a type.
     *
     * @param string $type Nudge type
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $groupid Group ID
     * @return int Number of deleted records
     */
    public function cleanup_existing_nudges(string $type, int $userid, int $courseid, ?int $groupid = null): int {
        return test_data_cleaner::cleanup_existing_nudges($type, $userid, $courseid, $groupid, $this->get_logger());
    }

    /**
     * Clean up all nudges for a user/course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of deleted records
     */
    public function cleanup_all_nudges(int $userid, int $courseid): int {
        return test_data_cleaner::cleanup_all_nudges($userid, $courseid, $this->get_logger());
    }
}
