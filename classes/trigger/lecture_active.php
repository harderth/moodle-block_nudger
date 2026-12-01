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
use block_nudger\nudge\lecture_active as lecture_active_nudge;
use block_nudger\nudge\nudge;
use context_course;

/**
 * Trigger for Nudge 10: Lecture Active.
 *
 * Triggers when:
 * - Teacher posts in forum within last 24 hours
 * - Student's first session within 24 hours after post
 * - No active lecture_active nudge exists for student
 * - Frequency limit not exceeded (max 2x per week)
 * - Student hasn't already received a nudge for this specific post
 *
 * This trigger is invoked by the forum_post_created event observer
 * and creates nudges for all eligible students in the course.
 *
 * @package     block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lecture_active extends trigger {
    /**
     * Time window in hours for teacher post recency (24 hours).
     */
    private const POST_WINDOW_HOURS = 24;

    /**
     * Time window in hours for student login recency (24 hours after post).
     */
    private const LOGIN_WINDOW_HOURS = 24;

    /**
     * User ID of the student who will receive the nudge.
     *
     * @var int
     */
    private int $userid;

    /**
     * Additional data about the teacher post (for storage in nudge).
     *
     * @var array
     */
    private array $postdata;

    /**
     * Create a trigger instance for a specific student.
     *
     * @param int $courseid Course ID
     * @param int $userid Student user ID (NOT the teacher who posted)
     * @param array $postdata Data about the teacher's forum post
     */
    public function __construct(int $courseid, int $userid, array $postdata = []) {
        $this->courseid = $courseid;
        $this->userid = $userid;
        $this->postdata = $postdata;
    }

    /**
     * Returns the user ID for this trigger (student).
     *
     * @return int Student user ID
     */
    public function get_userid(): int {
        return $this->userid;
    }

    /**
     * Get the post data to be stored in the nudge.
     *
     * @return array
     */
    public function get_data(): array {
        return $this->postdata;
    }

    /**
     * {@inheritDoc}
     *
     * Checks all conditions for lecture_active nudge for a single student:
     * - Valid course and user IDs
     * - This is the first session within 24h after the teacher post
     * - Student hasn't already received a nudge for this specific post
     * - No active lecture_active nudge exists
     * - Frequency limit not exceeded (2x per week)
     *
     * @return bool
     */
    public function check(): bool {
        global $USER;

        if ($this->courseid <= 0 || $this->userid <= 0) {
            return false;
        }

        // Check if this is the student's first session after the teacher post.
        if (!$this->is_first_session_after_post()) {
            return false;
        }

        // Check if student already received a nudge for this specific post.
        if ($this->already_nudged_for_post()) {
            return false;
        }

        // Check if active nudge already exists for this student.
        if ($this->has_active_nudge()) {
            return false;
        }

        // Temporarily switch to student context for frequency check.
        $originaluser = $USER;
        $USER = get_complete_user_data('id', $this->userid);

        $cancelled = lecture_active_nudge::is_cancelled();

        // Restore original user.
        $USER = $originaluser;

        if ($cancelled) {
            return false;
        }

        return true;
    }

    /**
     * Check if this is the student's first session within 24h after the teacher post.
     *
     * @return bool True if this is the first session after the post
     */
    private function is_first_session_after_post(): bool {
        global $DB;

        $postcreated = $this->postdata['postcreated'] ?? 0;
        if ($postcreated <= 0) {
            return false;
        }

        // Check if post is within the 24h window.
        $now = time();
        $windowend = $postcreated + (self::POST_WINDOW_HOURS * HOURSECS);
        if ($now > $windowend) {
            return false; // Post is too old.
        }

        // Check if student has already had a login session after the post.
        // If they logged in after the post was created, this is NOT their first session.
        // Use windowend instead of now to limit the logstore scan to the 24h window only.
        $sql = "SELECT COUNT(*) as logincount
                  FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND eventname = :eventname
                   AND timecreated > :postcreated
                   AND timecreated < :windowend";

        $count = $DB->count_records_sql($sql, [
            'userid' => $this->userid,
            'eventname' => '\core\event\user_loggedin',
            'postcreated' => $postcreated,
            'windowend' => $windowend,
        ]);

        // If no logins found after the post, the student was already in a session
        // when the post was made, or this is their first login — either way, this
        // counts as the first session.
        // If logins ARE found, the student already had a session after the post,
        // so this is NOT the first session.
        return $count === 0;
    }

    /**
     * Check if student already received a lecture_active nudge for this specific post.
     *
     * @return bool True if already nudged for this post
     */
    private function already_nudged_for_post(): bool {
        global $DB;

        $postid = $this->postdata['postid'] ?? 0;
        if ($postid <= 0) {
            return false;
        }

        // Look for existing nudges with this postid in checkeditems.
        $sql = "SELECT id, checkeditems FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";

        $records = $DB->get_records_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'nudgetype' => 'lecture_active',
        ]);

        foreach ($records as $record) {
            if (!empty($record->checkeditems)) {
                $checkeditems = json_decode($record->checkeditems, true);
                if (isset($checkeditems['postid']) && (int)$checkeditems['postid'] === $postid) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new lecture_active nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = lecture_active_nudge::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }

    /**
     * Check if an active lecture_active nudge already exists for this student.
     *
     * @return bool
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
            'nudgetype' => 'lecture_active',
            'state' => nudge::STATE_ACTIVE,
        ]);
    }

    /**
     * Create nudges for all eligible students in the course.
     *
     * This static method is called from the event observer when a teacher posts.
     *
     * @param int $courseid Course ID
     * @param int $teacherid Teacher user ID
     * @param int $postid Forum post ID
     * @param int $discussionid Forum discussion ID
     * @param int $forumid Forum ID
     * @param int $postcreated Post creation timestamp
     * @return int Number of nudges created
     */
    public static function create_for_eligible_students(
        int $courseid,
        int $teacherid,
        int $postid,
        int $discussionid,
        int $forumid,
        int $postcreated
    ): int {
        global $DB;

        // Validate teacher role.
        if (!self::user_is_teacher($courseid, $teacherid)) {
            return 0;
        }

        // Validate post is within the configured window.
        $windowstart = time() - (self::POST_WINDOW_HOURS * HOURSECS);
        if ($postcreated < $windowstart) {
            return 0;
        }

        // Get teacher info.
        $teacher = $DB->get_record(
            'user',
            ['id' => $teacherid],
            'id,' . implode(',', \core_user\fields::get_name_fields())
        );
        if (!$teacher) {
            return 0;
        }

        $postdata = self::build_post_data($teacherid, fullname($teacher), $postid, $discussionid, $forumid, $postcreated);

        // Get all students in course who logged in within 48h.
        $students = self::get_students_with_recent_login($courseid);

        // Create nudges for each eligible student.
        $count = 0;
        foreach ($students as $studentid) {
            if (self::create_for_student($courseid, (int)$studentid, $postdata)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Build the post data payload stored in the nudge, resolving discussion
     * and forum names.
     *
     * @param int $teacherid Teacher user ID
     * @param string $teachername Teacher full name
     * @param int $postid Forum post ID
     * @param int $discussionid Forum discussion ID
     * @param int $forumid Forum ID
     * @param int $postcreated Post creation timestamp
     * @return array Post data payload
     */
    private static function build_post_data(
        int $teacherid,
        string $teachername,
        int $postid,
        int $discussionid,
        int $forumid,
        int $postcreated
    ): array {
        global $DB;

        // Get forum/discussion info.
        $discussion = $DB->get_record('forum_discussions', ['id' => $discussionid], 'name');
        $forum = $DB->get_record('forum', ['id' => $forumid], 'name');

        return [
            'teacherid' => $teacherid,
            'teachername' => $teachername,
            'postid' => $postid,
            'discussionid' => $discussionid,
            'discussionname' => $discussion ? $discussion->name : '',
            'forumid' => $forumid,
            'forumname' => $forum ? $forum->name : '',
            'postcreated' => $postcreated,
        ];
    }

    /**
     * Try to create a lecture_active nudge for a single student, including
     * disabled/exclusion checks and forum queue handling.
     *
     * @param int $courseid Course ID
     * @param int $studentid Student user ID
     * @param array $postdata Post data payload from build_post_data()
     * @return bool True if a nudge was created
     */
    private static function create_for_student(int $courseid, int $studentid, array $postdata): bool {
        global $DB;

        // Check if student has disabled nudges for this course.
        if (\block_nudger\local\nudge_rules::is_disabled($studentid, $courseid)) {
            return false;
        }

        // Check if student can receive a new nudge (max active nudges rule).
        if (!\block_nudger\local\nudge_rules::can_trigger('lecture_active', $studentid, $courseid)) {
            return false;
        }

        $trigger = new self($courseid, $studentid, $postdata);
        if (!$trigger->check()) {
            return false;
        }

        // Check if should be queued.
        $shouldqueue = \block_nudger\local\nudge_rules::should_queue_forum_nudge(
            'lecture_active',
            $studentid,
            $courseid
        );

        $nudgeid = $trigger->trigger_nudge();
        if (!$nudgeid) {
            return false;
        }

        if ($shouldqueue) {
            // Update the just-created nudge to be queued.
            $queuepos = \block_nudger\local\nudge_rules::get_next_forum_queue_position($studentid, $courseid);
            $DB->set_field('block_nudger_nudges', 'queueposition', $queuepos, ['id' => $nudgeid]);

            // Enforce queue size limit.
            \block_nudger\local\nudge_rules::enforce_forum_queue_limit($studentid, $courseid);
        }

        return true;
    }

    /**
     * Check if a user has the teacher capability in a course.
     *
     * @param int $courseid Course ID
     * @param int $userid User ID
     * @return bool
     */
    private static function user_is_teacher(int $courseid, int $userid): bool {
        if ($courseid <= 0 || $userid <= 0) {
            return false;
        }

        $context = context_course::instance($courseid, IGNORE_MISSING);
        if (!$context) {
            return false;
        }

        return has_capability('moodle/grade:viewall', $context, $userid);
    }

    /**
     * Get all students in a course who have logged in within the last 48 hours.
     * Excludes users with teacher capability (moodle/grade:viewall).
     *
     * @param int $courseid Course ID
     * @return array Array of student user IDs
     */
    private static function get_students_with_recent_login(int $courseid): array {
        global $DB;

        if ($courseid <= 0) {
            return [];
        }

        $context = context_course::instance($courseid, IGNORE_MISSING);
        if (!$context) {
            return [];
        }

        // Get all enrolled users.
        $enrolledusers = get_enrolled_users($context, '', 0, 'u.id');

        // Filter out users with teacher capability (moodle/grade:viewall).
        $students = [];
        foreach ($enrolledusers as $userid => $user) {
            if (!has_capability('moodle/grade:viewall', $context, $userid)) {
                $students[$userid] = $user;
            }
        }

        // Filter by recent login (within 48 hours).
        $since = time() - (self::LOGIN_WINDOW_HOURS * HOURSECS);
        $studentids = array_keys($students);

        if (empty($studentids)) {
            return [];
        }

        // Build query with IN clause.
        [$insql, $params] = $DB->get_in_or_equal($studentids, SQL_PARAMS_NAMED);
        $params['eventname'] = '\core\event\user_loggedin';
        $params['since'] = $since;

        $sql = "SELECT DISTINCT userid
                  FROM {logstore_standard_log}
                 WHERE userid $insql
                   AND eventname = :eventname
                   AND timecreated >= :since";

        $recentlogins = $DB->get_records_sql($sql, $params);

        return array_keys($recentlogins);
    }
}
