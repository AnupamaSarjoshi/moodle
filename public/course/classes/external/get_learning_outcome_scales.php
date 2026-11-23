<?php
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

namespace core_course\external;

defined('MOODLE_INTERNAL') || die;

use context_course;
use core_course\form\course_learning_outcome;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

require_once($CFG->libdir . '/gradelib.php');

/**
 * Returns the scales that a learning outcome in a course can use.
 *
 * This lets the learning outcome modal reload its scale menu after a teacher creates a scale in
 * another tab, without losing what they have already typed.
 *
 * @package    core_course
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @category   external
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_learning_outcome_scales extends external_api {
    /**
     * Describes the parameters for get_learning_outcome_scales.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course the scales are listed for', VALUE_REQUIRED),
        ]);
    }

    /**
     * Get the scale menu for a course, grouped the same way as the learning outcome form.
     *
     * @param int $courseid The course the scales are listed for.
     * @return array The scale groups.
     */
    public static function execute(int $courseid): array {
        $params = self::validate_parameters(self::execute_parameters(), ['courseid' => $courseid]);

        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('moodle/grade:manageoutcomes', $context);

        $groups = [];
        foreach (course_learning_outcome::get_scale_menu($params['courseid']) as $label => $scales) {
            $options = [];
            foreach ($scales as $value => $name) {
                $options[] = ['value' => $value, 'name' => $name];
            }
            $groups[] = ['label' => $label, 'options' => $options];
        }

        return ['groups' => $groups];
    }

    /**
     * Describes the return value for get_learning_outcome_scales.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'groups' => new external_multiple_structure(
                new external_single_structure([
                    'label' => new external_value(PARAM_TEXT, 'Group heading, empty for ungrouped options'),
                    'options' => new external_multiple_structure(
                        new external_single_structure([
                            'value' => new external_value(PARAM_INT, 'Scale id, 0 meaning no scale'),
                            'name' => new external_value(PARAM_TEXT, 'Scale name'),
                        ]),
                        'The scales in this group',
                    ),
                ]),
                'The scale groups, in the order they are shown',
            ),
        ]);
    }
}
