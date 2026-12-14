# BigBlueButton recording analytics (report_bbbanalytics)

## Summary

An admin report for Moodle™ that lists every BigBlueButton recording on the site with its activity,
course and course category, and shows what happened in each class: who attended and for how long, talk
time, chat messages, hand raises, poll votes and who watched the recording. It includes summary figures,
filters, exports and an optional read-only web service for scripts and analytics pipelines.

## Description

It reads data that `mod_bigbluebuttonbn` already stores, through Moodle's own database API, access
control and web services. It changes nothing in Moodle core or in `mod_bigbluebuttonbn`, and it never
contacts the BigBlueButton server.

### Where the engagement data comes from

The BigBlueButton server sends each participant's engagement to Moodle after a session, and the
BigBlueButton activity stores it. This needs the BigBlueButton setting **Register live sessions**
(Site administration > Plugins > Activity modules > BigBlueButton > Experimental features) and a
BigBlueButton server that supports it. Classes held while it was off have no engagement data, and the
report says so on each class page. Recording views are always recorded.

## Requirements

- Moodle 4.5 LTS to Moodle 5.3 LTS
- PHP 8.2 to 8.4 (as required by your Moodle version)
- PostgreSQL or MySQL/MariaDB
- The BigBlueButton activity (`mod_bigbluebuttonbn`, included with Moodle). In Moodle 5.0 and later it
  is disabled by default; the report still works with existing recordings when it is disabled.

## Features

- **Class stats in the main table**: attendees, average time in session, chat messages, hand raises and
  recording views for every class.
- **A page for each class**: every participant with join and leave times, time in session, talk time,
  times talked, chat messages, hand raises, poll votes, reactions, webcam and screen-share time, plus who
  watched the recording and when. Includes a chart of minutes in session per participant and a chart of
  the class's interaction, and downloads in every format your site allows.
- **Summary figures**: total recordings, processed, awaiting or processing, courses with recordings,
  sessions and people with engagement data, recording views, and whether BigBlueButton's
  "Register live sessions" setting is on.
- **Filters**: created date range, status, course category (includes subcategories), course name search,
  and "after recording ID" for incremental pulls.
- **Sortable, paginated table** with links to each course and activity.
- **Downloads** in every format your site has enabled (CSV, Excel, JSON, ODS, HTML, PDF) through
  Moodle's dataformat API. Downloads stream from the database, so large sites do not run out of memory.
  CSV, Excel and ODS cells that start with `=`, `+`, `-` or `@` are prefixed with `'` so they cannot run
  as formulas.
- **Optional read-only web service** `report_bbbanalytics_get_recordings` in its own restricted
  service, "BBB Analytics (Read-Only)".
- Built with Moodle Design System tokens, with light and dark mode support.

### Recording status codes

These are the codes `mod_bigbluebuttonbn` uses (`\mod_bigbluebuttonbn\recording`):

| Code | Label | Meaning |
|---|---|---|
| 0 | Awaiting | The meeting was recorded and the recording is not ready yet |
| 1 | Dismissed | BigBlueButton reported there was no recording |
| 2 | Processed | The recording is available |
| 3 | Processing | BigBlueButton sent its "recording ready" callback; Moodle has not fetched it yet |
| 4 | Reset | A processed recording was set back to awaiting |
| 5 | Deleted | The recording was deleted on the BigBlueButton server |

"Awaiting or processing" counts codes 0, 3 and 4. Any other code is shown as "Unknown (code)".

## Installation

1. Download the ZIP file.
2. Go to **Site administration > Plugins > Install plugins**, upload the ZIP and follow the prompts.
   Or unzip it yourself into `report/bbbanalytics` (Moodle 4.5 to 5.0) or `public/report/bbbanalytics`
   (Moodle 5.1 and later), then visit **Site administration > Notifications**.

There are no settings.

## Using the report

Go to **Site administration > Reports > BigBlueButton recording analytics**.

Access needs these capabilities in the system context. Only the Manager role has them by default (site
administrators always have access):

- `report/bbbanalytics:view`: the report and the recordings list.
- `report/bbbanalytics:viewengagement`: per-participant engagement, recording views and class pages.
  This shows personal data, so grant it carefully.

Open a class by clicking its activity name.

To pull only new recordings, note the highest **ID** from your last export and enter it in
**After recording ID**.

## Optional: read-only web service

Use this when a script needs the data (for example, to replace a script that read the database directly).

