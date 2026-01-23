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
use block_nudger\nudge\early_questions as early_questions_nudge;
use block_nudger\nudge\nudge;
use DateTimeImmutable;

defined('MOODLE_INTERNAL') || die();

/**
 * Trigger for Nudge 9: Early Questions Encouragement.
 *
 * Triggers when:
 * - Current semester week is 4 or 9
 * - User has no forum posts in the course
 * - Not already triggered in current week
 * - Frequency limit not exceeded (max 2x per semester)
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class early_questions extends trigger {
    /**
     * Weeks when this nudge should trigger (week 4 and week 9).
     */
    private const TRIGGER_WEEKS = [4, 9];

    /**
     * Semester start date (must match exam_prep_activate).
     * TODO: Make configurable via plugin settings (admin_setting_configtext).
     * Current: 2025-12-17 (5 weeks ago) for testing - allows testing week 4,9 triggers.
     */
    private const SEMESTER_START = '2025-12-17';

    /**
     * Total weeks in the semester.
     */
    private const SEMESTER_WEEKS = 15;

    /**
     * Debug mode: when true, uses debug semester start date.
     */
    private const DEBUG_MODE = false;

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
     * Checks all conditions for early_questions nudge:
     * - Valid course and user IDs
     * - Current week is 4 or 9
     * - User has no forum posts
     * - No active early_questions nudge exists
     * - Not already triggered in current week
     * - Frequency limit not exceeded (2x per semester)
     *
     * @return bool
     */
    public function check(): bool {
        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        // Check current semester week.
        $currentweek = $this->get_current_semester_week();
        if (!in_array($currentweek, self::TRIGGER_WEEKS)) {
            return false;
        }

        // Check if user has no forum posts.
        if (!$this->user_has_no_forum_posts()) {
            return false;
        }

        // Check if active nudge already exists.
        if ($this->has_active_nudge()) {
            return false;
        }

        // Check if already triggered this week.
        if ($this->triggered_this_week($currentweek)) {
            return false;
        }

        // Check frequency limit (max 2x per semester).
        if (early_questions_nudge::is_cancelled()) {
            return false;
        }

        return true;
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new early_questions nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = early_questions_nudge::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }

    /**
     * Calculate the current semester week.
     *
     * @return int Current week number (0 if semester hasn't started, capped at SEMESTER_WEEKS)
     */
    private function get_current_semester_week(): int {
        // TODO: Make SEMESTER_START configurable in plugin settings (admin_setting_configtext).
        $startdate = self::SEMESTER_START;
        $semesterstart = new DateTimeImmutable($startdate);
        $now = new DateTimeImmutable("now");

        $diff = $semesterstart->diff($now);
        $daysdiff = (int)$diff->format('%r%a');

        if ($daysdiff < 0) {
            return 0;
        }
        return min((int)floor($daysdiff / 7) + 1, self::SEMESTER_WEEKS);
    }

    /**
     * Check if user has no forum posts in this course.
     *
     * @return bool True if user has zero forum posts
     */
    private function user_has_no_forum_posts(): bool {
        global $DB;

        $postcount = (int)$DB->count_records_sql(
            "SELECT COUNT(fp.id)
               FROM {forum_posts} fp
               JOIN {forum_discussions} fd ON fd.id = fp.discussion
               JOIN {forum} f ON f.id = fd.forum
              WHERE f.course = :courseid
                AND fp.userid = :userid",
            [
                'courseid' => $this->courseid,
                'userid' => $this->userid,
            ]
        );

        return $postcount === 0;
    }

    /**
     * Check if an active early_questions nudge already exists for this user/course.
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
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
        ]);
    }

    /**
     * Check if nudge already triggered in current week.
     *
     * Prevents duplicate triggers in the same week.
     *
     * @param int $currentweek Current semester week
     * @return bool True if already triggered this week
     */
    private function triggered_this_week(int $currentweek): bool {
        global $DB;

        // Check recent nudges (last 7 days).
        $sql = "SELECT n.id, n.checkeditems
                  FROM {block_nudger_nudges} n
                 WHERE n.userid = :userid
                   AND n.courseid = :courseid
                   AND " . $DB->sql_compare_text('n.nudgetype') . " = :nudgetype
                   AND n.timecreated > :weekago";

        $records = $DB->get_records_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'early_questions',
            'weekago' => time() - (7 * DAYSECS),
        ]);

        // Check if any record has same week number in checkeditems.
        foreach ($records as $record) {
            $items = json_decode($record->checkeditems ?? '{}');
            if (isset($items->week) && (int)$items->week === $currentweek) {
                return true;
            }
        }

        return false;
    }
}
