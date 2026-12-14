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

use mod_bigbluebuttonbn\logger;

/**
 * Reads per-participant engagement and recording views that mod_bigbluebuttonbn already logs.
 *
 * Engagement comes from "Summary" log rows, which BigBlueButton sends after each session when
 * "Register live sessions" is enabled. Recording views come from "Played" log rows.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class engagement_query {
    /** @var string[] Engagement counters as stored by BigBlueButton, mapped to our field names. */
    public const METRICS = [
        'talk_time' => 'talktime',
        'talks' => 'talks',
        'chats' => 'chats',
        'raisehand' => 'raisehand',
        'poll_votes' => 'pollvotes',
        'emojis' => 'emojis',
        'webcam_time' => 'webcamtime',
        'screen_share_time' => 'screensharetime',
        'whiteboard_marks' => 'whiteboardmarks',
    ];

    /**
     * Key that links a session to its recording: sha1(Moodle meeting ID) + "-" + BigBlueButton start time.
     *
     * BigBlueButton names a recording after the session's internal meeting ID, which is the SHA-1 of the
     * external meeting ID followed by the start time in milliseconds.
     *
     * @param string $meetingid meeting ID from the log row
     * @param string $recordid recordid from the Summary meta (only its start-time part is used)
     * @return string|null recording ID as stored in bigbluebuttonbn_recordings, or null when unknown
     */
    public static function recording_key(string $meetingid, string $recordid): ?string {
        $pos = strrpos($recordid, '-');
        if ($meetingid === '' || $pos === false) {
            return null;
        }
        $start = substr($recordid, $pos + 1);
        if ($start === '' || !ctype_digit($start)) {
            return null;
        }
        return sha1($meetingid) . '-' . $start;
    }

    /**
     * Start-time part of a BigBlueButton recording ID.
     *
     * @param string $recordingid
     * @return string empty when the ID has no start time
     */
    public static function start_part(string $recordingid): string {
        $pos = strrpos($recordingid, '-');
        $start = $pos === false ? '' : substr($recordingid, $pos + 1);
        return ctype_digit($start) ? $start : '';
    }

    /**
     * Convert an ISO-8601 time from BigBlueButton to a Unix time.
     *
     * @param mixed $value
     * @return int|null
     */
    protected static function to_time($value): ?int {
        // Only accept real ISO-8601 date-times: strtotime() also "parses" words such as "x" or "now".
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $value)) {
            return null;
        }
        $time = strtotime($value);
        return $time === false ? null : $time;
    }

    /**
     * Turn a Summary log row's JSON into clean engagement figures.
     *
     * Older BigBlueButton servers send fewer counters; anything missing is null, never guessed.
     *
     * @param string|null $meta
     * @return array
     */
    public static function parse_summary(?string $meta): array {
        $decoded = json_decode((string) $meta, true);
        $decoded = is_array($decoded) ? $decoded : [];
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $engagement = is_array($data['engagement'] ?? null) ? $data['engagement'] : [];

        $joins = array_values(array_filter(array_map([self::class, 'to_time'], (array) ($data['joins'] ?? []))));
        $leaves = array_values(array_filter(array_map([self::class, 'to_time'], (array) ($data['leaves'] ?? []))));

        $result = [
            'recordid' => is_string($decoded['recordid'] ?? null) ? $decoded['recordid'] : '',
            'participantname' => is_string($data['name'] ?? null) ? $data['name'] : '',
            'moderator' => !empty($data['moderator']),
            'firstjoin' => $joins ? min($joins) : null,
            'lastleave' => $leaves ? max($leaves) : null,
            'joincount' => count($joins),
            'duration' => isset($data['duration']) && is_numeric($data['duration']) ? (int) $data['duration'] : null,
        ];
        foreach (self::METRICS as $source => $field) {
            $value = $engagement[$source] ?? null;
            $result[$field] = is_numeric($value) ? (int) $value : null;
        }
        return $result;
    }

    /**
     * User name fields needed by fullname(), for every supported Moodle version.
     *
     * @return string
     */
    protected static function user_fields(): string {
        return 'u.username, u.idnumber, u.email, u.firstname, u.lastname, u.firstnamephonetic,
                u.lastnamephonetic, u.middlename, u.alternatename';
    }

    /**
     * Full name for a log row joined to the user table, falling back to the name BigBlueButton saw.
     *
     * @param \stdClass $row
     * @param string $fallback
     * @return string
     */
    public static function display_name(\stdClass $row, string $fallback = ''): string {
        if (!empty($row->username)) {
            $user = (object) [
                'firstname' => $row->firstname,
                'lastname' => $row->lastname,
                'firstnamephonetic' => $row->firstnamephonetic,
                'lastnamephonetic' => $row->lastnamephonetic,
                'middlename' => $row->middlename,
                'alternatename' => $row->alternatename,
            ];
            return fullname($user);
        }
        return $fallback;
    }

    /**
     * Participants of the session that produced a recording, one row per person.
     *
     * Uses the indexed (courseid, bigbluebuttonbnid) columns, narrows by the recording's start time
     * in the JSON with a portable LIKE, and confirms each row's link in PHP.
     *
     * @param \stdClass $recording row from bigbluebuttonbn_recordings
     * @return array[] engagement rows with user details, ordered by name
     */
    public static function participants(\stdClass $recording): array {
        global $DB;

        $start = self::start_part((string) $recording->recordingid);
        if ($start === '') {
            return [];
        }
        $sql = 'SELECT l.id, l.userid, l.meetingid, l.meta, l.timecreated, ' . self::user_fields() . '
                  FROM {bigbluebuttonbn_logs} l
             LEFT JOIN {user} u ON u.id = l.userid
                 WHERE l.courseid = :courseid
                   AND l.bigbluebuttonbnid = :bbbid
                   AND l.log = :log
                   AND ' . $DB->sql_like('l.meta', ':startpattern') . '
              ORDER BY l.id ASC';
        $rows = $DB->get_records_sql($sql, [
            'courseid' => $recording->courseid,
            'bbbid' => $recording->bigbluebuttonbnid,
            'log' => logger::EVENT_SUMMARY,
            'startpattern' => '%-' . $DB->sql_like_escape($start) . '"%',
        ]);

        $participants = [];
        foreach ($rows as $row) {
            $parsed = self::parse_summary($row->meta);
            if (self::recording_key((string) $row->meetingid, $parsed['recordid']) !== $recording->recordingid) {
                continue;
            }
            $participants[] = $parsed + [
                'logid' => (int) $row->id,
                'userid' => (int) $row->userid,
                'username' => $row->username,
                'idnumber' => $row->idnumber,
                'email' => $row->email,
                'fullname' => self::display_name($row, $parsed['participantname']),
                'timecreated' => (int) $row->timecreated,
            ];
        }
        usort($participants, fn($a, $b) => strcasecmp($a['fullname'], $b['fullname']));
        return $participants;
    }

    /**
     * People who watched a recording, newest first.
     *
     * @param \stdClass $recording row from bigbluebuttonbn_recordings
     * @return array[]
     */
    public static function views(\stdClass $recording): array {
        global $DB;

        $sql = 'SELECT l.id, l.userid, l.meta, l.timecreated, ' . self::user_fields() . '
                  FROM {bigbluebuttonbn_logs} l
             LEFT JOIN {user} u ON u.id = l.userid
                 WHERE l.courseid = :courseid
                   AND l.bigbluebuttonbnid = :bbbid
                   AND l.log = :log
                   AND ' . $DB->sql_like('l.meta', ':idpattern') . '
              ORDER BY l.timecreated DESC, l.id DESC';
        $rows = $DB->get_records_sql($sql, [
            'courseid' => $recording->courseid,
            'bbbid' => $recording->bigbluebuttonbnid,
            'log' => logger::EVENT_PLAYED,
            'idpattern' => '%"recordingid":' . (int) $recording->id . '%',
        ]);

        $views = [];
        foreach ($rows as $row) {
            $meta = json_decode((string) $row->meta, true);
            if (!is_array($meta) || (int) ($meta['recordingid'] ?? 0) !== (int) $recording->id) {
                continue;
            }
            $views[] = [
                'logid' => (int) $row->id,
                'userid' => (int) $row->userid,
                'username' => $row->username,
                'idnumber' => $row->idnumber,
                'email' => $row->email,
                'fullname' => self::display_name($row),
                'timeviewed' => (int) $row->timecreated,
            ];
        }
        return $views;
    }

    /**
     * Headline stats for a page of recordings, in two queries (never one per recording).
     *
     * @param \stdClass[] $recordings rows with id, courseid, bigbluebuttonbnid and recordingid
     * @return array[] keyed by recording id: attendees, avgduration, talktime, chats, raisehand, views
     */
    public static function stats_for_recordings(array $recordings): array {
        global $DB;

        $stats = [];
        $bykey = [];
        $summaryor = [];
        $playedor = [];
        $params = ['summary' => logger::EVENT_SUMMARY, 'played' => logger::EVENT_PLAYED];
        $i = 0;
        foreach ($recordings as $recording) {
            $id = (int) $recording->id;
            $stats[$id] = ['attendees' => 0, 'durations' => [], 'talktime' => null, 'chats' => null,
                'raisehand' => null, 'views' => 0];
            $i++;
            $params["c{$i}"] = $recording->courseid;
            $params["b{$i}"] = $recording->bigbluebuttonbnid;
            $params["v{$i}"] = '%"recordingid":' . $id . '%';
            $playedor[] = "(l.courseid = :c{$i}x AND l.bigbluebuttonbnid = :b{$i}x AND " .
                $DB->sql_like('l.meta', ":v{$i}") . ')';
            $params["c{$i}x"] = $recording->courseid;
            $params["b{$i}x"] = $recording->bigbluebuttonbnid;
            $start = self::start_part((string) $recording->recordingid);
            if ($start !== '') {
                $bykey[$recording->recordingid] = $id;
                $params["s{$i}"] = '%-' . $DB->sql_like_escape($start) . '"%';
                $summaryor[] = "(l.courseid = :c{$i} AND l.bigbluebuttonbnid = :b{$i} AND " .
                    $DB->sql_like('l.meta', ":s{$i}") . ')';
            } else {
                unset($params["c{$i}"], $params["b{$i}"]);
            }
        }
        if (!$stats) {
            return [];
        }

        if ($summaryor) {
            $sql = 'SELECT l.id, l.meetingid, l.meta FROM {bigbluebuttonbn_logs} l
                     WHERE l.log = :summary AND (' . implode(' OR ', $summaryor) . ')';
            $sparams = array_filter(
                $params,
                fn($key) => preg_match('/^(summary|[cbs]\d+)$/', $key),
                ARRAY_FILTER_USE_KEY
            );
            $rs = $DB->get_recordset_sql($sql, $sparams);
            foreach ($rs as $row) {
                $parsed = self::parse_summary($row->meta);
                $key = self::recording_key((string) $row->meetingid, $parsed['recordid']);
                if ($key === null || !isset($bykey[$key])) {
                    continue;
                }
                $stat = &$stats[$bykey[$key]];
                $stat['attendees']++;
                if ($parsed['duration'] !== null) {
                    $stat['durations'][] = $parsed['duration'];
                }
                foreach (['talktime', 'chats', 'raisehand'] as $field) {
                    if ($parsed[$field] !== null) {
                        $stat[$field] = (int) $stat[$field] + $parsed[$field];
                    }
                }
                unset($stat);
            }
            $rs->close();
        }

        $sql = 'SELECT l.id, l.meta FROM {bigbluebuttonbn_logs} l
                 WHERE l.log = :played AND (' . implode(' OR ', $playedor) . ')';
        $pparams = array_filter(
            $params,
            fn($key) => preg_match('/^(played|v\d+|[cb]\d+x)$/', $key),
            ARRAY_FILTER_USE_KEY
        );
        $rs = $DB->get_recordset_sql($sql, $pparams);
        foreach ($rs as $row) {
            $meta = json_decode((string) $row->meta, true);
            $rid = is_array($meta) ? (int) ($meta['recordingid'] ?? 0) : 0;
            if (isset($stats[$rid])) {
                $stats[$rid]['views']++;
            }
        }
        $rs->close();

        foreach ($stats as &$stat) {
            $stat['avgduration'] = $stat['durations'] ? (int) round(array_sum($stat['durations']) / count($stat['durations']))
                : null;
            unset($stat['durations']);
        }
        unset($stat);
        return $stats;
    }

    /**
     * Totals and averages for a session's participants.
     *
     * @param array[] $participants output of {@see participants()}
     * @return array
     */
    public static function session_totals(array $participants): array {
        $durations = array_filter(array_column($participants, 'duration'), fn($v) => $v !== null);
        $totals = [
            'participants' => count($participants),
            'moderators' => count(array_filter(array_column($participants, 'moderator'))),
            'avgduration' => $durations ? (int) round(array_sum($durations) / count($durations)) : null,
            'maxduration' => $durations ? max($durations) : null,
        ];
        foreach (self::METRICS as $field) {
            $values = array_filter(array_column($participants, $field), fn($v) => $v !== null);
            $totals[$field] = $values ? array_sum($values) : null;
        }
        return $totals;
    }

    /**
     * Shared WHERE clause for the incremental feeds.
     *
     * @param string $log logger event name
     * @param array $filters sinceid, fromtime, totime, categoryid
     * @return array [string $where, array $params]
     */
    protected static function feed_where(string $log, array $filters): array {
        global $DB;

        $conditions = ['l.log = :feedlog', 'l.id > :feedsinceid'];
        $params = ['feedlog' => $log, 'feedsinceid' => max(0, (int) ($filters['sinceid'] ?? 0))];
        if (!empty($filters['fromtime'])) {
            $conditions[] = 'l.timecreated >= :feedfrom';
            $params['feedfrom'] = (int) $filters['fromtime'];
        }
        if (!empty($filters['totime'])) {
            $conditions[] = 'l.timecreated <= :feedto';
            $params['feedto'] = (int) $filters['totime'];
        }
        if (!empty($filters['categoryid'])) {
            $conditions[] = '(cat.id = :feedcat OR ' . $DB->sql_like('cat.path', ':feedcatpath') . ')';
            $params['feedcat'] = (int) $filters['categoryid'];
            $params['feedcatpath'] = '%/' . (int) $filters['categoryid'] . '/%';
        }
        return [implode(' AND ', $conditions), $params];
    }

    /**
     * FROM clause for the incremental feeds.
     *
     * @return string
     */
    protected static function feed_from(): string {
        return '{bigbluebuttonbn_logs} l
           LEFT JOIN {user} u ON u.id = l.userid
           LEFT JOIN {course} c ON c.id = l.courseid
           LEFT JOIN {course_categories} cat ON cat.id = c.category';
    }

    /**
     * One page of engagement rows for the web service, ordered by log ID for incremental sync.
     *
     * @param array $filters sinceid, fromtime, totime, categoryid
     * @param int $limit
     * @return array [int $total, array[] $rows]
     */
    public static function engagement_feed(array $filters, int $limit): array {
        global $DB;

        [$where, $params] = self::feed_where(logger::EVENT_SUMMARY, $filters);
        $total = (int) $DB->count_records_sql('SELECT COUNT(1) FROM ' . self::feed_from() . ' WHERE ' . $where, $params);
        if ($total === 0) {
            return [0, []];
        }
        $sql = 'SELECT l.id, l.courseid, l.bigbluebuttonbnid, l.userid, l.meetingid, l.meta, l.timecreated,
                       c.shortname AS courseshortname, c.category AS categoryid, ' . self::user_fields() . '
                  FROM ' . self::feed_from() . '
                 WHERE ' . $where . '
              ORDER BY l.id ASC';
        $logs = $DB->get_records_sql($sql, $params, 0, $limit);

        $parsed = [];
        $keys = [];
        foreach ($logs as $log) {
            $summary = self::parse_summary($log->meta);
            $key = self::recording_key((string) $log->meetingid, $summary['recordid']);
            $parsed[$log->id] = [$summary, $key];
            if ($key !== null) {
                $keys[$key] = true;
            }
        }
        $recordings = self::recordings_by_key(array_keys($keys));

        $rows = [];
        foreach ($logs as $log) {
            [$summary, $key] = $parsed[$log->id];
            $recording = $key !== null ? ($recordings[$key] ?? null) : null;
            $rows[] = $summary + [
                'id' => (int) $log->id,
                'recordingdbid' => $recording ? (int) $recording->id : null,
                'recordingid' => $recording ? $recording->recordingid : null,
                'bigbluebuttonbnid' => (int) $log->bigbluebuttonbnid,
                'courseid' => (int) $log->courseid,
                'courseshortname' => $log->courseshortname,
                'categoryid' => $log->categoryid === null ? null : (int) $log->categoryid,
                'meetingid' => (string) $log->meetingid,
                'userid' => (int) $log->userid,
                'username' => $log->username,
                'idnumber' => $log->idnumber,
                'email' => $log->email,
                'fullname' => self::display_name($log, $summary['participantname']),
                'timecreated' => (int) $log->timecreated,
            ];
        }
        return [$total, $rows];
    }

    /**
     * One page of recording views for the web service, ordered by log ID for incremental sync.
     *
     * @param array $filters sinceid, fromtime, totime, categoryid
     * @param int $limit
     * @return array [int $total, array[] $rows]
     */
    public static function views_feed(array $filters, int $limit): array {
        global $DB;

        [$where, $params] = self::feed_where(logger::EVENT_PLAYED, $filters);
        $total = (int) $DB->count_records_sql('SELECT COUNT(1) FROM ' . self::feed_from() . ' WHERE ' . $where, $params);
        if ($total === 0) {
            return [0, []];
        }
        $sql = 'SELECT l.id, l.courseid, l.bigbluebuttonbnid, l.userid, l.meta, l.timecreated,
                       c.shortname AS courseshortname, c.category AS categoryid, ' . self::user_fields() . '
                  FROM ' . self::feed_from() . '
                 WHERE ' . $where . '
              ORDER BY l.id ASC';
        $logs = $DB->get_records_sql($sql, $params, 0, $limit);

        $ids = [];
        foreach ($logs as $log) {
            $meta = json_decode((string) $log->meta, true);
            $log->recordingdbid = is_array($meta) && isset($meta['recordingid']) ? (int) $meta['recordingid'] : null;
            if ($log->recordingdbid) {
                $ids[$log->recordingdbid] = true;
            }
        }
        $recordings = [];
        if ($ids) {
            [$insql, $inparams] = $DB->get_in_or_equal(array_keys($ids), SQL_PARAMS_NAMED, 'rec');
            $recordings = $DB->get_records_select_menu('bigbluebuttonbn_recordings', "id $insql", $inparams, '', 'id, recordingid');
        }

        $rows = [];
        foreach ($logs as $log) {
            $rows[] = [
                'id' => (int) $log->id,
                'recordingdbid' => $log->recordingdbid,
                'recordingid' => $log->recordingdbid ? ($recordings[$log->recordingdbid] ?? null) : null,
                'bigbluebuttonbnid' => (int) $log->bigbluebuttonbnid,
                'courseid' => (int) $log->courseid,
                'courseshortname' => $log->courseshortname,
                'categoryid' => $log->categoryid === null ? null : (int) $log->categoryid,
                'userid' => (int) $log->userid,
                'username' => $log->username,
                'idnumber' => $log->idnumber,
                'email' => $log->email,
                'fullname' => self::display_name($log),
                'timeviewed' => (int) $log->timecreated,
            ];
        }
        return [$total, $rows];
    }

    /**
     * Recordings for a set of BigBlueButton recording IDs, in one query.
     *
     * @param string[] $keys
     * @return \stdClass[] keyed by recordingid
     */
    protected static function recordings_by_key(array $keys): array {
        global $DB;

        if (!$keys) {
            return [];
        }
        [$insql, $inparams] = $DB->get_in_or_equal($keys, SQL_PARAMS_NAMED, 'key');
        $result = [];
        $records = $DB->get_records_select('bigbluebuttonbn_recordings', "recordingid $insql", $inparams, '', 'id, recordingid');
        foreach ($records as $rec) {
            $result[$rec->recordingid] = $rec;
        }
        return $result;
    }

    /**
     * Site-wide engagement figures for the summary tiles.
     *
     * @return \stdClass sessions, participants (distinct people), views
     */
    public static function site_summary(): \stdClass {
        global $DB;

        $engagement = $DB->get_record_sql(
            'SELECT COUNT(DISTINCT meetingid) AS sessions, COUNT(DISTINCT userid) AS people
               FROM {bigbluebuttonbn_logs}
              WHERE log = :log',
            ['log' => logger::EVENT_SUMMARY]
        );
        $views = $DB->count_records('bigbluebuttonbn_logs', ['log' => logger::EVENT_PLAYED]);
        return (object) [
            'sessions' => (int) ($engagement->sessions ?? 0),
            'people' => (int) ($engagement->people ?? 0),
            'views' => (int) $views,
        ];
    }
}
