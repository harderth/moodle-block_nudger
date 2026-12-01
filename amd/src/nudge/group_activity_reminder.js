// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * JavaScript for group activity reminder nudge.
 *
 * Handles interaction for Nudge 4: Group Activity Reminder
 * - Forum button: Dismisses nudge and navigates to forum
 *
 * @module      block_nudger/nudge/group_activity_reminder
 * @copyright   2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {dismissNudge, trackNudgeAction} from 'block_nudger/repository';
import {decreaseNudgeCount} from 'block_nudger/wrapper';
import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';

/**
 * Initialize the group activity reminder nudge.
 *
 * @param {string} uniqid - Unique identifier for this nudge instance
 * @param {number} nudgeid - Database ID of the nudge
 * @param {Object} infoContext - Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, infoContext) {
    const root = document.getElementById(`block_nudger_group_activity_reminder-${uniqid}`);
    if (!root) {
        return;
    }

    // Initialize header with info button callback.
    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_group_activity_reminder-${uniqid}`, infoContext);
    });

    const forumButton = root.querySelector('[data-action="forum"]');

    // Forum button: Dismiss nudge and navigate to forum.
    if (forumButton) {
        forumButton.addEventListener('click', async() => {
            // Track primary click (fire and forget).
            trackNudgeAction(nudgeid, 'primary_click', 'forum').catch(() => {
                // Intentionally ignore tracking errors.
            });

            // Don't prevent default - let link navigate.
            // But dismiss nudge in background.
            try {
                await dismissNudge(nudgeid);
                root.remove();
                decreaseNudgeCount();
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error('[block_nudger] Error dismissing nudge:', error);
            }
        });
    }
}
