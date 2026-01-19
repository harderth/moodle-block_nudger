/**
 * Nudge 9: Early Questions Encouragement
 *
 * @module     block_nudger/nudge/early_questions
 * @copyright  2025 Titus Harder
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['jquery', 'core/log', 'block_nudger/info_modal', 'block_nudger/nudge/nudge_header'],
    function($, Log, InfoModal, NudgeHeader) {
    'use strict';

    /**
     * Initialize the early questions nudge
     * @param {string} uniqid Unique identifier
     * @param {number} nudgeid Nudge ID
     * @param {number} courseid Course ID
     * @param {Object} infoContext Context data for info modal (from PHP)
     */
    const init = (uniqid, nudgeid, courseid, infoContext) => {
        Log.debug('block_nudger/nudge/early_questions: initialized for nudge ' + nudgeid + ' in course ' + courseid);

        if (NudgeHeader && NudgeHeader.init) {
            NudgeHeader.init(uniqid, async() => {
                await InfoModal.openModal(`block_nudger_info_modal_early_questions-${uniqid}`, infoContext);
            });
        }

        // Optional: Track button clicks for analytics
        const container = document.querySelector(`[data-nudgeid="${nudgeid}"]`);
        if (container) {
            container.querySelectorAll('[data-action^="early-questions-"]').forEach(button => {
                button.addEventListener('click', (e) => {
                    const action = e.currentTarget.getAttribute('data-action');
                    Log.debug('Early questions action: ' + action);
                });
            });
        }
    };

    return {
        init: init
    };
});
