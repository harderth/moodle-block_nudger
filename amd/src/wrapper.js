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
 * Code loaded by a rendered nudge_wrapper template, a container for displaying nudges in the block_nudger block.
 *
 * @module     block_nudger/wrapper
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import {getNudges, getTeamAgreement} from "./repository";
import Notification from 'core/notification';
import {openSettingsModal} from 'block_nudger/settings';
import {openModal} from 'block_nudger/info_modal';

/**
 * Tracks the uniqid given to this nudge wrapper
 */
export let wrapperid;
export let courseid;
let noticeTimer = null;

/**
 * Entrypoint into JavaScript, called by components/wrapper.mustache.
 * @param {string} uniqid
 * @param {int} courseId
 * @param {Object} infoContext Context data for wrapper info modal
 */
export async function init(uniqid, courseId, infoContext) {
    wrapperid = uniqid;
    courseid = courseId;

    // Check if disabled state - only init reactivate button.
    const wrapperEl = document.querySelector('.block_nudger_wrapper');
    const isDisabled = wrapperEl?.dataset?.disabled === 'true';

    // Initialize reactivate button (if present when disabled).
    const reactivateBtn = document.getElementById('block_nudger_reactivate_btn');
    if (reactivateBtn) {
        // Get courseid from data attribute if not passed (disabled state).
        const reactivateCourseid = wrapperEl?.dataset?.courseid || courseId;
        reactivateBtn.addEventListener('click', async(e) => {
            e.preventDefault();
            await openSettingsModal(parseInt(reactivateCourseid, 10), true);
        });
    }

    // Initialize wrapper info button.
    const infoBtn = document.getElementById('block_nudger_wrapper_info_button');
    if (infoBtn && infoContext) {
        infoBtn.addEventListener('click', async(e) => {
            e.preventDefault();

            // Show spinner while modal loads.
            const icon = infoBtn.querySelector('i');
            if (icon) {
                icon.className = 'fa fa-spinner fa-spin';
            }
            infoBtn.style.pointerEvents = 'none';

            try {
                await openModal('block_nudger_wrapper_info', infoContext);
            } finally {
                if (icon) {
                    icon.className = 'fa fa-circle-info';
                }
                infoBtn.style.pointerEvents = '';
            }
        });
    }

    // If disabled, don't initialize the rest of the UI.
    if (isDisabled) {
        return;
    }

    let nudgearea = document.getElementById('block_nudger_nudgearea');
    await refreshTeamAgreement();

    // Initialize settings button.
    const settingsBtn = document.getElementById('block_nudger_wrapper_cog_button');
    if (settingsBtn) {
        settingsBtn.addEventListener('click', async(e) => {
            e.preventDefault();

            // Show spinner while settings modal loads.
            const icon = settingsBtn.querySelector('i');
            if (icon) {
                icon.className = 'fa fa-spinner fa-spin';
            }
            settingsBtn.style.pointerEvents = 'none';

            try {
                // Get current disabled state from wrapper data attribute.
                const currentlyDisabled = wrapperEl?.dataset?.disabled === 'true' || false;
                await openSettingsModal(courseid, currentlyDisabled);
            } finally {
                // Restore icon.
                if (icon) {
                    icon.className = 'fa fa-gear';
                }
                settingsBtn.style.pointerEvents = '';
            }
        });
    }

    const loadingState = document.getElementById(`block_nudger_loading_state-${wrapperid}`);

    try {
        /**
         * Describe type of nudges so linter knows nudge.nudgetype exists.
         *
         * @type {Array<{nudgetype: string}>}
         */
        let nudges = JSON.parse(await getNudges(2, courseid));

        // Set count immediately to show/hide empty state before rendering.
        setNudgeCount(nudges.length);

        let promises = [];
        // Render all Nudges.
        nudges.forEach((nudge) => {
            promises.push(Templates.renderForPromise(`block_nudger/nudge_${nudge.nudgetype}`, nudge, undefined));
        });
        // When all nudges are rendered, insert them in order.
        const rendered = await Promise.all(promises);
        rendered.forEach(({html, js}) => {
            Templates.appendNodeContents(nudgearea, html, js);
        });
    } finally {
        // Always hide the loading spinner, even if fetching fails.
        if (loadingState) {
            loadingState.style.display = 'none';
        }
    }
}

/**
 * Shows a short notice directly under the header.
 * @param {string} title Optional nudge title to include in the message
 */
export function showDismissNotice(title = '') {
    const notice = document.getElementById('block_nudger_notice');
    if (!notice) {
        return;
    }
    const trimmedTitle = (title || '').trim();
    const textNode = notice.querySelector('.block_nudger_notice_text');
    if (textNode) {
        textNode.textContent = trimmedTitle || '-';
    }
    notice.style.display = 'block';
    if (noticeTimer) {
        clearTimeout(noticeTimer);
    }
    noticeTimer = setTimeout(() => {
        notice.style.display = 'none';
    }, 3000);
}

/**
 * Render the persistent team agreement area.
 */
export async function refreshTeamAgreement() {
    const agreementarea = document.getElementById('block_nudger_agreementarea');
    if (!agreementarea) {
        return;
    }

    try {
        const response = await getTeamAgreement();
        const data = JSON.parse(response);
        agreementarea.innerHTML = '';
        if (!data || !data.hasagreement) {
            return;
        }
        const {html, js} = await Templates.renderForPromise('block_nudger/components/team_agreement', data, undefined);
        Templates.appendNodeContents(agreementarea, html, js);
    } catch (error) {
        Notification.exception(error);
    }
}

/**
 * Updates the nudgecounter in HTML by counting actual nudges in the DOM.
 */
export function decreaseNudgeCount() {
    // Count actual nudges in the DOM instead of blindly decrementing.
    const nudgearea = document.getElementById('block_nudger_nudgearea');
    const actualNudges = nudgearea
        ? nudgearea.querySelectorAll('[data-nudger-type="nudge"]').length
        : 0;

    let badge = document.getElementById(`block_nudger_count_badge-${wrapperid}`);
    if (badge) {
        badge.dataset.nudgecount = String(actualNudges);
        badge.textContent = String(actualNudges);
    }
    toggleEmptyState(actualNudges === 0);
}

/**
 * Sets the nudgecounter in HTML.
 * @param {int} count
 */
function setNudgeCount(count) {
    let badge = document.getElementById(`block_nudger_count_badge-${wrapperid}`);
    if (!badge) {
        return;
    }
    badge.dataset.nudgecount = String(count);
    badge.textContent = String(count);
    toggleEmptyState(count === 0);
}

/**
 * Shows or hides the empty state in the active tab.
 * @param {boolean} show
 */
function toggleEmptyState(show) {
    const emptyState = document.getElementById(`block_nudger_empty_state-${wrapperid}`);
    if (!emptyState) {
        return;
    }
    emptyState.style.display = show ? 'flex' : 'none';
}
