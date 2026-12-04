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

use grade_outcome;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

/**
 * Unit tests for the actions menu shown on one course learning outcome.
 *
 * @package    core_course
 * @category   test
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(control_menu::class)]
final class control_menu_test extends \advanced_testcase {
    /**
     * Export the menu for a learning outcome.
     *
     * @param grade_outcome $outcome The learning outcome the menu belongs to.
     * @param int $courseid The course being viewed.
     * @param int $activitycount How many activities the page lists under the learning outcome.
     * @return array The exported template context.
     */
    protected function export(grade_outcome $outcome, int $courseid, int $activitycount = 0): array {
        global $PAGE;

        $menu = new control_menu($outcome, $courseid, $activitycount);
        return $menu->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * A course-owned learning outcome can be edited and deleted.
     */
    public function test_course_outcome_can_be_edited_and_deleted(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $record = $this->getDataGenerator()->create_grade_outcome([
            'fullname' => 'Communicates clearly',
            'shortname' => 'comm',
            'courseid' => $course->id,
        ]);
        $outcome = grade_outcome::fetch(['id' => $record->id]);

        $context = $this->export($outcome, $course->id);

        $this->assertTrue($context['hasactions']);

        $props = json_decode($context['reactprops'], true);
        $this->assertSame((int) $course->id, $props['courseid']);
        $this->assertSame((int) $outcome->id, $props['outcomeid']);
        $this->assertSame('Communicates clearly', $props['outcomename']);
        $this->assertFalse($props['sitewide']);
        $this->assertSame(['editoutcome', 'removeoutcome'], array_column($props['items'], 'action'));

        // Every item offers a page that does the same job without JavaScript.
        foreach ($props['items'] as $item) {
            $this->assertNotEmpty($item['url']);
            $this->assertNotEmpty($item['label']);
            $this->assertNotEmpty($item['icon']);
        }
    }

    /**
     * A site-wide learning outcome is only removed from the course, and cannot be edited there.
     */
    public function test_sitewide_outcome_can_only_be_removed(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $record = $this->getDataGenerator()->create_grade_outcome(['fullname' => 'Works in a team', 'shortname' => 'team']);
        $outcome = grade_outcome::fetch(['id' => $record->id]);

        $props = json_decode($this->export($outcome, $course->id)['reactprops'], true);

        $this->assertTrue($props['sitewide']);
        $this->assertSame(['removeoutcome'], array_column($props['items'], 'action'));
    }

    /**
     * A scaled learning outcome used by an activity still offers the remove action, but blocks
     * removal so the teacher is told why it cannot go ahead.
     */
    public function test_scaled_outcome_used_by_an_activity_is_blocked(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $scale = $this->getDataGenerator()->create_scale(['courseid' => $course->id]);
        $record = $this->getDataGenerator()->create_grade_outcome([
            'fullname' => 'Already assessed',
            'shortname' => 'assessed',
            'courseid' => $course->id,
            'scaleid' => $scale->id,
        ]);
        $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'outcome_' . $record->id => 1,
        ]);
        $outcome = grade_outcome::fetch(['id' => $record->id]);

        $props = json_decode($this->export($outcome, $course->id, 1)['reactprops'], true);

        $this->assertSame(['editoutcome', 'removeoutcome'], array_column($props['items'], 'action'));
        $this->assertTrue($props['blocked']);
        $this->assertSame(1, $props['activitycount']);
    }

    /**
     * A scale-less learning outcome used by activities can still be removed, with the number of
     * activities it will be unlinked from passed to the confirmation.
     */
    public function test_scaleless_outcome_used_by_activities_is_not_blocked(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $record = $this->getDataGenerator()->create_grade_outcome([
            'fullname' => 'Informational only',
            'shortname' => 'info',
            'courseid' => $course->id,
        ]);
        $outcome = grade_outcome::fetch(['id' => $record->id]);
        foreach ([1, 2] as $ignored) {
            $module = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
            $outcome->add_outcome_to_module($course->id, $module->cmid);
        }

        $props = json_decode($this->export($outcome, $course->id, 2)['reactprops'], true);

        $this->assertSame(['editoutcome', 'removeoutcome'], array_column($props['items'], 'action'));
        $this->assertFalse($props['blocked']);
        $this->assertSame(2, $props['activitycount']);
    }

    /**
     * A site-wide learning outcome used by activities can still be removed from the course.
     */
    public function test_sitewide_outcome_used_by_activities_can_still_be_removed(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $record = $this->getDataGenerator()->create_grade_outcome([
            'fullname' => 'Shared outcome',
            'shortname' => 'shared',
        ]);
        $outcome = grade_outcome::fetch(['id' => $record->id]);
        $module = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
        $outcome->add_outcome_to_module($course->id, $module->cmid);

        $props = json_decode($this->export($outcome, $course->id, 1)['reactprops'], true);

        $this->assertSame(['removeoutcome'], array_column($props['items'], 'action'));
        $this->assertTrue($props['sitewide']);
        $this->assertFalse($props['blocked']);
        $this->assertSame(1, $props['activitycount']);
    }

    /**
     * The confirmation counts only the activities listed on the page.
     */
    public function test_activity_count_is_the_one_the_page_lists(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $record = $this->getDataGenerator()->create_grade_outcome([
            'fullname' => 'Partly hidden',
            'shortname' => 'partly',
            'courseid' => $course->id,
        ]);
        $outcome = grade_outcome::fetch(['id' => $record->id]);
        foreach ([1, 2, 3] as $ignored) {
            $module = $this->getDataGenerator()->create_module('assign', ['course' => $course->id]);
            $outcome->add_outcome_to_module($course->id, $module->cmid);
        }

        // Three activities are mapped, but the page says it only lists one of them.
        $props = json_decode($this->export($outcome, $course->id, 1)['reactprops'], true);

        $this->assertSame(1, $props['activitycount']);
    }

    /**
     * The server-rendered menu carries the attributes the page JavaScript listens for.
     */
    public function test_fallback_menu_keeps_its_action_attributes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $record = $this->getDataGenerator()->create_grade_outcome([
            'fullname' => 'Falls back',
            'shortname' => 'fallback',
            'courseid' => $course->id,
        ]);
        $outcome = grade_outcome::fetch(['id' => $record->id]);

        $context = $this->export($outcome, $course->id);
        $rendered = json_encode($context['menu']);

        $this->assertStringContainsString('editoutcome', $rendered);
        $this->assertStringContainsString('removeoutcome', $rendered);
        $this->assertStringContainsString('data-outcomeid', $rendered);
    }
}
