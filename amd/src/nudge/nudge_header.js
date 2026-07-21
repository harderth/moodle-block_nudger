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
 * Module reused across nudge types in their header. Handles setting up interaction (e.g. dismissing a nudge).
 *
 * @module     block_nudger/nudge/nudge_header
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {dismissNudge, trackNudgeAction} from "../repository";
import {decreaseNudgeCount, showDismissNotice} from "../wrapper";

/**
 * Gets called whenever a nudge header is rendered to set up interaction.
 * @param {string} uniqid Unique nudge instance ID
 * @param {Function|null} onInfoClick Optional callback for info button click
 */
export function init(uniqid, onInfoClick = null) {
    // Existing close button logic.
    let close = document.getElementById(`block_nudger_nudge_close_button-${uniqid}`);
    if (close) {
        close.addEventListener('click', async() => {
            // Get the closest surrounding nudge, read its nudgeid, and remove it from DOM.
            // Finally update the counter in wrapper.
            const closestNudge = close.closest('[data-nudger-type="nudge"]');
            const titleElement = closestNudge
                ? closestNudge.querySelector('.block_nudger_nudge_title')
                : null;
            const title = titleElement ? titleElement.textContent : '';
            await dismissNudge(closestNudge.dataset.nudgeid);
            closestNudge.remove();
            decreaseNudgeCount();
            showDismissNotice(title);
        });
    }

    // Info button logic.
    const infoButton = document.getElementById(`block_nudger_nudge_info_button-${uniqid}`);
    if (infoButton && onInfoClick) {
        infoButton.addEventListener('click', async(e) => {
            e.preventDefault();

            // Track info click (fire and forget).
            const nudgeEl = infoButton.closest('[data-nudger-type="nudge"]');
            const nudgeId = nudgeEl?.dataset.nudgeid;
            if (nudgeId) {
                trackNudgeAction(parseInt(nudgeId, 10), 'info').catch(() => {
                    // Intentionally ignore tracking errors.
                });
            }

            // Show spinner while modal loads.
            const icon = infoButton.querySelector('i');
            if (icon) {
                icon.className = 'fa fa-spinner fa-spin';
            }
            infoButton.disabled = true;

            try {
                await onInfoClick();
            } finally {
                // Restore icon.
                if (icon) {
                    icon.className = 'fa fa-circle-info';
                }
                infoButton.disabled = false;
            }
        });
    }

}
