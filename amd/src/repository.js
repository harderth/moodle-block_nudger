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
 * Bundles code for ajax calls.
 *
 * @module     block_nudger/repository
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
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

