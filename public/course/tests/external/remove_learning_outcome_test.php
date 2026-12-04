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

use core_external\external_api;
use grade_outcome;

/**
 * Unit tests for core_course\external\remove_learning_outcome.
 *
 * @package    core_course
 * @category   external
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\core_course\external\remove_learning_outcome::class)]
final class remove_learning_outcome_test extends \core_external\tests\externallib_testcase {
    /**
     * A course-owned learning outcome not associated with an activity is deleted outright.
     */
    public function test_execute_deletes_course_outcome(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'courseoutcome',
        ]);
        (new grade_outcome(['id' => $outcome->id]))->use_in($course->id);

        $result = remove_learning_outcome::execute($course->id, $outcome->id);
        $result = external_api::clean_returnvalue(remove_learning_outcome::execute_returns(), $result);

        $this->assertTrue($result['deleted']);
        $this->assertFalse($DB->record_exists('grade_outcomes', ['id' => $outcome->id]));
        $this->assertFalse($DB->record_exists('grade_outcomes_courses', ['outcomeid' => $outcome->id]));
    }

    /**
     * A site-wide learning outcome is only unlinked from the course, preserving it for other courses.
     */
    public function test_execute_unlinks_sitewide_outcome(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'siteoutcome']);
        (new grade_outcome(['id' => $outcome->id]))->use_in($course->id);

        $result = remove_learning_outcome::execute($course->id, $outcome->id);
        $result = external_api::clean_returnvalue(remove_learning_outcome::execute_returns(), $result);

        $this->assertFalse($result['deleted']);
        $this->assertTrue($DB->record_exists('grade_outcomes', ['id' => $outcome->id]));
        $this->assertFalse($DB->record_exists('grade_outcomes_courses', [
            'outcomeid' => $outcome->id,
            'courseid' => $course->id,
        ]));
    }

    /**
     * A learning outcome that is not used in the course cannot be removed from it.
     */
    public function test_execute_rejects_outcome_outside_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'elsewhere']);

        $this->expectException(\moodle_exception::class);
        remove_learning_outcome::execute($course->id, $outcome->id);
    }

    /**
     * A scaled learning outcome used by an activity is graded through it, so it cannot be removed.
     */
    public function test_execute_rejects_scaled_outcome_used_by_an_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $scale = $this->getDataGenerator()->create_scale(['courseid' => $course->id]);
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'inuse',
            'scaleid' => $scale->id,
        ]);
        $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'outcome_' . $outcome->id => 1,
        ]);

        $this->expectException(\moodle_exception::class);
        remove_learning_outcome::execute($course->id, $outcome->id);
    }

    /**
     * A scale-less learning outcome records which activities address it, with no grades attached,
     * so it is removed and the activities are simply unlinked from it.
     */
    public function test_execute_unlinks_a_scaleless_outcome_from_its_activities(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'informational',
        ]);
        $outcomeobject = new grade_outcome(['id' => $outcome->id]);
        $outcomeobject->add_outcome_to_module($course->id, $assign->cmid);

        $result = remove_learning_outcome::execute($course->id, $outcome->id);

        $this->assertTrue($result['deleted']);
        $this->assertFalse($DB->record_exists('grade_outcomes', ['id' => $outcome->id]));
        // The activity stays in the course, it is only no longer linked to the learning outcome.
        $this->assertTrue($DB->record_exists('course_modules', ['id' => $assign->cmid]));
        $this->assertSame([], grade_outcome::get_outcomes_in_module($assign->cmid, $course->id));
    }

    /**
     * A user without the required capability cannot remove a learning outcome.
     */
    public function test_execute_requires_capability(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'protected',
        ]);
        (new grade_outcome(['id' => $outcome->id]))->use_in($course->id);

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        remove_learning_outcome::execute($course->id, $outcome->id);
    }
}
