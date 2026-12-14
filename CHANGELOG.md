# Changelog

## 1.1.1 - 2026-12-14

- Web service recording and meeting IDs use the stricter PARAM_TEXT type.
- The report pages call require_login() explicitly before the admin page setup.
- README now has Summary and Description sections.
- Empty thirdpartylibs.xml (no third-party code); the table sort test sets its sort through the table API.

## 1.1.0 (2026121405)

- Class stats in the main table: attendees, average time in session, chat messages, hand raises and
  recording views.
- A page for each class: every participant's engagement (join and leave times, time in session, talk
  time, chats, hand raises, poll votes, reactions, webcam and screen share), who watched the recording,
  two charts, and downloads.
- Web service functions report_bbbanalytics_get_engagement and report_bbbanalytics_get_views
  (incremental feeds), added to the "BBB Analytics (Read-Only)" service.
- New capability report/bbbanalytics:viewengagement (personal data; Manager by default).
- Summary figures for sessions, people and recording views with engagement data, cached for 10 minutes.
- Faster counts on large sites; names in downloads and the web service are plain text.

## 1.0.0 (2026121400)

First release.

- Admin report with summary figures, filters, sortable paginated table and streamed downloads.
- Read-only web service `report_bbbanalytics_get_recordings` in the restricted "BBB Analytics (Read-Only)" service.
- Supports Moodle 4.5 LTS to 5.3 LTS on PostgreSQL and MySQL/MariaDB.
