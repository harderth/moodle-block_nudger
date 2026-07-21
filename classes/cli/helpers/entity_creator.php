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
 * Helper class for creating Moodle entities (courses, users, activities).
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger\cli\helpers;

use stdClass;
use InvalidArgumentException;

/**
 * Helper for creating Moodle entities.
 */
class entity_creator {
    /**
     * Create a test user.
     *
     * @param string $username Username
     * @param callable $logger Logger callback
     * @return stdClass User record
     */
    public static function create_test_user(string $username, callable $logger): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/user/lib.php');

        $existing = $DB->get_record('user', ['username' => $username]);
        if ($existing) {
            $logger("User '$username' already exists (ID: $existing->id)", 'info');
            return $existing;
        }

        $user = new stdClass();
        $user->username = $username;
        $user->password = hash_internal_user_password('Test123!');
        $user->firstname = 'Nudge';
        $user->lastname = 'Test';
        $user->email = $username . '@test.local';
        $user->confirmed = 1;
        $user->mnethostid = $CFG->mnet_localhost_id;

        $user->id = user_create_user($user, false, false);

        $logger("Created user '$username' (ID: $user->id)", 'success');

        return $DB->get_record('user', ['id' => $user->id]);
    }

    /**
     * Create a test course.
     *
     * @param string $shortname Course shortname
     * @param callable $logger Logger callback
     * @return stdClass Course record
     */
    public static function create_test_course(string $shortname, callable $logger): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $existing = $DB->get_record('course', ['shortname' => $shortname]);
        if ($existing) {
            $logger("Course '$shortname' already exists (ID: $existing->id)", 'info');
            return $existing;
        }

        $course = new stdClass();
        $course->fullname = 'Nudge Test Course';
        $course->shortname = $shortname;
        $course->category = 1;
        $course->summary = 'Test course for nudge development';
        $course->format = 'topics';
        $course->numsections = 10;

        $course = create_course($course);

        $logger("Created course '$shortname' (ID: $course->id)", 'success');

        return $course;
    }

    /**
     * Create a test group.
     *
     * @param int $courseid Course ID
     * @param string $name Group name
     * @param callable $logger Logger callback
     * @return stdClass Group record
     */
    public static function create_test_group(int $courseid, string $name, callable $logger): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/group/lib.php');

        $existing = $DB->get_record('groups', ['courseid' => $courseid, 'name' => $name]);
        if ($existing) {
            $logger("Group '$name' already exists (ID: $existing->id)", 'info');
            return $existing;
        }

        $group = new stdClass();
        $group->courseid = $courseid;
        $group->name = $name;
        $group->description = 'Test group for nudge development';
        $group->timecreated = time();
        $group->timemodified = time();

        $group->id = groups_create_group($group);

        $logger("Created group '$name' (ID: $group->id)", 'success');

        return $DB->get_record('groups', ['id' => $group->id]);
    }

    /**
     * Enrol a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string $role Role shortname
     * @param callable $logger Logger callback
     */
    public static function enrol_user(int $userid, int $courseid, string $role, callable $logger): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/lib/enrollib.php');

        $context = \context_course::instance($courseid);
        if (is_enrolled($context, $userid)) {
            $logger("User $userid already enrolled in course $courseid", 'info');
            return;
        }

        $enrol = enrol_get_plugin('manual');
        $instances = enrol_get_instances($courseid, true);
        $manualinstance = null;

        foreach ($instances as $instance) {
            if ($instance->enrol === 'manual') {
                $manualinstance = $instance;
                break;
            }
        }

        if (!$manualinstance) {
            $course = $DB->get_record('course', ['id' => $courseid]);
            $manualinstance = (object) [
                'id' => $enrol->add_instance($course),
            ];
        }

        $roleid = $DB->get_field('role', 'id', ['shortname' => $role]);
        if (!$roleid) {
            throw new InvalidArgumentException("Role '$role' not found");
        }

        $enrol->enrol_user($manualinstance, $userid, $roleid);

        $logger("Enrolled user $userid in course $courseid as $role", 'success');
    }

    /**
     * Create an assignment in the course.
     *
     * @param int $courseid Course ID
     * @param int $dueindays Days until due
     * @param callable $logger Logger callback
     * @return stdClass Assignment record with cmid
     */
    public static function create_assignment(int $courseid, int $dueindays, callable $logger): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/mod/assign/lib.php');

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

        $existing = $DB->get_record('assign', ['course' => $courseid], '*', IGNORE_MULTIPLE);
        if ($existing) {
            $duedate = time() + ($dueindays * DAYSECS);
            $DB->set_field('assign', 'duedate', $duedate, ['id' => $existing->id]);
            $cm = get_coursemodule_from_instance('assign', $existing->id, $courseid);
            $existing->cmid = $cm->id;
            $logger("Updated existing assignment due date (due in $dueindays days)", 'success');
            return $existing;
        }

        $duedate = time() + ($dueindays * DAYSECS);

        $assign = new stdClass();
        $assign->course = $courseid;
        $assign->name = 'Test Assignment - Due ' . date('Y-m-d', $duedate);
        $assign->intro = '<p>Test assignment for nudge testing</p>';
        $assign->introformat = FORMAT_HTML;
        $assign->alwaysshowdescription = 1;
        $assign->nosubmissions = 0;
        $assign->submissiondrafts = 0;
        $assign->sendnotifications = 0;
        $assign->sendlatenotifications = 0;
        $assign->sendstudentnotifications = 1;
        $assign->duedate = $duedate;
        $assign->allowsubmissionsfromdate = time() - DAYSECS;
        $assign->grade = 100;
        $assign->timemodified = time();
        $assign->requiresubmissionstatement = 0;
        $assign->completionsubmit = 0;
        $assign->cutoffdate = 0;
        $assign->gradingduedate = 0;
        $assign->teamsubmission = 0;
        $assign->requireallteammemberssubmit = 0;
        $assign->teamsubmissiongroupingid = 0;
        $assign->blindmarking = 0;
        $assign->hidegrader = 0;
        $assign->revealidentities = 0;
        $assign->attemptreopenmethod = 'none';
        $assign->maxattempts = -1;
        $assign->markingworkflow = 0;
        $assign->markingallocation = 0;
        $assign->preventsubmissionnotingroup = 0;

        $assign->id = $DB->insert_record('assign', $assign);

        $module = $DB->get_record('modules', ['name' => 'assign']);

        $cm = new stdClass();
        $cm->course = $courseid;
        $cm->module = $module->id;
        $cm->instance = $assign->id;
        $cm->section = 1;
        $cm->visible = 1;
        $cm->visibleoncoursepage = 1;
        $cm->groupmode = 0;
        $cm->groupingid = 0;
        $cm->added = time();

        $cm->id = add_course_module($cm);
        $assign->cmid = $cm->id;

        course_add_cm_to_section($course, $cm->id, 1);

        $logger("Created assignment '{$assign->name}' (due in $dueindays days)", 'success');

        return $assign;
    }

    /**
     * Create a quiz in the course with a closing deadline.
     *
     * @param int $courseid Course ID
     * @param int $closeindays Days until timeclose
     * @param callable $logger Logger callback
     * @return stdClass Quiz record with cmid
     */
    public static function create_quiz(int $courseid, int $closeindays, callable $logger): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

        $existing = $DB->get_record('quiz', ['course' => $courseid], '*', IGNORE_MULTIPLE);
        if ($existing) {
            $timeclose = time() + ($closeindays * DAYSECS);
            $DB->set_field('quiz', 'timeclose', $timeclose, ['id' => $existing->id]);
            $cm = get_coursemodule_from_instance('quiz', $existing->id, $courseid);
            $existing->cmid = $cm->id;
            $logger("Updated existing quiz timeclose (closes in $closeindays days)", 'success');
            return $existing;
        }

        $timeclose = time() + ($closeindays * DAYSECS);

        $quiz = new stdClass();
        $quiz->course = $courseid;
        $quiz->name = 'Test Quiz - Closes ' . date('Y-m-d', $timeclose);
        $quiz->intro = '<p>Test quiz for nudge testing</p>';
        $quiz->introformat = FORMAT_HTML;
        $quiz->timeopen = 0;
        $quiz->timeclose = $timeclose;
        $quiz->timelimit = 0;
        $quiz->overduehandling = 'autosubmit';
        $quiz->graceperiod = 0;
        $quiz->preferredbehaviour = 'deferredfeedback';
        $quiz->canredoquestions = 0;
        $quiz->attempts = 0;
        $quiz->attemptonlast = 0;
        $quiz->grademethod = 1;
        $quiz->decimalpoints = 2;
        $quiz->questiondecimalpoints = -1;
        $quiz->reviewattempt = 69904;
        $quiz->reviewcorrectness = 4368;
        $quiz->reviewmarks = 4368;
        $quiz->reviewspecificfeedback = 4368;
        $quiz->reviewgeneralfeedback = 4368;
        $quiz->reviewrightanswer = 4368;
        $quiz->reviewoverallfeedback = 4368;
        $quiz->questionsperpage = 0;
        $quiz->navmethod = 'free';
        $quiz->shuffleanswers = 1;
        $quiz->sumgrades = 0;
        $quiz->grade = 10;
        $quiz->timecreated = time();
        $quiz->timemodified = time();
        $quiz->password = '';
        $quiz->subnet = '';
        $quiz->browsersecurity = '-';
        $quiz->delay1 = 0;
        $quiz->delay2 = 0;
        $quiz->showuserpicture = 0;
        $quiz->showblocks = 0;
        $quiz->completionattemptsexhausted = 0;
        $quiz->completionpass = 0;

        $quiz->id = $DB->insert_record('quiz', $quiz);

        $module = $DB->get_record('modules', ['name' => 'quiz']);

        $cm = new stdClass();
        $cm->course = $courseid;
        $cm->module = $module->id;
        $cm->instance = $quiz->id;
        $cm->section = 1;
        $cm->visible = 1;
        $cm->visibleoncoursepage = 1;
        $cm->groupmode = 0;
        $cm->groupingid = 0;
        $cm->added = time();

        $cm->id = add_course_module($cm);
        $quiz->cmid = $cm->id;

        course_add_cm_to_section($course, $cm->id, 1);

        $logger("Created quiz '{$quiz->name}' (closes in $closeindays days)", 'success');

        return $quiz;
    }

    /**
     * Create a resource (file) in the course.
     *
     * @param int $courseid Course ID
     * @param int|null $daysago Days ago resource was created (null = now)
     * @param callable $logger Logger callback
     * @return stdClass Resource record with cmid
     */
    public static function create_resource(int $courseid, ?int $daysago, callable $logger): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

        $timemodified = $daysago !== null ? time() - ($daysago * DAYSECS) : time();

        $resource = new stdClass();
        $resource->course = $courseid;
        $resource->name = 'Test File Resource - ' . date('Y-m-d H:i:s');
        $resource->intro = '<p>Test resource for nudge testing</p>';
        $resource->introformat = FORMAT_HTML;
        $resource->tobemigrated = 0;
        $resource->legacyfiles = 0;
        $resource->legacyfileslast = null;
        $resource->display = 0;
        $resource->displayoptions = serialize(['printintro' => 0]);
        $resource->filterfiles = 0;
        $resource->revision = 1;
        $resource->timemodified = $timemodified;

        $resource->id = $DB->insert_record('resource', $resource);

        $module = $DB->get_record('modules', ['name' => 'resource']);

        $cm = new stdClass();
        $cm->course = $courseid;
        $cm->module = $module->id;
        $cm->instance = $resource->id;
        $cm->section = 1;
        $cm->visible = 1;
        $cm->visibleoncoursepage = 1;
        $cm->groupmode = 0;
        $cm->groupingid = 0;
        $cm->added = time();

        $cm->id = add_course_module($cm);
        $resource->cmid = $cm->id;

        course_add_cm_to_section($course, $cm->id, 1);

        $logger("Created resource '{$resource->name}'", 'success');

        return $resource;
    }

    /**
     * Ensure a forum exists in the course.
     *
     * @param int $courseid Course ID
     * @param callable $logger Logger callback
     * @return stdClass Forum record
     */
    public static function ensure_forum_exists(int $courseid, callable $logger): stdClass {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $existing = $DB->get_record('forum', ['course' => $courseid], '*', IGNORE_MULTIPLE);
        if ($existing) {
            $logger("Using existing forum (ID: $existing->id)", 'info');
            return $existing;
        }

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

        $forum = new stdClass();
        $forum->course = $courseid;
        $forum->type = 'general';
        $forum->name = 'Test Forum';
        $forum->intro = '<p>Test forum for nudge testing</p>';
        $forum->introformat = FORMAT_HTML;
        $forum->assessed = 0;
        $forum->scale = 0;
        $forum->maxbytes = 0;
        $forum->maxattachments = 1;
        $forum->forcesubscribe = 0;
        $forum->trackingtype = 1;
        $forum->rsstype = 0;
        $forum->rssarticles = 0;
        $forum->timemodified = time();
        $forum->warnafter = 0;
        $forum->blockafter = 0;
        $forum->blockperiod = 0;
        $forum->completiondiscussions = 0;
        $forum->completionreplies = 0;
        $forum->completionposts = 0;
        $forum->displaywordcount = 0;
        $forum->lockdiscussionafter = 0;
        $forum->duedate = 0;
        $forum->cutoffdate = 0;

        $forum->id = $DB->insert_record('forum', $forum);

        $module = $DB->get_record('modules', ['name' => 'forum']);

        $cm = new stdClass();
        $cm->course = $courseid;
        $cm->module = $module->id;
        $cm->instance = $forum->id;
        $cm->section = 1;
        $cm->visible = 1;
        $cm->visibleoncoursepage = 1;
        $cm->groupmode = 0;
        $cm->groupingid = 0;
        $cm->added = time();

        $cm->id = add_course_module($cm);
        $forum->cmid = $cm->id;

        course_add_cm_to_section($course, $cm->id, 1);

        $logger("Created forum 'Test Forum' (ID: $forum->id)", 'success');

        return $forum;
    }
}
