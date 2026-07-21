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
 * Behat data generator for block_nudger.
 *
 * @package    block_nudger
 * @category   test
 * @copyright  2026 Thorleif Harder <thorleif.harder@th-luebeck.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_block_nudger_generator extends behat_generator_base {
    /**
     * Get a list of the entities that Behat can create using the generator step.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'nudges' => [
                'singular' => 'nudge',
                'datagenerator' => 'nudge',
                'required' => ['user', 'course', 'nudgetype'],
                'switchids' => ['user' => 'userid', 'course' => 'courseid', 'group' => 'groupid'],
            ],
            'exam_settings' => [
                'singular' => 'exam_setting',
                'datagenerator' => 'exam_settings',
                'required' => ['user', 'course', 'exam_date'],
                'switchids' => ['user' => 'userid', 'course' => 'courseid'],
            ],
        ];
    }

    /**
     * Preprocess nudge data.
     *
     * @param array $data Raw data.
     * @return array Processed data.
     */
    protected function preprocess_nudge(array $data): array {
        global $DB;

        // Convert state string to constant value.
        if (isset($data['state'])) {
            $data['state'] = $this->get_state_value($data['state']);
        }

        // For create_team nudges, auto-lookup the group if not provided.
        if (isset($data['nudgetype']) && $data['nudgetype'] === 'create_team') {
            if (empty($data['groupid']) && !empty($data['userid']) && !empty($data['courseid'])) {
                // Find the first group the user is in for this course.
                $sql = "SELECT gm.groupid
                          FROM {groups_members} gm
                          JOIN {groups} g ON g.id = gm.groupid
                         WHERE gm.userid = :userid AND g.courseid = :courseid
                         ORDER BY gm.id ASC
                         LIMIT 1";
                $group = $DB->get_record_sql($sql, [
                    'userid' => $data['userid'],
                    'courseid' => $data['courseid'],
                ]);
                if ($group) {
                    $data['groupid'] = $group->groupid;
                }
            }
        }

        // For forum_reaction nudges, auto-lookup discussion if not in checkeditems.
        if (isset($data['nudgetype']) && $data['nudgetype'] === 'forum_reaction') {
            if (empty($data['checkeditems']) && !empty($data['courseid'])) {
                $sql = "SELECT d.id AS discussionid, d.forum AS forumid
                          FROM {forum_discussions} d
                          JOIN {forum} f ON f.id = d.forum
                         WHERE f.course = :courseid
                         ORDER BY d.id ASC";
                $discussion = $DB->get_record_sql($sql, ['courseid' => $data['courseid']], IGNORE_MULTIPLE);
                if ($discussion) {
                    $data['checkeditems'] = json_encode([
                        'discussionid' => (int) $discussion->discussionid,
                        'forumid' => (int) $discussion->forumid,
                        'viewcount' => 3,
                    ]);
                }
            }
        }

        return $data;
    }

    /**
     * Preprocess exam_settings data.
     *
     * @param array $data Raw data.
     * @return array Processed data.
     */
    protected function preprocess_exam_settings(array $data): array {
        // Convert date string to timestamp if needed.
        if (isset($data['exam_date']) && !is_numeric($data['exam_date'])) {
            $data['exam_date'] = strtotime($data['exam_date']);
        }

        return $data;
    }

    /**
     * Convert state string to constant value.
     *
     * @param string $state State string (active, inactive)
     * @return int State constant value
     */
    protected function get_state_value(string $state): int {
        switch (strtolower($state)) {
            case 'active':
                return \block_nudger\nudge\nudge::STATE_ACTIVE;
            case 'inactive':
            case 'dismissed':
                return \block_nudger\nudge\nudge::STATE_INACTIVE;
            default:
                return (int) $state;
        }
    }

    /**
     * Get the module data generator.
     *
     * @return block_nudger_generator Nudger data generator.
     */
    protected function get_data_generator(): block_nudger_generator {
        return $this->componentdatagenerator;
    }
}
