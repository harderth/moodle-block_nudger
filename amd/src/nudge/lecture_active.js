/**
 * JavaScript module for Nudge 10: Lecture Active.
 *
 * Initializes the lecture active nudge. The dismiss functionality
 * is handled by the nudge_header component, so minimal logic is needed here.
 *
 * @module block_nudger/nudge/lecture_active
 * @copyright 2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';

/**
 * Initialize the lecture_active nudge.
 *
 * @param {string} uniqid - Unique identifier for this nudge instance
 * @param {number} nudgeid - Database ID of the nudge (unused but required by interface)
 * @param {number} courseid - Course ID (unused but required by interface)
 * @param {Object} infoContext - Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, courseid, infoContext) { // eslint-disable-line no-unused-vars
    const container = document.getElementById(`block_nudger_lecture_active-${uniqid}`);

    if (!container) {
        return;
    }

    // Initialize header with info button callback.
    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_lecture_active-${uniqid}`, infoContext);
    });

    // Optional: Add analytics tracking here if needed in the future.
}
