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

#[\PHPUnit\Framework\Attributes\CoversClass(engagement_query::class)]
/**
 * Tests for reading engagement and recording views from BigBlueButton logs.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \report_bbbanalytics\local\engagement_query
 */
final class engagement_query_test extends \advanced_testcase {
    use \report_bbbanalytics\generator_helper;

    /**
     * A full Summary payload is parsed into clean figures.
     */
    public function test_parse_summary_full(): void {
        $meta = json_encode(['recordid' => 'abc-1700000000000', 'data' => [
            'name' => 'Mia Manager',
            'moderator' => true,
            'joins' => ['2026-01-01T09:05:00.000+00:00', '2026-01-01T09:00:00.000+00:00'],
            'leaves' => ['2026-01-01T09:20:00.000+00:00', '2026-01-01T09:40:00.000+00:00'],
            'duration' => 2100,
            'engagement' => ['chats' => 7, 'talks' => 40, 'raisehand' => 2, 'emojis' => 1, 'poll_votes' => 3,
                'talk_time' => 57, 'webcam_time' => 600, 'screen_share_time' => 0, 'whiteboard_marks' => 4],
        ]]);
        $p = engagement_query::parse_summary($meta);
        $this->assertSame('abc-1700000000000', $p['recordid']);
        $this->assertSame('Mia Manager', $p['participantname']);
        $this->assertTrue($p['moderator']);
        $this->assertSame(strtotime('2026-01-01T09:00:00Z'), $p['firstjoin']);
        $this->assertSame(strtotime('2026-01-01T09:40:00Z'), $p['lastleave']);
        $this->assertSame(2, $p['joincount']);
        $this->assertSame(2100, $p['duration']);
        $this->assertSame(57, $p['talktime']);
        $this->assertSame(7, $p['chats']);
        $this->assertSame(2, $p['raisehand']);
        $this->assertSame(3, $p['pollvotes']);
        $this->assertSame(0, $p['screensharetime']);
        $this->assertSame(4, $p['whiteboardmarks']);
    }

    /**
     * Missing, partial or broken payloads never produce warnings or guessed values.
     */
    public function test_parse_summary_partial_and_broken(): void {
        foreach ([null, '', 'not json', '[]', '{"data": "x"}', '{"data": {"engagement": "x", "joins": "x"}}'] as $meta) {
            $p = engagement_query::parse_summary($meta);
            $this->assertSame('', $p['recordid']);
            $this->assertNull($p['duration']);
            $this->assertNull($p['chats']);
            $this->assertNull($p['firstjoin']);
            $this->assertFalse($p['moderator']);
        }
        // Older servers send fewer counters: the missing ones are null.
        $p = engagement_query::parse_summary(json_encode(['data' => ['engagement' => ['chats' => 2, 'talks' => '5']]]));
        $this->assertSame(2, $p['chats']);
        $this->assertSame(5, $p['talks']);
        $this->assertNull($p['talktime']);
        $this->assertNull($p['webcamtime']);
    }

    /**
     * The recording key is sha1(meeting ID) plus the start time; bad input gives null.
     */
    public function test_recording_key(): void {
        $this->assertSame(
            sha1('m-1-2[0]') . '-1700000000000',
            engagement_query::recording_key('m-1-2[0]', 'deadbeef-1700000000000')
        );
        $this->assertNull(engagement_query::recording_key('', 'x-1700000000000'));
        $this->assertNull(engagement_query::recording_key('m', 'nodash'));
        $this->assertNull(engagement_query::recording_key('m', 'x-17000abc'));
        $this->assertSame('1700000000000', engagement_query::start_part('abc-1700000000000'));
        $this->assertSame('', engagement_query::start_part('abc-xyz'));
    }

