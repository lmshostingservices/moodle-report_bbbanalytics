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
 * English strings for report_bbbanalytics.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allcategories'] = 'All categories';
$string['allstatuses'] = 'All statuses';
$string['applyfilters'] = 'Apply filters';
$string['backtoreport'] = 'Back to all recordings';
$string['bbbanalytics:view'] = 'View BigBlueButton recording analytics';
$string['bbbanalytics:viewengagement'] = 'View BigBlueButton participant engagement and recording views';
$string['cachedef_dashboard'] = 'Recording analytics summary figures';
$string['cachednote'] = 'Summary figures refresh every 10 minutes. The table is always live.';
$string['chart_count'] = 'Count';
$string['chart_interactions'] = 'Interaction in this session';
$string['chart_listening'] = 'Listening';
$string['chart_minutes'] = 'Minutes in session per participant';
$string['chart_talking'] = 'Talking';
$string['clearfilters'] = 'Clear filters';
$string['col_activity'] = 'Activity';
$string['col_activityname'] = 'Activity name';
$string['col_avgduration'] = 'Avg time';
$string['col_bigbluebuttonbnid'] = 'Activity instance ID';
$string['col_categoryid'] = 'Category ID';
$string['col_categoryname'] = 'Category';
$string['col_course'] = 'Course';
$string['col_coursefullname'] = 'Course full name';
$string['col_courseid'] = 'Course ID';
$string['col_courseshortname'] = 'Course short name';
$string['col_duration'] = 'Time in session';
$string['col_durationseconds'] = 'Time in session (seconds)';
$string['col_firstjoin'] = 'Joined';
$string['col_id'] = 'ID';
$string['col_joincount'] = 'Times joined';
$string['col_lastleave'] = 'Left';
$string['col_moderator'] = 'Moderator';
$string['col_participant'] = 'Participant';
$string['col_recordingid'] = 'Recording ID';
$string['col_screenshareseconds'] = 'Screen share time (seconds)';
$string['col_status'] = 'Status';
$string['col_statuslabel'] = 'Status label';
$string['col_talktimeseconds'] = 'Talk time (seconds)';
$string['col_timecreated'] = 'Created';
$string['col_timecreatediso'] = 'Created (ISO 8601)';
$string['col_timemodified'] = 'Modified';
$string['col_timemodifiediso'] = 'Modified (ISO 8601)';
$string['col_userid'] = 'User ID';
$string['col_viewed'] = 'Viewed';
$string['col_views'] = 'Views';
$string['col_webcamseconds'] = 'Webcam time (seconds)';
$string['courseid'] = 'Course ID {$a}';
$string['durationhm'] = '{$a->h} h {$a->m} min';
$string['durationms'] = '{$a->m} min {$a->s} s';
$string['durations'] = '{$a} s';
$string['emptymessage'] = 'When BigBlueButton sessions are recorded on this site, they will appear here.';
$string['emptytitle'] = 'No recordings yet';
$string['eventreportviewed'] = 'BigBlueButton recording analytics viewed';
$string['eventsessionviewed'] = 'BigBlueButton session engagement viewed';
$string['eyebrow'] = 'Reports';
$string['filter_category'] = 'Course category';
$string['filter_course'] = 'Course';
$string['filter_course_placeholder'] = 'Short name or full name';
$string['filter_from'] = 'Created from';
$string['filter_perpage'] = 'Rows per page';
$string['filter_sinceid'] = 'After recording ID';
$string['filter_sinceid_help'] = 'Only recordings added after this ID';
$string['filter_status'] = 'Status';
$string['filter_to'] = 'Created to';
$string['filters'] = 'Filters';
$string['instanceid'] = 'Instance {$a}';
$string['kpi_attendees'] = 'Attendees';
$string['kpi_avgduration'] = 'Average time in session';
$string['kpi_courses'] = 'Courses with recordings';
$string['kpi_coverage'] = 'Register live sessions';
$string['kpi_off'] = 'Off';
$string['kpi_on'] = 'On';
$string['kpi_pending'] = 'Awaiting or processing';
$string['kpi_people'] = 'People with engagement data';
$string['kpi_processed'] = 'Processed';
$string['kpi_recordingviews'] = 'Recording views';
$string['kpi_sessions'] = 'Sessions with engagement data';
$string['kpi_talktime'] = 'Total talk time';
$string['kpi_total'] = 'Total recordings';
$string['kpi_views'] = 'Recording views';
$string['matching'] = '{$a->count} of {$a->total} recordings match';
$string['metric_chats'] = 'Chat messages';
$string['metric_emojis'] = 'Reactions';
$string['metric_pollvotes'] = 'Poll votes';
$string['metric_raisehand'] = 'Hand raises';
$string['metric_screensharetime'] = 'Screen share';
$string['metric_talks'] = 'Times talked';
$string['metric_talktime'] = 'Talk time';
$string['metric_webcamtime'] = 'Webcam';
$string['metric_whiteboardmarks'] = 'Whiteboard marks';
$string['minutes'] = 'Minutes';
$string['noengagementmessage'] = 'BigBlueButton sends engagement data to Moodle after each session when the BigBlueButton setting "Register live sessions" is on and the BigBlueButton server supports it. No data arrived for this session.';
$string['noengagementtitle'] = 'No engagement data for this session';
$string['nomatchmessage'] = 'Try a wider date range or fewer filters.';
$string['nomatchtitle'] = 'No recordings match these filters';
$string['notavailable'] = 'Not available';
$string['noviews'] = 'Nobody has opened this recording yet.';
$string['openactivity'] = 'Open activity';
$string['participants'] = 'Participants';
$string['participantsintro'] = '{$a->count} participants, including {$a->moderators} moderators';
$string['participantsintroone'] = '{$a->count} participants, including 1 moderator';
$string['participantsintrosingle'] = '1 participant';
$string['pluginname'] = 'BigBlueButton recording analytics';
$string['privacy:metadata'] = 'The BigBlueButton recording analytics report stores no personal data. It displays and provides web service access to data already stored by the BigBlueButton activity, which declares that data in its own privacy information.';
$string['recordingnotfound'] = 'That recording no longer exists.';
$string['recordingnotfoundhelp'] = 'It may have been deleted, or the link is out of date.';
$string['recordings'] = 'Recordings';
$string['recordingviews'] = 'Recording views';
$string['reportintro'] = 'Every BigBlueButton recording with its course, category and, where available, participant engagement.';
$string['sessiondetails'] = 'Session details';
$string['sessiontitle'] = 'Session: {$a}';
$string['status_awaiting'] = 'Awaiting';
$string['status_deleted'] = 'Deleted';
$string['status_dismissed'] = 'Dismissed';
$string['status_notified'] = 'Processing';
$string['status_processed'] = 'Processed';
$string['status_reset'] = 'Reset';
$string['status_unknown'] = 'Unknown ({$a})';
$string['statuscode'] = 'Status code {$a}';
$string['unknownparticipant'] = 'Unknown participant';
$string['viewsessionfor'] = 'Class stats for recording {$a}';
$string['viewsintro'] = '{$a->views} views by {$a->people} people';
$string['viewsintroperson'] = '{$a->views} views by 1 person';
$string['viewsintrosingle'] = '1 view by 1 person';
