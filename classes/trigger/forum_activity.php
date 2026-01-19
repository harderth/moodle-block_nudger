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

defined('MOODLE_INTERNAL') || die();

/**
 * Trigger for Nudge 7: Forum activity encouragement.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum_activity extends trigger {
    /**
     * Minimum number of forum visits without posting.
     */
    private const MIN_VISITS = 15;

    /**
     * Minimum weeks since first forum visit.
     */
    private const MIN_WEEKS_SINCE_FIRST_VISIT = 3;

    /**
     * Exclude if last forum view was within this many days.
     */
    private const MIN_DAYS_SINCE_LAST_VIEW = 7;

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
     * - No active forum_activity nudge exists
     * - Frequency limit not exceeded (1x per semester)
     * - First forum visit at least 3 weeks ago
     * - No recent forum view within 7 days
     * - 15+ forum visits without posting
     *
     * @return bool
     */
    public function check(): bool {
        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        if ($this->has_active_nudge()) {
            return false;
        }

        if (forum_activity_nudge::is_cancelled()) {
            return false;
        }

        $firstvisit = $this->get_first_forum_visit_time();
        if (!$firstvisit) {
            return false;
        }

        if (!$this->has_min_weeks_since_first_visit($firstvisit)) {
            return false;
        }

        if ($this->has_recent_view()) {
            return false;
        }

        return $this->has_min_visits_without_post($firstvisit);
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
     * Check if at least MIN_WEEKS_SINCE_FIRST_VISIT have passed since first forum visit.
     *
     * @param int $firstvisit
     * @return bool
     */
    private function has_min_weeks_since_first_visit(int $firstvisit): bool {
        $since = time() - $firstvisit;
        return $since >= (self::MIN_WEEKS_SINCE_FIRST_VISIT * WEEKSECS);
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
     * Check if the user visited the forum MIN_VISITS times without posting.
     *
     * @param int $since
     * @return bool
     */
    private function has_min_visits_without_post(int $since): bool {
        global $DB;

        $visitcount = (int)$DB->count_records_sql(
            "SELECT COUNT(*)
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
            ]
        );

        if ($visitcount < self::MIN_VISITS) {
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

    /**
     * Get the timestamp of the first forum visit by the user in this course.
     *
     * @return int|null
     */
    private function get_first_forum_visit_time(): ?int {
        global $DB;

        $sql = "SELECT MIN(timecreated)
                  FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND component = :component
                   AND action = :action";

        $firstvisit = $DB->get_field_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'component' => 'mod_forum',
            'action' => 'viewed',
        ]);

        if (!$firstvisit) {
            return null;
        }

        return (int)$firstvisit;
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
