/**
 * Bundles code for ajax calls.
 * @module block_nudger/repository
 */

import {call as makeCalls} from 'core/ajax';

/**
 * Calls the server to update a nudge status when dismissed.
 * @param {string} nudgeId the id of the nudge to edit.
 * Usually retrieved from a data-attribute inside the nudge
 * @returns {Promise}
 */
export const dismissNudge = (nudgeId) => makeCalls([{
    methodname: 'block_nudger_dismiss_nudge', args: {nudgeid: nudgeId},
}])[0];

/**
 * Calls the server to get nudge data.
 * @param {int} limit The number of nudges go get from the server.
 * @returns {Promise}
 */
export const getNudges = (limit) => makeCalls([{
    methodname: 'block_nudger_read_nudge', args: {limit: limit},
}])[0];
