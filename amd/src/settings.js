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
 * Settings modal for nudge preferences (enable/disable per course).
 *
 * @module     block_nudger/settings
 * @copyright  2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import {get_string as getString} from 'core/str';
import {updateUserSettings, getHiddenNudgeTypes, unhideNudgeType} from './repository';
import Notification from 'core/notification';

/**
 * Open settings modal for nudge preferences.
 *
 * @param {number} courseid Course ID
 * @param {boolean} currentlyDisabled Current disabled state
 * @returns {Promise<void>}
 */
export async function openSettingsModal(courseid, currentlyDisabled) {
    // Generate a unique ID for this modal instance.
    const modalId = 'modal_' + Date.now();

    // Convert disabled state to enabled state for positive logic UI.
    const currentlyEnabled = !currentlyDisabled;

    // Fetch all language strings and hidden types in parallel.
    const [title, toggleActive, toggleInactive, hintDeactivate, hintActivate, explanation, saveText, noHiddenText,
        hiddenTypes] =
        await Promise.all([
            getString('pluginname', 'block_nudger'),
            getString('settings_toggle_active', 'block_nudger'),
            getString('settings_toggle_inactive', 'block_nudger'),
            getString('settings_toggle_hint_deactivate', 'block_nudger'),
            getString('settings_toggle_hint_activate', 'block_nudger'),
            getString('settings_enable_explanation', 'block_nudger'),
            getString('settings_done', 'block_nudger'),
            getString('settings_no_hidden_types', 'block_nudger'),
            getHiddenNudgeTypes(courseid).catch(() => []),
        ]);

    /* eslint-disable camelcase */
    const context = {
        uniqid: modalId,
        title: title,
        toggle_label: currentlyEnabled ? toggleActive : toggleInactive,
        toggle_hint: currentlyEnabled ? hintDeactivate : hintActivate,
        explanation: explanation,
        save_text: saveText,
        enabled: currentlyEnabled,
        hidden_types: hiddenTypes.length > 0 ? {types: hiddenTypes} : false,
    };
    /* eslint-enable camelcase */

    // Render modal template.
    const html = await Templates.render('block_nudger/components/settings_modal', context);

    // Create wrapper and insert HTML directly.
    const wrapper = document.createElement('div');
    wrapper.innerHTML = html;
    document.body.appendChild(wrapper);

    // Get the modal element from the wrapper.
    const modal = wrapper.querySelector('.block_nudger_settings_modal');
    const toggleInput = wrapper.querySelector('.block_nudger_toggle_input');
    const toggleRow = wrapper.querySelector('.block_nudger_toggle_row');

    if (!modal || !toggleInput || !toggleRow) {
        // eslint-disable-next-line no-console
        console.error('[block_nudger] Settings modal elements not found');
        return;
    }

    // Show modal.
    modal.removeAttribute('style');
    modal.style.display = 'flex';

    // Toggle row click handler (toggle the checkbox and update UI).
    // Strings are already fetched above, reuse them.
    toggleRow.addEventListener('click', () => {
        toggleInput.checked = !toggleInput.checked;
        toggleRow.classList.toggle('block_nudger_toggle_row--active', toggleInput.checked);

        // Update toggle label and hint text using pre-fetched strings.
        const labelEl = toggleRow.querySelector('.block_nudger_toggle_row_label');
        const hintEl = toggleRow.querySelector('.block_nudger_toggle_row_hint');
        if (labelEl) {
            labelEl.textContent = toggleInput.checked ? toggleActive : toggleInactive;
        }
        if (hintEl) {
            hintEl.textContent = toggleInput.checked ? hintDeactivate : hintActivate;
        }
    });

    // Close handlers.
    const closeButtons = modal.querySelectorAll('[data-action="close-modal"]');
    closeButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            modal.style.display = 'none';
            wrapper.remove();
        });
    });

    // Unhide handlers for hidden nudge types.
    const unhideButtons = modal.querySelectorAll('[data-action="unhide"]');
    unhideButtons.forEach(btn => {
        btn.addEventListener('click', async() => {
            const nudgetype = btn.dataset.nudgetype;
            btn.disabled = true;
            try {
                await unhideNudgeType(nudgetype, courseid);
                // Remove the row from the modal.
                const row = btn.closest('.block_nudger_hidden_type_row');
                if (row) {
                    row.remove();
                }
                // If no more hidden types, show empty message.
                const container = modal.querySelector('.block_nudger_hidden_types');
                if (container && !container.querySelector('.block_nudger_hidden_type_row')) {
                    // Remove any existing empty message first.
                    const existing = container.querySelector('.block_nudger_hidden_types_empty');
                    if (!existing) {
                        const emptyMsg = document.createElement('p');
                        emptyMsg.className = 'block_nudger_hidden_types_empty';
                        emptyMsg.textContent = noHiddenText;
                        container.appendChild(emptyMsg);
                    }
                }
            } catch (error) {
                btn.disabled = false;
                Notification.exception(error);
            }
        });
    });

    // Save handler.
    const saveButton = modal.querySelector('[data-action="save-settings"]');
    saveButton.addEventListener('click', async() => {
        // Invert: enabled (checked) means NOT disabled.
        const newDisabledState = !toggleInput.checked;

        try {
            await updateUserSettings(courseid, newDisabledState);
            modal.style.display = 'none';
            wrapper.remove();
            // Reload page to reflect new state.
            window.location.reload();
        } catch (error) {
            Notification.exception(error);
        }
    });
}
