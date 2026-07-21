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
 * Nudge for reminding group members about inactivity.
 *
 * Triggers after >7 days without shared group activity (no forum posts, no uploads).
 * Each group member receives their own nudge instance.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_activity_reminder extends nudge {
    /**
     * Inactivity threshold in days before triggering reminder.
     */
    private const INACTIVITY_THRESHOLD_DAYS = 7;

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
        $nudge->groupid = $trigger->get_groupid();
        $nudge->triggerinfo = $trigger::get_triggertype();
        $nudge->dateexpires = $now + (5 * DAYSECS);
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $USER->id;
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;
        return $nudge;
    }

    /**
     * {@inheritDoc}
     *
     * Frequency check is per-group and handled in the trigger, not here.
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        return false;
    }

    /**
     * Returns the priority level for group_activity_reminder nudges.
     * Always HIGH priority according to requirements.
     *
     * @return int PRIORITY_HIGH (30)
     */
    public static function get_priority(): int {
        return self::PRIORITY_HIGH;
    }

    /**
     * {@inheritDoc}
     *
     * Provides data for rendering a group_activity_reminder nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        global $DB;

        $nudgecontext = [];
        $nudgecontext['nudgeid'] = $nudgerecord->id;
        $nudgecontext['userid'] = $nudgerecord->userid;
        $nudgecontext['nudgetype'] = self::get_nudgetype();
        $nudgecontext['groupid'] = (int)($nudgerecord->groupid ?? 0);

        // Icon: Calendar emoji.
        $nudgecontext['icon'] = '📅';

        // Get group name.
        $groupname = '';
        if (!empty($nudgerecord->groupid)) {
            $group = $DB->get_record('groups', ['id' => $nudgerecord->groupid], 'name', IGNORE_MISSING);
            if ($group) {
                $groupname = $group->name;
            }
        }
        $nudgecontext['groupname'] = $groupname;

        // Title: "{Gruppenname} – quick check-in?".
        $nudgecontext['title'] = get_string('group_activity_reminder_title', 'block_nudger', $groupname);

        // Trigger date (how long ago nudge was triggered).
        $nudgecontext['triggerdate'] = parent::format_trigger_date((int)$nudgerecord->timecreated);

        // Absence text (anonymized, no exact days).
        $nudgecontext['absence_text'] = get_string(
            'group_activity_reminder_absence_text',
            'block_nudger'
        );

        // Check-in questions (static text from language strings).
        $nudgecontext['checkin_questions'] = [
            get_string('group_activity_reminder_question_1', 'block_nudger'),
            get_string('group_activity_reminder_question_2', 'block_nudger'),
            get_string('group_activity_reminder_question_3', 'block_nudger'),
        ];

        // Forum URL for "Im Forum koordinieren" button.
        $nudgecontext['forumurl'] = self::get_course_forum_url((int)($nudgerecord->courseid ?? 0));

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
                    get_string('group_activity_reminder_info_data_1', 'block_nudger'),
                    get_string('group_activity_reminder_info_data_2', 'block_nudger'),
                ],
            ],
            'purpose_section' => [
                'title' => get_string('info_modal_purpose_title', 'block_nudger'),
                'content' => get_string('group_activity_reminder_info_purpose', 'block_nudger'),
            ],
            'notice_section' => [
                'title' => get_string('info_modal_notice_title', 'block_nudger'),
                'content' => get_string('group_activity_reminder_info_notice', 'block_nudger'),
            ],
        ];
    }

    // Note: format_trigger_date() is inherited from parent::nudge.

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

        // Try to find first forum in course.
        $sql = "SELECT cm.id as cmid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.course = :courseid
                   AND m.name = 'forum'
                 ORDER BY cm.id ASC";

        $cm = $DB->get_record_sql($sql, ['courseid' => $courseid], IGNORE_MULTIPLE);

        if ($cm) {
            return $CFG->wwwroot . '/mod/forum/view.php?id=' . $cm->cmid;
        }

        // Fallback: course page.
        return $CFG->wwwroot . '/course/view.php?id=' . $courseid;
    }
}
