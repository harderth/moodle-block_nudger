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
 * Nudge 9: Early Questions Encouragement.
 *
 * Encourages students to ask questions early in the semester (week 4 and week 9).
 * Targets students who have not posted in the forum yet.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class early_questions extends nudge {
    /**
     * Maximum number of times this nudge is allowed to trigger per semester.
     */
    private const MAX_TRIGGERED = 2;

    /**
     * Semester length in weeks (used as sliding window).
     */
    private const SEMESTER_WEEKS = 15;

    /**
     * Semester start date (must match exam_prep_activate).
     * TODO: Make configurable via plugin settings (admin_setting_configtext).
     * Current: 2025-12-17 (5 weeks ago) for testing - allows testing week 4,9 triggers.
     */
    private const SEMESTER_START = '2025-12-17';

    /**
     * Debug mode: when true, uses debug semester start date.
     */
    private const DEBUG_MODE = false;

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
     * Optional JSON data stored with the nudge.
     *
     * @var string|null
     */
    private ?string $checkeditems;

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

        // Store current week number to prevent duplicate triggers.
        $nudge->checkeditems = json_encode([
            'week' => self::get_current_semester_week(),
        ]);

        return $nudge;
    }

    /**
     * {@inheritDoc}
     *
     * Checks limits of this nudge:
     * - No more than 2x per semester (sliding 15-week window).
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
     * Provides data for rendering an early_questions nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        $courseid = (int)($nudgerecord->courseid ?? 0);

        // Get forum URL and teacher profile URL.
        $forumurl = self::get_course_forum_url($courseid);
        $teacherprofileurl = self::get_teacher_profile_url($courseid);

        $nudgecontext = [
            'nudgeid' => $nudgerecord->id,
            'courseid' => $courseid,
            'userid' => $nudgerecord->userid,
            'nudgetype' => self::get_nudgetype(),
            'icon' => '💬',
            'title' => get_string('early_questions_title', 'block_nudger'),
            'triggerdate' => self::format_trigger_date((int)$nudgerecord->timecreated),
            'info_text' => get_string('early_questions_info_text', 'block_nudger'),
            'intro_text' => get_string('early_questions_intro', 'block_nudger'),
            'advantages_title' => get_string('early_questions_advantages_title', 'block_nudger'),
            'advantages' => [
                get_string('early_questions_advantage_1', 'block_nudger'),
                get_string('early_questions_advantage_2', 'block_nudger'),
                get_string('early_questions_advantage_3', 'block_nudger'),
            ],
            'motivation' => get_string('early_questions_motivation', 'block_nudger'),
            'forum_url' => $forumurl,
            'teacher_profile_url' => $teacherprofileurl,
            'has_teacher' => !empty($teacherprofileurl),
        ];

        // Add info modal context.
        $infocontext = self::get_info_context();
        $nudgecontext["infocontext_json"] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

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
                    get_string('early_questions_info_data_1', 'block_nudger'),
                    get_string('early_questions_info_data_2', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('early_questions_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('early_questions_info_notice', 'block_nudger'),
            ],
        ];
    }

    /**
     * Calculate the current semester week.
     *
     * @return int Current week number (0 if semester hasn't started, capped at SEMESTER_WEEKS)
     */
    private static function get_current_semester_week(): int {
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
            $unit = $diff->days == 1 ? 'Tag' : 'Tagen';
        }

        return $value . ' ' . $unit;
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

        $sql = "SELECT cm.id AS cmid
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

    /**
     * Get teacher profile URL for this course.
     *
     * @param int $courseid
     * @return string
     */
    private static function get_teacher_profile_url(int $courseid): string {
        global $CFG;

        if ($courseid <= 0) {
            return '';
        }

        $context = context_course::instance($courseid);
        $teachers = get_enrolled_users($context, 'moodle/course:update', 0, 'u.id', null, 0, 1);

        if (!empty($teachers)) {
            $teacher = reset($teachers);
            return $CFG->wwwroot . '/user/profile.php?id=' . $teacher->id;
        }

        return '';
    }
}
