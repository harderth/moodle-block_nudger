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
 * Module loaded by the persistent team agreement template.
 *
 * @module     block_nudger/team_agreement
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {dismissTeamAgreement, saveTeamAgreement} from 'block_nudger/repository';
import {refreshTeamAgreement} from 'block_nudger/wrapper';
import Notification from 'core/notification';
import {openModal} from 'block_nudger/info_modal';

/**
 * Initialize the persistent team agreement interaction.
 * @param {string} uniqid Unique identifier for this agreement instance
 * @param {Object} infoContext Context data for info modal (from PHP)
 */
export function init(uniqid, infoContext = {}) {
    const root = document.getElementById(`block_nudger_team_agreement-${uniqid}`);
    if (!root) {
        return;
    }

    const toggleButton = root.querySelector('[data-action="toggle"]');
    const menuButton = root.querySelector('[data-action="menu"]');
    const infoButton = root.querySelector('[data-action="info"]');
    const dismissButton = root.querySelector('[data-action="dismiss"]');
    const editButton = root.querySelector('[data-action="edit"]');
    const form = root.querySelector('form');
    const cancelButton = root.querySelector('[data-action="cancel"]');
    const saveButton = root.querySelector('[data-action="save"]');

    const groupId = Number(root.dataset.groupid || 0);
    const loginMarker = Number(root.dataset.loginmarker || 0);
    const storageKey = (groupId && loginMarker)
        ? `block_nudger_team_agreement_collapsed_${groupId}_${loginMarker}`
        : null;
    const closeMenu = () => {
        root.classList.remove('is-menu-open');
    };
    const persistCollapsedState = () => {
        if (!storageKey) {
            return;
        }
        const isCollapsed = root.classList.contains('block_nudger_team_agreement--collapsed');
        sessionStorage.setItem(storageKey, isCollapsed ? 'collapsed' : 'expanded');
    };
    const applyStoredState = () => {
        if (!storageKey) {
            return;
        }
        const storedState = sessionStorage.getItem(storageKey);
        if (storedState === 'expanded') {
            root.classList.remove('block_nudger_team_agreement--collapsed');
        } else if (storedState === 'collapsed') {
            root.classList.add('block_nudger_team_agreement--collapsed');
        }
    };

    applyStoredState();

    if (menuButton) {
        menuButton.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            root.classList.toggle('is-menu-open');
        });
    }

    document.addEventListener('click', (event) => {
        if (!root.contains(event.target)) {
            closeMenu();
        }
    });

    if (toggleButton) {
        toggleButton.addEventListener('click', () => {
            if (root.classList.contains('is-editing')) {
                return;
            }
            closeMenu();
            root.classList.toggle('block_nudger_team_agreement--collapsed');
            persistCollapsedState();
        });
    }

    if (editButton && form) {
        editButton.addEventListener('click', () => {
            closeMenu();
            root.classList.remove('block_nudger_team_agreement--collapsed');
            root.classList.add('is-editing');
            persistCollapsedState();
        });
    }

    if (cancelButton) {
        cancelButton.addEventListener('click', () => {
            closeMenu();
            root.classList.remove('is-editing');
        });
    }

    if (infoButton) {
        infoButton.addEventListener('click', async() => {
            closeMenu();
            await openModal(`block_nudger_info_modal_team_agreement-${uniqid}`, infoContext);
        });
    }

    if (dismissButton) {
        dismissButton.addEventListener('click', async() => {
            closeMenu();
            if (!groupId) {
                // eslint-disable-next-line no-console
                console.error('[block_nudger] Missing group id for team agreement dismiss.');
                return;
            }
            try {
                await dismissTeamAgreement(groupId);
                root.remove();
            } catch (error) {
                Notification.exception(error);
            }
        });
    }

    if (saveButton && form) {
        saveButton.addEventListener('click', async() => {
            if (!groupId) {
                // eslint-disable-next-line no-console
                console.error('[block_nudger] Missing group id for team agreement update.');
                return;
            }
            const notes = form.querySelector('textarea[name="notes"]').value.trim();
            const nextMeeting = form.querySelector('input[name="next_meeting"]').value.trim();

            saveButton.disabled = true;
            if (cancelButton) {
                cancelButton.disabled = true;
            }
            try {
                await saveTeamAgreement(groupId, notes, nextMeeting);
                await refreshTeamAgreement();
            } catch (error) {
                Notification.exception(error);
            } finally {
                if (document.body.contains(saveButton)) {
                    saveButton.disabled = false;
                }
                if (cancelButton && document.body.contains(cancelButton)) {
                    cancelButton.disabled = false;
                }
            }
        });
    }
}
