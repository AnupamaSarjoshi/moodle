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
        $items = $this->get_items();
        if (!$items) {
            return ['hasactions' => false];
        }

        $iscourseoutcome = !empty($this->outcome->courseid);
        $label = get_string('learningoutcomeactions', 'core_course', $this->outcome->get_name());

        return [
            'hasactions' => true,
            'menu' => $this->get_menu($output, $items, $label),
            'reactprops' => json_encode([
                'courseid' => $this->courseid,
                'outcomeid' => (int) $this->outcome->id,
                'outcomename' => $this->outcome->get_name(),
                'sitewide' => !$iscourseoutcome,
                'label' => $label,
                'items' => array_map(
                    static fn(array $item): array => [
                        'action' => $item['action'],
                        'label' => $item['label'],
                        'icon' => $item['icon'],
                        'url' => $item['url'],
                    ],
                    $items,
                ),
            ]),
        ];
    }

    /**
     * Build the actions the teacher may take on this learning outcome.
     *
     * Each action includes a URL for the equivalent non-JavaScript page, keeping the server-rendered
     * menu functional when the enhanced dropdown cannot be mounted.
     *
     * @return array
     */
    protected function get_items(): array {
        $iscourseoutcome = !empty($this->outcome->courseid);
        $items = [];

        if ($iscourseoutcome) {
            $items[] = [
                'action' => 'editoutcome',
                'label' => get_string('edit'),
                'icon' => 'icon fa fa-pencil fa-fw',
                'pixicon' => new pix_icon('t/edit', ''),
                'url' => (new url('/grade/edit/outcome/edit.php', [
                    'id' => $this->outcome->id,
                    'courseid' => $this->courseid,
                ]))->out(false),
            ];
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

            $items[] = [
                'action' => 'removeoutcome',
                'label' => get_string($iscourseoutcome ? 'delete' : 'remove'),
                'icon' => 'icon fa fa-trash fa-fw',
                'pixicon' => new pix_icon('t/delete', ''),
                'url' => $removeurl->out(false),
            ];
        }

        return $items;
    }

    /**
     * Build the server-rendered actions menu.
     *
     * @param renderer_base $output The renderer used to export the menu.
     * @param array $items The menu items.
     * @param string $label The accessible name of the trigger.
     * @return array
     */
    protected function get_menu(renderer_base $output, array $items, string $label): array {
        $actions = [];
        foreach ($items as $item) {
            $actions[] = new link_secondary(
                new url($item['url']),
                $item['pixicon'],
                $item['label'],
                [
                    'data-action' => $item['action'],
                    'data-outcomeid' => $this->outcome->id,
                    'data-outcomename' => $this->outcome->get_name(),
                    'data-sitewide' => empty($this->outcome->courseid) ? '1' : '0',
                ],
            );
        }

        $menu = new action_menu($actions);
        $menu->set_kebab_trigger($label);

        return (array) $menu->export_for_template($output);
    }
}
