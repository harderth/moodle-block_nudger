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

namespace block_nudger\trigger;

use ReflectionClass;

/**
 * Base class for triggers.
 *
 * @package     block_nudger
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class trigger {
    /**
     * Course ID related to this trigger, when available.
     *
     * @var int|null
     */
    protected ?int $courseid = null;

    /**
     * Automagically returns the type (class) of the triggertype it's called on.
     * Used by triggers to insert their type in to nudges, so a nudge knows why it was triggered.
     *
     * @return string
     */
    public static function get_triggertype(): string {
        return (new ReflectionClass(static::class))->getShortName();
    }

    /**
     * Returns the course id associated with the trigger, if any.
     *
     * @return int|null
     */
    public function get_courseid(): ?int {
        return $this->courseid;
    }

    /**
     * When a trigger is created (usually by cron or hooks)
     * the logic for checking if nudges should be created is here.
     * Returns true if a nudge should be created.
     *
     * @return bool
     */
    abstract public function check(): bool;

    /**
     * Contains logic to create a new nudge, usually only used after triggers are checked.
     * Returns the id of the newly created nudge or false on failure.
     *
     * @return int|false
     */
    abstract public function trigger_nudge(): int|false;
}
