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
 * Module loaded by a rendered nudge_next_steps template.
 * Handles checkbox interactions and inline open link clicks.
 *
 * @module     block_nudger/nudge/next_steps
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {updateNudgeState, trackNudgeAction} from 'block_nudger/repository';
import {exception as displayException} from 'core/notification';
import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';

/**
 * Initialize the next steps nudge interaction.
 * @param {string} uniqid Unique identifier for this nudge instance
 * @param {number} nudgeid The nudge ID from database
 * @param {Object} infoContext Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, infoContext) {
    const container = document.getElementById(`block_nudger_next_steps-${uniqid}`);

    if (!container) {
        return;
    }

    // Initialize header with info button callback.
    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_next_steps-${uniqid}`, infoContext);
    });

    // Get all checkboxes in this nudge
    const checkboxes = container.querySelectorAll('.block_nudger_item_box_checkbox');

    checkboxes.forEach(checkbox => {
        checkbox.addEventListener('click', async(e) => {
            e.preventDefault();
            e.stopPropagation();

            const currentState = checkbox.dataset.checked === 'true';
            const newState = !currentState;

            // Get the parent item box
            const itemBox = checkbox.closest('.block_nudger_item_box');

            // Optimistically update UI
            checkbox.dataset.checked = newState.toString();
            const icon = checkbox.querySelector('i');
            if (newState) {
                icon.classList.remove('fa-square-o');
                icon.classList.add('fa-check-square-o');
                // Add checked state to the box
                itemBox.classList.add('block_nudger_item_box--checked');
            } else {
                icon.classList.remove('fa-check-square-o');
                icon.classList.add('fa-square-o');
                // Remove checked state from the box
                itemBox.classList.remove('block_nudger_item_box--checked');
            }

            // Build checked items object from all checkboxes
            const checkedItems = {};
            container.querySelectorAll('.block_nudger_item_box_checkbox').forEach(cb => {
                const type = cb.dataset.itemType;
                checkedItems[type] = cb.dataset.checked === 'true';
            });

            try {
                // Save to backend (also triggers nudge_action_taken event server-side).
                await updateNudgeState(parseInt(nudgeid), checkedItems);
            } catch (error) {
                // Revert UI on error
                checkbox.dataset.checked = currentState.toString();
                if (currentState) {
                    icon.classList.remove('fa-square-o');
                    icon.classList.add('fa-check-square-o');
                    itemBox.classList.add('block_nudger_item_box--checked');
                } else {
                    icon.classList.remove('fa-check-square-o');
                    icon.classList.add('fa-square-o');
                    itemBox.classList.remove('block_nudger_item_box--checked');
                }
                displayException(error);
            }
        });
    });

    // Make title clicks toggle the checkbox.
    const checkGroups = container.querySelectorAll('.block_nudger_item_box_check_group');
    checkGroups.forEach(group => {
        group.addEventListener('click', (e) => {
            // Don't double-fire if the checkbox button itself was clicked.
            if (e.target.closest('.block_nudger_item_box_checkbox')) {
                return;
            }
            const checkbox = group.querySelector('.block_nudger_item_box_checkbox');
            if (checkbox) {
                checkbox.click();
            }
        });
    });

    // Initialize visual state for already checked items
    checkboxes.forEach(checkbox => {
        const isChecked = checkbox.dataset.checked === 'true';
        if (isChecked) {
            const itemBox = checkbox.closest('.block_nudger_item_box');
            itemBox.classList.add('block_nudger_item_box--checked');
        }
    });

    // Track inline "Open" link clicks.
    const itemLinks = container.querySelectorAll('.block_nudger_item_box_open');
    itemLinks.forEach(link => {
        link.addEventListener('click', () => {
            const itemBox = link.closest('.block_nudger_item_box');
            const type = itemBox?.classList.contains('block_nudger_item_box--task') ? 'task' : 'material';
            trackNudgeAction(parseInt(nudgeid), 'primary_click', type).catch(() => {
                // Intentionally ignore tracking errors.
            });
        });
    });
}
