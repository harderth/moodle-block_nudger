/**
 * Module reused across nudge types in their header. Handles setting up interaction (e.g. dismissing a nudge).
 * @module block_nudger/nudge/nudge_header
 */

import {dismissNudge} from "../repository";
import {decreaseNudgeCount} from "../wrapper";

/**
 * Gets called whenever a nudge header is rendered to set up interaction
 * @param {string} uniqid
 */
export function init(uniqid) {
    let close = document.getElementById(`block_nudger_nudge_close_button-${uniqid}`);
    if (close) {
        close.addEventListener('click', async() => {
            // Get the closest surrounding nudge, read its nudgeid, and remove it from DOM.
            // Finally update the counter in wrapper.
            const closestNudge = close.closest('[data-nudger-type="nudge"]');
            await dismissNudge(closestNudge.dataset.nudgeid);
            closestNudge.remove();
            decreaseNudgeCount();
        });
    }
}
