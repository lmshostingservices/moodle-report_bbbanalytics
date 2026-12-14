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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;

/**
 * Behat steps for report_bbbanalytics.
 *
 * @package    report_bbbanalytics
 * @category   test
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_report_bbbanalytics extends behat_base {
    /**
     * Insert BigBlueButton recording rows directly, so no BigBlueButton server is needed.
     *
     * Columns: activity (BigBlueButton activity idnumber), recordingid, status, created (YYYY-MM-DD, UTC).
     *
     * @Given /^the following BigBlueButton recordings exist for the analytics report:$/
     * @param TableNode $data
     */
    public function the_following_recordings_exist(TableNode $data): void {
        global $DB;

        foreach ($data->getHash() as $row) {
            $cm = $DB->get_record('course_modules', ['idnumber' => $row['activity']], '*', MUST_EXIST);
            $time = strtotime($row['created'] . ' 12:00:00 UTC');
            $DB->insert_record('bigbluebuttonbn_recordings', (object) [
                'courseid' => $cm->course,
                'bigbluebuttonbnid' => $cm->instance,
                'groupid' => 0,
                'recordingid' => $row['recordingid'],
                'headless' => 0,
                'imported' => 0,
                'status' => (int) $row['status'],
                'importeddata' => '',
                'timecreated' => $time,
                'usermodified' => 0,
                'timemodified' => $time,
            ]);
        }
    }

    /**
     * Insert recorded sessions whose recording ID is derived from the meeting ID, as BigBlueButton does.
     *
     * Columns: activity (idnumber), meeting, start (milliseconds), status.
     *
     * @Given /^the following BigBlueButton sessions exist for the analytics report:$/
     * @param TableNode $data
     */
    public function the_following_sessions_exist(TableNode $data): void {
        global $DB;
        foreach ($data->getHash() as $row) {
            $cm = $DB->get_record('course_modules', ['idnumber' => $row['activity']], '*', MUST_EXIST);
            $time = (int) substr($row['start'], 0, 10);
            $DB->insert_record('bigbluebuttonbn_recordings', (object) [
                'courseid' => $cm->course,
                'bigbluebuttonbnid' => $cm->instance,
                'groupid' => 0,
                'recordingid' => sha1($row['meeting']) . '-' . $row['start'],
                'headless' => 0,
                'imported' => 0,
                'status' => (int) $row['status'],
                'importeddata' => '',
                'timecreated' => $time,
                'usermodified' => 0,
                'timemodified' => $time,
            ]);
        }
    }

    /**
     * Insert per-participant engagement as BigBlueButton sends it after a session.
     *
     * Columns: activity (idnumber), meeting, start, user (username), duration, talktime, chats, raisehand, moderator.
     *
     * @Given /^the following BigBlueButton engagement exists for the analytics report:$/
     * @param TableNode $data
     */
    public function the_following_engagement_exists(TableNode $data): void {
        global $DB;
        foreach ($data->getHash() as $row) {
            $cm = $DB->get_record('course_modules', ['idnumber' => $row['activity']], '*', MUST_EXIST);
            $user = $DB->get_record('user', ['username' => $row['user']], '*', MUST_EXIST);
            $time = (int) substr($row['start'], 0, 10);
            $meta = ['recordid' => sha1('internal' . $row['meeting']) . '-' . $row['start'], 'data' => [
                'name' => fullname($user),
                'moderator' => !empty($row['moderator']),
                'joins' => [gmdate('Y-m-d\TH:i:s.000+00:00', $time)],
                'leaves' => [gmdate('Y-m-d\TH:i:s.000+00:00', $time + (int) $row['duration'])],
                'duration' => (int) $row['duration'],
                'engagement' => [
                    'talk_time' => (int) $row['talktime'],
                    'chats' => (int) $row['chats'],
                    'raisehand' => (int) $row['raisehand'],
                    'talks' => 1,
                    'poll_votes' => 0,
                    'emojis' => 0,
                ],
            ]];
            $DB->insert_record('bigbluebuttonbn_logs', (object) [
                'courseid' => $cm->course,
                'bigbluebuttonbnid' => $cm->instance,
                'userid' => $user->id,
                'timecreated' => $time + 3600,
                'meetingid' => $row['meeting'],
                'log' => 'Summary',
                'meta' => json_encode($meta),
            ]);
        }
    }

    /**
     * Insert recording views.
     *
     * Columns: activity (idnumber), meeting, start, user (username).
     *
     * @Given /^the following BigBlueButton recording views exist for the analytics report:$/
     * @param TableNode $data
     */
    public function the_following_views_exist(TableNode $data): void {
        global $DB;
        foreach ($data->getHash() as $row) {
            $cm = $DB->get_record('course_modules', ['idnumber' => $row['activity']], '*', MUST_EXIST);
            $user = $DB->get_record('user', ['username' => $row['user']], '*', MUST_EXIST);
            $recording = $DB->get_record(
                'bigbluebuttonbn_recordings',
                ['recordingid' => sha1($row['meeting']) . '-' . $row['start']],
                '*',
                MUST_EXIST
            );
            $DB->insert_record('bigbluebuttonbn_logs', (object) [
                'courseid' => $cm->course,
                'bigbluebuttonbnid' => $cm->instance,
                'userid' => $user->id,
                'timecreated' => (int) substr($row['start'], 0, 10) + DAYSECS,
                'meetingid' => $row['meeting'],
                'log' => 'Played',
                'meta' => json_encode(['recordingid' => (int) $recording->id]),
            ]);
        }
    }
}
