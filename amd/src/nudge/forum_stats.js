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
 * Forum Stats Nudge (6) JavaScript module.
 *
 * Handles user interactions for the forum statistics nudge.
 *
 * @module     block_nudger/nudge/forum_stats
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {trackNudgeAction} from 'block_nudger/repository';
import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';

/**
 * Initialize the forum_stats nudge.
 *
 * @param {string} uniqid Unique ID for this nudge instance
 * @param {number} nudgeid Nudge database ID
 * @param {number} courseid Course ID
 * @param {Object} infoContext Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, courseid, infoContext) {
    const container = document.getElementById(`block_nudger_forum_stats-${uniqid}`);

    if (!container) {
        return;
    }

    // Initialize header with info button callback.
    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_forum_stats-${uniqid}`, infoContext);
    });

    // Track clicks on forum CTA button.
    const forumLink = container.querySelector('a[href*="forum"]');
    if (forumLink) {
        forumLink.addEventListener('click', () => {
            trackNudgeAction(parseInt(nudgeid), 'primary_click', 'forum').catch(() => {
                // Intentionally ignore tracking errors.
            });
        });
    }

    // Track clicks on relevant discussion links.
    const relevantLinks = container.querySelectorAll('.block_nudger_relevant_link');
    relevantLinks.forEach((link) => {
        link.addEventListener('click', () => {
            trackNudgeAction(parseInt(nudgeid), 'relevant_click', 'forum').catch(() => {
                // Intentionally ignore tracking errors.
            });
        });
    });
}
