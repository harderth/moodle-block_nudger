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
use DateTimeImmutable;
use stdClass;

/**
 * Nudge 7: Forum activity encouragement.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum_activity extends nudge {
    /**
     * Maximum number of times this nudge is allowed to trigger per semester.
     */
    private const MAX_TRIGGERED = 1;

    /**
     * Semester length in weeks (used as sliding window).
     */
    private const SEMESTER_WEEKS = 15;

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
     * Checks limits of this nudge:
     * - No more than 1x per semester (sliding 15-week window).
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        global $DB, $USER;

        $semesterago = time() - (self::SEMESTER_WEEKS * WEEKSECS);
        $where = implode(' AND ', [
            'userid = :userid',
            'component = :component',
            'target = :target',
            'action = :action',
            'timecreated > :semesterago',
        ]);
        $params = [
            'userid' => $USER->id,
            'component' => 'block_nudger',
            'target' => 'nudge',
            'action' => 'triggered',
            'semesterago' => $semesterago,
        ];

        $logs = $DB->get_records_select('logstore_standard_log', $where, $params);
        $logs = array_filter($logs, function ($log) {
            if (empty($log->other)) {
                return false;
            }
            $other = json_decode($log->other);
            return $other && !empty($other->nudgetype) && $other->nudgetype === self::get_nudgetype();
        });

        return count($logs) >= self::MAX_TRIGGERED;
    }

    /**
     * {@inheritDoc}
     *
     * Provides data for rendering a forum_activity nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        $courseid = (int)($nudgerecord->courseid ?? 0);
        $userid = (int)($nudgerecord->userid ?? 0);
        $firstvisit = self::get_first_forum_visit_time($courseid, $userid);
        $reads = self::count_read_posts($courseid, $userid, $firstvisit);

        $links = self::get_course_forum_links($courseid);

        $nudgecontext = [
            'nudgeid' => $nudgerecord->id,
            'courseid' => $courseid,
            'userid' => $userid,
            'nudgetype' => self::get_nudgetype(),
            'icon' => '💬',
            'title' => get_string('forum_activity_title', 'block_nudger'),
            'triggerdate' => self::format_trigger_date((int)$nudgerecord->timecreated),
            'stats_prefix' => get_string(
                'forum_activity_stats_prefix',
                'block_nudger',
                self::format_weeks_text($firstvisit)
            ),
            'reads' => $reads,
            'reads_label' => self::format_reads_label($reads),
            'reads_suffix' => get_string('forum_activity_read_suffix', 'block_nudger'),
            'question' => get_string('forum_activity_question', 'block_nudger'),
            'options' => [
                [
                    'icon' => '❓',
                    'title' => get_string('forum_activity_option_question', 'block_nudger'),
                    'url' => $links['askurl'],
                ],
                [
                    'icon' => '💬',
                    'title' => get_string('forum_activity_option_answer', 'block_nudger'),
                    'url' => $links['answerurl'],
                ],
            ],
            'forumurl' => $links['forumurl'],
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
                    get_string('forum_activity_info_data_1', 'block_nudger'),
                    get_string('forum_activity_info_data_2', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('forum_activity_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('forum_activity_info_notice', 'block_nudger'),
            ],
        ];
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
     * Format week text for the stats line.
     *
     * @param int|null $firstvisit
     * @return string
     */
    private static function format_weeks_text(?int $firstvisit): string {
        $weeks = 0;
        if ($firstvisit) {
            $weeks = (int)floor((time() - $firstvisit) / WEEKSECS);
            $weeks = max(1, $weeks);
        }

        $label = $weeks === 1
            ? get_string('forum_activity_week_single', 'block_nudger')
            : get_string('forum_activity_week_plural', 'block_nudger');

        return $weeks . ' ' . $label;
    }

    /**
     * Get the correct label for the read count (Beitrag/Beiträge).
     *
     * @param int $reads
     * @return string
     */
    private static function format_reads_label(int $reads): string {
        if ($reads === 1) {
            return get_string('forum_activity_read_label_single', 'block_nudger');
        }

        return get_string('forum_activity_read_label_plural', 'block_nudger');
    }

    /**
     * Count read forum posts for the user in this course.
     *
     * @param int $courseid
     * @param int $userid
     * @param int|null $since
     * @return int
     */
    private static function count_read_posts(int $courseid, int $userid, ?int $since): int {
        global $DB;

        $since = $since ?? 0;

        $sql = "SELECT COUNT(*)
                  FROM {logstore_standard_log} l
                 WHERE l.courseid = :courseid
                   AND l.userid = :userid
                   AND l.component = :component
                   AND l.action = :action
                   AND l.target IN (:targetpost, :targetdiscussion)
                   AND l.timecreated >= :since";

        return (int)$DB->count_records_sql($sql, [
            'courseid' => $courseid,
            'userid' => $userid,
            'component' => 'mod_forum',
            'action' => 'viewed',
            'targetpost' => 'post',
            'targetdiscussion' => 'discussion',
            'since' => $since,
        ]);
    }

    /**
     * Get the timestamp of the first forum visit by the user in this course.
     *
     * @param int $courseid
     * @param int $userid
     * @return int|null
     */
    private static function get_first_forum_visit_time(int $courseid, int $userid): ?int {
        global $DB;

        $sql = "SELECT MIN(timecreated)
                  FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND component = :component
                   AND action = :action";

        $firstvisit = $DB->get_field_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
            'component' => 'mod_forum',
            'action' => 'viewed',
        ]);

        if (!$firstvisit) {
            return null;
        }

        return (int)$firstvisit;
    }

    /**
     * Get URLs to course forum actions or fallback to course page.
     *
     * @param int $courseid
     * @return array
     */
    private static function get_course_forum_links(int $courseid): array {
        global $DB, $CFG;

        $fallback = $courseid > 0
            ? $CFG->wwwroot . '/course/view.php?id=' . $courseid
            : $CFG->wwwroot;
        $links = [
            'forumurl' => $fallback,
            'askurl' => $fallback,
            'answerurl' => $fallback,
        ];

        if ($courseid <= 0) {
            return $links;
        }

        $sql = "SELECT cm.id AS cmid, cm.instance AS forumid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.course = :courseid
                   AND m.name = 'forum'
                 ORDER BY cm.id ASC";

        $cm = $DB->get_record_sql($sql, ['courseid' => $courseid], IGNORE_MULTIPLE);

        if ($cm) {
            $links['forumurl'] = $CFG->wwwroot . '/mod/forum/view.php?id=' . $cm->cmid;
            $links['askurl'] = $CFG->wwwroot . '/mod/forum/post.php?forum=' . $cm->forumid;
            $links['answerurl'] = $links['forumurl'];
        }

        return $links;
    }
}
