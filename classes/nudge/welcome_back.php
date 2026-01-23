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
 * A nudge that displays information when a participant has been away for a little.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class welcome_back extends nudge {
    /**
     * Maximum number of times this nudge is allowed to trigger in a week.
     */
    private const MAX_TRIGGERED = 2;
    /**
     * Debug mode: when true, counts ignore time-based filters.
     */
    private const DEBUG_RELAXED_COUNTS = true;
    /**
     * User who triggered the nudge.
     *
     * @var int
     */
    private $userid;

    /**
     * The type of the trigger that triggered the nudge.
     *
     * @var string
     */
    private string $triggerinfo;

    /**
     * Timestamp, date at which the nudge should be disabled automatically.
     * Currently unused!
     *
     * @var string
     */
    private $dateexpires;
    /**
     * The last time the nudge was modified. Required by db.
     *
     * @var string
     */
    private string $timemodified;
    /**
     * Time the nudge was created, set on creation.
     *
     * @var string
     */
    private string $timecreated;
    /**
     * The user who last modified the nudge.
     *
     * @var int
     */
    private $usermodified;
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
        $nudge = new welcome_back();
        $nudge->userid = $USER->id;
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
     * - No more than 2x in a week.
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        global $DB, $USER;
        $oneweekago = (new DateTimeImmutable("now"))->sub(DateInterval::createFromDateString('1 week'))->format("U");
        $where = implode(' AND ', [
            'userid = :userid',
            'component = :component',
            'target = :target',
            'action = :action',
            'timecreated > :oneweekago',
        ]);
        $params = [
            'userid' => $USER->id,
            'component' => "block_nudger",
            'target' => "nudge",
            'action' => "triggered",
            'oneweekago' => $oneweekago,
        ];

        $logs = $DB->get_records_select('logstore_standard_log', $where, $params);
        $logs = array_filter($logs, fn($log) => json_decode($log->other)->nudgetype == self::get_nudgetype());
        return count($logs) >= self::MAX_TRIGGERED;
    }

    /**
     * Check if welcome_back nudge should be deactivated after viewing content.
     * Deactivates only if ALL new materials have been viewed.
     * Called when user views course content (materials, forum posts).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    public static function deactivate_on_interaction(int $userid, int $courseid): void {
        global $DB;

        // Find active welcome_back nudges for this user/course.
        $sql = "SELECT id FROM {block_nudger_nudges}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype
                   AND state = :state";

        $records = $DB->get_records_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
            'nudgetype' => 'welcome_back',
            'state' => nudge::STATE_ACTIVE,
        ]);

        // If no active welcome_back nudge exists, nothing to do.
        if (empty($records)) {
            return;
        }

        // Check if there are still new materials that haven't been viewed.
        $newmaterialscount = self::calculate_new_materials_count($userid, $courseid);

        // Only deactivate if all new materials have been viewed (count is 0).
        if ($newmaterialscount === 0) {
            foreach ($records as $record) {
                $DB->set_field('block_nudger_nudges', 'state', nudge::STATE_INACTIVE, ['id' => $record->id]);
            }
        }
    }

    /**
     * Returns the priority level for welcome_back nudges.
     * Always HIGH priority according to requirements.
     *
     * @return int PRIORITY_HIGH (30)
     */
    public static function get_priority(): int {
        return self::PRIORITY_HIGH;
    }

    /**
     * Calculate the number of days since the user last accessed a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of days since last access
     */
    private static function calculate_user_absence_days(int $userid, int $courseid): int {
        global $DB, $USER;

        // Try to get last access for this specific course.
        $lastaccess = $DB->get_record('user_lastaccess', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        if ($lastaccess && $lastaccess->timeaccess > 0) {
            $lasttime = $lastaccess->timeaccess;
        } else {
            // Fallback to user's last login if no course-specific access found.
            $lasttime = ($USER->lastlogin ?? 0) > 0 ? $USER->lastlogin : ($USER->lastaccess ?? 0);
        }

        if ($lasttime <= 0) {
            return 0;
        }

        $now = time();
        $days = (int) floor(($now - $lasttime) / DAYSECS);

        return max(0, $days);
    }

    /**
     * Count new resources added to a course since user's last access.
     * Requirements: Materials must be <48h old AND not yet opened by the user.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of new resources
     */
    private static function calculate_new_materials_count(int $userid, int $courseid): int {
        global $DB;

        if (self::DEBUG_RELAXED_COUNTS) {
            $sql = "SELECT COUNT(DISTINCT cm.id)
                    FROM {course_modules} cm
                    WHERE cm.course = :courseid
                      AND cm.module = (SELECT id FROM {modules} WHERE name = 'resource')
                      AND cm.visible = 1";

            return (int)$DB->count_records_sql($sql, [
                'courseid' => $courseid,
            ]);
        }

        // Calculate timestamp for 48 hours ago.
        $hours48ago = time() - (48 * HOURSECS);

        $sql = "SELECT COUNT(DISTINCT cm.id)
                FROM {course_modules} cm
                JOIN {resource} r ON cm.instance = r.id
                JOIN {user_lastaccess} ula ON ula.courseid = cm.course
                WHERE cm.course = :courseid
                  AND cm.module = (SELECT id FROM {modules} WHERE name = 'resource')
                  AND cm.visible = 1
                  AND ula.userid = :userid
                  AND r.timemodified > ula.timeaccess
                  AND r.timemodified >= :hours48ago
                  AND NOT EXISTS (
                      SELECT 1 FROM {logstore_standard_log} lsl
                      WHERE lsl.userid = :userid2
                        AND lsl.courseid = :courseid2
                        AND lsl.contextinstanceid = cm.id
                        AND lsl.target = 'course_module'
                        AND lsl.action = 'viewed'
                  )";

        return (int)$DB->count_records_sql($sql, [
            'courseid' => $courseid,
            'courseid2' => $courseid,
            'userid' => $userid,
            'userid2' => $userid,
            'hours48ago' => $hours48ago,
        ]);
    }

    /**
     * Count new forum posts in a course since user's last access.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of new forum posts
     */
    private static function calculate_new_forum_posts_count(int $userid, int $courseid): int {
        global $DB;

        if (self::DEBUG_RELAXED_COUNTS) {
            $sql = "SELECT COUNT(DISTINCT fp.id)
                    FROM {forum_posts} fp
                    JOIN {forum_discussions} fd ON fp.discussion = fd.id
                    JOIN {forum} f ON fd.forum = f.id
                    WHERE f.course = :courseid";

            return (int)$DB->count_records_sql($sql, [
                'courseid' => $courseid,
            ]);
        }

        $sql = "SELECT COUNT(DISTINCT fp.id)
                FROM {forum_posts} fp
                JOIN {forum_discussions} fd ON fp.discussion = fd.id
                JOIN {forum} f ON fd.forum = f.id
                JOIN {course_modules} cm ON cm.instance = f.id
                  AND cm.module = (SELECT id FROM {modules} WHERE name = 'forum')
                JOIN {user_lastaccess} ula ON ula.courseid = cm.course
                WHERE f.course = :courseid
                  AND ula.userid = :userid
                  AND fp.created > ula.timeaccess
                  AND fp.userid != :userid2";

        return (int)$DB->count_records_sql($sql, [
            'courseid' => $courseid,
            'userid' => $userid,
            'userid2' => $userid,
        ]);
    }

    /**
     * Get list of materials in a course.
     * DEBUG mode: Returns ALL resources. Production: Only new (<48h, ungeöffnet) since last access.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Array of material objects
     */
    private static function get_materials_list(int $userid, int $courseid): array {
        global $DB, $OUTPUT;

        $basequery = "SELECT cm.id as cmid, r.id, r.name, r.timemodified
                      FROM {course_modules} cm
                      JOIN {resource} r ON cm.instance = r.id
                      JOIN {modules} m ON cm.module = m.id
                      WHERE cm.course = :courseid
                        AND m.name = 'resource'
                        AND cm.visible = 1";

        if (!self::DEBUG_RELAXED_COUNTS) {
            // Calculate timestamp for 48 hours ago.
            $hours48ago = time() - (48 * HOURSECS);

            $basequery .= " AND EXISTS (
                            SELECT 1 FROM {user_lastaccess} ula
                            WHERE ula.courseid = cm.course
                              AND ula.userid = :userid
                              AND r.timemodified > ula.timeaccess
                          )
                          AND r.timemodified >= :hours48ago
                          AND NOT EXISTS (
                              SELECT 1 FROM {logstore_standard_log} lsl
                              WHERE lsl.userid = :userid2
                                AND lsl.courseid = :courseid2
                                AND lsl.contextinstanceid = cm.id
                                AND lsl.target = 'course_module'
                                AND lsl.action = 'viewed'
                          )";
            $params = [
                'courseid' => $courseid,
                'courseid2' => $courseid,
                'userid' => $userid,
                'userid2' => $userid,
                'hours48ago' => $hours48ago,
            ];
        } else {
            $params = ['courseid' => $courseid];
        }

        $basequery .= " ORDER BY r.timemodified DESC";
        $records = $DB->get_records_sql($basequery, $params);

        $materials = [];
        foreach ($records as $record) {
            // Get course module for activity icon.
            $cm = get_coursemodule_from_id('resource', $record->cmid, 0, false, MUST_EXIST);
            $modname = 'resource';

            $materials[] = (object)[
                'id' => $record->id,
                'name' => $record->name,
                'timemodified_formatted' => userdate($record->timemodified, '%d.%m.%Y %H:%M'),
                'modname' => $modname,
                'iconhtml' => '📄',
                'url' => (new \moodle_url(
                    '/mod/resource/view.php',
                    ['id' => $record->cmid]
                ))->out(false),
                'hasbutton' => true,
            ];
        }

        return $materials;
    }

    /**
     * Get list of forum posts in a course.
     * DEBUG mode: Returns ALL posts. Production: Only new since last access (excluding own).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Array of forum post objects
     */
    private static function get_forum_posts_list(int $userid, int $courseid): array {
        global $DB, $PAGE;

        $basequery = "SELECT fp.id, fp.subject, fp.message, fp.created,
                             fp.userid as authorid, fd.id as discussionid,
                             u.firstname, u.lastname, u.picture, u.email
                      FROM {forum_posts} fp
                      JOIN {forum_discussions} fd ON fp.discussion = fd.id
                      JOIN {forum} f ON fd.forum = f.id
                      JOIN {user} u ON fp.userid = u.id
                      WHERE f.course = :courseid";

        if (!self::DEBUG_RELAXED_COUNTS) {
            $basequery .= " AND EXISTS (
                            SELECT 1 FROM {user_lastaccess} ula
                            WHERE ula.courseid = f.course
                              AND ula.userid = :userid
                              AND fp.created > ula.timeaccess
                          )
                          AND fp.userid != :userid2";
            $params = ['courseid' => $courseid, 'userid' => $userid, 'userid2' => $userid];
        } else {
            $params = ['courseid' => $courseid];
        }

        $basequery .= " ORDER BY fp.created DESC";
        $records = $DB->get_records_sql($basequery, $params);

        $posts = [];
        foreach ($records as $record) {
            $user = (object)[
                'id' => $record->authorid,
                'firstname' => $record->firstname,
                'lastname' => $record->lastname,
                'picture' => $record->picture,
                'email' => $record->email,
            ];

            $userpicture = new \user_picture($user);
            $userpicture->size = 40;

            $messagepreview = strip_tags($record->message);
            if (strlen($messagepreview) > 150) {
                $messagepreview = substr($messagepreview, 0, 150) . '...';
            }

            global $OUTPUT;
            $posts[] = (object)[
                'id' => $record->id,
                'subject' => $record->subject,
                'message' => '',
                'created_formatted' => userdate($record->created, '%d.%m.%Y %H:%M'),
                'author' => fullname($user),
                'authorpicture' => $OUTPUT->user_picture($user, ['size' => 40, 'link' => false]),
                'url' => (new \moodle_url(
                    '/mod/forum/discuss.php',
                    ['d' => $record->discussionid, '#' => 'p' . $record->id]
                ))->out(false),
                'isforum' => true,
            ];
        }

        return $posts;
    }

    /**
     * Get detail context for the welcome_back detail view.
     * Public API method used by the webservice.
     *
     * @param stdClass $nudgerecord The nudge database record
     * @param string $type The type of items (materials, forum, announcements)
     * @return array Context array with type flags, items, and hasitems
     */
    public static function get_detail_context(stdClass $nudgerecord, string $type): array {
        global $USER;

        $userid = $USER->id;
        $courseid = (int)$nudgerecord->courseid;

        // Get items based on type.
        switch ($type) {
            case 'materials':
                $items = self::get_materials_list($userid, $courseid);
                $title = get_string('welcome_back_detail_title_materials', 'block_nudger');
                $emptystring = get_string('welcome_back_detail_empty_materials', 'block_nudger');
                break;
            case 'forum':
                $items = self::get_forum_posts_list($userid, $courseid);
                $title = get_string('welcome_back_detail_title_forum', 'block_nudger');
                $emptystring = get_string('welcome_back_detail_empty_forum', 'block_nudger');
                break;
            case 'announcements':
                $items = self::get_announcements_list($userid, $courseid);
                $title = get_string('welcome_back_detail_title_announcements', 'block_nudger');
                $emptystring = get_string('welcome_back_detail_empty_announcements', 'block_nudger');
                break;
            default:
                $items = [];
                $title = '';
                $emptystring = '';
        }

        return [
            'type' => [
                'materials' => ($type === 'materials'),
                'forum' => ($type === 'forum'),
                'announcements' => ($type === 'announcements'),
            ],
            'title' => $title,
            'items' => array_values($items),
            'hasitems' => !empty($items),
            'emptystring' => $emptystring,
        ];
    }

    /**
     * Get list of announcements (news forum posts) in a course.
     * DEBUG mode: Returns ALL announcements. Production: Only new since last access.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Array of announcement objects
     */
    private static function get_announcements_list(int $userid, int $courseid): array {
        global $DB;

        $basequery = "SELECT fp.id, fp.subject, fp.message, fp.created,
                             fd.id as discussionid, u.firstname, u.lastname
                      FROM {forum_posts} fp
                      JOIN {forum_discussions} fd ON fp.discussion = fd.id
                      JOIN {forum} f ON fd.forum = f.id
                      JOIN {user} u ON fp.userid = u.id
                      WHERE f.course = :courseid
                        AND f.type = 'news'";

        if (!self::DEBUG_RELAXED_COUNTS) {
            $basequery .= " AND EXISTS (
                            SELECT 1 FROM {user_lastaccess} ula
                            WHERE ula.courseid = f.course
                              AND ula.userid = :userid
                              AND fp.created > ula.timeaccess
                          )";
            $params = ['courseid' => $courseid, 'userid' => $userid];
        } else {
            $params = ['courseid' => $courseid];
        }

        $basequery .= " ORDER BY fp.created DESC";
        $records = $DB->get_records_sql($basequery, $params);

        $announcements = [];
        foreach ($records as $record) {
            $messagepreview = strip_tags($record->message);
            if (strlen($messagepreview) > 200) {
                $messagepreview = substr($messagepreview, 0, 200) . '...';
            }

            $user = (object)[
                'firstname' => $record->firstname,
                'lastname' => $record->lastname,
            ];

            $announcements[] = (object)[
                'id' => $record->id,
                'subject' => $record->subject,
                'message' => '',
                'created_formatted' => userdate($record->created, '%d.%m.%Y %H:%M'),
                'author' => fullname($user),
                'url' => (new \moodle_url(
                    '/mod/forum/discuss.php',
                    ['d' => $record->discussionid, '#' => 'p' . $record->id]
                ))->out(false),
                'isannouncement' => true,
            ];
        }

        return $announcements;
    }

    /**
     * Get a recommendation based on the user's next upcoming deadline.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return array Recommendation array with icon, label, text, and optionally url
     */
    private static function get_next_deadline_recommendation(int $userid, int $courseid): array {
        // Use the existing assignment_progress helper to get pending items.
        $progress = \block_nudger\helpers\assignment_progress::calculate_progress($userid, $courseid);

        // Filter out overdue items - only show upcoming deadlines.
        $upcomingitems = array_filter(
            $progress['pending_items'],
            function ($item) {
                return $item['days_left'] >= 0;
            }
        );

        if (empty($upcomingitems)) {
            // No upcoming assignments - show positive fallback.
            return [
                'icon' => '✅',
                'label' => 'STATUS',
                'text' => get_string('welcome_back_no_deadlines', 'block_nudger'),
            ];
        }

        // Get the first (most urgent) upcoming item.
        $nextdeadline = array_values($upcomingitems)[0];

        // Format the deadline text.
        $daysleft = $nextdeadline['days_left'];
        if ($daysleft == 0) {
            $deadlinetext = get_string('welcome_back_deadline_today', 'block_nudger');
        } else if ($daysleft == 1) {
            $deadlinetext = get_string('welcome_back_deadline_tomorrow', 'block_nudger');
        } else {
            $deadlinetext = get_string('welcome_back_deadline_days', 'block_nudger', $daysleft);
        }

        return [
            'icon' => '✨',
            'label' => 'EMPFEHLUNG',
            'title' => $nextdeadline['title'],
            'badge' => $deadlinetext,
            'url' => $nextdeadline['url'] ?? null,
        ];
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
                    get_string('welcome_back_info_data_1', 'block_nudger'),
                    get_string('welcome_back_info_data_2', 'block_nudger'),
                    get_string('welcome_back_info_data_3', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('welcome_back_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('welcome_back_info_notice', 'block_nudger'),
            ],
        ];
    }

    /**
     * {@inheritDoc}
     *
     * Provides data for rendering a welcome_back nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        global $USER;
        $nudgeid = $nudgerecord->id ?? 'n/a';
        $userid = $nudgerecord->userid ?? 'n/a';
        debugging("[block_nudger][welcome_back] test log: nudgeid={$nudgeid}, userid={$userid}");
        $nudgecontext = [];
        $nudgecontext["nudgeid"] = $nudgerecord->id;
        $nudgecontext["userid"] = $nudgerecord->userid;
        $nudgecontext["nudgetype"] = self::get_nudgetype();
        $then = new DateTimeImmutable("@$nudgerecord->timecreated");
        $now = new DateTimeImmutable("now");
        $diff = $now->diff($then, true);

        // Calculate total time in different units.
        $totalminutes = $diff->days * 24 * 60 + $diff->h * 60 + $diff->i;
        $totalhours = $diff->days * 24 + $diff->h;

        // Display only the most relevant unit.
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
        $nudgecontext["triggerdate"] = $value . ' ' . $unit;
        $nudgecontext["userfullname"] = fullname($USER);
        $nudgecontext["title"] = get_string('welcome_back_title', 'block_nudger', fullname($USER));

        // Calculate actual absence days from user's last course activity.
        $courseid = (int)($nudgerecord->courseid ?? 0);
        $nudgecontext["absence_days"] = self::calculate_user_absence_days($USER->id, $courseid);
        // For template pluralization (1 Tag vs X Tagen).
        $nudgecontext["absence_plural"] = ($nudgecontext["absence_days"] != 1);

        // Generate recommendation box content dynamically based on user's upcoming deadlines.
        $nudgecontext["recommendation"] = self::get_next_deadline_recommendation($USER->id, $courseid);

        if ($courseid > 0) {
            $materialscount = self::calculate_new_materials_count($nudgerecord->userid, $courseid);
            $forumpostscount = self::calculate_new_forum_posts_count($nudgerecord->userid, $courseid);
        } else {
            $materialscount = 0;
            $forumpostscount = 0;
        }

        $nudgecontext["list_items"] = [
            [
                "icon" => "📄",
                "title" => "Neue Materialien",
                "subtitle" => "Zur Übersicht",
                "counter" => $materialscount,
                "type" => "materials",
            ],
            [
                "icon" => "💬",
                "title" => "Forenbeiträge",
                "subtitle" => "Zum Forum",
                "counter" => $forumpostscount,
                "type" => "forum",
            ],
        ];

        // Add info modal context.
        $infocontext = self::get_info_context();
        $nudgecontext["infocontext_json"] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

        return $nudgecontext;
    }
}
