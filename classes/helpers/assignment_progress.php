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

        // Get all visible assignments and quizzes (with timeclose) in the course.
        $sql = "SELECT a.id, a.name, a.duedate as deadline, cm.id as cmid, 'assign' as modtype
                FROM {assign} a
                JOIN {course_modules} cm ON cm.instance = a.id AND cm.course = a.course
                JOIN {modules} m ON cm.module = m.id
                WHERE a.course = :courseid
                  AND m.name = 'assign'
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0

                UNION ALL

                SELECT q.id, q.name, q.timeclose as deadline, cm.id as cmid, 'quiz' as modtype
                FROM {quiz} q
                JOIN {course_modules} cm ON cm.instance = q.id AND cm.course = q.course
                JOIN {modules} m ON cm.module = m.id
                WHERE q.course = :courseid2
                  AND m.name = 'quiz'
                  AND q.timeclose > 0
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0

                ORDER BY deadline ASC";

        $items = $DB->get_records_sql($sql, ['courseid' => $courseid, 'courseid2' => $courseid]);

        $totalitems = count($items);
        $completed = 0;
        $pendingitems = [];

        if ($totalitems === 0) {
            return [
                'completed' => 0,
                'total' => 0,
                'percentage' => 0,
                'pending_items' => [],
            ];
        }

        // Batch-load submitted assignments for this user.
        $assignids = array_keys(array_filter((array)$items, fn($i) => $i->modtype === 'assign'));
        if (!empty($assignids)) {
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

        // Batch-load finished quiz attempts for this user.
        $quizids = array_keys(array_filter((array)$items, fn($i) => $i->modtype === 'quiz'));
        if (!empty($quizids)) {
            [$insql2, $inparams2] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED);
            $inparams2['userid2'] = $userid;
            $finishedquizzes = $DB->get_records_sql(
                "SELECT quiz
                 FROM {quiz_attempts}
                 WHERE quiz $insql2 AND userid = :userid2 AND state = 'finished'",
                $inparams2
            );
        } else {
            $finishedquizzes = [];
        }

        // Check completion status for each item.
        foreach ($items as $item) {
            if ($item->modtype === 'assign') {
                $submitted = isset($submittedassignments[$item->id]);
            } else {
                $submitted = isset($finishedquizzes[$item->id]);
            }

            if ($submitted) {
                $completed++;
            } else {
                // Item is pending - add to pending items list.
                $now = time();

                // Skip overdue items (deadline has passed).
                if ($item->deadline > 0 && $item->deadline < $now) {
                    continue;
                }

                // Calculate days left.
                $daysleft = 0;
                if ($item->deadline > 0) {
                    $daysleft = (int) floor(($item->deadline - $now) / DAYSECS);
                }

                // Format deadline for display.
                $deadlinetext = '';
                if ($item->deadline > 0) {
                    $stringkey = ($daysleft == 1) ? 'deadline_badge_singular' : 'deadline_badge';
                    $deadlinetext = get_string($stringkey, 'block_nudger', $daysleft);
                }

                // Determine badge urgency class based on days left.
                $badgeclass = '';
                if ($item->deadline > 0) {
                    if ($daysleft <= 1) {
                        $badgeclass = 'block_nudger_item_box_badge--urgent';
                    } else if ($daysleft <= 3) {
                        $badgeclass = 'block_nudger_item_box_badge--warning';
                    } else {
                        $badgeclass = 'block_nudger_item_box_badge--deadline';
                    }
                }

                // Generate URL based on module type.
                if ($item->modtype === 'assign') {
                    $url = (new \moodle_url('/mod/assign/view.php', ['id' => $item->cmid]))->out(false);
                } else {
                    $url = (new \moodle_url('/mod/quiz/view.php', ['id' => $item->cmid]))->out(false);
                }

                $pendingitems[] = [
                    'title' => $item->name,
                    'deadline' => $deadlinetext,
                    'days_left' => $daysleft,
                    'badge_class' => $badgeclass,
                    'url' => $url,
                    'duedate_raw' => $item->deadline, // For sorting.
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
        $percentage = ($totalitems > 0)
            ? (int) round(($completed / $totalitems) * 100)
            : 0;

        return [
            'completed' => $completed,
            'total' => $totalitems,
            'percentage' => $percentage,
            'pending_items' => $pendingitems,
        ];
    }
}
