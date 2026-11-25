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
 * The buttons shown above the course learning outcomes.
 *
 * Adding, importing and exporting learning outcomes is what the page is for, so these are shown to anyone who may manage them.
 * The actions on an individual learning outcome are produced by {@see control_menu} instead.
 *
 * @package    core_course
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class action_bar implements named_templatable, renderable {
    /** The add menu item that creates a learning outcome owned by the course. */
    public const ACTION_ADD_COURSE_OUTCOME = 'addcourseoutcome';

    /** The add menu item that links site-wide learning outcomes to the course. */
    public const ACTION_ADD_SITEWIDE_OUTCOMES = 'addsitewideoutcomes';

    /**
     * Constructor.
     *
     * @param int $courseid The course the learning outcomes belong to.
     */
    public function __construct(
        /** @var int $courseid The course the learning outcomes belong to. */
        protected int $courseid,
    ) {
    }

    #[\Override]
    public function get_template_name(renderer_base $renderer): string {
        return 'core_course/learningoutcomes_action_bar';
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        $items = $this->get_add_items();

        $addable = grade_outcome::fetch_all_addable_to_course($this->courseid);

        return [
            'courseid' => $this->courseid,
            // If nothing is left to add, check whether site-wide outcomes exist,
            // distinguishing a course that uses all of them from a site with none.
            'hassitewideoutcomes' => $addable ? true : (bool) grade_outcome::fetch_all_global(),
            'hasaddablesitewideoutcomes' => (bool) $addable,
            'addmenu' => $this->get_add_menu($output, $items),
            'addreactprops' => json_encode([
                'courseid' => $this->courseid,
                'label' => get_string('add'),
                'items' => $items,
            ]),
            'importurl' => (new url('/grade/edit/outcome/import.php', ['courseid' => $this->courseid]))->out(false),
            'importlabel' => get_string('import'),
            // The design uses plain arrows for both directions. The import/export icons map to
            // fa-download/fa-upload, which include an additional bar.
            'importicon' => $output->render(new pix_icon('t/down', '')),
            'exporturl' => (new url(
                '/grade/edit/outcome/export.php',
                ['id' => $this->courseid, 'sesskey' => sesskey()],
            ))->out(false),
            'exportlabel' => get_string('exportlearningoutcomes', 'core_course'),
            'exporticon' => $output->render(new pix_icon('t/up', '')),
        ];
    }

    /**
     * Build the two choices offered by the add menu.
     *
     * Each item includes a URL for the equivalent non-JavaScript action, keeping the server-rendered
     * menu functional when the enhanced dropdown cannot be mounted.
     *
     * @return array
     */
    protected function get_add_items(): array {
        return [
            [
                'action' => self::ACTION_ADD_COURSE_OUTCOME,
                'label' => get_string('addcourselearningoutcome', 'core_course'),
                'description' => get_string('addcourselearningoutcome_desc', 'core_course'),
                'icon' => $this->get_add_item_icon_classes('fa-book'),
                'url' => (new url('/grade/edit/outcome/edit.php', ['courseid' => $this->courseid]))->out(false),
            ],
            [
                'action' => self::ACTION_ADD_SITEWIDE_OUTCOMES,
                'label' => get_string('addsitewidelearningoutcome', 'core_course'),
                'description' => get_string('addsitewidelearningoutcome_desc', 'core_course'),
                'icon' => $this->get_add_item_icon_classes('fa-book-atlas'),
                'url' => (new url('/grade/edit/outcome/course.php', ['id' => $this->courseid]))->out(false),
            ],
        ];
    }

    /**
     * Get the classes for an add-menu icon.
     *
     * Custom icons are used to distinguish the menu items without changing the standard learning
     * outcomes icon.
     *
     * @param string $icon The FontAwesome class of the icon to show.
     * @return string The classes the icon element carries.
     */
    protected function get_add_item_icon_classes(string $icon): string {
        return 'icon fa ' . $icon . ' fa-fw';
    }

    /**
     * Build the server-rendered add menu.
     *
     * @param renderer_base $output The renderer used to export the menu.
     * @param array $items The add menu items.
     * @return array
     */
    protected function get_add_menu(renderer_base $output, array $items): array {
        $actions = [];
        foreach ($items as $item) {
            $actions[] = new link_secondary(
                new url($item['url']),
                null,
                $item['label'],
                ['data-action' => $item['action'], 'data-courseid' => $this->courseid],
            );
        }

        $menu = new action_menu($actions);
        // A design system button without a variant class uses the primary styling. This keeps the fallback
        // trigger consistent in size and colour with the React trigger and the import/export buttons.
        $menu->set_menu_trigger(get_string('add'), 'mds-btn btn mds-btn--size-md');

        return (array) $menu->export_for_template($output);
    }
}
