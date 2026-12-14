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

#[\PHPUnit\Framework\Attributes\CoversClass(charts::class)]
/**
 * Tests for the report charts (the SQL must run on every supported database).
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_bbbanalytics\local\charts
 */
final class charts_test extends \advanced_testcase {
    use \report_bbbanalytics\generator_helper;

    /**
     * The per-session charts.
     */
    public function test_session_charts(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $bbb = $gen->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $user = $gen->create_user();
        $rec = $this->add_session_recording($course->id, $bbb->id, 'meet', '1767258000000');
        $this->add_summary($rec, 'meet', $user->id, ['chats' => 2, 'talk_time' => 120], 600);

        $participants = engagement_query::participants($rec);
        $minutes = charts::participant_minutes($participants);
        $this->assertNotNull($minutes);
        $this->assertEquals([2.0], $minutes->get_series()[0]->get_values());
        $this->assertEquals([8.0], $minutes->get_series()[1]->get_values());
        $this->assertNull(charts::participant_minutes([]));

        $interactions = charts::interactions(engagement_query::session_totals($participants));
        $this->assertSame([2, 0, 0, 0, 0], $interactions->get_series()[0]->get_values());
    }
}
