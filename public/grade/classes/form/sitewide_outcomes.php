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

namespace core_grades\form;

defined('MOODLE_INTERNAL') || die();

use context;
use context_course;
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
 * @package    core_grades
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitewide_outcomes extends dynamic_form {
    /** @var grade_outcome[]|null Cache of the site-wide outcomes. */
    private ?array $sitewideoutcomes = null;

    #[\Override]
    protected function definition() {
        global $OUTPUT;

        $mform = $this->_form;
        $courseid = $this->get_course_id();
        // The modal is narrow, so labels sit above their fields rather than beside them.
        $mform->updateAttributes(['class' => 'mform full-width-labels core_grades_sitewide_outcomes']);

        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement('static', 'intro', '', get_string('outcomemodalintro', 'grades'));

        $outcomes = $this->get_sitewide_outcomes();
        if (!$outcomes) {
            $mform->addElement('static', 'nooutcomes', '', $OUTPUT->notification(
                get_string('nositewideoutcomes', 'grades'),
                \core\output\notification::NOTIFY_INFO,
                false,
            ));
            return;
        }

        // The search narrows the list that is already in the modal, so it is not a form field.
        $mform->addElement('static', 'outcomesearch', '', $OUTPUT->render_from_template(
            'core_grades/sitewide_outcomes_search',
            ['searchlabel' => get_string('searchsitewideoutcomes', 'grades')],
        ));

        $mform->addElement('static', 'bulkselect', '', $OUTPUT->render_from_template(
            'core_grades/sitewide_outcomes_bulk_select',
            [
                'selectalllabel' => get_string('selectall'),
                'clearalllabel' => get_string('clearall'),
            ],
        ));

        $usedincourse = grade_outcome::get_used_outcomes_in_course($courseid);

        // One group so the whole list is a single form item that can scroll on its own.
        $checkboxes = [];
        foreach ($outcomes as $outcome) {
            $attributes = [
                'data-region' => 'outcome-option',
                'data-outcomename' => $outcome->get_name(),
                'data-shortname' => $outcome->get_shortname(),
            ];

            // An outcome an activity is assessed against cannot be unlinked from the course.
            if (in_array((int) $outcome->id, $usedincourse, true)) {
                $attributes['disabled'] = 'disabled';
            }

            $checkboxes[] = $mform->createElement(
                'advcheckbox',
                $outcome->id,
                '',
                $outcome->get_name(),
                $attributes,
            );
        }

        $mform->addGroup($checkboxes, 'outcomes', '', '', true);
        $mform->setType('outcomes', PARAM_BOOL);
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
        $courseid = $this->get_course_id();

        // Tick the outcomes the course already uses, so the list shows what is in place today.
        $selected = [];
        foreach (array_keys(grade_outcome::fetch_all_available($courseid)) as $outcomeid) {
            $selected[$outcomeid] = 1;
        }

        $this->set_data((object) [
            'courseid' => $courseid,
            'outcomes' => $selected,
        ]);
    }

    #[\Override]
    public function process_dynamic_submission() {
        global $DB;

        $data = $this->get_data();
        $courseid = $this->get_course_id();
        $selected = (array) ($data->outcomes ?? []);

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
        \core\notification::success(get_string('sitewideoutcomesupdated', 'grades'));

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
