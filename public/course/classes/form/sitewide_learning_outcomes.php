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

use context;
use context_course;
use core\output\html_writer;
use core\url;
use core_collator;
use core_form\dynamic_form;
use grade_outcome;

require_once($CFG->libdir . '/gradelib.php');

/**
 * Modal form to choose which site-wide learning outcomes are used in a course.
 *
 * Site-wide learning outcomes are created in site administration. This form only links them to,
 * or unlinks them from, the current course.
 *
 * @package    core_course
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitewide_learning_outcomes extends dynamic_form {
    /** @var grade_outcome[]|null Cache of the site-wide outcomes. */
    private ?array $sitewideoutcomes = null;

    #[\Override]
    protected function definition() {
        global $OUTPUT;

        $mform = $this->_form;
        $courseid = $this->get_course_id();
        // The modal is narrow, so labels sit above their fields rather than beside them.
        $mform->updateAttributes(['class' => 'mform full-width-labels learningoutcomes-sitewide-form']);

        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement('static', 'intro', '', get_string('learningoutcomeprompt', 'course'));

        $outcomes = $this->get_sitewide_outcomes();
        if (!$outcomes) {
            // There is nothing to choose, so the modal only says why. The page JS takes the save
            // button away, leaving cancel as the only way on.
            $mform->addElement('html', html_writer::tag(
                'p',
                get_string('nositewidelearningoutcomes', 'course'),
                [
                    'class' => 'learningoutcomes-sitewide-empty mb-0',
                    'data-region' => 'no-sitewide-outcomes',
                ],
            ));
            return;
        }

        $usedincourse = grade_outcome::get_used_outcomes_in_course($courseid);
        $linked = grade_outcome::fetch_all_available($courseid);

        $options = [];
        foreach ($outcomes as $outcome) {
            $options[] = [
                'id' => $outcome->id,
                'name' => $outcome->get_name(),
                'shortname' => $outcome->get_shortname(),
                'checked' => isset($linked[$outcome->id]),
                // An outcome an activity is assessed against cannot be unlinked from the course.
                'disabled' => in_array((int) $outcome->id, $usedincourse, true),
            ];
        }

        // The search, bulk selection and the list are rendered together so that the list owns its
        // own layout, rather than inheriting the one mform gives a group of checkboxes.
        $mform->addElement('html', $OUTPUT->render_from_template(
            'core_course/learningoutcomes_sitewide_picker',
            [
                'listlabel' => get_string('sitewidelearningoutcomes', 'course'),
                'searchlabel' => get_string('searchsitewidelearningoutcomes', 'course'),
                'selectalllabel' => get_string('selectall'),
                'clearalllabel' => get_string('clearall'),
                'outcomes' => $options,
            ],
        ));
    }

    /**
     * Get the learning outcomes the teacher ticked.
     *
     * The checkboxes come from this form's own template rather than from mform elements, so they
     * are read back by name.
     *
     * @return array Learning outcome id => true, for the ticked ones only.
     */
    protected function get_submitted_outcomes(): array {
        $selected = [];
        foreach ($this->get_sitewide_outcomes() as $outcome) {
            if ($this->optional_param("outcomes[{$outcome->id}]", 0, PARAM_BOOL)) {
                $selected[(int) $outcome->id] = true;
            }
        }
        return $selected;
    }

    #[\Override]
    protected function get_context_for_dynamic_submission(): context {
        return context_course::instance($this->get_course_id());
    }

    #[\Override]
    protected function check_access_for_dynamic_submission(): void {
        require_capability('moodle/grade:manageoutcomes', $this->get_context_for_dynamic_submission());
    }

    #[\Override]
    public function set_data_for_dynamic_submission(): void {
        // The list ticks the outcomes the course already uses as it is built, so only the course
        // itself is left to set here.
        $this->set_data((object) ['courseid' => $this->get_course_id()]);
    }

    #[\Override]
    public function process_dynamic_submission() {
        global $DB;

        $courseid = $this->get_course_id();
        $selected = $this->get_submitted_outcomes();

        $usedincourse = grade_outcome::get_used_outcomes_in_course($courseid);
        $linked = grade_outcome::fetch_all_available($courseid);

        $added = 0;
        $removed = 0;
        foreach ($this->get_sitewide_outcomes() as $outcome) {
            $wanted = !empty($selected[$outcome->id]);
            $islinked = isset($linked[$outcome->id]);

            if ($wanted && !$islinked) {
                $outcome->use_in($courseid);
                $added++;
            } else if (!$wanted && $islinked) {
                // Never unlink an outcome an activity is still being graded against.
                if (in_array((int) $outcome->id, $usedincourse, true)) {
                    continue;
                }
                $DB->delete_records('grade_outcomes_courses', [
                    'courseid' => $courseid,
                    'outcomeid' => $outcome->id,
                ]);
                $removed++;
            }
        }

        // The page reloads to show the current list, so the message is queued for that load.
        \core\notification::success(get_string('sitewidelearningoutcomesupdated', 'course'));

        return [
            'added' => $added,
            'removed' => $removed,
        ];
    }

    #[\Override]
    protected function get_page_url_for_dynamic_submission(): url {
        return new url('/course/learningoutcomes.php', ['id' => $this->get_course_id()]);
    }

    /**
     * Get the id of the course the outcomes are being linked to.
     *
     * @return int
     */
    protected function get_course_id(): int {
        return (int) ($this->optional_param('courseid', 0, PARAM_INT) ?: $this->_customdata['courseid'] ?? 0);
    }

    /**
     * Get every site-wide learning outcome, sorted by name.
     *
     * @return grade_outcome[]
     */
    protected function get_sitewide_outcomes(): array {
        if ($this->sitewideoutcomes === null) {
            $outcomes = grade_outcome::fetch_all_global() ?: [];
            core_collator::asort_objects_by_method($outcomes, 'get_name');
            $this->sitewideoutcomes = $outcomes;
        }
        return $this->sitewideoutcomes;
    }
}
