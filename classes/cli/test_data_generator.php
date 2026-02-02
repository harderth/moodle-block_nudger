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
     * Setup test data for a specific nudge type.
     *
     * @param string $type Nudge type
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $groupid Group ID (for group nudges)
     * @return array Setup result with 'success' and 'messages' keys
     */
    public function setup_for_nudge(string $type, int $userid, int $courseid, ?int $groupid = null): array {
        $this->actionlog = [];

        // First cleanup existing nudges of this type.
        $cleanedcount = $this->cleanup_existing_nudges($type, $userid, $courseid, $groupid);
        if ($cleanedcount > 0) {
            $this->log("Deleted $cleanedcount existing $type nudge(s)", 'success');
        }

        // Clean up global cooldown that might block display.
        $this->clear_cooldown($userid, $courseid);

        try {
            $result = match ($type) {
                'welcome_back' => $this->setup_welcome_back($userid, $courseid),
                'next_steps' => $this->setup_next_steps($userid, $courseid),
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
                default => throw new \InvalidArgumentException("Unknown nudge type: $type"),
            };

            return [
                'success' => true,
                'messages' => $this->actionlog,
                'data' => $result,
            ];
        } catch (\Exception $e) {
            $this->log($e->getMessage(), 'error');
            return [
                'success' => false,
                'messages' => $this->actionlog,
                'error' => $e->getMessage(),
            ];
        }
    }

    // =========================================================================
    // SETUP METHODS FOR INDIVIDUAL NUDGE TYPES
    // =========================================================================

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
        // Delete any blocking next_steps nudges.
        $this->cleanup_blocking_nudges('welcome_back', $userid, $courseid);

        // Clean up trigger event logs to reset weekly limits.
        $this->cleanup_trigger_logs('welcome_back', $userid);

        // Set user last access to 6 days ago (>5 days required).
        $this->set_user_lastaccess($userid, $courseid, 6);

        // Create a new resource that the user hasn't viewed.
        // The resource timemodified should be recent (within 48h) for the check to pass.
        $resource = $this->create_resource($courseid, 0);

        // Mark resource visibility as very recent (1 hour ago).
        // Must be: 1) after user's last access AND 2) within last 48 hours.
        $this->set_visibility_timestamp_hours($resource->cmid, $courseid, 1);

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
     * - Assignment deadline within 7 days
     * - No active next_steps or welcome_back nudge
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Created data
     */
    private function setup_next_steps(int $userid, int $courseid): array {
        // Clean up blocking welcome_back nudges.
        $this->cleanup_blocking_nudges('next_steps', $userid, $courseid);

        // Clean up trigger event logs to reset weekly limits.
        $this->cleanup_trigger_logs('next_steps', $userid);

        // Set user last access to 11 days ago (>10 days required).
        $this->set_user_lastaccess($userid, $courseid, 11);

        // Create assignment due in 3 days (within 7-day window).
        $assignment = $this->create_assignment($courseid, 3);

        return [
            'lastaccess_days_ago' => 11,
            'assignment_id' => $assignment->id,
            'due_in_days' => 3,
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
        // Clean up trigger event logs to reset frequency limits.
        $this->cleanup_trigger_logs('early_questions', $userid);

        // Check current semester week.
        $currentweek = \block_nudger\nudge\nudge::get_current_semester_week();

        if (!in_array($currentweek, [4, 9])) {
            $this->log("Current semester week is $currentweek (needs week 4 or 9)", 'warning');
            $this->log("This nudge can only trigger naturally in weeks 4 or 9", 'info');
        } else {
            $this->log("Current semester week is $currentweek (valid for early_questions)", 'success');
        }

        // Delete any forum posts by this user in this course.
        $deleted = $this->cleanup_user_forum_posts($userid, $courseid);
        if ($deleted > 0) {
            $this->log("Deleted $deleted existing forum post(s)", 'success');
        } else {
            $this->log("User has no forum posts (good)", 'info');
        }

        // Create a forum if none exists.
        $forum = $this->ensure_forum_exists($courseid);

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
        // Delete any existing exam settings.
        $this->cleanup_exam_settings($userid, $courseid);

        // Check current phase.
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
        // Create exam settings with exam date in 14 days (T-14 milestone).
        $examdate = time() + (14 * DAYSECS);
        $this->create_exam_settings($userid, $courseid, $examdate);

        // Check current phase.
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
        // Delete any existing exam settings.
        $this->cleanup_exam_settings($userid, $courseid);

        // Check current semester week.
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
        // Clean up trigger event logs to reset frequency limits.
        $this->cleanup_trigger_logs('forum_stats', $userid);

        // Delete user's forum posts.
        $this->cleanup_user_forum_posts($userid, $courseid);

        // Ensure forum exists with activity.
        $forum = $this->ensure_forum_exists($courseid);

        // Create 3+ posts by other users (admin user 2) to make forum "active".
        $this->create_forum_activity($forum, $courseid, 2, 5, 3); // 5 posts in last 3 days

        // Create forum view logs for the test user.
        $this->create_log_entries($userid, $courseid, 'mod_forum', 'viewed', 5, 7);

        return [
            'forum_id' => $forum->id,
            'forum_posts' => 5,
            'user_views' => 5,
            'user_posts' => 0,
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
        // Clean up trigger event logs to reset frequency limits.
        $this->cleanup_trigger_logs('forum_activity', $userid);

        // Delete user's forum posts.
        $this->cleanup_user_forum_posts($userid, $courseid);

        // Ensure forum exists.
        $forum = $this->ensure_forum_exists($courseid);

        // Create many view logs (15+) with some older ones.
        $this->create_log_entries($userid, $courseid, 'mod_forum', 'viewed', 20, 21); // 20 views, started 21 days ago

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
        // Clean up trigger event logs to reset frequency limits.
        $this->cleanup_trigger_logs('forum_reaction', $userid);

        // Ensure forum exists.
        $forum = $this->ensure_forum_exists($courseid);

        // Create a discussion with 1-2 replies.
        $discussion = $this->create_forum_discussion($forum, $courseid, 2);

        // Create view logs for the specific discussion (2+ views, 4h+ apart).
        $this->create_discussion_view_logs($userid, $courseid, $discussion, 3);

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
        // Ensure forum exists.
        $forum = $this->ensure_forum_exists($courseid);

        $this->log("lecture_active requires real teacher post data from observer", 'warning');
        $this->log("Use --force to create nudge with simulated postdata", 'info');

        // Set user last access to recent (within 48h).
        $this->set_user_lastaccess($userid, $courseid, 1);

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
     * @param int $courseid Course ID
     * @param int|null $groupid Group ID
     * @return array Created data
     */
    private function setup_create_team(int $userid, int $courseid, ?int $groupid): array {
        global $DB;

        if (empty($groupid)) {
            throw new \InvalidArgumentException("--groupid is required for create_team setup");
        }

        // Verify group exists.
        $group = $DB->get_record('groups', ['id' => $groupid]);
        if (!$group) {
            throw new \InvalidArgumentException("Group $groupid does not exist");
        }

        // Ensure user is member of group.
        $this->ensure_group_member($userid, $groupid);

        // Delete any existing team agreement.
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

        if (empty($groupid)) {
            throw new \InvalidArgumentException("--groupid is required for group_activity_reminder setup");
        }

        // Verify group exists.
        $group = $DB->get_record('groups', ['id' => $groupid]);
        if (!$group) {
            throw new \InvalidArgumentException("Group $groupid does not exist");
        }

        // Clean up trigger event logs to reset frequency limits.
        $this->cleanup_trigger_logs('group_activity_reminder', $userid);

        // Ensure user is member of group.
        $this->ensure_group_member($userid, $groupid);

        // Delete recent group activity logs (forum posts, file uploads).
        $this->cleanup_recent_group_activity($groupid, $courseid);

        return [
            'group_id' => $groupid,
            'group_name' => $group->name,
            'activity_cleared' => true,
        ];
    }

    // =========================================================================
    // HELPER METHODS - USER AND COURSE SETUP
    // =========================================================================

    /**
     * Create a test user.
     *
     * @param string $username Username
     * @return stdClass User record
     */
    public function create_test_user(string $username = 'nudgetest'): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/user/lib.php');

        // Check if user already exists.
        $existing = $DB->get_record('user', ['username' => $username]);
        if ($existing) {
            $this->log("User '$username' already exists (ID: $existing->id)", 'info');
            return $existing;
        }

        $user = new stdClass();
        $user->username = $username;
        $user->password = hash_internal_user_password('Test123!');
        $user->firstname = 'Nudge';
        $user->lastname = 'Test';
        $user->email = $username . '@test.local';
        $user->confirmed = 1;
        $user->mnethostid = $CFG->mnet_localhost_id;

        $user->id = user_create_user($user, false, false);

        $this->log("Created user '$username' (ID: $user->id)", 'success');

        return $DB->get_record('user', ['id' => $user->id]);
    }

    /**
     * Create a test course.
     *
     * @param string $shortname Course shortname
     * @return stdClass Course record
     */
    public function create_test_course(string $shortname = 'NUDGETEST'): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        // Check if course already exists.
        $existing = $DB->get_record('course', ['shortname' => $shortname]);
        if ($existing) {
            $this->log("Course '$shortname' already exists (ID: $existing->id)", 'info');
            return $existing;
        }

        $course = new stdClass();
        $course->fullname = 'Nudge Test Course';
        $course->shortname = $shortname;
        $course->category = 1; // Miscellaneous category.
        $course->summary = 'Test course for nudge development';
        $course->format = 'topics';
        $course->numsections = 10;

        $course = create_course($course);

        $this->log("Created course '$shortname' (ID: $course->id)", 'success');

        return $course;
    }

    /**
     * Create a test group.
     *
     * @param int $courseid Course ID
     * @param string $name Group name
     * @return stdClass Group record
     */
    public function create_test_group(int $courseid, string $name = 'Test Group'): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        // Check if group already exists.
        $existing = $DB->get_record('groups', ['courseid' => $courseid, 'name' => $name]);
        if ($existing) {
            $this->log("Group '$name' already exists (ID: $existing->id)", 'info');
            return $existing;
        }

        $group = new stdClass();
        $group->courseid = $courseid;
        $group->name = $name;
        $group->description = 'Test group for nudge development';
        $group->timecreated = time();
        $group->timemodified = time();

        $group->id = groups_create_group($group);

        $this->log("Created group '$name' (ID: $group->id)", 'success');

        return $DB->get_record('groups', ['id' => $group->id]);
    }

    /**
     * Enrol a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string $role Role shortname
     */
    public function enrol_user(int $userid, int $courseid, string $role = 'student'): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/lib/enrollib.php');

        // Check if already enrolled.
        $context = context_course::instance($courseid);
        if (is_enrolled($context, $userid)) {
            $this->log("User $userid already enrolled in course $courseid", 'info');
            return;
        }

        // Get manual enrolment plugin.
        $enrol = enrol_get_plugin('manual');
        $instances = enrol_get_instances($courseid, true);
        $manualinstance = null;

        foreach ($instances as $instance) {
            if ($instance->enrol === 'manual') {
                $manualinstance = $instance;
                break;
            }
        }

        if (!$manualinstance) {
            // Create manual enrolment instance.
            $course = $DB->get_record('course', ['id' => $courseid]);
            $manualinstance = (object) [
                'id' => $enrol->add_instance($course),
            ];
        }

        // Get role ID.
        $roleid = $DB->get_field('role', 'id', ['shortname' => $role]);
        if (!$roleid) {
            throw new \InvalidArgumentException("Role '$role' not found");
        }

        $enrol->enrol_user($manualinstance, $userid, $roleid);

        $this->log("Enrolled user $userid in course $courseid as $role", 'success');
    }

    // =========================================================================
    // HELPER METHODS - DATA MANIPULATION
    // =========================================================================

    /**
     * Set user's last access to course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $daysago Days ago
     */
    private function set_user_lastaccess(int $userid, int $courseid, int $daysago): void {
        global $DB;

        $timeaccess = time() - ($daysago * DAYSECS);

        $record = $DB->get_record('user_lastaccess', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        if ($record) {
            $record->timeaccess = $timeaccess;
            $DB->update_record('user_lastaccess', $record);
        } else {
            $record = new stdClass();
            $record->userid = $userid;
            $record->courseid = $courseid;
            $record->timeaccess = $timeaccess;
            $DB->insert_record('user_lastaccess', $record);
        }

        $this->log("Set user lastaccess to $daysago days ago", 'success');
    }

    /**
     * Create an assignment in the course.
     *
     * @param int $courseid Course ID
     * @param int $dueindays Days until due
     * @return stdClass Assignment record with cmid
     */
    private function create_assignment(int $courseid, int $dueindays): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/mod/assign/lib.php');

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

        // Check for existing assignment in course to reuse.
        $existing = $DB->get_record('assign', ['course' => $courseid], '*', IGNORE_MULTIPLE);
        if ($existing) {
            // Update duedate on existing assignment.
            $duedate = time() + ($dueindays * DAYSECS);
            $DB->set_field('assign', 'duedate', $duedate, ['id' => $existing->id]);
            $cm = get_coursemodule_from_instance('assign', $existing->id, $courseid);
            $existing->cmid = $cm->id;
            $this->log("Updated existing assignment due date (due in $dueindays days)", 'success');
            return $existing;
        }

        $duedate = time() + ($dueindays * DAYSECS);

        // Create the assign module instance.
        $assign = new stdClass();
        $assign->course = $courseid;
        $assign->name = 'Test Assignment - Due ' . date('Y-m-d', $duedate);
        $assign->intro = '<p>Test assignment for nudge testing</p>';
        $assign->introformat = FORMAT_HTML;
        $assign->alwaysshowdescription = 1;
        $assign->nosubmissions = 0;
        $assign->submissiondrafts = 0;
        $assign->sendnotifications = 0;
        $assign->sendlatenotifications = 0;
        $assign->sendstudentnotifications = 1;
        $assign->duedate = $duedate;
        $assign->allowsubmissionsfromdate = time() - DAYSECS;
        $assign->grade = 100;
        $assign->timemodified = time();
        $assign->requiresubmissionstatement = 0;
        $assign->completionsubmit = 0;
        $assign->cutoffdate = 0;
        $assign->gradingduedate = 0;
        $assign->teamsubmission = 0;
        $assign->requireallteammemberssubmit = 0;
        $assign->teamsubmissiongroupingid = 0;
        $assign->blindmarking = 0;
        $assign->hidegrader = 0;
        $assign->revealidentities = 0;
        $assign->attemptreopenmethod = 'none';
        $assign->maxattempts = -1;
        $assign->markingworkflow = 0;
        $assign->markingallocation = 0;
        $assign->preventsubmissionnotingroup = 0;

        $assign->id = $DB->insert_record('assign', $assign);

        // Create course module.
        $module = $DB->get_record('modules', ['name' => 'assign']);

        $cm = new stdClass();
        $cm->course = $courseid;
        $cm->module = $module->id;
        $cm->instance = $assign->id;
        $cm->section = 1;
        $cm->visible = 1;
        $cm->visibleoncoursepage = 1;
        $cm->groupmode = 0;
        $cm->groupingid = 0;
        $cm->added = time();

        $cm->id = add_course_module($cm);
        $assign->cmid = $cm->id;

        // Add to course section.
        course_add_cm_to_section($course, $cm->id, 1);

        $this->log("Created assignment '{$assign->name}' (due in $dueindays days)", 'success');

        return $assign;
    }

    /**
     * Create a resource (file) in the course.
     *
     * Note: The welcome_back nudge specifically checks for 'resource' module type,
     * not 'page' module. So we create a resource (file) here.
     *
     * @param int $courseid Course ID
     * @param int|null $daysago Days ago resource was created (null = now)
     * @return stdClass Resource record with cmid
     */
    private function create_resource(int $courseid, ?int $daysago = null): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

        $timemodified = $daysago !== null ? time() - ($daysago * DAYSECS) : time();

        // Create the resource (file) module instance.
        $resource = new stdClass();
        $resource->course = $courseid;
        $resource->name = 'Test File Resource - ' . date('Y-m-d H:i:s');
        $resource->intro = '<p>Test resource for nudge testing</p>';
        $resource->introformat = FORMAT_HTML;
        $resource->tobemigrated = 0;
        $resource->legacyfiles = 0;
        $resource->legacyfileslast = null;
        $resource->display = 0; // RESOURCELIB_DISPLAY_AUTO.
        $resource->displayoptions = serialize(['printintro' => 0]);
        $resource->filterfiles = 0;
        $resource->revision = 1;
        $resource->timemodified = $timemodified;

        $resource->id = $DB->insert_record('resource', $resource);

        // Create course module.
        $module = $DB->get_record('modules', ['name' => 'resource']);

        $cm = new stdClass();
        $cm->course = $courseid;
        $cm->module = $module->id;
        $cm->instance = $resource->id;
        $cm->section = 1;
        $cm->visible = 1;
        $cm->visibleoncoursepage = 1;
        $cm->groupmode = 0;
        $cm->groupingid = 0;
        $cm->added = time();

        $cm->id = add_course_module($cm);
        $resource->cmid = $cm->id;

        // Add to course section.
        course_add_cm_to_section($course, $cm->id, 1);

        $this->log("Created resource '{$resource->name}'", 'success');

        return $resource;
    }

    /**
     * Set visibility timestamp for a course module.
     *
     * @param int $cmid Course module ID
     * @param int $courseid Course ID
     * @param int $daysago Days ago
     */
    private function set_visibility_timestamp(int $cmid, int $courseid, int $daysago): void {
        global $DB;

        $record = $DB->get_record('block_nudger_visibility', ['cmid' => $cmid]);

        $timevisible = time() - ($daysago * DAYSECS);

        if ($record) {
            $record->timevisible = $timevisible;
            $DB->update_record('block_nudger_visibility', $record);
        } else {
            $record = new stdClass();
            $record->cmid = $cmid;
            $record->courseid = $courseid;
            $record->timevisible = $timevisible;
            $DB->insert_record('block_nudger_visibility', $record);
        }

        $this->log("Set visibility timestamp to $daysago days ago", 'success');
    }

    /**
     * Set visibility timestamp for a course module in hours.
     *
     * @param int $cmid Course module ID
     * @param int $courseid Course ID
     * @param int $hoursago Hours ago
     */
    private function set_visibility_timestamp_hours(int $cmid, int $courseid, int $hoursago): void {
        global $DB;

        $record = $DB->get_record('block_nudger_visibility', ['cmid' => $cmid]);

        $timevisible = time() - ($hoursago * HOURSECS);

        if ($record) {
            $record->timevisible = $timevisible;
            $DB->update_record('block_nudger_visibility', $record);
        } else {
            $record = new stdClass();
            $record->cmid = $cmid;
            $record->courseid = $courseid;
            $record->timevisible = $timevisible;
            $DB->insert_record('block_nudger_visibility', $record);
        }

        $this->log("Set visibility timestamp to $hoursago hours ago", 'success');
    }

    /**
     * Ensure a forum exists in the course.
     *
     * @param int $courseid Course ID
     * @return stdClass Forum record
     */
    private function ensure_forum_exists(int $courseid): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        // Check for existing forum.
        $existing = $DB->get_record('forum', ['course' => $courseid], '*', IGNORE_MULTIPLE);
        if ($existing) {
            $this->log("Using existing forum (ID: $existing->id)", 'info');
            return $existing;
        }

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

        // Create forum instance.
        $forum = new stdClass();
        $forum->course = $courseid;
        $forum->type = 'general';
        $forum->name = 'Test Forum';
        $forum->intro = '<p>Test forum for nudge testing</p>';
        $forum->introformat = FORMAT_HTML;
        $forum->assessed = 0;
        $forum->scale = 0;
        $forum->maxbytes = 0;
        $forum->maxattachments = 1;
        $forum->forcesubscribe = 0;
        $forum->trackingtype = 1;
        $forum->rsstype = 0;
        $forum->rssarticles = 0;
        $forum->timemodified = time();
        $forum->warnafter = 0;
        $forum->blockafter = 0;
        $forum->blockperiod = 0;
        $forum->completiondiscussions = 0;
        $forum->completionreplies = 0;
        $forum->completionposts = 0;
        $forum->displaywordcount = 0;
        $forum->lockdiscussionafter = 0;
        $forum->duedate = 0;
        $forum->cutoffdate = 0;

        $forum->id = $DB->insert_record('forum', $forum);

        // Create course module.
        $module = $DB->get_record('modules', ['name' => 'forum']);

        $cm = new stdClass();
        $cm->course = $courseid;
        $cm->module = $module->id;
        $cm->instance = $forum->id;
        $cm->section = 1;
        $cm->visible = 1;
        $cm->visibleoncoursepage = 1;
        $cm->groupmode = 0;
        $cm->groupingid = 0;
        $cm->added = time();

        $cm->id = add_course_module($cm);
        $forum->cmid = $cm->id;

        // Add to course section.
        course_add_cm_to_section($course, $cm->id, 1);

        $this->log("Created forum 'Test Forum' (ID: $forum->id)", 'success');

        return $forum;
    }

    /**
     * Create forum activity (posts by another user).
     *
     * @param stdClass $forum Forum record
     * @param int $courseid Course ID
     * @param int $posteruserid User ID for poster
     * @param int $postcount Number of posts
     * @param int $daysago Days ago for oldest post
     */
    private function create_forum_activity(stdClass $forum, int $courseid, int $posteruserid, int $postcount, int $daysago): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/forum/lib.php');

        // Get or create a discussion.
        $discussion = $DB->get_record('forum_discussions', ['forum' => $forum->id], '*', IGNORE_MULTIPLE);

        if (!$discussion) {
            // Create discussion.
            $discussion = new stdClass();
            $discussion->course = $courseid;
            $discussion->forum = $forum->id;
            $discussion->name = 'Test Discussion';
            $discussion->userid = $posteruserid;
            $discussion->timemodified = time();
            $discussion->usermodified = $posteruserid;

            // First post.
            $post = new stdClass();
            $post->discussion = 0; // Will be updated.
            $post->parent = 0;
            $post->userid = $posteruserid;
            $post->created = time() - ($daysago * DAYSECS);
            $post->modified = $post->created;
            $post->subject = $discussion->name;
            $post->message = 'Initial discussion post for testing';
            $post->messageformat = FORMAT_HTML;

            $discussion->id = $DB->insert_record('forum_discussions', $discussion);
            $post->discussion = $discussion->id;
            $post->id = $DB->insert_record('forum_posts', $post);

            $DB->set_field('forum_discussions', 'firstpost', $post->id, ['id' => $discussion->id]);
        }

        // Create additional posts spread over the time period.
        $interval = ($daysago * DAYSECS) / max(1, $postcount);

        for ($i = 1; $i < $postcount; $i++) {
            $post = new stdClass();
            $post->discussion = $discussion->id;
            $post->parent = $DB->get_field('forum_discussions', 'firstpost', ['id' => $discussion->id]);
            $post->userid = $posteruserid;
            $post->created = time() - (int)(($daysago - $i) * DAYSECS / $postcount);
            $post->modified = $post->created;
            $post->subject = "Re: {$discussion->name}";
            $post->message = "Test reply $i for nudge testing";
            $post->messageformat = FORMAT_HTML;

            $DB->insert_record('forum_posts', $post);
        }

        $this->log("Created $postcount forum posts in last $daysago days", 'success');
    }

    /**
     * Create a forum discussion with replies.
     *
     * @param stdClass $forum Forum record
     * @param int $courseid Course ID
     * @param int $replycount Number of replies
     * @return stdClass Discussion record
     */
    private function create_forum_discussion(stdClass $forum, int $courseid, int $replycount): stdClass {
        global $DB;

        // Create discussion.
        $discussion = new stdClass();
        $discussion->course = $courseid;
        $discussion->forum = $forum->id;
        $discussion->name = 'Test Discussion for Reaction';
        $discussion->userid = 2; // Admin.
        $discussion->timemodified = time();
        $discussion->usermodified = 2;

        $discussion->id = $DB->insert_record('forum_discussions', $discussion);

        // First post.
        $post = new stdClass();
        $post->discussion = $discussion->id;
        $post->parent = 0;
        $post->userid = 2;
        $post->created = time() - (3 * DAYSECS);
        $post->modified = $post->created;
        $post->subject = $discussion->name;
        $post->message = 'Test discussion post';
        $post->messageformat = FORMAT_HTML;

        $post->id = $DB->insert_record('forum_posts', $post);
        $DB->set_field('forum_discussions', 'firstpost', $post->id, ['id' => $discussion->id]);

        // Create replies.
        for ($i = 0; $i < $replycount; $i++) {
            $reply = new stdClass();
            $reply->discussion = $discussion->id;
            $reply->parent = $post->id;
            $reply->userid = 2;
            $reply->created = time() - ((2 - $i) * DAYSECS);
            $reply->modified = $reply->created;
            $reply->subject = "Re: {$discussion->name}";
            $reply->message = "Test reply $i";
            $reply->messageformat = FORMAT_HTML;

            $DB->insert_record('forum_posts', $reply);
        }

        $this->log("Created discussion with $replycount replies", 'success');

        return $discussion;
    }

    /**
     * Create log entries in logstore_standard_log.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string $component Component name
     * @param string $action Action name
     * @param int $count Number of entries
     * @param int $daysago Days ago for oldest entry
     */
    private function create_log_entries(
        int $userid,
        int $courseid,
        string $component,
        string $action,
        int $count,
        int $daysago
    ): void {
        global $DB;

        $interval = ($daysago * DAYSECS) / max(1, $count);

        for ($i = 0; $i < $count; $i++) {
            $log = new stdClass();
            $log->eventname = "\\{$component}\\event\\discussion_viewed";
            $log->component = $component;
            $log->action = $action;
            $log->target = 'discussion';
            $log->objecttable = 'forum_discussions';
            $log->objectid = 1; // Placeholder.
            $log->crud = 'r';
            $log->edulevel = 2;
            $log->contextid = context_course::instance($courseid)->id;
            $log->contextlevel = CONTEXT_COURSE;
            $log->contextinstanceid = $courseid;
            $log->userid = $userid;
            $log->courseid = $courseid;
            $log->relateduserid = null;
            $log->anonymous = 0;
            $log->timecreated = time() - (int)(($daysago - $i * $daysago / $count) * DAYSECS);
            $log->origin = 'cli';
            $log->ip = '127.0.0.1';

            $DB->insert_record('logstore_standard_log', $log);
        }

        $this->log("Created $count $component $action log entries", 'success');
    }

    /**
     * Create view logs for a specific discussion.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param stdClass $discussion Discussion record
     * @param int $viewcount Number of views
     */
    private function create_discussion_view_logs(int $userid, int $courseid, stdClass $discussion, int $viewcount): void {
        global $DB;

        for ($i = 0; $i < $viewcount; $i++) {
            $log = new stdClass();
            $log->eventname = '\\mod_forum\\event\\discussion_viewed';
            $log->component = 'mod_forum';
            $log->action = 'viewed';
            $log->target = 'discussion';
            $log->objecttable = 'forum_discussions';
            $log->objectid = $discussion->id;
            $log->crud = 'r';
            $log->edulevel = 2;
            $log->contextid = context_course::instance($courseid)->id;
            $log->contextlevel = CONTEXT_COURSE;
            $log->contextinstanceid = $courseid;
            $log->userid = $userid;
            $log->courseid = $courseid;
            $log->relateduserid = null;
            $log->anonymous = 0;
            // Space views at least 5 hours apart.
            $log->timecreated = time() - ($i * 5 * HOURSECS) - DAYSECS;
            $log->origin = 'cli';
            $log->ip = '127.0.0.1';

            $DB->insert_record('logstore_standard_log', $log);
        }

        $this->log("Created $viewcount discussion view logs (5h+ apart)", 'success');
    }

    /**
     * Create exam settings for a user.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $examdate Exam date timestamp
     */
    private function create_exam_settings(int $userid, int $courseid, int $examdate): void {
        global $DB;

        // Delete any existing settings.
        $DB->delete_records('block_nudger_exam_settings', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        $settings = new stdClass();
        $settings->userid = $userid;
        $settings->courseid = $courseid;
        $settings->exam_date = $examdate;
        $settings->exam_type = 'klausur';
        $settings->usermodified = $userid;
        $settings->timecreated = time();
        $settings->timemodified = time();

        $DB->insert_record('block_nudger_exam_settings', $settings);

        $daysuntil = (int) (($examdate - time()) / DAYSECS);
        $this->log("Created exam settings (exam in $daysuntil days)", 'success');
    }

    /**
     * Ensure user is member of a group.
     *
     * @param int $userid User ID
     * @param int $groupid Group ID
     */
    private function ensure_group_member(int $userid, int $groupid): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        if (!$DB->record_exists('groups_members', ['groupid' => $groupid, 'userid' => $userid])) {
            groups_add_member($groupid, $userid);
            $this->log("Added user to group", 'success');
        } else {
            $this->log("User already in group", 'info');
        }
    }

    // =========================================================================
    // CLEANUP METHODS
    // =========================================================================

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
        global $DB;

        $params = [
            'userid' => $userid,
            'courseid' => $courseid,
        ];

        $sql = "DELETE FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";

        $params['nudgetype'] = $type;

        if ($groupid) {
            $sql .= " AND groupid = :groupid";
            $params['groupid'] = $groupid;
        }

        // Count before delete.
        $countparams = $params;
        $countsql = "SELECT COUNT(*) FROM {block_nudger_nudges}
                      WHERE userid = :userid
                        AND courseid = :courseid
                        AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        if ($groupid) {
            $countsql .= " AND groupid = :groupid";
        }

        $count = $DB->count_records_sql($countsql, $countparams);

        $DB->execute($sql, $params);

        return $count;
    }

    /**
     * Clean up nudges that would block the target nudge.
     *
     * @param string $targettype Target nudge type
     * @param int $userid User ID
     * @param int $courseid Course ID
     */
    private function cleanup_blocking_nudges(string $targettype, int $userid, int $courseid): void {
        global $DB;

        $blockingtypes = [];

        // Inactivity group: welcome_back blocks next_steps.
        if ($targettype === 'next_steps') {
            $blockingtypes[] = 'welcome_back';
        }

        // Exam group: mutually exclusive.
        $examtypes = ['exam_prep_activate', 'exam_personal', 'exam_generic'];
        if (in_array($targettype, $examtypes)) {
            $blockingtypes = array_diff($examtypes, [$targettype]);
        }

        // Forum group: only one visible at a time.
        $forumtypes = ['forum_stats', 'forum_activity', 'forum_reaction', 'early_questions', 'lecture_active'];
        if (in_array($targettype, $forumtypes)) {
            $blockingtypes = array_diff($forumtypes, [$targettype]);
        }

        foreach ($blockingtypes as $blockingtype) {
            $deleted = $this->cleanup_existing_nudges($blockingtype, $userid, $courseid);
            if ($deleted > 0) {
                $this->log("Deleted $deleted blocking $blockingtype nudge(s)", 'success');
            }
        }
    }

    /**
     * Clean up all nudges for a user/course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of deleted records
     */
    public function cleanup_all_nudges(int $userid, int $courseid): int {
        global $DB;

        $count = $DB->count_records('block_nudger_nudges', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        $DB->delete_records('block_nudger_nudges', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        if ($count > 0) {
            $this->log("Deleted $count nudge(s)", 'success');
        }

        return $count;
    }

    /**
     * Clean up user's forum posts in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of deleted posts
     */
    private function cleanup_user_forum_posts(int $userid, int $courseid): int {
        global $DB;

        // Find user's posts in course forums.
        $sql = "SELECT p.id
                  FROM {forum_posts} p
                  JOIN {forum_discussions} d ON d.id = p.discussion
                  JOIN {forum} f ON f.id = d.forum
                 WHERE p.userid = :userid
                   AND f.course = :courseid";

        $posts = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        $count = count($posts);

        foreach ($posts as $post) {
            $DB->delete_records('forum_posts', ['id' => $post->id]);
        }

        return $count;
    }

    /**
     * Clean up exam settings for a user/course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     */
    private function cleanup_exam_settings(int $userid, int $courseid): void {
        global $DB;

        $deleted = $DB->delete_records('block_nudger_exam_settings', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        if ($deleted) {
            $this->log("Deleted existing exam settings", 'success');
        }
    }

    /**
     * Clear the global cooldown for a user/course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     */
    private function clear_cooldown(int $userid, int $courseid): void {
        $cooldownkey = "block_nudger_cooldown_{$courseid}";
        $current = get_user_preferences($cooldownkey, 0, $userid);

        if ($current > time()) {
            set_user_preference($cooldownkey, 0, $userid);
            $this->log("Cleared global cooldown", 'success');
        }
    }

    /**
     * Clean up nudge trigger event logs (to reset weekly limits).
     *
     * @param string $type Nudge type
     * @param int $userid User ID
     */
    private function cleanup_trigger_logs(string $type, int $userid): void {
        global $DB;

        $oneweekago = time() - (7 * DAYSECS);

        // The logs contain nudgetype in the 'other' field as JSON.
        // We need to find and delete matching records.
        $sql = "SELECT id, other FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND component = 'block_nudger'
                   AND target = 'nudge'
                   AND action = 'triggered'
                   AND timecreated > :oneweekago";

        $logs = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'oneweekago' => $oneweekago,
        ]);

        $deletedcount = 0;
        foreach ($logs as $log) {
            $other = json_decode($log->other);
            if (isset($other->nudgetype) && $other->nudgetype === $type) {
                $DB->delete_records('logstore_standard_log', ['id' => $log->id]);
                $deletedcount++;
            }
        }

        if ($deletedcount > 0) {
            $this->log("Deleted $deletedcount trigger event log(s) for $type", 'success');
        }
    }

    /**
     * Clean up recent group activity logs.
     *
     * @param int $groupid Group ID
     * @param int $courseid Course ID
     */
    private function cleanup_recent_group_activity(int $groupid, int $courseid): void {
        global $DB;

        // Get group members.
        $members = $DB->get_records('groups_members', ['groupid' => $groupid], '', 'userid');
        $memberids = array_keys($members);

        if (empty($memberids)) {
            return;
        }

        // Build IN clause.
        [$insql, $params] = $DB->get_in_or_equal($memberids, SQL_PARAMS_NAMED);
        $params['courseid'] = $courseid;
        $params['cutoff'] = time() - (7 * DAYSECS);

        // Delete recent forum posts.
        $sql = "DELETE FROM {logstore_standard_log}
                 WHERE userid $insql
                   AND courseid = :courseid
                   AND timecreated > :cutoff
                   AND (eventname = '\\mod_forum\\event\\post_created'
                        OR (component LIKE 'mod_%' AND action = 'created'))";

        $DB->execute($sql, $params);

        $this->log("Cleared recent group activity logs", 'success');
    }
}
