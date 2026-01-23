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
 * Nudge 10: Lecture active - notify students when teacher is active in forum.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lecture_active extends nudge {
    /**
     * Maximum number of times this nudge is allowed to trigger per week.
     */
    private const MAX_TRIGGERED = 2;

    /**
     * Time window in weeks for frequency limiting (2 weeks = max 2x per week).
     */
    private const TIME_WINDOW_WEEKS = 1;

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
     * Timestamp, date at which the nudge should be disabled automatically (24 hours).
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
        // Auto-expire after 24 hours as per requirements.
        $nudge->dateexpires = $now + (24 * HOURSECS);
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $USER->id;
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;

        // Store teacher post data in checkeditems.
        $data = $trigger->get_data();
        if (!empty($data)) {
            $nudge->checkeditems = json_encode($data);
        }

        return $nudge;
    }

    /**
     * {@inheritDoc}
     *
     * Checks limits of this nudge:
     * - No more than 2x per week (sliding 1-week window).
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        global $DB, $USER;

        $weekago = time() - (self::TIME_WINDOW_WEEKS * WEEKSECS);
        $where = implode(' AND ', [
            'userid = :userid',
            'component = :component',
            'target = :target',
            'action = :action',
            'timecreated > :weekago',
        ]);
        $params = [
            'userid' => $USER->id,
            'component' => 'block_nudger',
            'target' => 'nudge',
            'action' => 'triggered',
            'weekago' => $weekago,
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
     * Provides data for rendering a lecture_active nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        global $CFG;

        $courseid = (int)($nudgerecord->courseid ?? 0);
        $userid = (int)($nudgerecord->userid ?? 0);

        // Parse stored teacher post data.
        $data = [];
        if (!empty($nudgerecord->checkeditems)) {
            $data = json_decode($nudgerecord->checkeditems, true) ?? [];
        }

        $teachername = $data['teachername'] ?? get_string('lecture_active_unknown_teacher', 'block_nudger');
        $postcreated = $data['postcreated'] ?? time();
        $discussionid = $data['discussionid'] ?? 0;
        $forumid = $data['forumid'] ?? 0;

        // Calculate hours since teacher activity.
        $hourssince = self::calculate_hours_since($postcreated);

        // Build URLs.
        $forumurl = '';
        $discussionurl = '';
        if ($forumid > 0) {
            $cm = self::get_course_module_by_instance('forum', $forumid);
            if ($cm) {
                $forumurl = $CFG->wwwroot . '/mod/forum/view.php?id=' . $cm->id;
            }
        }
        if ($discussionid > 0) {
            $discussionurl = $CFG->wwwroot . '/mod/forum/discuss.php?d=' . $discussionid;
        }

        // Fallback to course page if no forum link.
        if (empty($forumurl) && $courseid > 0) {
            $forumurl = $CFG->wwwroot . '/course/view.php?id=' . $courseid;
        }
        if (empty($discussionurl)) {
            $discussionurl = $forumurl;
        }

        // Check if both URLs are different (to show both buttons).
        $showdiscussionbutton = !empty($discussionurl) && $discussionurl !== $forumurl;

        $nudgecontext = [
            'nudgeid' => $nudgerecord->id,
            'courseid' => $courseid,
            'userid' => $userid,
            'nudgetype' => self::get_nudgetype(),
            'icon' => '💬',
            'title' => get_string('lecture_active_title', 'block_nudger'),
            'triggerdate' => self::format_trigger_date((int)$nudgerecord->timecreated),
            'teachername' => $teachername,
            'hourssince' => $hourssince,
            'lastupdated' => get_string('lecture_active_last_activity', 'block_nudger', $hourssince),
            'intro' => get_string('lecture_active_intro', 'block_nudger'),
            'tip' => get_string('lecture_active_tip', 'block_nudger'),
            'forumurl' => $forumurl,
            'discussionurl' => $discussionurl,
            'showdiscussionbutton' => $showdiscussionbutton,
            'button_forum' => get_string('lecture_active_button_forum', 'block_nudger'),
            'button_posts' => get_string('lecture_active_button_posts', 'block_nudger'),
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
                    get_string('lecture_active_info_data_1', 'block_nudger'),
                    get_string('lecture_active_info_data_2', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('lecture_active_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('lecture_active_info_notice', 'block_nudger'),
            ],
        ];
    }

    /**
     * Calculate hours since a given timestamp.
     *
     * @param int $timestamp
     * @return int
     */
    private static function calculate_hours_since(int $timestamp): int {
        $diff = time() - $timestamp;
        return (int)floor($diff / HOURSECS);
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
     * Get course module record by module name and instance.
     *
     * @param string $modulename
     * @param int $instance
     * @return stdClass|false
     */
    private static function get_course_module_by_instance(string $modulename, int $instance) {
        global $DB;

        $sql = "SELECT cm.*
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE m.name = :modulename
                   AND cm.instance = :instance";

        return $DB->get_record_sql($sql, [
            'modulename' => $modulename,
            'instance' => $instance,
        ], IGNORE_MULTIPLE);
    }
}
