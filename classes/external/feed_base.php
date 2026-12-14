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
use core_external\external_value;

/**
 * Shared parameters and checks for the incremental engagement and views feeds.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class feed_base extends external_api {
    /** @var int Default page size. */
    public const DEFAULT_LIMIT = 1000;

    /** @var int Largest page size allowed. */
    public const MAX_LIMIT = 5000;

    /**
     * Parameter definition shared by both feeds.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'sinceid' => new external_value(
                PARAM_INT,
                'Only rows with an ID greater than this (pass the previous response\'s lastid)',
                VALUE_DEFAULT,
                0
            ),
            'fromtime' => new external_value(PARAM_INT, 'Only rows logged at or after this Unix time', VALUE_DEFAULT, 0),
            'totime' => new external_value(PARAM_INT, 'Only rows logged at or before this Unix time', VALUE_DEFAULT, 0),
            'categoryid' => new external_value(
                PARAM_INT,
                'Only courses in this category or its subcategories',
                VALUE_DEFAULT,
                0
            ),
            'limit' => new external_value(
                PARAM_INT,
                'Page size (1 to ' . self::MAX_LIMIT . ')',
                VALUE_DEFAULT,
                self::DEFAULT_LIMIT
            ),
        ]);
    }

    /**
     * Validate parameters, context and both capabilities; return clean filters and limit.
     *
     * @param array $raw
     * @return array [array $filters, int $limit]
     */
    protected static function prepare(array $raw): array {
        $params = self::validate_parameters(self::execute_parameters(), $raw);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('report/bbbanalytics:view', $context);
        require_capability('report/bbbanalytics:viewengagement', $context);

        $filters = [
            'sinceid' => max(0, (int) $params['sinceid']),
            'fromtime' => max(0, (int) $params['fromtime']),
            'totime' => max(0, (int) $params['totime']),
            'categoryid' => max(0, (int) $params['categoryid']),
        ];
        return [$filters, min(self::MAX_LIMIT, max(1, (int) $params['limit']))];
    }

    /**
     * Plain text for a stored name (filters applied, tags removed, no HTML entities).
     *
     * @param string|null $value
     * @return string|null
     */
    protected static function plain(?string $value): ?string {
        if ($value === null || $value === '') {
            return $value;
        }
        return \report_bbbanalytics\local\export_guard::plain($value);
    }

    /**
     * ISO-8601 (UTC) for a Unix time, or null.
     *
     * @param int|null $time
     * @return string|null
     */
    protected static function iso(?int $time): ?string {
        return $time ? gmdate('Y-m-d\TH:i:s\Z', $time) : null;
    }
}
