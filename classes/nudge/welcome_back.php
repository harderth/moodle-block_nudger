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
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class welcome_back extends nudge {
    /**
     * Maximum number of times this nudge is allowed to trigger in a week.
     */
    private const MAX_TRIGGERED = 2;

    /**
     * Mock session ID for testing. When set, get_session_id() returns this value.
     *
     * @var string|null
     */
    private static ?string $mocksessionid = null;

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
        // Auto-expire after 2 days as per requirements.
        $nudge->dateexpires = $now + (2 * DAYSECS);
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $USER->id;
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;
        $nudge->referencetime = self::resolve_reference_time($USER->id, $nudge->courseid, null);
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
        $nudge = new welcome_back();
        $nudge->userid = $userid;
        $nudge->courseid = $courseid;
        $nudge->triggerinfo = 'task_user_inactivity';
        $nudge->dateexpires = $now + (DAYSECS); // 24h expiry.
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $userid;
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;
        $nudge->referencetime = self::resolve_reference_time($userid, $courseid, null);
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
        $logs = $DB->get_records_select('logstore_standard_log', $where, $params, '', 'id, other');
        $logs = array_filter(
            $logs,
            fn($log) => ($decoded = json_decode($log->other)) && $decoded->nudgetype == self::get_nudgetype()
        );
        return \count($logs);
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
            // Track that welcome_back was deactivated this session (for next_steps exclusion).
            self::mark_deactivated_this_session($userid, $courseid);
        }
    }

    /**
     * Set a mock session ID for testing purposes.
     * Pass null to disable mocking and use the real session_id().
     *
     * @param string|null $sessionid The mock session ID or null to disable
     * @return void
     */
    public static function set_mock_session_id(?string $sessionid): void {
        self::$mocksessionid = $sessionid;
    }

    /**
     * Get the current session ID.
     * Returns the mock session ID if set, otherwise the real session_id().
     *
     * @return string Current session ID or empty string in CLI
     */
    protected static function get_session_id(): string {
        if (self::$mocksessionid !== null) {
            return self::$mocksessionid;
        }
        return session_id();
    }

    /**
     * Mark that welcome_back was deactivated in this session.
     * Used to prevent next_steps from triggering in the same session.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private static function mark_deactivated_this_session(int $userid, int $courseid): void {
        $prefname = 'block_nudger_wb_deactivated_' . $courseid;
        $sessionid = static::get_session_id();
        set_user_preference($prefname, $sessionid, $userid);
    }

    /**
     * Check if welcome_back was deactivated in this session.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return bool True if deactivated this session
     */
    public static function was_deactivated_this_session(int $userid, int $courseid): bool {
        $prefname = 'block_nudger_wb_deactivated_' . $courseid;
        $storedvalue = get_user_preferences($prefname, '', $userid);

        if (empty($storedvalue)) {
            return false;
        }

        // Compare with current session ID.
        $currentsession = static::get_session_id();
        return $storedvalue === $currentsession;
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
     * @param int|null $sincetime Reference time, or null to use user_lastaccess
     * @return int Number of days since last access
     */
    private static function calculate_user_absence_days(int $userid, int $courseid, ?int $sincetime = null): int {
        global $DB, $USER;

        if ($sincetime !== null) {
            $lasttime = $sincetime;
        } else {
            // Try to get last access for this specific course.
            $lastaccess = $DB->get_record('user_lastaccess', [
                'userid' => $userid,
                'courseid' => $courseid,
            ]);

            // Use course last access if available, otherwise fallback to user's last login.
            $lasttime = ($lastaccess && $lastaccess->timeaccess > 0)
                ? $lastaccess->timeaccess
                : (($USER->lastlogin ?? 0) > 0 ? $USER->lastlogin : ($USER->lastaccess ?? 0));
        }

        if ($lasttime <= 0) {
            return 0;
        }

        $now = time();
        $days = (int) floor(($now - $lasttime) / DAYSECS);

        return max(0, $days);
    }

    /**
     * Resolve the reference timestamp for "new since" calculations.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $sincetime Explicit reference time, or null to use user_lastaccess
     * @return int|null Reference timestamp, or null if none available
     */
    private static function resolve_reference_time(int $userid, int $courseid, ?int $sincetime): ?int {
        global $DB;

        if ($sincetime !== null) {
            return $sincetime;
        }

        $timeaccess = $DB->get_field('user_lastaccess', 'timeaccess', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);

        return ($timeaccess !== false) ? (int)$timeaccess : null;
    }

    /**
     * Count new resources added to a course since a reference point.
     * Requirements: Materials must be <48h old AND not yet opened by the user.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $sincetime Reference time, or null to use user_lastaccess
     * @return int Number of new resources
     */
    public static function calculate_new_materials_count(int $userid, int $courseid, ?int $sincetime = null): int {
        global $DB;

        $reference = self::resolve_reference_time($userid, $courseid, $sincetime);
        if ($reference === null) {
            return 0;
        }

        // Calculate timestamp for 48 hours ago.
        $hours48ago = time() - (48 * HOURSECS);

        // Use COALESCE to prefer visibility timestamp over modification time.
        // This way, if we have tracked when content became visible, we use that.
        // Otherwise we fall back to when it was modified.
        $sql = "SELECT COUNT(DISTINCT cm.id)
                FROM {course_modules} cm
                JOIN {resource} r ON cm.instance = r.id
                LEFT JOIN {block_nudger_visibility} bv ON bv.cmid = cm.id
                WHERE cm.course = :courseid
                  AND cm.module = (SELECT id FROM {modules} WHERE name = 'resource')
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0
                  AND COALESCE(bv.timevisible, r.timemodified) > :sincetime
                  AND COALESCE(bv.timevisible, r.timemodified) >= :hours48ago
                  AND NOT EXISTS (
                      SELECT 1 FROM {logstore_standard_log} lsl
                      WHERE lsl.userid = :userid2
                        AND lsl.courseid = :courseid2
                        AND lsl.contextinstanceid = cm.id
                        AND lsl.target = 'course_module'
                        AND lsl.action = 'viewed'
                        AND lsl.timecreated >= :hours48ago2
                  )";

        return (int)$DB->count_records_sql($sql, [
            'courseid' => $courseid,
            'courseid2' => $courseid,
            'sincetime' => $reference,
            'userid2' => $userid,
            'hours48ago' => $hours48ago,
            'hours48ago2' => $hours48ago,
        ]);
    }

    /**
     * Count new forum posts in a course since a reference point.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $sincetime Reference time, or null to use user_lastaccess
     * @return int Number of new forum posts
     */
    public static function calculate_new_forum_posts_count(int $userid, int $courseid, ?int $sincetime = null): int {
        return \count(self::get_visible_new_forum_posts($userid, $courseid, $sincetime));
    }

    /**
     * Get the new forum posts of other users which the user is allowed to see,
     * newest first. Visibility follows forum_user_can_see_post(), which covers
     * access restrictions, groups, private replies, timed and deleted posts and
     * question and answer forums.
     *
     * The user must be the current user, because parts of the forum checks
     * refer to the global user.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $sincetime Reference time, or null to use user_lastaccess
     * @return stdClass[] Post records including discussion and author fields
     */
    private static function get_visible_new_forum_posts(int $userid, int $courseid, ?int $sincetime = null): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/forum/lib.php');

        $reference = self::resolve_reference_time($userid, $courseid, $sincetime);
        if ($reference === null) {
            return [];
        }

        $sql = "SELECT fp.id, fp.discussion, fp.parent, fp.subject, fp.created, fp.userid,
                       fp.deleted, fp.privatereplyto,
                       fd.forum, fd.groupid, fd.firstpost, fd.timestart, fd.timeend,
                       u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic,
                       u.middlename, u.alternatename, u.picture, u.email, u.imagealt
                FROM {forum_posts} fp
                JOIN {forum_discussions} fd ON fp.discussion = fd.id
                JOIN {forum} f ON fd.forum = f.id
                JOIN {user} u ON fp.userid = u.id
                WHERE f.course = :courseid
                  AND fp.created > :sincetime
                  AND fp.userid != :userid
                ORDER BY fp.created DESC, fp.id DESC";

        $posts = $DB->get_records_sql($sql, [
            'courseid' => $courseid,
            'sincetime' => $reference,
            'userid' => $userid,
        ]);
        if (empty($posts)) {
            return [];
        }

        $forums = $DB->get_records('forum', ['course' => $courseid]);
        $cms = get_fast_modinfo($courseid, $userid)->get_instances_of('forum');
        $user = (object)['id' => $userid];

        return array_filter($posts, static function ($post) use ($forums, $cms, $user): bool {
            $cm = $cms[$post->forum] ?? null;
            if (!$cm || $cm->deletioninprogress) {
                return false;
            }
            $discussion = (object)[
                'id' => $post->discussion,
                'forum' => $post->forum,
                'groupid' => $post->groupid,
                'firstpost' => $post->firstpost,
                'timestart' => $post->timestart,
                'timeend' => $post->timeend,
            ];
            return forum_user_can_see_post($forums[$post->forum], $discussion, $post, $user, $cm);
        });
    }

    /**
     * Get list of materials in a course.
     * Returns only new materials (<48h old, not yet opened) since user's last access.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $sincetime Reference time, or null to use user_lastaccess
     * @return array Array of material objects
     */
    private static function get_materials_list(int $userid, int $courseid, ?int $sincetime = null): array {
        global $DB;

        $reference = self::resolve_reference_time($userid, $courseid, $sincetime);
        if ($reference === null) {
            return [];
        }

        // Calculate timestamp for 48 hours ago.
        $hours48ago = time() - (48 * HOURSECS);

        // Use COALESCE to prefer visibility timestamp over modification time.
        $sql = "SELECT cm.id as cmid, r.id, r.name, r.timemodified,
                       COALESCE(bv.timevisible, r.timemodified) as effective_time
                FROM {course_modules} cm
                JOIN {resource} r ON cm.instance = r.id
                JOIN {modules} m ON cm.module = m.id
                LEFT JOIN {block_nudger_visibility} bv ON bv.cmid = cm.id
                WHERE cm.course = :courseid
                  AND m.name = 'resource'
                  AND cm.visible = 1
                  AND cm.deletioninprogress = 0
                  AND COALESCE(bv.timevisible, r.timemodified) > :sincetime
                  AND COALESCE(bv.timevisible, r.timemodified) >= :hours48ago
                  AND NOT EXISTS (
                      SELECT 1 FROM {logstore_standard_log} lsl
                      WHERE lsl.userid = :userid2
                        AND lsl.courseid = :courseid2
                        AND lsl.contextinstanceid = cm.id
                        AND lsl.target = 'course_module'
                        AND lsl.action = 'viewed'
                        AND lsl.timecreated >= :hours48ago2
                  )
                ORDER BY COALESCE(bv.timevisible, r.timemodified) DESC";

        $params = [
            'courseid' => $courseid,
            'courseid2' => $courseid,
            'sincetime' => $reference,
            'userid2' => $userid,
            'hours48ago' => $hours48ago,
            'hours48ago2' => $hours48ago,
        ];

        $records = $DB->get_records_sql($sql, $params);

        $materials = [];
        foreach ($records as $record) {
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
     * Returns only new posts since user's last access (excluding user's own posts).
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int|null $sincetime Reference time, or null to use user_lastaccess
     * @return array Array of forum post objects
     */
    private static function get_forum_posts_list(int $userid, int $courseid, ?int $sincetime = null): array {
        $records = self::get_visible_new_forum_posts($userid, $courseid, $sincetime);

        $posts = [];
        foreach ($records as $record) {
            $user = (object)[
                'id' => $record->userid,
                'firstname' => $record->firstname,
                'lastname' => $record->lastname,
                'firstnamephonetic' => $record->firstnamephonetic,
                'lastnamephonetic' => $record->lastnamephonetic,
                'middlename' => $record->middlename,
                'alternatename' => $record->alternatename,
                'picture' => $record->picture,
                'email' => $record->email,
                'imagealt' => $record->imagealt,
            ];

            $userpicture = new \user_picture($user);
            $userpicture->size = 40;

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
                    ['d' => $record->discussion, '#' => 'p' . $record->id]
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
     * @param string $type The type of items (materials, forum)
     * @return array Context array with type flags, items, and hasitems
     */
    public static function get_detail_context(stdClass $nudgerecord, string $type): array {
        global $USER;

        $userid = $USER->id;
        $courseid = (int)$nudgerecord->courseid;
        $referencetime = isset($nudgerecord->referencetime) ? (int)$nudgerecord->referencetime : null;

        // Get items based on type.
        switch ($type) {
            case 'materials':
                $items = self::get_materials_list($userid, $courseid, $referencetime);
                $title = get_string('welcome_back_detail_title_materials', 'block_nudger');
                $emptystring = get_string('welcome_back_detail_empty_materials', 'block_nudger');
                break;
            case 'forum':
                $items = self::get_forum_posts_list($userid, $courseid, $referencetime);
                $title = get_string('welcome_back_detail_title_forum', 'block_nudger');
                $emptystring = get_string('welcome_back_detail_empty_forum', 'block_nudger');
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
            ],
            'title' => $title,
            'items' => array_values($items),
            'hasitems' => !empty($items),
            'emptystring' => $emptystring,
        ];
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
                'text' => get_string('welcome_back_no_deadlines', 'block_nudger'),
            ];
        }

        // Get the first (most urgent) upcoming item.
        $nextdeadline = array_values($upcomingitems)[0];

        $daysleft = $nextdeadline['days_left'];

        // Build segmented bar: each segment = 1 day of the total deadline period.
        $totaldays = max($daysleft + 1, 2);
        $elapsed = $totaldays - $daysleft;
        $isurgent = ($daysleft <= 1);

        $segments = [];
        for ($i = 0; $i < $totaldays; $i++) {
            $segments[] = [
                'elapsed' => ($i < $elapsed),
                'is_urgent' => $isurgent,
            ];
        }

        return [
            'title' => $nextdeadline['title'],
            'url' => $nextdeadline['url'] ?? null,
            'open_label' => get_string('welcome_back_open', 'block_nudger'),
            'deadline_info' => get_string('welcome_back_deadline_label', 'block_nudger', $totaldays),
            'deadline_remaining' => get_string('welcome_back_deadline_remaining', 'block_nudger', $daysleft),
            'is_urgent' => $isurgent,
            'segments' => ['items' => $segments],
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
                    get_string('welcome_back_info_data_4', 'block_nudger'),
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
        $nudgecontext = [];
        $nudgecontext["nudgeid"] = $nudgerecord->id;
        $nudgecontext["userid"] = $nudgerecord->userid;
        $nudgecontext["nudgetype"] = self::get_nudgetype();
        $nudgecontext["triggerdate"] = parent::format_trigger_date((int)$nudgerecord->timecreated);
        $nudgecontext["userfullname"] = fullname($USER);
        $nudgecontext["title"] = get_string('welcome_back_title', 'block_nudger', fullname($USER));

        // Calculate absence and provide vague text instead of exact days.
        $courseid = (int)($nudgerecord->courseid ?? 0);
        $referencetime = isset($nudgerecord->referencetime) ? (int)$nudgerecord->referencetime : null;
        $absencedays = self::calculate_user_absence_days($USER->id, $courseid, $referencetime);
        if ($absencedays >= 5) {
            $nudgecontext["absence_text"] = get_string('welcome_back_absence_last_week', 'block_nudger');
        } else {
            $nudgecontext["absence_text"] = get_string('welcome_back_absence_some_days', 'block_nudger');
        }

        // Generate recommendation box content dynamically based on user's upcoming deadlines.
        $nudgecontext["recommendation"] = self::get_next_deadline_recommendation($USER->id, $courseid);

        $materialscount = ($courseid > 0)
            ? self::calculate_new_materials_count($nudgerecord->userid, $courseid, $referencetime)
            : 0;
        $forumpostscount = ($courseid > 0)
            ? self::calculate_new_forum_posts_count($nudgerecord->userid, $courseid, $referencetime)
            : 0;

        $nudgecontext["list_items"] = [
            [
                "icon" => "📄",
                "title" => get_string('welcome_back_list_materials_title', 'block_nudger', $materialscount),
                "subtitle" => get_string('welcome_back_list_materials_subtitle', 'block_nudger'),
                "type" => "materials",
            ],
            [
                "icon" => "💬",
                "title" => get_string('welcome_back_list_forum_title', 'block_nudger', $forumpostscount),
                "subtitle" => get_string('welcome_back_list_forum_subtitle', 'block_nudger'),
                "type" => "forum",
            ],
        ];

        $infocontext = self::get_info_context();
        $nudgecontext["infocontext_json"] = json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG);

        return $nudgecontext;
    }
}
