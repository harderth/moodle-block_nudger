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
use block_nudger\nudge\nudge;
use mod_forum\event\post_created as forum_post_created_event;
use mod_assign\event\assessable_submitted;
use stdClass;
use context_course;

/**
 * Event observers for block_nudger.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class event_observer {
    /**
     * React to course_viewed events.
     *
     * @param course_viewed_event $event
     * @return void
     */
    public static function course_viewed(course_viewed_event $event): void {
        if (during_initial_install()) {
            return;
        }
        if (!get_config('block_nudger', 'version')) {
            return;
        }

        $courseid = (int)($event->courseid ?? $event->objectid ?? 0);
        $userid = (int)($event->userid ?? 0);
        if ($courseid <= 0 || $userid <= 0) {
            return;
        }

        // Check if user has disabled nudges for this course.
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return;
        }

        // Trigger nudges in priority order.
        self::try_trigger_welcome_back_and_next_steps($userid, $courseid);
        self::try_trigger_exam_nudges($userid, $courseid);
        self::try_trigger_forum_nudges($userid, $courseid);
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
        if ($triggerforumstats->check()) {
            self::handle_forum_nudge_trigger($triggerforumstats, 'forum_stats', $userid, $courseid);
        }

        // 7. Forum Activity (Nudge 7) - encourage posting after silent reading.
        $triggerforumactivity = new forum_activity_trigger($courseid, $userid);
        if ($triggerforumactivity->check()) {
            self::handle_forum_nudge_trigger($triggerforumactivity, 'forum_activity', $userid, $courseid);
        }

        // 8. Forum Reaction (Nudge 8) - encourage responding to repeated reads.
        $triggerforumreaction = new forum_reaction_trigger($courseid, $userid);
        if ($triggerforumreaction->check()) {
            self::handle_forum_nudge_trigger($triggerforumreaction, 'forum_reaction', $userid, $courseid);
        }

        // 9. Early Questions (Nudge 9) - encourage asking questions early (week 4 and 9).
        $triggerearlyquestions = new early_questions_trigger($courseid, $userid);
        if ($triggerearlyquestions->check()) {
            self::handle_forum_nudge_trigger($triggerearlyquestions, 'early_questions', $userid, $courseid);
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
        global $DB;

        if (during_initial_install()) {
            return;
        }
        if (!get_config('block_nudger', 'version')) {
            return;
        }

        $groupid = (int)($event->objectid ?? 0);
        $userid = (int)($event->relateduserid ?? 0);
        $courseid = (int)($event->courseid ?? 0);
        if ($courseid <= 0 && $groupid > 0) {
            $courseid = (int)$DB->get_field('groups', 'courseid', ['id' => $groupid]);
        }
        if ($groupid <= 0 || $userid <= 0 || $courseid <= 0) {
            return;
        }

        // Check if user has disabled nudges for this course.
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return;
        }

        $trigger = new group_member_added_trigger($groupid, $userid, $courseid);
        if ($trigger->check()) {
            $trigger->trigger_nudge();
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
        global $DB;

        if (during_initial_install()) {
            return;
        }
        if (!get_config('block_nudger', 'version')) {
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

        // Check if user has disabled nudges for this course.
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return;
        }

        // Check if user is a teacher or student.
        $context = context_course::instance($courseid);
        $isteacher = has_capability('moodle/course:update', $context, $userid);

        if ($isteacher) {
            // Teacher post: Create lecture_active nudges for eligible students.
            lecture_active_trigger::create_for_eligible_students(
                $courseid,
                $userid,
                $postid,
                $discussionid,
                $forumid,
                $postcreated
            );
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
        if (during_initial_install()) {
            return;
        }
        if (!get_config('block_nudger', 'version')) {
            return;
        }

        $courseid = (int)($event->courseid ?? 0);
        $userid = (int)($event->userid ?? 0);

        if ($courseid <= 0 || $userid <= 0) {
            return;
        }

        // Check if user has disabled nudges for this course.
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return;
        }

        // Deactivate welcome_back nudge when viewing course content.
        welcome_back::deactivate_on_interaction($userid, $courseid);
    }

    /**
     * React to assignment submission events.
     * Deactivates welcome_back nudges when user submits an assignment.
     *
     * @param assessable_submitted $event
     * @return void
     */
    public static function submission_created(assessable_submitted $event): void {
        if (during_initial_install()) {
            return;
        }
        if (!get_config('block_nudger', 'version')) {
            return;
        }

        $courseid = (int)($event->courseid ?? 0);
        $userid = (int)($event->userid ?? 0);

        if ($courseid <= 0 || $userid <= 0) {
            return;
        }

        // Check if user has disabled nudges for this course.
        if (nudge_rules::is_disabled($userid, $courseid)) {
            return;
        }

        // Deactivate welcome_back nudge on submission.
        welcome_back::deactivate_on_interaction($userid, $courseid);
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
        global $DB;

        if (during_initial_install()) {
            return;
        }
        if (!get_config('block_nudger', 'version')) {
            return;
        }

        $cmid = (int)($event->objectid ?? 0);
        $courseid = (int)($event->courseid ?? 0);

        if ($cmid <= 0 || $courseid <= 0) {
            return;
        }

        // Get the course module record to check current visibility.
        $cm = $DB->get_record('course_modules', ['id' => $cmid], 'id, visible');
        if (!$cm) {
            return;
        }

        // Only track when module is now visible.
        if ((int)$cm->visible !== 1) {
            return;
        }

        // Check if we already have a visibility record for this module.
        $existingrecord = $DB->get_record('block_nudger_visibility', ['cmid' => $cmid]);

        if ($existingrecord) {
            // Already tracked, no need to update (we want the first time it became visible).
            return;
        }

        // Insert new visibility tracking record.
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

        if (during_initial_install()) {
            return;
        }
        if (!get_config('block_nudger', 'version')) {
            return;
        }

        $groupid = (int)($event->objectid ?? 0);
        $userid = (int)($event->relateduserid ?? 0);
        $courseid = (int)($event->courseid ?? 0);
        if ($courseid <= 0 && $groupid > 0) {
            $courseid = (int)$DB->get_field('groups', 'courseid', ['id' => $groupid]);
        }
        if ($groupid <= 0 || $userid <= 0 || $courseid <= 0) {
            return;
        }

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

        // Dismiss the team agreement for this user+group.
        $DB->set_field_select(
            'block_nudger_team_agreements',
            'status',
            'dismissed',
            'userid = :userid AND groupid = :groupid AND status = :status',
            [
                'userid' => $userid,
                'groupid' => $groupid,
                'status' => 'saved',
            ]
        );
    }
}
