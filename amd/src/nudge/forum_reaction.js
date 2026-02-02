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
 * Forum Reaction Nudge (8) JavaScript module.
 *
 * Handles user interactions for the forum reaction encouragement nudge.
 * No special interaction needed - dismiss is handled by nudge_header partial.
 *
 * @module     block_nudger/nudge/forum_reaction
 * @copyright  2025 Thorleif Harder <hardert@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {trackNudgeAction} from 'block_nudger/repository';
import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';

/**
 * Initialize the forum_reaction nudge.
 *
 * @param {string} uniqid Unique ID for this nudge instance
 * @param {number} nudgeid Nudge database ID
 * @param {number} courseid Course ID
 * @param {Object} infoContext Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, courseid, infoContext) {
    const container = document.getElementById(`block_nudger_forum_reaction-${uniqid}`);

    if (!container) {
        return;
    }

    // Initialize header with info button callback.
    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_forum_reaction-${uniqid}`, infoContext);
    });

    // Track clicks on discussion link and ask question button.
    const discussionLink = container.querySelector('a[href*="discuss"]');
    if (discussionLink) {
        discussionLink.addEventListener('click', () => {
            trackNudgeAction(parseInt(nudgeid), 'primary_click', 'discussion').catch(() => {
                // Intentionally ignore tracking errors.
            });
        });
    }

    const askLink = container.querySelector('a[href*="forum"]');
    if (askLink && askLink !== discussionLink) {
        askLink.addEventListener('click', () => {
            trackNudgeAction(parseInt(nudgeid), 'primary_click', 'ask_question').catch(() => {
                // Intentionally ignore tracking errors.
            });
        });
    }
}
