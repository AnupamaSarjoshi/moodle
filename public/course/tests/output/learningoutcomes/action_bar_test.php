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

namespace core_course\output\learningoutcomes;

use grade_outcome;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

/**
 * Unit tests for the learning outcomes page action bar.
 *
 * @package    core_course
 * @category   test
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(action_bar::class)]
final class action_bar_test extends \advanced_testcase {
    /**
     * Export the action bar for a course.
     *
     * @param int $courseid The course being viewed.
     * @return array The exported template context.
     */
    protected function export(int $courseid): array {
        global $PAGE;

        return (new action_bar($courseid))->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * With no site-wide learning outcomes on the site there is nothing to offer at all.
     */
    public function test_a_site_without_sitewide_outcomes_has_none_to_add(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        // A course-owned learning outcome is never offered by the site-wide picker.
        $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'courseowned',
        ]);

        $context = $this->export((int) $course->id);

        $this->assertFalse($context['hassitewideoutcomes']);
        $this->assertFalse($context['hasaddablesitewideoutcomes']);
    }

    /**
     * A site-wide learning outcome the course does not use yet can still be added.
     */
    public function test_an_unused_sitewide_outcome_can_be_added(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_grade_outcome(['shortname' => 'available']);

        $context = $this->export((int) $course->id);

        $this->assertTrue($context['hassitewideoutcomes']);
        $this->assertTrue($context['hasaddablesitewideoutcomes']);
    }

    /**
     * Once the course uses every site-wide learning outcome there is nothing left to add, even
     * though the site still has them. The page says so rather than opening an empty picker.
     */
    public function test_a_course_using_every_sitewide_outcome_has_none_left_to_add(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $first = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'first']);
        $second = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'second']);
        (new grade_outcome(['id' => $first->id]))->use_in($course->id);

        // While one of them is still outside the course, there is something to add.
        $this->assertTrue($this->export((int) $course->id)['hasaddablesitewideoutcomes']);

        (new grade_outcome(['id' => $second->id]))->use_in($course->id);

        $context = $this->export((int) $course->id);

        $this->assertTrue($context['hassitewideoutcomes']);
        $this->assertFalse($context['hasaddablesitewideoutcomes']);
    }

    /**
     * Another course using a site-wide learning outcome does not stop this one adding it.
     */
    public function test_an_outcome_used_by_another_course_can_still_be_added(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'shared']);
        (new grade_outcome(['id' => $outcome->id]))->use_in($othercourse->id);

        $this->assertTrue($this->export((int) $course->id)['hasaddablesitewideoutcomes']);
        $this->assertFalse($this->export((int) $othercourse->id)['hasaddablesitewideoutcomes']);
    }
}
