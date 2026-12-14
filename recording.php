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
 * Participant engagement and recording views for one BigBlueButton session.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use report_bbbanalytics\local\charts;
use report_bbbanalytics\local\engagement_query;
use report_bbbanalytics\local\recording_query;
use report_bbbanalytics\table\participants_table;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);

require_login(null, false);
admin_externalpage_setup(
    'reportbbbanalytics',
    '',
    ['id' => $id],
    new moodle_url('/report/bbbanalytics/recording.php'),
    ['pagelayout' => 'report']
);
$context = context_system::instance();
require_capability('report/bbbanalytics:view', $context);
require_capability('report/bbbanalytics:viewengagement', $context);

$recording = recording_query::get($id);
if (!$recording) {
    // A friendly page (with a real 404 status) rather than an error, e.g. for an old bookmark.
    send_header_404();
    $PAGE->set_title(get_string('pluginname', 'report_bbbanalytics'));
    echo $OUTPUT->header();
    echo html_writer::start_div('report-bbbanalytics');
    echo $OUTPUT->render_from_template('report_bbbanalytics/empty_state', [
        'title' => get_string('recordingnotfound', 'report_bbbanalytics'),
        'message' => get_string('recordingnotfoundhelp', 'report_bbbanalytics'),
        'hasaction' => true,
        'actionurl' => (new moodle_url('/report/bbbanalytics/index.php'))->out(false),
        'actionlabel' => get_string('backtoreport', 'report_bbbanalytics'),
    ]);
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    die();
}

$pageurl = new moodle_url('/report/bbbanalytics/recording.php', ['id' => $id]);
$PAGE->set_url($pageurl);

$participants = engagement_query::participants($recording);

$filename = clean_filename('bbb_session_' . $recording->id . '_' . gmdate('Ymd', (int) $recording->timecreated));
$table = new participants_table($pageurl, $participants, $download, $filename);
if ($table->is_downloading()) {
    \report_bbbanalytics\event\session_viewed::create([
        'context' => $context,
        'objectid' => $recording->id,
        'other' => ['download' => $download],
    ])->trigger();
    $table->setup();
    $table->print_rows();
    $table->finish_output();
    die();
}

\report_bbbanalytics\event\session_viewed::create(['context' => $context, 'objectid' => $recording->id])->trigger();

$views = engagement_query::views($recording);
$totals = engagement_query::session_totals($participants);
$syscontext = $context;
$name = fn(?string $value) => $value === null || $value === '' ? get_string('notavailable', 'report_bbbanalytics')
    : format_string($value, true, ['context' => $syscontext, 'escape' => false]);

$title = get_string('sessiontitle', 'report_bbbanalytics', $name($recording->activityname));
$PAGE->set_title($title);
$PAGE->set_heading($SITE->fullname);
$PAGE->navbar->add(get_string('sessiondetails', 'report_bbbanalytics'), $pageurl);

$status = (int) $recording->status;
$header = [
    'backurl' => (new moodle_url('/report/bbbanalytics/index.php'))->out(false),
    'title' => $name($recording->activityname),
    'statuslabel' => recording_query::status_label($status),
    'statustone' => recording_query::status_tone($status),
    'course' => $name($recording->courseshortname),
    'coursefull' => $name($recording->coursefullname),
    'courseurl' => $recording->courseshortname === null ? '' : (new moodle_url(
        '/course/view.php',
        ['id' => $recording->courseid]
    ))->out(false),
    'category' => $name($recording->categoryname),
    'created' => userdate((int) $recording->timecreated, get_string('strftimedatetime', 'core_langconfig')),
    'recordingid' => $recording->recordingid,
    'activityurl' => empty($recording->cmid) ? '' : (new moodle_url(
        '/mod/bigbluebuttonbn/view.php',
        ['id' => $recording->cmid]
    ))->out(false),
];

$count = fn(?int $value) => $value === null ? '–' : recording_query::format_count($value);
$time = fn(?int $value) => $value === null ? '–' : participants_table::duration($value);
$cards = [
    ['label' => get_string('kpi_attendees', 'report_bbbanalytics'), 'value' => $count($totals['participants']),
        'icon' => 'i/users', 'tone' => 'primary'],
    ['label' => get_string('kpi_avgduration', 'report_bbbanalytics'), 'value' => $time($totals['avgduration']),
        'icon' => 'i/duration', 'tone' => 'info'],
    ['label' => get_string('kpi_talktime', 'report_bbbanalytics'), 'value' => $time($totals['talktime']),
        'icon' => 'i/messagecontentaudio', 'tone' => 'success'],
    ['label' => get_string('kpi_views', 'report_bbbanalytics'), 'value' => $count(count($views)),
        'icon' => 'i/preview', 'tone' => 'warning'],
];

