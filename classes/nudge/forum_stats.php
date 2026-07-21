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

namespace block_nudger\nudge;

use block_nudger\trigger\trigger;
use context_course;
use stdClass;

/**
 * Nudge 6: Aggregated forum statistics.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum_stats extends nudge {
    /**
     * Stats window in days ("this week").
     */
    private const STATS_WINDOW_DAYS = 7;

    /**
     * Maximum number of relevant discussion items to show.
     */
    private const MAX_RELEVANT_ITEMS = 3;

    /**
     * Role shortname used to identify students.
     */
    private const STUDENT_ROLE_SHORTNAME = 'student';

    /**
     * Private constructor used internally in static factory methods.
     */
    private function __construct() {
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new nudge based on trigger data.
     *
     * @param trigger $trigger
     * @return self
     */
    public static function from_trigger(trigger $trigger): self {
        global $USER;
        $now = time();
        $nudge = new self();
        $nudge->userid = $trigger->get_userid();
        $nudge->courseid = $trigger->get_courseid();
        $nudge->triggerinfo = $trigger::get_triggertype();
        // Auto-expire after 7 days.
        $nudge->dateexpires = $now + (7 * DAYSECS);
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $USER->id;
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;
        return $nudge;
    }

    /**
     * {@inheritDoc}
     *
     * No extra cancellation logic beyond trigger checks.
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        return false;
    }

    /**
     * {@inheritDoc}
     *
     * Provides data for rendering a forum_stats nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        $courseid = (int)($nudgerecord->courseid ?? 0);
        $userid = (int)($nudgerecord->userid ?? 0);
        $since = time() - (self::STATS_WINDOW_DAYS * DAYSECS);

        $stats = self::get_stats_context($courseid);
        $relevantitems = self::get_relevant_discussions($userid, $courseid, $since);
        $unansweredcount = self::count_user_unanswered($userid, $courseid);

        $nudgecontext = [
            'nudgeid' => $nudgerecord->id,
            'courseid' => $courseid,
            'userid' => $userid,
            'nudgetype' => self::get_nudgetype(),
            'icon' => '💬',
            'title' => get_string('forum_stats_title', 'block_nudger'),
            'triggerdate' => parent::format_trigger_date((int)$nudgerecord->timecreated),
            'stats' => $stats,
            'relevant_items' => $relevantitems,
            'has_relevant_items' => !empty($relevantitems),
            'relevant_title' => get_string('forum_stats_relevant_title', 'block_nudger'),
            'relevant_empty' => get_string('forum_stats_relevant_empty', 'block_nudger'),
            'motivation_text' => get_string('forum_stats_motivation', 'block_nudger', $unansweredcount),
            'forumurl' => self::get_course_forum_url($courseid),
        ];

        // Add info modal context.
        $infocontext = self::get_info_context();
        $nudgecontext['infocontext_json'] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

        return $nudgecontext;
    }

    /**
     * Get information context for the info modal.
     *
     * @return array Context for info modal template
     */
    public static function get_info_context(): array {
        return [
            'data_section' => [
                'title' => get_string('info_modal_data_title', 'block_nudger'),
                'items' => [
                    get_string('forum_stats_info_data_1', 'block_nudger'),
                    get_string('forum_stats_info_data_2', 'block_nudger'),
                    get_string('forum_stats_info_data_3', 'block_nudger'),
                    get_string('forum_stats_info_data_4', 'block_nudger'),
                    get_string('forum_stats_info_data_5', 'block_nudger'),
                    get_string('forum_stats_info_data_6', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('forum_stats_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('forum_stats_info_notice', 'block_nudger'),
            ],
        ];
    }

    /**
     * Build stats array for template context (3 stats: questions, answers, response time).
     *
     * @param int $courseid
     * @return array
     */
    private static function get_stats_context(int $courseid): array {
        $since = time() - (self::STATS_WINDOW_DAYS * DAYSECS);
        $contextid = $courseid > 0 ? context_course::instance($courseid)->id : 0;

        $questions = ($courseid > 0 && $contextid > 0)
            ? self::count_student_questions($courseid, $since, $contextid)
            : 0;
        $answers = ($courseid > 0 && $contextid > 0)
            ? self::count_answer_posts($courseid, $since, $contextid)
            : 0;
        $avgseconds = ($courseid > 0 && $contextid > 0)
            ? self::average_response_seconds($courseid, $since, $contextid)
            : null;
        $avgdisplay = self::format_duration_short($avgseconds);

        return [
            [
                'variant' => 'blue',
                'value' => $questions,
                'label' => get_string('forum_stats_questions_label', 'block_nudger'),
            ],
            [
                'variant' => 'green',
                'value' => $answers,
                'label' => get_string('forum_stats_answers_label', 'block_nudger'),
            ],
            [
                'variant' => 'blue',
                'value' => $avgdisplay,
                'label' => get_string('forum_stats_response_label', 'block_nudger'),
            ],
        ];
    }

    /**
     * Get relevant discussions for the user (new replies + unanswered questions).
     *
     * @param int $userid
     * @param int $courseid
     * @param int $since
     * @return array Array of discussion items for the template
     */
    private static function get_relevant_discussions(int $userid, int $courseid, int $since): array {
        if ($courseid <= 0 || $userid <= 0) {
            return [];
        }

        $items = [];
        $viewlabel = get_string('forum_stats_relevant_view', 'block_nudger');

        $replyitem = self::build_new_reply_item($userid, $courseid, $since, $viewlabel);
        if ($replyitem !== null) {
            $items[] = $replyitem;
        }

        $remaining = self::MAX_RELEVANT_ITEMS - count($items);
        if ($remaining > 0) {
            $openitem = self::build_open_question_item($userid, $courseid, $viewlabel);
            if ($openitem !== null) {
                $items[] = $openitem;
            }
        }

        return array_slice($items, 0, self::MAX_RELEVANT_ITEMS);
    }

    /**
     * Build the "new replies" item: discussions the user started that received
     * new replies since the given timestamp. A single discussion links directly
     * to the thread, multiple discussions aggregate into one forum-overview item.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $since Timestamp to look for replies after
     * @param string $viewlabel Localised label for the view link
     * @return array|null Template item or null if there are no new replies
     */
    private static function build_new_reply_item(int $userid, int $courseid, int $since, string $viewlabel): ?array {
        global $DB, $CFG;

        // Discussions the user started that have new replies.
        $sql = "SELECT fd.id, fd.name,
                       COUNT(fp_reply.id) AS replycount
                  FROM {forum_discussions} fd
                  JOIN {forum} f ON f.id = fd.forum
                  JOIN {forum_posts} fp_reply ON fp_reply.discussion = fd.id
                                             AND fp_reply.parent > 0
                                             AND fp_reply.created >= :since
                                             AND fp_reply.userid <> :userid2
                 WHERE f.course = :courseid
                   AND fd.userid = :userid
              GROUP BY fd.id, fd.name
              ORDER BY MAX(fp_reply.created) DESC";

        $newreplies = $DB->get_records_sql($sql, [
            'courseid' => $courseid,
            'userid' => $userid,
            'userid2' => $userid,
            'since' => $since,
        ]);

        if (empty($newreplies)) {
            return null;
        }

        $count = count($newreplies);
        if ($count === 1) {
            // Single discussion: link directly to that thread.
            $disc = reset($newreplies);
            return [
                'is_new_reply' => true,
                'is_open_question' => false,
                'title' => get_string('forum_stats_relevant_new_reply', 'block_nudger'),
                'subtitle' => get_string('forum_stats_relevant_new_reply_detail', 'block_nudger', [
                    'name' => $disc->name,
                    'count' => $disc->replycount,
                ]),
                'url' => $CFG->wwwroot . '/mod/forum/discuss.php?d=' . $disc->id,
                'view_label' => $viewlabel,
            ];
        }

        // Multiple discussions: aggregate into one item, link to forum overview.
        $totalreplies = array_sum(array_column((array)$newreplies, 'replycount'));
        return [
            'is_new_reply' => true,
            'is_open_question' => false,
            'title' => get_string('forum_stats_relevant_new_reply', 'block_nudger'),
            'subtitle' => get_string('forum_stats_relevant_new_reply_summary', 'block_nudger', [
                'discussions' => $count,
                'replies' => $totalreplies,
            ]),
            'url' => self::get_course_forum_url($courseid),
            'view_label' => $viewlabel,
        ];
    }

    /**
     * Build the "open questions" item: aggregated count of unanswered
     * discussions the user started.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string $viewlabel Localised label for the view link
     * @return array|null Template item or null if there are no open questions
     */
    private static function build_open_question_item(int $userid, int $courseid, string $viewlabel): ?array {
        global $DB;

        $sql = "SELECT COUNT(fd.id)
                  FROM {forum_discussions} fd
                  JOIN {forum} f ON f.id = fd.forum
                 WHERE f.course = :courseid
                   AND fd.userid = :userid
                   AND NOT EXISTS (
                        SELECT 1
                          FROM {forum_posts} fp_reply
                         WHERE fp_reply.discussion = fd.id
                           AND fp_reply.parent > 0
                       )";

        $opencount = (int)$DB->count_records_sql($sql, [
            'courseid' => $courseid,
            'userid' => $userid,
        ]);

        if ($opencount <= 0) {
            return null;
        }

        return [
            'is_new_reply' => false,
            'is_open_question' => true,
            'title' => get_string('forum_stats_relevant_open_question', 'block_nudger'),
            'subtitle' => get_string(
                'forum_stats_relevant_open_question_count',
                'block_nudger',
                $opencount
            ),
            'url' => self::get_course_forum_url($courseid),
            'view_label' => $viewlabel,
        ];
    }

    /**
     * Count unanswered discussions started by the user.
     *
     * @param int $userid
     * @param int $courseid
     * @return int
     */
    private static function count_user_unanswered(int $userid, int $courseid): int {
        global $DB;

        if ($courseid <= 0 || $userid <= 0) {
            return 0;
        }

        $sql = "SELECT COUNT(fd.id)
                  FROM {forum_discussions} fd
                  JOIN {forum} f ON f.id = fd.forum
                 WHERE f.course = :courseid
                   AND fd.userid = :userid
                   AND NOT EXISTS (
                        SELECT 1
                          FROM {forum_posts} fp_reply
                         WHERE fp_reply.discussion = fd.id
                           AND fp_reply.parent > 0
                       )";

        return (int)$DB->count_records_sql($sql, [
            'courseid' => $courseid,
            'userid' => $userid,
        ]);
    }

    /**
     * Count new questions (student discussion starters) in the stats window.
     *
     * @param int $courseid
     * @param int $since
     * @param int $contextid
     * @return int
     */
    private static function count_student_questions(int $courseid, int $since, int $contextid): int {
        global $DB;

        $sql = "SELECT COUNT(fp.id)
                  FROM {forum_posts} fp
                  JOIN {forum_discussions} fd ON fd.id = fp.discussion
                  JOIN {forum} f ON f.id = fd.forum
                 WHERE f.course = :courseid
                   AND fp.parent = 0
                   AND fp.created >= :since
                   AND EXISTS (
                        SELECT 1
                          FROM {role_assignments} ra
                          JOIN {role} r ON r.id = ra.roleid
                         WHERE ra.userid = fp.userid
                           AND ra.contextid = :contextid
                           AND r.shortname = :rolename
                       )";

        return (int)$DB->count_records_sql($sql, [
            'courseid' => $courseid,
            'since' => $since,
            'contextid' => $contextid,
            'rolename' => self::STUDENT_ROLE_SHORTNAME,
        ]);
    }

    /**
     * Count answers (reply posts) to student questions in the stats window.
     *
     * @param int $courseid
     * @param int $since
     * @param int $contextid
     * @return int
     */
    private static function count_answer_posts(int $courseid, int $since, int $contextid): int {
        global $DB;

        $sql = "SELECT COUNT(fp.id)
                  FROM {forum_posts} fp
                  JOIN {forum_discussions} fd ON fd.id = fp.discussion
                  JOIN {forum} f ON f.id = fd.forum
                  JOIN {forum_posts} starter ON starter.id = fd.firstpost
                 WHERE f.course = :courseid
                   AND fp.parent > 0
                   AND fp.created >= :since
                   AND EXISTS (
                        SELECT 1
                          FROM {role_assignments} ra
                          JOIN {role} r ON r.id = ra.roleid
                         WHERE ra.userid = starter.userid
                           AND ra.contextid = :contextid
                           AND r.shortname = :rolename
                       )";

        return (int)$DB->count_records_sql($sql, [
            'courseid' => $courseid,
            'since' => $since,
            'contextid' => $contextid,
            'rolename' => self::STUDENT_ROLE_SHORTNAME,
        ]);
    }

    /**
     * Average response time (seconds) from question to first reply.
     *
     * @param int $courseid
     * @param int $since
     * @param int $contextid
     * @return float|null
     */
    private static function average_response_seconds(int $courseid, int $since, int $contextid): ?float {
        global $DB;

        $sql = "SELECT AVG(fr.created - starter.created)
                  FROM {forum_discussions} fd
                  JOIN {forum} f ON f.id = fd.forum
                  JOIN {forum_posts} starter ON starter.id = fd.firstpost
                  JOIN (
                        SELECT discussion, MIN(created) AS created
                          FROM {forum_posts}
                         WHERE parent > 0
                         GROUP BY discussion
                       ) fr ON fr.discussion = fd.id
                 WHERE f.course = :courseid
                   AND starter.created >= :since
                   AND EXISTS (
                        SELECT 1
                          FROM {role_assignments} ra
                          JOIN {role} r ON r.id = ra.roleid
                         WHERE ra.userid = starter.userid
                           AND ra.contextid = :contextid
                           AND r.shortname = :rolename
                       )";

        $avg = $DB->get_field_sql($sql, [
            'courseid' => $courseid,
            'since' => $since,
            'contextid' => $contextid,
            'rolename' => self::STUDENT_ROLE_SHORTNAME,
        ]);

        if ($avg === false || $avg === null) {
            return null;
        }

        return (float)$avg;
    }

    /**
     * Format a duration value into a short localized string.
     *
     * @param float|null $seconds
     * @return string
     */
    private static function format_duration_short(?float $seconds): string {
        if ($seconds === null || $seconds <= 0) {
            return '-';
        }

        if ($seconds < HOURSECS) {
            $minutes = max(1, (int)round($seconds / MINSECS));
            return get_string('time_minute_short', 'block_nudger', $minutes);
        }

        $hours = max(1, (int)round($seconds / HOURSECS));
        return get_string('time_hour_short', 'block_nudger', $hours);
    }

    /**
     * Get URL to course forum or fallback to course page.
     *
     * @param int $courseid
     * @return string
     */
    private static function get_course_forum_url(int $courseid): string {
        global $DB, $CFG;

        if ($courseid <= 0) {
            return $CFG->wwwroot;
        }

        $sql = "SELECT cm.id as cmid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.course = :courseid
                   AND m.name = 'forum'
                 ORDER BY cm.id ASC";

        $cm = $DB->get_record_sql($sql, ['courseid' => $courseid], IGNORE_MULTIPLE);

        if ($cm) {
            return $CFG->wwwroot . '/mod/forum/view.php?id=' . $cm->cmid;
        }

        return $CFG->wwwroot . '/course/view.php?id=' . $courseid;
    }
}
