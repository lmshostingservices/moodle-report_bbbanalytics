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

/**
 * BigBlueButton recording analytics report.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_bbbanalytics\local\dashboard_cache;
use report_bbbanalytics\local\engagement_query;
use report_bbbanalytics\local\recording_query;
use report_bbbanalytics\table\recordings_table;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$download = optional_param('download', '', PARAM_ALPHA);
$fromdate = optional_param('from', '', PARAM_ALPHANUMEXT);
$todate = optional_param('to', '', PARAM_ALPHANUMEXT);
$sinceid = optional_param('sinceid', 0, PARAM_INT);
$status = optional_param('status', recording_query::STATUS_ANY, PARAM_INT);
$categoryid = optional_param('categoryid', 0, PARAM_INT);
$coursesearch = optional_param('course', '', PARAM_TEXT);
$perpage = optional_param('perpage', 50, PARAM_INT);

$perpageoptions = [25, 50, 100, 250];
if (!in_array($perpage, $perpageoptions, true)) {
    $perpage = 50;
}

$fromtime = recording_query::date_to_time($fromdate);
$totime = recording_query::date_to_time($todate, true);
$fromdate = $fromtime ? $fromdate : '';
$todate = $totime ? $todate : '';

$filters = recording_query::clean_filters([
    'sinceid' => $sinceid,
    'fromtime' => $fromtime,
    'totime' => $totime,
    'status' => $status,
    'categoryid' => $categoryid,
    'coursesearch' => core_text::substr($coursesearch, 0, 255),
]);

// Only non-default values go into the URL, so pagination, sorting and downloads keep the filters.
$urlparams = array_filter([
    'from' => $fromdate,
    'to' => $todate,
    'sinceid' => $filters['sinceid'],
    'categoryid' => $filters['categoryid'],
    'course' => $filters['coursesearch'],
    'perpage' => $perpage === 50 ? 0 : $perpage,
]);
if ($filters['status'] !== recording_query::STATUS_ANY) {
    $urlparams['status'] = $filters['status'];
}

require_login(null, false);
admin_externalpage_setup('reportbbbanalytics', '', $urlparams, '', ['pagelayout' => 'report']);
$context = context_system::instance();
require_capability('report/bbbanalytics:view', $context);

$canengagement = has_capability('report/bbbanalytics:viewengagement', $context);
$baseurl = new moodle_url('/report/bbbanalytics/index.php', $urlparams);
$table = new recordings_table($baseurl, $filters, $download, $canengagement);

if ($table->is_downloading()) {
    core_php_time_limit::raise();
    $table->out($perpage, false);
    die();
}

\report_bbbanalytics\event\report_viewed::create(['context' => $context])->trigger();

$PAGE->set_title(get_string('pluginname', 'report_bbbanalytics'));
$PAGE->set_heading($SITE->fullname);
$PAGE->add_body_class('report-bbbanalytics-page');

$summary = dashboard_cache::get('summary', fn() => recording_query::summary());
$hasfilters = !empty(array_diff_key($urlparams, ['perpage' => true]));
// Live counts (cheap) so the table, its "X of Y" line and the empty state never lag behind the cached tiles.
$alltotal = recording_query::count(recording_query::clean_filters([]));
$matching = $hasfilters ? recording_query::count($filters) : $alltotal;

// Filter options.
$statusoptions = [[
    'value' => recording_query::STATUS_ANY,
    'label' => get_string('allstatuses', 'report_bbbanalytics'),
    'selected' => $filters['status'] === recording_query::STATUS_ANY,
]];
foreach (recording_query::status_keys() as $code => $key) {
    $statusoptions[] = [
        'value' => $code,
        'label' => get_string($key, 'report_bbbanalytics'),
        'selected' => $filters['status'] === $code,
    ];
}
$categoryoptions = [[
    'value' => 0,
    'label' => get_string('allcategories', 'report_bbbanalytics'),
    'selected' => $filters['categoryid'] === 0,
]];
foreach (core_course_category::make_categories_list() as $id => $name) {
    $categoryoptions[] = ['value' => $id, 'label' => $name, 'selected' => $filters['categoryid'] === (int) $id];
}
$perpagelist = [];
foreach ($perpageoptions as $option) {
    $perpagelist[] = ['value' => $option, 'label' => $option, 'selected' => $perpage === $option];
}

$cards = [
    [
        'label' => get_string('kpi_total', 'report_bbbanalytics'),
        'value' => recording_query::format_count($summary->total),
        'icon' => 'i/report',
        'tone' => 'primary',
    ],
    [
        'label' => get_string('kpi_processed', 'report_bbbanalytics'),
        'value' => recording_query::format_count($summary->processed),
        'icon' => 'i/checkedcircle',
        'tone' => 'success',
    ],
    [
        'label' => get_string('kpi_pending', 'report_bbbanalytics'),
        'value' => recording_query::format_count($summary->pending),
        'icon' => 'i/duration',
        'tone' => 'warning',
    ],
    [
        'label' => get_string('kpi_courses', 'report_bbbanalytics'),
        'value' => recording_query::format_count($summary->courses),
        'icon' => 'i/course',
        'tone' => 'info',
    ],
];

echo $OUTPUT->header();
echo html_writer::start_div('report-bbbanalytics');

echo $OUTPUT->render_from_template('report_bbbanalytics/header', [
    'title' => get_string('pluginname', 'report_bbbanalytics'),
    'subtitle' => get_string('reportintro', 'report_bbbanalytics'),
]);
echo $OUTPUT->render_from_template('report_bbbanalytics/summary', ['cards' => $cards]);

if ($canengagement && $alltotal > 0) {
    $engagement = dashboard_cache::get('engagement', fn() => engagement_query::site_summary());
    // The BigBlueButton "Register live sessions" setting decides whether new engagement data arrives.
    $collecting = !empty(\mod_bigbluebuttonbn\local\config::get('meetingevents_enabled'));
    echo $OUTPUT->render_from_template('report_bbbanalytics/summary', ['cards' => [
        [
            'label' => get_string('kpi_sessions', 'report_bbbanalytics'),
            'value' => recording_query::format_count($engagement->sessions),
            'icon' => 'i/calendar',
            'tone' => 'primary',
        ],
        [
            'label' => get_string('kpi_people', 'report_bbbanalytics'),
            'value' => recording_query::format_count($engagement->people),
            'icon' => 'i/users',
            'tone' => 'success',
        ],
        [
            'label' => get_string('kpi_recordingviews', 'report_bbbanalytics'),
            'value' => recording_query::format_count($engagement->views),
            'icon' => 'i/preview',
            'tone' => 'info',
        ],
        [
            'label' => get_string('kpi_coverage', 'report_bbbanalytics'),
            'value' => $collecting ? get_string('kpi_on', 'report_bbbanalytics') : get_string('kpi_off', 'report_bbbanalytics'),
            'icon' => 'i/info',
            'tone' => $collecting ? 'success' : 'warning',
        ],
    ]]);
    echo html_writer::tag('p', get_string('cachednote', 'report_bbbanalytics'), ['class' => 'rba-help rba-cached-note']);
}


if ($alltotal === 0) {
    echo $OUTPUT->render_from_template('report_bbbanalytics/empty_state', [
        'title' => get_string('emptytitle', 'report_bbbanalytics'),
        'message' => get_string('emptymessage', 'report_bbbanalytics'),
        'hasaction' => false,
    ]);
} else {
    echo $OUTPUT->render_from_template('report_bbbanalytics/filters', [
        'action' => (new moodle_url('/report/bbbanalytics/index.php'))->out(false),
        'fromdate' => $fromdate,
        'todate' => $todate,
        'sinceid' => $filters['sinceid'] ?: '',
        'coursesearch' => $filters['coursesearch'],
        'statuses' => $statusoptions,
        'categories' => $categoryoptions,
        'perpages' => $perpagelist,
        'hasfilters' => $hasfilters,
        'reseturl' => (new moodle_url('/report/bbbanalytics/index.php'))->out(false),
    ]);

    echo html_writer::start_div('rba-card rba-results');
    echo html_writer::tag('p', get_string('matching', 'report_bbbanalytics', [
        'count' => recording_query::format_count($matching),
        'total' => recording_query::format_count($alltotal),
    ]), ['class' => 'rba-results-count', 'role' => 'status']);

    if ($matching === 0) {
        echo $OUTPUT->render_from_template('report_bbbanalytics/empty_state', [
            'title' => get_string('nomatchtitle', 'report_bbbanalytics'),
            'message' => get_string('nomatchmessage', 'report_bbbanalytics'),
            'hasaction' => true,
            'actionurl' => (new moodle_url('/report/bbbanalytics/index.php'))->out(false),
            'actionlabel' => get_string('clearfilters', 'report_bbbanalytics'),
            'inline' => true,
        ]);
    } else {
        echo html_writer::start_div('rba-table-wrap');
        $table->out($perpage, false);
        echo html_writer::end_div();
    }
    echo html_writer::end_div();
}

echo html_writer::end_div();
echo $OUTPUT->footer();