echo $OUTPUT->header();
echo html_writer::start_div('report-bbbanalytics');
echo $OUTPUT->render_from_template('report_bbbanalytics/session_header', $header);
echo $OUTPUT->render_from_template('report_bbbanalytics/summary', ['cards' => $cards]);

if (!$participants) {
    echo $OUTPUT->render_from_template('report_bbbanalytics/empty_state', [
        'title' => get_string('noengagementtitle', 'report_bbbanalytics'),
        'message' => get_string('noengagementmessage', 'report_bbbanalytics'),
        'hasaction' => false,
    ]);
} else {
    $minutes = charts::participant_minutes($participants);
    echo html_writer::start_div('rba-chart-grid');
    if ($minutes) {
        // One bar per participant: give the chart room so names stay readable.
        $height = max(340, 60 + 28 * count($minutes->get_labels()));
        echo html_writer::div($OUTPUT->render($minutes), 'rba-card rba-chart', ['style' => "--rba-chart-height: {$height}px"]);
    }
    echo html_writer::div($OUTPUT->render(charts::interactions($totals)), 'rba-card rba-chart');
    echo html_writer::end_div();

    echo html_writer::start_div('rba-card rba-results');
    echo html_writer::tag('h3', get_string('participants', 'report_bbbanalytics'), ['class' => 'rba-section-title']);
    if ($totals['participants'] === 1) {
        $intro = 'participantsintrosingle';
    } else if ($totals['moderators'] === 1) {
        $intro = 'participantsintroone';
    } else {
        $intro = 'participantsintro';
    }
    echo html_writer::tag('p', get_string($intro, 'report_bbbanalytics', [
        'count' => recording_query::format_count($totals['participants']),
        'moderators' => recording_query::format_count($totals['moderators']),
    ]), ['class' => 'rba-results-count']);
    echo html_writer::start_div('rba-table-wrap');
    $table->setup();
    $table->print_rows();
    $table->finish_output();
    echo html_writer::end_div();
    echo html_writer::end_div();
}

// Recording views.
echo html_writer::start_div('rba-card rba-results');
echo html_writer::tag('h3', get_string('recordingviews', 'report_bbbanalytics'), ['class' => 'rba-section-title']);
if (!$views) {
    echo html_writer::tag('p', get_string('noviews', 'report_bbbanalytics'), ['class' => 'rba-results-count']);
} else {
    $people = count(array_unique(array_column($views, 'userid')));
    if (count($views) === 1) {
        $intro = 'viewsintrosingle';
    } else if ($people === 1) {
        $intro = 'viewsintroperson';
    } else {
        $intro = 'viewsintro';
    }
    echo html_writer::tag('p', get_string($intro, 'report_bbbanalytics', [
        'views' => recording_query::format_count(count($views)),
        'people' => recording_query::format_count($people),
    ]), ['class' => 'rba-results-count']);
    $viewtable = new html_table();
    $viewtable->attributes['class'] = 'generaltable report-bbbanalytics-table';
    $viewtable->head = [get_string('col_participant', 'report_bbbanalytics'), get_string('col_viewed', 'report_bbbanalytics')];
    foreach ($views as $view) {
        $viewtable->data[] = [
            html_writer::span(s($view['fullname'] !== '' ? $view['fullname'] : get_string(
                'unknownparticipant',
                'report_bbbanalytics'
            )), 'rba-primary'),
            html_writer::tag(
                'time',
                userdate($view['timeviewed'], get_string('strftimedatetimeshort', 'core_langconfig')),
                ['datetime' => gmdate('Y-m-d\TH:i:s\Z', $view['timeviewed']), 'class' => 'rba-nowrap']
            ),
        ];
    }
    echo html_writer::div(html_writer::table($viewtable), 'rba-table-wrap');
}
echo html_writer::end_div();

echo html_writer::end_div();
echo $OUTPUT->footer();
