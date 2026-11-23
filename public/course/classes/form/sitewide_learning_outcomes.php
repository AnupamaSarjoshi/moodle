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
 * Modal form to add site-wide learning outcomes to a course.
 *
 * Site-wide learning outcomes are created in site administration. This form only links them to the
 * current course, and so lists only the ones the course does not use yet.
 *
 * @package    core_course
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitewide_learning_outcomes extends dynamic_form {
    /** @var grade_outcome[]|null Cache of every site-wide learning outcome. */
    private ?array $sitewideoutcomes = null;

    /** @var grade_outcome[]|null Cache of the site-wide learning outcomes the course may add. */
    private ?array $addableoutcomes = null;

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

        $outcomes = $this->get_addable_outcomes();
        if (!$outcomes) {
            // There is nothing to add, either because the site has no site-wide learning outcomes
            // at all or because the course already uses every one of them. The page JS takes the
            // save button away, leaving cancel as the only way on.
            $mform->addElement('html', html_writer::tag(
                'p',
                get_string(
                    $this->get_sitewide_outcomes() ? 'allsitewidelearningoutcomesadded' : 'nositewidelearningoutcomes',
                    'course',
                ),
                [
                    'class' => 'learningoutcomes-sitewide-empty mb-0',
                    'data-region' => 'no-sitewide-outcomes',
                ],
            ));
            return;
        }

        $options = [];
        foreach ($outcomes as $outcome) {
            $options[] = [
                'id' => $outcome->id,
                'name' => $outcome->get_name(),
                'shortname' => $outcome->get_shortname(),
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
        foreach ($this->get_addable_outcomes() as $outcome) {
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
        // Nothing in the list starts ticked, because the list only holds learning outcomes the
        // course does not use yet. That leaves only the course itself to set here.
        $this->set_data((object) ['courseid' => $this->get_course_id()]);
    }

    #[\Override]
    public function process_dynamic_submission() {
        $courseid = $this->get_course_id();
        $selected = $this->get_submitted_outcomes();

        // Only learning outcomes the course does not use yet are offered, so a ticked box can only
        // ever mean adding one. Clearing a box leaves the course as it was.
        $added = 0;
        foreach ($this->get_addable_outcomes() as $outcome) {
            if (!empty($selected[$outcome->id])) {
                $outcome->use_in($courseid);
                $added++;
            }
        }

        // The page reloads to show the current list, so the message is queued for that load.
        \core\notification::success(get_string('sitewidelearningoutcomesupdated', 'course'));

        return ['added' => $added];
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

    /**
     * Get the site-wide learning outcomes the course does not use yet, sorted by name.
     *
     * @return grade_outcome[]
     */
    protected function get_addable_outcomes(): array {
        if ($this->addableoutcomes === null) {
            $outcomes = grade_outcome::fetch_all_addable_to_course($this->get_course_id());
            core_collator::asort_objects_by_method($outcomes, 'get_name');
            $this->addableoutcomes = $outcomes;
        }
        return $this->addableoutcomes;
    }
}
