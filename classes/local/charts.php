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

use core\chart_bar;
use core\chart_series;

/**
 * Builds the session page's charts with Moodle's chart API (each chart also offers an accessible data table).
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class charts {
    /** @var string Moodle blue. */
    public const BLUE = '#0f6cbf';
    /** @var string Success green. */
    public const GREEN = '#357a32';
    /** @var string Warning amber. */
    public const AMBER = '#f0ad4e';
    /** @var string Neutral grey. */
    public const GREY = '#8f959e';
    /** @var string Info teal. */
    public const TEAL = '#008196';
    /** @var string Indigo. */
    public const INDIGO = '#6f42c1';

    /**
     * Minutes in session per participant (longest first), as horizontal bars.
     *
     * @param array[] $participants output of {@see engagement_query::participants()}
     * @param int $max most bars to draw
     * @return chart_bar|null null when no durations are known
     */
    public static function participant_minutes(array $participants, int $max = 30): ?chart_bar {
        $withtime = array_values(array_filter($participants, fn($p) => $p['duration'] !== null));
        if (!$withtime) {
            return null;
        }
        usort($withtime, fn($a, $b) => $b['duration'] <=> $a['duration']);
        $withtime = array_slice($withtime, 0, $max);

        $chart = new chart_bar();
        $chart->set_horizontal(true);
        $chart->set_stacked(true);
        $chart->set_title(get_string('chart_minutes', 'report_bbbanalytics'));
        $chart->set_labels(array_map(fn($p) => export_guard::plain((string) $p['fullname']), $withtime));
        $talk = array_map(fn($p) => round(min((int) ($p['talktime'] ?? 0), $p['duration']) / 60, 1), $withtime);
        $rest = array_map(fn($p, $t) => round(max(0, $p['duration'] / 60 - $t), 1), $withtime, $talk);
        $chart->add_series(self::series(get_string('chart_talking', 'report_bbbanalytics'), $talk, self::BLUE));
        $chart->add_series(self::series(get_string('chart_listening', 'report_bbbanalytics'), $rest, '#9fc4e5'));
        $chart->get_xaxis(0, true)->set_label(get_string('minutes', 'report_bbbanalytics'));
        return $chart;
    }

    /**
     * Session interaction totals (chat messages, times talked, hand raises, poll votes, reactions).
     *
     * @param array $totals output of {@see engagement_query::session_totals()}
     * @return chart_bar
     */
    public static function interactions(array $totals): chart_bar {
        $labels = [
            get_string('metric_chats', 'report_bbbanalytics'),
            get_string('metric_talks', 'report_bbbanalytics'),
            get_string('metric_raisehand', 'report_bbbanalytics'),
            get_string('metric_pollvotes', 'report_bbbanalytics'),
            get_string('metric_emojis', 'report_bbbanalytics'),
        ];
        $values = [
            (int) ($totals['chats'] ?? 0),
            (int) ($totals['talks'] ?? 0),
            (int) ($totals['raisehand'] ?? 0),
            (int) ($totals['pollvotes'] ?? 0),
            (int) ($totals['emojis'] ?? 0),
        ];
        $chart = new chart_bar();
        $chart->set_title(get_string('chart_interactions', 'report_bbbanalytics'));
        $chart->set_labels($labels);
        $series = self::series(get_string('chart_count', 'report_bbbanalytics'), $values, self::BLUE);
        $series->set_colors([self::BLUE, self::INDIGO, self::AMBER, self::TEAL, self::GREEN]);
        $chart->add_series($series);
        $chart->set_legend_options(['display' => false]);
        return $chart;
    }

    /**
     * A coloured chart series.
     *
     * @param string $label
     * @param array $values
     * @param string $colour
     * @return chart_series
     */
    protected static function series(string $label, array $values, string $colour): chart_series {
        $series = new chart_series($label, $values);
        $series->set_color($colour);
        return $series;
    }
}
