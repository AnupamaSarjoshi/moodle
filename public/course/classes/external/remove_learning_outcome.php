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
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use grade_outcome;

require_once($CFG->libdir . '/gradelib.php');

/**
 * Removes a learning outcome from a course.
 *
 * A learning outcome that belongs to the course is deleted. A site-wide one is only unlinked from
 * the course, because other courses may still be using it.
 *
 * @package    core_course
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @category   external
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class remove_learning_outcome extends external_api {
    /**
     * Describes the parameters for remove_learning_outcome.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'The course the outcome is removed from', VALUE_REQUIRED),
            'outcomeid' => new external_value(PARAM_INT, 'The learning outcome to remove', VALUE_REQUIRED),
        ]);
    }

    /**
     * Remove a learning outcome from a course.
     *
     * @param int $courseid The course the outcome is removed from.
     * @param int $outcomeid The learning outcome to remove.
     * @return array Whether the outcome was deleted outright, rather than only unlinked.
     */
    public static function execute(int $courseid, int $outcomeid): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'outcomeid' => $outcomeid,
        ]);
        $courseid = $params['courseid'];
        $outcomeid = $params['outcomeid'];

        $context = context_course::instance($courseid);
        self::validate_context($context);
        require_capability('moodle/grade:manageoutcomes', $context);

        $available = grade_outcome::fetch_all_available($courseid);
        if (!isset($available[$outcomeid])) {
            throw new \moodle_exception('learningoutcomenotincourse', 'course');
        }
        $outcome = $available[$outcomeid];
        $mappedmodules = grade_outcome::get_modules_mapped_to_course_outcomes($outcomeid, $courseid);

        // Removing an outcome with a scale would lose its activity grades. For an outcome without a
        // scale, only the activity mapping is removed.
        if (!empty($outcome->scaleid) && $mappedmodules) {
            throw new \moodle_exception('learningoutcomeinuse', 'course');
        }

        // The activities themselves stay in the course, they just stop being linked to it.
        foreach ($mappedmodules as $cmid) {
            $outcome->remove_outcome_from_module($courseid, $cmid);
        }

        $iscourseoutcome = !empty($outcome->courseid);
        if ($iscourseoutcome) {
            $outcome->delete();
        } else {
            $DB->delete_records('grade_outcomes_courses', ['courseid' => $courseid, 'outcomeid' => $outcomeid]);
        }

        return ['deleted' => $iscourseoutcome];
    }

    /**
     * Describes the return value for remove_learning_outcome.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'deleted' => new external_value(
                PARAM_BOOL,
                'True when the learning outcome itself was deleted, false when it was only unlinked from the course',
            ),
        ]);
    }
}
