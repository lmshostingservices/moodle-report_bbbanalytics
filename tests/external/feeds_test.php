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

#[\PHPUnit\Framework\Attributes\CoversClass(get_engagement::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_views::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(feed_base::class)]
/**
 * Tests for the engagement and recording views web services.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_bbbanalytics\external\get_engagement
 * @covers     \report_bbbanalytics\external\get_views
 * @covers     \report_bbbanalytics\external\feed_base
 */
final class feeds_test extends \advanced_testcase {
    use \report_bbbanalytics\generator_helper;

    /**
     * Build one recorded session with two participants and one view.
     *
     * @return array
     */
    protected function session(): array {
        global $DB;
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['shortname' => 'SITXFSA005']);
        $bbb = $gen->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $u1 = $gen->create_user(['firstname' => 'Aroha', 'lastname' => 'Ngata', 'idnumber' => 'S1']);
        $u2 = $gen->create_user(['firstname' => 'Liam', 'lastname' => 'Nguyen']);
        // Stored names can contain markup (imports, old data): the feed must return plain text.
        $DB->set_field('user', 'lastname', '<b>Nguyen</b>', ['id' => $u2->id]);
        $rec = $this->add_session_recording($course->id, $bbb->id, 'meet', '1767258000000');
        $ids = [
            $this->add_summary($rec, 'meet', $u1->id, ['chats' => 3, 'talk_time' => 57, 'raisehand' => 1], 1800, true),
            $this->add_summary($rec, 'meet', $u2->id, ['chats' => 1], 900),
        ];
        $view = $this->add_played($rec, $u2->id);
        return compact('course', 'rec', 'u1', 'u2', 'ids', 'view');
    }

    /**
     * Both feeds need the report capability and the engagement capability.
     */
    public function test_capabilities(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('report/bbbanalytics:view', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $user->id, \context_system::instance()->id);
        $this->setUser($user);

        foreach ([get_engagement::class, get_views::class] as $class) {
            try {
                $class::execute();
                $this->fail('Expected a capability exception for ' . $class);
            } catch (\required_capability_exception $e) {
                $this->assertStringContainsString(
                    get_string('bbbanalytics:viewengagement', 'report_bbbanalytics'),
                    $e->getMessage()
                );
            }
        }

        assign_capability('report/bbbanalytics:viewengagement', CAP_ALLOW, $roleid, \context_system::instance()->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame(0, get_engagement::execute()['total']);
        $this->assertSame(0, get_views::execute()['total']);
        $this->assertNotEmpty($DB->get_record('capabilities', ['name' => 'report/bbbanalytics:viewengagement']));
    }

    /**
     * The engagement feed pages with lastid and returns clean values.
     */
    public function test_engagement(): void {
        $this->resetAfterTest();
        $s = $this->session();
        $this->setAdminUser();

        $call = fn(array $args) => external_api::clean_returnvalue(
            get_engagement::execute_returns(),
            get_engagement::execute(...$args)
        );

        $page = $call(['limit' => 1]);
        $this->assertSame(2, $page['total']);
        $this->assertTrue($page['hasmore']);
        $this->assertSame($s['ids'][0], $page['lastid']);
        $row = $page['engagement'][0];
        $this->assertSame('Aroha Ngata', $row['fullname']);
        $this->assertSame('S1', $row['idnumber']);
        $this->assertTrue($row['moderator']);
        $this->assertSame(1800, $row['duration']);
        $this->assertSame(57, $row['talktime']);
        $this->assertSame(3, $row['chats']);
        $this->assertSame(1, $row['raisehand']);
        $this->assertNull($row['pollvotes']);
        $this->assertSame((int) $s['rec']->id, $row['recordingdbid']);
        $this->assertSame('SITXFSA005', $row['courseshortname']);
        $this->assertSame('2026-01-01T09:00:00Z', $row['firstjoiniso']);

        $next = $call(['sinceid' => $page['lastid'], 'limit' => 1]);
        $this->assertSame(1, $next['total']);
        $this->assertFalse($next['hasmore']);
        // Names come back as plain text.
        $this->assertSame('Liam Nguyen', $next['engagement'][0]['fullname']);

        $done = $call(['sinceid' => $next['lastid']]);
        $this->assertSame(0, $done['total']);
        $this->assertSame($next['lastid'], $done['lastid']);
        $this->assertSame([], $done['engagement']);

        // Limits are capped rather than rejected.
        $this->assertCount(2, $call(['limit' => 999999])['engagement']);
        $this->assertCount(1, $call(['limit' => 0])['engagement']);
    }

    /**
     * The views feed returns who opened which recording.
     */
    public function test_views(): void {
        $this->resetAfterTest();
        $s = $this->session();
        $this->setAdminUser();

        $result = external_api::clean_returnvalue(get_views::execute_returns(), get_views::execute());
        $this->assertSame(1, $result['total']);
        $this->assertFalse($result['hasmore']);
        $this->assertSame($s['view'], $result['lastid']);
        $view = $result['views'][0];
        $this->assertSame((int) $s['u2']->id, $view['userid']);
        $this->assertSame((int) $s['rec']->id, $view['recordingdbid']);
        $this->assertSame($s['rec']->recordingid, $view['recordingid']);
        $this->assertSame('2026-01-02T09:00:00Z', $view['timeviewediso']);
    }
}
