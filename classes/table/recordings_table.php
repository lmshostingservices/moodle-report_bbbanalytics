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

use core_table\sql_table;
use html_writer;
use moodle_url;
use report_bbbanalytics\local\engagement_query;
use report_bbbanalytics\local\export_guard;
use report_bbbanalytics\local\recording_query;

/**
 * Paginated, sortable, downloadable table of BigBlueButton recordings.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recordings_table extends sql_table {
    /** @var \context System context used for formatting strings. */
    protected $syscontext;

    /** @var bool Whether class stats and session links are shown. */
    protected $showsession = false;

    /** @var array[] Class stats for the rows on this page, keyed by recording ID. */
    protected $stats = [];

    /**
     * Constructor.
     *
     * @param moodle_url $baseurl page URL including the active filters
     * @param array $filters output of {@see recording_query::clean_filters()}
     * @param string $download dataformat being downloaded, or empty
     * @param bool $showsession whether to link each row to its session engagement page
     */
    public function __construct(moodle_url $baseurl, array $filters, string $download = '', bool $showsession = false) {
        parent::__construct('report-bbbanalytics-recordings');

        $this->syscontext = \context_system::instance();
        $this->define_baseurl($baseurl);

        if ($download !== '') {
            $columns = [
                'id' => get_string('col_id', 'report_bbbanalytics'),
                'recordingid' => get_string('col_recordingid', 'report_bbbanalytics'),
                'bigbluebuttonbnid' => get_string('col_bigbluebuttonbnid', 'report_bbbanalytics'),
                'activityname' => get_string('col_activityname', 'report_bbbanalytics'),
                'status' => get_string('col_status', 'report_bbbanalytics'),
                'statuslabel' => get_string('col_statuslabel', 'report_bbbanalytics'),
                'courseid' => get_string('col_courseid', 'report_bbbanalytics'),
                'courseshortname' => get_string('col_courseshortname', 'report_bbbanalytics'),
                'coursefullname' => get_string('col_coursefullname', 'report_bbbanalytics'),
                'categoryid' => get_string('col_categoryid', 'report_bbbanalytics'),
                'categoryname' => get_string('col_categoryname', 'report_bbbanalytics'),
                'timecreated' => get_string('col_timecreated', 'report_bbbanalytics'),
                'timecreatediso' => get_string('col_timecreatediso', 'report_bbbanalytics'),
                'timemodified' => get_string('col_timemodified', 'report_bbbanalytics'),
                'timemodifiediso' => get_string('col_timemodifiediso', 'report_bbbanalytics'),
            ];
        } else {
            $columns = [
                'id' => get_string('col_id', 'report_bbbanalytics'),
                'activityname' => get_string('col_activity', 'report_bbbanalytics'),
                'status' => get_string('col_status', 'report_bbbanalytics'),
                'courseshortname' => get_string('col_course', 'report_bbbanalytics'),
                'categoryname' => get_string('col_categoryname', 'report_bbbanalytics'),
            ];
            if ($showsession) {
                // Class stats replace the long recording ID and modified columns (both stay in downloads).
                $columns += [
                    'attendees' => get_string('kpi_attendees', 'report_bbbanalytics'),
                    'avgduration' => get_string('col_avgduration', 'report_bbbanalytics'),
                    'chats' => get_string('metric_chats', 'report_bbbanalytics'),
                    'raisehand' => get_string('metric_raisehand', 'report_bbbanalytics'),
                    'views' => get_string('col_views', 'report_bbbanalytics'),
                    'timecreated' => get_string('col_timecreated', 'report_bbbanalytics'),
                ];
            } else {
                $columns += [
                    'recordingid' => get_string('col_recordingid', 'report_bbbanalytics'),
                    'timecreated' => get_string('col_timecreated', 'report_bbbanalytics'),
                    'timemodified' => get_string('col_timemodified', 'report_bbbanalytics'),
                ];
            }
        }
        $this->define_columns(array_keys($columns));
        $this->define_headers(array_values($columns));

        $this->sortable(true, 'id', SORT_DESC);
        $this->showsession = $showsession;
        foreach (['statuslabel', 'session', 'attendees', 'avgduration', 'chats', 'raisehand', 'views'] as $column) {
            $this->no_sorting($column);
        }
        $this->no_sorting('timecreatediso');
        $this->no_sorting('timemodifiediso');
        $this->collapsible(false);
        $this->pageable(true);
        $this->is_downloadable(true);
        $this->show_download_buttons_at([TABLE_P_BOTTOM]);
        $this->set_attribute('class', 'flexible table generaltable report-bbbanalytics-table');

        [$where, $params] = recording_query::where($filters);
        $this->set_sql(recording_query::fields(), recording_query::from(), $where, $params + recording_query::from_params());
        $countfrom = recording_query::count_from($filters);
        $countparams = $countfrom === recording_query::from() ? $params + recording_query::from_params() : $params;
        $this->set_count_sql('SELECT COUNT(1) FROM ' . $countfrom . ' WHERE ' . $where, $countparams);

        if ($download !== '') {
            // Settle sort preferences while the session is still open: starting a download closes it.
            $this->setup();
        }
        $this->is_downloading($download, 'bbb_recordings_' . gmdate('Ymd_His'), get_string('recordings', 'report_bbbanalytics'));
    }

    /**
     * Stream rows from a recordset when downloading so large exports never load into memory.
     *
     * @param int $pagesize
     * @param bool $useinitialsbar
     */
    public function query_db($pagesize, $useinitialsbar = true) {
        global $DB;

        if (!$this->is_downloading()) {
            parent::query_db($pagesize, $useinitialsbar);
            if ($this->showsession && $this->rawdata) {
                $this->stats = engagement_query::stats_for_recordings($this->rawdata);
            }
            return;
        }

        $sort = $this->get_sql_sort();
        $sql = 'SELECT ' . $this->sql->fields . ' FROM ' . $this->sql->from . ' WHERE ' . $this->sql->where .
            ($sort ? ' ORDER BY ' . $sort : '');
        $this->rawdata = $DB->get_recordset_sql($sql, $this->sql->params);
    }

    /**
     * Plain text for exports: filters applied, tags removed, formula injection neutralised.
     *
     * @param string|null $value
     * @return string
     */
    protected function export_text(?string $value): string {
        return export_guard::name($value, (string) $this->download);
    }

    /**
     * Format a name for HTML output.
     *
     * @param string|null $value
     * @return string
     */
    protected function display_name(?string $value): string {
        if ($value === null || $value === '') {
            return html_writer::span(get_string('notavailable', 'report_bbbanalytics'), 'rba-muted');
        }
        return format_string($value, true, ['context' => $this->syscontext]);
    }

    /**
     * Recording database ID column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_id($row) {
        if ($this->is_downloading()) {
            return (string) $row->id;
        }
        return html_writer::span((string) (int) $row->id, 'rba-num');
    }

    /**
     * BigBlueButton recording ID column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_recordingid($row) {
        if ($this->is_downloading()) {
            return export_guard::text((string) $row->recordingid, (string) $this->download);
        }
        return html_writer::tag('code', s($row->recordingid), ['class' => 'rba-code', 'title' => $row->recordingid]);
    }

    /**
     * BigBlueButton activity name column (linked to the activity when it still exists).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_activityname($row) {
        if ($this->is_downloading()) {
            return $this->export_text($row->activityname);
        }
        $name = $this->display_name($row->activityname);
        if ($this->showsession) {
            // The class stats page is the drill-down; it links on to the activity itself.
            $name = html_writer::link(
                new moodle_url('/report/bbbanalytics/recording.php', ['id' => $row->id]),
                $name,
                ['title' => get_string('viewsessionfor', 'report_bbbanalytics', (int) $row->id)]
            );
        } else if (!empty($row->cmid)) {
            $name = html_writer::link(new moodle_url('/mod/bigbluebuttonbn/view.php', ['id' => $row->cmid]), $name);
        }
        $meta = html_writer::span(get_string('instanceid', 'report_bbbanalytics', (int) $row->bigbluebuttonbnid), 'rba-meta');
        return html_writer::div($name, 'rba-primary') . $meta;
    }

    /**
     * Status column: raw code in exports, badge on screen.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_status($row) {
        if ($this->is_downloading()) {
            return (string) $row->status;
        }
        $status = (int) $row->status;
        return html_writer::span(
            s(recording_query::status_label($status)),
            'rba-badge rba-badge--' . recording_query::status_tone($status),
            ['title' => get_string('statuscode', 'report_bbbanalytics', $status)]
        );
    }

    /**
     * One class stat for a row, or a dash when there is no engagement data.
     *
     * @param \stdClass $row
     * @param string $field
     * @param bool $duration format as a duration
     * @return string
     */
    protected function stat(\stdClass $row, string $field, bool $duration = false): string {
        $value = $this->stats[(int) $row->id][$field] ?? null;
        if ($value === null || ($field === 'attendees' && $value === 0)) {
            return html_writer::span('–', 'rba-muted', ['title' => get_string('noengagementtitle', 'report_bbbanalytics')]);
        }
        $text = $duration ? participants_table::duration((int) $value) : recording_query::format_count((int) $value);
        return html_writer::span($text, 'rba-num rba-nowrap');
    }

    /**
     * Number of people in the class.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_attendees($row) {
        return $this->stat($row, 'attendees');
    }

    /**
     * Average time in the class.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_avgduration($row) {
        return $this->stat($row, 'avgduration', true);
    }

    /**
     * Chat messages in the class.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_chats($row) {
        return $this->stat($row, 'chats');
    }

    /**
     * Hand raises in the class.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_raisehand($row) {
        return $this->stat($row, 'raisehand');
    }

    /**
     * Times the recording was opened.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_views($row) {
        $views = (int) ($this->stats[(int) $row->id]['views'] ?? 0);
        return html_writer::span(recording_query::format_count($views), $views ? 'rba-num' : 'rba-num rba-muted');
    }

    /**
     * Status label column (exports only).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_statuslabel($row) {
        return recording_query::status_label((int) $row->status);
    }

    /**
     * Course short name column (on screen: linked short name with full name below).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_courseshortname($row) {
        if ($this->is_downloading()) {
            return $this->export_text($row->courseshortname);
        }
        if ($row->courseshortname === null) {
            return $this->display_name(null) .
                html_writer::span(get_string('courseid', 'report_bbbanalytics', (int) $row->courseid), 'rba-meta');
        }
        $link = html_writer::link(
            new moodle_url('/course/view.php', ['id' => $row->courseid]),
            $this->display_name($row->courseshortname)
        );
        return html_writer::div($link, 'rba-primary') .
            html_writer::span($this->display_name($row->coursefullname), 'rba-meta');
    }

    /**
     * Course full name column (exports only).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_coursefullname($row) {
        return $this->export_text($row->coursefullname);
    }

    /**
     * Category name column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_categoryname($row) {
        if ($this->is_downloading()) {
            return $this->export_text($row->categoryname);
        }
        return $this->display_name($row->categoryname);
    }

    /**
     * Time created column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timecreated($row) {
        $time = $this->format_time((int) $row->timecreated);
        if ($this->showsession && !$this->is_downloading()) {
            // The recording ID column is replaced by class stats on screen, so show the ID here.
            $time .= html_writer::span(s($row->recordingid), 'rba-meta rba-recid', ['title' => $row->recordingid]);
        }
        return $time;
    }

    /**
     * Time modified column.
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timemodified($row) {
        return $this->format_time((int) $row->timemodified);
    }

    /**
     * ISO-8601 time created (exports only).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timecreatediso($row) {
        return self::iso_time((int) $row->timecreated);
    }

    /**
     * ISO-8601 time modified (exports only).
     *
     * @param \stdClass $row
     * @return string
     */
    public function col_timemodifiediso($row) {
        return self::iso_time((int) $row->timemodified);
    }

    /**
     * Unix timestamp in exports, user-formatted date on screen.
     *
     * @param int $time
     * @return string
     */
    protected function format_time(int $time): string {
        if ($this->is_downloading()) {
            return (string) $time;
        }
        if ($time <= 0) {
            return html_writer::span(get_string('notavailable', 'report_bbbanalytics'), 'rba-muted');
        }
        return html_writer::tag('time', userdate($time, get_string('strftimedatetimeshort', 'core_langconfig')), [
            'datetime' => self::iso_time($time),
            'class' => 'rba-nowrap',
        ]);
    }

    /**
     * ISO-8601 (UTC) representation of a Unix timestamp, or empty for no time.
     *
     * @param int $time
     * @return string
     */
    public static function iso_time(int $time): string {
        return $time > 0 ? gmdate('Y-m-d\TH:i:s\Z', $time) : '';
    }
}
