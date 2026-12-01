/**
 * Nudge 9: Early Questions Encouragement
 *
 * @module     block_nudger/nudge/early_questions
 * @copyright  2025 Thorleif Harder
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {trackNudgeAction} from 'block_nudger/repository';
import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';

/**
 * Initialize the early questions nudge
 * @param {string} uniqid Unique identifier
 * @param {number} nudgeid Nudge ID
 * @param {number} courseid Course ID
 * @param {Object} infoContext Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, courseid, infoContext) {
    const container = document.querySelector(`[data-nudgeid="${nudgeid}"]`);

    if (!container) {
        return;
    }

    // Initialize header with info button callback.
    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_early_questions-${uniqid}`, infoContext);
    });

    // Track button clicks for analytics.
    container.querySelectorAll('[data-action^="early-questions-"]').forEach(button => {
        button.addEventListener('click', () => {
            const action = button.getAttribute('data-action');
            // Map data-action to meaningful context: early-questions-forum -> forum, early-questions-profile -> profile.
            const context = action.replace('early-questions-', '');
            trackNudgeAction(parseInt(nudgeid), 'primary_click', context).catch(() => {
                // Intentionally ignore tracking errors.
            });
        });
    });
}
