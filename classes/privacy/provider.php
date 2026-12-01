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

/**
 * Privacy Subsystem implementation for block_nudger.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy Subsystem for block_nudger.
 *
 * Stores per-user nudges, per-user exam settings, shared team agreements
 * (referencing the last editing user) and a set of dynamic per-course user
 * preferences. All record-based data is course-scoped; nudges without a course
 * are attributed to the system context.
 *
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string SQL condition matching nudges that are not attached to a course. */
    private const NO_COURSE_SQL = '(courseid IS NULL OR courseid = 0)';

    /**
     * Return meta-data about the personal data stored by this plugin.
     *
     * @param collection $collection The initialised collection to add items to.
     * @return collection The updated collection.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('block_nudger_nudges', [
            'userid' => 'privacy:metadata:block_nudger_nudges:userid',
            'courseid' => 'privacy:metadata:block_nudger_nudges:courseid',
            'groupid' => 'privacy:metadata:block_nudger_nudges:groupid',
            'nudgetype' => 'privacy:metadata:block_nudger_nudges:nudgetype',
            'triggerinfo' => 'privacy:metadata:block_nudger_nudges:triggerinfo',
            'state' => 'privacy:metadata:block_nudger_nudges:state',
            'checkeditems' => 'privacy:metadata:block_nudger_nudges:checkeditems',
            'referencetime' => 'privacy:metadata:block_nudger_nudges:referencetime',
            'priority' => 'privacy:metadata:block_nudger_nudges:priority',
            'queueposition' => 'privacy:metadata:block_nudger_nudges:queueposition',
            'dateexpires' => 'privacy:metadata:block_nudger_nudges:dateexpires',
            'timecreated' => 'privacy:metadata:block_nudger_nudges:timecreated',
            'timemodified' => 'privacy:metadata:block_nudger_nudges:timemodified',
            'usermodified' => 'privacy:metadata:block_nudger_nudges:usermodified',
        ], 'privacy:metadata:block_nudger_nudges');

        $collection->add_database_table('block_nudger_exam_settings', [
            'userid' => 'privacy:metadata:block_nudger_exam_settings:userid',
            'courseid' => 'privacy:metadata:block_nudger_exam_settings:courseid',
            'exam_date' => 'privacy:metadata:block_nudger_exam_settings:exam_date',
            'exam_type' => 'privacy:metadata:block_nudger_exam_settings:exam_type',
            'timecreated' => 'privacy:metadata:block_nudger_exam_settings:timecreated',
            'timemodified' => 'privacy:metadata:block_nudger_exam_settings:timemodified',
            'usermodified' => 'privacy:metadata:block_nudger_exam_settings:usermodified',
        ], 'privacy:metadata:block_nudger_exam_settings');

        $collection->add_database_table('block_nudger_team_agreements', [
            'last_edited_by' => 'privacy:metadata:block_nudger_team_agreements:last_edited_by',
            'groupid' => 'privacy:metadata:block_nudger_team_agreements:groupid',
            'courseid' => 'privacy:metadata:block_nudger_team_agreements:courseid',
            'notes' => 'privacy:metadata:block_nudger_team_agreements:notes',
            'nextmeeting' => 'privacy:metadata:block_nudger_team_agreements:nextmeeting',
            'status' => 'privacy:metadata:block_nudger_team_agreements:status',
            'timecreated' => 'privacy:metadata:block_nudger_team_agreements:timecreated',
            'timemodified' => 'privacy:metadata:block_nudger_team_agreements:timemodified',
            'usermodified' => 'privacy:metadata:block_nudger_team_agreements:usermodified',
        ], 'privacy:metadata:block_nudger_team_agreements');

        $collection->add_user_preference(
            'block_nudger_disabled',
            'privacy:metadata:preference:disabled'
        );
        $collection->add_user_preference(
            'block_nudger_cooldown',
            'privacy:metadata:preference:cooldown'
        );
        $collection->add_user_preference(
            'block_nudger_forum_cooldown',
            'privacy:metadata:preference:forumcooldown'
        );
        $collection->add_user_preference(
            'block_nudger_wb_deactivated',
            'privacy:metadata:preference:wbdeactivated'
        );

        return $collection;
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param int $userid The user to search.
     * @return contextlist The list of contexts used in this plugin.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();

        $params = ['contextcourse' => CONTEXT_COURSE, 'userid' => $userid];

        $contextlist->add_from_sql("
                SELECT ctx.id
                  FROM {context} ctx
                  JOIN {block_nudger_nudges} n ON n.courseid = ctx.instanceid
                 WHERE ctx.contextlevel = :contextcourse
                   AND n.userid = :userid", $params);

        $contextlist->add_from_sql("
                SELECT ctx.id
                  FROM {context} ctx
                  JOIN {block_nudger_exam_settings} e ON e.courseid = ctx.instanceid
                 WHERE ctx.contextlevel = :contextcourse
                   AND e.userid = :userid", $params);

        $contextlist->add_from_sql(
            "
                SELECT ctx.id
                  FROM {context} ctx
                  JOIN {block_nudger_team_agreements} t ON t.courseid = ctx.instanceid
                 WHERE ctx.contextlevel = :contextcourse
                   AND (t.last_edited_by = :userid1 OR t.usermodified = :userid2)",
            ['contextcourse' => CONTEXT_COURSE, 'userid1' => $userid, 'userid2' => $userid]
        );

        // Nudges without a course are attributed to the system context.
        if (
            $DB->record_exists_select(
                'block_nudger_nudges',
                'userid = :userid AND ' . self::NO_COURSE_SQL,
                ['userid' => $userid]
            )
        ) {
            $contextlist->add_system_context();
        }

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist The userlist containing the list of users who have data in this context.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();

        if ($context instanceof \context_system) {
            $userlist->add_from_sql(
                'userid',
                "SELECT userid FROM {block_nudger_nudges} WHERE " . self::NO_COURSE_SQL,
                []
            );
            return;
        }

        if (!$context instanceof \context_course) {
            return;
        }

        $params = ['courseid' => $context->instanceid];
        $userlist->add_from_sql(
            'userid',
            "SELECT userid FROM {block_nudger_nudges} WHERE courseid = :courseid",
            $params
        );
        $userlist->add_from_sql(
            'userid',
            "SELECT userid FROM {block_nudger_exam_settings} WHERE courseid = :courseid",
            $params
        );
        $userlist->add_from_sql(
            'userid',
            "SELECT last_edited_by AS userid FROM {block_nudger_team_agreements}
              WHERE courseid = :courseid AND last_edited_by <> 0",
            $params
        );
        $userlist->add_from_sql(
            'userid',
            "SELECT usermodified AS userid FROM {block_nudger_team_agreements}
              WHERE courseid = :courseid AND usermodified <> 0",
            $params
        );
    }

    /**
     * Export all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts to export information for.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        if (empty($contextlist->count())) {
            return;
        }

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                self::export_course_data($context, $userid);
            } else if ($context instanceof \context_system) {
                self::export_systemless_nudges($context, $userid);
            }
        }
    }

    /**
     * Export the course-scoped data (nudges, exam settings, team agreements) for a user.
     *
     * @param \context_course $context The course context.
     * @param int $userid The user whose data is exported.
     */
    private static function export_course_data(\context_course $context, int $userid): void {
        global $DB;
        $courseid = $context->instanceid;

        $nudges = $DB->get_records(
            'block_nudger_nudges',
            ['userid' => $userid, 'courseid' => $courseid]
        );
        if ($nudges) {
            self::write_nudges($context, $nudges, $userid);
        }

        $exams = $DB->get_records(
            'block_nudger_exam_settings',
            ['userid' => $userid, 'courseid' => $courseid]
        );
        if ($exams) {
            $data = array_map(static function ($e) use ($userid) {
                return (object) [
                    'examtype' => $e->exam_type,
                    'examdate' => $e->exam_date ? transform::datetime($e->exam_date) : null,
                    'timecreated' => transform::datetime($e->timecreated),
                    'timemodified' => transform::datetime($e->timemodified),
                    'modifiedbyyou' => transform::yesno($e->usermodified == $userid),
                ];
            }, array_values($exams));
            writer::with_context($context)->export_data(
                [get_string('privacy:path:examsettings', 'block_nudger')],
                (object) ['examsettings' => $data]
            );
        }

        $agreements = $DB->get_records_select(
            'block_nudger_team_agreements',
            'courseid = :courseid AND (last_edited_by = :userid1 OR usermodified = :userid2)',
            ['courseid' => $courseid, 'userid1' => $userid, 'userid2' => $userid]
        );
        if ($agreements) {
            $data = array_map(static function ($t) use ($userid) {
                return (object) [
                    'groupid' => $t->groupid,
                    'notes' => $t->notes,
                    'nextmeeting' => $t->nextmeeting,
                    'status' => $t->status,
                    'timecreated' => transform::datetime($t->timecreated),
                    'timemodified' => transform::datetime($t->timemodified),
                    'lasteditedbyyou' => transform::yesno($t->last_edited_by == $userid),
                    'modifiedbyyou' => transform::yesno($t->usermodified == $userid),
                ];
            }, array_values($agreements));
            writer::with_context($context)->export_data(
                [get_string('privacy:path:teamagreements', 'block_nudger')],
                (object) ['teamagreements' => $data]
            );
        }
    }

    /**
     * Export nudges that are not attached to a course under the system context.
     *
     * @param \context_system $context The system context.
     * @param int $userid The user whose data is exported.
     */
    private static function export_systemless_nudges(\context_system $context, int $userid): void {
        global $DB;

        $nudges = $DB->get_records_select(
            'block_nudger_nudges',
            'userid = :userid AND ' . self::NO_COURSE_SQL,
            ['userid' => $userid]
        );
        if ($nudges) {
            self::write_nudges($context, $nudges, $userid);
        }
    }

    /**
     * Write nudge records of a user to the export of a context. The course and
     * the user are given by the context and the export itself.
     *
     * @param \context $context The context the nudges belong to.
     * @param \stdClass[] $nudges Nudge records of the user.
     * @param int $userid The user whose data is exported.
     */
    private static function write_nudges(\context $context, array $nudges, int $userid): void {
        $data = array_map(static function ($n) use ($userid) {
            return (object) [
                'nudgetype' => $n->nudgetype,
                'triggerinfo' => $n->triggerinfo,
                'state' => $n->state,
                'groupid' => $n->groupid,
                'checkeditems' => $n->checkeditems,
                'referencetime' => $n->referencetime ? transform::datetime($n->referencetime) : null,
                'priority' => $n->priority,
                'queueposition' => $n->queueposition,
                'dateexpires' => $n->dateexpires ? transform::datetime($n->dateexpires) : null,
                'timecreated' => transform::datetime($n->timecreated),
                'timemodified' => transform::datetime($n->timemodified),
                'modifiedbyyou' => transform::yesno($n->usermodified == $userid),
            ];
        }, array_values($nudges));
        writer::with_context($context)->export_data(
            [get_string('privacy:path:nudges', 'block_nudger')],
            (object) ['nudges' => $data]
        );
    }

    /**
     * Export all user preferences for the plugin.
     *
     * @param int $userid The user whose preferences are exported.
     */
    public static function export_user_preferences(int $userid): void {
        $preferences = get_user_preferences(null, null, $userid);
        if (!$preferences) {
            return;
        }

        foreach ($preferences as $name => $value) {
            if (strpos($name, 'block_nudger_') !== 0) {
                continue;
            }
            writer::export_user_preference(
                'block_nudger',
                $name,
                $value,
                get_string('privacy:preference', 'block_nudger', (object) [
                    'name' => $name,
                    'value' => $value,
                ])
            );
        }
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param \context $context The specific context to delete data for.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if ($context instanceof \context_system) {
            $DB->delete_records_select('block_nudger_nudges', self::NO_COURSE_SQL);
            return;
        }

        if (!$context instanceof \context_course) {
            return;
        }

        $courseid = $context->instanceid;
        $DB->delete_records('block_nudger_nudges', ['courseid' => $courseid]);
        $DB->delete_records('block_nudger_exam_settings', ['courseid' => $courseid]);

        // Shared team agreements are group-owned: keep the record, anonymise user references.
        $DB->set_field('block_nudger_team_agreements', 'last_edited_by', 0, ['courseid' => $courseid]);
        $DB->set_field('block_nudger_team_agreements', 'usermodified', 0, ['courseid' => $courseid]);

        self::delete_course_preferences($courseid);
    }

    /**
     * Delete all data for the specified user in the specified contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts and user to delete information for.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;

        if (empty($contextlist->count())) {
            return;
        }

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                $DB->delete_records_select(
                    'block_nudger_nudges',
                    'userid = :userid AND ' . self::NO_COURSE_SQL,
                    ['userid' => $userid]
                );
                continue;
            }

            if (!$context instanceof \context_course) {
                continue;
            }

            $courseid = $context->instanceid;
            $DB->delete_records('block_nudger_nudges', ['userid' => $userid, 'courseid' => $courseid]);
            $DB->delete_records('block_nudger_exam_settings', ['userid' => $userid, 'courseid' => $courseid]);

            self::anonymise_team_agreements_for_user($courseid, $userid);
            self::delete_course_preferences($courseid, [$userid]);
        }
    }

    /**
     * Delete multiple users' data within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if (empty($userids)) {
            return;
        }

        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);

        if ($context instanceof \context_system) {
            $DB->delete_records_select(
                'block_nudger_nudges',
                "userid $insql AND " . self::NO_COURSE_SQL,
                $inparams
            );
            return;
        }

        if (!$context instanceof \context_course) {
            return;
        }

        $courseid = $context->instanceid;
        $params = array_merge(['courseid' => $courseid], $inparams);

        $DB->delete_records_select(
            'block_nudger_nudges',
            "courseid = :courseid AND userid $insql",
            $params
        );
        $DB->delete_records_select(
            'block_nudger_exam_settings',
            "courseid = :courseid AND userid $insql",
            $params
        );

        $DB->set_field_select(
            'block_nudger_team_agreements',
            'last_edited_by',
            0,
            "courseid = :courseid AND last_edited_by $insql",
            $params
        );
        $DB->set_field_select(
            'block_nudger_team_agreements',
            'usermodified',
            0,
            "courseid = :courseid AND usermodified $insql",
            $params
        );

        self::delete_course_preferences($courseid, $userids);
    }

    /**
     * Anonymise a single user's references in the shared team agreements of a course.
     *
     * @param int $courseid The course to operate in.
     * @param int $userid The user to anonymise.
     */
    private static function anonymise_team_agreements_for_user(int $courseid, int $userid): void {
        global $DB;
        $DB->set_field_select(
            'block_nudger_team_agreements',
            'last_edited_by',
            0,
            'courseid = :courseid AND last_edited_by = :userid',
            ['courseid' => $courseid, 'userid' => $userid]
        );
        $DB->set_field_select(
            'block_nudger_team_agreements',
            'usermodified',
            0,
            'courseid = :courseid AND usermodified = :userid',
            ['courseid' => $courseid, 'userid' => $userid]
        );
    }

    /**
     * Delete the plugin's per-course user preferences.
     *
     * @param int $courseid The course whose preferences (suffix "_{courseid}") should be removed.
     * @param array|null $userids Restrict to these users, or null for all users.
     */
    private static function delete_course_preferences(int $courseid, ?array $userids = null): void {
        global $DB;

        $like = $DB->sql_like('name', ':nameprefix');
        $params = ['nameprefix' => $DB->sql_like_escape('block_nudger_') . '%'];
        $records = $DB->get_records_select('user_preferences', $like, $params, '', 'id, userid, name');

        $suffix = '_' . $courseid;
        foreach ($records as $record) {
            if (substr($record->name, -strlen($suffix)) !== $suffix) {
                continue;
            }
            if ($userids !== null && !in_array($record->userid, $userids)) {
                continue;
            }
            unset_user_preference($record->name, $record->userid);
        }
    }
}
