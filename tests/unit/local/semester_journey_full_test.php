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
 * Full 15-week semester journey test with four personas (Lisa, Max, Sophie, Kai).
 *
 * Simulates a realistic end-to-end semester for four different student types,
 * verifying nudge creation across all 15 weeks. Lisa is a typical student
 * who visits regularly, while Max is a lazy student who rarely shows up.
 * Sophie is an engaged student who hits a mid-semester slump (testing next_steps,
 * portfolio exam type, and Phase 2b). Kai is a late enrollee who panics (testing
 * queue mechanics, mid-semester group join, and welcome_back/next_steps exclusion).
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
 * Full 15-week semester journey test with four student personas.
 *
 * Lisa (typical): ~11 nudges over 15 weeks.
 * Max (lazy): ~7 nudges over 15 weeks.
 * Sophie (engaged with slump): ~7 nudges over 15 weeks.
 * Kai (late/overwhelmed): ~8 nudges over 15 weeks.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\local\event_observer
 * @covers     \block_nudger\local\nudge_rules
 */
final class semester_journey_full_test extends \advanced_testcase {
    /** @var \stdClass Course used throughout tests. */
    private \stdClass $course;

    /** @var \stdClass Forum activity in the course. */
    private \stdClass $forum;

    /** @var \stdClass Forum course module record. */
    private \stdClass $forumcm;

    /** @var \stdClass A forum discussion for view tracking. */
    private \stdClass $discussion;

    /** @var \stdClass Group for team nudges. */
    private \stdClass $group;

    /** @var \stdClass Teacher user for lecture_active. */
    private \stdClass $teacher;

    /** @var \stdClass Other student for forum activity. */
    private \stdClass $otherstudent;

    /**
     * Set up shared test environment: course, forum, group, teacher, other student.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        set_config('version', '2026030200', 'block_nudger');

        $generator = $this->getDataGenerator();

        // Course.
        $this->course = $generator->create_course(['fullname' => 'Informatik 1']);

        // Teacher.
        $this->teacher = $generator->create_user(['firstname' => 'Prof', 'lastname' => 'Dozent']);
        $generator->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');

        // Other student (makes forum "active" with posts).
        $this->otherstudent = $generator->create_user(['firstname' => 'Other', 'lastname' => 'Student']);
        $generator->enrol_user($this->otherstudent->id, $this->course->id, 'student');

        // Forum with discussions and posts from other student.
        $this->forum = $generator->create_module('forum', [
            'course' => $this->course->id,
            'name' => 'Diskussionsforum',
        ]);
        $this->forumcm = get_coursemodule_from_instance('forum', $this->forum->id, $this->course->id);

        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $this->discussion = $forumgenerator->create_discussion([
            'course' => $this->course->id,
            'forum' => $this->forum->id,
            'userid' => $this->otherstudent->id,
            'name' => 'Testfrage 1',
            'message' => 'Inhalt 1',
        ]);

        // Create 4 posts (makes forum "active" with 3+ posts in last 7 days).
        for ($i = 0; $i < 4; $i++) {
            $forumgenerator->create_post([
                'discussion' => $this->discussion->id,
                'userid' => $this->otherstudent->id,
                'message' => "Antwort $i",
            ]);
        }

        // Group.
        $this->group = $generator->create_group([
            'courseid' => $this->course->id,
            'name' => 'Projektgruppe A',
        ]);
    }

    /**
     * Lisa: Typical student — 15-week semester journey.
     *
     * Expected nudges:
     * - Week 1: create_team (catchup) + exam_prep_activate (Phase 1)
     * - Week 3: welcome_back (6 days inactiv + new material)
     * - Week 4: early_questions (week 4 trigger, 0 posts)
     * - Week 6: forum_activity (top-quartile views, 0 posts, >7d)
     * - Week 7: exam_prep_activate (Phase 2a, no exam settings)
     * - Week 9: early_questions (week 9 trigger, 0 posts) + exam_personal T-14
     * - Week 11: forum_reaction (3x discussion view in 24h) + exam_personal T-3
     * - Week 14: lecture_active (teacher post)
     *
     * @covers \block_nudger\trigger\course_viewed
     * @covers \block_nudger\trigger\exam_prep_activate
     * @covers \block_nudger\trigger\early_questions
     * @covers \block_nudger\trigger\forum_activity
     * @covers \block_nudger\trigger\forum_reaction
     * @covers \block_nudger\trigger\exam_personal
     * @covers \block_nudger\trigger\lecture_active
     */
    public function test_lisa_typical_semester(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $lisa = $generator->create_user(['firstname' => 'Lisa', 'lastname' => 'Muster']);
        $generator->enrol_user($lisa->id, $this->course->id, 'student');

        // Add Lisa to group silently (before semester).
        $this->add_group_member_silent($this->group->id, $lisa->id);

        // Create 4 other students for forum_activity quartile calculation.
        $viewcounts = [4, 3, 2, 1];
        foreach ($viewcounts as $vc) {
            $s = $generator->create_user();
            $generator->enrol_user($s->id, $this->course->id, 'student');
            for ($v = 0; $v < $vc; $v++) {
                $this->insert_forum_view_log(
                    $s->id,
                    $this->course->id,
                    $this->forumcm->id,
                    time() - ($v + 8) * DAYSECS
                );
            }
        }

        $this->setUser($lisa);

        // Week 0: Before semester (15. March). Guard blocks everything.
        $this->simulate_week(0);
        $this->simulate_course_visit($lisa->id, $this->course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($lisa->id, $this->course->id),
            'Week 0: No nudges before semester start'
        );

        // Week 1: Semester start (23. March). Create_team + exam_prep_activate.
        $this->simulate_week(1);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($lisa->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($lisa->id, $this->course->id, 'create_team'),
            'Week 1: create_team catchup nudge created'
        );
        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($lisa->id, $this->course->id, 'exam_prep_activate'),
            'Week 1: exam_prep_activate Phase 1 created (no exam settings)'
        );

