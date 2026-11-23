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
use core\url;
use core_form\dynamic_form;
use grade_outcome;
use grade_scale;

require_once($CFG->libdir . '/gradelib.php');

/**
 * Modal form to create or edit a course learning outcome.
 *
 * Used by the course learning outcomes page to add a learning outcome that belongs to the course,
 * or to edit one that is already there.
 *
 * @package    core_course
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_learning_outcome extends dynamic_form {
    #[\Override]
    protected function definition() {
        global $OUTPUT;

        $mform = $this->_form;
        $courseid = $this->get_course_id();
        // The modal is narrow, so labels sit above their fields rather than beside them.
        $mform->updateAttributes(['class' => 'mform full-width-labels learningoutcomes-form']);

        $mform->addElement('hidden', 'courseid', $courseid);
        $mform->setType('courseid', PARAM_INT);

        $mform->addElement('hidden', 'outcomeid', $this->get_outcome_id());
        $mform->setType('outcomeid', PARAM_INT);

        $mform->addElement('static', 'intro', '', get_string('learningoutcomeprompt', 'course'));

        $mform->addElement('text', 'fullname', get_string('learningoutcometitle', 'course'));
        $mform->setType('fullname', PARAM_TEXT);
        $mform->addRule('fullname', get_string('required'), 'required', null, 'client');

        $mform->addElement('text', 'shortname', get_string('learningoutcomeshortname', 'course'), ['maxlength' => 255]);
        $mform->setType('shortname', PARAM_NOTAGS);
        $mform->addRule('shortname', get_string('required'), 'required', null, 'client');

        // The description is deliberately plain text. Learning outcome descriptions are short statements
        // of what a student can do, so they do not need an editor. See MDL-89833.
        $mform->addElement('textarea', 'description', get_string('description'), ['rows' => 3]);
        $mform->setType('description', PARAM_TEXT);

        $mform->addElement('static', 'scaleheading', '', $OUTPUT->render_from_template(
            'core_course/learningoutcomes_scale_heading',
            [
                'heading' => get_string('learningoutcomescaleheading', 'course'),
                'intro' => get_string('learningoutcomescaleheading_desc', 'course'),
            ],
        ));

        $mform->addElement(
            'selectgroups',
            'scaleid',
            get_string('learningoutcomescaleoptional', 'course'),
            self::get_scale_menu($courseid),
        );
        $mform->setType('scaleid', PARAM_INT);
        $mform->setDefault('scaleid', 0);

        $mform->addElement('static', 'scalelinks', '', $OUTPUT->render_from_template(
            'core_course/learningoutcomes_scale_links',
            [
                'createscaleurl' => (new url('/grade/edit/scale/index.php', ['id' => $courseid]))->out(false),
                'createscalelabel' => get_string('learningoutcomecreatescale', 'course'),
                'createscalehelp' => get_string('learningoutcomecreatescale_desc', 'course'),
                'refreshlabel' => get_string('learningoutcomerefreshscales', 'course'),
                'courseid' => $courseid,
            ],
        ));
    }

    #[\Override]
    public function definition_after_data() {
        $mform = $this->_form;
        $outcome = $this->get_outcome();

        // Changing the scale of an outcome that is already being graded would invalidate existing grades.
        if ($outcome && $outcome->get_item_uses_count()) {
            $mform->hardFreeze('scaleid');
        }
    }

    #[\Override]
    public function validation($data, $files) {
        global $DB;

        $errors = [];
        $courseid = (int) $data['courseid'];
        $outcomeid = (int) $data['outcomeid'];

        $shortname = trim($data['shortname']);
        if ($shortname === '') {
            $errors['shortname'] = get_string('required');
        } else {
            // Short names must stay unique within the scope the outcome belongs to.
            $select = 'shortname = :shortname AND (courseid = :courseid OR courseid IS NULL)';
            $params = ['shortname' => $shortname, 'courseid' => $courseid];
            if ($outcomeid) {
                $select .= ' AND id <> :outcomeid';
                $params['outcomeid'] = $outcomeid;
            }
            if ($DB->record_exists_select('grade_outcomes', $select, $params)) {
                $errors['shortname'] = get_string('learningoutcomeshortnametaken', 'course');
            }
        }

        if (trim($data['fullname']) === '') {
            $errors['fullname'] = get_string('required');
        }

        $scaleid = (int) $data['scaleid'];
        if ($scaleid && !array_key_exists($scaleid, self::get_available_scales($courseid))) {
            $errors['scaleid'] = get_string('learningoutcomescaleunavailable', 'course');
        }

        return $errors;
    }

    #[\Override]
    protected function get_context_for_dynamic_submission(): context {
        return context_course::instance($this->get_course_id());
    }

    #[\Override]
    protected function check_access_for_dynamic_submission(): void {
        require_capability('moodle/grade:manageoutcomes', $this->get_context_for_dynamic_submission());

        // Only outcomes that belong to this course can be edited from the course page.
        $outcome = $this->get_outcome();
        if ($outcome && (int) $outcome->courseid !== $this->get_course_id()) {
            throw new \moodle_exception('learningoutcomenoteditableincourse', 'course');
        }
    }

    #[\Override]
    public function set_data_for_dynamic_submission(): void {
        $outcome = $this->get_outcome();

        $data = (object) [
            'courseid' => $this->get_course_id(),
            'outcomeid' => $this->get_outcome_id(),
            'scaleid' => 0,
        ];

        if ($outcome) {
            $data->fullname = $outcome->fullname;
            $data->shortname = $outcome->shortname;
            $data->description = $this->get_plain_description($outcome);
            $data->scaleid = (int) $outcome->scaleid;
        }

        $this->set_data($data);
    }

    /**
     * Returns the description as plain text.
     *
     * @param grade_outcome $outcome The learning outcome being edited.
     * @return string
     */
    protected function get_plain_description(grade_outcome $outcome): string {
        if ($outcome->descriptionformat == FORMAT_PLAIN) {
            return (string) $outcome->description;
        }

        return html_to_text($outcome->description ?? '', 0, false);
    }

    #[\Override]
    public function process_dynamic_submission() {
        $data = $this->get_data();
        $courseid = $this->get_course_id();

        $outcome = $this->get_outcome();
        $isnew = !$outcome;
        if (!$outcome) {
            $outcome = new grade_outcome();
            $outcome->courseid = $courseid;
        }

        $outcome->fullname = trim($data->fullname);
        $outcome->shortname = trim($data->shortname);
        $outcome->scaleid = empty($data->scaleid) ? null : (int) $data->scaleid;

        // Preserve the original markup if the teacher has not edited the description.
        // Normalise line endings because browsers submit textarea content with CRLF.
        $submitted = trim(str_replace(["\r\n", "\r"], "\n", $data->description ?? ''));
        if ($isnew || $submitted !== trim($this->get_plain_description($outcome))) {
            $outcome->description = $submitted;
            $outcome->descriptionformat = FORMAT_PLAIN;
        }

        if (empty($outcome->id)) {
            $outcome->insert();
        } else {
            $outcome->update();
        }

        // A course outcome is always available in the course that owns it.
        $outcome->use_in($courseid);

        // The page reloads to show the saved outcome in place, so the message is queued for that load.
        \core\notification::success(get_string($isnew ? 'learningoutcomecreated' : 'learningoutcomeupdated', 'course'));

        return [
            'outcomeid' => (int) $outcome->id,
        ];
    }

    #[\Override]
    protected function get_page_url_for_dynamic_submission(): url {
        return new url('/course/learningoutcomes.php', ['id' => $this->get_course_id()]);
    }

    /**
     * Get the id of the course the outcome belongs to.
     *
     * @return int
     */
    protected function get_course_id(): int {
        return (int) ($this->optional_param('courseid', 0, PARAM_INT) ?: $this->_customdata['courseid'] ?? 0);
    }

    /**
     * Get the id of the outcome being edited, or 0 when creating one.
     *
     * @return int
     */
    protected function get_outcome_id(): int {
        return (int) ($this->optional_param('outcomeid', 0, PARAM_INT) ?: $this->_customdata['outcomeid'] ?? 0);
    }

    /**
     * Get the outcome being edited.
     *
     * @return grade_outcome|null Null when a new outcome is being created.
     */
    protected function get_outcome(): ?grade_outcome {
        $outcomeid = $this->get_outcome_id();
        if (!$outcomeid) {
            return null;
        }
        return grade_outcome::fetch(['id' => $outcomeid]) ?: null;
    }

    /**
     * Build the grouped scale menu for a course.
     *
     * The "no scale" option is in a group with no label so that it sits above the headings,
     * because a learning outcome does not need a scale.
     *
     * @param int $courseid The course id.
     * @return array Group label => [scale id => scale name].
     */
    public static function get_scale_menu(int $courseid): array {
        $menu = ['' => [0 => get_string('learningoutcomenoscale', 'course')]];

        foreach (self::get_scale_groups($courseid) as $label => $scales) {
            $options = [];
            foreach ($scales as $scale) {
                $options[$scale->id] = $scale->get_name();
            }
            $menu[$label] = $options;
        }

        return $menu;
    }

    /**
     * Get every scale an outcome in this course may use, keyed by scale id.
     *
     * @param int $courseid The course id.
     * @return grade_scale[]
     */
    public static function get_available_scales(int $courseid): array {
        $scales = [];
        foreach (self::get_scale_groups($courseid) as $group) {
            foreach ($group as $scale) {
                $scales[$scale->id] = $scale;
            }
        }
        return $scales;
    }

    /**
     * Get the course and site scales, grouped by the heading they are shown under.
     *
     * Groups with no scales are left out so that an empty heading is never rendered.
     *
     * @param int $courseid The course id.
     * @return array Group label => grade_scale[]
     */
    private static function get_scale_groups(int $courseid): array {
        $groups = [];

        if ($customscales = grade_scale::fetch_all_local($courseid)) {
            $groups[get_string('scalescustom')] = $customscales;
        }
        if ($standardscales = grade_scale::fetch_all_global()) {
            $groups[get_string('scalesstandard')] = $standardscales;
        }

        return $groups;
    }
}
