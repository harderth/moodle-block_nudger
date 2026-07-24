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
use ReflectionClass;
use ReflectionObject;
use stdClass;

/**
 * Base class for nudges, defines some nudge type independent logic and stubs inheritors.
 * Some static methods allow handling nudges of different types automagically (reflection-based).
 *
 * @package     block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class nudge {
    /**
     * User id the nudge belongs to.
     *
     * @var int|null
     */
    protected ?int $userid = null;

    /**
     * Course id the nudge belongs to (null when not course-specific).
     *
     * @var int|null
     */
    protected ?int $courseid = null;

    /**
     * Group id the nudge belongs to (null when not group-specific).
     *
     * @var int|null
     */
    protected ?int $groupid = null;

    /**
     * Information about what triggered this nudge.
     *
     * @var string|null
     */
    protected ?string $triggerinfo = null;

    /**
     * Timestamp when the nudge expires (null = no expiration).
     *
     * @var int|null
     */
    protected ?int $dateexpires = null;

    /**
     * Current state of the nudge (STATE_ACTIVE or STATE_INACTIVE).
     *
     * @var int|null
     */
    protected ?int $state = null;

    /**
     * User id who last modified this nudge.
     *
     * @var int|null
     */
    protected ?int $usermodified = null;

    /**
     * Timestamp when the nudge was created.
     *
     * @var int|null
     */
    protected ?int $timecreated = null;

    /**
     * Timestamp when the nudge was last modified.
     *
     * @var int|null
     */
    protected ?int $timemodified = null;

    /**
     * Serialized data for tracking checked items.
     *
     * @var string|null
     */
    protected ?string $checkeditems = null;

    /**
     * Reference timestamp captured at trigger time, used by display-time
     * calculations. Populated by welcome_back.
     *
     * @var int|null
     */
    protected ?int $referencetime = null;

    /**
     * Queue position for this nudge (0 = displayed, >0 = queued).
     *
     * @var int|null
     */
    protected ?int $queueposition = null;

    /**
     * Describes a possible nudge state. New nudges usually are created in this state.
     */
    final public const STATE_ACTIVE = 1;
    /**
     * When a nudge becomes inactive (maybe because it's dismissed by a user))
     * this state is written to the db.
     */
    final public const STATE_INACTIVE = 0;

    /**
     * Priority levels for nudge display ordering.
     */
    final public const PRIORITY_CRITICAL = 10;

    /** Priority level: High priority */
    final public const PRIORITY_HIGH = 30;

    /** Priority level: Normal priority */
    final public const PRIORITY_NORMAL = 50;

    /**
     * Fallback semester start date used when the setting is empty.
     *
     * This is NOT a production fallback: in normal operation an empty
     * `semesterstart` setting means "not configured" and suppresses all
     * time-based nudges (see get_semester_start()). This constant only serves
     * as the implicit default for the PHPUnit time-based test suite, which
     * assumes a fixed start date.
     */
    public const DEFAULT_SEMESTER_START = '2026-03-23';

    /**
     * Default number of weeks in the semester, used when the setting is unset.
     */
    public const DEFAULT_SEMESTER_WEEKS = 15;

    /**
     * Override timestamp for unit tests.
     * When set, get_current_semester_week() uses this instead of real time.
     *
     * @var int|null
     */
    private static ?int $testnow = null;

    /**
     * Whether PHPUnit runs may fall back to DEFAULT_SEMESTER_START when the
     * `semesterstart` setting is empty. Enabled by default so the large existing
     * time-based test suite keeps working without every test setting the config.
     * Tests covering the "not configured" (safe-off) path disable this.
     *
     * @var bool
     */
    private static bool $phpunitdefaultstart = true;

    /**
     * Set a fixed "now" timestamp for testing. Pass null to reset.
     *
     * @param int|null $timestamp Unix timestamp to simulate, or null to use real time
     */
    public static function set_test_now(?int $timestamp): void {
        self::$testnow = $timestamp;
    }

    /**
     * Enable or disable the PHPUnit implicit semester-start default.
     *
     * Only affects PHPUnit runs. Disable this to exercise the production
     * "semester start not configured" behaviour (get_current_semester_week()
     * returns 0). Pass true to restore the default.
     *
     * @param bool $enabled Whether the implicit test default should apply.
     */
    public static function set_phpunit_default_start(bool $enabled): void {
        self::$phpunitdefaultstart = $enabled;
    }

    /**
     * Get the configured semester start date (YYYY-MM-DD) or an empty string.
     *
     * Returns the admin setting `block_nudger/semesterstart`. When that is empty
     * and the code runs under PHPUnit with the implicit default enabled, the
     * fixed DEFAULT_SEMESTER_START is returned so the time-based test suite works
     * without per-test configuration. In production an empty setting stays empty.
     *
     * @return string The semester start date, or '' when not configured.
     */
    public static function get_semester_start(): string {
        $start = (string) get_config('block_nudger', 'semesterstart');

        if ($start === '' && self::$phpunitdefaultstart && defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            return self::DEFAULT_SEMESTER_START;
        }

        return $start;
    }

    /**
     * Get the configured semester length in weeks.
     *
     * Reads the admin setting `block_nudger/semesterweeks` and falls back to
     * DEFAULT_SEMESTER_WEEKS when it is unset or not a positive integer.
     *
     * @return int Number of weeks in the semester (always > 0).
     */
    public static function get_semester_weeks(): int {
        $weeks = (int) get_config('block_nudger', 'semesterweeks');
        return $weeks > 0 ? $weeks : self::DEFAULT_SEMESTER_WEEKS;
    }

    /**
     * Calculate the current semester week.
     *
     * @param int|null $timestamp Optional timestamp for testing (defaults to current time)
     * @return int Current week number (0 if semester hasn't started, capped at SEMESTER_WEEKS)
     */
    public static function get_current_semester_week(?int $timestamp = null): int {
        $start = self::get_semester_start();
        if ($start === '') {
            // Semester start not configured: no semester, no time-based nudges.
            return 0;
        }
        $semesterstart = new \DateTimeImmutable($start);

        if ($timestamp !== null) {
            $now = new \DateTimeImmutable("@$timestamp");
        } else if (self::$testnow !== null) {
            $now = new \DateTimeImmutable("@" . self::$testnow);
        } else {
            // Check for Behat override (persisted in DB so it survives across HTTP requests).
            $behattestnow = get_config('block_nudger', 'behat_test_now');
            if (!empty($behattestnow)) {
                $now = new \DateTimeImmutable("@$behattestnow");
            } else {
                $now = new \DateTimeImmutable("now");
            }
        }

        $diff = $semesterstart->diff($now);

        // Invert is 1 when $now is before $semesterstart.
        // We cannot rely on (int)'%r%a' because a sub-day negative diff formats as "-0" which casts to 0.
        if ($diff->invert === 1) {
            return 0;
        }
        $daysdiff = (int)$diff->format('%a');
        return min((int)floor($daysdiff / 7) + 1, self::get_semester_weeks());
    }

    /**
     * Format a timestamp into a human-readable relative time string.
     * Examples: "5 minutes", "2 hours", "3 days"
     *
     * @param int $timecreated Timestamp to format
     * @return string Human readable time difference
     */
    public static function format_trigger_date(int $timecreated): string {
        $then = new \DateTimeImmutable("@$timecreated");
        $now = new \DateTimeImmutable("now");
        $diff = $now->diff($then, true);

        $totalminutes = $diff->days * 24 * 60 + $diff->h * 60 + $diff->i;
        $totalhours = $diff->days * 24 + $diff->h;

        if ($totalminutes < 60) {
            $key = $totalminutes == 1 ? 'time_minute_singular' : 'time_minute_plural';
            return get_string($key, 'block_nudger', $totalminutes);
        } else if ($totalhours < 24) {
            $key = $totalhours == 1 ? 'time_hour_singular' : 'time_hour_plural';
            return get_string($key, 'block_nudger', $totalhours);
        } else {
            $key = $diff->days == 1 ? 'time_day_singular' : 'time_day_plural';
            return get_string($key, 'block_nudger', $diff->days);
        }
    }

    /**
     * Collects data needed for rendering a nudge template.
     * Generic method that invokes the correct method based on the type of nudge.
     * The actual data is collected in inheriting types get_t_data-method.
     *
     * @param stdClass $nudgerecord
     * @return mixed
     */
    public static function get_template_data(stdClass $nudgerecord): array {
        $c = new ReflectionClass("block_nudger\\nudge\\$nudgerecord->nudgetype");
        $data = $c->getMethod('get_t_data')->invoke(null, $nudgerecord);
        // An empty result means "do not display" (e.g. nudge deactivated at render
        // time) — it must stay empty so callers can skip rendering entirely.
        if (empty($data)) {
            return [];
        }
        // Ensure courseid is always available for shared components.
        if (!isset($data['courseid'])) {
            $data['courseid'] = (int)($nudgerecord->courseid ?? 0);
        }
        return $data;
    }

    /**
     * Inheritors implement this to provide data for rendering a nudge template.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    abstract protected static function get_t_data(stdClass $nudgerecord): array;

    /**
     * Checks limits some nudges implement (e.g. "don't trigger more than two times a week").
     *
     * @return bool
     */
    abstract public static function is_cancelled(): bool;

    /**
     * Returns the priority level for this nudge type.
     * Override in subclasses for dynamic priority calculation.
     * Default is PRIORITY_NORMAL (50).
     *
     * @return int Priority level (10=Critical, 30=High, 50=Normal)
     */
    public static function get_priority(): int {
        return self::PRIORITY_NORMAL;
    }

    /**
     * Finds the type of nudge. User INSIDE nudge classed to describe their own type.
     *
     * @return string
     */
    protected static function get_nudgetype(): string {
        return (new ReflectionClass(static::class))->getShortName();
    }

    /**
     * Constructs a nudge from a trigger. Each nudge has to define how it handles its trigger(s).
     *
     * @param trigger $trigger
     * @return nudge
     */
    abstract protected static function from_trigger(trigger $trigger): nudge;

    /**
     * Writes a nudge to db, formatting its data first.
     * Returns the id of the inserted nudge or false on failure.
     * Applies priority and queue rules before insertion.
     *
     * @return bool|int
     */
    public function write_to_db(): bool|int {
        global $DB;
        $data = $this->to_dbformat();

        // Add priority (calculated from nudge type).
        $data['priority'] = static::get_priority();

        // Set queueposition from instance property if set, otherwise default to 0.
        if (!isset($data['queueposition'])) {
            $data['queueposition'] = 0;
        }

        // Apply priority rules before insertion.
        $nudgetype = $data['nudgetype'];
        $userid = $data['userid'];
        $courseid = $data['courseid'] ?? null;

        if ($courseid && $data['queueposition'] === 0) {
            // Check if nudge should be queued (forum group - backward compatibility).
            if (\block_nudger\local\nudge_rules::should_queue_forum_nudge($nudgetype, $userid, $courseid)) {
                $data['queueposition'] = \block_nudger\local\nudge_rules::get_next_forum_queue_position($userid, $courseid);
            } else {
                // Check general queue rules (max active, group exclusions).
                // Note: This is called again here even though observers call it too.
                // This ensures queue logic is applied even when called directly (e.g., CLI).
                $cantrigger = \block_nudger\local\nudge_rules::can_trigger($nudgetype, $userid, $courseid);
                if ($cantrigger === 'queue') {
                    // Nudge should be queued (max active reached or group exclusion).
                    $data['queueposition'] = \block_nudger\local\nudge_rules::get_next_queue_position($userid, $courseid);
                }
                // If $cantrigger === true, keep queueposition = 0 (display immediately).
                // If $cantrigger === false, still insert (for CLI force mode or edge cases).
            }
        }

        $nudgeid = $DB->insert_record("block_nudger_nudges", $data);

        // Enforce global queue limit after insertion.
        if ($courseid && $nudgeid) {
            \block_nudger\local\nudge_rules::enforce_queue_limit($userid, $courseid);
        }

        return $nudgeid;
    }

    /**
     * Set the queue position for this nudge.
     *
     * @param int $position Queue position (0 = displayed, >0 = queued)
     * @return void
     */
    public function set_queue_position(int $position): void {
        $this->queueposition = $position;
    }

    /**
     * Copies nudge data to an array that can then be inserted into db.
     *
     * @return array
     */
    protected function to_dbformat(): array {
        $object = new ReflectionObject($this);
        $data = array_reduce(($object)->getProperties(), function ($carry, $prop) {
            $carry[$prop->getName()] = $prop->getValue($this);
            return $carry;
        });
        $data['nudgetype'] = (new ReflectionClass($object->getName()))->getMethod('get_nudgetype')->invoke(null);
        return $data;
    }
}
