<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Helper class for cleaning up test data.
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger\cli\helpers;

/**
 * Helper for cleaning up test data.
 */
class test_data_cleaner {
    /**
     * Clean up existing nudges of a type.
     *
     * @param string $type Nudge type
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $groupid Group ID
     * @param callable $logger Logger callback
     * @return int Number of deleted records
     */
    public static function cleanup_existing_nudges(
        string $type,
        int $userid,
        int $courseid,
        ?int $groupid,
        callable $logger
    ): int {
        global $DB;

        $params = [
            'userid' => $userid,
            'courseid' => $courseid,
        ];

        $sql = "DELETE FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";

        $params['nudgetype'] = $type;

        if ($groupid) {
            $sql .= " AND groupid = :groupid";
            $params['groupid'] = $groupid;
        }

        $countparams = $params;
        $countsql = "SELECT COUNT(*) FROM {block_nudger_nudges}
                      WHERE userid = :userid
                        AND courseid = :courseid
                        AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
        if ($groupid) {
            $countsql .= " AND groupid = :groupid";
        }

        $count = $DB->count_records_sql($countsql, $countparams);

        $DB->execute($sql, $params);

        return $count;
    }

    /**
     * Clean up all nudges for a user/course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param callable $logger Logger callback
     * @return int Number of deleted records
     */
    public static function cleanup_all_nudges(int $userid, int $courseid, callable $logger): int {
        global $DB;

        $count = $DB->count_records('block_nudger_nudges', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        $DB->delete_records('block_nudger_nudges', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        if ($count > 0) {
            $logger("Deleted $count nudge(s)", 'success');
        }

        return $count;
    }

    /**
     * Clean up nudges that would block the target nudge.
     *
     * @param string $targettype Target nudge type
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param callable $logger Logger callback
     */
    public static function cleanup_blocking_nudges(
        string $targettype,
        int $userid,
        int $courseid,
        callable $logger
    ): void {
        $blockingtypes = [];

        if ($targettype === 'next_steps') {
            $blockingtypes[] = 'welcome_back';
        }

        $examtypes = ['exam_prep_activate', 'exam_personal', 'exam_generic'];
        if (in_array($targettype, $examtypes)) {
            $blockingtypes = array_diff($examtypes, [$targettype]);
        }

        $forumtypes = ['forum_stats', 'forum_activity', 'forum_reaction', 'early_questions', 'lecture_active'];
        if (in_array($targettype, $forumtypes)) {
            $blockingtypes = array_diff($forumtypes, [$targettype]);
        }

        foreach ($blockingtypes as $blockingtype) {
            $deleted = self::cleanup_existing_nudges($blockingtype, $userid, $courseid, null, $logger);
            if ($deleted > 0) {
                $logger("Deleted $deleted blocking $blockingtype nudge(s)", 'success');
            }
        }
    }

    /**
     * Clean up user's forum posts in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param callable $logger Logger callback
     * @return int Number of deleted posts
     */
    public static function cleanup_user_forum_posts(int $userid, int $courseid, callable $logger): int {
        global $DB;

        $sql = "SELECT p.id
                  FROM {forum_posts} p
                  JOIN {forum_discussions} d ON d.id = p.discussion
                  JOIN {forum} f ON f.id = d.forum
                 WHERE p.userid = :userid
                   AND f.course = :courseid";

        $posts = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        $count = count($posts);

        foreach ($posts as $post) {
            $DB->delete_records('forum_posts', ['id' => $post->id]);
        }

        return $count;
    }

    /**
     * Clean up exam settings for a user/course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param callable $logger Logger callback
     */
    public static function cleanup_exam_settings(int $userid, int $courseid, callable $logger): void {
        global $DB;

        $deleted = $DB->delete_records('block_nudger_exam_settings', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        if ($deleted) {
            $logger("Deleted existing exam settings", 'success');
        }
    }

    /**
     * Clean up nudge trigger event logs (to reset weekly limits).
     *
     * @param string $type Nudge type
     * @param int $userid User ID
     * @param callable $logger Logger callback
     */
    public static function cleanup_trigger_logs(string $type, int $userid, callable $logger): void {
        global $DB;

        $oneweekago = time() - (7 * DAYSECS);

        $sql = "SELECT id, other FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND component = 'block_nudger'
                   AND target = 'nudge'
                   AND action = 'triggered'
                   AND timecreated > :oneweekago";

        $logs = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'oneweekago' => $oneweekago,
        ]);

        $deletedcount = 0;
        foreach ($logs as $log) {
            $other = json_decode($log->other);
            if (isset($other->nudgetype) && $other->nudgetype === $type) {
                $DB->delete_records('logstore_standard_log', ['id' => $log->id]);
                $deletedcount++;
            }
        }

        if ($deletedcount > 0) {
            $logger("Deleted $deletedcount trigger event log(s) for $type", 'success');
        }
    }

    /**
     * Clean up recent group activity logs.
     *
     * @param int $groupid Group ID
     * @param int $courseid Course ID
     * @param callable $logger Logger callback
     */
    public static function cleanup_recent_group_activity(int $groupid, int $courseid, callable $logger): void {
        global $DB;

        $members = $DB->get_records('groups_members', ['groupid' => $groupid], '', 'userid');
        $memberids = array_keys($members);

        if (empty($memberids)) {
            return;
        }

        [$insql, $params] = $DB->get_in_or_equal($memberids, SQL_PARAMS_NAMED);
        $params['courseid'] = $courseid;
        $params['cutoff'] = time() - (7 * DAYSECS);

        $sql = "DELETE FROM {logstore_standard_log}
                 WHERE userid $insql
                   AND courseid = :courseid
                   AND timecreated > :cutoff
                   AND (eventname = '\\mod_forum\\event\\post_created'
                        OR (component LIKE 'mod_%' AND action = 'created'))";

        $DB->execute($sql, $params);

        $logger("Cleared recent group activity logs", 'success');
    }

    /**
     * Clear the global cooldown for a user/course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param callable $logger Logger callback
     */
    public static function clear_cooldown(int $userid, int $courseid, callable $logger): void {
        $cooldownkey = "block_nudger_cooldown_{$courseid}";
        $current = get_user_preferences($cooldownkey, 0, $userid);

        if ($current > time()) {
            set_user_preference($cooldownkey, 0, $userid);
            $logger("Cleared global cooldown", 'success');
        }
    }
}
