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

namespace block_nudger\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Unit tests for the block_nudger privacy provider.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\privacy\provider
 */
final class provider_test extends \advanced_testcase {
    /**
     * Create a nudge record for a user in a course via the plugin generator.
     *
     * @param int $userid
     * @param int|null $courseid
     * @param array $extra
     * @return \stdClass
     */
    private function create_nudge(int $userid, ?int $courseid, array $extra = []): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('block_nudger');
        return $generator->create_nudge(array_merge([
            'userid' => $userid,
            'courseid' => $courseid,
            'nudgetype' => 'welcome_back',
        ], $extra));
    }

    /**
     * Create an exam settings record for a user in a course.
     *
     * @param int $userid
     * @param int $courseid
     * @return \stdClass
     */
    private function create_exam(int $userid, int $courseid): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('block_nudger');
        return $generator->create_exam_settings([
            'userid' => $userid,
            'courseid' => $courseid,
            'exam_date' => time() + WEEKSECS,
        ]);
    }

    /**
     * Create a shared team agreement record edited by a user.
     *
     * @param int $courseid
     * @param int $groupid
     * @param int $userid
     * @return \stdClass
     */
    private function create_team_agreement(int $courseid, int $groupid, int $userid): \stdClass {
        global $DB;
        $now = time();
        $record = (object) [
            'last_edited_by' => $userid,
            'groupid' => $groupid,
            'courseid' => $courseid,
            'notes' => 'Meeting notes from user ' . $userid,
            'nextmeeting' => 'Monday 10:00',
            'status' => 'saved',
            'usermodified' => $userid,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $record->id = $DB->insert_record('block_nudger_team_agreements', $record);
        return $record;
    }

    /**
     * The metadata collection must describe every stored personal data item.
     */
    public function test_get_metadata(): void {
        $collection = new collection('block_nudger');
        $result = provider::get_metadata($collection);

        $this->assertSame($collection, $result);

        $names = array_map(static fn($item) => $item->get_name(), $result->get_collection());
        $this->assertContains('block_nudger_nudges', $names);
        $this->assertContains('block_nudger_exam_settings', $names);
        $this->assertContains('block_nudger_team_agreements', $names);
        // At least one declared user preference family.
        $this->assertContains('block_nudger_disabled', $names);
    }

    /**
     * Course contexts of a user's stored data must be discoverable.
     */
    public function test_get_contexts_for_userid(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();

        $this->create_nudge($user->id, $course1->id);
        $this->create_exam($user->id, $course2->id);
        // Data belonging to another user must not surface for our user.
        $this->create_nudge($other->id, $this->getDataGenerator()->create_course()->id);

        $contextids = array_map('intval', provider::get_contexts_for_userid($user->id)->get_contextids());

        $this->assertContains(\context_course::instance($course1->id)->id, $contextids);
        $this->assertContains(\context_course::instance($course2->id)->id, $contextids);
        $this->assertCount(2, $contextids);
    }

    /**
     * A nudge without a course must be attributed to the system context.
     */
    public function test_get_contexts_for_userid_systemcontext(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->create_nudge($user->id, null);

        $contextids = array_map('intval', provider::get_contexts_for_userid($user->id)->get_contextids());

        $this->assertContains(\context_system::instance()->id, $contextids);
    }

    /**
     * All users holding data in a course context must be discoverable.
     */
    public function test_get_users_in_context(): void {
        $this->resetAfterTest();
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $user3 = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $this->create_nudge($user1->id, $course->id);
        $this->create_exam($user2->id, $course->id);
        // The third user has no data in this course.

        $userlist = new userlist($context, 'block_nudger');
        provider::get_users_in_context($userlist);
        $userids = array_map('intval', $userlist->get_userids());

        $this->assertContains((int) $user1->id, $userids);
        $this->assertContains((int) $user2->id, $userids);
        $this->assertNotContains((int) $user3->id, $userids);
    }

    /**
     * Exporting must return the user's own nudges, exam settings and team agreements.
     */
    public function test_export_user_data(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $context = \context_course::instance($course->id);

        $this->create_nudge($user->id, $course->id, ['nudgetype' => 'exam_personal']);
        $this->create_exam($user->id, $course->id);
        $this->create_team_agreement($course->id, $group->id, $user->id);
        // Foreign data that must never leak into this export.
        $this->create_nudge($other->id, $course->id);

        $approved = new approved_contextlist($user, 'block_nudger', [$context->id]);
        provider::export_user_data($approved);

        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());

        $nudges = $writer->get_data([get_string('privacy:path:nudges', 'block_nudger')]);
        $this->assertCount(1, $nudges->nudges);
        $this->assertEquals('exam_personal', reset($nudges->nudges)->nudgetype);

        $exams = $writer->get_data([get_string('privacy:path:examsettings', 'block_nudger')]);
        $this->assertCount(1, $exams->examsettings);

        $agreements = $writer->get_data([get_string('privacy:path:teamagreements', 'block_nudger')]);
        $this->assertCount(1, $agreements->teamagreements);
    }

    /**
     * Dynamic per-course user preferences must be exported.
     */
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        set_user_preference('block_nudger_disabled_' . $course->id, 1, $user->id);
        set_user_preference('block_nudger_cooldown_' . $course->id, 123456, $user->id);

        provider::export_user_preferences($user->id);

        $writer = writer::with_context(\context_system::instance());
        $prefs = $writer->get_user_preferences('block_nudger');
        $this->assertNotEmpty((array) $prefs);
        $this->assertArrayHasKey('block_nudger_disabled_' . $course->id, (array) $prefs);
    }

    /**
     * Deleting a context must remove all users' personal data there but keep other courses.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;
        $this->resetAfterTest();
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $context = \context_course::instance($course->id);

        $this->create_nudge($user1->id, $course->id);
        $this->create_nudge($user2->id, $course->id);
        $this->create_exam($user1->id, $course->id);
        $agreement = $this->create_team_agreement($course->id, $group->id, $user1->id);
        $this->create_nudge($user1->id, $othercourse->id);

        provider::delete_data_for_all_users_in_context($context);

        $this->assertEquals(0, $DB->count_records('block_nudger_nudges', ['courseid' => $course->id]));
        $this->assertEquals(0, $DB->count_records('block_nudger_exam_settings', ['courseid' => $course->id]));
        // Other course is untouched.
        $this->assertEquals(1, $DB->count_records('block_nudger_nudges', ['courseid' => $othercourse->id]));
        // Shared agreement is preserved but the user reference is anonymised.
        $this->assertTrue($DB->record_exists('block_nudger_team_agreements', ['id' => $agreement->id]));
        $this->assertEquals(0, $DB->get_field('block_nudger_team_agreements', 'last_edited_by', ['id' => $agreement->id]));
    }

    /**
     * Deleting one user's data must leave other users' data intact.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $this->resetAfterTest();
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $context = \context_course::instance($course->id);

        $this->create_nudge($user1->id, $course->id);
        $this->create_nudge($user2->id, $course->id);
        $this->create_exam($user1->id, $course->id);
        $agreement = $this->create_team_agreement($course->id, $group->id, $user1->id);
        set_user_preference('block_nudger_disabled_' . $course->id, 1, $user1->id);

        $approved = new approved_contextlist($user1, 'block_nudger', [$context->id]);
        provider::delete_data_for_user($approved);

        $this->assertEquals(0, $DB->count_records('block_nudger_nudges', ['userid' => $user1->id]));
        $this->assertEquals(0, $DB->count_records('block_nudger_exam_settings', ['userid' => $user1->id]));
        // The second user keeps their nudge.
        $this->assertEquals(1, $DB->count_records('block_nudger_nudges', ['userid' => $user2->id]));
        // Agreement preserved, user reference anonymised.
        $this->assertEquals(0, $DB->get_field('block_nudger_team_agreements', 'last_edited_by', ['id' => $agreement->id]));
        // Per-course preference removed.
        $this->assertFalse(get_user_preferences('block_nudger_disabled_' . $course->id, false, $user1->id));
    }

    /**
     * Deleting an approved userlist must only remove the listed users' data.
     */
    public function test_delete_data_for_users(): void {
        global $DB;
        $this->resetAfterTest();
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);

        $this->create_nudge($user1->id, $course->id);
        $this->create_exam($user1->id, $course->id);
        $this->create_nudge($user2->id, $course->id);

        $approved = new approved_userlist($context, 'block_nudger', [$user1->id]);
        provider::delete_data_for_users($approved);

        $this->assertEquals(0, $DB->count_records('block_nudger_nudges', ['userid' => $user1->id]));
        $this->assertEquals(0, $DB->count_records('block_nudger_exam_settings', ['userid' => $user1->id]));
        $this->assertEquals(1, $DB->count_records('block_nudger_nudges', ['userid' => $user2->id]));
    }
}
