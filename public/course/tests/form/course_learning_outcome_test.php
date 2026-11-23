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
 * Unit tests for the course learning outcome modal form.
 *
 * @package    core_course
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\core_course\form\course_learning_outcome::class)]
final class course_learning_outcome_test extends \advanced_testcase {
    /**
     * Build the form the way the dynamic form web service does.
     *
     * @param array $data The submitted form data.
     * @return course_learning_outcome
     */
    protected function get_form(array $data): course_learning_outcome {
        return new course_learning_outcome(
            null,
            null,
            'post',
            '',
            null,
            true,
            course_learning_outcome::mock_ajax_submit($data),
            true,
        );
    }

    /**
     * The submitted data a valid learning outcome is made of.
     *
     * @param int $courseid The course the learning outcome belongs to.
     * @param array $overrides Values to change.
     * @return array
     */
    protected function get_submitted_data(int $courseid, array $overrides = []): array {
        return $overrides + [
            'courseid' => $courseid,
            'outcomeid' => 0,
            'fullname' => 'Explains energy flow through trophic levels',
            'shortname' => 'energyflow',
            'description' => 'What a student can do by the end of the course.',
            'scaleid' => 0,
        ];
    }

    /**
     * A short name already used in the course is rejected.
     */
    public function test_validation_rejects_a_short_name_used_in_the_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'taken',
        ]);

        $data = $this->get_submitted_data($course->id, ['shortname' => 'taken']);
        $errors = $this->get_form($data)->validation($data, []);

        $this->assertArrayHasKey('shortname', $errors);
        $this->assertSame(get_string('learningoutcomeshortnametaken', 'course'), $errors['shortname']);
    }

    /**
     * A short name already used by a site-wide learning outcome is rejected.
     */
    public function test_validation_rejects_a_short_name_used_by_a_sitewide_outcome(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_grade_outcome(['shortname' => 'sitewide']);

        $data = $this->get_submitted_data($course->id, ['shortname' => 'sitewide']);
        $errors = $this->get_form($data)->validation($data, []);

        $this->assertArrayHasKey('shortname', $errors);
    }

    /**
     * A learning outcome being edited keeps its own short name.
     */
    public function test_validation_lets_an_outcome_keep_its_own_short_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'unchanged',
        ]);

        $data = $this->get_submitted_data($course->id, [
            'outcomeid' => $outcome->id,
            'shortname' => 'unchanged',
        ]);
        $errors = $this->get_form($data)->validation($data, []);

        $this->assertArrayNotHasKey('shortname', $errors);
    }

    /**
     * Course outcomes can share short names across courses.
     */
    public function test_validation_allows_a_short_name_used_in_another_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $othercourse->id,
            'shortname' => 'elsewhere',
        ]);

        $data = $this->get_submitted_data($course->id, ['shortname' => 'elsewhere']);
        $errors = $this->get_form($data)->validation($data, []);

        $this->assertArrayNotHasKey('shortname', $errors);
    }

    /**
     * A scale belonging to another course cannot be chosen.
     */
    public function test_validation_rejects_a_scale_from_another_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $scale = $this->getDataGenerator()->create_scale(['courseid' => $othercourse->id]);

        $data = $this->get_submitted_data($course->id, ['scaleid' => $scale->id]);
        $errors = $this->get_form($data)->validation($data, []);

        $this->assertArrayHasKey('scaleid', $errors);
        $this->assertSame(get_string('learningoutcomescaleunavailable', 'course'), $errors['scaleid']);
    }

    /**
     * A new learning outcome belongs to the course and is available in it.
     *
     * The description is stored as plain text and all values are trimmed.
     */
    public function test_process_creates_an_outcome_owned_by_and_available_in_the_course(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $data = $this->get_submitted_data($course->id, [
            'fullname' => '  Describes the carbon cycle  ',
            'shortname' => '  carboncycle  ',
            'description' => '  A short statement.  ',
        ]);

        $form = $this->get_form($data);
        $form->set_data_for_dynamic_submission();
        $result = $form->process_dynamic_submission();

        $outcome = $DB->get_record('grade_outcomes', ['id' => $result['outcomeid']], '*', MUST_EXIST);
        $this->assertEquals($course->id, $outcome->courseid);
        $this->assertSame('Describes the carbon cycle', $outcome->fullname);
        $this->assertSame('carboncycle', $outcome->shortname);
        $this->assertSame('A short statement.', $outcome->description);
        $this->assertEquals(FORMAT_PLAIN, $outcome->descriptionformat);
        $this->assertNull($outcome->scaleid);
        $this->assertTrue($DB->record_exists('grade_outcomes_courses', [
            'courseid' => $course->id,
            'outcomeid' => $outcome->id,
        ]));
    }

    /**
     * Saving an edit changes the learning outcome rather than adding another.
     */
    public function test_process_updates_the_outcome_in_place(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'original',
        ]);

        $data = $this->get_submitted_data($course->id, [
            'outcomeid' => $outcome->id,
            'fullname' => 'Renamed outcome',
            'shortname' => 'original',
        ]);

        $form = $this->get_form($data);
        $form->set_data_for_dynamic_submission();
        $result = $form->process_dynamic_submission();

        $this->assertEquals($outcome->id, $result['outcomeid']);
        $this->assertCount(1, $DB->get_records('grade_outcomes', ['courseid' => $course->id]));
        $this->assertSame(
            'Renamed outcome',
            $DB->get_field('grade_outcomes', 'fullname', ['id' => $outcome->id]),
        );
    }

    /**
     * A description written before descriptions became plain text loses its markup when edited.
     */
    public function test_set_data_converts_a_markup_description_to_plain_text(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'legacy',
        ]);
        $DB->set_field('grade_outcomes', 'description', '<p>Describes the carbon cycle</p>', ['id' => $outcome->id]);
        $DB->set_field('grade_outcomes', 'descriptionformat', FORMAT_HTML, ['id' => $outcome->id]);

        $form = $this->get_form(['courseid' => $course->id, 'outcomeid' => $outcome->id]);
        $form->set_data_for_dynamic_submission();
        $html = $form->render();

        $this->assertStringContainsString('Describes the carbon cycle', $html);
        $this->assertStringNotContainsString('&lt;p&gt;', $html);
    }

    /**
     * A learning outcome belonging to another course cannot be edited from this one.
     */
    public function test_access_rejects_an_outcome_from_another_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $othercourse->id,
            'shortname' => 'theirs',
        ]);

        $this->expectException(\moodle_exception::class);
        $this->get_form($this->get_submitted_data($course->id, ['outcomeid' => $outcome->id]));
    }

    /**
     * A site-wide learning outcome is managed in site administration, not from a course.
     */
    public function test_access_rejects_a_sitewide_outcome(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome(['shortname' => 'sitewide']);

        $this->expectException(\moodle_exception::class);
        $this->get_form($this->get_submitted_data($course->id, ['outcomeid' => $outcome->id]));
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
        $this->get_form($this->get_submitted_data($course->id));
    }

    /**
     * Set an HTML description on the learning outcome and return it.
     *
     * @param int $outcomeid The learning outcome.
     * @param string|null $html The markup to store, or null for a single paragraph.
     * @return string The stored description.
     */
    protected function set_html_description(int $outcomeid, ?string $html = null): string {
        global $DB;

        $html ??= '<p>Students <strong>analyse</strong> data. See <a href="https://example.com/g">the guide</a>.</p>';
        $DB->set_field('grade_outcomes', 'description', $html, ['id' => $outcomeid]);
        $DB->set_field('grade_outcomes', 'descriptionformat', FORMAT_HTML, ['id' => $outcomeid]);

        return $html;
    }

    /**
     * Returns the description offered by the form.
     *
     * @param int $courseid The course the learning outcome belongs to.
     * @param int $outcomeid The learning outcome being edited.
     * @return string
     */
    protected function shown_description(int $courseid, int $outcomeid): string {
        $form = $this->get_form(['courseid' => $courseid, 'outcomeid' => $outcomeid]);
        $form->set_data_for_dynamic_submission();
        // Mirrors moodleform::display(), which finalises the definition before the form is shown.
        $form->definition_after_data();
        $mform = (new \ReflectionProperty($form, '_form'))->getValue($form);

        return (string) $mform->getElementValue('description');
    }

    /**
     * An untouched description retains its markup because the form has no editor.
     */
    public function test_an_untouched_html_description_survives_an_edit(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'htmldesc',
            'fullname' => 'Analyses data',
        ]);
        $html = $this->set_html_description((int) $outcome->id);

        // The teacher changes the name only, submitting the description exactly as it was shown.
        $form = $this->get_form($this->get_submitted_data($course->id, [
            'outcomeid' => $outcome->id,
            'fullname' => 'Analyses data carefully',
            'shortname' => 'htmldesc',
            'description' => $this->shown_description((int) $course->id, (int) $outcome->id),
        ]));
        $form->set_data_for_dynamic_submission();
        $form->process_dynamic_submission();

        $stored = $DB->get_record('grade_outcomes', ['id' => $outcome->id]);
        $this->assertSame('Analyses data carefully', $stored->fullname);
        $this->assertSame($html, $stored->description);
        $this->assertEquals(FORMAT_HTML, $stored->descriptionformat);
    }

    /**
     * An untouched multiline description preserves its markup despite line-ending differences.
     */
    public function test_an_untouched_multiline_html_description_survives_an_edit(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'multiline',
            'fullname' => 'Analyses data',
        ]);
        $html = $this->set_html_description(
            (int) $outcome->id,
            '<p>Students analyse data.</p><p>See <a href="https://example.com/g">the guide</a>.</p>',
        );

        $shown = $this->shown_description((int) $course->id, (int) $outcome->id);
        // Guards the fixture: a single-line description would never reach the line endings at all.
        $this->assertStringContainsString("\n", $shown);

        // The teacher changes the name only. The browser submits the description exactly as it was
        // shown, but with its line breaks turned into CRLF.
        $form = $this->get_form($this->get_submitted_data($course->id, [
            'outcomeid' => $outcome->id,
            'fullname' => 'Analyses data carefully',
            'shortname' => 'multiline',
            'description' => str_replace("\n", "\r\n", $shown),
        ]));
        $form->set_data_for_dynamic_submission();
        $form->process_dynamic_submission();

        $stored = $DB->get_record('grade_outcomes', ['id' => $outcome->id]);
        $this->assertSame('Analyses data carefully', $stored->fullname);
        $this->assertSame($html, $stored->description);
        $this->assertEquals(FORMAT_HTML, $stored->descriptionformat);
    }

    /**
     * An edited description is stored as plain text.
     */
    public function test_an_edited_description_is_stored_as_plain_text(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'htmldesc',
            'fullname' => 'Analyses data',
        ]);
        $this->set_html_description((int) $outcome->id);

        $form = $this->get_form($this->get_submitted_data($course->id, [
            'outcomeid' => $outcome->id,
            'fullname' => 'Analyses data',
            'shortname' => 'htmldesc',
            'description' => 'Students analyse data for themselves.',
        ]));
        $form->set_data_for_dynamic_submission();
        $form->process_dynamic_submission();

        $stored = $DB->get_record('grade_outcomes', ['id' => $outcome->id]);
        $this->assertSame('Students analyse data for themselves.', $stored->description);
        $this->assertEquals(FORMAT_PLAIN, $stored->descriptionformat);
    }

    /**
     * A new learning outcome stores its description as plain text.
     */
    public function test_a_new_outcome_stores_its_description_as_plain_text(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();

        $form = $this->get_form($this->get_submitted_data($course->id, ['description' => '']));
        $form->set_data_for_dynamic_submission();
        $form->process_dynamic_submission();

        $stored = $DB->get_record('grade_outcomes', ['shortname' => 'energyflow']);
        $this->assertSame('', $stored->description);
        $this->assertEquals(FORMAT_PLAIN, $stored->descriptionformat);
    }

    /**
     * Whether the opened form still offers a scale the teacher can change.
     *
     * A frozen scale is rendered as static text rather than a menu, so the absence of the menu is
     * what tells the two apart.
     *
     * @param int $courseid The course the learning outcome belongs to.
     * @param int $outcomeid The learning outcome being edited.
     * @return bool
     */
    protected function scale_is_editable(int $courseid, int $outcomeid): bool {
        $form = $this->get_form(['courseid' => $courseid, 'outcomeid' => $outcomeid]);
        $form->set_data_for_dynamic_submission();

        return (bool) preg_match('/<select[^>]*name="scaleid"/', $form->render());
    }

    /**
     * A scaled learning outcome's scale is locked once an activity uses it for grading.
     */
    public function test_scale_is_locked_for_a_scaled_outcome_used_by_an_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $scale = $this->getDataGenerator()->create_scale(['courseid' => $course->id]);
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'scaledinuse',
            'scaleid' => $scale->id,
        ]);

        // Until an activity uses it there is nothing to invalidate, so the scale can still change.
        $this->assertTrue($this->scale_is_editable($course->id, (int) $outcome->id));

        $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'outcome_' . $outcome->id => 1,
        ]);

        $this->assertFalse($this->scale_is_editable($course->id, (int) $outcome->id));
    }

    /**
     * A scale-less learning outcome records which activities address it, so its scale cannot be
     * changed once an activity uses it.
     */
    public function test_scale_is_locked_for_a_scaleless_outcome_linked_to_an_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $outcome = $this->getDataGenerator()->create_grade_outcome([
            'courseid' => $course->id,
            'shortname' => 'scalelessinuse',
        ]);
        $outcomeobject = new \grade_outcome(['id' => $outcome->id]);
        $outcomeobject->use_in($course->id);

        // While no activity addresses it, a scale can still be chosen for it.
        $this->assertTrue($this->scale_is_editable($course->id, (int) $outcome->id));

        $outcomeobject->add_outcome_to_module($course->id, $assign->cmid);

        $this->assertFalse($this->scale_is_editable($course->id, (int) $outcome->id));
    }
}
