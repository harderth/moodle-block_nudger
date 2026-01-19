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
use core\event\course_viewed as course_viewed_event;
use core\event\group_member_added as group_member_added_event;
use mod_forum\event\post_created as forum_post_created_event;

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

        // 1. Welcome-Back Trigger first (has priority over Next-Steps).
        $trigger = new course_viewed($courseid, $userid);
        $welcomebacktriggered = false;
        if ($trigger->check()) {
            $trigger->trigger_nudge();
            $welcomebacktriggered = true;
        }

        // 2. Next-Steps only if Welcome-Back did not trigger.
        if (!$welcomebacktriggered) {
            $triggerns = new old_login_next_steps($courseid, $userid);
            if ($triggerns->check()) {
                $triggerns->trigger_nudge();
            }
        }

        // 3. Exam Prep Activate (Nudge 5.0) - prompts for exam date/type.
        // This runs independently of Welcome-Back and Next-Steps.
        $triggerexam = new exam_prep_activate_trigger($courseid, $userid);
        if ($triggerexam->check()) {
            $triggerexam->trigger_nudge();
        }

        // 4. Exam Personal (Nudge 5.1) - T-14 & T-3 milestones.
        // Only triggers if user has exam settings and is at T-14 or T-3.
        $triggerpersonal = new exam_personal_trigger($courseid, $userid);
        if ($triggerpersonal->check()) {
            $triggerpersonal->trigger_nudge();
        }

        // 5. Exam Generic (Nudge 5.2) - generic fallback from week 12+.
        // Only triggers if user has NO exam settings and semester is in phase 0.
        $triggergeneric = new exam_generic_trigger($courseid, $userid);
        if ($triggergeneric->check()) {
            $triggergeneric->trigger_nudge();
        }

        // 6. Forum Stats (Nudge 6) - aggregated forum activity.
        $triggerforumstats = new forum_stats_trigger($courseid, $userid);
        if ($triggerforumstats->check()) {
            $triggerforumstats->trigger_nudge();
        }

        // 7. Forum Activity (Nudge 7) - encourage posting after silent reading.
        $triggerforumactivity = new forum_activity_trigger($courseid, $userid);
        if ($triggerforumactivity->check()) {
            $triggerforumactivity->trigger_nudge();
        }

        // 8. Forum Reaction (Nudge 8) - encourage responding to repeated reads.
        $triggerforumreaction = new forum_reaction_trigger($courseid, $userid);
        if ($triggerforumreaction->check()) {
            $triggerforumreaction->trigger_nudge();
        }

        // 9. Early Questions (Nudge 9) - encourage asking questions early (week 4 and 9).
        $triggerearlyquestions = new early_questions_trigger($courseid, $userid);
        if ($triggerearlyquestions->check()) {
            $triggerearlyquestions->trigger_nudge();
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

        $trigger = new group_member_added_trigger($groupid, $userid, $courseid);
        if ($trigger->check()) {
            $trigger->trigger_nudge();
        }
    }

    /**
     * React to forum post_created events (Nudge 10: Lecture Active).
     *
     * When a teacher posts in a forum, create nudges for all eligible students.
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
        $teacherid = (int)($event->userid ?? 0);
        $postid = (int)($event->objectid ?? 0);
        $discussionid = (int)($event->other['discussionid'] ?? 0);
        $forumid = (int)($event->other['forumid'] ?? 0);
        $postcreated = (int)($event->timecreated ?? time());

        if ($courseid <= 0 || $teacherid <= 0 || $postid <= 0) {
            return;
        }

        // Create nudges for all eligible students in batch.
        lecture_active_trigger::create_for_eligible_students(
            $courseid,
            $teacherid,
            $postid,
            $discussionid,
            $forumid,
            $postcreated
        );
    }
}
