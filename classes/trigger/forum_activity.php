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

namespace block_nudger\trigger;

use block_nudger\event\nudge_triggered;
use block_nudger\nudge\forum_activity as forum_activity_nudge;
use block_nudger\nudge\nudge;
use context_course;

/**
 * Trigger for Nudge 7: Forum activity encouragement.
 *
 * @package     block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum_activity extends trigger {
    /**
     * Minimum semester week to trigger this nudge (week 6+).
     */
    private const MIN_SEMESTER_WEEK = 6;

    /**
     * Exclude if last forum view was within this many days.
     */
    private const MIN_DAYS_SINCE_LAST_VIEW = 7;

    // Note: Uses nudge::get_current_semester_week() for consistent week calculation.

    /**
     * User who viewed the course.
     *
     * @var int
     */
    private int $userid;

    /**
     * Create a trigger instance for a specific course and user.
     *
     * @param int $courseid
     * @param int $userid
     */
    public function __construct(int $courseid, int $userid) {
        $this->courseid = $courseid;
        $this->userid = $userid;
    }

    /**
     * Returns the user ID for this trigger.
     *
     * @return int User ID
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * {@inheritDoc}
     *
     * Checks all conditions for forum_activity nudge:
     * - Valid course and user IDs
     * - Semester week >= 6
     * - No active forum_activity nudge exists
     * - Frequency limit not exceeded (1x per semester)
     * - User is in top quartile of forum viewers (cumulative views)
     * - User has 0 posts in forums
     * - No recent forum view within 7 days (last interaction >= 7 days)
     *
     * @return bool
     */
    public function check(): bool {
        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        // Check semester week is >= 6.
        $currentweek = $this->get_current_semester_week();
        if ($currentweek < self::MIN_SEMESTER_WEEK) {
            return false;
        }

        if ($this->has_active_nudge()) {
            return false;
        }

        if (forum_activity_nudge::is_cancelled()) {
            return false;
        }

        // Check if user is in top quartile of viewers.
        if (!$this->is_top_quartile_viewer()) {
            return false;
        }

        // Check if user has no posts.
        if (!$this->has_no_posts()) {
            return false;
        }

        // Check no recent forum view within 7 days.
        if ($this->has_recent_view()) {
            return false;
        }

        return true;
    }

    /**
     * Optional timestamp to use for week calculation (for testing).
     *
     * @var int|null
     */
    private ?int $timestamp = null;

    /**
     * Set a specific timestamp for semester week calculation (for testing).
     *
     * @param int|null $timestamp The timestamp to use, or null for current time
     * @return void
     */
    public function set_timestamp(?int $timestamp): void {
        $this->timestamp = $timestamp;
    }

    /**
     * Calculate the current semester week.
     * Uses the central get_current_semester_week() from the nudge base class.
     *
     * @return int Current week number (0 if semester hasn't started)
     */
    private function get_current_semester_week(): int {
        return nudge::get_current_semester_week($this->timestamp);
    }

    /**
     * Check if user is in the top quartile of forum viewers (cumulative views).
     *
     * @return bool True if user is in top 25% of viewers
     */
    private function is_top_quartile_viewer(): bool {
        global $DB;

        // Get all enrolled students in the course.
        $context = context_course::instance($this->courseid, IGNORE_MISSING);
        if (!$context) {
            return false;
        }

        $enrolledusers = get_enrolled_users($context, '', 0, 'u.id');
        if (empty($enrolledusers)) {
            return false;
        }

        $studentids = array_keys($enrolledusers);

        // Get cumulative forum view counts for all students.
        [$insql, $params] = $DB->get_in_or_equal($studentids, SQL_PARAMS_NAMED);
        $params['courseid'] = $this->courseid;
        $params['component'] = 'mod_forum';
        $params['action'] = 'viewed';

        $sql = "SELECT userid, COUNT(*) as viewcount
                  FROM {logstore_standard_log}
                 WHERE userid $insql
                   AND courseid = :courseid
                   AND component = :component
                   AND action = :action
              GROUP BY userid
              ORDER BY viewcount DESC";

        $viewcounts = $DB->get_records_sql($sql, $params);

        if (empty($viewcounts)) {
            return false;
        }

        // Get user's view count.
        $userviewcount = isset($viewcounts[$this->userid])
            ? (int)$viewcounts[$this->userid]->viewcount
            : 0;

        if ($userviewcount === 0) {
            return false;
        }

        // Calculate quartile threshold (top 25%).
        $allcounts = array_map(fn($r) => (int)$r->viewcount, array_values($viewcounts));
        sort($allcounts, SORT_NUMERIC);

        $totalusers = count($allcounts);
        $quartileindex = (int)ceil($totalusers * 0.75); // 75th percentile index.
        $threshold = $allcounts[$quartileindex - 1] ?? $allcounts[$totalusers - 1];

        return $userviewcount >= $threshold;
    }

    /**
     * Check if user has zero forum posts in this course.
     *
     * @return bool True if user has no posts
     */
    private function has_no_posts(): bool {
        global $DB;

        $sql = "SELECT COUNT(fp.id)
                  FROM {forum_posts} fp
                  JOIN {forum_discussions} fd ON fd.id = fp.discussion
                  JOIN {forum} f ON f.id = fd.forum
                 WHERE f.course = :courseid
                   AND fp.userid = :userid";

        $postcount = (int)$DB->count_records_sql($sql, [
            'courseid' => $this->courseid,
            'userid' => $this->userid,
        ]);

        return $postcount === 0;
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new forum_activity nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = forum_activity_nudge::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }

    /**
     * Check if a forum_activity nudge is already active for this user/course.
     *
     * @return bool True if active nudge exists
     */
    private function has_active_nudge(): bool {
        global $DB;

        $sql = "SELECT 1
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state";

        return $DB->record_exists_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'forum_activity',
            'state' => nudge::STATE_ACTIVE,
        ]);
    }

    /**
     * Check if the user has viewed a forum within the last MIN_DAYS_SINCE_LAST_VIEW days.
     *
     * @return bool True if user viewed forum recently
     */
    private function has_recent_view(): bool {
        $lastview = $this->get_last_forum_visit_time();
        if (!$lastview) {
            return false;
        }

        $since = time() - (self::MIN_DAYS_SINCE_LAST_VIEW * DAYSECS);
        return $lastview >= $since;
    }

    /**
     * Get the timestamp of the last forum visit by the user in this course.
     *
     * @return int|null
     */
    private function get_last_forum_visit_time(): ?int {
        global $DB;

        $sql = "SELECT MAX(timecreated)
                  FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND component = :component
                   AND action = :action";

        $lastvisit = $DB->get_field_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'component' => 'mod_forum',
            'action' => 'viewed',
        ]);

        if (!$lastvisit) {
            return null;
        }

        return (int)$lastvisit;
    }
}
