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
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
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
        $items = self::fetch_course_items($courseid);
        $totalitems = count($items);

        if ($totalitems === 0) {
            return [
                'completed' => 0,
                'total' => 0,
                'percentage' => 0,
                'pending_items' => [],
            ];
        }

        $completedids = self::load_completed_ids($userid, $items);

        $now = time();
        $completed = 0;
        $pendingitems = [];
        foreach ($items as $item) {
            if (isset($completedids[$item->modtype][$item->id])) {
                $completed++;
                continue;
            }
            // Skip overdue items (deadline has passed).
            if ($item->deadline > 0 && $item->deadline < $now) {
                continue;
            }
            $pendingitems[] = self::build_pending_item($item, $now);
        }

        $pendingitems = self::sort_and_limit_pending($pendingitems);

        $percentage = (int) round(($completed / $totalitems) * 100);

        return [
            'completed' => $completed,
            'total' => $totalitems,
            'percentage' => $percentage,
            'pending_items' => $pendingitems,
        ];
    }

    /**
     * Fetch all visible assignments and quizzes (with timeclose) in a course,
     * ordered by deadline. The records are keyed by course module ID, because
     * assignment and quiz instance IDs can be equal.
     *
     * @param int $courseid Course ID
     * @return array Records with cmid, id (instance), name, deadline, modtype ('assign'|'quiz')
     */
    private static function fetch_course_items(int $courseid): array {
        global $DB;

        $sql = "SELECT cm.id AS cmid, a.id, a.name, a.duedate AS deadline, 'assign' AS modtype
                FROM {assign} a
                JOIN {course_modules} cm ON cm.instance = a.id AND cm.course = a.course
                JOIN {modules} m ON cm.module = m.id
                WHERE a.course = :courseid
                  AND m.name = 'assign'
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0

                UNION ALL

                SELECT cm.id AS cmid, q.id, q.name, q.timeclose AS deadline, 'quiz' AS modtype
                FROM {quiz} q
                JOIN {course_modules} cm ON cm.instance = q.id AND cm.course = q.course
                JOIN {modules} m ON cm.module = m.id
                WHERE q.course = :courseid2
                  AND m.name = 'quiz'
                  AND q.timeclose > 0
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0

                ORDER BY deadline ASC";

        return $DB->get_records_sql($sql, ['courseid' => $courseid, 'courseid2' => $courseid]);
    }

    /**
     * Batch-load completed item IDs for a user, keyed by module type.
     *
     * @param int $userid User ID
     * @param array $items Course items from fetch_course_items()
     * @return array ['assign' => [id => record], 'quiz' => [id => record]]
     */
    private static function load_completed_ids(int $userid, array $items): array {
        global $DB;

        $completed = ['assign' => [], 'quiz' => []];

        $assignids = array_column(array_filter($items, fn($i) => $i->modtype === 'assign'), 'id');
        if (!empty($assignids)) {
            [$insql, $inparams] = $DB->get_in_or_equal($assignids, SQL_PARAMS_NAMED);
            $inparams['userid'] = $userid;
            $completed['assign'] = $DB->get_records_sql(
                "SELECT DISTINCT assignment
                 FROM {assign_submission}
                 WHERE assignment $insql AND userid = :userid AND status = 'submitted'",
                $inparams
            );
        }

        $quizids = array_column(array_filter($items, fn($i) => $i->modtype === 'quiz'), 'id');
        if (!empty($quizids)) {
            [$insql2, $inparams2] = $DB->get_in_or_equal($quizids, SQL_PARAMS_NAMED);
            $inparams2['userid2'] = $userid;
            $completed['quiz'] = $DB->get_records_sql(
                "SELECT DISTINCT quiz
                 FROM {quiz_attempts}
                 WHERE quiz $insql2 AND userid = :userid2 AND state = 'finished'",
                $inparams2
            );
        }

        return $completed;
    }

    /**
     * Build the display data for a single pending (not yet submitted) item.
     *
     * @param \stdClass $item Course item from fetch_course_items()
     * @param int $now Current timestamp
     * @return array Pending item with title, deadline, days_left, badge_class, url, duedate_raw
     */
    private static function build_pending_item(\stdClass $item, int $now): array {
        $daysleft = 0;
        $deadlinetext = '';
        $badgeclass = '';

        if ($item->deadline > 0) {
            $daysleft = (int) floor(($item->deadline - $now) / DAYSECS);

            $stringkey = ($daysleft == 1) ? 'deadline_badge_singular' : 'deadline_badge';
            $deadlinetext = get_string($stringkey, 'block_nudger', $daysleft);

            if ($daysleft <= 1) {
                $badgeclass = 'block_nudger_item_box_badge--urgent';
            } else if ($daysleft <= 3) {
                $badgeclass = 'block_nudger_item_box_badge--warning';
            } else {
                $badgeclass = 'block_nudger_item_box_badge--deadline';
            }
        }

        $modpath = ($item->modtype === 'assign') ? '/mod/assign/view.php' : '/mod/quiz/view.php';
        $url = (new \moodle_url($modpath, ['id' => $item->cmid]))->out(false);

        return [
            'title' => $item->name,
            'deadline' => $deadlinetext,
            'days_left' => $daysleft,
            'badge_class' => $badgeclass,
            'url' => $url,
            'duedate_raw' => $item->deadline, // For sorting.
        ];
    }

    /**
     * Sort pending items by deadline (items without deadline last),
     * limit to 3 and strip the internal duedate_raw key.
     *
     * @param array $pendingitems Pending items from build_pending_item()
     * @return array Sorted and limited pending items
     */
    private static function sort_and_limit_pending(array $pendingitems): array {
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

        $pendingitems = array_slice($pendingitems, 0, 3);

        foreach ($pendingitems as &$item) {
            unset($item['duedate_raw']);
        }

        return $pendingitems;
    }
}
