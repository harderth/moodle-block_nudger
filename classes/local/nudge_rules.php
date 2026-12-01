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

use block_nudger\nudge\nudge;

/**
 * Centralized rules for nudge exclusions, priorities, and queue management.
 *
 * This class handles:
 * - Exclusion groups (inactivity, exam, forum) to prevent conflicting nudges
 * - Global queue system with 72h cooldown for all nudges
 * - Maximum 2 active nudges per user/course
 * - Nudge coexistence rules based on requirements
 *
 * @package     block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class nudge_rules {
    /**
     * Inactivity nudge group.
     * Only one can be active; welcome_back has precedence over next_steps.
     */
    public const GROUP_INACTIVITY = ['welcome_back', 'next_steps'];

    /**
     * Exam nudge group.
     * Mutually exclusive - only one exam nudge can be active at a time.
     */
    public const GROUP_EXAM = ['exam_prep_activate', 'exam_personal', 'exam_generic'];

    /**
     * Forum nudge group.
     * Special queue behavior: max one displayed at a time, others queue.
     */
    public const GROUP_FORUM = ['forum_stats', 'forum_activity', 'forum_reaction', 'early_questions', 'lecture_active'];

    /**
     * Maximum number of nudges that can be queued per user/course.
     */
    private const MAX_QUEUE_SIZE = 5;

    /**
     * Forum cooldown period in seconds (48 hours).
     */
    private const FORUM_COOLDOWN_SECONDS = 48 * HOURSECS;

    /**
     * Global cooldown period in hours (72 hours).
     */
    private const COOLDOWN_HOURS = 72;

    /**
     * Maximum number of active nudges allowed per user/course at the same time.
     */
    private const MAX_ACTIVE_NUDGES = 2;

    /**
     * Count active nudges for a user in a course (queueposition = 0 or NULL).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of active nudges
     */
    public static function count_active_nudges(int $userid, int $courseid): int {
        global $DB;
        return $DB->count_records_sql(
            "SELECT COUNT(*)
             FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND (queueposition = 0 OR queueposition IS NULL)",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ]
        );
    }

    /**
     * Check if a nudge can be triggered given current active nudges and exclusion rules.
     *
     * @param string $nudgetype The nudge type to check
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool|string True if nudge can be triggered, 'queue' if should be queued, false if blocked
     */
    public static function can_trigger(string $nudgetype, int $userid, int $courseid) {
        if (!event_observer::should_process_course($courseid)) {
            return;
        }

        // Block all nudge creation before semester start.
        if (nudge::get_current_semester_week() === 0) {
            return false;
        }

        // First check: maximum 2 active nudges allowed (global limit).
        if (self::count_active_nudges($userid, $courseid) >= self::MAX_ACTIVE_NUDGES) {
            return 'queue'; // Queue if already at maximum active nudges limit.
        }

        // Inactivity group: welcome_back has precedence, next_steps gets queued.
        if (self::is_queued_behind_welcome_back($nudgetype, $userid, $courseid)) {
            return 'queue';
        }

        // Exam group: only one exam nudge allowed.
        if (self::is_blocked_by_exam_group($nudgetype, $userid, $courseid)) {
            return false;
        }

        // Forum group: forum-specific cooldown (48h) and global cooldown.
        if (self::is_blocked_by_forum_cooldowns($nudgetype, $userid, $courseid)) {
            return false;
        }

        return true;
    }

    /**
     * Check whether a next_steps nudge must be queued because a
     * welcome_back nudge is currently displayed.
     *
     * @param string $nudgetype The nudge type to check
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool
     */
    private static function is_queued_behind_welcome_back(string $nudgetype, int $userid, int $courseid): bool {
        global $DB;

        if ($nudgetype !== 'next_steps') {
            return false;
        }
        return $DB->record_exists_sql(
            "SELECT id FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
               AND state = :state
               AND (queueposition = 0 OR queueposition IS NULL)",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'nudgetype' => 'welcome_back',
                'state' => nudge::STATE_ACTIVE,
            ]
        );
    }

    /**
     * Check whether another exam nudge is already active (exam nudges
     * are mutually exclusive).
     *
     * @param string $nudgetype The nudge type to check
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool
     */
    private static function is_blocked_by_exam_group(string $nudgetype, int $userid, int $courseid): bool {
        global $DB;

        if (!in_array($nudgetype, self::GROUP_EXAM)) {
            return false;
        }
        foreach (self::GROUP_EXAM as $examtype) {
            if ($examtype === $nudgetype) {
                continue; // Don't check against itself.
            }
            $examexists = $DB->record_exists_sql(
                "SELECT id FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state",
                [
                    'userid' => $userid,
                    'courseid' => $courseid,
                    'nudgetype' => $examtype,
                    'state' => nudge::STATE_ACTIVE,
                ]
            );
            if ($examexists) {
                return true; // Another exam nudge is already active.
            }
        }
        return false;
    }

    /**
     * Check whether a forum nudge is blocked by the forum-specific (48h)
     * or the global cooldown.
     *
     * @param string $nudgetype The nudge type to check
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool
     */
    private static function is_blocked_by_forum_cooldowns(string $nudgetype, int $userid, int $courseid): bool {
        if (!in_array($nudgetype, self::GROUP_FORUM)) {
            return false;
        }
        return self::has_forum_cooldown($userid, $courseid) || self::has_cooldown($userid, $courseid);
    }

    /**
     * Check if a forum nudge should be queued.
     * If a forum nudge is already displayed, queue the new one.
     * If no forum nudge displayed and cooldown expired, allow display.
     *
     * @param string $nudgetype Forum nudge type
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool True if nudge was queued, false if it can be displayed immediately
     */
    public static function should_queue_forum_nudge(string $nudgetype, int $userid, int $courseid): bool {
        global $DB;

        if (!in_array($nudgetype, self::GROUP_FORUM)) {
            return false; // Not a forum nudge.
        }

        // Check if forum cooldown is active.
        if (self::has_forum_cooldown($userid, $courseid)) {
            return true; // Must queue due to cooldown.
        }

        // Check if any forum nudge is currently displayed (queueposition = 0).
        [$forumsql, $forumparams] = self::get_forum_type_sql('ftype');
        $activeforum = $DB->record_exists_sql(
            "SELECT id FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND (queueposition = 0 OR queueposition IS NULL)
               AND ($forumsql)",
            array_merge([
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ], $forumparams)
        );

        return $activeforum; // Queue if active forum nudge exists.
    }

    /**
     * Get the next queue position for a forum nudge.
     * Returns the position in queue (1-based).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Next queue position
     */
    public static function get_next_forum_queue_position(int $userid, int $courseid): int {
        global $DB;

        // Get max queueposition for forum nudges.
        [$forumsql, $forumparams] = self::get_forum_type_sql('ftype');
        $maxpos = $DB->get_field_sql(
            "SELECT MAX(queueposition)
             FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND queueposition > 0
               AND ($forumsql)",
            array_merge([
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ], $forumparams)
        );

        return ($maxpos === false || $maxpos === null) ? 1 : (int)$maxpos + 1;
    }

    /**
     * Get the next queue position for any nudge type.
     * Returns the position in queue (1-based).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Next queue position
     */
    public static function get_next_queue_position(int $userid, int $courseid): int {
        global $DB;

        // Get max queueposition for all nudges.
        $maxpos = $DB->get_field_sql(
            "SELECT MAX(queueposition)
             FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND queueposition > 0",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ]
        );

        return ($maxpos === false || $maxpos === null) ? 1 : (int)$maxpos + 1;
    }

    /**
     * Enforce forum queue size limit.
     * If queue exceeds MAX_QUEUE_SIZE, delete the oldest queued nudge.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    public static function enforce_forum_queue_limit(int $userid, int $courseid): void {
        global $DB;

        [$forumsql1, $forumparams1] = self::get_forum_type_sql('ftype1');
        $queuedcount = $DB->count_records_sql(
            "SELECT COUNT(*)
             FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND queueposition > 0
               AND ($forumsql1)",
            array_merge([
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ], $forumparams1)
        );

        if ($queuedcount > self::MAX_QUEUE_SIZE) {
            // Delete oldest queued nudge (lowest timecreated).
            [$forumsql2, $forumparams2] = self::get_forum_type_sql('ftype2');
            $oldest = $DB->get_record_sql(
                "SELECT id
                 FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND state = :state
                   AND queueposition > 0
                   AND ($forumsql2)
                 ORDER BY timecreated ASC",
                array_merge([
                    'userid' => $userid,
                    'courseid' => $courseid,
                    'state' => nudge::STATE_ACTIVE,
                ], $forumparams2)
            );

            if ($oldest) {
                $DB->delete_records('block_nudger_nudges', ['id' => $oldest->id]);
            }
        }
    }

    /**
     * Enforce global queue size limit for all nudge types.
     * If queue exceeds MAX_QUEUE_SIZE, delete the oldest queued nudge.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    public static function enforce_queue_limit(int $userid, int $courseid): void {
        global $DB;

        $queuedcount = $DB->count_records_sql(
            "SELECT COUNT(*)
             FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND queueposition > 0",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ]
        );

        if ($queuedcount > self::MAX_QUEUE_SIZE) {
            // Delete oldest queued nudge (lowest timecreated).
            $records = $DB->get_records_sql(
                "SELECT id
                 FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND state = :state
                   AND queueposition > 0
                 ORDER BY timecreated ASC, id ASC",
                [
                    'userid' => $userid,
                    'courseid' => $courseid,
                    'state' => nudge::STATE_ACTIVE,
                ],
                0,
                1
            );
            $oldest = reset($records);

            if ($oldest) {
                $DB->delete_records('block_nudger_nudges', ['id' => $oldest->id]);
            }
        }
    }

    /**
     * Set forum cooldown for a user in a course.
     * Stores timestamp in user preferences.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    public static function set_forum_cooldown(int $userid, int $courseid): void {
        $cooldownuntil = time() + self::FORUM_COOLDOWN_SECONDS;
        set_user_preference("block_nudger_forum_cooldown_{$courseid}", $cooldownuntil, $userid);
    }

    /**
     * Check if forum cooldown is active for a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool True if cooldown is active (48h not yet passed)
     */
    public static function has_forum_cooldown(int $userid, int $courseid): bool {
        $cooldownuntil = get_user_preferences("block_nudger_forum_cooldown_{$courseid}", 0, $userid);
        return time() < (int)$cooldownuntil;
    }

    /**
     * Set global cooldown for a user in a course (72 hours).
     * Applies to all nudge types after dismissal.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    public static function set_cooldown(int $userid, int $courseid): void {
        $cooldownuntil = time() + (self::COOLDOWN_HOURS * HOURSECS);
        set_user_preference("block_nudger_cooldown_{$courseid}", $cooldownuntil, $userid);
    }

    /**
     * Check if global cooldown is active for a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool True if cooldown is active (72h not yet passed)
     */
    public static function has_cooldown(int $userid, int $courseid): bool {
        $cooldownuntil = get_user_preferences("block_nudger_cooldown_{$courseid}", 0, $userid);
        return time() < (int)$cooldownuntil;
    }

    /**
     * Clear global cooldown for a user in a course.
     * Used when cooldown should be reset (e.g., manual override).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    public static function clear_cooldown(int $userid, int $courseid): void {
        unset_user_preference("block_nudger_cooldown_{$courseid}", $userid);
    }

    /**
     * Check if user has disabled nudges for a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool True if user disabled nudges in this course
     */
    public static function is_disabled(int $userid, int $courseid): bool {
        $disabled = get_user_preferences("block_nudger_disabled_{$courseid}", 0, $userid);
        return (bool)$disabled;
    }

    /**
     * Set disabled state for user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param bool $disabled True to disable, false to enable
     * @return void
     */
    public static function set_disabled(int $userid, int $courseid, bool $disabled): void {
        set_user_preference("block_nudger_disabled_{$courseid}", $disabled ? 1 : 0, $userid);
    }

    /**
     * Build parameterized SQL fragment for matching forum nudge types.
     *
     * @param string $prefix Named parameter prefix to avoid collisions
     * @return array [$sql, $params] where $sql is the condition and $params the bound values
     */
    private static function get_forum_type_sql(string $prefix = 'ftype'): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::GROUP_FORUM, SQL_PARAMS_NAMED, $prefix);
        $sql = $DB->sql_compare_text('nudgetype') . " $insql";
        return [$sql, $params];
    }

    /**
     * Advance global queue: promote the next queued nudge to position 0.
     * Called after any nudge is dismissed (after cooldown expires).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool True if a nudge was promoted, false if queue is empty or conditions not met
     */
    public static function advance_queue(int $userid, int $courseid): bool {
        global $DB;

        // Check if cooldown is active - if yes, don't promote.
        if (self::has_cooldown($userid, $courseid)) {
            return false;
        }

        // Check if there's space (less than MAX_ACTIVE_NUDGES).
        if (self::count_active_nudges($userid, $courseid) >= self::MAX_ACTIVE_NUDGES) {
            return false; // No space for promotion.
        }

        $attempts = 0;
        while ($attempts < self::MAX_QUEUE_SIZE) {
            $attempts++;

            // Find the next queued nudge (lowest queueposition > 0, oldest first).
            $sql = "SELECT *
                    FROM {block_nudger_nudges}
                    WHERE userid = :userid
                      AND courseid = :courseid
                      AND state = :state
                      AND queueposition > 0
                    ORDER BY queueposition ASC, timecreated ASC";

            $nextnudge = $DB->get_record_sql($sql, [
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ], IGNORE_MULTIPLE);

            if (!$nextnudge) {
                return false; // Queue is empty.
            }

            if (!self::revalidate_queued_nudge($nextnudge, $userid, $courseid)) {
                continue; // Conditions no longer met - nudge was deleted, try next.
            }

            // Race guard: check if already promoted by concurrent advance_queue call.
            $current = $DB->get_record('block_nudger_nudges', ['id' => $nextnudge->id]);
            if (!$current || (int)$current->queueposition === 0) {
                continue;
            }

            // Promote to position 0 (displayed).
            $DB->update_record('block_nudger_nudges', [
                'id' => $nextnudge->id,
                'queueposition' => 0,
                'timemodified' => time(),
            ]);

            return true;
        }

        return false;
    }

    /**
     * Re-validate the trigger conditions of a queued nudge before promoting it.
     * Deletes the nudge and returns false when its conditions are no longer met
     * or the trigger check throws.
     *
     * @param \stdClass $nudge Queued nudge record
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool True if the nudge may be promoted
     */
    private static function revalidate_queued_nudge(\stdClass $nudge, int $userid, int $courseid): bool {
        global $DB;

        require_once(__DIR__ . '/../trigger/trigger.php');
        $triggermap = [
            'group_activity_reminder' => 'group_inactivity',
            'create_team' => 'group_member_added',
            'next_steps' => 'old_login_next_steps',
            'welcome_back' => 'course_viewed',
        ];
        $triggername = $triggermap[$nudge->nudgetype] ?? $nudge->nudgetype;
        $triggerclass = "block_nudger\\trigger\\{$triggername}";

        if (!class_exists($triggerclass)) {
            return true;
        }

        try {
            // Group triggers need (groupid, userid, courseid).
            if (!empty($nudge->groupid) && in_array($triggername, ['group_inactivity', 'group_member_added'])) {
                $trigger = new $triggerclass((int)$nudge->groupid, $userid, $courseid);
            } else {
                $trigger = new $triggerclass($courseid, $userid);
            }
            if (!$trigger->check()) {
                // Trigger conditions no longer met - delete and try next.
                $DB->delete_records('block_nudger_nudges', ['id' => $nudge->id]);
                return false;
            }
        } catch (\Exception $e) {
            // If trigger validation fails, delete the nudge.
            $DB->delete_records('block_nudger_nudges', ['id' => $nudge->id]);
            return false;
        }

        return true;
    }
}
