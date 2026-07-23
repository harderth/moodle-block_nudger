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
 * Unit tests for the configurable semester start / length.
 *
 * Covers the admin-configured semester start date and length, including the
 * "safe-off" behaviour when the start date has not been configured.
 *
 * @package    block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_nudger;

use advanced_testcase;
use block_nudger\nudge\nudge;
use block_nudger\admin\setting_configdate;

/**
 * Tests for the configurable semester start date and length.
 *
 * @covers \block_nudger\nudge\nudge::get_current_semester_week
 * @covers \block_nudger\nudge\nudge::get_semester_start
 * @covers \block_nudger\nudge\nudge::get_semester_weeks
 * @covers \block_nudger\admin\setting_configdate::is_valid_date
 */
final class semester_config_test extends advanced_testcase {
    /**
     * Load adminlib so the admin_setting parent class is available.
     *
     * In production settings.php is only loaded in the admin context where
     * adminlib is already required; the isolated unit test must load it itself.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/adminlib.php');
    }

    /**
     * Reset test-only static overrides after each test.
     */
    protected function tearDown(): void {
        nudge::set_test_now(null);
        nudge::set_phpunit_default_start(true);
        parent::tearDown();
    }

    /**
     * Without a configured start date, no semester is active (safe-off).
     */
    public function test_week_is_zero_when_start_not_configured(): void {
        $this->resetAfterTest();

        // Simulate production "not configured": empty setting, no PHPUnit default.
        set_config('semesterstart', '', 'block_nudger');
        nudge::set_phpunit_default_start(false);

        $anytime = strtotime('2026-05-01 12:00:00');
        $this->assertSame(0, nudge::get_current_semester_week($anytime));
    }

    /**
     * With a configured start date, the week is calculated relative to it.
     */
    public function test_week_calculated_from_configured_start(): void {
        $this->resetAfterTest();
        set_config('semesterstart', '2026-03-23', 'block_nudger');

        // Start day itself is week 1.
        $this->assertSame(1, nudge::get_current_semester_week(strtotime('2026-03-23 09:00:00')));
        // 14 days later = week 3.
        $this->assertSame(3, nudge::get_current_semester_week(strtotime('2026-04-06 09:00:00')));
        // Before the start = week 0.
        $this->assertSame(0, nudge::get_current_semester_week(strtotime('2026-03-01 09:00:00')));
    }

    /**
     * Changing the configured start date shifts the week calculation.
     */
    public function test_week_follows_configured_start_change(): void {
        $this->resetAfterTest();

        set_config('semesterstart', '2026-09-01', 'block_nudger');
        // 2026-03-23 is now before the (later) start date.
        $this->assertSame(0, nudge::get_current_semester_week(strtotime('2026-03-23 09:00:00')));
        // One week into the new semester.
        $this->assertSame(2, nudge::get_current_semester_week(strtotime('2026-09-08 09:00:00')));
    }

    /**
     * The configured semester length caps the week number.
     */
    public function test_week_capped_at_configured_length(): void {
        $this->resetAfterTest();
        set_config('semesterstart', '2026-03-23', 'block_nudger');
        set_config('semesterweeks', 5, 'block_nudger');

        // Far into the semester, week is capped at the configured length.
        $this->assertSame(5, nudge::get_current_semester_week(strtotime('2026-08-01 09:00:00')));
        $this->assertSame(5, nudge::get_semester_weeks());
    }

    /**
     * Semester length falls back to the default when unset or invalid.
     */
    public function test_semester_weeks_default_fallback(): void {
        $this->resetAfterTest();

        set_config('semesterweeks', '', 'block_nudger');
        $this->assertSame(nudge::DEFAULT_SEMESTER_WEEKS, nudge::get_semester_weeks());

        set_config('semesterweeks', 0, 'block_nudger');
        $this->assertSame(nudge::DEFAULT_SEMESTER_WEEKS, nudge::get_semester_weeks());
    }

    /**
     * The date setting accepts valid YYYY-MM-DD dates.
     */
    public function test_setting_accepts_valid_dates(): void {
        $this->assertTrue(setting_configdate::is_valid_date('2026-03-23'));
        $this->assertTrue(setting_configdate::is_valid_date('2000-01-01'));
        $this->assertTrue(setting_configdate::is_valid_date('2026-12-31'));
    }

    /**
     * The date setting rejects malformed or non-existent dates.
     */
    public function test_setting_rejects_invalid_dates(): void {
        $this->assertFalse(setting_configdate::is_valid_date('23.03.2026'));
        $this->assertFalse(setting_configdate::is_valid_date('2026-3-23'));
        $this->assertFalse(setting_configdate::is_valid_date('2026-02-31')); // Non-existent day.
        $this->assertFalse(setting_configdate::is_valid_date('2026-13-01')); // Invalid month.
        $this->assertFalse(setting_configdate::is_valid_date('not a date'));
        $this->assertFalse(setting_configdate::is_valid_date(''));
    }
}
