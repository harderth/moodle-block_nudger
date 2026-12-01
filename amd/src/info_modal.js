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
 * Info modal module - reusable modal for displaying nudge information.
 *
 * @module     block_nudger/info_modal
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import {get_string as getString} from 'core/str';

// Store currently open modal for focus trap.
let currentModal = null;
let previousFocus = null;

/**
 * Open an info modal with the provided data.
 *
 * @param {string} modalId Unique modal ID
 * @param {Object} context Context data for modal template
 * @returns {Promise<void>}
 */
export async function openModal(modalId, context) {
    // Fetch missing default strings in parallel to avoid sequential network roundtrips.
    const needsTitle = !context.title;
    const needsFooter = !context.footerText && !context.footer_text;
    if (needsTitle || needsFooter) {
        const [defaultTitle, defaultFooter] = await Promise.all([
            needsTitle ? getString('info_modal_title', 'block_nudger') : Promise.resolve(null),
            needsFooter ? getString('info_modal_footer', 'block_nudger') : Promise.resolve(null),
        ]);
        if (needsTitle) {
            context.title = defaultTitle;
        }
        if (needsFooter) {
            context.footerText = defaultFooter;
        }
    }

    // Ensure modalId is set (use camelCase internally, convert to snake_case for template).
    const modalIdKey = modalId;

    // Set section flags based on data presence (use camelCase internally).
    const hasDataSection = !!(context.dataSection?.items || context.data_section?.items);
    const hasPurposeSection = !!(context.purposeSection?.content || context.purpose_section?.content);
    const hasNoticeSection = !!(context.noticeSection?.content || context.notice_section?.content);

    // Convert to template format (snake_case for Mustache).
    /* eslint-disable camelcase */
    const templateContext = {
        ...context,
        modal_id: modalIdKey,
        footer_text: context.footerText || context.footer_text,
        has_data_section: hasDataSection,
        has_purpose_section: hasPurposeSection,
        has_notice_section: hasNoticeSection,
        data_section: context.dataSection || context.data_section,
        purpose_section: context.purposeSection || context.purpose_section,
        notice_section: context.noticeSection || context.notice_section
    };
    /* eslint-enable camelcase */

    // Check if modal already exists in DOM.
    let modal = document.getElementById(modalId);

    if (!modal) {
        // Render and insert modal.
        const {html} = await Templates.renderForPromise('block_nudger/components/info_modal', templateContext);
        document.body.insertAdjacentHTML('beforeend', html);
        modal = document.getElementById(modalId);

        // Set up event listeners.
        setupModalListeners(modal);
    }

    // Store previous focus for restoration.
    previousFocus = document.activeElement;
    currentModal = modal;

    // Show modal with animation.
    modal.style.display = 'flex';
    document.body.classList.add('block_nudger_modal_open');

    // Focus first focusable element (close button).
    requestAnimationFrame(() => {
        const closeButton = modal.querySelector('[data-action="close-modal"]');
        if (closeButton) {
            closeButton.focus();
        }
    });

    // Set up focus trap.
    setupFocusTrap(modal);
}

/**
 * Close the currently open modal.
 */
export function closeModal() {
    if (!currentModal) {
        return;
    }

    currentModal.style.display = 'none';
    document.body.classList.remove('block_nudger_modal_open');

    // Restore focus to trigger button.
    if (previousFocus) {
        previousFocus.focus();
    }

    currentModal = null;
    previousFocus = null;
}

/**
 * Set up event listeners for a modal.
 *
 * @param {HTMLElement} modal The modal element
 */
function setupModalListeners(modal) {
    // Close button and overlay clicks.
    modal.querySelectorAll('[data-action="close-modal"]').forEach(element => {
        element.addEventListener('click', (e) => {
            e.preventDefault();
            closeModal();
        });
    });

    // ESC key to close.
    modal.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            closeModal();
        }
    });
}

/**
 * Set up focus trap within modal.
 *
 * @param {HTMLElement} modal The modal element
 */
function setupFocusTrap(modal) {
    const container = modal.querySelector('.block_nudger_info_modal_container');
    if (!container) {
        return;
    }

    // Get all focusable elements.
    const focusableSelector = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
    const focusableElements = container.querySelectorAll(focusableSelector);

    if (focusableElements.length === 0) {
        return;
    }

    const firstFocusable = focusableElements[0];
    const lastFocusable = focusableElements[focusableElements.length - 1];

    // Trap focus on TAB.
    const handleTab = (e) => {
        if (e.key !== 'Tab') {
            return;
        }

        if (e.shiftKey) {
            // Shift+Tab.
            if (document.activeElement === firstFocusable) {
                e.preventDefault();
                lastFocusable.focus();
            }
        } else {
            // Tab.
            if (document.activeElement === lastFocusable) {
                e.preventDefault();
                firstFocusable.focus();
            }
        }
    };

    container.addEventListener('keydown', handleTab);
}

/**
 * Initialize info modal functionality for a specific button.
 *
 * @param {string} buttonId Button element ID
 * @param {string} modalId Modal element ID
 * @param {Object} context Context data for modal
 */
export function initButton(buttonId, modalId, context) {
    const button = document.getElementById(buttonId);
    if (!button) {
        return;
    }

    button.addEventListener('click', async(e) => {
        e.preventDefault();
        await openModal(modalId, context);
    });
}
