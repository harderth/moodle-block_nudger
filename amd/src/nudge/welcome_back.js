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
 * Module loaded by a rendered nudge_welcome_back template.
 * Handles inline detail view toggle for materials/forum.
 *
 * @module     block_nudger/nudge/welcome_back
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getWelcomeBackDetail, trackNudgeAction} from 'block_nudger/repository';
import Templates from 'core/templates';
import {get_string as getString} from 'core/str';
import Notification from 'core/notification';
import {openModal} from 'block_nudger/info_modal';
import {init as initHeader} from 'block_nudger/nudge/nudge_header';

/**
 * Initialize the welcome back nudge interaction.
 * @param {string} uniqid Unique identifier for this nudge instance
 * @param {number} nudgeid The nudge ID from database
 * @param {Object} infoContext Context data for info modal (from PHP)
 */
export function init(uniqid, nudgeid, infoContext) {
    // Initialize header with info button callback.
    initHeader(uniqid, async() => {
        await openModal(`block_nudger_info_modal_welcome_back-${uniqid}`, infoContext);
    });
    const summaryView = document.getElementById(`block_nudger_summary-${uniqid}`);
    const detailView = document.getElementById(`block_nudger_detail-${uniqid}`);
    const backButton = document.getElementById(`block_nudger_back-${uniqid}`);
    const detailTitle = document.getElementById(`block_nudger_detail_title-${uniqid}`);
    const detailItems = document.getElementById(`block_nudger_detail_items-${uniqid}`);
    const detailEmpty = document.getElementById(`block_nudger_detail_empty-${uniqid}`);
    const detailEmptyText = document.getElementById(`block_nudger_detail_empty_text-${uniqid}`);

    if (!summaryView || !detailView) {
        return;
    }

    // Track clicks on detail items (using event delegation for dynamically rendered items).
    detailItems.addEventListener('click', (e) => {
        const clickedItem = e.target.closest('a.block_nudger_listitem');
        if (clickedItem) {
            // Determine type from URL or parent context.
            const isForum = clickedItem.href.includes('/mod/forum/');
            const type = isForum ? 'forum' : 'materials';
            trackNudgeAction(parseInt(nudgeid), 'primary_click', type).catch(() => {
                // Intentionally ignore tracking errors.
            });
        }
    });

    // Race condition guard: only the latest request's response is applied.
    let currentRequest = null;

    // Click on list item -> show detail view
    const listItems = summaryView.querySelectorAll('.block_nudger_listitem--clickable');
    listItems.forEach(item => {
        item.addEventListener('click', async() => {
            const type = item.dataset.type;
            await showDetail(type);
        });
    });

    // Back button -> show summary view
    if (backButton) {
        backButton.addEventListener('click', () => {
            detailView.style.display = 'none';
            summaryView.style.display = 'block';
        });
    }

    /**
     * Load and display detail view for a specific type.
     * @param {string} type The type of items (materials, forum)
     */
    async function showDetail(type) {
        // Race guard: mark this as the current request.
        const myRequest = Symbol();
        currentRequest = myRequest;

        // Show detail view immediately with loading indicator.
        summaryView.style.display = 'none';
        detailView.style.display = 'block';
        detailTitle.textContent = '';
        detailItems.innerHTML = '';
        const existingShowMoreBtns = detailView.querySelectorAll('.block_nudger_btn--showmore');
        existingShowMoreBtns.forEach(btn => btn.remove());
        detailEmpty.style.display = 'none';
        detailItems.style.display = 'flex';
        detailItems.innerHTML = '<div class="block_nudger_loading">'
            + '<i class="fa fa-spinner fa-spin"></i></div>';

        try {
            // Fetch detail data from server
            const response = await getWelcomeBackDetail(nudgeid, type);

            // Race guard: discard if a newer request was made.
            if (myRequest !== currentRequest) {
                return;
            }

            const data = JSON.parse(response);

            // Set title
            detailTitle.textContent = data.title;

            // Clear loading indicator
            detailItems.innerHTML = '';

            if (data.hasitems && data.items.length > 0) {
                // Initial limit: show first 3 items
                const initialLimit = 3;
                const itemsToShow = data.items.slice(0, initialLimit);
                const hasMore = data.items.length > initialLimit;

                // Render initial items
                const renderPromises = itemsToShow.map(item => {
                    const context = {
                        ...item,
                        type: data.type
                    };
                    return Templates.renderForPromise('block_nudger/welcome_back_detail_item', context);
                });

                const rendered = await Promise.all(renderPromises);
                rendered.forEach(({html}) => {
                    detailItems.insertAdjacentHTML('beforeend', html);
                });

                // Add "Show more" button if there are more items
                if (hasMore) {
                    const remaining = data.items.length - initialLimit;
                    const showMoreBtn = document.createElement('button');
                    showMoreBtn.className = 'block_nudger_btn block_nudger_btn--secondary block_nudger_btn--showmore';
                    showMoreBtn.textContent = await getString('show_more_items', 'block_nudger', remaining);
                    showMoreBtn.style.width = '100%';
                    showMoreBtn.style.marginTop = 'var(--bn-space-xs)';

                    showMoreBtn.addEventListener('click', async() => {
                        // Render remaining items
                        const remainingItems = data.items.slice(initialLimit);
                        const remainingPromises = remainingItems.map(item => {
                            const context = {
                                ...item,
                                type: data.type
                            };
                            return Templates.renderForPromise('block_nudger/welcome_back_detail_item', context);
                        });

                        const remainingRendered = await Promise.all(remainingPromises);
                        remainingRendered.forEach(({html}) => {
                            detailItems.insertAdjacentHTML('beforeend', html);
                        });

                        // Remove the button
                        showMoreBtn.remove();
                    });

                    detailItems.insertAdjacentElement('afterend', showMoreBtn);
                }

                detailEmpty.style.display = 'none';
                detailItems.style.display = 'flex';
            } else {
                // Show empty state
                detailEmptyText.textContent = data.emptystring;
                detailItems.style.display = 'none';
                detailEmpty.style.display = 'block';
            }

        } catch (error) {
            Notification.exception(error);
        }
    }
}
