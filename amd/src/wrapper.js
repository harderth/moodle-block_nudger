/**
 * Code loaded by a rendered nudge_wrapper template, a container for displaying nudges in the block_nudger block.
 * @module block_nudger/wrapper
 */

import Templates from 'core/templates';
import {getNudges} from "./repository";

/**
 * Tracks the uniqid given to this nudge wrapper
 */
export let wrapperid;

/**
 * Entrypoint into JavaScript, called by components/wrapper.mustache.
 * @param {string} uniqid
 */
export async function init(uniqid) {
    wrapperid = uniqid;
    let nudgearea = document.getElementById('block_nudger_nudgearea');
    /**
     * Describe type of nudges so linter knows nudge.nudgetype exists.
     *
     * @type {Array<{nudgetype: string}>}
     */
    let nudges = JSON.parse(await getNudges(3));
    let promises = [];
    // Render all Nudges.
    nudges.forEach((nudge) => {
        promises.push(Templates.renderForPromise(`block_nudger/nudge_${nudge.nudgetype}`, nudge, undefined));
    });
    // When all nudges are rendered, insert them in order.
    const rendered = await Promise.all(promises);
    rendered.forEach(({html, js}) => {
        Templates.appendNodeContents(nudgearea, html, js);
    });
    setNudgeCount(nudges.length);
}

/**
 * Updates the nudgecounter in HTML.
 */
export function decreaseNudgeCount() {
    let display = document.getElementById(`block_nudger_active_nudges-${wrapperid}`);
    let span = display.querySelector("span");
    span.textContent = span.textContent.replace(/\d+/, --display.dataset.nudgecount);
}

/**
 * Sets the nudgecounter in HTML.
 * @param {int} count
 */
function setNudgeCount(count) {
    let display = document.getElementById(`block_nudger_active_nudges-${wrapperid}`);
    let span = display.querySelector("span");
    display.dataset.nudgecount = String(count);
    span.textContent = span.textContent.replace(/\d+/, count);
}
