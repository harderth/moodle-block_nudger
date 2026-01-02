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
 * @copyright   2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class nudge {
    /**
     * Course id the nudge belongs to (null when not course-specific).
     *
     * @var int|null
     */
    protected ?int $courseid = null;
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
     * Collects data needed for rendering a nudge template.
     * Generic method that invokes the correct method based on the type of nudge.
     * The actual data is collected in inheriting types get_t_data-method.
     *
     * @param stdClass $nudgerecord
     * @return mixed
     */
    public static function get_template_data(stdClass $nudgerecord): array {
        $c = new ReflectionClass("block_nudger\\nudge\\$nudgerecord->nudgetype");
        return $c->getMethod('get_t_data')->invoke(null, $nudgerecord);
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
     *
     * @return bool|int
     */
    public function write_to_db(): bool|int {
        global $DB;
        return $DB->insert_record("block_nudger_nudges", $this->to_dbformat());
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
