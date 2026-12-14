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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../generator_helper.php');

#[\PHPUnit\Framework\Attributes\CoversClass(recording_query::class)]
/**
 * Tests for the recording query builder.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_bbbanalytics\local\recording_query
 */
final class recording_query_test extends \advanced_testcase {
    use \report_bbbanalytics\generator_helper;

    /**
     * An empty site gives zero figures and no rows, without warnings.
     */
    public function test_empty_site(): void {
        $this->resetAfterTest();
        $summary = recording_query::summary();
        $this->assertSame(0, $summary->total);
        $this->assertSame(0, $summary->processed);
        $this->assertSame(0, $summary->pending);
        $this->assertSame(0, $summary->courses);
        $this->assertSame(0, recording_query::count(recording_query::clean_filters([])));
        $this->assertSame([], recording_query::fetch(recording_query::clean_filters([]), 10, 0));
    }

    /**
     * Summary figures count by status and distinct course.
     */
    public function test_summary(): void {
        $this->resetAfterTest();
        $this->create_fixture();
        $summary = recording_query::summary();
        $this->assertSame(5, $summary->total);
        $this->assertSame(2, $summary->processed);
        $this->assertSame(2, $summary->pending);
        $this->assertSame(2, $summary->courses);
    }

    /**
     * The joined query returns every field in one row per recording.
     */
    public function test_fetch_fields(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $rows = array_values(recording_query::fetch(recording_query::clean_filters([]), 10, 0));
        $this->assertCount(5, $rows);
        $first = $rows[0];
        $this->assertEquals($f['ids'][0], $first->id);
        $this->assertSame('rec-a', $first->recordingid);
        $this->assertEquals($f['bbb1']->id, $first->bigbluebuttonbnid);
        $this->assertSame('Week 1 live session', $first->activityname);
        $this->assertEquals($f['bbb1']->cmid, $first->cmid);
        $this->assertEquals($f['course1']->id, $first->courseid);
        $this->assertSame('SITXFSA005', $first->courseshortname);
        $this->assertSame('Food safety & hygiene', $first->coursefullname);
        $this->assertEquals($f['child']->id, $first->categoryid);
        $this->assertSame('Kitchen operations', $first->categoryname);
        $this->assertEquals(1767225600, $first->timecreated);
    }

    /**
     * Each filter narrows the results as expected.
     */
    public function test_filters(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();

        $count = fn(array $raw) => recording_query::count(recording_query::clean_filters($raw));
        $this->assertSame(5, $count([]));
        $this->assertSame(3, $count(['sinceid' => $f['ids'][1]]));
        $this->assertSame(2, $count(['status' => 2]));
        $this->assertSame(5, $count(['status' => -1]));
        $this->assertSame(3, $count(['fromtime' => 1767398400]));
        $this->assertSame(2, $count(['totime' => 1767312000]));
        // Parent category includes recordings in its subcategory.
        $this->assertSame(3, $count(['categoryid' => $f['parent']->id]));
        $this->assertSame(3, $count(['categoryid' => $f['child']->id]));
        $this->assertSame(2, $count(['categoryid' => $f['other']->id]));
        $this->assertSame(2, $count(['coursesearch' => 'bsbldr']));
        $this->assertSame(3, $count(['coursesearch' => 'food']));
        $this->assertSame(0, $count(['coursesearch' => '100%_']));
        $this->assertSame(1, $count(['status' => 2, 'categoryid' => $f['other']->id, 'sinceid' => 0]));
    }

    /**
     * A recording whose course and activity have gone is still listed.
     */
    public function test_orphaned_recording(): void {
        $this->resetAfterTest();
        $this->add_recording(999999, 888888, 2, 1767225600, 'orphan');
        $rows = array_values(recording_query::fetch(recording_query::clean_filters([]), 10, 0));
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]->courseshortname);
        $this->assertNull($rows[0]->activityname);
        $this->assertNull($rows[0]->cmid);
    }

    /**
     * Status labels map known codes and fall back to the raw code.
     */
    public function test_status_label(): void {
        $this->assertSame('Processed', recording_query::status_label(2));
        $this->assertSame('Awaiting', recording_query::status_label(0));
        $this->assertSame('Unknown (42)', recording_query::status_label(42));
        $this->assertSame('success', recording_query::status_tone(2));
        $this->assertSame('neutral', recording_query::status_tone(42));
    }

    /**
     * Counts use the language's thousands separator.
     */
    public function test_format_count(): void {
        $this->assertSame('130,768', recording_query::format_count(130768));
        $this->assertSame('0', recording_query::format_count(0));
    }

    /**
     * Dates convert in the user's timezone and invalid dates are ignored.
     */
    public function test_date_to_time(): void {
        $this->resetAfterTest();
        $this->setTimezone('UTC');
        $this->assertSame(1767225600, recording_query::date_to_time('2026-01-01'));
        $this->assertSame(1767225600 + DAYSECS - 1, recording_query::date_to_time('2026-01-01', true));
        $this->assertSame(0, recording_query::date_to_time('2026-02-30'));
        $this->assertSame(0, recording_query::date_to_time('not-a-date'));
        $this->assertSame(0, recording_query::date_to_time(''));
    }
}
