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

namespace block_nudger\local;

use block_nudger\trigger\course_viewed;
use block_nudger\trigger\early_questions as early_questions_trigger;
use block_nudger\trigger\exam_prep_activate as exam_prep_activate_trigger;
use block_nudger\trigger\exam_personal as exam_personal_trigger;
use block_nudger\trigger\exam_generic as exam_generic_trigger;
use block_nudger\trigger\forum_stats as forum_stats_trigger;
use block_nudger\trigger\forum_activity as forum_activity_trigger;
use block_nudger\trigger\forum_reaction as forum_reaction_trigger;
use block_nudger\trigger\group_member_added as group_member_added_trigger;
use block_nudger\trigger\lecture_active as lecture_active_trigger;
use block_nudger\trigger\old_login_next_steps;
use block_nudger\nudge\welcome_back;
use block_nudger\nudge\next_steps;
use core\event\course_viewed as course_viewed_event;
use core\event\course_module_viewed;
use core\event\course_module_updated as course_module_updated_event;
use core\event\group_member_added as group_member_added_event;
use core\event\group_member_removed as group_member_removed_event;
use core\event\user_deleted as user_deleted_event;
use core\event\course_deleted as course_deleted_event;
use core\event\group_deleted as group_deleted_event;
use block_nudger\nudge\nudge;
use mod_forum\event\post_created as forum_post_created_event;
use mod_assign\event\assessable_submitted;
use stdClass;
use context_course;