    /**
     * Participants are only those whose session produced this recording.
     */
    public function test_participants_and_totals(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $bbb = $gen->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $u1 = $gen->create_user(['firstname' => 'Aroha', 'lastname' => 'Ngata']);
        $u2 = $gen->create_user(['firstname' => 'Liam', 'lastname' => 'Nguyen']);
        $u3 = $gen->create_user();

        $meeting = 'meet-' . $course->id . '-' . $bbb->id . '[0]';
        $rec = $this->add_session_recording($course->id, $bbb->id, $meeting, '1767258000000');
        $this->add_summary($rec, $meeting, $u1->id, ['chats' => 3, 'talk_time' => 120, 'raisehand' => 1], 1800, true);
        $this->add_summary($rec, $meeting, $u2->id, ['chats' => 1, 'talks' => 2], 900);
        // Same start time but a different meeting (another group): must not be counted.
        $this->add_summary($rec, 'other-meeting', $u3->id, ['chats' => 99], 60);
        // Same meeting, different start time (another session): must not be counted.
        $this->add_summary($rec, $meeting, $u3->id, ['chats' => 99], 60, false, '1767999999999');

        $participants = engagement_query::participants($rec);
        $this->assertCount(2, $participants);
        $this->assertSame('Aroha Ngata', $participants[0]['fullname']);
        $this->assertTrue($participants[0]['moderator']);
        $this->assertSame((int) $u2->id, $participants[1]['userid']);

        $totals = engagement_query::session_totals($participants);
        $this->assertSame(2, $totals['participants']);
        $this->assertSame(1, $totals['moderators']);
        $this->assertSame(1350, $totals['avgduration']);
        $this->assertSame(4, $totals['chats']);
        $this->assertSame(120, $totals['talktime']);
        $this->assertSame(1, $totals['raisehand']);
        $this->assertNull($totals['pollvotes']);

        // A recording with no data gives empty, not an error.
        $empty = $this->add_session_recording($course->id, $bbb->id, 'nothing', '1767000000000');
        $this->assertSame([], engagement_query::participants($empty));
        $this->assertSame(0, engagement_query::session_totals([])['participants']);
    }

    /**
     * Views are matched to the exact recording, even when another ID starts with the same digits.
     */
    public function test_views_exact_match(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $bbb = $gen->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $user = $gen->create_user();

        $recs = [];
        for ($i = 0; $i < 12; $i++) {
            $recs[] = $this->add_session_recording($course->id, $bbb->id, 'm' . $i, (string) (1767258000000 + $i));
        }
        $first = $recs[0];
        // Find a recording whose ID starts with the first one's digits (e.g. 1 and 10).
        $prefixed = null;
        foreach ($recs as $rec) {
            if ($rec->id !== $first->id && strpos((string) $rec->id, (string) $first->id) === 0) {
                $prefixed = $rec;
            }
        }
        $this->add_played($first, $user->id, 1767344400);
        $this->add_played($first, $user->id, 1767430800);
        if ($prefixed) {
            $this->add_played($prefixed, $user->id);
        }

        $views = engagement_query::views($first);
        $this->assertCount(2, $views);
        $this->assertSame(1767430800, $views[0]['timeviewed']);
        $this->assertSame((int) $user->id, $views[0]['userid']);
    }

    /**
     * Class stats for a page of recordings come from two queries and match exactly.
     */
    public function test_stats_for_recordings(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $bbb = $gen->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $u1 = $gen->create_user();
        $u2 = $gen->create_user();

        $r1 = $this->add_session_recording($course->id, $bbb->id, 'meet1', '1767258000000');
        $r2 = $this->add_session_recording($course->id, $bbb->id, 'meet2', '1767258000001');
        $r3 = $this->add_session_recording($course->id, $bbb->id, 'meet3', '1767258000002');
        $this->add_summary($r1, 'meet1', $u1->id, ['chats' => 3, 'raisehand' => 1, 'talk_time' => 30], 1200);
        $this->add_summary($r1, 'meet1', $u2->id, ['chats' => 2], 600);
        $this->add_summary($r2, 'meet2', $u1->id, [], 300);
        // Different meeting with r1's start time: ignored.
        $this->add_summary($r1, 'intruder', $u2->id, ['chats' => 50], 60);
        $this->add_played($r1, $u1->id);
        $this->add_played($r1, $u2->id);
        $this->add_played($r3, $u2->id);

        // The number of queries must not grow with the number of recordings (no query per row).
        $before = $DB->perf_get_queries();
        engagement_query::stats_for_recordings([$r1]);
        $one = $DB->perf_get_queries() - $before;
        $before = $DB->perf_get_queries();
        $stats = engagement_query::stats_for_recordings([$r1, $r2, $r3]);
        $this->assertSame($one, $DB->perf_get_queries() - $before);

        $this->assertSame(2, $stats[$r1->id]['attendees']);
        $this->assertSame(900, $stats[$r1->id]['avgduration']);
        $this->assertSame(5, $stats[$r1->id]['chats']);
        $this->assertSame(1, $stats[$r1->id]['raisehand']);
        $this->assertSame(30, $stats[$r1->id]['talktime']);
        $this->assertSame(2, $stats[$r1->id]['views']);

        $this->assertSame(1, $stats[$r2->id]['attendees']);
        $this->assertNull($stats[$r2->id]['chats']);
        $this->assertSame(0, $stats[$r2->id]['views']);

        $this->assertSame(0, $stats[$r3->id]['attendees']);
        $this->assertNull($stats[$r3->id]['avgduration']);
        $this->assertSame(1, $stats[$r3->id]['views']);

        $this->assertSame([], engagement_query::stats_for_recordings([]));
    }

