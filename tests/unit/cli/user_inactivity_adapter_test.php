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

use block_nudger\cli\user_inactivity_adapter;
use block_nudger\trigger\user_inactivity;

/**
 * Unit tests for the user_inactivity_adapter CLI wrapper.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_nudger\cli\user_inactivity_adapter
 */
final class user_inactivity_adapter_test extends \advanced_testcase {
    /**
     * Test that an unknown mode is rejected in the constructor.
     */
    public function test_invalid_mode_throws(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();

        $inner = new user_inactivity((int)$course->id, (int)$user->id);

        $this->expectException(\coding_exception::class);
        new user_inactivity_adapter($inner, 'unknown_mode');
    }

    /**
     * Test that check() dispatches to the mode-specific methods.
     *
     * The inner user_inactivity trigger's generic check() always throws a
     * coding_exception, so a bool return proves the adapter dispatched to
     * check_welcome_back() / check_next_steps() instead.
     */
    public function test_check_dispatches_to_mode_methods(): void {
        $this->resetAfterTest(true);

        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($user->id, $course->id, 'student');

        $inner = new user_inactivity((int)$course->id, (int)$user->id);

        $welcomeback = new user_inactivity_adapter($inner, user_inactivity_adapter::MODE_WELCOME_BACK);
        $this->assertIsBool($welcomeback->check());

        $nextsteps = new user_inactivity_adapter($inner, user_inactivity_adapter::MODE_NEXT_STEPS);
        $this->assertIsBool($nextsteps->check());
    }
}
