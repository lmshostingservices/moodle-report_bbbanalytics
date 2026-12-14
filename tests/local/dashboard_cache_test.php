<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace report_bbbanalytics\local;

#[\PHPUnit\Framework\Attributes\CoversClass(dashboard_cache::class)]
/**
 * Tests for the dashboard cache.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_bbbanalytics\local\dashboard_cache
 */
final class dashboard_cache_test extends \advanced_testcase {
    /**
     * Values are built once, then served from the cache; timezone-dependent values are kept apart.
     */
    public function test_get(): void {
        $this->resetAfterTest();
        $calls = 0;
        $builder = function () use (&$calls) {
            $calls++;
            return ['built' => $calls];
        };

        $this->assertSame(['built' => 1], dashboard_cache::get('test', $builder));
        $this->assertSame(['built' => 1], dashboard_cache::get('test', $builder));
        $this->assertSame(1, $calls);

        $this->setTimezone('Australia/Perth');
        $this->assertSame(['built' => 2], dashboard_cache::get('tz', $builder, true));
        $this->setTimezone('Asia/Bangkok');
        $this->assertSame(['built' => 3], dashboard_cache::get('tz', $builder, true));
        $this->setTimezone('Australia/Perth');
        $this->assertSame(['built' => 2], dashboard_cache::get('tz', $builder, true));
        $this->assertSame(3, $calls);
    }
}
