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

use block_nudger\trigger\forum_reaction as forum_reaction_trigger;
use block_nudger\trigger\trigger;
use DateTimeImmutable;
use stdClass;

/**
 * Nudge 8: Forum reaction encouragement.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forum_reaction extends nudge {
    /**
     * Minimum view count shown in the title.
     */
    private const MIN_VIEW_COUNT = 2;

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
        // Auto-expire after 3 days.
        $nudge->dateexpires = $now + (3 * DAYSECS);
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $USER->id;
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;

        if ($trigger instanceof forum_reaction_trigger) {
            $discussioninfo = $trigger->get_discussioninfo();
            if (!empty($discussioninfo)) {
                $nudge->checkeditems = json_encode([
                    'discussionid' => $discussioninfo['discussionid'] ?? null,
                    'forumid' => $discussioninfo['forumid'] ?? null,
                    'viewcount' => $discussioninfo['viewcount'] ?? null,
                ]);
            }
        }

        return $nudge;
    }

    /**
     * {@inheritDoc}
     *
     * Checks frequency limit: max 1x per week.
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        global $DB, $USER;

        $weekago = time() - WEEKSECS;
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

        return count($logs) >= 1;
    }

    /**
     * {@inheritDoc}
     *
     * Provides data for rendering a forum_reaction nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        $courseid = (int)($nudgerecord->courseid ?? 0);
        $userid = (int)($nudgerecord->userid ?? 0);
        $checkeditems = self::get_checkeditems($nudgerecord);
        $discussionid = (int)($checkeditems['discussionid'] ?? 0);
        $forumid = (int)($checkeditems['forumid'] ?? 0);
        $viewcount = 0;
        if ($discussionid > 0) {
            $viewcount = self::count_discussion_views($courseid, $userid, $discussionid);
        }
        if ($viewcount <= 0) {
            $viewcount = (int)($checkeditems['viewcount'] ?? 0);
        }
        $viewcount = max(self::MIN_VIEW_COUNT, $viewcount);

        $links = self::get_discussion_links($courseid, $discussionid, $forumid);
        $preview = self::get_discussion_preview($discussionid);

        $nudgecontext = [
            'nudgeid' => $nudgerecord->id,
            'courseid' => $courseid,
            'userid' => $userid,
            'nudgetype' => self::get_nudgetype(),
            'icon' => '👀',
            'title' => get_string('forum_reaction_title', 'block_nudger'),
            'triggerdate' => parent::format_trigger_date((int)$nudgerecord->timecreated),
            'motivation' => get_string('forum_reaction_motivation', 'block_nudger'),
            'entry_title' => get_string('forum_reaction_entry_title', 'block_nudger'),
            'entry_points' => [
                get_string('forum_reaction_entry_1', 'block_nudger'),
                get_string('forum_reaction_entry_2', 'block_nudger'),
                get_string('forum_reaction_entry_3', 'block_nudger'),
            ],
            'preview' => !empty($preview) ? $preview : false,
            'discussionurl' => $links['discussionurl'],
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
                    get_string('forum_reaction_info_data_1', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('forum_reaction_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('forum_reaction_info_notice', 'block_nudger'),
            ],
        ];
    }

    // Note: format_trigger_date() is inherited from parent::nudge.

    /**
     * Decode checkeditems JSON into an array, if available.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    private static function get_checkeditems(stdClass $nudgerecord): array {
        if (empty($nudgerecord->checkeditems)) {
            return [];
        }

        $checkeditems = json_decode($nudgerecord->checkeditems, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($checkeditems)) {
            return [];
        }

        return $checkeditems;
    }

    /**
     * Count how often a discussion has been viewed by the user in this course.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $discussionid
     * @return int
     */
    private static function count_discussion_views(int $courseid, int $userid, int $discussionid): int {
        global $DB;

        $sql = "SELECT COUNT(*)
                  FROM {logstore_standard_log}
                 WHERE userid = :userid
                   AND courseid = :courseid
                   AND component = :component
                   AND action = :action
                   AND target = :target
                   AND objectid = :discussionid";

        return (int)$DB->count_records_sql($sql, [
            'userid' => $userid,
            'courseid' => $courseid,
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'discussion',
            'discussionid' => $discussionid,
        ]);
    }

    /**
     * Get the discussion preview (title + excerpt) for the preview card.
     *
     * @param int $discussionid
     * @return array ['title' => ..., 'excerpt' => ..., 'label' => ...] or empty array
     */
    private static function get_discussion_preview(int $discussionid): array {
        global $DB;

        if ($discussionid <= 0) {
            return [];
        }

        $sql = "SELECT d.name, p.message
                  FROM {forum_discussions} d
                  JOIN {forum_posts} p ON p.id = d.firstpost
                 WHERE d.id = :discussionid";

        $record = $DB->get_record_sql($sql, ['discussionid' => $discussionid]);
        if (!$record) {
            return [];
        }

        $plaintext = html_to_text($record->message, 0, false);
        $excerpt = \core_text::substr(trim($plaintext), 0, 150);
        if (\core_text::strlen(trim($plaintext)) > 150) {
            $excerpt .= '…';
        }

        return [
            'label' => get_string('forum_reaction_preview_label', 'block_nudger'),
            'title' => $record->name,
            'excerpt' => $excerpt,
        ];
    }

    /**
     * Get discussion URL with fallback.
     *
     * @param int $courseid
     * @param int $discussionid
     * @param int $forumid
     * @return array
     */
    private static function get_discussion_links(int $courseid, int $discussionid, int $forumid): array {
        global $CFG, $DB;

        $fallback = self::get_course_forum_links($courseid);
        $links = [
            'discussionurl' => $fallback['forumurl'],
        ];

        if ($discussionid > 0 && $DB->record_exists('forum_discussions', ['id' => $discussionid])) {
            $links['discussionurl'] = $CFG->wwwroot . '/mod/forum/discuss.php?d=' . $discussionid;
        }

        return $links;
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
        }

        return $links;
    }
}
