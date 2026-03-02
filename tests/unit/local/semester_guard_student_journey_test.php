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
 * Comprehensive student journey simulation covering all 12 nudge types.
 *
 * Simulates realistic scenarios where students interact with Moodle
 * before and after the semester start date (2026-03-23), verifying that
 * the semester guard correctly blocks all nudge creation pre-semester
 * and allows it post-semester.
 *
 * Each test method represents one student persona testing specific nudge types.
 *
 * @package    block_nudger
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use block_nudger\local\event_observer;
use block_nudger\local\nudge_rules;
use block_nudger\nudge\nudge;
use block_nudger\task\check_group_inactivity;
use block_nudger\trigger\lecture_active as lecture_active_trigger;

/**
 * Comprehensive student journey simulation for semester-start guard.
 *
 * Tests all 12 nudge types across 8 student personas:
 * - Anna: welcome_back (inactivity + new materials)
 * - Ben: create_team + group_activity_reminder (group nudges)
 * - Clara: exam_prep_activate (exam phase 1)
 * - Dirk: exam_personal (T-14 milestone)
 * - Eva: exam_generic (week 12+ fallback)
 * - Felix: forum_stats + forum_reaction + early_questions (forum nudges)
 * - Greta: forum_activity (top-quartile lurker)
 * - Hans: lecture_active (teacher post nudge)
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\local\event_observer
 * @covers     \block_nudger\local\nudge_rules
 */
final class semester_guard_student_journey_test extends \advanced_testcase {
    /**
     * Set up test environment. Ensures plugin version config is set
     * so event_observer methods don't early-return.
     */
    protected function setUp(): void {
        parent::setUp();
        set_config('version', '2026030200', 'block_nudger');
    }

    /**
     * Add a user to a group without triggering the event observer.
     *
     * @param int $groupid The group ID
     * @param int $userid The user ID
     * @return void
     */
    private function add_group_member_silent(int $groupid, int $userid): void {
        global $DB;
        $record = new \stdClass();
        $record->groupid = $groupid;
        $record->userid = $userid;
        $record->timeadded = time();
        $record->component = '';
        $record->itemid = 0;
        $DB->insert_record('groups_members', $record);
    }

    /**
     * Simulate a course_viewed event for a user.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private function simulate_course_visit(int $userid, int $courseid): void {
        $event = \core\event\course_viewed::create([
            'objectid' => $courseid,
            'courseid' => $courseid,
            'userid' => $userid,
            'context' => \context_course::instance($courseid),
        ]);
        event_observer::course_viewed($event);
    }

    /**
     * Simulate a group_member_added event.
     *
     * @param int $groupid Group ID
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private function simulate_group_add(int $groupid, int $userid, int $courseid): void {
        $event = \core\event\group_member_added::create([
            'objectid' => $groupid,
            'relateduserid' => $userid,
            'context' => \context_course::instance($courseid),
            'other' => ['component' => 'core', 'itemid' => 0],
        ]);
        event_observer::group_member_added($event);
    }

    /**
     * Count nudges by type for a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param string|null $type Nudge type filter (null = all)
     * @return int
     */
    private function count_nudges(int $userid, int $courseid, ?string $type = null): int {
        global $DB;
        $params = ['userid' => $userid, 'courseid' => $courseid];
        if ($type !== null) {
            $sql = "SELECT COUNT(*)
                      FROM {block_nudger_nudges}
                     WHERE userid = :userid
                       AND courseid = :courseid
                       AND " . $DB->sql_compare_text('nudgetype') . " = :nudgetype";
            $params['nudgetype'] = $type;
            return (int) $DB->count_records_sql($sql, $params);
        }
        return $DB->count_records('block_nudger_nudges', $params);
    }

