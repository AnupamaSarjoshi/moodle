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

namespace core_course\external;

use core_external\external_api;

/**
 * Unit tests for core_course\external\get_learning_outcome_scales.
 *
 * @package    core_course
 * @category   external
 * @copyright  2026 Anupama Sarjoshi <anupama.sarjoshi@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\core_course\external\get_learning_outcome_scales::class)]
final class get_learning_outcome_scales_test extends \core_external\tests\externallib_testcase {
    /**
     * Find one group of the returned menu by its heading.
     *
     * @param array $result The cleaned return value.
     * @param string $label The heading to look for, empty for the ungrouped options.
     * @return array|null The group, or null when the menu has no such heading.
     */
    protected function get_group(array $result, string $label): ?array {
        foreach ($result['groups'] as $group) {
            if ($group['label'] === $label) {
                return $group;
            }
        }
        return null;
    }

    /**
     * Get the scale ids one group of the returned menu offers.
     *
     * @param array|null $group The group to read.
     * @return int[]
     */
    protected function get_scale_ids(?array $group): array {
        return array_column($group['options'] ?? [], 'value');
    }

    /**
     * The menu always starts with the ungrouped "no scale" option.
     *
     * A site ships with standard scales of its own, so the ungrouped option is the only thing a
     * course without scales of its own can be sure of.
     */
    public function test_execute_without_scales(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();

        $result = get_learning_outcome_scales::execute($course->id);
        $result = external_api::clean_returnvalue(get_learning_outcome_scales::execute_returns(), $result);

        $this->assertSame('', $result['groups'][0]['label']);
        $this->assertCount(1, $result['groups'][0]['options']);
        $this->assertSame(0, $result['groups'][0]['options'][0]['value']);
        $this->assertNull($this->get_group($result, get_string('scalescustom')));
    }

    /**
     * Course scales and site scales come back under their own headings.
     */
    public function test_execute_groups_course_and_site_scales(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator();
        $sitescale = $generator->create_scale(['name' => 'Site scale', 'courseid' => 0]);
        $coursescale = $generator->create_scale(['name' => 'Course scale', 'courseid' => $course->id]);

        $result = get_learning_outcome_scales::execute($course->id);
        $result = external_api::clean_returnvalue(get_learning_outcome_scales::execute_returns(), $result);

        // The headings come back in this order, after the ungrouped "no scale" option.
        $this->assertSame(
            ['', get_string('scalescustom'), get_string('scalesstandard')],
            array_column($result['groups'], 'label'),
        );
        $this->assertSame(
            [(int) $coursescale->id],
            $this->get_scale_ids($this->get_group($result, get_string('scalescustom'))),
        );
        // The site ships standard scales of its own, so this one only has to be among them.
        $this->assertContains(
            (int) $sitescale->id,
            $this->get_scale_ids($this->get_group($result, get_string('scalesstandard'))),
        );
    }

    /**
     * Scales belonging to another course are not offered.
     */
    public function test_execute_ignores_other_course_scales(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $otherscale = $this->getDataGenerator()->create_scale([
            'name' => 'Other course scale',
            'courseid' => $othercourse->id,
        ]);

        $result = get_learning_outcome_scales::execute($course->id);
        $result = external_api::clean_returnvalue(get_learning_outcome_scales::execute_returns(), $result);

        // With no scale of its own, the course gets no custom group at all.
        $this->assertNull($this->get_group($result, get_string('scalescustom')));
        $this->assertNotContains(
            (int) $otherscale->id,
            $this->get_scale_ids($this->get_group($result, get_string('scalesstandard'))),
        );
    }

    /**
     * Someone who cannot manage learning outcomes cannot read the scale menu.
     */
    public function test_execute_requires_capability(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        get_learning_outcome_scales::execute($course->id);
    }
}
