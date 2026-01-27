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
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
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
        global $DB;

        // First check: maximum 2 active nudges allowed (global limit).
        $activecount = self::count_active_nudges($userid, $courseid);

        if ($activecount >= self::MAX_ACTIVE_NUDGES) {
            return 'queue'; // Queue if already at maximum active nudges limit.
        }

        // Check inactivity group: welcome_back has precedence, next_steps gets queued.
        if ($nudgetype === 'next_steps') {
            $welcomebackexists = $DB->record_exists_sql(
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
            if ($welcomebackexists) {
                return 'queue'; // Queue next_steps when welcome_back is active.
            }
        }

        // Check exam group: only one exam nudge allowed.
        if (in_array($nudgetype, self::GROUP_EXAM)) {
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
                    return false; // Another exam nudge is already active.
                }
            }
        }

        // Forum group handled separately via handle_forum_queue().
        return true;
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
        $activeforum = $DB->record_exists_sql(
            "SELECT id FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND (queueposition = 0 OR queueposition IS NULL)
               AND (" .
                implode(' OR ', array_map(
                    fn($type) => $DB->sql_compare_text('nudgetype') . " = '" . $type . "'",
                    self::GROUP_FORUM
                )) .
            ")",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ]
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
        $maxpos = $DB->get_field_sql(
            "SELECT MAX(queueposition)
             FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND queueposition > 0
               AND (" .
                implode(' OR ', array_map(
                    fn($type) => $DB->sql_compare_text('nudgetype') . " = '" . $type . "'",
                    self::GROUP_FORUM
                )) .
            ")",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ]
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

        $queuedcount = $DB->count_records_sql(
            "SELECT COUNT(*)
             FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND queueposition > 0
               AND (" .
                implode(' OR ', array_map(
                    fn($type) => $DB->sql_compare_text('nudgetype') . " = '" . $type . "'",
                    self::GROUP_FORUM
                )) .
            ")",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ]
        );

        if ($queuedcount > self::MAX_QUEUE_SIZE) {
            // Delete oldest queued nudge (lowest timecreated).
            $oldest = $DB->get_record_sql(
                "SELECT id
                 FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND state = :state
                   AND queueposition > 0
                   AND (" .
                    implode(' OR ', array_map(
                        fn($type) => $DB->sql_compare_text('nudgetype') . " = '" . $type . "'",
                        self::GROUP_FORUM
                    )) .
                ")
                 ORDER BY timecreated ASC
                 LIMIT 1",
                [
                    'userid' => $userid,
                    'courseid' => $courseid,
                    'state' => nudge::STATE_ACTIVE,
                ],
                IGNORE_MULTIPLE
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
            $oldest = $DB->get_record_sql(
                "SELECT id
                 FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND state = :state
                   AND queueposition > 0
                 ORDER BY timecreated ASC
                 LIMIT 1",
                [
                    'userid' => $userid,
                    'courseid' => $courseid,
                    'state' => nudge::STATE_ACTIVE,
                ],
                IGNORE_MULTIPLE
            );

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
     * Clear forum cooldown for a user in a course.
     * Used when cooldown should be reset (e.g., manual override).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    public static function clear_forum_cooldown(int $userid, int $courseid): void {
        unset_user_preference("block_nudger_forum_cooldown_{$courseid}", $userid);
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
     * Clear disabled preference for a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    public static function clear_disabled(int $userid, int $courseid): void {
        unset_user_preference("block_nudger_disabled_{$courseid}", $userid);
    }

    /**
     * Advance forum queue: promote the next queued forum nudge to position 0.
     * Called after a forum nudge is dismissed.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool True if a nudge was promoted, false if queue is empty
     */
    public static function advance_forum_queue(int $userid, int $courseid): bool {
        global $DB;

        // Check if cooldown is active - if yes, don't promote.
        if (self::has_forum_cooldown($userid, $courseid)) {
            return false;
        }

        // Check if any forum nudge is already displayed (position 0).
        $activeforum = $DB->record_exists_sql(
            "SELECT id FROM {block_nudger_nudges}
             WHERE userid = :userid
               AND courseid = :courseid
               AND state = :state
               AND (queueposition = 0 OR queueposition IS NULL)
               AND (" .
                implode(' OR ', array_map(
                    fn($type) => $DB->sql_compare_text('nudgetype') . " = '" . $type . "'",
                    self::GROUP_FORUM
                )) .
            ")",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ]
        );

        if ($activeforum) {
            return false; // Forum nudge already displayed.
        }

        // Find the next queued forum nudge (lowest queueposition > 0).
        $sql = "SELECT id, queueposition
                FROM {block_nudger_nudges}
                WHERE userid = :userid
                  AND courseid = :courseid
                  AND state = :state
                  AND queueposition > 0
                  AND (" .
                    implode(' OR ', array_map(
                        fn($type) => $DB->sql_compare_text('nudgetype') . " = '" . $type . "'",
                        self::GROUP_FORUM
                    )) .
                ")
                ORDER BY queueposition ASC, timecreated ASC
                LIMIT 1";

        $nextnudge = $DB->get_record_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
            'state' => nudge::STATE_ACTIVE,
        ], IGNORE_MULTIPLE);

        if (!$nextnudge) {
            return false; // Queue is empty.
        }

        // Promote to position 0 (displayed).
        $DB->update_record('block_nudger_nudges', [
            'id' => $nextnudge->id,
            'queueposition' => 0,
            'timemodified' => time(),
        ]);

        return true;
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
        $activecount = self::count_active_nudges($userid, $courseid);
        if ($activecount >= self::MAX_ACTIVE_NUDGES) {
            return false; // No space for promotion.
        }

        // Find the next queued nudge (lowest queueposition > 0, oldest first).
        $sql = "SELECT *
                FROM {block_nudger_nudges}
                WHERE userid = :userid
                  AND courseid = :courseid
                  AND state = :state
                  AND queueposition > 0
                ORDER BY queueposition ASC, timecreated ASC
                LIMIT 1";

        $nextnudge = $DB->get_record_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
            'state' => nudge::STATE_ACTIVE,
        ], IGNORE_MULTIPLE);

        if (!$nextnudge) {
            return false; // Queue is empty.
        }

        // Re-validate trigger conditions before promoting.
        require_once(__DIR__ . '/../trigger/trigger.php');
        $triggerclass = "block_nudger\\trigger\\{$nextnudge->nudgetype}";

        if (class_exists($triggerclass)) {
            try {
                $trigger = new $triggerclass($userid, $courseid);
                if (!$trigger->check()) {
                    // Trigger conditions no longer met - delete and try next.
                    $DB->delete_records('block_nudger_nudges', ['id' => $nextnudge->id]);
                    // Recursively try next in queue.
                    return self::advance_queue($userid, $courseid);
                }
            } catch (\Exception $e) {
                // If trigger validation fails, delete the nudge.
                $DB->delete_records('block_nudger_nudges', ['id' => $nextnudge->id]);
                return self::advance_queue($userid, $courseid);
            }
        }

        // Promote to position 0 (displayed).
        $DB->update_record('block_nudger_nudges', [
            'id' => $nextnudge->id,
            'queueposition' => 0,
            'timemodified' => time(),
        ]);

        return true;
    }
}
