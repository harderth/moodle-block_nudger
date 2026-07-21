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

/**
 * Helper class for creating forum activity test data.
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger\cli\helpers;

use stdClass;

/**
 * Helper for creating forum activity test data.
 */
class forum_activity_creator {
    /**
     * Create forum activity (posts by another user).
     *
     * @param stdClass $forum Forum record
     * @param int $courseid Course ID
     * @param int $posteruserid User ID for poster
     * @param int $postcount Number of posts
     * @param int $daysago Days ago for oldest post
     * @param callable $logger Logger callback
     */
    public static function create_forum_activity(
        stdClass $forum,
        int $courseid,
        int $posteruserid,
        int $postcount,
        int $daysago,
        callable $logger
    ): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/forum/lib.php');

        $discussion = $DB->get_record('forum_discussions', ['forum' => $forum->id], '*', IGNORE_MULTIPLE);

        if (!$discussion) {
            $discussion = new stdClass();
            $discussion->course = $courseid;
            $discussion->forum = $forum->id;
            $discussion->name = 'Test Discussion';
            $discussion->userid = $posteruserid;
            $discussion->timemodified = time();
            $discussion->usermodified = $posteruserid;

            $post = new stdClass();
            $post->discussion = 0;
            $post->parent = 0;
            $post->userid = $posteruserid;
            $post->created = time() - ($daysago * DAYSECS);
            $post->modified = $post->created;
            $post->subject = $discussion->name;
            $post->message = 'Initial discussion post for testing';
            $post->messageformat = FORMAT_HTML;

            $discussion->id = $DB->insert_record('forum_discussions', $discussion);
            $post->discussion = $discussion->id;
            $post->id = $DB->insert_record('forum_posts', $post);

            $DB->set_field('forum_discussions', 'firstpost', $post->id, ['id' => $discussion->id]);
        }

        for ($i = 1; $i < $postcount; $i++) {
            $post = new stdClass();
            $post->discussion = $discussion->id;
            $post->parent = $DB->get_field('forum_discussions', 'firstpost', ['id' => $discussion->id]);
            $post->userid = $posteruserid;
            $post->created = time() - (int)(($daysago - $i) * DAYSECS / $postcount);
            $post->modified = $post->created;
            $post->subject = "Re: {$discussion->name}";
            $post->message = "Test reply $i for nudge testing";
            $post->messageformat = FORMAT_HTML;

            $DB->insert_record('forum_posts', $post);
        }

