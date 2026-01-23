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
use DateTimeImmutable;
use stdClass;

/**
 * Nudge 6: Aggregated forum statistics.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum_stats extends nudge {
    /**
     * Stats window in days ("this week").
     */
    private const STATS_WINDOW_DAYS = 7;

    /**
     * Role shortname used to identify students.
     */
    private const STUDENT_ROLE_SHORTNAME = 'student';

    /**
     * User who receives the nudge.
     *
     * @var int
     */
    private int $userid;

    /**
     * The type of the trigger that triggered the nudge.
     *
     * @var string
     */
    private string $triggerinfo;

    /**
     * Timestamp, date at which the nudge should be disabled automatically.
     *
     * @var int|null
     */
    private ?int $dateexpires;

    /**
     * The last time the nudge was modified. Required by db.
     *
     * @var int
     */
    private int $timemodified;

    /**
     * Time the nudge was created, set on creation.
     *
     * @var int
     */
    private int $timecreated;

    /**
     * The user who last modified the nudge.
     *
     * @var int
     */
    private int $usermodified;

    /**
     * Value representing the state a nudge is in. Constants are defined in {@see nudge}.
     *
     * @var int
     */
    private int $state;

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
        $nudge->dateexpires = null;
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
        $debugstats = self::get_debug_stats_override($nudgerecord);
        $stats = $debugstats ? self::format_debug_stats($debugstats) : self::get_stats_context($courseid);
        $updated = self::format_update_date((int)$nudgerecord->timecreated);
        if ($debugstats && !empty($debugstats['updated'])) {
            $updated = (string)$debugstats['updated'];
        }

        $nudgecontext = [
            'nudgeid' => $nudgerecord->id,
            'courseid' => $courseid,
            'userid' => $nudgerecord->userid,
            'nudgetype' => self::get_nudgetype(),
            'icon' => '💬',
            'title' => get_string('forum_stats_title', 'block_nudger'),
            'triggerdate' => self::format_trigger_date((int)$nudgerecord->timecreated),
            'updated' => $updated,
            'stats' => $stats,
            'motivation_text' => get_string('forum_stats_motivation', 'block_nudger'),
            'forumurl' => self::get_course_forum_url($courseid),
        ];

        // Add info modal context.
        $infocontext = self::get_info_context();
        $nudgecontext['infocontext_json'] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

        return $nudgecontext;
    }

    /**
     * Get information context for the info modal.
     * This method defines what data/purpose/privacy info is shown to users.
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
     * Read optional debug stats override from checkeditems JSON.
     *
     * @param stdClass $nudgerecord
     * @return array|null
     */
    private static function get_debug_stats_override(stdClass $nudgerecord): ?array {
        if (empty($nudgerecord->checkeditems)) {
            return null;
        }

        $checkeditems = json_decode($nudgerecord->checkeditems, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        if (empty($checkeditems['debug_stats']) || !is_array($checkeditems['debug_stats'])) {
            return null;
        }

        return $checkeditems['debug_stats'];
    }

    /**
     * Format debug stats into the template structure.
     *
     * @param array $debugstats
     * @return array
     */
    private static function format_debug_stats(array $debugstats): array {
        return [
            [
                'icon' => '👁️',
                'variant' => 'blue',
                'value' => $debugstats['reads'] ?? 0,
                'label' => get_string('forum_stats_read_label', 'block_nudger'),
            ],
            [
                'icon' => '?',
                'variant' => 'red',
                'value' => $debugstats['questions'] ?? 0,
                'label' => get_string('forum_stats_questions_label', 'block_nudger'),
            ],
            [
                'icon' => '✓',
                'variant' => 'green',
                'value' => $debugstats['answers'] ?? 0,
                'label' => get_string('forum_stats_answers_label', 'block_nudger'),
            ],
            [
                'icon' => '⏱️',
                'variant' => 'orange',
                'value' => $debugstats['avg_response'] ?? '-',
                'label' => get_string('forum_stats_response_label', 'block_nudger'),
            ],
        ];
    }

    /**
     * Build stats array for template context.
     *
     * @param int $courseid
     * @return array
     */
    private static function get_stats_context(int $courseid): array {
        $since = time() - (self::STATS_WINDOW_DAYS * DAYSECS);
        $contextid = $courseid > 0 ? context_course::instance($courseid)->id : 0;

        $reads = ($courseid > 0 && $contextid > 0)
            ? self::count_read_posts($courseid, $since, $contextid)
            : 0;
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
                'icon' => '👁️',
                'variant' => 'blue',
                'value' => $reads,
                'label' => get_string('forum_stats_read_label', 'block_nudger'),
            ],
            [
                'icon' => '?',
                'variant' => 'red',
                'value' => $questions,
                'label' => get_string('forum_stats_questions_label', 'block_nudger'),
            ],
            [
                'icon' => '✓',
                'variant' => 'green',
                'value' => $answers,
                'label' => get_string('forum_stats_answers_label', 'block_nudger'),
            ],
            [
                'icon' => '⏱️',
                'variant' => 'orange',
                'value' => $avgdisplay,
                'label' => get_string('forum_stats_response_label', 'block_nudger'),
            ],
        ];
    }

    /**
     * Count read forum posts (total read events) in the stats window.
     *
     * @param int $courseid Course ID
     * @param int $since Timestamp to count from
     * @param int $contextid Context ID
     * @return int
     */
    private static function count_read_posts(int $courseid, int $since, int $contextid): int {
        global $DB;

        $sql = "SELECT COUNT(*)
                  FROM {logstore_standard_log} l
                 WHERE l.courseid = :courseid
                   AND l.component = :component
                   AND l.action = :action
                   AND l.target IN (:targetpost, :targetdiscussion)
                   AND l.timecreated >= :since
                   AND EXISTS (
                        SELECT 1
                          FROM {role_assignments} ra
                          JOIN {role} r ON r.id = ra.roleid
                         WHERE ra.userid = l.userid
                           AND ra.contextid = :contextid
                           AND r.shortname = :rolename
                       )";

        return (int)$DB->count_records_sql($sql, [
            'courseid' => $courseid,
            'component' => 'mod_forum',
            'action' => 'viewed',
            'targetpost' => 'post',
            'targetdiscussion' => 'discussion',
            'since' => $since,
            'contextid' => $contextid,
            'rolename' => self::STUDENT_ROLE_SHORTNAME,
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
     * Format a human readable trigger date string.
     *
     * @param int $timecreated
     * @return string
     */
    private static function format_trigger_date(int $timecreated): string {
        $then = new DateTimeImmutable("@$timecreated");
        $now = new DateTimeImmutable("now");
        $diff = $now->diff($then, true);

        $totalminutes = $diff->days * 24 * 60 + $diff->h * 60 + $diff->i;
        $totalhours = $diff->days * 24 + $diff->h;

        if ($totalminutes < 60) {
            $value = $totalminutes;
            $unit = $totalminutes == 1 ? 'Minute' : 'Minuten';
        } else if ($totalhours < 24) {
            $value = $totalhours;
            $unit = $totalhours == 1 ? 'Stunde' : 'Stunden';
        } else {
            $value = $diff->days;
            $unit = $diff->days == 1 ? 'Tag' : 'Tage';
        }

        return $value . ' ' . $unit;
    }

    /**
     * Format a short update duration string (Min./Std./Tg.).
     *
     * @param int $timecreated
     * @return string
     */
    private static function format_update_date(int $timecreated): string {
        $diffseconds = max(0, time() - $timecreated);
        $minutes = (int)floor($diffseconds / MINSECS);

        if ($minutes < 60) {
            return $minutes . ' Min.';
        }

        $hours = (int)floor($diffseconds / HOURSECS);
        if ($hours < 24) {
            return $hours . ' Std.';
        }

        $days = (int)floor($diffseconds / DAYSECS);
        return $days . ' Tg.';
    }

    /**
     * Format a duration value into "xh" or "y Min.".
     *
     * @param float|null $seconds
     * @return string
     */
    private static function format_duration_short(?float $seconds): string {
        if ($seconds === null || $seconds <= 0) {
            return '-';
        }

        if ($seconds < HOURSECS) {
            $minutes = (int)round($seconds / MINSECS);
            return max(1, $minutes) . ' Min.';
        }

        $hours = (int)round($seconds / HOURSECS);
        return max(1, $hours) . 'h';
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
