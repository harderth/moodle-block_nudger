<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Main class for block_nudger.
 *
 * @package     block_nudger
 * @copyright  2025 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_nudger extends block_base {
    /**
     * Initializes class member variables.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_nudger');
    }

    /**
     * Returns the block contents.
     *
     * @return stdClass The block contents.
     */
    public function get_content() {

        global $OUTPUT, $USER;
        if ($this->content !== null) {
            return $this->content;
        }

        if (empty($this->instance)) {
            $this->content = '';
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->items = [];
        $this->content->icons = [];
        $this->content->footer = '';

        // Don't render the block for teachers -- nudges are only for students. Admins can still see it.
        $coursecontext = context_course::instance($this->page->course->id);
        if (has_capability('moodle/grade:viewall', $coursecontext) && !is_siteadmin()) {
            $this->content->text = '';
            return $this->content;
        }

        if (!empty($this->config->text)) {
            $this->content->text = $this->config->text;
            return $this->content;
        }

        $infocontext = [
            'title' => get_string('wrapper_info_title', 'block_nudger'),
            'sections' => [
                [
                    'title' => get_string('wrapper_info_section1_title', 'block_nudger'),
                    'content' => get_string('wrapper_info_section1_content', 'block_nudger'),
                ],
                [
                    'title' => get_string('wrapper_info_section2_title', 'block_nudger'),
                    'content' => get_string('wrapper_info_section2_content', 'block_nudger'),
                ],
                [
                    'title' => get_string('wrapper_info_section3_title', 'block_nudger'),
                    'content' => get_string('wrapper_info_section3_content', 'block_nudger'),
                ],
            ],
        ];

        $context = [
            'uniqid' => uniqid(),
            'courseid' => $this->page->course->id,
            'disabled' => \block_nudger\local\nudge_rules::is_disabled($USER->id, $this->page->course->id),
            'infocontext_json' => json_encode($infocontext, JSON_HEX_QUOT | JSON_HEX_TAG),
        ];
        $this->content->text = $this->get_config_warning()
            . $OUTPUT->render_from_template('block_nudger/components/wrapper', $context);
        return $this->content;
    }

    /**
     * Build an admin-only warning shown while the plugin is not fully configured.
     *
     * The semester start date is required for time-based nudges. While it is
     * unset, no nudges are created, so administrators are prompted to configure
     * it with a direct link to the settings page. Non-admin users never see this.
     *
     * @return string Rendered notification HTML, or an empty string.
     */
    protected function get_config_warning(): string {
        global $OUTPUT;

        // Only administrators (site:config) get a configuration prompt.
        if (!has_capability('moodle/site:config', context_system::instance())) {
            return '';
        }

        // Use the raw setting (not the PHPUnit-defaulted helper) to detect the
        // genuine "not configured" state.
        if (!empty(get_config('block_nudger', 'semesterstart'))) {
            return '';
        }

        $settingsurl = new moodle_url('/admin/settings.php', ['section' => 'blocksettingnudger']);
        $message = get_string('semesterstart_notset_warning', 'block_nudger')
            . ' ' . html_writer::link($settingsurl, get_string('settings'));

        return $OUTPUT->notification($message, 'warning');
    }

    /**
     * Defines configuration data.
     *
     * The function is called immediately after init().
     */
    public function specialization() {

        // Load user defined title and make sure it's never empty.
        $this->title = empty($this->config->title)
            ? get_string('pluginname', 'block_nudger')
            : $this->config->title;
    }

    /**
     * Enables global configuration of the block in settings.php.
     *
     * @return bool True if the global configuration is enabled.
     */
    public function has_config() {
        return true;
    }

    /**
     * Sets the applicable formats for the block.
     *
     * @return string[] Array of pages and permissions.
     */
    public function applicable_formats() {
        return [
            'all' => true,
        ];
    }

    /**
     * Sets the default weight to ensure the block appears at the top.
     *
     * @return bool True if the instance was created successfully.
     */
    public function instance_create() {
        global $DB;
        if ($this->instance && !empty($this->instance->id)) {
            $DB->set_field('block_instances', 'defaultweight', -10, ['id' => $this->instance->id]);
        }
        return true;
    }

    /**
     * Hide the block header to use custom header in template.
     *
     * @return bool True to hide the default block header.
     */
    public function hide_header() {
        return true;
    }
}
