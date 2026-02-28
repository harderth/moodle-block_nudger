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
 * @param {int} courseid The course ID to fetch nudges for.
 * @returns {Promise}
 */
export const getNudges = (limit, courseid) => makeCalls([{
    methodname: 'block_nudger_read_nudge', args: {limit: limit, courseid: courseid},
}])[0];

/**
 * Calls the server to get welcome_back detail items.
 * @param {int} nudgeid The ID of the nudge.
 * @param {string} type The type of items (materials, forum).
 * @returns {Promise}
 */
export const getWelcomeBackDetail = (nudgeid, type) => makeCalls([{
    methodname: 'block_nudger_get_welcome_back_detail', args: {nudgeid: nudgeid, type: type},
}])[0];

/**
 * Updates checkbox state for a nudge.
 * @param {int} nudgeId The nudge ID.
 * @param {object} checkedItems Object with checkbox states.
 * @returns {Promise}
 */
export const updateNudgeState = (nudgeId, checkedItems) => makeCalls([{
    methodname: 'block_nudger_update_nudge_state',
    args: {
        nudgeid: nudgeId,
        checkeditems: JSON.stringify(checkedItems),
    },
}])[0];

/**
 * Calls the server to get the current team agreement.
 * @returns {Promise}
 */
export const getTeamAgreement = () => makeCalls([{
    methodname: 'block_nudger_read_team_agreement',
    args: {},
}])[0];

/**
 * Calls the server to save a team agreement.
 * @param {number} groupId Group ID
 * @param {string} notes Shared team notes
 * @param {string} nextMeeting Next meeting time
 * @returns {Promise}
 */
export const saveTeamAgreement = (groupId, notes, nextMeeting) => makeCalls([{
    methodname: 'block_nudger_save_team_agreement',
    args: {
        groupid: groupId,
        notes: notes,
        nextmeeting: nextMeeting,
    },
}])[0];

/**
 * Saves exam settings (date and type) for a user in a course.
 * @param {number} courseId Course ID
 * @param {number} examDate Exam date as Unix timestamp
 * @param {string} examType Exam type (klausur or portfolio)
 * @returns {Promise}
 */
export const saveExamSettings = (courseId, examDate, examType) => makeCalls([{
    methodname: 'block_nudger_save_exam_settings',
    args: {
        courseid: courseId,
        examdate: examDate,
        examtype: examType,
    },
}])[0];

/**
 * Calls the server to dismiss the team agreement card for a user.
 * @param {number} groupId Group ID
 * @returns {Promise}
 */
export const dismissTeamAgreement = (groupId) => makeCalls([{
    methodname: 'block_nudger_dismiss_team_agreement',
    args: {
        groupid: groupId,
    },
}])[0];

/**
 * Update user nudge settings for a course.
 * @param {number} courseid Course ID
 * @param {boolean} disabled Disabled state (true = disabled, false = enabled)
 * @returns {Promise}
 */
export const updateUserSettings = (courseid, disabled) => makeCalls([{
    methodname: 'block_nudger_update_user_settings',
    args: {
        courseid: courseid,
        disabled: disabled ? 1 : 0,
    },
}])[0];

/**
 * Track a user action on a nudge.
 * @param {number} nudgeId The nudge ID
 * @param {string} action The action type
 * @param {string|null} context Optional context data
 * @returns {Promise}
 */
export const trackNudgeAction = (nudgeId, action, context = null) => makeCalls([{
    methodname: 'block_nudger_track_nudge_action',
    args: {
        nudgeid: nudgeId,
        action: action,
        context: context,
    },
}])[0];

/**
 * Calls the server to hide a nudge type permanently for a course.
 * @param {string} nudgetype The type of nudge to hide
 * @param {number} courseid The course ID
 * @returns {Promise}
 */
export const hideNudgePermanently = (nudgetype, courseid) => makeCalls([{
    methodname: 'block_nudger_hide_nudge_permanently',
    args: {nudgetype, courseid},
}])[0];

/**
 * Calls the server to unhide a previously hidden nudge type for a course.
 * @param {string} nudgetype The type of nudge to unhide
 * @param {number} courseid The course ID
 * @returns {Promise}
 */
export const unhideNudgeType = (nudgetype, courseid) => makeCalls([{
    methodname: 'block_nudger_unhide_nudge_type',
    args: {nudgetype, courseid},
}])[0];

/**
 * Calls the server to get all permanently hidden nudge types for a course.
 * @param {number} courseid The course ID
 * @returns {Promise}
 */
export const getHiddenNudgeTypes = (courseid) => makeCalls([{
    methodname: 'block_nudger_get_hidden_nudge_types',
    args: {courseid},
}])[0];
