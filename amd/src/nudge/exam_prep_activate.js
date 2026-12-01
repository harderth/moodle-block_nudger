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
 * Module for exam_prep_activate nudge (Nudge 5.0).
 * Handles saving exam settings and snoozing.
 *
 * @module     block_nudger/nudge/exam_prep_activate
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {dismissNudge, saveExamSettings, updateNudgeState, trackNudgeAction} from 'block_nudger/repository';
import {decreaseNudgeCount} from 'block_nudger/wrapper';
import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';
import {getString} from 'core/str';

/**
 * Initialize the exam prep activate nudge interaction.
 * @param {string} uniqid Unique identifier for this nudge instance
 * @param {number} nudgeid The nudge ID from database
 * @param {number} courseid The course ID
 * @param {Object} infoContext Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, courseid, infoContext) {
    const root = document.getElementById(`block_nudger_exam_prep_activate-${uniqid}`);
    if (!root) {
        return;
    }

    // Initialize header with info button callback.
    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_exam_prep_activate-${uniqid}`, infoContext);
    });

    const form = root.querySelector('form');
    const saveButton = root.querySelector('[data-action="save"]');
    const laterButton = root.querySelector('[data-action="later"]');
    const snoozeUntil = Number(root.dataset.snoozeuntil || 0);

    if (saveButton && form) {
        saveButton.addEventListener('click', async() => {
            const dateInput = form.querySelector('input[name="exam_date"]');
            const typeInput = form.querySelector('input[name="exam_type"]:checked');

            // Validation.
            if (!dateInput.value) {
                dateInput.focus();
                dateInput.classList.add('is-invalid');
                return;
            }
            dateInput.classList.remove('is-invalid');

            if (!typeInput) {
                // Highlight radio buttons.
                const radioGroup = form.querySelector('.block_nudger_radio_group');
                if (radioGroup) {
                    radioGroup.classList.add('is-invalid');
                }
                return;
            }
            const radioGroup = form.querySelector('.block_nudger_radio_group');
            if (radioGroup) {
                radioGroup.classList.remove('is-invalid');
            }

            // Convert date to Unix timestamp.
            const examDate = Math.floor(new Date(dateInput.value).getTime() / 1000);
            const examType = typeInput.value;

            // Track form submit (fire and forget).
            trackNudgeAction(nudgeid, 'form_submit', examType).catch(() => {
                // Intentionally ignore tracking errors.
            });

            saveButton.disabled = true;
            if (laterButton) {
                laterButton.disabled = true;
            }

            try {
                await saveExamSettings(courseid, examDate, examType);
                await dismissNudge(nudgeid);
                root.remove();
                decreaseNudgeCount();
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error('[block_nudger] Error saving exam settings:', error);

                // Show user-friendly error message.
                let errorKey = 'exam_prep_error_save_failed';
                if (error?.debuginfo?.includes('past') || error?.message?.includes('past')) {
                    errorKey = 'exam_prep_error_date_past';
                    dateInput.classList.add('is-invalid');
                }

                const errorMsg = await getString(errorKey, 'block_nudger');
                let errorDiv = root.querySelector('.block_nudger_error');
                if (!errorDiv) {
                    errorDiv = document.createElement('div');
                    errorDiv.className = 'block_nudger_error alert alert-danger mt-2';
                    form.appendChild(errorDiv);
                }
                errorDiv.textContent = errorMsg;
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
            // Track snooze (fire and forget).
            trackNudgeAction(nudgeid, 'snooze').catch(() => {
                // Intentionally ignore tracking errors.
            });

            laterButton.disabled = true;
            if (saveButton) {
                saveButton.disabled = true;
            }
            try {
                // Snooze for 7 days (time-based, not login-based).
                // eslint-disable-next-line camelcase
                await updateNudgeState(nudgeid, {snooze_until: snoozeUntil});
                root.remove();
                decreaseNudgeCount();
            } catch (error) {
                // eslint-disable-next-line no-console
                console.error('[block_nudger] Error snoozing exam prep:', error);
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
