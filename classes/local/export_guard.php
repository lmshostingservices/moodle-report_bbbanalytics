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

/**
 * Keeps downloaded text safe to open in spreadsheet software.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class export_guard {
    /** @var string[] Download formats opened by spreadsheet software that evaluates formulas. */
    public const SPREADSHEET_FORMATS = ['csv', 'excel', 'ods'];

    /**
     * Prefix values that a spreadsheet would treat as a formula, so they stay plain text.
     *
     * @param string|null $value
     * @param string $format dataformat being downloaded
     * @return string
     */
    public static function text(?string $value, string $format): string {
        $value = (string) $value;
        if (
            in_array($format, self::SPREADSHEET_FORMATS, true) && $value !== ''
                && strpbrk($value[0], "=+-@\t\r") !== false
        ) {
            return "'" . $value;
        }
        return $value;
    }

    /**
     * Plain text for a stored name: filters applied, tags removed, then guarded.
     *
     * @param string|null $value
     * @param string $format
     * @return string
     */
    public static function name(?string $value, string $format): string {
        if ($value === null || $value === '') {
            return '';
        }
        return self::text(self::plain($value), $format);
    }

    /**
     * Plain text for a stored name: filters applied, tags removed and HTML entities decoded.
     *
     * @param string $value
     * @return string
     */
    public static function plain(string $value): string {
        $text = format_string($value, true, ['context' => \context_system::instance(), 'escape' => false]);
        return html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
