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

use core\output\action_menu;
use core\output\action_menu\link_secondary;
use core\output\named_templatable;
use core\output\pix_icon;
use core\output\renderable;
use core\output\renderer_base;
use core\url;
use grade_outcome;

/**
 * The menu of actions available on one course learning outcome to anyone who may manage them.
 *
 * A course-owned learning outcome can be edited here. A site-wide learning outcome is managed in
 * site administration and can only be removed from the course. Neither can be removed while an
 * activity in the course is still using it for assessment.
 *
 * @package    core_course
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class control_menu implements named_templatable, renderable {
    /**
     * Constructor.
     *
     * Data required by the menu.
     *
     * @param grade_outcome $outcome The learning outcome the menu belongs to.
     * @param int $courseid The course being viewed.
     * @param int[] $usedoutcomes The ids of the learning outcomes an activity in the course uses.
     */
    public function __construct(
        /** @var grade_outcome $outcome The learning outcome the menu belongs to. */
        protected grade_outcome $outcome,
        /** @var int $courseid The course being viewed. */
        protected int $courseid,
        /** @var int[] $usedoutcomes The ids of the learning outcomes an activity in the course uses. */
        protected array $usedoutcomes,
    ) {
    }

    #[\Override]
    public function get_template_name(renderer_base $renderer): string {
        return 'core_course/learningoutcomes_control_menu';
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $actions = $this->get_actions();
        if (!$actions) {
            return ['hasactions' => false];
        }

        $menu = new action_menu($actions);
        $menu->set_kebab_trigger(get_string('learningoutcomeactions', 'core_course', $this->outcome->get_name()));

        return [
            'hasactions' => true,
            'menu' => (array) $menu->export_for_template($output),
        ];
    }

    /**
     * Build the actions the teacher may take on this learning outcome.
     *
     * Each action links to the page that does the same job without JavaScript, so the menu keeps
     * working when the page JavaScript cannot take over.
     *
     * @return link_secondary[]
     */
    protected function get_actions(): array {
        $outcomename = $this->outcome->get_name();
        $iscourseoutcome = !empty($this->outcome->courseid);
        $actions = [];

        if ($iscourseoutcome) {
            $actions[] = new link_secondary(
                new url('/grade/edit/outcome/edit.php', [
                    'id' => $this->outcome->id,
                    'courseid' => $this->courseid,
                ]),
                new pix_icon('t/edit', ''),
                get_string('edit'),
                [
                    'data-action' => 'editoutcome',
                    'data-outcomeid' => $this->outcome->id,
                    'data-outcomename' => $outcomename,
                ],
            );
        }

        if (!in_array((int) $this->outcome->id, $this->usedoutcomes, true)) {
            // The two removals are different jobs, so they fall back to different pages. A course
            // learning outcome is deleted, which the manage learning outcomes page does behind its
            // own confirmation. A site-wide one is only unlinked, which is what the page listing the
            // learning outcomes a course uses is for.
            $removeurl = $iscourseoutcome
                ? new url('/grade/edit/outcome/index.php', [
                    'id' => $this->courseid,
                    'outcomeid' => $this->outcome->id,
                    'action' => 'delete',
                    'sesskey' => sesskey(),
                ])
                : new url('/grade/edit/outcome/course.php', ['id' => $this->courseid]);

            $actions[] = new link_secondary(
                $removeurl,
                new pix_icon('t/delete', ''),
                get_string($iscourseoutcome ? 'delete' : 'remove'),
                [
                    'data-action' => 'removeoutcome',
                    'data-outcomeid' => $this->outcome->id,
                    'data-outcomename' => $outcomename,
                    'data-sitewide' => $iscourseoutcome ? '0' : '1',
                ],
            );
        }

        return $actions;
    }
}
