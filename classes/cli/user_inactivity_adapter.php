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

namespace block_nudger\cli;

use block_nudger\trigger\trigger;
use block_nudger\trigger\user_inactivity;

/**
 * Adapts the user_inactivity trigger to the generic trigger interface for the CLI.
 *
 * The user_inactivity trigger exposes mode-specific methods (check_welcome_back()
 * / trigger_welcome_back() and check_next_steps() / trigger_next_steps()) instead
 * of the generic check() / trigger_nudge(). The CLI script cli/trigger_nudge.php
 * works with the generic interface, so this adapter dispatches to the mode-specific
 * methods based on the requested mode.
 *
 * @package     block_nudger
 * @copyright   2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_inactivity_adapter extends trigger {
    /** Mode constant for the welcome_back nudge. */
    public const MODE_WELCOME_BACK = 'welcome_back';

    /** Mode constant for the next_steps nudge. */
    public const MODE_NEXT_STEPS = 'next_steps';

    /** @var user_inactivity Inner trigger this adapter delegates to. */
    private user_inactivity $inner;

    /** @var string Which nudge mode to dispatch to (MODE_WELCOME_BACK or MODE_NEXT_STEPS). */
    private string $mode;

    /**
     * Constructor.
     *
     * @param user_inactivity $inner Inner trigger to delegate to.
     * @param string $mode One of the MODE_* constants.
     */
    public function __construct(user_inactivity $inner, string $mode) {
        if (!in_array($mode, [self::MODE_WELCOME_BACK, self::MODE_NEXT_STEPS], true)) {
            throw new \coding_exception("Unknown user_inactivity adapter mode: $mode");
        }
        $this->inner = $inner;
        $this->mode = $mode;
    }

    /**
     * Check whether the nudge for the configured mode should be triggered.
     *
     * @return bool
     */
    public function check(): bool {
        return ($this->mode === self::MODE_WELCOME_BACK)
            ? $this->inner->check_welcome_back()
            : $this->inner->check_next_steps();
    }

    /**
     * Trigger the nudge for the configured mode.
     *
     * @return int|false
     */
    public function trigger_nudge(): int|false {
        return ($this->mode === self::MODE_WELCOME_BACK)
            ? $this->inner->trigger_welcome_back()
            : $this->inner->trigger_next_steps();
    }
}
