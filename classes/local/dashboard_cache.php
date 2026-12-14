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
 * Short-lived cache for the site-wide dashboard figures and charts.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dashboard_cache {
    /**
     * Return a cached value, building and storing it when missing or expired.
     *
     * Chart keys include the user's timezone and the current month, because month boundaries depend on both.
     *
     * @param string $name short identifier (letters and underscores)
     * @param callable $builder builds the value when it is not cached
     * @param bool $pertimezone whether the value depends on the user's timezone and the current month
     * @return mixed
     */
    public static function get(string $name, callable $builder, bool $pertimezone = false) {
        $key = $name;
        if ($pertimezone) {
            $key .= '_' . sha1(\core_date::get_user_timezone() . '|' . userdate(time(), '%Y%m'));
        }
        $cache = \cache::make('report_bbbanalytics', 'dashboard');
        $value = $cache->get($key);
        if ($value === false) {
            $value = $builder();
            $cache->set($key, $value);
        }
        return $value;
    }
}
