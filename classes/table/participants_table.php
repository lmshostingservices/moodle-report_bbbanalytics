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

namespace report_bbbanalytics\table;

use core_table\flexible_table;
use html_writer;
use moodle_url;
use report_bbbanalytics\local\export_guard;

/**
 * Participants of one BigBlueButton session with their engagement, sortable and downloadable.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class participants_table extends flexible_table {
    /** @var array[] Participant rows from {@see \report_bbbanalytics\local\engagement_query::participants()}. */
    protected $participants;

    /** @var string[] Numeric columns that sort numerically. */
    protected const NUMERIC = ['duration', 'talktime', 'talks', 'chats', 'raisehand', 'pollvotes', 'emojis',
        'webcamtime', 'screensharetime', 'whiteboardmarks', 'firstjoin', 'lastleave', 'joincount', 'userid'];

    /**
     * Constructor.
     *
     * @param moodle_url $baseurl
     * @param array[] $participants
     * @param string $download dataformat being downloaded, or empty
     * @param string $filename download file name without extension
     */
    public function __construct(moodle_url $baseurl, array $participants, string $download, string $filename) {
        parent::__construct('report-bbbanalytics-participants');
        $this->participants = $participants;
        $this->define_baseurl($baseurl);

        $str = fn(string $key) => get_string($key, 'report_bbbanalytics');
        if ($download !== '') {
            $columns = [
                'userid' => $str('col_userid'),
                'username' => get_string('username'),
                'idnumber' => get_string('idnumber'),
                'fullname' => get_string('fullnameuser'),
                'email' => get_string('email'),
                'moderator' => $str('col_moderator'),
                'firstjoin' => $str('col_firstjoin'),
                'lastleave' => $str('col_lastleave'),
                'joincount' => $str('col_joincount'),
                'duration' => $str('col_durationseconds'),
                'talktime' => $str('col_talktimeseconds'),
                'talks' => $str('metric_talks'),
                'chats' => $str('metric_chats'),
                'raisehand' => $str('metric_raisehand'),
                'pollvotes' => $str('metric_pollvotes'),
                'emojis' => $str('metric_emojis'),
                'webcamtime' => $str('col_webcamseconds'),
                'screensharetime' => $str('col_screenshareseconds'),
                'whiteboardmarks' => $str('metric_whiteboardmarks'),
            ];
        } else {
            $columns = [
                'participant' => $str('col_participant'),
                'firstjoin' => $str('col_firstjoin'),
                'lastleave' => $str('col_lastleave'),
                'duration' => $str('col_duration'),
                'talktime' => $str('metric_talktime'),
                'talks' => $str('metric_talks'),
                'chats' => $str('metric_chats'),
                'raisehand' => $str('metric_raisehand'),
                'pollvotes' => $str('metric_pollvotes'),
                'emojis' => $str('metric_emojis'),
                'webcamtime' => $str('metric_webcamtime'),
                'screensharetime' => $str('metric_screensharetime'),
            ];
        }
        $this->define_columns(array_keys($columns));
        $this->define_headers(array_values($columns));
        $this->sortable(true, 'duration', SORT_DESC);
        $this->collapsible(false);
        $this->pageable(false);
        $this->is_downloadable(true);
        $this->show_download_buttons_at([TABLE_P_BOTTOM]);
        $this->set_attribute('class', 'flexible table generaltable report-bbbanalytics-table rba-participants');

        if ($download !== '') {
            // Settle sort preferences while the session is still open: starting a download closes it.
            $this->setup();
        }
        $this->is_downloading($download, $filename, get_string('participants', 'report_bbbanalytics'));
    }

    /**
     * Sort and print every row.
     */
    public function print_rows(): void {
        $rows = $this->participants;
        $sort = $this->get_sort_columns();
        if ($sort) {
            usort($rows, function (array $a, array $b) use ($sort): int {
                foreach ($sort as $column => $direction) {
                    $column = $column === 'participant' ? 'fullname' : $column;
                    if (in_array($column, self::NUMERIC, true)) {
                        $cmp = ($a[$column] ?? -1) <=> ($b[$column] ?? -1);
                    } else {
                        $cmp = strcasecmp((string) ($a[$column] ?? ''), (string) ($b[$column] ?? ''));
                    }
                    if ($cmp !== 0) {
                        return $direction === SORT_DESC ? -$cmp : $cmp;
                    }
                }
                return 0;
            });
        }
        foreach ($rows as $row) {
            $this->add_data_keyed($this->format_row((object) $row));
        }
    }

    /**
     * Participant name in downloads.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_fullname($row) {
        return export_guard::text($row->fullname, (string) $this->download);
    }

    /**
     * Participant name on screen, with a moderator badge and email address.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_participant($row) {
        $name = html_writer::span(
            s($row->fullname !== '' ? $row->fullname : get_string('unknownparticipant', 'report_bbbanalytics')),
            'rba-primary'
        );
        if (!empty($row->moderator)) {
            $name .= ' ' . html_writer::span(get_string('col_moderator', 'report_bbbanalytics'), 'rba-badge rba-badge--info');
        }
        if (!empty($row->email)) {
            $name .= html_writer::span(s($row->email), 'rba-meta');
        }
        return $name;
    }

    /**
     * Text columns in downloads.
     *
     * @param string $column
     * @param \stdClass $row
     * @return string|null
     */
    public function other_cols($column, $row) {
        if (in_array($column, ['username', 'idnumber', 'email'], true)) {
            return export_guard::text((string) $row->{$column}, (string) $this->download);
        }
        if ($column === 'moderator') {
            return empty($row->moderator) ? '0' : '1';
        }
        if (
            in_array($column, ['userid', 'joincount', 'talks', 'chats', 'raisehand', 'pollvotes', 'emojis',
                'whiteboardmarks'], true)
        ) {
            return $row->{$column} === null ? '' : (string) (int) $row->{$column};
        }
        if (in_array($column, ['webcamtime', 'screensharetime', 'talktime', 'duration'], true)) {
            return $this->seconds($row->{$column});
        }
        return null;
    }

    /**
     * First join time.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_firstjoin($row) {
        return $this->time($row->firstjoin);
    }

    /**
     * Last leave time.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_lastleave($row) {
        return $this->time($row->lastleave);
    }

    /**
     * Seconds in exports, readable duration on screen.
     *
     * @param int|null $seconds
     * @return string
     */
    protected function seconds(?int $seconds): string {
        if ($this->is_downloading()) {
            return $seconds === null ? '' : (string) $seconds;
        }
        if ($seconds === null) {
            return html_writer::span('–', 'rba-muted', ['title' => get_string('notavailable', 'report_bbbanalytics')]);
        }
        return html_writer::span(self::duration($seconds), 'rba-num rba-nowrap');
    }

    /**
     * ISO-8601 in exports, short time on screen.
     *
     * @param int|null $time
     * @return string
     */
    protected function time(?int $time): string {
        if ($this->is_downloading()) {
            return $time ? gmdate('Y-m-d\TH:i:s\Z', $time) : '';
        }
        if (!$time) {
            return html_writer::span('–', 'rba-muted');
        }
        return html_writer::tag('time', userdate($time, get_string('strftimetime', 'core_langconfig')), [
            'datetime' => gmdate('Y-m-d\TH:i:s\Z', $time),
            'class' => 'rba-nowrap',
        ]);
    }

    /**
     * Readable duration, for example "1 h 05 min" or "4 min 20 s".
     *
     * @param int $seconds
     * @return string
     */
    public static function duration(int $seconds): string {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        if ($hours > 0) {
            return get_string('durationhm', 'report_bbbanalytics', ['h' => $hours, 'm' => sprintf('%02d', $minutes)]);
        }
        if ($minutes === 0) {
            return get_string('durations', 'report_bbbanalytics', $seconds);
        }
        return get_string('durationms', 'report_bbbanalytics', ['m' => $minutes, 's' => $seconds % 60]);
    }
}