    /**
     * The engagement feed pages by ID, links recordings in bulk and filters by category.
     */
    public function test_engagement_feed(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $cat1 = $gen->create_category();
        $cat2 = $gen->create_category();
        $c1 = $gen->create_course(['category' => $cat1->id, 'shortname' => 'C1']);
        $c2 = $gen->create_course(['category' => $cat2->id, 'shortname' => 'C2']);
        $b1 = $gen->create_module('bigbluebuttonbn', ['course' => $c1->id]);
        $b2 = $gen->create_module('bigbluebuttonbn', ['course' => $c2->id]);
        $user = $gen->create_user(['email' => 'aroha@example.com']);

        $r1 = $this->add_session_recording($c1->id, $b1->id, 'meet1', '1767258000000');
        $r2 = $this->add_session_recording($c2->id, $b2->id, 'meet2', '1767258000001');
        $ids = [
            $this->add_summary($r1, 'meet1', $user->id, ['chats' => 1]),
            $this->add_summary($r1, 'meet1', 0, ['chats' => 2]),
            $this->add_summary($r2, 'meet2', $user->id, ['chats' => 3]),
            // A session that was not recorded.
            $this->add_summary($r2, 'unrecorded', $user->id, ['chats' => 4]),
        ];

        [$total, $rows] = engagement_query::engagement_feed(['sinceid' => 0], 2);
        $this->assertSame(4, $total);
        $this->assertCount(2, $rows);
        $this->assertSame($ids[0], $rows[0]['id']);
        $this->assertSame((int) $r1->id, $rows[0]['recordingdbid']);
        $this->assertSame($r1->recordingid, $rows[0]['recordingid']);
        $this->assertSame('aroha@example.com', $rows[0]['email']);
        $this->assertSame('C1', $rows[0]['courseshortname']);
        // A guest (user 0) keeps the name BigBlueButton saw.
        $this->assertSame(0, $rows[1]['userid']);
        $this->assertSame('BBB name 0', $rows[1]['fullname']);

        [$total, $rows] = engagement_query::engagement_feed(['sinceid' => $ids[1]], 10);
        $this->assertSame(2, $total);
        $this->assertSame((int) $r2->id, $rows[0]['recordingdbid']);
        $this->assertNull($rows[1]['recordingdbid']);

        [$total] = engagement_query::engagement_feed(['categoryid' => $cat1->id], 10);
        $this->assertSame(2, $total);
        [$total, $rows] = engagement_query::engagement_feed(['sinceid' => $ids[3]], 10);
        $this->assertSame(0, $total);
        $this->assertSame([], $rows);
    }

    /**
     * The views feed returns the recording each view belongs to.
     */
    public function test_views_feed_and_site_summary(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $bbb = $gen->create_module('bigbluebuttonbn', ['course' => $course->id]);
        $user = $gen->create_user();
        $rec = $this->add_session_recording($course->id, $bbb->id, 'meet', '1767258000000');
        $this->add_summary($rec, 'meet', $user->id, ['chats' => 1]);
        $first = $this->add_played($rec, $user->id);
        $this->add_played($rec, $user->id);

        [$total, $rows] = engagement_query::views_feed([], 1);
        $this->assertSame(2, $total);
        $this->assertSame($first, $rows[0]['id']);
        $this->assertSame((int) $rec->id, $rows[0]['recordingdbid']);
        $this->assertSame($rec->recordingid, $rows[0]['recordingid']);

        $summary = engagement_query::site_summary();
        $this->assertSame(1, $summary->sessions);
        $this->assertSame(1, $summary->people);
        $this->assertSame(2, $summary->views);
    }
}
