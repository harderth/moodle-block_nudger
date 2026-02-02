/**
 * Module loaded by a rendered nudge_create_team template.
 * Handles saving and snoozing the team agreement.
 *
 * @module block_nudger/nudge/create_team
 */

import {dismissNudge, saveTeamAgreement, trackNudgeAction} from 'block_nudger/repository';
import {decreaseNudgeCount, refreshTeamAgreement} from 'block_nudger/wrapper';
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
            const goal = form.querySelector('textarea[name="goal"]').value.trim();
            const responsibilities = form.querySelector('textarea[name="responsibilities"]').value.trim();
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
                await saveTeamAgreement(groupId, goal, responsibilities, nextMeeting);
                await dismissNudge(nudgeid);
                root.remove();
                decreaseNudgeCount();
                await refreshTeamAgreement();
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error('[block_nudger] Error saving team agreement:', error);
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
                await saveTeamAgreement(groupId, '', '', '');
                await dismissNudge(nudgeid);
                root.remove();
                decreaseNudgeCount();
                await refreshTeamAgreement();
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error('[block_nudger] Error saving empty team agreement:', error);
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
