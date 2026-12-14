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

namespace report_bbbanalytics\table;

use report_bbbanalytics\local\recording_query;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../generator_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(recordings_table::class)]
/**
 * Tests for the recordings table query and sorting on every supported database.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_bbbanalytics\table\recordings_table
 */
final class recordings_table_test extends \advanced_testcase {
    use \report_bbbanalytics\generator_helper;

    /**
     * Run the table query with a given sort and return the recording IDs in order.
     *
     * @param string $sort column to sort by, or empty for the default
     * @param int $dir SORT_ASC or SORT_DESC
     * @param array $filters raw filters
     * @return int[]
     */
    protected function sorted_ids(string $sort, int $dir, array $filters = []): array {
        $table = new recordings_table(
            new \moodle_url('/report/bbbanalytics/index.php'),
            recording_query::clean_filters($filters)
        );
        if ($sort !== '') {
            // Ties fall back to the oldest recording first.
            $table->set_sortdata([
                ['sortby' => $sort, 'sortorder' => $dir],
                ['sortby' => 'id', 'sortorder' => SORT_ASC],
            ]);
        }
        $table->setup();
        $table->query_db(50, false);
        $ids = array_map('intval', array_keys($table->rawdata));
        return $ids;
    }

    /**
     * Default sort is newest recording first, and every sortable column works.
     */
    public function test_sorting(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = $this->create_fixture();
        $ids = $f['ids'];

        $this->assertSame(array_reverse($ids), $this->sorted_ids('', SORT_DESC));
        $this->assertSame($ids, $this->sorted_ids('id', SORT_ASC));
        $this->assertSame($ids, $this->sorted_ids('timecreated', SORT_ASC));
        $this->assertSame(array_reverse($ids), $this->sorted_ids('timemodified', SORT_DESC));

        foreach (['activityname', 'status', 'courseshortname', 'categoryname', 'recordingid'] as $column) {
            $sorted = $this->sorted_ids($column, SORT_ASC);
            sort($sorted);
            $expected = $ids;
            sort($expected);
            $this->assertSame($expected, $sorted, "Sorting by {$column}");
        }

        // Course short name ascending puts BSBLDR811 recordings first.
        $this->assertSame([$ids[3], $ids[4]], array_slice($this->sorted_ids('courseshortname', SORT_ASC), 0, 2));
    }

    /**
     * Filters apply to the table query.
     */
    public function test_filtered(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $f = $this->create_fixture();
        $this->assertSame([$f['ids'][3], $f['ids'][0]], $this->sorted_ids('', SORT_DESC, ['status' => 2]));
    }

    /**
     * ISO-8601 times are UTC and empty for missing times.
     */
    public function test_iso_time(): void {
        $this->assertSame('2026-01-01T00:00:00Z', recordings_table::iso_time(1767225600));
        $this->assertSame('', recordings_table::iso_time(0));
    }
}
