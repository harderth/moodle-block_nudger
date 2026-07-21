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
use block_nudger\nudge\forum_reaction as forum_reaction_nudge;
use block_nudger\nudge\nudge;

/**
 * Trigger for Nudge 8: Forum reaction encouragement.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum_reaction extends trigger {
    /**
     * Minimum views of the same discussion.
     */
    private const MIN_VIEWS = 3;

    /**
     * Time window in hours for counting views (24h window).
     */
    private const VIEW_WINDOW_HOURS = 24;

    /**
     * Maximum replies allowed (discussion replies, excluding initial post).
     */
    private const MAX_REPLY_COUNT = 2;

    /**
     * User who viewed the course.
     *
     * @var int
     */
    private int $userid;

    /**
     * Cached discussion info when a candidate is found.
     *
     * @var array|null
     */
    private ?array $discussioninfo = null;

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
     * Returns the cached discussion info, if available.
     *
     * @return array|null
     */
    public function get_discussioninfo(): ?array {
        return $this->discussioninfo;
    }

    /**
     * Sets the discussion info manually (used by CLI force mode).
     *
     * @param array $info Discussion info with keys 'discussionid', 'forumid', 'viewcount'.
     * @return void
     */
    public function set_discussioninfo(array $info): void {
        $this->discussioninfo = $info;
    }

    /**
     * {@inheritDoc}
     *
     * Checks all conditions for forum_reaction nudge:
     * - Valid course and user IDs
     * - No active forum_reaction nudge exists
     * - Frequency limit not exceeded (1x per week)
     * - Same discussion viewed >=3 times within 24h
     * - Discussion has fewer than 3 replies (unbeantwortete Frage)
     * - User has no own reply in the thread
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

        if (forum_reaction_nudge::is_cancelled()) {
            return false;
        }

        $discussioninfo = $this->find_candidate_discussion();
        if (!$discussioninfo) {
            return false;
        }

        $this->discussioninfo = $discussioninfo;
        return true;
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new forum_reaction nudge and logs it.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        $id = forum_reaction_nudge::from_trigger($this)->write_to_db();
        if ($id) {
            nudge_triggered::create_from_nudge($id)->trigger();
        }
        return $id;
    }

    /**
     * Check if a forum_reaction nudge is already active for this user/course.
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
            'nudgetype' => 'forum_reaction',
            'state' => nudge::STATE_ACTIVE,
        ]);
    }

    /**
     * Find the most recent discussion that meets the repeat-read criteria.
     *
     * @return array|null
     */
    private function find_candidate_discussion(): ?array {
        global $DB;

        $sql = "SELECT objectid AS discussionid,
                       COUNT(*) AS views
                  FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND component = :component
                   AND action = :action
                   AND target = :target
                   AND objectid > 0
              GROUP BY objectid
                HAVING COUNT(*) >= :minviews";

        $records = $DB->get_records_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'discussion',
            'minviews' => self::MIN_VIEWS,
        ]);

        if (!$records) {
            return null;
        }

        $candidate = null;
        $candidatelastview = 0;

        foreach ($records as $record) {
            $discussionid = (int)$record->discussionid;

            $discussionmeta = $this->get_discussion_meta($discussionid);
            if (!$discussionmeta) {
                continue;
            }

            if (!$this->has_reply_limit($discussionid)) {
                continue;
            }

            if (!$this->views_within_window($discussionid)) {
                continue;
            }

            if (!$this->has_no_own_reply($discussionid)) {
                continue;
            }

            $lastview = $this->get_last_view_time($discussionid);
            if ($candidate === null || $lastview > $candidatelastview) {
                $candidate = [
                    'discussionid' => $discussionid,
                    'forumid' => $discussionmeta['forumid'],
                    'viewcount' => (int)$record->views,
                ];
                $candidatelastview = $lastview;
            }
        }

        return $candidate;
    }

    /**
     * Check if discussion has been viewed >=MIN_VIEWS times within the last VIEW_WINDOW_HOURS.
     *
     * @param int $discussionid
     * @return bool True if enough views within the time window
     */
    private function views_within_window(int $discussionid): bool {
        global $DB;

        $windowstart = time() - (self::VIEW_WINDOW_HOURS * HOURSECS);

        $sql = "SELECT COUNT(*)
                  FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND component = :component
                   AND action = :action
                   AND target = :target
                   AND objectid = :discussionid
                   AND timecreated >= :windowstart";

        $viewcount = $DB->count_records_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'discussion',
            'discussionid' => $discussionid,
            'windowstart' => $windowstart,
        ]);

        return $viewcount >= self::MIN_VIEWS;
    }

    /**
     * Check if user has no own reply in the discussion thread.
     *
     * @param int $discussionid
     * @return bool True if user has NOT replied (0 own replies)
     */
    private function has_no_own_reply(int $discussionid): bool {
        global $DB;

        // Get the first post ID (initial question) to exclude it.
        $discussion = $DB->get_record('forum_discussions', ['id' => $discussionid], 'firstpost');
        if (!$discussion) {
            return false;
        }

        // Count user's replies (posts that are not the first post).
        $sql = "SELECT COUNT(*)
                  FROM {forum_posts}
                 WHERE discussion = :discussionid
                   AND userid = :userid
                   AND id != :firstpost";

        $replycount = $DB->count_records_sql($sql, [
            'discussionid' => $discussionid,
            'userid' => $this->userid,
            'firstpost' => $discussion->firstpost,
        ]);

        return $replycount === 0;
    }

    /**
     * Get the timestamp of the most recent view of a discussion.
     *
     * @param int $discussionid
     * @return int Timestamp of last view, or 0 if none found
     */
    private function get_last_view_time(int $discussionid): int {
        global $DB;

        $sql = "SELECT MAX(timecreated) AS lastview
                  FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND component = :component
                   AND action = :action
                   AND target = :target
                   AND objectid = :discussionid";

        $result = $DB->get_field_sql($sql, [
            'userid' => $this->userid,
            'courseid' => $this->courseid,
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'discussion',
            'discussionid' => $discussionid,
        ]);

        return $result ? (int)$result : 0;
    }

    /**
     * Ensure discussion exists and belongs to this course.
     *
     * @param int $discussionid
     * @return array|null
     */
    private function get_discussion_meta(int $discussionid): ?array {
        global $DB;

        $discussion = $DB->get_record('forum_discussions', ['id' => $discussionid], 'id,forum', IGNORE_MISSING);
        if (!$discussion) {
            return null;
        }

        $forum = $DB->get_record('forum', ['id' => $discussion->forum], 'id,course', IGNORE_MISSING);
        if (!$forum || (int)$forum->course !== $this->courseid) {
            return null;
        }

        return [
            'discussionid' => (int)$discussion->id,
            'forumid' => (int)$discussion->forum,
        ];
    }

    /**
     * Check if discussion has fewer than 3 replies.
     *
     * @param int $discussionid
     * @return bool
     */
    private function has_reply_limit(int $discussionid): bool {
        global $DB;

        $totalposts = (int)$DB->count_records('forum_posts', ['discussion' => $discussionid]);
        $replies = max(0, $totalposts - 1);

        return $replies <= self::MAX_REPLY_COUNT;
    }
}