/**
 * Event observers for block_nudger.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class event_observer {
    /** @var array<int,bool> Per-request cache for nudger block presence per course. */
    protected static array $nudgerblockcoursecache = [];

    /**
     * Check whether the nudger block is present in a given course.
     * Result is cached per request to avoid repeated DB queries.
     *
     * @param int $courseid Course ID
     * @return bool
     */
    protected static function course_has_nudger_block(int $courseid): bool {
        global $DB;

        if (array_key_exists($courseid, self::$nudgerblockcoursecache)) {
            return self::$nudgerblockcoursecache[$courseid];
        }

        $sql = "SELECT 1
              FROM {block_instances} bi
              JOIN {context} ctx
                ON ctx.id = bi.parentcontextid
             WHERE bi.blockname = :blockname
               AND ctx.contextlevel = :contextlevel
               AND ctx.instanceid = :courseid";

        self::$nudgerblockcoursecache[$courseid] = $DB->record_exists_sql($sql, [
            'blockname' => 'nudger',
            'contextlevel' => CONTEXT_COURSE,
            'courseid' => $courseid,
        ]);

        return self::$nudgerblockcoursecache[$courseid];
    }

    /**
     * Check whether a course-related event should be processed.
     *
     * @param int $courseid
     * @return bool
     */
    public static function should_process_course(int $courseid): bool {
        if ($courseid <= 0 || $courseid == SITEID) {
            return false;
        }

        return self::course_has_nudger_block($courseid);
    }

    /**
     * Check whether the plugin is installed and ready to handle events.
     *
     * @return bool
     */
    private static function is_plugin_ready(): bool {
        if (during_initial_install()) {
            return false;
        }
        return (bool)get_config('block_nudger', 'version');
    }

    /**
     * Run one trigger group with unified error handling so a single
     * failing trigger cannot crash the course page.
     *
     * @param callable $callback Trigger group to execute
     * @param string $label Label used in the debugging message
     * @return void
     */
    private static function run_trigger_group(callable $callback, string $label): void {
        try {
            $callback();
        } catch (\Throwable $e) {
            debugging("block_nudger: {$label} error: " . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Resolve group ID, user ID and course ID from a group membership event.
     * Falls back to the groups table when the event carries no course ID.
     *
     * @param \core\event\base $event Group member added/removed event
     * @return array|null [groupid, userid, courseid] or null if invalid or course not processable
     */
    private static function resolve_group_event(\core\event\base $event): ?array {
        global $DB;

        $groupid = (int)($event->objectid ?? 0);
        $userid = (int)($event->relateduserid ?? 0);
        $courseid = (int)($event->courseid ?? 0);
        if ($courseid <= 0 && $groupid > 0) {
            $courseid = (int)$DB->get_field('groups', 'courseid', ['id' => $groupid]);
        }
        if ($groupid <= 0 || $userid <= 0 || $courseid <= 0) {
            return null;
        }

        if (!self::should_process_course($courseid)) {
            return null;
        }

        return [$groupid, $userid, $courseid];
    }

    /**
     * React to course_viewed events.
     *
     * @param course_viewed_event $event
     * @return void
     */
    public static function course_viewed(course_viewed_event $event): void {
        if (!self::is_plugin_ready()) {
            return;
        }

        $courseid = (int)($event->courseid ?? $event->objectid ?? 0);
        $userid = (int)($event->userid ?? 0);
        if ($courseid <= 0 || $userid <= 0) {
            return;
        }

        if (!self::should_process_course($courseid)) {
            return;
        }

        // Check if user has disabled nudges for this course.
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return;
        }

        // Trigger nudges in priority order; each group is isolated via run_trigger_group().
        self::run_trigger_group(
            fn() => self::try_trigger_welcome_back_and_next_steps($userid, $courseid),
            'welcome_back/next_steps trigger'
        );
        self::run_trigger_group(
            fn() => self::try_trigger_exam_nudges($userid, $courseid),
            'exam trigger'
        );
        self::run_trigger_group(
            fn() => self::try_trigger_forum_nudges($userid, $courseid),
            'forum trigger'
        );
        self::run_trigger_group(
            fn() => self::try_trigger_create_team_catchup($userid, $courseid),
            'create_team catchup'
        );
    }

    /**
     * Try to trigger welcome_back or next_steps nudges.
     * Welcome-Back has priority; Next-Steps only triggers if Welcome-Back didn't.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private static function try_trigger_welcome_back_and_next_steps(int $userid, int $courseid): void {
        // 1. Welcome-Back Trigger first (has priority over Next-Steps).
        $trigger = new course_viewed($courseid, $userid);
        $welcomebacktriggered = false;
        if (nudge_rules::can_trigger('welcome_back', $userid, $courseid) && $trigger->check()) {
            $trigger->trigger_nudge();
            $welcomebacktriggered = true;
        }

        // 2. Next-Steps only if Welcome-Back did not trigger.
        if (!$welcomebacktriggered) {
            $triggerns = new old_login_next_steps($courseid, $userid);
            if (nudge_rules::can_trigger('next_steps', $userid, $courseid) && $triggerns->check()) {
                $triggerns->trigger_nudge();
            }

            // Check if active next_steps nudge should be deactivated after 3 page views.
            next_steps::deactivate_after_page_views($userid, $courseid);
        }
    }

    /**
     * Try to trigger exam-related nudges.
     * Exam nudges are mutually exclusive (only one exam nudge at a time).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private static function try_trigger_exam_nudges(int $userid, int $courseid): void {
        // 3. Exam Prep Activate (Nudge 5.0) - prompts for exam date/type.
        $triggerexam = new exam_prep_activate_trigger($courseid, $userid);
        if (nudge_rules::can_trigger('exam_prep_activate', $userid, $courseid) && $triggerexam->check()) {
            $triggerexam->trigger_nudge();
        }

        // 4. Exam Personal (Nudge 5.1) - T-14 & T-3 milestones.
        $triggerpersonal = new exam_personal_trigger($courseid, $userid);
        if (nudge_rules::can_trigger('exam_personal', $userid, $courseid) && $triggerpersonal->check()) {
            $triggerpersonal->trigger_nudge();
        }

        // 5. Exam Generic (Nudge 5.2) - generic fallback from week 12+.
        $triggergeneric = new exam_generic_trigger($courseid, $userid);
        if (nudge_rules::can_trigger('exam_generic', $userid, $courseid) && $triggergeneric->check()) {
            $triggergeneric->trigger_nudge();
        }
    }

    /**
     * Try to trigger forum-related nudges with queue handling.
     * Forum nudges: forum_stats, forum_activity, forum_reaction, early_questions.
     * Max one displayed at a time; new ones are queued if one is active.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private static function try_trigger_forum_nudges(int $userid, int $courseid): void {
        // 6. Forum Stats (Nudge 6) - aggregated forum activity.
        $triggerforumstats = new forum_stats_trigger($courseid, $userid);
        if (nudge_rules::can_trigger('forum_stats', $userid, $courseid) !== false && $triggerforumstats->check()) {
            self::handle_forum_nudge_trigger($triggerforumstats, 'forum_stats', $userid, $courseid);
        }

        // 7. Forum Activity (Nudge 7) - encourage posting after silent reading.
        $triggerforumactivity = new forum_activity_trigger($courseid, $userid);
        if (nudge_rules::can_trigger('forum_activity', $userid, $courseid) !== false && $triggerforumactivity->check()) {
            self::handle_forum_nudge_trigger($triggerforumactivity, 'forum_activity', $userid, $courseid);
        }

        // 8. Forum Reaction (Nudge 8) - encourage responding to repeated reads.
        $triggerforumreaction = new forum_reaction_trigger($courseid, $userid);
        if (nudge_rules::can_trigger('forum_reaction', $userid, $courseid) !== false && $triggerforumreaction->check()) {
            self::handle_forum_nudge_trigger($triggerforumreaction, 'forum_reaction', $userid, $courseid);
        }

        // 9. Early Questions (Nudge 9) - encourage asking questions early (week 4 and 9).
        $triggerearlyq = new early_questions_trigger($courseid, $userid);
        if (nudge_rules::can_trigger('early_questions', $userid, $courseid) !== false && $triggerearlyq->check()) {
            self::handle_forum_nudge_trigger($triggerearlyq, 'early_questions', $userid, $courseid);
        }
    }

    /**
     * Catch up on create_team nudge for users who were added to groups before semester start.
     *
     * When groups are populated before the semester begins, the group_member_added event
     * is blocked by the semester guard. On the first course visit after semester start,
     * this method checks whether the user belongs to any group and triggers the
     * create_team nudge if applicable. The trigger's check() ensures this only fires once.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private static function try_trigger_create_team_catchup(int $userid, int $courseid): void {
        global $DB;

        // Only run after semester has started.
        if (nudge::get_current_semester_week() === 0) {
            return;
        }

        $groupid = group_resolver::get_preferred_small_group_id($courseid, $userid);
        if (!$groupid) {
            return;
        }

        $group = $DB->get_record('groups', ['id' => $groupid, 'courseid' => $courseid], 'id', IGNORE_MISSING);
        if (!$group) {
            return;
        }

        $trigger = new group_member_added_trigger((int)$group->id, $userid, $courseid);
        // Check() already verifies: no existing create_team nudge, no saved agreement, etc.
        if ($trigger->check()) {
            $trigger->trigger_nudge();
        }
    }

    /**
     * Handle forum nudge trigger with queue logic.
     * If a forum nudge is active, queue the new one. Otherwise create immediately.
     *
     * @param object $trigger Trigger instance
     * @param string $nudgetype Nudge type name
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private static function handle_forum_nudge_trigger($trigger, string $nudgetype, int $userid, int $courseid): void {
        global $DB;

        // Check if should be queued.
        $shouldqueue = nudge_rules::should_queue_forum_nudge($nudgetype, $userid, $courseid);

        // Always trigger - the nudge write_to_db() will set queueposition=0 by default.
        $nudgeid = $trigger->trigger_nudge();

        if ($shouldqueue && $nudgeid) {
            // Update the just-created nudge to be queued.
            $queuepos = nudge_rules::get_next_forum_queue_position($userid, $courseid);
            $DB->set_field('block_nudger_nudges', 'queueposition', $queuepos, ['id' => $nudgeid]);

            // Enforce queue size limit.
            nudge_rules::enforce_forum_queue_limit($userid, $courseid);
        }
    }

    /**
     * React to group_member_added events.
     *
     * @param group_member_added_event $event
     * @return void
     */
    public static function group_member_added(group_member_added_event $event): void {
        if (!self::is_plugin_ready()) {
            return;
        }

        $ids = self::resolve_group_event($event);
        if ($ids === null) {
            return;
        }
        [$groupid, $userid, $courseid] = $ids;

        // Check if user has disabled nudges for this course.
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return;
        }

        // Block create_team nudge before semester start (groups may be filled early).
        if (nudge::get_current_semester_week() === 0) {
            return;
        }

        try {
            $trigger = new group_member_added_trigger($groupid, $userid, $courseid);
            if ($trigger->check()) {
                $trigger->trigger_nudge();
            }
        } catch (\Throwable $e) {
            debugging('block_nudger: group_member_added trigger error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * React to forum post_created events (Nudge 10: Lecture Active).
     *
     * When a teacher posts in a forum, create nudges for all eligible students.
     * When a student views a forum post, deactivate welcome_back nudge.
     *
     * @param forum_post_created_event $event
     * @return void
     */
    public static function forum_post_created(forum_post_created_event $event): void {
        if (!self::is_plugin_ready()) {
            return;
        }

        $courseid = (int)($event->courseid ?? 0);
        $userid = (int)($event->userid ?? 0);
        $postid = (int)($event->objectid ?? 0);
        $discussionid = (int)($event->other['discussionid'] ?? 0);
        $forumid = (int)($event->other['forumid'] ?? 0);
        $postcreated = (int)($event->timecreated ?? time());

        if ($courseid <= 0 || $userid <= 0 || $postid <= 0) {
            return;
        }

        if (!self::should_process_course($courseid)) {
            return;
        }

        // Check if user is a teacher or student.
        $context = context_course::instance($courseid);
        $isteacher = has_capability('moodle/grade:viewall', $context, $userid);

        if ($isteacher) {
            try {
                // Teacher post: Create lecture_active nudges for eligible students.
                lecture_active_trigger::create_for_eligible_students(
                    $courseid,
                    $userid,
                    $postid,
                    $discussionid,
                    $forumid,
                    $postcreated
                );
            } catch (\Throwable $e) {
                debugging('block_nudger: lecture_active trigger error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    /**
     * React to course_module_viewed events.
     * Deactivates welcome_back nudges when user views course content (materials, forums).
     *
     * @param course_module_viewed $event
     * @return void
     */
    public static function course_module_viewed(course_module_viewed $event): void {
        if (!self::is_plugin_ready()) {
            return;
        }

        $courseid = (int)($event->courseid ?? 0);
        $userid = (int)($event->userid ?? 0);

        if ($courseid <= 0 || $userid <= 0) {
            return;
        }

        if (!self::should_process_course($courseid)) {
            return;
        }

        // Check if user has disabled nudges for this course.
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return;
        }

        // Deactivate welcome_back nudge when viewing course content.
        try {
            welcome_back::deactivate_on_interaction($userid, $courseid);
        } catch (\Throwable $e) {
            debugging('block_nudger: course_module_viewed handler error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * React to assignment submission events.
     * Deactivates welcome_back nudges when user submits an assignment.
     *
     * @param assessable_submitted $event
     * @return void
     */
    public static function submission_created(assessable_submitted $event): void {
        if (!self::is_plugin_ready()) {
            return;
        }

        $courseid = (int)($event->courseid ?? 0);
        $userid = (int)($event->userid ?? 0);

        if ($courseid <= 0 || $userid <= 0) {
            return;
        }

        if (!self::should_process_course($courseid)) {
            return;
        }

        // Check if user has disabled nudges for this course.
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return;
        }

        // Deactivate welcome_back nudge on submission.
        try {
            welcome_back::deactivate_on_interaction($userid, $courseid);
        } catch (\Throwable $e) {
            debugging('block_nudger: submission_created handler error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * React to course_module_updated events.
     * Tracks when a course module becomes visible to students.
     * Records the timestamp in block_nudger_visibility table.
     *
     * @param course_module_updated_event $event
     * @return void
     */
    public static function course_module_updated(course_module_updated_event $event): void {
        if (!self::is_plugin_ready()) {
            return;
        }

        $cmid = (int)($event->objectid ?? 0);
        $courseid = (int)($event->courseid ?? 0);

        if ($cmid <= 0 || $courseid <= 0) {
            return;
        }

        if (!self::should_process_course($courseid)) {
            return;
        }

        try {
            self::track_module_visibility($cmid, $courseid);
        } catch (\Throwable $e) {
            debugging('block_nudger: course_module_updated handler error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Record the first time a course module becomes visible to students
     * in the block_nudger_visibility table. Subsequent updates are ignored.
     *
     * @param int $cmid Course module ID
     * @param int $courseid Course ID
     * @return void
     */
    private static function track_module_visibility(int $cmid, int $courseid): void {
        global $DB;

        // Get the course module record to check current visibility.
        $cm = $DB->get_record('course_modules', ['id' => $cmid], 'id, visible');
        if (!$cm || (int)$cm->visible !== 1) {
            return;
        }

        // Already tracked? We want the first time it became visible.
        if ($DB->record_exists('block_nudger_visibility', ['cmid' => $cmid])) {
            return;
        }

        $record = new stdClass();
        $record->cmid = $cmid;
        $record->courseid = $courseid;
        $record->timevisible = time();

        $DB->insert_record('block_nudger_visibility', $record);
    }

    /**
     * React to group_member_removed events.
     * Deactivates create_team nudges and dismisses team agreements for the removed user.
     *
     * @param group_member_removed_event $event
     * @return void
     */
    public static function group_member_removed(group_member_removed_event $event): void {
        global $DB;

        if (!self::is_plugin_ready()) {
            return;
        }

        $ids = self::resolve_group_event($event);
        if ($ids === null) {
            return;
        }
        [$groupid, $userid] = $ids;

        try {
            // Deactivate any active create_team nudges for this user+group.
            $DB->set_field_select(
                'block_nudger_nudges',
                'state',
                nudge::STATE_INACTIVE,
                'userid = :userid AND groupid = :groupid AND nudgetype = :nudgetype AND state = :state',
                [
                    'userid' => $userid,
                    'groupid' => $groupid,
                    'nudgetype' => 'create_team',
                    'state' => nudge::STATE_ACTIVE,
                ]
            );

            // Team agreement is shared (per-group), so we do NOT dismiss it when a member leaves.
            // The agreement stays visible for remaining group members.
        } catch (\Throwable $e) {
            debugging('block_nudger: group_member_removed handler error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Clean up plugin data when a user is deleted.
     * Removes nudges and exam settings for the deleted user.
     * User preferences are cleaned up automatically by Moodle core.
     *
     * @param user_deleted_event $event
     * @return void
     */
    public static function user_deleted(user_deleted_event $event): void {
        global $DB;

        if (during_initial_install()) {
            return;
        }

        $userid = (int)($event->objectid ?? 0);
        if ($userid <= 0) {
            return;
        }

        try {
            $DB->delete_records('block_nudger_nudges', ['userid' => $userid]);
            $DB->delete_records('block_nudger_exam_settings', ['userid' => $userid]);
        } catch (\Throwable $e) {
            debugging('block_nudger: user_deleted cleanup error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Clean up all plugin data when a course is deleted.
     * Removes nudges, team agreements, exam settings, and visibility records.
     *
     * @param course_deleted_event $event
     * @return void
     */
    public static function course_deleted(course_deleted_event $event): void {
        global $DB;

        if (during_initial_install()) {
            return;
        }

        $courseid = (int)($event->objectid ?? 0);
        if ($courseid <= 0) {
            return;
        }

        try {
            $DB->delete_records('block_nudger_nudges', ['courseid' => $courseid]);
            $DB->delete_records('block_nudger_team_agreements', ['courseid' => $courseid]);
            $DB->delete_records('block_nudger_exam_settings', ['courseid' => $courseid]);
            $DB->delete_records('block_nudger_visibility', ['courseid' => $courseid]);
        } catch (\Throwable $e) {
            debugging('block_nudger: course_deleted cleanup error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Clean up plugin data when a group is deleted.
     * Removes nudges with the group and associated team agreements.
     *
     * @param group_deleted_event $event
     * @return void
     */
    public static function group_deleted(group_deleted_event $event): void {
        global $DB;

        if (during_initial_install()) {
            return;
        }

        $groupid = (int)($event->objectid ?? 0);
        if ($groupid <= 0) {
            return;
        }

        try {
            $DB->delete_records('block_nudger_nudges', ['groupid' => $groupid]);
            $DB->delete_records('block_nudger_team_agreements', ['groupid' => $groupid]);
        } catch (\Throwable $e) {
            debugging('block_nudger: group_deleted cleanup error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