        // Dismiss all to reset for next week.
        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 2: Lisa active, no new nudges expected.
        $this->simulate_week(2);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($lisa->id, $this->course->id);

        // Exam_prep_activate may trigger again (snooze 7d expired since we dismissed).
        // No welcome_back expected (only 2 days inactive).
        $this->assertEquals(
            0,
            $this->count_nudges($lisa->id, $this->course->id, 'welcome_back'),
            'Week 2: No welcome_back (only 2 days inactive)'
        );

        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 3: Lisa was inactive 6 days + new material. Welcome_back expected.
        $this->simulate_week(3);

        // Set last access to 6 days ago (>5d threshold).
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 6 * DAYSECS);

        // Create new resource material (< 48h old).
        $this->setAdminUser();
        $resource = $generator->create_module('resource', [
            'course' => $this->course->id,
            'name' => 'Neues Skript Woche 3',
        ]);
        $DB->insert_record('block_nudger_visibility', [
            'cmid' => $resource->cmid,
            'courseid' => $this->course->id,
            'timevisible' => time() - HOURSECS,
        ]);
        $this->setUser($lisa);

        $this->simulate_course_visit($lisa->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($lisa->id, $this->course->id, 'welcome_back'),
            'Week 3: welcome_back created (6 days inactive + new material)'
        );

        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 4: Early_questions (week 4 trigger, 0 forum posts).
        $this->simulate_week(4);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($lisa->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($lisa->id, $this->course->id, 'early_questions'),
            'Week 4: early_questions created (week 4 trigger, 0 forum posts)'
        );

        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 5: Regular visit, no special triggers.
        $this->simulate_week(5);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($lisa->id, $this->course->id);
        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 6: Forum_activity (top-quartile views, 0 posts, last view >7d).
        $this->simulate_week(6);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);

        // Lisa has 20 forum views, all > 7 days old (top-quartile viewer).
        for ($i = 0; $i < 20; $i++) {
            $this->insert_forum_view_log(
                $lisa->id,
                $this->course->id,
                $this->forumcm->id,
                time() - ($i + 8) * DAYSECS
            );
        }

        $this->simulate_course_visit($lisa->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($lisa->id, $this->course->id, 'forum_activity'),
            'Week 6: forum_activity created (top-quartile, 0 posts, last view >7d)'
        );

        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 7: Exam_prep_activate Phase 2a (weeks 7-9, no exam settings).
        $this->simulate_week(7);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($lisa->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($lisa->id, $this->course->id, 'exam_prep_activate'),
            'Week 7: exam_prep_activate Phase 2a created (no exam settings)'
        );

        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 8: Lisa enters exam date (7. Juli 2026).
        $this->simulate_week(8);
        $examdate = strtotime('2026-07-07');
        $this->insert_exam_settings($lisa->id, $this->course->id, $examdate);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($lisa->id, $this->course->id);

        // Exam_prep_activate should NOT trigger anymore (exam settings now exist).
        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 9: Early_questions round 2 + exam_personal T-14.
        $this->simulate_week(9);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);

        // Set exam_date so T-14 window hits (13-15 days from now).
        $DB->set_field('block_nudger_exam_settings', 'exam_date', time() + 14 * DAYSECS, [
            'userid' => $lisa->id,
            'courseid' => $this->course->id,
        ]);

        $this->simulate_course_visit($lisa->id, $this->course->id);

        $earlyqcount = $this->count_nudges($lisa->id, $this->course->id, 'early_questions');
        $this->assertGreaterThanOrEqual(
            2,
            $earlyqcount,
            'Week 9: early_questions round 2 created (week 9 trigger, 0 posts)'
        );

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($lisa->id, $this->course->id, 'exam_personal'),
            'Week 9: exam_personal T-14 created (exam in ~14 days, phase 2a)'
        );

        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 10: Lisa posts in forum for the first time.
        $this->simulate_week(10);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);
        $this->insert_forum_post($lisa->id, $this->forum->id, $this->discussion->id);
        $this->simulate_course_visit($lisa->id, $this->course->id);
        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 11: Forum_reaction (3x discussion view in 24h, <=2 replies).
        $this->simulate_week(11);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);

        // Create a new discussion with <=2 replies for forum_reaction.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $discussion2 = $forumgenerator->create_discussion([
            'course' => $this->course->id,
            'forum' => $this->forum->id,
            'userid' => $this->otherstudent->id,
            'name' => 'Neue Frage',
            'message' => 'Brauche Hilfe',
        ]);
        // Add 1 reply (<=2 replies threshold met).
        $forumgenerator->create_post([
            'discussion' => $discussion2->id,
            'userid' => $this->otherstudent->id,
            'message' => 'Eine Antwort',
        ]);

        // Lisa views this discussion 3+ times within 24h.
        for ($i = 0; $i < 4; $i++) {
            $this->insert_discussion_view_log(
                $lisa->id,
                $this->course->id,
                $this->forumcm->id,
                $discussion2->id,
                time() - $i * HOURSECS
            );
        }

        $this->simulate_course_visit($lisa->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($lisa->id, $this->course->id, 'forum_reaction'),
            'Week 11: forum_reaction created (3x discussion view in 24h, <=2 replies)'
        );

        // Also test exam_personal T-3 in week 11 (phase 2b, still active).
        // Set exam_date so T-3 window hits (2-4 days from now).
        $DB->set_field('block_nudger_exam_settings', 'exam_date', time() + 3 * DAYSECS, [
            'userid' => $lisa->id,
            'courseid' => $this->course->id,
        ]);

        $this->simulate_course_visit($lisa->id, $this->course->id);

        $exampersonalcount = $this->count_nudges($lisa->id, $this->course->id, 'exam_personal');
        $this->assertGreaterThanOrEqual(
            2,
            $exampersonalcount,
            'Week 11: exam_personal T-3 created (2nd milestone, exam in ~3 days)'
        );

        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Week 12: Lecture_active (teacher posts in forum).
        // Note: exam_personal requires phase != 0 (weeks 1-11). Tested
        // earlier at weeks 9 and 11 where the phase is still active.
        $this->simulate_week(12);
        $this->set_user_last_access($lisa->id, $this->course->id, time() - 2 * DAYSECS);

        // Lisa has a login event (within 48h to be eligible).
        $this->insert_login_event($lisa->id, time() - 2 * HOURSECS);

        $postcreated = time() - HOURSECS;

        // Teacher creates a forum discussion.
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $teacherdiscussion = $forumgenerator->create_discussion([
            'course' => $this->course->id,
            'forum' => $this->forum->id,
            'userid' => $this->teacher->id,
            'name' => 'Wichtige Ankuendigung',
            'message' => 'Bitte lesen.',
        ]);

        lecture_active_trigger::create_for_eligible_students(
            $this->course->id,
            $this->teacher->id,
            $teacherdiscussion->firstpost,
            $teacherdiscussion->id,
            $this->forum->id,
            $postcreated
        );
        $this->resetDebugging();

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($lisa->id, $this->course->id, 'lecture_active'),
            'Week 12: lecture_active created (teacher post, Lisa logged in)'
        );

        $this->dismiss_all_nudges($lisa->id, $this->course->id);

        // Final summary: Lisa should have received nudges across her journey.
        $totalnudges = $this->count_nudges($lisa->id, $this->course->id);
        $this->assertGreaterThanOrEqual(
            8,
            $totalnudges,
            'Lisa received at least 8 nudges across 15-week semester'
        );
    }

    /**
     * Max: Lazy student — 15-week semester journey.
     *
     * Expected nudges:
     * - Week 2: create_team (catchup) + exam_prep_activate (Phase 1)
     * - Week 5: welcome_back (21+ days inactive + new material)
     * - Week 7: welcome_back or next_steps (14+ days inactive)
     * - Week 8: group_activity_reminder (scheduled task, group >7d inactive)
     * - Week 10: forum_stats (3+ views without post)
     * - Week 12: exam_generic (fallback, no exam settings)
     *
     * @covers \block_nudger\trigger\course_viewed
     * @covers \block_nudger\trigger\exam_prep_activate
     * @covers \block_nudger\trigger\exam_generic
     * @covers \block_nudger\trigger\forum_stats
     * @covers \block_nudger\task\check_group_inactivity
     */
    public function test_max_lazy_semester(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $max = $generator->create_user(['firstname' => 'Max', 'lastname' => 'Faul']);
        $generator->enrol_user($max->id, $this->course->id, 'student');

        // Add Max to group silently (before semester).
        $this->add_group_member_silent($this->group->id, $max->id);

        $this->setUser($max);

        // Week 0: Before semester. Guard blocks everything.
        $this->simulate_week(0);
        $this->simulate_course_visit($max->id, $this->course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($max->id, $this->course->id),
            'Week 0: No nudges before semester start'
        );

        // Week 1: Max doesn't come.

        // Week 2: Max visits for the first time. Create_team + exam_prep_activate.
        $this->simulate_week(2);
        $this->set_user_last_access($max->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($max->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($max->id, $this->course->id, 'create_team'),
            'Week 2: create_team catchup nudge created'
        );
        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($max->id, $this->course->id, 'exam_prep_activate'),
            'Week 2: exam_prep_activate Phase 1 created'
        );

        $this->dismiss_all_nudges($max->id, $this->course->id);

        // Weeks 3-4: Max doesn't come.

        // Week 5: Max returns after long absence (21+ days). Welcome_back expected.
        $this->simulate_week(5);

        // Set last access to 21 days ago (>> 5d threshold).
        $this->set_user_last_access($max->id, $this->course->id, time() - 21 * DAYSECS);

        // Create new material for welcome_back.
        $this->setAdminUser();
        $resource = $generator->create_module('resource', [
            'course' => $this->course->id,
            'name' => 'Neues Skript Woche 5',
        ]);
        $DB->insert_record('block_nudger_visibility', [
            'cmid' => $resource->cmid,
            'courseid' => $this->course->id,
            'timevisible' => time() - HOURSECS,
        ]);
        $this->setUser($max);

        $this->simulate_course_visit($max->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($max->id, $this->course->id, 'welcome_back'),
            'Week 5: welcome_back created (21 days inactive + new material)'
        );

        $this->dismiss_all_nudges($max->id, $this->course->id);

        // Week 6: Max doesn't come.

        // Week 7: Max returns after 14+ days. Welcome_back again or next_steps.
        $this->simulate_week(7);
        $this->set_user_last_access($max->id, $this->course->id, time() - 14 * DAYSECS);

        // Create new material.
        $this->setAdminUser();
        $resource2 = $generator->create_module('resource', [
            'course' => $this->course->id,
            'name' => 'Neues Skript Woche 7',
        ]);
        $DB->insert_record('block_nudger_visibility', [
            'cmid' => $resource2->cmid,
            'courseid' => $this->course->id,
            'timevisible' => time() - HOURSECS,
        ]);
        $this->setUser($max);

        $this->simulate_course_visit($max->id, $this->course->id);

        // Either welcome_back or next_steps should fire (inactivity group).
        $inactivitynudges = $this->count_nudges($max->id, $this->course->id, 'welcome_back')
            + $this->count_nudges($max->id, $this->course->id, 'next_steps');
        $this->assertGreaterThanOrEqual(
            2,
            $inactivitynudges,
            'Week 7: welcome_back or next_steps created (14+ days inactive)'
        );

        $this->dismiss_all_nudges($max->id, $this->course->id);

        // Week 8: Group inactive, scheduled task fires. Group_activity_reminder expected.
        $this->simulate_week(8);

        // Simulate group inactivity: no activity in logstore for 8+ days.
        // The group has no forum posts or module creations from members.
        $this->run_group_inactivity_task();

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($max->id, $this->course->id, 'group_activity_reminder'),
            'Week 8: group_activity_reminder created (group >7d inactive)'
        );

        $this->dismiss_all_nudges($max->id, $this->course->id);

        // Week 9: Max doesn't come.

        // Week 10: Max views forums but never posts. Forum_stats expected.
        $this->simulate_week(10);
        $this->set_user_last_access($max->id, $this->course->id, time() - 2 * DAYSECS);

        // Insert 4 forum views in last 14 days (>= 3 required).
        for ($i = 0; $i < 4; $i++) {
            $this->insert_forum_view_log(
                $max->id,
                $this->course->id,
                $this->forumcm->id,
                time() - ($i + 1) * DAYSECS
            );
        }

        $this->simulate_course_visit($max->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($max->id, $this->course->id, 'forum_stats'),
            'Week 10: forum_stats created (3+ views without post in active forum)'
        );

        $this->dismiss_all_nudges($max->id, $this->course->id);

        // Week 11: Max doesn't come.

        // Week 12: Exam_generic fallback (no exam settings, week 12+).
        $this->simulate_week(12);
        $this->set_user_last_access($max->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($max->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($max->id, $this->course->id, 'exam_generic'),
            'Week 12: exam_generic created (no exam settings, week 12+ fallback)'
        );

        $this->dismiss_all_nudges($max->id, $this->course->id);

        // Weeks 13-15: Max comes occasionally but no new specific triggers expected.
        $this->simulate_week(15);
        $this->set_user_last_access($max->id, $this->course->id, time() - 3 * DAYSECS);
        $this->simulate_course_visit($max->id, $this->course->id);

        // No exam_personal (no exam settings).
        $this->assertEquals(
            0,
            $this->count_nudges($max->id, $this->course->id, 'exam_personal'),
            'Week 15: No exam_personal (Max has no exam settings)'
        );

        // Final summary: Max should have received nudges across his journey.
        $totalnudges = $this->count_nudges($max->id, $this->course->id);
        $this->assertGreaterThanOrEqual(
            6,
            $totalnudges,
            'Max received at least 6 nudges across 15-week semester'
        );
    }

    /**
     * Sophie: Engaged student with a mid-semester slump — 15-week journey.
     *
     * Tests coverage gaps:
     * - next_steps (first journey test): Week 9, >10d inactivity + assignment deadline
     * - Portfolio exam type: Week 10b, exam_settings with exam_type='portfolio'
     * - Phase 2b (weeks 10-11): Week 10a, exam_prep_activate daily trigger
     * - Back-to-back exam_personal milestones: Week 10b (T-14) then Week 11 (T-3)
     *
     * Expected nudges:
     * - Week 1: create_team (catchup) + exam_prep_activate (Phase 1)
     * - Week 4: early_questions (week 4, 0 posts)
     * - Week 9: next_steps (11d inactive + assignment deadline, no new material)
     * - Week 10a: exam_prep_activate (Phase 2b, no exam settings)
     * - Week 10b: exam_personal T-14 (portfolio exam)
     * - Week 11: exam_personal T-3 (back-to-back milestone)
     *
     * @covers \block_nudger\trigger\course_viewed
     * @covers \block_nudger\trigger\exam_prep_activate
     * @covers \block_nudger\trigger\exam_personal
     * @covers \block_nudger\trigger\early_questions
     * @covers \block_nudger\trigger\old_login_next_steps
     */
    public function test_sophie_engaged_with_slump(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $sophie = $generator->create_user(['firstname' => 'Sophie', 'lastname' => 'Fleissig']);
        $generator->enrol_user($sophie->id, $this->course->id, 'student');

        // Add Sophie to group silently (before semester).
        $this->add_group_member_silent($this->group->id, $sophie->id);

        $this->setUser($sophie);

        // Week 0: Before semester. Guard blocks everything.
        $this->simulate_week(0);
        $this->simulate_course_visit($sophie->id, $this->course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($sophie->id, $this->course->id),
            'Week 0: No nudges before semester start'
        );

        // Week 1: Semester start. Create_team + exam_prep_activate.
        $this->simulate_week(1);
        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($sophie->id, $this->course->id, 'create_team'),
            'Week 1: create_team catchup nudge created'
        );
        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($sophie->id, $this->course->id, 'exam_prep_activate'),
            'Week 1: exam_prep_activate Phase 1 created'
        );

        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        // Weeks 2-3: Regular visits, no special triggers.
        $this->simulate_week(2);
        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);
        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        $this->simulate_week(3);
        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);
        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        // Week 4: early_questions (week 4, 0 forum posts).
        $this->simulate_week(4);
        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($sophie->id, $this->course->id, 'early_questions'),
            'Week 4: early_questions created (week 4 trigger, 0 forum posts)'
        );

        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        // Weeks 5-6: Regular visits, dismiss all.
        $this->simulate_week(5);
        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);
        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        $this->simulate_week(6);
        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);
        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        // Weeks 7-8: Sophie is ABSENT (job + parallel course project).

        // Week 9: Return after 11 days of inactivity.
        // next_steps requires: >10d inactive + assignment deadline within 7d + NO new material.
        // welcome_back requires new material — we intentionally DON'T create any so next_steps fires.
        $this->simulate_week(9);
        $this->set_user_last_access($sophie->id, $this->course->id, time() - 11 * DAYSECS);

        // Create an assignment with deadline in 5 days (needed for next_steps).
        $this->setAdminUser();
        $generator->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'Hausaufgabe Woche 9',
            'duedate' => time() + 5 * DAYSECS,
        ]);
        $this->setUser($sophie);

        $this->simulate_course_visit($sophie->id, $this->course->id);

        // Next_steps should fire (>10d inactive + assignment deadline, no new material for welcome_back).
        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($sophie->id, $this->course->id, 'next_steps'),
            'Week 9: next_steps created (11d inactive + assignment deadline, no new material)'
        );

        // Welcome_back should NOT have fired (no new material).
        $this->assertEquals(
            0,
            $this->count_nudges($sophie->id, $this->course->id, 'welcome_back'),
            'Week 9: No welcome_back (no new material available)'
        );

        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        // Week 10a: exam_prep_activate Phase 2b (weeks 10-11, no exam settings yet).
        $this->simulate_week(10);
        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            2,
            $this->count_nudges($sophie->id, $this->course->id, 'exam_prep_activate'),
            'Week 10a: exam_prep_activate Phase 2b created (no exam settings, weeks 10-11)'
        );

        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        // Week 10b: Sophie enters exam settings with portfolio type.
        // exam_personal T-14 should fire (14 days until exam).
        $this->insert_exam_settings($sophie->id, $this->course->id, time() + 14 * DAYSECS, 'portfolio');

        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($sophie->id, $this->course->id, 'exam_personal'),
            'Week 10b: exam_personal T-14 created (portfolio exam, 14 days left)'
        );

        // Verify portfolio exam type is stored.
        $examsettings = $DB->get_record('block_nudger_exam_settings', [
            'userid' => $sophie->id,
            'courseid' => $this->course->id,
        ]);
        $this->assertEquals(
            'portfolio',
            $examsettings->exam_type,
            'Week 10b: Portfolio exam type correctly stored'
        );

        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        // Week 11: exam_personal T-3 (back-to-back milestone).
        $this->simulate_week(11);

        // Update exam_date so T-3 window hits (2-4 days from now).
        $DB->set_field('block_nudger_exam_settings', 'exam_date', time() + 3 * DAYSECS, [
            'userid' => $sophie->id,
            'courseid' => $this->course->id,
        ]);

        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);

        $exampersonalcount = $this->count_nudges($sophie->id, $this->course->id, 'exam_personal');
        $this->assertGreaterThanOrEqual(
            2,
            $exampersonalcount,
            'Week 11: exam_personal T-3 created (back-to-back milestone, exam in ~3 days)'
        );

        $this->dismiss_all_nudges($sophie->id, $this->course->id);

        // Week 12: No exam_prep_activate (Sophie has settings now), no exam_generic (has settings).
        $this->simulate_week(12);
        $this->set_user_last_access($sophie->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($sophie->id, $this->course->id);

        $this->assertEquals(
            0,
            $this->count_nudges($sophie->id, $this->course->id, 'exam_generic'),
            'Week 12: No exam_generic (Sophie has exam settings)'
        );

        // Final summary.
        $totalnudges = $this->count_nudges($sophie->id, $this->course->id);
        $this->assertGreaterThanOrEqual(
            6,
            $totalnudges,
            'Sophie received at least 6 nudges across her semester journey'
        );
    }

    /**
     * Kai: Late-enrolling, overwhelmed student — 15-week journey.
     *
     * Tests coverage gaps:
     * - Mid-semester group join via event: Week 5, group_member_added event
     * - Queue mechanics (max 2 active, overflow to queue): Week 10
     * - welcome_back blocks next_steps: Week 10, both conditions met
     * - group_activity_reminder in different context: Week 8
     *
     * Expected nudges:
     * - Week 3: exam_prep_activate (Phase 1)
     * - Week 4: early_questions (week 4, 0 posts)
     * - Week 5: create_team (live group_member_added event)
     * - Week 8: group_activity_reminder (scheduled task, group >7d inactive)
     * - Week 10: welcome_back (active) + exam_prep_activate Phase 2b (active) + forum_stats (queued)
     * - Week 12: exam_generic (fallback, no exam settings)
     *
     * @covers \block_nudger\trigger\course_viewed
     * @covers \block_nudger\trigger\exam_prep_activate
     * @covers \block_nudger\trigger\exam_generic
     * @covers \block_nudger\trigger\forum_stats
     * @covers \block_nudger\trigger\early_questions
     * @covers \block_nudger\local\event_observer::group_member_added
     * @covers \block_nudger\task\check_group_inactivity
     */
    public function test_kai_late_overwhelmed(): void {
        global $DB;

        $generator = $this->getDataGenerator();

        // Kai is NOT enrolled yet (late enrollment in week 3).

        // Weeks 0-2: Kai is not enrolled. Nothing happens.

        // Week 3: Kai enrolls and visits for the first time.
        $this->simulate_week(3);
        $kai = $generator->create_user(['firstname' => 'Kai', 'lastname' => 'Spaet']);
        $generator->enrol_user($kai->id, $this->course->id, 'student');
        $this->setUser($kai);

        $this->set_user_last_access($kai->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($kai->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($kai->id, $this->course->id, 'exam_prep_activate'),
            'Week 3: exam_prep_activate Phase 1 created (late enrollment)'
        );

        $this->dismiss_all_nudges($kai->id, $this->course->id);

        // Week 4: early_questions (week 4, 0 forum posts).
        $this->simulate_week(4);
        $this->set_user_last_access($kai->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($kai->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($kai->id, $this->course->id, 'early_questions'),
            'Week 4: early_questions created (week 4 trigger, 0 forum posts)'
        );

        $this->dismiss_all_nudges($kai->id, $this->course->id);

        // Week 5: Mid-semester group join via event (NOT silent).
        $this->simulate_week(5);

        // Create a new group for Kai.
        $kaigroup = $generator->create_group([
            'courseid' => $this->course->id,
            'name' => 'Projektgruppe B',
        ]);

        // Trigger group_member_added event directly (as the API would).
        groups_add_member($kaigroup->id, $kai->id);
        $this->resetDebugging();

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($kai->id, $this->course->id, 'create_team'),
            'Week 5: create_team created (mid-semester group join via event)'
        );

        $this->dismiss_all_nudges($kai->id, $this->course->id);

        // Week 6: Short visit.
        $this->simulate_week(6);
        $this->set_user_last_access($kai->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($kai->id, $this->course->id);
        $this->dismiss_all_nudges($kai->id, $this->course->id);

        // Weeks 7-9: Kai DISAPPEARS.

        // Week 8: Scheduled task runs — group_activity_reminder for Kai's group.
        $this->simulate_week(8);

        // Ensure no activity logs exist for the group in the last 7+ days.
        $this->run_group_inactivity_task();

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($kai->id, $this->course->id, 'group_activity_reminder'),
            'Week 8: group_activity_reminder created (group >7d inactive)'
        );

        $this->dismiss_all_nudges($kai->id, $this->course->id);

        // Week 10: PANIC RETURN after 28 days.
        // Multiple triggers fire simultaneously — tests queue mechanics.
        $this->simulate_week(10);

        // Set 28 days of inactivity (>> 10d threshold for next_steps, >> 5d for welcome_back).
        $this->set_user_last_access($kai->id, $this->course->id, time() - 28 * DAYSECS);

        // Create new material (makes welcome_back eligible AND blocks next_steps).
        $this->setAdminUser();
        $resource = $generator->create_module('resource', [
            'course' => $this->course->id,
            'name' => 'Neues Skript Woche 10',
        ]);
        $DB->insert_record('block_nudger_visibility', [
            'cmid' => $resource->cmid,
            'courseid' => $this->course->id,
            'timevisible' => time() - HOURSECS,
        ]);

        // Create assignment with deadline (would qualify for next_steps, but welcome_back wins).
        $generator->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'Dringende Abgabe',
            'duedate' => time() + 5 * DAYSECS,
        ]);
        $this->setUser($kai);

        // Insert forum views for forum_stats (4 views in last 14 days, 0 posts).
        for ($i = 0; $i < 4; $i++) {
            $this->insert_forum_view_log(
                $kai->id,
                $this->course->id,
                $this->forumcm->id,
                time() - ($i + 1) * DAYSECS
            );
        }

        $this->simulate_course_visit($kai->id, $this->course->id);

        // Welcome_back should have fired (new material + >5d inactive).
        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($kai->id, $this->course->id, 'welcome_back'),
            'Week 10: welcome_back created (28d inactive + new material)'
        );

        // Next_steps should NOT have fired (welcome_back has precedence).
        $this->assertEquals(
            0,
            $this->count_nudges($kai->id, $this->course->id, 'next_steps'),
            'Week 10: No next_steps (welcome_back blocks it via exclusion)'
        );

        // Check active nudge count (max 2 should be displayed).
        $activenudges = $this->count_active_nudges($kai->id, $this->course->id);
        $this->assertLessThanOrEqual(
            2,
            $activenudges,
            'Week 10: Maximum 2 active nudges displayed'
        );

        // Check queue: any extra nudges should be queued (queueposition > 0).
        $totalnudgesweek10 = $DB->count_records_select(
            'block_nudger_nudges',
            'userid = :userid AND courseid = :courseid AND state = :state',
            [
                'userid' => $kai->id,
                'courseid' => $this->course->id,
                'state' => nudge::STATE_ACTIVE,
            ]
        );

        if ($totalnudgesweek10 > 2) {
            // If more than 2 active nudges total, some must be queued.
            $queuednudges = $this->count_queued_nudges($kai->id, $this->course->id);
            $this->assertGreaterThanOrEqual(
                1,
                $queuednudges,
                'Week 10: At least 1 nudge queued when >2 active'
            );
        }

        $this->dismiss_all_nudges($kai->id, $this->course->id);

        // Week 12: exam_generic fallback (no exam settings, week 12+).
        $this->simulate_week(12);
        $this->set_user_last_access($kai->id, $this->course->id, time() - 2 * DAYSECS);
        $this->simulate_course_visit($kai->id, $this->course->id);

        $this->assertGreaterThanOrEqual(
            1,
            $this->count_nudges($kai->id, $this->course->id, 'exam_generic'),
            'Week 12: exam_generic created (no exam settings, week 12+ fallback)'
        );

        // No exam_personal (Kai never entered exam settings).
        $this->assertEquals(
            0,
            $this->count_nudges($kai->id, $this->course->id, 'exam_personal'),
            'Week 12: No exam_personal (Kai has no exam settings)'
        );

        // Final summary.
        $totalnudges = $this->count_nudges($kai->id, $this->course->id);
        $this->assertGreaterThanOrEqual(
            6,
            $totalnudges,
            'Kai received at least 6 nudges across his semester journey'
        );
    }

    // Helper methods below.

    /**
     * Set the simulated semester week via set_test_now.
     *
     * Week 0 = before 2026-03-23. Weeks 1-15 set to Wednesday of that week.
     *
     * @param int $week Semester week (0 = pre-semester, 1-15 = semester weeks)
     * @return void
     */
    private function simulate_week(int $week): void {
        if ($week === 0) {
            // Before semester: 15. March 2026.
            nudge::set_test_now(strtotime('2026-03-15 10:00:00'));
            return;
        }
        // SEMESTER_START = 2026-03-23, Week 1 starts there.
        // Set to Wednesday of the requested week.
        $weekstart = strtotime('2026-03-23') + ($week - 1) * 7 * DAYSECS;
        nudge::set_test_now($weekstart + 2 * DAYSECS + 10 * HOURSECS);
    }

    /**
     * Dismiss all active nudges for a user in a course.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return void
     */
    private function dismiss_all_nudges(int $userid, int $courseid): void {
        global $DB;
        // Set all active nudges to inactive AND clear dateexpires so they
        // don't block re-triggering of the same nudge type in later weeks.
        $activenudges = $DB->get_records_select(
            'block_nudger_nudges',
            'userid = :userid AND courseid = :courseid AND state = :state',
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'state' => nudge::STATE_ACTIVE,
            ]
        );
        foreach ($activenudges as $n) {
            $DB->update_record('block_nudger_nudges', (object) [
                'id' => $n->id,
                'state' => nudge::STATE_INACTIVE,
                'dateexpires' => null,
            ]);
        }
        // Clear cooldowns so the next week's triggers can fire.
        nudge_rules::clear_cooldown($userid, $courseid);
        unset_user_preference("block_nudger_forum_cooldown_{$courseid}", $userid);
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
     * Insert a forum post by a user in a discussion.
     *
     * @param int $userid User ID
     * @param int $forumid Forum ID
     * @param int $discussionid Discussion ID
     * @return void
     */
    private function insert_forum_post(int $userid, int $forumid, int $discussionid): void {
        global $DB;
        $DB->insert_record('forum_posts', [
            'discussion' => $discussionid,
            'parent' => 0,
            'userid' => $userid,
            'created' => time(),
            'modified' => time(),
            'subject' => 'Mein erster Post',
            'message' => 'Hier ist mein Beitrag.',
            'messageformat' => FORMAT_PLAIN,
            'messagetrust' => 0,
            'attachment' => '',
            'totalscore' => 0,
            'mailnow' => 0,
            'mailed' => 0,
        ]);
    }

    /**
     * Run the group inactivity scheduled task.
     *
     * @return void
     */
    private function run_group_inactivity_task(): void {
        $task = new check_group_inactivity();
        ob_start();
        $task->execute();
        ob_end_clean();
    }

    /**
     * Count active (displayed) nudges for a user in a course.
     * Active means state=1 and queueposition=0 or NULL.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of active displayed nudges
     */
    private function count_active_nudges(int $userid, int $courseid): int {
        global $DB;
        return (int) $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
              WHERE userid = :userid AND courseid = :courseid AND state = :state
                AND (queueposition = 0 OR queueposition IS NULL)",
            ['userid' => $userid, 'courseid' => $courseid, 'state' => nudge::STATE_ACTIVE]
        );
    }

    /**
     * Count queued nudges for a user in a course.
     * Queued means state=1 and queueposition > 0.
     *
     * @param int $userid User ID
     * @param int $courseid Course ID
     * @return int Number of queued nudges
     */
    private function count_queued_nudges(int $userid, int $courseid): int {
        global $DB;
        return (int) $DB->count_records_sql(
            "SELECT COUNT(*) FROM {block_nudger_nudges}
              WHERE userid = :userid AND courseid = :courseid AND state = :state
                AND queueposition > 0",
            ['userid' => $userid, 'courseid' => $courseid, 'state' => nudge::STATE_ACTIVE]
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
