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
     * A learning outcome the course already uses is never offered, so it cannot be submitted either
     * way and stays in the course whatever arrives.
     */
    public function test_process_never_removes_an_outcome_the_course_already_uses(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'keepme']);
        (new \grade_outcome(['id' => $outcome->id]))->use_in($course->id);
        $this->assertTrue($this->is_linked($course->id, $outcome->id));

        // It has no checkbox in the form, but submitting one unticked anyway must change nothing.
        $form = $this->get_form($course->id, [$outcome->id => 0]);
        $form->set_data_for_dynamic_submission();
        $result = $form->process_dynamic_submission();

        $this->assertSame(0, $result['added']);
        $this->assertArrayNotHasKey('removed', $result);
        $this->assertTrue($this->is_linked($course->id, $outcome->id));
    }

    /**
     * Adding one learning outcome leaves the ones the course already uses exactly as they were.
     */
    public function test_process_leaves_the_outcomes_already_in_the_course_alone(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $existing = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'existing']);
        $new = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'new']);
        $existingobject = new \grade_outcome(['id' => $existing->id]);
        $existingobject->use_in($course->id);
        $existingobject->add_outcome_to_module($course->id, $assign->cmid);

        $form = $this->get_form($course->id, [$new->id => 1]);
        $form->set_data_for_dynamic_submission();
        $result = $form->process_dynamic_submission();

        $this->assertSame(1, $result['added']);
        $this->assertTrue($this->is_linked($course->id, $new->id));
        $this->assertTrue($this->is_linked($course->id, $existing->id));
        // The activity it addresses is left linked to it too.
        $this->assertSame(
            [(int) $existing->id],
            \grade_outcome::get_outcomes_in_module($assign->cmid, $course->id),
        );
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
     * The form only offers outcomes the course does not use yet, and they are unticked by default,
     * so submitting the form can only add outcomes.
     */
    public function test_the_form_leaves_out_the_outcomes_already_in_the_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $linked = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'linked']);
        $unlinked = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'unlinked']);
        (new \grade_outcome(['id' => $linked->id]))->use_in($course->id);

        $form = $this->get_form($course->id);
        $form->set_data_for_dynamic_submission();
        $html = $form->render();

        $this->assertDoesNotMatchRegularExpression('/name="outcomes\[' . $linked->id . '\]"/', $html);
        $this->assertMatchesRegularExpression('/name="outcomes\[' . $unlinked->id . '\]"/', $html);
        // Nothing starts ticked, so there is no checkbox for the teacher to clear.
        $this->assertDoesNotMatchRegularExpression('/name="outcomes\[\d+\]"[^>]*checked/', $html);
    }

    /**
     * When the course uses every site-wide outcome, the form explains that there is nothing left to add.
     */
    public function test_form_explains_itself_when_the_course_uses_every_sitewide_outcome(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'theonlyone']);
        (new \grade_outcome(['id' => $outcome->id]))->use_in($course->id);

        $form = $this->get_form($course->id);
        $form->set_data_for_dynamic_submission();
        $html = $form->render();

        $this->assertStringContainsString(get_string('allsitewidelearningoutcomesadded', 'course'), $html);
        // The page JS keys the save button removal off this region.
        $this->assertStringContainsString('data-region="no-sitewide-outcomes"', $html);
        $this->assertDoesNotMatchRegularExpression('/name="outcomes\[\d+\]"/', $html);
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
