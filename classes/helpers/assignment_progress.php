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

namespace block_nudger\helpers;

/**
 * Assignment progress helper class.
 *
 * Provides shared functionality for calculating assignment progress
 * across different nudge types (exam_personal, exam_generic).
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignment_progress {
    /**
     * Calculates assignment completion progress for a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Progress data with keys:
     *               - completed: Number of submitted assignments
     *               - total: Total number of visible assignments
     *               - percentage: Completion percentage (0-100)
     *               - pending_items: Array of pending assignment details
     */
    public static function calculate_progress(int $userid, int $courseid): array {
        global $DB;

        // Get all visible assignments in the course.
        // Updated query: add cm.course condition to ensure proper JOIN.
        $sql = "SELECT a.id, a.name, a.duedate, cm.id as cmid
                FROM {assign} a
                JOIN {course_modules} cm ON cm.instance = a.id AND cm.course = a.course
                JOIN {modules} m ON cm.module = m.id
                WHERE a.course = :courseid
                  AND m.name = 'assign'
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0
                ORDER BY a.duedate ASC";

        $assignments = $DB->get_records_sql($sql, ['courseid' => $courseid]);

        $totalassignments = count($assignments);
        $completed = 0;
        $pendingitems = [];

        if ($totalassignments === 0) {
            return [
                'completed' => 0,
                'total' => 0,
                'percentage' => 0,
                'pending_items' => [],
            ];
        }

        // Batch-load all submitted assignments for this user to avoid N+1 queries.
        $assignids = array_keys($assignments);
        [$insql, $inparams] = $DB->get_in_or_equal($assignids, SQL_PARAMS_NAMED);
        $inparams['userid'] = $userid;
        $submittedassignments = $DB->get_records_sql(
            "SELECT assignment
             FROM {assign_submission}
             WHERE assignment $insql AND userid = :userid AND status = 'submitted'",
            $inparams
        );

        // Check submission status for each assignment.
        foreach ($assignments as $assign) {
            $submitted = isset($submittedassignments[$assign->id]);

            if ($submitted) {
                $completed++;
            } else {
                // Assignment is pending - add to pending items list.
                $now = time();

                // Skip overdue assignments (deadline has passed).
                if ($assign->duedate > 0 && $assign->duedate < $now) {
                    continue;
                }

                // Format deadline for display.
                $deadlinetext = '';
                if ($assign->duedate > 0) {
                    $deadlinetext = userdate($assign->duedate, '%d.%m');
                }

                // Calculate days left (if duedate exists).
                $daysleft = 0;
                if ($assign->duedate > 0) {
                    $daysleft = (int) ceil(($assign->duedate - $now) / DAYSECS);
                }

                // Determine badge urgency class based on days left.
                // Urgent (red): today (0 days) or tomorrow (1 day).
                // Warning (orange): 2-3 days.
                // Default (blue): 4+ days or no deadline.
                $badgeclass = '';
                if ($assign->duedate > 0) {
                    if ($daysleft <= 1) {
                        $badgeclass = 'block_nudger_deadline_badge--urgent';
                    } else if ($daysleft <= 3) {
                        $badgeclass = 'block_nudger_deadline_badge--warning';
                    }
                }

                // Generate URL for assignment.
                $url = (new \moodle_url('/mod/assign/view.php', ['id' => $assign->cmid]))->out(false);

                $pendingitems[] = [
                    'title' => $assign->name,
                    'deadline' => $deadlinetext,
                    'days_left' => $daysleft,
                    'badge_class' => $badgeclass,
                    'url' => $url,
                    'duedate_raw' => $assign->duedate, // For sorting.
                ];
            }
        }

        // Sort pending items by deadline (prioritize items with deadlines, then by date).
        usort($pendingitems, function ($a, $b) {
            // Items with no deadline go to the end.
            if ($a['duedate_raw'] == 0 && $b['duedate_raw'] == 0) {
                return 0;
            }
            if ($a['duedate_raw'] == 0) {
                return 1;
            }
            if ($b['duedate_raw'] == 0) {
                return -1;
            }
            // Sort by deadline (earliest first).
            return $a['duedate_raw'] <=> $b['duedate_raw'];
        });

        // Limit to max 3 pending items.
        $pendingitems = array_slice($pendingitems, 0, 3);

        // Remove duedate_raw as it's not needed in template.
        foreach ($pendingitems as &$item) {
            unset($item['duedate_raw']);
        }

        // Calculate completion percentage.
        $percentage = ($totalassignments > 0)
            ? (int) round(($completed / $totalassignments) * 100)
            : 0;

        return [
            'completed' => $completed,
            'total' => $totalassignments,
            'percentage' => $percentage,
            'pending_items' => $pendingitems,
        ];
    }

    /**
     * Retrieves all assignments with their status for a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Array of assignment data with keys:
     *               - id: Assignment ID
     *               - name: Assignment name
     *               - duedate: Due date timestamp
     *               - status: 'submitted' or 'pending'
     *               - cmid: Course module ID
     *               - url: Assignment URL
     */
    public static function get_assignments_with_status(int $userid, int $courseid): array {
        global $DB;

        // Get all visible assignments.
        $sql = "SELECT a.id, a.name, a.duedate, cm.id as cmid
                FROM {assign} a
                JOIN {course_modules} cm ON cm.instance = a.id AND cm.course = a.course
                JOIN {modules} m ON cm.module = m.id
                WHERE a.course = :courseid
                  AND m.name = 'assign'
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0
                ORDER BY a.duedate ASC";

        $assignments = $DB->get_records_sql($sql, ['courseid' => $courseid]);

        $assignmentswithstatus = [];

        // Batch-load all submitted assignments for this user to avoid N+1 queries.
        if (!empty($assignments)) {
            $assignids = array_keys($assignments);
            [$insql, $inparams] = $DB->get_in_or_equal($assignids, SQL_PARAMS_NAMED);
            $inparams['userid'] = $userid;
            $submittedassignments = $DB->get_records_sql(
                "SELECT assignment
                 FROM {assign_submission}
                 WHERE assignment $insql AND userid = :userid AND status = 'submitted'",
                $inparams
            );
        } else {
            $submittedassignments = [];
        }

        foreach ($assignments as $assign) {
            // Check if submitted.
            $submitted = isset($submittedassignments[$assign->id]);

            // Generate URL.
            $url = (new \moodle_url('/mod/assign/view.php', ['id' => $assign->cmid]))->out(false);

            $assignmentswithstatus[$assign->id] = [
                'id' => $assign->id,
                'name' => $assign->name,
                'duedate' => $assign->duedate,
                'status' => $submitted ? 'submitted' : 'pending',
                'cmid' => $assign->cmid,
                'url' => $url,
            ];
        }

        return $assignmentswithstatus;
    }
}
