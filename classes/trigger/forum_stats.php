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
use block_nudger\nudge\forum_stats as forum_stats_nudge;
use block_nudger\nudge\nudge;

/**
 * Trigger for Nudge 6: Aggregated forum statistics.
 *
 * @package     block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum_stats extends trigger {
    /**
     * Minimum weekly activity to consider the forum active.
     */
    private const MIN_WEEKLY_POSTS = 3;

    /**
     * Minimum interval in days to trigger by time.
     */
    private const MIN_INTERVAL_DAYS = 14;

    /**
     * Visits without post threshold (last 14 days).
     */
    private const VISIT_TRIGGER_COUNT = 3;

    /**
     * Window for visit-based trigger in days.
     */
    private const VISIT_WINDOW_DAYS = 14;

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
     * Checks all conditions for forum_stats nudge:
     * - Valid course and user IDs
     * - Forum is active (>= 3 posts/week)
     * - No active forum_stats nudge exists
     * - Trigger if visit-based threshold met OR last trigger >= 14 days
     *
     * @return bool
     */
    public function check(): bool {
        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        if ($this->is_forum_inactive()) {
            return false;
        }

        if ($this->has_active_nudge()) {
            return false;
        }

        if ($this->has_forum_visits_without_post()) {
            return true;
        }

        return $this->is_due_by_interval();
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new forum_stats nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = forum_stats_nudge::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }

    /**
     * Check if the forum is inactive (<3 posts in last week).
     *
     * @return bool True if inactive (should not trigger)
     */
    private function is_forum_inactive(): bool {
        global $DB;

        $since = time() - WEEKSECS;
        $sql = "SELECT COUNT(fp.id)
                  FROM {forum_posts} fp
                  JOIN {forum_discussions} fd ON fd.id = fp.discussion
                  JOIN {forum} f ON f.id = fd.forum
                 WHERE f.course = :courseid
                   AND fp.created >= :since";

        $count = (int)$DB->count_records_sql($sql, [
            'courseid' => $this->courseid,
            'since' => $since,
        ]);

        return $count < self::MIN_WEEKLY_POSTS;
    }

    /**
     * Check if a forum_stats nudge is already active for this user/course.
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
            'nudgetype' => 'forum_stats',
            'state' => nudge::STATE_ACTIVE,
        ]);
    }

    /**
     * Check if the nudge should trigger based on time interval.
     *
     * @return bool
     */
    private function is_due_by_interval(): bool {
        global $DB;

        $sql = "SELECT MAX(timecreated)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";

        $last = $DB->get_field_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'forum_stats',
        ]);

        if (!$last) {
            return true;
        }

        $interval = time() - (int)$last;
        return $interval >= (self::MIN_INTERVAL_DAYS * DAYSECS);
    }

    /**
     * Check if the user visited the forum 3+ times without posting (last 14 days).
     *
     * @return bool
     */
    private function has_forum_visits_without_post(): bool {
        global $DB;

        $since = time() - (self::VISIT_WINDOW_DAYS * DAYSECS);

        // Only count views after the last forum_stats nudge to avoid re-triggering on old views.
        $sql = "SELECT MAX(timecreated)
                  FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        $lastnudge = $DB->get_field_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'forum_stats',
        ]);
        if ($lastnudge) {
            $since = max($since, (int)$lastnudge);
        }

        $visitcount = count($DB->get_records_sql(
            "SELECT id
               FROM {logstore_standard_log}
              WHERE userid = :userid
                AND courseid = :courseid
                AND component = :component
                AND action = :action
                AND timecreated >= :since",
            [
                'userid' => $this->userid,
                'courseid' => $this->courseid,
                'component' => 'mod_forum',
                'action' => 'viewed',
                'since' => $since,
            ],
            0,
            self::VISIT_TRIGGER_COUNT
        ));

        if ($visitcount < self::VISIT_TRIGGER_COUNT) {
            return false;
        }

        $postcount = (int)$DB->count_records_sql(
            "SELECT COUNT(fp.id)
               FROM {forum_posts} fp
               JOIN {forum_discussions} fd ON fd.id = fp.discussion
               JOIN {forum} f ON f.id = fd.forum
              WHERE f.course = :courseid
                AND fp.userid = :userid
                AND fp.created >= :since",
            [
                'courseid' => $this->courseid,
                'userid' => $this->userid,
                'since' => $since,
            ]
        );

        return $postcount === 0;
    }
}
