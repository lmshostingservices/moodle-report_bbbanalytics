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

use mod_bigbluebuttonbn\recording;

/**
 * Builds the single joined, parameterised query used by the report, downloads and web service.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recording_query {
    /** @var int Filter value meaning "any status". */
    public const STATUS_ANY = -1;

    /**
     * Recording statuses as defined by mod_bigbluebuttonbn, mapped to language string keys.
     *
     * @return array<int, string> status code => language string identifier
     */
    public static function status_keys(): array {
        return [
            recording::RECORDING_STATUS_AWAITING => 'status_awaiting',
            recording::RECORDING_STATUS_DISMISSED => 'status_dismissed',
            recording::RECORDING_STATUS_PROCESSED => 'status_processed',
            recording::RECORDING_STATUS_NOTIFIED => 'status_notified',
            recording::RECORDING_STATUS_RESET => 'status_reset',
            recording::RECORDING_STATUS_DELETED => 'status_deleted',
        ];
    }

    /**
     * Statuses counted as "awaiting or processing" (not yet available, not final).
     *
     * @return int[]
     */
    public static function pending_statuses(): array {
        return [
            recording::RECORDING_STATUS_AWAITING,
            recording::RECORDING_STATUS_NOTIFIED,
            recording::RECORDING_STATUS_RESET,
        ];
    }

    /**
     * Human-readable label for a status code, falling back to the raw code for unknown values.
     *
     * @param int|null $status
     * @return string
     */
    public static function status_label(?int $status): string {
        $keys = self::status_keys();
        if ($status !== null && isset($keys[$status])) {
            return get_string($keys[$status], 'report_bbbanalytics');
        }
        return get_string('status_unknown', 'report_bbbanalytics', (string) $status);
    }

    /**
     * Visual tone for a status badge.
     *
     * @param int|null $status
     * @return string one of success, info, warning, neutral, danger
     */
    public static function status_tone(?int $status): string {
        switch ($status) {
            case recording::RECORDING_STATUS_PROCESSED:
                return 'success';
            case recording::RECORDING_STATUS_NOTIFIED:
            case recording::RECORDING_STATUS_RESET:
                return 'info';
            case recording::RECORDING_STATUS_AWAITING:
                return 'warning';
            case recording::RECORDING_STATUS_DELETED:
                return 'danger';
            default:
                return 'neutral';
        }
    }

    /**
     * Normalise raw filter input into a clean filter array.
     *
     * @param array $raw keys: sinceid, fromtime, totime, status, categoryid, coursesearch
     * @return array
     */
    public static function clean_filters(array $raw): array {
        $status = isset($raw['status']) && $raw['status'] !== null ? (int) $raw['status'] : self::STATUS_ANY;
        return [
            'sinceid' => max(0, (int) ($raw['sinceid'] ?? 0)),
            'fromtime' => max(0, (int) ($raw['fromtime'] ?? 0)),
            'totime' => max(0, (int) ($raw['totime'] ?? 0)),
            'status' => $status < 0 ? self::STATUS_ANY : $status,
            'categoryid' => max(0, (int) ($raw['categoryid'] ?? 0)),
            'coursesearch' => trim((string) ($raw['coursesearch'] ?? '')),
        ];
    }

    /**
     * Whole number with the language's thousands separator (for example 130,768).
     *
     * @param int $number
     * @return string
     */
    public static function format_count(int $number): string {
        return number_format($number, 0, '', get_string('thousandssep', 'langconfig'));
    }

    /**
     * Convert a YYYY-MM-DD date (in the user's timezone) to a Unix time.
     *
     * @param string $date
     * @param bool $endofday true for 23:59:59 on that day, false for 00:00:00
     * @return int 0 when the date is empty or invalid
     */
    public static function date_to_time(string $date, bool $endofday = false): int {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return 0;
        }
        if ($endofday) {
            return make_timestamp((int) $m[1], (int) $m[2], (int) $m[3], 23, 59, 59);
        }
        return make_timestamp((int) $m[1], (int) $m[2], (int) $m[3]);
    }

    /**
     * SELECT list shared by every consumer.
     *
     * @return string
     */
    public static function fields(): string {
        return 'r.id, r.recordingid, r.bigbluebuttonbnid, b.name AS activityname, cm.id AS cmid,
                r.status, r.courseid, c.shortname AS courseshortname, c.fullname AS coursefullname,
                c.category AS categoryid, cat.name AS categoryname,
                r.timecreated AS timecreated, r.timemodified AS timemodified';
    }

    /**
     * FROM clause with every join (LEFT joins keep orphaned recordings visible).
     *
     * @return string
     */
    public static function from(): string {
        return '{bigbluebuttonbn_recordings} r
       LEFT JOIN {bigbluebuttonbn} b ON b.id = r.bigbluebuttonbnid
       LEFT JOIN {modules} md ON md.name = :rbamodname
       LEFT JOIN {course_modules} cm ON cm.module = md.id AND cm.instance = r.bigbluebuttonbnid
       LEFT JOIN {course} c ON c.id = r.courseid
       LEFT JOIN {course_categories} cat ON cat.id = c.category';
    }

    /**
     * Parameters used by {@see from()}.
     *
     * @return array
     */
    public static function from_params(): array {
        return ['rbamodname' => 'bigbluebuttonbn'];
    }

    /**
     * Build the WHERE clause and parameters for a set of filters.
     *
     * @param array $filters output of {@see clean_filters()}
     * @return array [string $where, array $params]
     */
    public static function where(array $filters): array {
        global $DB;

        $conditions = ['1 = 1'];
        $params = [];

        if (!empty($filters['sinceid'])) {
            $conditions[] = 'r.id > :rbasinceid';
            $params['rbasinceid'] = $filters['sinceid'];
        }
        if (!empty($filters['fromtime'])) {
            $conditions[] = 'r.timecreated >= :rbafromtime';
            $params['rbafromtime'] = $filters['fromtime'];
        }
        if (!empty($filters['totime'])) {
            $conditions[] = 'r.timecreated <= :rbatotime';
            $params['rbatotime'] = $filters['totime'];
        }
        if (isset($filters['status']) && $filters['status'] !== self::STATUS_ANY) {
            $conditions[] = 'r.status = :rbastatus';
            $params['rbastatus'] = $filters['status'];
        }
        if (!empty($filters['categoryid'])) {
            // The category itself or any of its subcategories.
            $conditions[] = '(cat.id = :rbacatid OR ' . $DB->sql_like('cat.path', ':rbacatpath') . ')';
            $params['rbacatid'] = $filters['categoryid'];
            $params['rbacatpath'] = '%/' . $filters['categoryid'] . '/%';
        }
        if (($filters['coursesearch'] ?? '') !== '') {
            $like = '%' . $DB->sql_like_escape($filters['coursesearch']) . '%';
            $conditions[] = '(' . $DB->sql_like('c.shortname', ':rbacs1', false, false) .
                ' OR ' . $DB->sql_like('c.fullname', ':rbacs2', false, false) . ')';
            $params['rbacs1'] = $like;
            $params['rbacs2'] = $like;
        }

        return [implode(' AND ', $conditions), $params];
    }

    /**
     * Count the recordings matching the filters.
     *
     * @param array $filters
     * @return int
     */
    public static function count(array $filters): int {
        global $DB;
        [$where, $params] = self::where($filters);
        $from = self::count_from($filters);
        if ($from === self::from()) {
            $params += self::from_params();
        }
        return (int) $DB->count_records_sql('SELECT COUNT(1) FROM ' . $from . ' WHERE ' . $where, $params);
    }

    /**
     * FROM clause for counting: the joins are only needed when filtering by category or course.
     *
     * On large sites this turns a five-table count into a single-table count.
     *
     * @param array $filters
     * @return string
     */
    public static function count_from(array $filters): string {
        if (!empty($filters['categoryid']) || ($filters['coursesearch'] ?? '') !== '') {
            return self::from();
        }
        return '{bigbluebuttonbn_recordings} r';
    }

    /**
     * Fetch one page of recordings, ordered by recording ID ascending (stable for incremental sync).
     *
     * @param array $filters
     * @param int $limit
     * @param int $offset
     * @return \stdClass[]
     */
    public static function fetch(array $filters, int $limit, int $offset): array {
        global $DB;
        [$where, $params] = self::where($filters);
        $sql = 'SELECT ' . self::fields() . ' FROM ' . self::from() . ' WHERE ' . $where . ' ORDER BY r.id ASC';
        return $DB->get_records_sql($sql, $params + self::from_params(), $offset, $limit);
    }

    /**
     * One recording with its activity, course and category.
     *
     * @param int $id recording database ID
     * @return \stdClass|null
     */
    public static function get(int $id): ?\stdClass {
        global $DB;
        $sql = 'SELECT ' . self::fields() . ' FROM ' . self::from() . ' WHERE r.id = :rbaid';
        $record = $DB->get_record_sql($sql, self::from_params() + ['rbaid' => $id]);
        return $record ?: null;
    }

    /**
     * Site-wide summary figures in one aggregate query.
     *
     * @return \stdClass with total, processed, pending, courses
     */
    public static function summary(): \stdClass {
        global $DB;
        [$insql, $inparams] = $DB->get_in_or_equal(self::pending_statuses(), SQL_PARAMS_NAMED, 'rbapend');
        $sql = "SELECT COUNT(1) AS total,
                       COALESCE(SUM(CASE WHEN status = :rbaprocessed THEN 1 ELSE 0 END), 0) AS processed,
                       COALESCE(SUM(CASE WHEN status $insql THEN 1 ELSE 0 END), 0) AS pending,
                       COUNT(DISTINCT courseid) AS courses
                  FROM {bigbluebuttonbn_recordings}";
        $params = array_merge(['rbaprocessed' => recording::RECORDING_STATUS_PROCESSED], $inparams);
        $record = $DB->get_record_sql($sql, $params);

        return (object) [
            'total' => (int) ($record->total ?? 0),
            'processed' => (int) ($record->processed ?? 0),
            'pending' => (int) ($record->pending ?? 0),
            'courses' => (int) ($record->courses ?? 0),
        ];
    }
}
