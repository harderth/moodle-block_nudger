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
use DateInterval;
use DateTimeImmutable;
use stdClass;

/**
 * A nudge that displays information when a participant has been away for a little.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class welcome_back extends nudge {
    /**
     * Maximum number of times this nudge is allowed to trigger in a week.
     */
    private const MAX_TRIGGERED = 2;
    /**
     * User who triggered the nudge.
     *
     * @var int
     */
    private $userid;

    /**
     * The type of the trigger that triggered the nudge.
     *
     * @var string
     */
    private string $triggerinfo;

    /**
     * Timestamp, date at which the nudge should be disabled automatically.
     * Currently unused!
     *
     * @var string
     */
    private $dateexpires;
    /**
     * The last time the nudge was modified. Required by db.
     *
     * @var string
     */
    private string $timemodified;
    /**
     * Time the nudge was created, set on creation.
     *
     * @var string
     */
    private string $timecreated;
    /**
     * The user who last modified the nudge.
     *
     * @var int
     */
    private $usermodified;
    /**
     * Value representing the state a nudge is in. Constants are defined in {@see nudge}.
     *
     * @var int
     */
    private int $state;

    /**
     * Private constructor used internally in static factory methods.
     */
    private function __construct() {
    }

    /**
     * {@inheritDoc}
     *
     * Creates a new nudge based on trigger data.
     *
     * @param trigger $trigger
     * @return self
     */
    public static function from_trigger(trigger $trigger): self {
        global $USER;
        $now = time();
        $nudge = new welcome_back();
        $nudge->userid = $USER->id;
        $nudge->triggerinfo = $trigger::get_triggertype();
        $nudge->dateexpires = null;
        $nudge->state = parent::STATE_ACTIVE;
        $nudge->usermodified = $USER->id;
        $nudge->timecreated = $now;
        $nudge->timemodified = $now;
        return $nudge;
    }

    /**
     * {@inheritDoc}
     *
     * Checks limits of this nudge:
     * - No more than 2x in a week.
     *
     * @return bool
     */
    public static function is_cancelled(): bool {
        global $DB, $USER;
        $oneweekago = (new DateTimeImmutable("now"))->sub(DateInterval::createFromDateString('1 week'))->format("U");
        $where = implode(' AND ', [
                'userid = :userid',
                'component = :component',
                'target = :target',
                'action = :action',
                'timecreated > :oneweekago',
        ]);
        $params = ['userid' => $USER->id,
                'component' => "block_nudger",
                'target' => "nudge",
                'action' => "triggered",
                'oneweekago' => $oneweekago];

        $logs = $DB->get_records_select('logstore_standard_log', $where, $params);
        $logs = array_filter($logs, fn($log) => json_decode($log->other)->nudgetype == self::get_nudgetype());
        return count($logs) >= self::MAX_TRIGGERED;
    }

    /**
     * {@inheritDoc}
     *
     * Provides data for rendering a welcome_back nudge.
     *
     * @param stdClass $nudgerecord
     * @return array
     */
    protected static function get_t_data(stdClass $nudgerecord): array {
        global $USER;
        $nudgecontext = [];
        $nudgecontext["nudgeid"] = $nudgerecord->id;
        $nudgecontext["userid"] = $nudgerecord->userid;
        $nudgecontext["nudgetype"] = self::get_nudgetype();
        $then = new DateTimeImmutable("@$nudgerecord->timecreated");
        $now = new DateTimeImmutable("now");
        $diff = $now->diff($then, true);

        // Calculate total time in different units.
        $totalminutes = $diff->days * 24 * 60 + $diff->h * 60 + $diff->i;
        $totalhours = $diff->days * 24 + $diff->h;

        // Display only the most relevant unit.
        if ($totalminutes < 60) {
            $value = $totalminutes;
            $unit = $totalminutes == 1 ? 'Minute' : 'Minuten';
        } else if ($totalhours < 24) {
            $value = $totalhours;
            $unit = $totalhours == 1 ? 'Stunde' : 'Stunden';
        } else {
            $value = $diff->days;
            $unit = $diff->days == 1 ? 'Tag' : 'Tage';
        }
        $nudgecontext["triggerdate"] = $value . ' ' . $unit;
        $nudgecontext["userfullname"] = fullname($USER);
        return $nudgecontext;
    }
}
