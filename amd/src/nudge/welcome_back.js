/**
 * Module loaded by a rendered nudge_welcome_back template.
 * Handles inline detail view toggle for materials/forum/announcements.
 *
 * @module block_nudger/nudge/welcome_back
 */

import {getWelcomeBackDetail} from 'block_nudger/repository';
import Templates from 'core/templates';

/**
 * Initialize the welcome back nudge interaction.
 * @param {string} uniqid Unique identifier for this nudge instance
 * @param {number} nudgeid The nudge ID from database
 */
export function init(uniqid, nudgeid) {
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
     * @param {string} type The type of items (materials, forum, announcements)
     */
    async function showDetail(type) {
        try {
            // Fetch detail data from server
            const response = await getWelcomeBackDetail(nudgeid, type);
            const data = JSON.parse(response);

            // Set title
            detailTitle.textContent = data.title;

            // Clear previous items
            detailItems.innerHTML = '';

            if (data.hasitems && data.items.length > 0) {
                // Render each item
                const renderPromises = data.items.map(item => {
                    // Add type flags to item context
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

                detailEmpty.style.display = 'none';
                detailItems.style.display = 'block';
            } else {
                // Show empty state
                detailEmptyText.textContent = data.emptystring;
                detailItems.style.display = 'none';
                detailEmpty.style.display = 'block';
            }

            // Toggle views
            summaryView.style.display = 'none';
            detailView.style.display = 'block';

        } catch (error) {
            // eslint-disable-next-line no-console
            console.error('[block_nudger] Error loading detail view:', error);
        }
    }
}
