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

namespace core_course\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

/**
 * Unit tests for the site-wide learning outcomes modal form.
 *
 * @package    core_course
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\core_course\form\sitewide_learning_outcomes::class)]
final class sitewide_learning_outcomes_test extends \advanced_testcase {
    /**
     * Build the form the way the dynamic form web service does.
     *
     * @param int $courseid The course the learning outcomes are linked to.
     * @param array|null $outcomes Learning outcome id => 1 when ticked, 0 when not, or null to
     *                             submit nothing at all, as opening the modal does.
     * @return sitewide_learning_outcomes
     */
    protected function get_form(int $courseid, ?array $outcomes = null): sitewide_learning_outcomes {
        $data = ['courseid' => $courseid];
        if ($outcomes !== null) {
            $data['outcomes'] = $outcomes;
        }

        return new sitewide_learning_outcomes(
            null,
            null,
            'post',
            '',
            null,
            true,
            sitewide_learning_outcomes::mock_ajax_submit($data),
            true,
        );
    }

    /**
     * Whether a course uses a learning outcome.
     *
     * @param int $courseid The course.
     * @param int $outcomeid The learning outcome.
     * @return bool
     */
    protected function is_linked(int $courseid, int $outcomeid): bool {
        global $DB;

        return $DB->record_exists('grade_outcomes_courses', [
            'courseid' => $courseid,
            'outcomeid' => $outcomeid,
        ]);
    }

    /**
     * Ticking a site-wide learning outcome links it to the course.
     */
    public function test_process_links_the_chosen_outcomes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $wanted = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'wanted']);
        $unwanted = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'unwanted']);

        $form = $this->get_form($course->id, [$wanted->id => 1, $unwanted->id => 0]);
        $form->set_data_for_dynamic_submission();
        $result = $form->process_dynamic_submission();

        $this->assertSame(1, $result['added']);
        $this->assertTrue($this->is_linked($course->id, $wanted->id));
        $this->assertFalse($this->is_linked($course->id, $unwanted->id));
    }

    /**
     * Clearing a checkbox unlinks that learning outcome from the course.
     */
    public function test_process_unlinks_an_outcome_that_is_no_longer_ticked(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'dropme']);
        (new \grade_outcome(['id' => $outcome->id]))->use_in($course->id);
        $this->assertTrue($this->is_linked($course->id, $outcome->id));

        $form = $this->get_form($course->id, [$outcome->id => 0]);
        $form->set_data_for_dynamic_submission();
        $result = $form->process_dynamic_submission();

        $this->assertSame(1, $result['removed']);
        $this->assertFalse($this->is_linked($course->id, $outcome->id));
    }

    /**
     * A learning outcome an activity is assessed against stays linked, however it is submitted.
     */
    public function test_process_never_unlinks_an_outcome_in_use(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $outcome = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'inuse']);
        $outcomeobject = new \grade_outcome(['id' => $outcome->id]);
        $outcomeobject->use_in($course->id);
        $outcomeobject->add_outcome_to_module($course->id, $assign->cmid);

        // The checkbox is disabled in the form, but submitting it unticked anyway must change nothing.
        $form = $this->get_form($course->id, [$outcome->id => 0]);
        $form->set_data_for_dynamic_submission();
        $result = $form->process_dynamic_submission();

        $this->assertSame(0, $result['removed']);
        $this->assertTrue($this->is_linked($course->id, $outcome->id));
    }

    /**
     * The form only ever touches site-wide learning outcomes, never the course's own.
     */
    public function test_process_leaves_course_owned_outcomes_alone(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $courseoutcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'ours',
        ]);
        (new \grade_outcome(['id' => $courseoutcome->id]))->use_in($course->id);

        // A course-owned learning outcome is never one of the form's checkboxes, so there is
        // nothing to submit for it. It must survive the form being saved all the same.
        $form = $this->get_form($course->id, []);
        $form->set_data_for_dynamic_submission();
        $form->process_dynamic_submission();

        $this->assertTrue($this->is_linked($course->id, $courseoutcome->id));
    }

    /**
     * The form opens with the learning outcomes the course already uses ticked.
     */
    public function test_set_data_ticks_the_outcomes_already_in_the_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $linked = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'linked']);
        $unlinked = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'unlinked']);
        (new \grade_outcome(['id' => $linked->id]))->use_in($course->id);

        $form = $this->get_form($course->id);
        $form->set_data_for_dynamic_submission();
        $html = $form->render();

        $this->assertMatchesRegularExpression(
            '/name="outcomes\[' . $linked->id . '\]"[^>]*checked/',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/name="outcomes\[' . $unlinked->id . '\]"[^>]*checked/',
            $html,
        );
    }

    /**
     * With no site-wide learning outcomes on the site, the form says so and offers no checkboxes.
     */
    public function test_form_explains_itself_when_the_site_has_no_sitewide_outcomes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        // A course-owned outcome is never offered here, so the list is still empty.
        $this->getDataGenerator()->create_grade_outcome([
            'shortname' => 'courseowned',
            'courseid' => $course->id,
        ]);

        $form = $this->get_form($course->id);
        $form->set_data_for_dynamic_submission();
        $html = $form->render();

        $this->assertStringContainsString(get_string('nositewidelearningoutcomes', 'course'), $html);
        // The page JS keys the save button removal off this region.
        $this->assertStringContainsString('data-region="no-sitewide-outcomes"', $html);
        $this->assertDoesNotMatchRegularExpression('/name="outcomes\[\d+\]"/', $html);
    }

    /**
     * Someone who cannot manage learning outcomes cannot open the form.
     */
    public function test_access_requires_the_capability(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        $this->get_form($course->id);
    }
}
