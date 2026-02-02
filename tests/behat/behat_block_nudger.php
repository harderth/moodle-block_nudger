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
 * Behat step definitions for block_nudger.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Behat step definitions for testing nudge action logging.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <hardert@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_block_nudger extends behat_base {
    /**
     * Get nudge action logs for a user, filtered to recent entries only.
     *
     * @param int $userid User ID
     * @return array Array of log records
     */
    private function get_recent_nudge_action_logs(int $userid): array {
        global $DB;

        // Only get logs from the last 60 seconds to avoid cross-test pollution.
        $cutoff = time() - 60;

        return $DB->get_records_select(
            'logstore_standard_log',
            "eventname = :eventname AND userid = :userid AND timecreated >= :cutoff",
            [
                'eventname' => '\\block_nudger\\event\\nudge_action_taken',
                'userid' => $userid,
                'cutoff' => $cutoff,
            ],
            'timecreated DESC'
        );
    }

    /**
     * Check that a nudge action was logged for a user.
     *
     * @Then a nudge action :action should be logged for user :username
     * @param string $action The action type (info, primary_click, form_submit, snooze, checkbox, detail_expand)
     * @param string $username The username
     * @throws ExpectationException If the action was not logged
     */
    public function nudge_action_should_be_logged(string $action, string $username): void {
        global $DB;

        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);

        // Wait for async AJAX logging to complete with retry logic.
        $maxwait = 5000; // 5 seconds max.
        $interval = 500; // Check every 500ms.
        $waited = 0;

        while ($waited < $maxwait) {
            $this->getSession()->wait($interval);
            $waited += $interval;

            $records = $this->get_recent_nudge_action_logs($user->id);

            foreach ($records as $record) {
                $other = json_decode($record->other, true);
                if (isset($other['action']) && $other['action'] === $action) {
                    return; // Found matching action.
                }
            }
        }

        // Final check with detailed error message.
        $records = $this->get_recent_nudge_action_logs($user->id);

        if (empty($records)) {
            throw new ExpectationException(
                "No nudge_action_taken event found for user '$username' (in last 60 seconds)",
                $this->getSession()
            );
        }

        $foundactions = [];
        foreach ($records as $record) {
            $other = json_decode($record->other, true);
            if (isset($other['action'])) {
                $foundactions[] = $other['action'];
            }
        }

        throw new ExpectationException(
            "No nudge action '$action' found for user '$username'. Found actions: " . implode(', ', $foundactions),
            $this->getSession()
        );
    }

    /**
     * Check that a nudge action with specific context was logged for a user.
     *
     * @Then a nudge action :action with context :context should be logged for user :username
     * @param string $action The action type
     * @param string $context The action context
     * @param string $username The username
     * @throws ExpectationException If the action with context was not logged
     */
    public function nudge_action_with_context_should_be_logged(
        string $action,
        string $context,
        string $username
    ): void {
        global $DB;

        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);

        // Wait for async AJAX logging to complete with retry logic.
        $maxwait = 5000; // 5 seconds max.
        $interval = 500; // Check every 500ms.
        $waited = 0;

        while ($waited < $maxwait) {
            $this->getSession()->wait($interval);
            $waited += $interval;

            $records = $this->get_recent_nudge_action_logs($user->id);

            foreach ($records as $record) {
                $other = json_decode($record->other, true);
                if (isset($other['action']) && $other['action'] === $action) {
                    if (isset($other['actioncontext']) && $other['actioncontext'] === $context) {
                        return; // Found matching action with context.
                    }
                }
            }
        }

        // Final check with detailed error message.
        $records = $this->get_recent_nudge_action_logs($user->id);

        if (empty($records)) {
            throw new ExpectationException(
                "No nudge_action_taken events found for user '$username' (in last 60 seconds)",
                $this->getSession()
            );
        }

        $foundactions = [];
        foreach ($records as $record) {
            $other = json_decode($record->other, true);
            $foundactions[] = ($other['action'] ?? '?') . ':' . ($other['actioncontext'] ?? 'null');
        }

        throw new ExpectationException(
            "No nudge action '$action' with context '$context' found for user '$username'. " .
            "Found: " . implode(', ', $foundactions),
            $this->getSession()
        );
    }

    /**
     * Check that a nudge action for a specific nudge type was logged for a user.
     *
     * @Then a nudge action :action for nudge type :nudgetype should be logged for user :username
     * @param string $action The action type
     * @param string $nudgetype The nudge type
     * @param string $username The username
     * @throws ExpectationException If the action for nudge type was not logged
     */
    public function nudge_action_for_type_should_be_logged(
        string $action,
        string $nudgetype,
        string $username
    ): void {
        global $DB;

        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);

        // Wait for async AJAX logging to complete with retry logic.
        $maxwait = 5000; // 5 seconds max.
        $interval = 500; // Check every 500ms.
        $waited = 0;

        while ($waited < $maxwait) {
            $this->getSession()->wait($interval);
            $waited += $interval;

            $records = $this->get_recent_nudge_action_logs($user->id);

            foreach ($records as $record) {
                $other = json_decode($record->other, true);
                if (isset($other['action']) && $other['action'] === $action) {
                    if (isset($other['nudgetype']) && $other['nudgetype'] === $nudgetype) {
                        return; // Found matching action for nudge type.
                    }
                }
            }
        }

        // Final check with detailed error message.
        $records = $this->get_recent_nudge_action_logs($user->id);

        if (empty($records)) {
            throw new ExpectationException(
                "No nudge_action_taken events found for user '$username' (in last 60 seconds)",
                $this->getSession()
            );
        }

        $foundactions = [];
        foreach ($records as $record) {
            $other = json_decode($record->other, true);
            $foundactions[] = ($other['action'] ?? '?') . '@' . ($other['nudgetype'] ?? '?');
        }

        throw new ExpectationException(
            "No nudge action '$action' for nudge type '$nudgetype' found for user '$username'. " .
            "Found: " . implode(', ', $foundactions),
            $this->getSession()
        );
    }

    /**
     * Verify no nudge actions were logged for a user.
     *
     * @Then no nudge action should be logged for user :username
     * @param string $username The username
     * @throws ExpectationException If any nudge actions were logged
     */
    public function no_nudge_action_logged(string $username): void {
        global $DB;

        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);

        // Small delay to ensure any async logging would have completed.
        $this->getSession()->wait(1000);

        $records = $this->get_recent_nudge_action_logs($user->id);
        $count = count($records);

        if ($count > 0) {
            throw new ExpectationException(
                "Expected no nudge actions for user '$username', but found $count (in last 60 seconds)",
                $this->getSession()
            );
        }
    }

    /**
     * Count nudge actions logged for a user.
     *
     * @Then exactly :count nudge action(s) should be logged for user :username
     * @param int $count The expected count
     * @param string $username The username
     * @throws ExpectationException If the count doesn't match
     */
    public function nudge_action_count_should_be(int $count, string $username): void {
        global $DB;

        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);

        // Small delay to ensure async logging completes.
        $this->getSession()->wait(1000);

        $records = $this->get_recent_nudge_action_logs($user->id);
        $actual = count($records);

        if ($actual != $count) {
            throw new ExpectationException(
                "Expected $count nudge action(s) for user '$username', but found $actual (in last 60 seconds)",
                $this->getSession()
            );
        }
    }
}
