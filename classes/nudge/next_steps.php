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
use DateInterval;
use DateTimeImmutable;
use stdClass;

/**
 * A nudge that displays next steps: semester progress, upcoming tasks, and new materials.
 * Triggered after >5 days of inactivity in a course.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class next_steps extends nudge {
    /**
     * Maximum number of times this nudge is allowed to trigger in a week.
     */
    private const MAX_TRIGGERED = 1;

    // Note: SEMESTER_START and SEMESTER_WEEKS are inherited from parent::nudge.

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
        $nudge = new next_steps();
        $nudge->userid = $USER->id;
        $nudge->courseid = $trigger->get_courseid();
        $nudge->triggerinfo = $trigger::get_triggertype();
        // Auto-expire after 3 days as per requirements.
        $nudge->dateexpires = $now + (3 * DAYSECS);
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
     * - No more than 1x in a week.
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        global $USER;
        return self::count_triggered_in_week((int)$USER->id) >= self::MAX_TRIGGERED;
    }

    /**
     * Creates a new nudge from the scheduled task context (no $USER available).
     *
     * @param int $userid
     * @param int $courseid
     * @return self
     */
    public static function from_task(int $userid, int $courseid): self {
        $now = time();
        $nudge = new next_steps();
        $nudge->userid = $userid;
        $nudge->courseid = $courseid;
        $nudge->triggerinfo = 'task_user_inactivity';
        $nudge->dateexpires = $now + DAYSECS; // 24h expiry for task-created nudges.
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $userid;
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;
        return $nudge;
    }

    /**
     * Check weekly nudge trigger limit for a specific user across all courses (used by scheduled task without $USER).
     * Equivalent to is_cancelled() but accepts explicit $userid instead of using $USER.
     *
     * @param int $userid
     * @return bool True if limit exceeded
     */
    public static function is_cancelled_for_user(int $userid): bool {
        return self::count_triggered_in_week($userid) >= self::MAX_TRIGGERED;
    }

    /**
     * Count how many times this nudge type was triggered for a user in the past week.
     *
     * @param int $userid
     * @return int
     */
    private static function count_triggered_in_week(int $userid): int {
        global $DB;
        $oneweekago = (new \DateTimeImmutable("now"))->sub(\DateInterval::createFromDateString('1 week'))->format("U");
        $where = implode(' AND ', [
            'userid = :userid',
            'component = :component',
            'target = :target',
            'action = :action',
            'timecreated > :oneweekago',
        ]);
        $params = [
            'userid' => $userid,
            'component' => "block_nudger",
            'target' => "nudge",
            'action' => "triggered",
            'oneweekago' => $oneweekago,
        ];
        $logs = $DB->get_records_select('logstore_standard_log', $where, $params);
        $logs = array_filter(
            $logs,
            fn($log) => ($decoded = json_decode($log->other)) && $decoded->nudgetype == self::get_nudgetype()
        );
        return \count($logs);
    }

    /**
     * Returns the priority level for next_steps nudges.
     * HIGH priority by default (can be CRITICAL if deadline < 3 days).
     *
     * @return int PRIORITY_HIGH (30)
     */
    public static function get_priority(): int {
        return self::PRIORITY_HIGH;
    }

    /**
     * Calculate the current semester progress.
     *
     * @return array Array with current_week, total_weeks, percentage, label, and week_text
     */
    private static function get_semester_progress(): array {
        // Use central semester week calculation from parent class.
        $currentweek = parent::get_current_semester_week();
        $totalweeks = parent::SEMESTER_WEEKS;

        $percentage = ($currentweek > 0)
            ? round(($currentweek / $totalweeks) * 100)
            : 0;

        return [
            'current_week' => $currentweek,
            'total_weeks' => $totalweeks,
            'percentage' => $percentage,
            'label' => get_string('next_steps_semester_progress', 'block_nudger'),
            'week_text' => get_string(
                'next_steps_week_of',
                'block_nudger',
                (object)['current' => $currentweek, 'total' => $totalweeks]
            ),
        ];
    }

    /**
     * Get upcoming assignments with deadlines in the next 7 days.
     *
     * @param int $courseid Course ID
     * @param int $userid User ID
     * @return array|null First upcoming assignment or null if none
     */
    private static function get_upcoming_assignment(int $courseid, int $userid): ?array {
        global $DB;

        $now = time();
        $sevendays = $now + (7 * DAYSECS);

        // Find assignments and quizzes with upcoming deadlines within 7 days.
        $sql = "SELECT a.id, a.name, a.duedate as deadline, cm.id as cmid, 'assign' as modtype
                FROM {assign} a
                JOIN {course_modules} cm ON cm.instance = a.id
                JOIN {modules} m ON cm.module = m.id
                WHERE a.course = :courseid
                  AND m.name = 'assign'
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0
                  AND a.duedate > :now
                  AND a.duedate <= :sevendays

                UNION ALL

                SELECT q.id, q.name, q.timeclose as deadline, cm.id as cmid, 'quiz' as modtype
                FROM {quiz} q
                JOIN {course_modules} cm ON cm.instance = q.id
                JOIN {modules} m ON cm.module = m.id
                WHERE q.course = :courseid2
                  AND m.name = 'quiz'
                  AND q.timeclose > 0
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0
                  AND q.timeclose > :now2
                  AND q.timeclose <= :sevendays2

                ORDER BY deadline ASC";

        $item = $DB->get_record_sql($sql, [
            'courseid' => $courseid,
            'courseid2' => $courseid,
            'now' => $now,
            'now2' => $now,
            'sevendays' => $sevendays,
            'sevendays2' => $sevendays,
        ], IGNORE_MULTIPLE);

        if (!$item) {
            return null;
        }

        $deadlinedays = (int)floor(($item->deadline - $now) / DAYSECS);

        // Determine badge urgency class based on days left.
        // Urgent (red): today (0 days) or tomorrow (1 day).
        // Warning (orange): 2-3 days.
        // Default (blue): 4+ days.
        $badgeclass = '';
        if ($deadlinedays <= 1) {
            $badgeclass = 'block_nudger_item_box_badge--urgent';
        } else if ($deadlinedays <= 3) {
            $badgeclass = 'block_nudger_item_box_badge--warning';
        }

        if ($item->modtype === 'assign') {
            $url = (new \moodle_url('/mod/assign/view.php', ['id' => $item->cmid]))->out(false);
        } else {
            $url = (new \moodle_url('/mod/quiz/view.php', ['id' => $item->cmid]))->out(false);
        }

        return [
            'title' => $item->name,
            'deadline_days' => $deadlinedays,
            'deadline_text' => get_string(
                ($deadlinedays == 1) ? 'deadline_badge_singular' : 'deadline_badge',
                'block_nudger',
                $deadlinedays
            ),
            'badge_class' => $badgeclass,
            'label' => get_string('next_steps_task', 'block_nudger'),
            'url' => $url,
            'checked' => false,
        ];
    }

    /**
     * Get new materials that the user hasn't viewed yet.
     *
     * @param int $courseid Course ID
     * @param int $userid User ID
     * @return array|null First new material or null if none
     */
    private static function get_new_material(int $courseid, int $userid): ?array {
        global $DB;

        $now = time();
        $twodaysago = $now - (2 * DAYSECS);

        // Find new materials that became visible in the last 2 days that haven't been viewed yet.
        // Use COALESCE to prefer visibility timestamp over creation time.
        // This way, if we have tracked when content became visible, we use that.
        // Otherwise we fall back to when it was added.
        $sql = "SELECT cm.id as cmid, cm.module, cm.instance, m.name as modname,
                       COALESCE(bv.timevisible, cm.added) as effective_time
                FROM {course_modules} cm
                JOIN {modules} m ON cm.module = m.id
                LEFT JOIN {block_nudger_visibility} bv ON bv.cmid = cm.id
                WHERE cm.course = :courseid
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0
                  AND COALESCE(bv.timevisible, cm.added) > :twodaysago
                  AND m.name IN ('resource', 'folder', 'page', 'url', 'book')
                  AND NOT (m.name = 'folder' AND EXISTS (
                      SELECT 1 FROM {folder} f
                      WHERE f.id = cm.instance AND f.display = 1
                  ))
                  AND NOT EXISTS (
                      SELECT 1 FROM {logstore_standard_log} lsl
                      WHERE lsl.userid = :userid
                        AND lsl.courseid = :courseid2
                        AND lsl.contextinstanceid = cm.id
                        AND lsl.target = 'course_module'
                        AND lsl.action = 'viewed'
                  )
                ORDER BY COALESCE(bv.timevisible, cm.added) DESC";

        $module = $DB->get_record_sql($sql, [
            'courseid' => $courseid,
            'courseid2' => $courseid,
            'userid' => $userid,
            'twodaysago' => $twodaysago,
        ], IGNORE_MULTIPLE);

        if (!$module) {
            return null;
        }

        // Get the module info.
        $modinfo = get_fast_modinfo($courseid);
        try {
            $cm = $modinfo->get_cm($module->cmid);
        } catch (\moodle_exception $e) {
            return null; // Module was deleted between query and rendering.
        }

        if (!$cm->url) {
            return null;
        }

        return [
            'title' => $cm->name,
            'label' => get_string('next_steps_material', 'block_nudger'),
            'new_text' => get_string('next_steps_new', 'block_nudger'),
            'url' => $cm->url->out(false),
            'checked' => false,
        ];
    }

    /**
     * Check if there are any items (assignments or materials) to show.
     *
     * @param int $courseid Course ID
     * @param int $userid User ID
     * @return bool True if at least one item exists
     */
    public static function has_items(int $courseid, int $userid): bool {
        $task = self::get_upcoming_assignment($courseid, $userid);
        $material = self::get_new_material($courseid, $userid);
        return ($task !== null || $material !== null);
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
                    get_string('next_steps_info_data_1', 'block_nudger'),
                    get_string('next_steps_info_data_2', 'block_nudger'),
                    get_string('next_steps_info_data_3', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('next_steps_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('next_steps_info_notice', 'block_nudger'),
            ],
        ];
    }

    /**
     * {@inheritDoc}
     *
     * Provides data for rendering a next_steps nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        global $USER;

        // Deactivate if no upcoming deadline exists anymore.
        if (self::deactivate_if_no_deadline($nudgerecord)) {
            return []; // Nudge is now inactive — caller will not display it.
        }

        $nudgecontext = [];
        $nudgecontext["nudgeid"] = $nudgerecord->id;
        $nudgecontext["userid"] = $nudgerecord->userid;
        $nudgecontext["nudgetype"] = self::get_nudgetype();
        $nudgecontext["triggerdate"] = parent::format_trigger_date((int)$nudgerecord->timecreated);
        $nudgecontext["userfullname"] = fullname($USER);
        $nudgecontext["title"] = get_string('next_steps_title', 'block_nudger');

        // Semester progress.
        $nudgecontext["semester_progress"] = self::get_semester_progress();

        // Get checkbox state from database.
        $checkeditems = !empty($nudgerecord->checkeditems)
            ? json_decode($nudgerecord->checkeditems, true)
            : ['task' => false, 'material' => false];

        // Get task and material.
        $courseid = (int)($nudgerecord->courseid ?? 0);
        $task = null;
        $material = null;

        if ($courseid > 0) {
            $task = self::get_upcoming_assignment($courseid, $nudgerecord->userid);
            $material = self::get_new_material($courseid, $nudgerecord->userid);
        }

        // Add checked state to task and material.
        if ($task) {
            $task['checked'] = $checkeditems['task'] ?? false;
        }
        if ($material) {
            $material['checked'] = $checkeditems['material'] ?? false;
        }

        $nudgecontext["task"] = $task;
        $nudgecontext["material"] = $material;

        // Add info modal context.
        $infocontext = self::get_info_context();
        $nudgecontext["infocontext_json"] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

        return $nudgecontext;
    }

    /**
     * Minimum page views before fallback deactivation.
     */
    private const MIN_PAGE_VIEWS_FALLBACK = 5;

    /**
     * Deactivate next_steps nudge based on interaction or page view fallback.
     *
     * Deactivation occurs when EITHER:
     * 1. The displayed assignment or material has been viewed by the user, OR
     * 2. User has viewed the course 5+ times since nudge creation (fallback)
     *
     * This mirrors the welcome_back behavior but adapted for next_steps content.
     * Called on course_viewed event.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    public static function deactivate_after_page_views(int $userid, int $courseid): void {
        global $DB;

        // Find active next_steps nudges for this user/course.
        $sql = "SELECT id, timecreated FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state";

        $records = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
            'nudgetype' => 'next_steps',
            'state' => nudge::STATE_ACTIVE,
        ]);

        // If no active next_steps nudge exists, nothing to do.
        if (empty($records)) {
            return;
        }

        foreach ($records as $record) {
            // Check 1: Has the user interacted with the displayed content?
            if (self::has_interacted_with_content($userid, $courseid, $record->timecreated)) {
                $DB->set_field('block_nudger_nudges', 'state', nudge::STATE_INACTIVE, ['id' => $record->id]);
                continue;
            }

            // Check 2: Fallback - count course views since nudge was created.
            $sqlcount = "SELECT COUNT(*)
                          FROM {logstore_standard_log}
                          WHERE userid = :userid
                            AND courseid = :courseid
                            AND target = 'course'
                            AND action = 'viewed'
                            AND timecreated > :nudge_created";

            $viewcount = $DB->count_records_sql($sqlcount, [
                'userid' => $userid,
                'courseid' => $courseid,
                'nudge_created' => $record->timecreated,
            ]);

            // Deactivate if 5 or more page views (fallback).
            if ($viewcount >= self::MIN_PAGE_VIEWS_FALLBACK) {
                $DB->set_field('block_nudger_nudges', 'state', nudge::STATE_INACTIVE, ['id' => $record->id]);
            }
        }
    }

    /**
     * Deactivate this nudge if no upcoming deadline exists within 7 days.
     * Called at render time to ensure relevance.
     *
     * @param \stdClass $nudgerecord The nudge DB record
     * @return bool True if nudge was deactivated
     */
    public static function deactivate_if_no_deadline(\stdClass $nudgerecord): bool {
        global $DB;

        $courseid = (int)($nudgerecord->courseid ?? 0);
        $userid = (int)($nudgerecord->userid ?? 0);

        if ($courseid <= 0 || $userid <= 0) {
            return false;
        }

        $assignment = self::get_upcoming_assignment($courseid, $userid);
        if ($assignment !== null) {
            return false; // Still has deadline — keep active.
        }

        // No deadline found — deactivate.
        $DB->set_field('block_nudger_nudges', 'state', nudge::STATE_INACTIVE, ['id' => $nudgerecord->id]);
        return true;
    }

    /**
     * Check if user has interacted with the content shown in next_steps nudge.
     *
     * Checks if the user has viewed either:
     * - An assignment with deadline within 7 days (the type shown in the nudge)
     * - A new material from the last 48 hours (the type shown in the nudge)
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $nudgecreated Timestamp when the nudge was created
     * @return bool True if user has interacted with relevant content
     */
    private static function has_interacted_with_content(int $userid, int $courseid, int $nudgecreated): bool {
        global $DB;

        // Check if user viewed any assignment or quiz module since nudge was created.
        $assignviewed = $DB->record_exists_sql(
            "SELECT 1 FROM {logstore_standard_log}
              WHERE userid = :userid
                AND courseid = :courseid
                AND component IN ('mod_assign', 'mod_quiz')
                AND action = 'viewed'
                AND timecreated > :nudgecreated",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'nudgecreated' => $nudgecreated,
            ]
        );

        if ($assignviewed) {
            return true;
        }

        // Check if user viewed any resource/material module since nudge was created.
        $materialviewed = $DB->record_exists_sql(
            "SELECT 1 FROM {logstore_standard_log}
              WHERE userid = :userid
                AND courseid = :courseid
                AND component IN ('mod_resource', 'mod_folder', 'mod_page', 'mod_url', 'mod_book')
                AND action = 'viewed'
                AND timecreated > :nudgecreated",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'nudgecreated' => $nudgecreated,
            ]
        );

        return $materialviewed;
    }
}
