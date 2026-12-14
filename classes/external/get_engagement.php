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

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use report_bbbanalytics\local\engagement_query;

/**
 * Per-participant engagement for every BigBlueButton session, as an incremental feed.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_engagement extends feed_base {
    /**
     * Return one page of engagement rows, ordered by ID ascending.
     *
     * @param int $sinceid
     * @param int $fromtime
     * @param int $totime
     * @param int $categoryid
     * @param int $limit
     * @return array
     */
    public static function execute(
        int $sinceid = 0,
        int $fromtime = 0,
        int $totime = 0,
        int $categoryid = 0,
        int $limit = self::DEFAULT_LIMIT
    ): array {
        [$filters, $limit] = self::prepare(compact('sinceid', 'fromtime', 'totime', 'categoryid', 'limit'));
        [$total, $rows] = engagement_query::engagement_feed($filters, $limit);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => $row['id'],
                'recordingdbid' => $row['recordingdbid'],
                'recordingid' => $row['recordingid'],
                'meetingid' => $row['meetingid'],
                'bigbluebuttonbnid' => $row['bigbluebuttonbnid'],
                'courseid' => $row['courseid'],
                'courseshortname' => self::plain($row['courseshortname']),
                'categoryid' => $row['categoryid'],
                'userid' => $row['userid'],
                'username' => $row['username'],
                'idnumber' => $row['idnumber'],
                'fullname' => self::plain($row['fullname']),
                'email' => $row['email'],
                'moderator' => $row['moderator'],
                'firstjoin' => $row['firstjoin'],
                'firstjoiniso' => self::iso($row['firstjoin']),
                'lastleave' => $row['lastleave'],
                'lastleaveiso' => self::iso($row['lastleave']),
                'joincount' => $row['joincount'],
                'duration' => $row['duration'],
                'talktime' => $row['talktime'],
                'talks' => $row['talks'],
                'chats' => $row['chats'],
                'raisehand' => $row['raisehand'],
                'pollvotes' => $row['pollvotes'],
                'emojis' => $row['emojis'],
                'webcamtime' => $row['webcamtime'],
                'screensharetime' => $row['screensharetime'],
                'whiteboardmarks' => $row['whiteboardmarks'],
                'timecreated' => $row['timecreated'],
            ];
        }
        $last = $out ? end($out)['id'] : $filters['sinceid'];
        return ['total' => $total, 'hasmore' => $total > count($out), 'lastid' => $last, 'engagement' => $out];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $int = fn(string $desc) => new external_value(PARAM_INT, $desc, VALUE_REQUIRED, null, NULL_ALLOWED);
        $text = fn(string $desc) => new external_value(PARAM_TEXT, $desc, VALUE_REQUIRED, null, NULL_ALLOWED);
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Rows matching the filters after sinceid'),
            'hasmore' => new external_value(PARAM_BOOL, 'Whether more rows follow this page'),
            'lastid' => new external_value(PARAM_INT, 'Pass as sinceid to get the next page'),
            'engagement' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Engagement row ID (use for incremental sync)'),
                'recordingdbid' => $int('Recording database ID, when the session was recorded'),
                'recordingid' => new external_value(
                    PARAM_TEXT,
                    'BigBlueButton recording ID',
                    VALUE_REQUIRED,
                    null,
                    NULL_ALLOWED
                ),
                'meetingid' => new external_value(PARAM_TEXT, 'Moodle meeting ID of the session'),
                'bigbluebuttonbnid' => new external_value(PARAM_INT, 'BigBlueButton activity instance ID'),
                'courseid' => new external_value(PARAM_INT, 'Course ID'),
                'courseshortname' => $text('Course short name'),
                'categoryid' => $int('Course category ID'),
                'userid' => new external_value(PARAM_INT, 'Moodle user ID (0 for guests)'),
                'username' => $text('Username'),
                'idnumber' => $text('User ID number'),
                'fullname' => $text('Participant name'),
                'email' => $text('Email address'),
                'moderator' => new external_value(PARAM_BOOL, 'Whether the participant was a moderator'),
                'firstjoin' => $int('First join (Unix time)'),
                'firstjoiniso' => $text('First join (ISO 8601, UTC)'),
                'lastleave' => $int('Last leave (Unix time)'),
                'lastleaveiso' => $text('Last leave (ISO 8601, UTC)'),
                'joincount' => new external_value(PARAM_INT, 'Number of times the participant joined'),
                'duration' => $int('Time in session (seconds)'),
                'talktime' => $int('Talk time (seconds)'),
                'talks' => $int('Times the participant talked'),
                'chats' => $int('Chat messages'),
                'raisehand' => $int('Hand raises'),
                'pollvotes' => $int('Poll votes'),
                'emojis' => $int('Reactions'),
                'webcamtime' => $int('Webcam time (seconds)'),
                'screensharetime' => $int('Screen share time (seconds)'),
                'whiteboardmarks' => $int('Whiteboard marks'),
                'timecreated' => new external_value(PARAM_INT, 'When Moodle received the data (Unix time)'),
            ])),
        ]);
    }
}