        $logger("Created $postcount forum posts in last $daysago days", 'success');
    }

    /**
     * Create a forum discussion with replies.
     *
     * @param stdClass $forum Forum record
     * @param int $courseid Course ID
     * @param int $replycount Number of replies
     * @param callable $logger Logger callback
     * @return stdClass Discussion record
     */
    public static function create_forum_discussion(
        stdClass $forum,
        int $courseid,
        int $replycount,
        callable $logger
    ): stdClass {
        global $DB;

        $discussion = new stdClass();
        $discussion->course = $courseid;
        $discussion->forum = $forum->id;
        $discussion->name = 'Test Discussion for Reaction';
        $discussion->userid = 2;
        $discussion->timemodified = time();
        $discussion->usermodified = 2;

        $discussion->id = $DB->insert_record('forum_discussions', $discussion);

        $post = new stdClass();
        $post->discussion = $discussion->id;
        $post->parent = 0;
        $post->userid = 2;
        $post->created = time() - (3 * DAYSECS);
        $post->modified = $post->created;
        $post->subject = $discussion->name;
        $post->message = 'Test discussion post';
        $post->messageformat = FORMAT_HTML;

        $post->id = $DB->insert_record('forum_posts', $post);
        $DB->set_field('forum_discussions', 'firstpost', $post->id, ['id' => $discussion->id]);

        for ($i = 0; $i < $replycount; $i++) {
            $reply = new stdClass();
            $reply->discussion = $discussion->id;
            $reply->parent = $post->id;
            $reply->userid = 2;
            $reply->created = time() - ((2 - $i) * DAYSECS);
            $reply->modified = $reply->created;
            $reply->subject = "Re: {$discussion->name}";
            $reply->message = "Test reply $i";
            $reply->messageformat = FORMAT_HTML;

            $DB->insert_record('forum_posts', $reply);
        }

        $logger("Created discussion with $replycount replies", 'success');

        return $discussion;
    }

    /**
     * Create log entries in logstore_standard_log.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string $component Component name
     * @param string $action Action name
     * @param int $count Number of entries
     * @param int $daysago Days ago for oldest entry
     * @param callable $logger Logger callback
     */
    public static function create_log_entries(
        int $userid,
        int $courseid,
        string $component,
        string $action,
        int $count,
        int $daysago,
        callable $logger
    ): void {
        global $DB;

        for ($i = 0; $i < $count; $i++) {
            $log = new stdClass();
            $log->eventname = "\\{$component}\\event\\discussion_viewed";
            $log->component = $component;
            $log->action = $action;
            $log->target = 'discussion';
            $log->objecttable = 'forum_discussions';
            $log->objectid = 1;
            $log->crud = 'r';
            $log->edulevel = 2;
            $log->contextid = \context_course::instance($courseid)->id;
            $log->contextlevel = CONTEXT_COURSE;
            $log->contextinstanceid = $courseid;
            $log->userid = $userid;
            $log->courseid = $courseid;
            $log->relateduserid = null;
            $log->anonymous = 0;
            $log->timecreated = time() - (int)(($daysago - $i * $daysago / $count) * DAYSECS);
            $log->origin = 'cli';
            $log->ip = '127.0.0.1';

            $DB->insert_record('logstore_standard_log', $log);
        }

        $logger("Created $count $component $action log entries", 'success');
    }

    /**
     * Create user discussions for the relevant section of forum_stats.
     *
     * Creates discussions started by the target user, some with replies
     * from another user (green items) and some without replies (orange aggregated item).
     *
     * @param stdClass $forum Forum record
     * @param int $courseid Course ID
     * @param int $userid Target user who starts the discussions
     * @param int $replieruserid User who replies to some discussions
     * @param int $answeredcount Number of discussions that get a reply (green items)
     * @param int $unansweredcount Number of discussions without replies (orange item)
     * @param callable $logger Logger callback
     * @return array ['answered' => discussion[], 'unanswered' => discussion[]]
     */
    public static function create_user_discussions(
        stdClass $forum,
        int $courseid,
        int $userid,
        int $replieruserid,
        int $answeredcount,
        int $unansweredcount,
        callable $logger
    ): array {
        global $DB;

        $answered = [];
        $unanswered = [];
        $now = time();

        // Create discussions with replies (green items).
        for ($i = 0; $i < $answeredcount; $i++) {
            $disc = new stdClass();
            $disc->course = $courseid;
            $disc->forum = $forum->id;
            $disc->name = "My question " . ($i + 1);
            $disc->userid = $userid;
            $disc->timemodified = $now - (($answeredcount - $i) * HOURSECS);
            $disc->usermodified = $userid;
            $disc->id = $DB->insert_record('forum_discussions', $disc);

            $firstpost = new stdClass();
            $firstpost->discussion = $disc->id;
            $firstpost->parent = 0;
            $firstpost->userid = $userid;
            $firstpost->created = $disc->timemodified;
            $firstpost->modified = $disc->timemodified;
            $firstpost->subject = $disc->name;
            $firstpost->message = "Test question $i from target user";
            $firstpost->messageformat = FORMAT_HTML;
            $firstpost->id = $DB->insert_record('forum_posts', $firstpost);

            $DB->set_field('forum_discussions', 'firstpost', $firstpost->id, ['id' => $disc->id]);

            // Add a reply from another user.
            $reply = new stdClass();
            $reply->discussion = $disc->id;
            $reply->parent = $firstpost->id;
            $reply->userid = $replieruserid;
            $reply->created = $now - (($answeredcount - $i) * HOURSECS) + MINSECS;
            $reply->modified = $reply->created;
            $reply->subject = "Re: {$disc->name}";
            $reply->message = "Reply to question $i";
            $reply->messageformat = FORMAT_HTML;
            $DB->insert_record('forum_posts', $reply);

            $answered[] = $disc;
        }

        // Create discussions without replies (unanswered — orange aggregated item).
        for ($i = 0; $i < $unansweredcount; $i++) {
            $disc = new stdClass();
            $disc->course = $courseid;
            $disc->forum = $forum->id;
            $disc->name = "Unanswered question " . ($i + 1);
            $disc->userid = $userid;
            $disc->timemodified = $now - (($unansweredcount - $i + $answeredcount) * HOURSECS);
            $disc->usermodified = $userid;
            $disc->id = $DB->insert_record('forum_discussions', $disc);

            $firstpost = new stdClass();
            $firstpost->discussion = $disc->id;
            $firstpost->parent = 0;
            $firstpost->userid = $userid;
            $firstpost->created = $disc->timemodified;
            $firstpost->modified = $disc->timemodified;
            $firstpost->subject = $disc->name;
            $firstpost->message = "Unanswered test question $i";
            $firstpost->messageformat = FORMAT_HTML;
            $firstpost->id = $DB->insert_record('forum_posts', $firstpost);

            $DB->set_field('forum_discussions', 'firstpost', $firstpost->id, ['id' => $disc->id]);

            $unanswered[] = $disc;
        }

        $logger(
            "Created {$answeredcount} answered + {$unansweredcount} unanswered discussions for user {$userid}",
            'success'
        );

        return ['answered' => $answered, 'unanswered' => $unanswered];
    }

    /**
     * Create view logs for a specific discussion.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param stdClass $discussion Discussion record
     * @param int $viewcount Number of views
     * @param callable $logger Logger callback
     */
    public static function create_discussion_view_logs(
        int $userid,
        int $courseid,
        stdClass $discussion,
        int $viewcount,
        callable $logger
    ): void {
        global $DB;

        for ($i = 0; $i < $viewcount; $i++) {
            $log = new stdClass();
            $log->eventname = '\\mod_forum\\event\\discussion_viewed';
            $log->component = 'mod_forum';
            $log->action = 'viewed';
            $log->target = 'discussion';
            $log->objecttable = 'forum_discussions';
            $log->objectid = $discussion->id;
            $log->crud = 'r';
            $log->edulevel = 2;
            $log->contextid = \context_course::instance($courseid)->id;
            $log->contextlevel = CONTEXT_COURSE;
            $log->contextinstanceid = $courseid;
            $log->userid = $userid;
            $log->courseid = $courseid;
            $log->relateduserid = null;
            $log->anonymous = 0;
            $log->timecreated = time() - ($i * 5 * HOURSECS) - DAYSECS;
            $log->origin = 'cli';
            $log->ip = '127.0.0.1';

            $DB->insert_record('logstore_standard_log', $log);
        }

        $logger("Created $viewcount discussion view logs (5h+ apart)", 'success');
    }
}
