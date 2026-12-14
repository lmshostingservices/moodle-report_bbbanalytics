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
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use core_external\util;
use report_bbbanalytics\local\recording_query;
use report_bbbanalytics\table\recordings_table;

/**
 * Read-only web service returning BigBlueButton recordings with course and category details.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_recordings extends external_api {
    /** @var int Default page size. */
    public const DEFAULT_LIMIT = 500;

    /** @var int Largest page size allowed. */
    public const MAX_LIMIT = 2000;

    /**
     * Parameter definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'sinceid' => new external_value(PARAM_INT, 'Only recordings with a database ID greater than this', VALUE_DEFAULT, 0),
            'fromtime' => new external_value(PARAM_INT, 'Only recordings created at or after this Unix time', VALUE_DEFAULT, 0),
            'totime' => new external_value(PARAM_INT, 'Only recordings created at or before this Unix time', VALUE_DEFAULT, 0),
            'status' => new external_value(PARAM_INT, 'Only recordings with this status code (-1 for any)', VALUE_DEFAULT, -1),
            'categoryid' => new external_value(PARAM_INT, 'Only courses in this category or its subcategories', VALUE_DEFAULT, 0),
            'limit' => new external_value(
                PARAM_INT,
                'Page size (1 to ' . self::MAX_LIMIT . ')',
                VALUE_DEFAULT,
                self::DEFAULT_LIMIT
            ),
            'offset' => new external_value(PARAM_INT, 'Number of matching records to skip', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Return recordings matching the filters, ordered by recording database ID ascending.
     *
     * @param int $sinceid
     * @param int $fromtime
     * @param int $totime
     * @param int $status
     * @param int $categoryid
     * @param int $limit
     * @param int $offset
     * @return array
     */
    public static function execute(
        int $sinceid = 0,
        int $fromtime = 0,
        int $totime = 0,
        int $status = -1,
        int $categoryid = 0,
        int $limit = self::DEFAULT_LIMIT,
        int $offset = 0
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'sinceid' => $sinceid,
            'fromtime' => $fromtime,
            'totime' => $totime,
            'status' => $status,
            'categoryid' => $categoryid,
            'limit' => $limit,
            'offset' => $offset,
        ]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('report/bbbanalytics:view', $context);

        $limit = min(self::MAX_LIMIT, max(1, (int) $params['limit']));
        $offset = max(0, (int) $params['offset']);
        $filters = recording_query::clean_filters($params);

        $total = recording_query::count($filters);
        $rows = $total > $offset ? recording_query::fetch($filters, $limit, $offset) : [];

        $recordings = [];
        foreach ($rows as $row) {
            $recordings[] = [
                'id' => (int) $row->id,
                'recordingid' => (string) $row->recordingid,
                'bigbluebuttonbnid' => (int) $row->bigbluebuttonbnid,
                'activityname' => $row->activityname === null ? null : self::plain($row->activityname, $context),
                'cmid' => $row->cmid === null ? null : (int) $row->cmid,
                'status' => (int) $row->status,
                'statuslabel' => recording_query::status_label((int) $row->status),
                'courseid' => (int) $row->courseid,
                'courseshortname' => $row->courseshortname === null ? null : self::plain($row->courseshortname, $context),
                'coursefullname' => $row->coursefullname === null ? null : self::plain($row->coursefullname, $context),
                'categoryid' => $row->categoryid === null ? null : (int) $row->categoryid,
                'categoryname' => $row->categoryname === null ? null : self::plain($row->categoryname, $context),
                'timecreated' => (int) $row->timecreated,
                'timecreatediso' => recordings_table::iso_time((int) $row->timecreated),
                'timemodified' => (int) $row->timemodified,
                'timemodifiediso' => recordings_table::iso_time((int) $row->timemodified),
            ];
        }

        return [
            'total' => $total,
            'hasmore' => ($offset + count($recordings)) < $total,
            'recordings' => $recordings,
        ];
    }

    /**
     * Plain text for a name: filters applied, tags removed, entities decoded.
     *
     * @param string|null $value
     * @param \context $context
     * @return string|null
     */
    protected static function plain(?string $value, \context $context): ?string {
        if ($value === null) {
            return null;
        }
        return util::format_string($value, $context, true, ['escape' => false]);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'total' => new external_value(PARAM_INT, 'Number of recordings matching the filters'),
            'hasmore' => new external_value(PARAM_BOOL, 'Whether more matching recordings exist after this page'),
            'recordings' => new external_multiple_structure(
                new external_single_structure([
                    'id' => new external_value(PARAM_INT, 'Recording database ID'),
                    'recordingid' => new external_value(PARAM_RAW, 'BigBlueButton recording ID'),
                    'bigbluebuttonbnid' => new external_value(PARAM_INT, 'BigBlueButton activity instance ID'),
                    'activityname' => new external_value(PARAM_TEXT, 'Activity name', VALUE_REQUIRED, null, NULL_ALLOWED),
                    'cmid' => new external_value(PARAM_INT, 'Course module ID', VALUE_REQUIRED, null, NULL_ALLOWED),
                    'status' => new external_value(PARAM_INT, 'Raw status code'),
                    'statuslabel' => new external_value(PARAM_TEXT, 'Status label'),
                    'courseid' => new external_value(PARAM_INT, 'Course ID'),
                    'courseshortname' => new external_value(PARAM_TEXT, 'Course short name', VALUE_REQUIRED, null, NULL_ALLOWED),
                    'coursefullname' => new external_value(PARAM_TEXT, 'Course full name', VALUE_REQUIRED, null, NULL_ALLOWED),
                    'categoryid' => new external_value(PARAM_INT, 'Course category ID', VALUE_REQUIRED, null, NULL_ALLOWED),
                    'categoryname' => new external_value(PARAM_TEXT, 'Course category name', VALUE_REQUIRED, null, NULL_ALLOWED),
                    'timecreated' => new external_value(PARAM_INT, 'Time created (Unix time)'),
                    'timecreatediso' => new external_value(PARAM_TEXT, 'Time created (ISO-8601, UTC)'),
                    'timemodified' => new external_value(PARAM_INT, 'Time modified (Unix time)'),
                    'timemodifiediso' => new external_value(PARAM_TEXT, 'Time modified (ISO-8601, UTC)'),
                ])
            ),
        ]);
    }
}