1. **Enable web services**: Site administration > General > Advanced features > Enable web services.
2. **Enable the REST protocol**: Site administration > Server > Web services > Manage protocols.
3. **Create a service user**: a dedicated account, for example `bbb-analytics-api`.
4. **Give it a role** in the system context with these capabilities, then assign that role to the user
   (Site administration > Users > Permissions > Define roles, then Assign system roles):
   - `report/bbbanalytics:view`
   - `report/bbbanalytics:viewengagement` (only if the script needs engagement or recording views)
   - `webservice/rest:use`
5. **Enable the service**: Site administration > Server > Web services > External services >
   "BBB Analytics (Read-Only)" > Edit > tick **Enabled**. The service is restricted to authorised users
   and disabled on install.
6. **Authorise the user**: on the same page choose **Authorised users** and add the service user.
7. **Create a token**: Site administration > Server > Web services > Manage tokens > Create token, pick the
   service user and the "BBB Analytics (Read-Only)" service. Restrict it by IP address if you can.

### Calling it

```
curl "https://your.moodle.site/webservice/rest/server.php" \
  -d wstoken=YOUR_TOKEN \
  -d wsfunction=report_bbbanalytics_get_recordings \
  -d moodlewsrestformat=json \
  -d sinceid=0 -d limit=500 -d offset=0
```

| Parameter | Type | Default | Meaning |
|---|---|---|---|
| `sinceid` | int | 0 | Only recordings with a database ID greater than this |
| `fromtime` | int | 0 | Only recordings created at or after this Unix time |
| `totime` | int | 0 | Only recordings created at or before this Unix time |
| `status` | int | -1 | Only this status code; -1 means any |
| `categoryid` | int | 0 | Only courses in this category or its subcategories |
| `limit` | int | 500 | Page size, 1 to 2000 |
| `offset` | int | 0 | Matching records to skip |

The response is `{ "total": int, "hasmore": bool, "recordings": [...] }`. Each recording has `id`,
`recordingid`, `bigbluebuttonbnid`, `activityname`, `cmid`, `status`, `statuslabel`, `courseid`,
`courseshortname`, `coursefullname`, `categoryid`, `categoryname`, `timecreated`, `timecreatediso`,
`timemodified` and `timemodifiediso`. Results are ordered by `id` ascending, so an incremental sync can
save the last `id` it received and pass it as `sinceid` next time. Names are plain text (filters applied,
no HTML entities) and `null` when the course or
activity no longer exists.

### Engagement and recording views

Two more functions in the same service return the per-participant data, as incremental feeds:

- `report_bbbanalytics_get_engagement`: one row per participant per class, with `recordingdbid`,
  `recordingid`, `meetingid`, course, user (`userid`, `username`, `idnumber`, `fullname`, `email`),
  `moderator`, `firstjoin`, `lastleave`, `joincount`, `duration`, `talktime`, `talks`, `chats`,
  `raisehand`, `pollvotes`, `emojis`, `webcamtime`, `screensharetime`, `whiteboardmarks` (times in
  seconds; counters are `null` when the BigBlueButton server did not send them).
- `report_bbbanalytics_get_views`: one row per recording view, with the recording, course, user and
  `timeviewed`.

Both take `sinceid`, `fromtime`, `totime`, `categoryid` and `limit` (1 to 5000, default 1000) and return
`{ "total", "hasmore", "lastid", ... }`. To sync, store `lastid` and pass it as `sinceid` next time.
Both need `report/bbbanalytics:viewengagement` as well as `report/bbbanalytics:view`.

## Performance

Built for large sites and tested on one with 130,768 recordings and 1.5 million BigBlueButton log rows:
the summary figures are cached for 10 minutes, counts skip joins when no filters need them, each page of
the table loads its class stats in two queries, and downloads stream from the database.

## Privacy

The plugin stores no personal data and sends no data outside your site (Privacy API `null_provider`). It
displays, and through the web service provides, data that the BigBlueButton activity already stores and
declares in its own privacy information. Opening or downloading a class's engagement is logged with the
"BigBlueButton session engagement viewed" event, and viewing the report with "BigBlueButton recording
analytics viewed".

## Support

- Issue tracker: https://github.com/lmshostingservices/moodle-report_bbbanalytics/issues
- Source code: https://github.com/lmshostingservices/moodle-report_bbbanalytics

## Licence

GNU GPL v3 or later. See `LICENSE`.

Copyright 2026 LMS Hosting Services.

Moodle™ is a registered trademark of Moodle Pty Ltd. BigBlueButton is a trademark of BigBlueButton Inc.
