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

namespace report_bbbanalytics\external;

use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../generator_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(get_recordings::class)]
/**
 * Tests for the report_bbbanalytics_get_recordings web service.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_bbbanalytics\external\get_recordings
 */
final class get_recordings_test extends \advanced_testcase {
    use \report_bbbanalytics\generator_helper;

    /**
     * Call the web service and clean the result as the server would.
     *
     * @param array $args
     * @return array
     */
    protected function call(array $args = []): array {
        $result = get_recordings::execute(...$args);
        return external_api::clean_returnvalue(get_recordings::execute_returns(), $result);
    }

    /**
     * Users without the capability are refused.
     */
    public function test_requires_capability(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        get_recordings::execute();
    }

    /**
     * An empty site returns an empty page.
     */
    public function test_empty(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $result = $this->call();
        $this->assertSame(0, $result['total']);
        $this->assertFalse($result['hasmore']);
        $this->assertSame([], $result['recordings']);
    }

    /**
     * Paging, incremental sync and filters.
     */
    public function test_paging_and_filters(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $this->setAdminUser();

        $page1 = $this->call(['limit' => 2]);
        $this->assertSame(5, $page1['total']);
        $this->assertTrue($page1['hasmore']);
        $this->assertCount(2, $page1['recordings']);
        $this->assertSame($f['ids'][0], $page1['recordings'][0]['id']);

        $page3 = $this->call(['limit' => 2, 'offset' => 4]);
        $this->assertFalse($page3['hasmore']);
        $this->assertCount(1, $page3['recordings']);

        $since = $this->call(['sinceid' => $f['ids'][2]]);
        $this->assertSame(2, $since['total']);
        $this->assertSame($f['ids'][3], $since['recordings'][0]['id']);

        $processed = $this->call(['status' => 2, 'categoryid' => $f['parent']->id]);
        $this->assertSame(1, $processed['total']);
        $row = $processed['recordings'][0];
        $this->assertSame('Processed', $row['statuslabel']);
        $this->assertSame('SITXFSA005', $row['courseshortname']);
        $this->assertSame('Kitchen operations', $row['categoryname']);
        $this->assertSame('Food safety & hygiene', $row['coursefullname']);
        $this->assertSame('Week 1 live session', $row['activityname']);
        $this->assertSame((int) $f['bbb1']->cmid, $row['cmid']);
        $this->assertSame('2026-01-01T00:00:00Z', $row['timecreatediso']);
    }

    /**
     * The page size is capped at the maximum.
     */
    public function test_limit_is_capped(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        for ($i = 0; $i < 3; $i++) {
            $this->add_recording(1, 1, 2, 1767225600 + $i, 'r' . $i);
        }
        $result = $this->call(['limit' => 999999]);
        $this->assertCount(3, $result['recordings']);
        $result = $this->call(['limit' => 0]);
        $this->assertCount(1, $result['recordings']);
        $this->assertTrue($result['hasmore']);
    }
}
