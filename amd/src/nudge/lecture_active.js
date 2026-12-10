// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * JavaScript module for Nudge 10: Lecture Active.
 *
 * Initializes the lecture active nudge. The dismiss functionality
 * is handled by the nudge_header component, so minimal logic is needed here.
 *
 * @module block_nudger/nudge/lecture_active
 * @copyright 2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {trackNudgeAction} from 'block_nudger/repository';
import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';

/**
 * Initialize the lecture_active nudge.
 *
 * @param {string} uniqid - Unique identifier for this nudge instance
 * @param {number} nudgeid - Database ID of the nudge
 * @param {number} courseid - Course ID
 * @param {Object} infoContext - Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, courseid, infoContext) {
    const container = document.getElementById(`block_nudger_lecture_active-${uniqid}`);

    if (!container) {
        return;
    }

    // Initialize header with info button callback.
    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_lecture_active-${uniqid}`, infoContext);
    });

    // Track clicks on forum link.
    const forumLink = container.querySelector('.block_nudger_btn--primary');
    if (forumLink) {
        forumLink.addEventListener('click', () => {
            trackNudgeAction(parseInt(nudgeid), 'primary_click', 'forum').catch(() => {
                // Intentionally ignore tracking errors.
            });
        });
    }
}
