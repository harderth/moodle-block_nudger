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
 * Module loaded by a rendered nudge_create_team template.
 * Handles saving and snoozing the team agreement.
 *
 * @module     block_nudger/nudge/create_team
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {dismissNudge, saveTeamAgreement, trackNudgeAction} from 'block_nudger/repository';
import {decreaseNudgeCount, refreshTeamAgreement} from 'block_nudger/wrapper';
import Notification from 'core/notification';
import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';

/**
 * Initialize the create team nudge interaction.
 * @param {string} uniqid Unique identifier for this nudge instance
 * @param {number} nudgeid The nudge ID from database
 * @param {Object} infoContext Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, infoContext) {
    const root = document.getElementById(`block_nudger_create_team-${uniqid}`);
    if (!root) {
        return;
    }

    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_create_team-${uniqid}`, infoContext);
    });

    const form = root.querySelector('form');
    const saveButton = root.querySelector('[data-action="save"]');
    const laterButton = root.querySelector('[data-action="later"]');

    const groupId = Number(root.dataset.groupid || 0);

    if (saveButton && form) {
        saveButton.addEventListener('click', async() => {
            if (!groupId) {
                // eslint-disable-next-line no-console
                console.error('[block_nudger] Missing group id for team agreement save.');
                return;
            }
            const notes = form.querySelector('textarea[name="notes"]').value.trim();
            const nextMeeting = form.querySelector('input[name="next_meeting"]').value.trim();

            // Track form submit (fire and forget).
            trackNudgeAction(nudgeid, 'form_submit', 'team_agreement').catch(() => {
                // Intentionally ignore tracking errors.
            });

            saveButton.disabled = true;
            if (laterButton) {
                laterButton.disabled = true;
            }

            try {
                await saveTeamAgreement(groupId, notes, nextMeeting);
                await dismissNudge(nudgeid);
                root.remove();
                decreaseNudgeCount();
                await refreshTeamAgreement();
            } catch (error) {
                Notification.exception(error);
            } finally {
                if (document.body.contains(saveButton)) {
                    saveButton.disabled = false;
                }
                if (laterButton && document.body.contains(laterButton)) {
                    laterButton.disabled = false;
                }
            }
        });
    }

    if (laterButton) {
        laterButton.addEventListener('click', async() => {
            if (!groupId) {
                // eslint-disable-next-line no-console
                console.error('[block_nudger] Missing group id for team agreement save.');
                return;
            }

            // Track snooze/later action (fire and forget).
            trackNudgeAction(nudgeid, 'snooze', 'team_agreement').catch(() => {
                // Intentionally ignore tracking errors.
            });

            laterButton.disabled = true;
            if (saveButton) {
                saveButton.disabled = true;
            }
            try {
                // Save empty agreement so the team agreement component stays visible.
                await saveTeamAgreement(groupId, '', '');
                await dismissNudge(nudgeid);
                root.remove();
                decreaseNudgeCount();
                await refreshTeamAgreement();
            } catch (error) {
                Notification.exception(error);
            } finally {
                if (document.body.contains(laterButton)) {
                    laterButton.disabled = false;
                }
                if (saveButton && document.body.contains(saveButton)) {
                    saveButton.disabled = false;
                }
            }
        });
    }
}
