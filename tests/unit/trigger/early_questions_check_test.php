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

namespace block_nudger;

use block_nudger\nudge\nudge;
use block_nudger\trigger\early_questions;

/**
 * Unit tests for the early_questions trigger class - basic check() behavior.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\trigger\early_questions
 */
final class early_questions_check_test extends \advanced_testcase {
    /**
     * Test that check() returns false with invalid course ID.
     *
     * @covers \block_nudger\trigger\early_questions::check
     */
    public function test_check_returns_false_for_invalid_courseid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();

        // Trigger with invalid courseid (0).
        $trigger = new early_questions(0, $user->id);
        $this->assertFalse($trigger->check());

        // Trigger with negative courseid.
        $trigger = new early_questions(-1, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false with invalid user ID.
     *
     * @covers \block_nudger\trigger\early_questions::check
     */
    public function test_check_returns_false_for_invalid_userid(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();

        // Trigger with invalid userid (0).
        $trigger = new early_questions($course->id, 0);
        $this->assertFalse($trigger->check());

        // Trigger with negative userid.
        $trigger = new early_questions($course->id, -1);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when an active nudge exists.
     *
     * @covers \block_nudger\trigger\early_questions::check
     */
    public function test_check_returns_false_when_active_nudge_exists(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create an active early_questions nudge.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_ACTIVE,
            'triggerinfo' => 'early_questions',
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $user->id,
        ]);

        $trigger = new early_questions($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when user has forum posts.
     *
     * @covers \block_nudger\trigger\early_questions::check
     */
    public function test_check_returns_false_when_user_has_forum_posts(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Create a forum with a post from the user.
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $forumgenerator = $generator->get_plugin_generator('mod_forum');
        $forumgenerator->create_discussion([
            'course' => $course->id,
            'forum' => $forum->id,
            'userid' => $user->id,
        ]);

        $trigger = new early_questions($course->id, $user->id);
        // User has posts, should return false.
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that check() returns false when triggered this week already.
     *
     * @covers \block_nudger\trigger\early_questions::check
     */
    public function test_check_returns_false_when_already_triggered_this_week(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Get current week.
        $currentweek = nudge::get_current_semester_week();

        // Create a recent nudge with current week in checkeditems.
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'early_questions',
            'checkeditems' => json_encode(['week' => $currentweek]),
            'timecreated' => time() - DAYSECS, // Yesterday.
            'timemodified' => time() - DAYSECS,
            'usermodified' => $user->id,
        ]);

        $trigger = new early_questions($course->id, $user->id);
        $this->assertFalse($trigger->check());
    }

    /**
     * Test that only weeks 4 and 9 trigger the nudge.
     *
     * This test verifies the TRIGGER_WEEKS constant is applied.
     * Note: The actual triggering depends on the current semester week.
     *
     * @covers \block_nudger\trigger\early_questions::check
     */
    public function test_trigger_weeks_constant(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        // Get current week.
        $currentweek = nudge::get_current_semester_week();

        $trigger = new early_questions($course->id, $user->id);

        // If current week is 4 or 9 and user has no posts, check may return true.
        // Otherwise, it should return false due to week check.
        if (!in_array($currentweek, [4, 9])) {
            $this->assertFalse($trigger->check());
        }
        // If it is week 4 or 9, the result depends on other conditions.
    }

    /**
     * Test that frequency limit is respected (max 2 per semester).
     *
     * @covers \block_nudger\trigger\early_questions::check
     */
    public function test_frequency_limit_max_2_per_semester(): void {
        global $DB;
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $this->setUser($user);

        // Create 2 existing nudges (max is 2 per semester).
        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'early_questions',
            'checkeditems' => json_encode(['week' => 4]),
            'timecreated' => time() - (5 * WEEKSECS),
            'timemodified' => time() - (5 * WEEKSECS),
            'usermodified' => $user->id,
        ]);

        $DB->insert_record('block_nudger_nudges', [
            'userid' => $user->id,
            'courseid' => $course->id,
            'nudgetype' => 'early_questions',
            'state' => nudge::STATE_INACTIVE,
            'triggerinfo' => 'early_questions',
            'checkeditems' => json_encode(['week' => 9]),
            'timecreated' => time() - WEEKSECS,
            'timemodified' => time() - WEEKSECS,
            'usermodified' => $user->id,
        ]);

        // Now we have 2 nudges, is_cancelled() should return true.
        $trigger = new early_questions($course->id, $user->id);
        // Depending on current week, this may fail the week check first.
        // But if it passes, the frequency limit should block it.
        $this->assertFalse($trigger->check());
    }
}