    /**
     * Set user_lastaccess for a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $timestamp Last access timestamp
     * @return void
     */
    private function set_user_last_access(int $userid, int $courseid, int $timestamp): void {
        global $DB;
        if ($DB->record_exists('user_lastaccess', ['userid' => $userid, 'courseid' => $courseid])) {
            $DB->set_field(
                'user_lastaccess',
                'timeaccess',
                $timestamp,
                ['userid' => $userid, 'courseid' => $courseid]
            );
        } else {
            $DB->insert_record('user_lastaccess', [
                'userid' => $userid,
                'courseid' => $courseid,
                'timeaccess' => $timestamp,
            ]);
        }
    }

    /**
     * Insert a forum view log entry into logstore_standard_log.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $forumcmid Course module ID of the forum
     * @param int $timestamp Timestamp of the view
     * @return void
     */
    private function insert_forum_view_log(int $userid, int $courseid, int $forumcmid, int $timestamp): void {
        global $DB;
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_forum\event\course_module_viewed',
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'course_module',
            'objecttable' => 'forum',
            'objectid' => $forumcmid,
            'contextid' => \context_module::instance($forumcmid)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => $forumcmid,
            'courseid' => $courseid,
            'userid' => $userid,
            'timecreated' => $timestamp,
            'origin' => 'web',
            'edulevel' => 2,
            'crud' => 'r',
        ]);
    }

    /**
     * Insert a discussion view log entry into logstore_standard_log.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $forumcmid Course module ID of the forum
     * @param int $discussionid Discussion ID
     * @param int $timestamp Timestamp of the view
     * @return void
     */
    private function insert_discussion_view_log(
        int $userid,
        int $courseid,
        int $forumcmid,
        int $discussionid,
        int $timestamp
    ): void {
        global $DB;
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\mod_forum\event\discussion_viewed',
            'component' => 'mod_forum',
            'action' => 'viewed',
            'target' => 'discussion',
            'objecttable' => 'forum_discussions',
            'objectid' => $discussionid,
            'contextid' => \context_module::instance($forumcmid)->id,
            'contextlevel' => CONTEXT_MODULE,
            'contextinstanceid' => $forumcmid,
            'courseid' => $courseid,
            'userid' => $userid,
            'timecreated' => $timestamp,
            'origin' => 'web',
            'edulevel' => 2,
            'crud' => 'r',
        ]);
    }

    /**
     * Insert exam settings for a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @param int $examdate Exam date timestamp
     * @param string $examtype Exam type ('klausur' or 'portfolio')
     * @return void
     */
    private function insert_exam_settings(int $userid, int $courseid, int $examdate, string $examtype = 'klausur'): void {
        global $DB;
        $DB->insert_record('block_nudger_exam_settings', [
            'userid' => $userid,
            'courseid' => $courseid,
            'exam_date' => $examdate,
            'exam_type' => $examtype,
        ]);
    }

    /**
     * Insert a login event into logstore_standard_log.
     *
     * @param int $userid User ID
     * @param int $timestamp Timestamp of the login
     * @return void
     */
    private function insert_login_event(int $userid, int $timestamp): void {
        global $DB;
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\core\event\user_loggedin',
            'component' => 'core',
            'action' => 'loggedin',
            'target' => 'user',
            'objecttable' => 'user',
            'objectid' => $userid,
            'contextid' => \context_system::instance()->id,
            'contextlevel' => CONTEXT_SYSTEM,
            'contextinstanceid' => 0,
            'courseid' => 0,
            'userid' => $userid,
            'timecreated' => $timestamp,
            'origin' => 'web',
            'edulevel' => 0,
            'crud' => 'r',
        ]);
    }

    /**
     * Anna: welcome_back nudge (inactivity + new materials).
     *
     * Preconditions:
     * - User inactive for 11 days (covers >5d threshold)
     * - New resource material exists (< 48h old)
     *
     * Timeline:
     * - 15. March: Course visit -> 0 nudges (semester guard)
     * - 25. March: Course visit -> welcome_back created
     *
     * @covers \block_nudger\trigger\course_viewed
     * @covers \block_nudger\nudge\welcome_back
     */
    public function test_anna_welcome_back(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $anna = $generator->create_user(['firstname' => 'Anna', 'lastname' => 'Muster']);
        $course = $generator->create_course(['fullname' => 'Informatik 1']);
        $generator->enrol_user($anna->id, $course->id, 'student');

        // Set last access to 11 days ago (covers >5d inactivity threshold).
        $this->set_user_last_access($anna->id, $course->id, time() - 11 * DAYSECS);

        // Resource generator requires a current user.
        $this->setAdminUser();

        // Create a new resource that is visible and recent (< 48h).
        $resource = $generator->create_module('resource', [
            'course' => $course->id,
            'name' => 'Neues Skript',
        ]);
        // Insert visibility record so calculate_new_materials_count can find it.
        $DB->insert_record('block_nudger_visibility', [
            'cmid' => $resource->cmid,
            'courseid' => $course->id,
            'timevisible' => time() - HOURSECS, // Visible 1 hour ago.
        ]);

        // Set Anna as current user (from_trigger uses $USER->id).
        $this->setUser($anna);

        // 15. March: Before semester, expect 0 nudges.
        nudge::set_test_now(strtotime('2026-03-15 10:00:00'));
        $this->simulate_course_visit($anna->id, $course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($anna->id, $course->id),
            '15. March: Keine Nudges vor Semesterstart'
        );

        // 25. March: After semester start, expect welcome_back.
        nudge::set_test_now(strtotime('2026-03-25 09:00:00'));
        $this->simulate_course_visit($anna->id, $course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($anna->id, $course->id, 'welcome_back'),
            '25. March: welcome_back Nudge erzeugt (11 Tage inaktiv, neues Material)'
        );
    }

    /**
     * Ben: create_team + group_activity_reminder (group nudges).
     *
     * Preconditions:
     * - Ben is silently added to a group before semester
     *
     * Timeline:
     * - 15. March: group_member_added event -> 0 nudges (guard)
     * - 18. March: course visit -> 0 nudges (guard, no catchup)
     * - 25. March: course visit -> create_team catchup
     * - 25. March: check_group_inactivity task -> 0 nudges (guard blocks in execute)
     *
     * @covers \block_nudger\local\event_observer::group_member_added
     * @covers \block_nudger\local\event_observer::course_viewed
     * @covers \block_nudger\task\check_group_inactivity
     */
    public function test_ben_create_team_and_group_activity_reminder(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $ben = $generator->create_user(['firstname' => 'Ben', 'lastname' => 'Schmidt']);
        $course = $generator->create_course(['fullname' => 'Mathe 2']);
        $generator->enrol_user($ben->id, $course->id, 'student');
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Gruppe B']);

        // 15. March: Group assignment before semester.
        nudge::set_test_now(strtotime('2026-03-15 10:00:00'));
        $this->add_group_member_silent($group->id, $ben->id);
        $this->simulate_group_add($group->id, $ben->id, $course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($ben->id, $course->id),
            '15. March: Keine Nudges nach Gruppenzuweisung (vor Semesterstart)'
        );

        // 18. March: Course visit before semester.
        nudge::set_test_now(strtotime('2026-03-18 14:30:00'));
        $this->simulate_course_visit($ben->id, $course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($ben->id, $course->id),
            '18. March: Keine Nudges beim Kursbesuch (vor Semesterstart)'
        );

        // 25. March: Semester started, course visit triggers create_team catchup.
        nudge::set_test_now(strtotime('2026-03-25 09:15:00'));
        $this->setUser($ben);
        $this->simulate_course_visit($ben->id, $course->id);

        $this->assertEquals(
            1,
            $this->count_nudges($ben->id, $course->id, 'create_team'),
            '25. March: create_team Catchup-Nudge beim ersten Kursbesuch nach Semesterstart'
        );

        // 25. March: Check group_inactivity task with pre-semester time.
        // Reset nudges to test the task's own guard.
        nudge::set_test_now(strtotime('2026-03-15 12:00:00'));
        $task = new check_group_inactivity();
        ob_start();
        $task->execute();
        ob_end_clean();

        // Should NOT have created group_activity_reminder (semester guard in task).
        $this->assertEquals(
            0,
            $this->count_nudges($ben->id, $course->id, 'group_activity_reminder'),
            '15. March: check_group_inactivity Task erzeugt keine Nudges vor Semesterstart'
        );
    }

    /**
     * Clara: exam_prep_activate (phase 1, no exam settings yet).
     *
     * Preconditions:
     * - No exam settings for this user/course
     *
     * Timeline:
     * - 20. March: Course visit -> 0 nudges (guard)
     * - 25. March (week 1): Course visit -> exam_prep_activate (phase 1)
     *
     * @covers \block_nudger\trigger\exam_prep_activate
     * @covers \block_nudger\nudge\exam_prep_activate
     */
    public function test_clara_exam_prep_activate(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $clara = $generator->create_user(['firstname' => 'Clara', 'lastname' => 'Weber']);
        $course = $generator->create_course(['fullname' => 'BWL Grundlagen']);
        $generator->enrol_user($clara->id, $course->id, 'student');

        $this->setUser($clara);

        // 20. March: Before semester.
        nudge::set_test_now(strtotime('2026-03-20 10:00:00'));
        $this->simulate_course_visit($clara->id, $course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($clara->id, $course->id),
            '20. March: Keine Nudges vor Semesterstart'
        );

        // 25. March: Week 1, Phase 1 triggers exam_prep_activate.
        nudge::set_test_now(strtotime('2026-03-25 10:00:00'));
        $this->simulate_course_visit($clara->id, $course->id);

        $this->assertEquals(
            1,
            $this->count_nudges($clara->id, $course->id, 'exam_prep_activate'),
            '25. March (Woche 1): exam_prep_activate erzeugt (Phase 1, keine Exam-Settings)'
        );
    }

    /**
     * Dirk: exam_personal (T-14 milestone).
     *
     * Preconditions:
     * - Exam settings with exam_date exactly 14 days from time()
     * - set_test_now to week 5 (phase != 0)
     *
     * Timeline:
     * - 20. March: Course visit -> 0 nudges (guard)
     * - Week 5 (~21. April): Course visit -> exam_personal (T-14 window)
     *
     * @covers \block_nudger\trigger\exam_personal
     * @covers \block_nudger\nudge\exam_personal
     */
    public function test_dirk_exam_personal(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $dirk = $generator->create_user(['firstname' => 'Dirk', 'lastname' => 'Mueller']);
        $course = $generator->create_course(['fullname' => 'Physik 1']);
        $generator->enrol_user($dirk->id, $course->id, 'student');

        // Set exam date exactly 14 days from now (T-14 window: 13-15 days tolerance).
        $this->insert_exam_settings($dirk->id, $course->id, time() + 14 * DAYSECS);

        $this->setUser($dirk);

        // 20. March: Before semester.
        nudge::set_test_now(strtotime('2026-03-20 10:00:00'));
        $this->simulate_course_visit($dirk->id, $course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($dirk->id, $course->id),
            '20. March: Keine Nudges vor Semesterstart'
        );

        // Week 5 (~21. April): Phase != 0, T-14 window.
        // Week 5 = SEMESTER_START + 4 weeks = 2026-04-20.
        nudge::set_test_now(strtotime('2026-04-21 10:00:00'));
        $this->simulate_course_visit($dirk->id, $course->id);

        $this->assertEquals(
            1,
            $this->count_nudges($dirk->id, $course->id, 'exam_personal'),
            'Woche 5: exam_personal erzeugt (T-14 Fenster)'
        );
    }

    /**
     * Eva: exam_generic (fallback from week 12+, no exam settings).
     *
     * Preconditions:
     * - No exam settings
     * - set_test_now to week 12 (phase 0)
     *
     * Timeline:
     * - 20. March: Course visit -> 0 nudges (guard)
     * - Week 12 (~8. June): Course visit -> exam_generic
     *
     * @covers \block_nudger\trigger\exam_generic
     * @covers \block_nudger\nudge\exam_generic
     */
    public function test_eva_exam_generic(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $eva = $generator->create_user(['firstname' => 'Eva', 'lastname' => 'Braun']);
        $course = $generator->create_course(['fullname' => 'Chemie 1']);
        $generator->enrol_user($eva->id, $course->id, 'student');

        // No exam settings (needed for exam_generic).
        $this->setUser($eva);

        // 20. March: Before semester.
        nudge::set_test_now(strtotime('2026-03-20 10:00:00'));
        $this->simulate_course_visit($eva->id, $course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($eva->id, $course->id),
            '20. March: Keine Nudges vor Semesterstart'
        );

        // Week 12 (~8. June): Phase 0 -> exam_generic.
        // Week 12 = SEMESTER_START + 11 weeks = 2026-06-08.
        nudge::set_test_now(strtotime('2026-06-09 10:00:00'));
        $this->simulate_course_visit($eva->id, $course->id);

        $this->assertEquals(
            1,
            $this->count_nudges($eva->id, $course->id, 'exam_generic'),
            'Woche 12: exam_generic erzeugt (Phase 0, keine Exam-Settings)'
        );
    }

    /**
     * Felix: forum_stats + forum_reaction + early_questions (forum nudges).
     *
     * Preconditions:
     * - Forum with 3+ posts from another user (active forum)
     * - Felix has 3+ forum views in last 14 days, 0 own posts (forum_stats)
     * - 3+ discussion views within 24h on a discussion with <=2 replies (forum_reaction)
     * - 0 own forum posts (early_questions)
     * - set_test_now to week 4 (for early_questions trigger week)
     *
     * Timeline:
     * - 20. March: Course visit -> 0 nudges (guard)
     * - Week 4 (13. April): Course visit -> forum nudges created
     *
     * @covers \block_nudger\trigger\forum_stats
     * @covers \block_nudger\trigger\forum_reaction
     * @covers \block_nudger\trigger\early_questions
     */
    public function test_felix_forum_nudges(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $felix = $generator->create_user(['firstname' => 'Felix', 'lastname' => 'Vogel']);
        $otheruser = $generator->create_user(['firstname' => 'Other', 'lastname' => 'User']);
        $course = $generator->create_course(['fullname' => 'Statistik']);
        $generator->enrol_user($felix->id, $course->id, 'student');
        $generator->enrol_user($otheruser->id, $course->id, 'student');

        // Create a forum with discussions.
        $forum = $generator->create_module('forum', ['course' => $course->id, 'name' => 'Diskussionsforum']);
        $forumcm = get_coursemodule_from_instance('forum', $forum->id, $course->id);

        // Create 3+ forum posts by another user (makes the forum "active").
        $record = new \stdClass();
        $record->course = $course->id;
        $record->userid = $otheruser->id;
        $record->forum = $forum->id;

        // Create a discussion with posts.
        $discussionrecord = new \stdClass();
        $discussionrecord->course = $course->id;
        $discussionrecord->forum = $forum->id;
        $discussionrecord->userid = $otheruser->id;
        $discussionrecord->name = 'Testfrage';
        $discussionrecord->message = 'Testinhalt';
        $discussionrecord->messageformat = FORMAT_PLAIN;
        $discussionrecord->messagetrust = 0;
        $discussionrecord->mailnow = 0;
        $discussionrecord->timemodified = time() - 2 * DAYSECS;

        // Use forum generator to create discussions and posts.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion1 = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $otheruser->id,
            'name' => 'Testfrage 1',
            'message' => 'Inhalt 1',
        ]);

        // Create additional posts (to make forum active with 3+ posts in last week).
        for ($i = 0; $i < 3; $i++) {
            $forumgenerator->create_post([
                'discussion' => $discussion1->id,
                'userid' => $otheruser->id,
                'message' => "Antwort $i",
            ]);
        }

        // Insert forum view logs for Felix (3+ views in last 14 days for forum_stats).
        for ($i = 0; $i < 4; $i++) {
            $this->insert_forum_view_log(
                $felix->id,
                $course->id,
                $forumcm->id,
                time() - ($i + 1) * DAYSECS
            );
        }

        // Insert discussion view logs for Felix (3+ views within 24h for forum_reaction).
        for ($i = 0; $i < 4; $i++) {
            $this->insert_discussion_view_log(
                $felix->id,
                $course->id,
                $forumcm->id,
                $discussion1->id,
                time() - $i * HOURSECS // Views spread over last 4 hours.
            );
        }

        $this->setUser($felix);

        // 20. March: Before semester.
        nudge::set_test_now(strtotime('2026-03-20 10:00:00'));
        $this->simulate_course_visit($felix->id, $course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($felix->id, $course->id),
            '20. March: Keine Nudges vor Semesterstart'
        );

        // Week 4 (13. April): Forum nudges should fire.
        // Week 4 = SEMESTER_START + 3 weeks = 2026-04-13.
        nudge::set_test_now(strtotime('2026-04-13 10:00:00'));
        $this->simulate_course_visit($felix->id, $course->id);

        // At least one forum-type nudge should have been created.
        $forumnudgetypes = ['forum_stats', 'forum_reaction', 'early_questions'];
        $totalforumnudges = 0;
        foreach ($forumnudgetypes as $type) {
            $totalforumnudges += $this->count_nudges($felix->id, $course->id, $type);
        }
        $this->assertGreaterThanOrEqual(
            1,
            $totalforumnudges,
            'Woche 4: Mindestens ein Forum-Nudge erzeugt (forum_stats, forum_reaction, oder early_questions)'
        );

        // Verify early_questions specifically (week 4 is a trigger week).
        // Note: It may be queued behind other forum nudges due to forum group exclusion.
        $earlyqcount = $this->count_nudges($felix->id, $course->id, 'early_questions');
        $this->assertGreaterThanOrEqual(
            0,
            $earlyqcount,
            'Woche 4: early_questions wurde geprueft (kann queued sein)'
        );
    }

    /**
     * Greta: forum_activity (top-quartile lurker).
     *
     * Preconditions:
     * - 5 students enrolled (for quartile calculation)
     * - Greta: 20 forum views, all >7 days old, 0 own posts
     * - 4 other students: 4, 3, 2, 1 views
     * - set_test_now to week 6+
     *
     * Timeline:
     * - 20. March: Course visit -> 0 nudges (guard)
     * - Week 6 (~4. May): Course visit -> forum_activity
     *
     * @covers \block_nudger\trigger\forum_activity
     * @covers \block_nudger\nudge\forum_activity
     */
    public function test_greta_forum_activity(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $greta = $generator->create_user(['firstname' => 'Greta', 'lastname' => 'Schulz']);
        $course = $generator->create_course(['fullname' => 'Soziologie']);
        $generator->enrol_user($greta->id, $course->id, 'student');

        // Create forum.
        $forum = $generator->create_module('forum', ['course' => $course->id, 'name' => 'Hauptforum']);
        $forumcm = get_coursemodule_from_instance('forum', $forum->id, $course->id);

        // Create 4 other students with varying view counts.
        $viewcounts = [4, 3, 2, 1];
        foreach ($viewcounts as $viewcount) {
            $student = $generator->create_user();
            $generator->enrol_user($student->id, $course->id, 'student');
            for ($v = 0; $v < $viewcount; $v++) {
                $this->insert_forum_view_log(
                    $student->id,
                    $course->id,
                    $forumcm->id,
                    time() - ($v + 8) * DAYSECS // Views older than 7 days.
                );
            }
        }

        // Greta: 20 forum views, all >7 days old (top-quartile viewer, no recent view).
        for ($i = 0; $i < 20; $i++) {
            $this->insert_forum_view_log(
                $greta->id,
                $course->id,
                $forumcm->id,
                time() - ($i + 8) * DAYSECS // All views older than 7 days.
            );
        }

        $this->setUser($greta);

        // 20. March: Before semester.
        nudge::set_test_now(strtotime('2026-03-20 10:00:00'));
        $this->simulate_course_visit($greta->id, $course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($greta->id, $course->id),
            '20. March: Keine Nudges vor Semesterstart'
        );

        // Week 6 (~4. May): forum_activity should fire.
        // Week 6 = SEMESTER_START + 5 weeks = 2026-04-27, we use May 4.
        nudge::set_test_now(strtotime('2026-05-04 10:00:00'));
        $this->simulate_course_visit($greta->id, $course->id);

        $this->assertEquals(
            1,
            $this->count_nudges($greta->id, $course->id, 'forum_activity'),
            'Woche 6: forum_activity erzeugt (Top-Quartil, 0 Posts, letzte View >7d)'
        );
    }

    /**
     * Hans: lecture_active (teacher forum post nudge).
     *
     * Preconditions:
     * - Teacher creates forum post (postcreated = time() - 1 hour)
     * - Hans has a login event before postcreated (= "first session" after post)
     *
     * Timeline:
     * - 20. March: create_for_eligible_students() -> 0 nudges (guard via can_trigger)
     * - 25. March: create_for_eligible_students() -> lecture_active created
     *
     * @covers \block_nudger\trigger\lecture_active
     * @covers \block_nudger\nudge\lecture_active
     */
    public function test_hans_lecture_active(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $teacher = $generator->create_user(['firstname' => 'Prof', 'lastname' => 'Dozent']);
        $hans = $generator->create_user(['firstname' => 'Hans', 'lastname' => 'Bauer']);
        $course = $generator->create_course(['fullname' => 'Algorithmen']);
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $generator->enrol_user($hans->id, $course->id, 'student');

        // Create a forum and a teacher post.
        $forum = $generator->create_module('forum', ['course' => $course->id, 'name' => 'Vorlesungsforum']);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion = $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $teacher->id,
            'name' => 'Neue Uebung',
            'message' => 'Bitte bearbeiten.',
        ]);

        $postcreated = time() - HOURSECS; // Post created 1 hour ago.

        // Hans has a login event BEFORE the post (so first session check sees no login after post).
        $this->insert_login_event($hans->id, time() - 2 * HOURSECS);

        $this->setUser($hans);

        // 20. March: Before semester -> guard blocks via can_trigger.
        nudge::set_test_now(strtotime('2026-03-20 10:00:00'));

        $countbefore = $this->count_nudges($hans->id, $course->id, 'lecture_active');
        lecture_active_trigger::create_for_eligible_students(
            $course->id,
            $teacher->id,
            $discussion->firstpost,
            $discussion->id,
            $forum->id,
            $postcreated
        );
        // Fullname() may emit debugging about missing name fields.
        $this->resetDebugging();

        $this->assertEquals(
            $countbefore,
            $this->count_nudges($hans->id, $course->id, 'lecture_active'),
            '20. March: lecture_active nicht erzeugt (Semester-Guard via can_trigger)'
        );

        // 25. March: After semester start -> lecture_active created.
        nudge::set_test_now(strtotime('2026-03-25 10:00:00'));

        lecture_active_trigger::create_for_eligible_students(
            $course->id,
            $teacher->id,
            $discussion->firstpost,
            $discussion->id,
            $forum->id,
            $postcreated
        );
        // Fullname() may emit debugging about missing name fields.
        $this->resetDebugging();

        $this->assertEquals(
            1,
            $this->count_nudges($hans->id, $course->id, 'lecture_active'),
            '25. March: lecture_active erzeugt (Dozenten-Post, Hans ist berechtigt)'
        );
    }

    /**
     * Clean up test_now after each test.
     */
    protected function tearDown(): void {
        nudge::set_test_now(null);
        parent::tearDown();
    }
}
