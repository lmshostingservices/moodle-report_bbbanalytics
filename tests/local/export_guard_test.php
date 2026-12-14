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

#[\PHPUnit\Framework\Attributes\CoversClass(export_guard::class)]
/**
 * Tests for spreadsheet-safe downloads.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_bbbanalytics\local\export_guard
 */
final class export_guard_test extends \advanced_testcase {
    /**
     * Formula-like values are neutralised only for spreadsheet formats.
     */
    public function test_text(): void {
        foreach (['=SUM(A1)', '+1', '-1', '@x', "\tx", "\rx"] as $value) {
            $this->assertSame("'" . $value, export_guard::text($value, 'csv'));
            $this->assertSame("'" . $value, export_guard::text($value, 'excel'));
            $this->assertSame("'" . $value, export_guard::text($value, 'ods'));
            $this->assertSame($value, export_guard::text($value, 'json'));
        }
        $this->assertSame('Safe name', export_guard::text('Safe name', 'csv'));
        $this->assertSame('', export_guard::text(null, 'csv'));
    }

    /**
     * Names become plain text: tags removed, entities decoded, then guarded.
     */
    public function test_name(): void {
        $this->resetAfterTest();
        $this->assertSame('First aid & CPR', export_guard::name('First aid <b>&amp; CPR</b>', 'csv'));
        $this->assertSame("'=cmd", export_guard::name('=cmd', 'csv'));
        $this->assertSame('', export_guard::name(null, 'csv'));
    }
}
