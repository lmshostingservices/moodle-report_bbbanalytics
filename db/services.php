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
 * Web service definitions for report_bbbanalytics.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'report_bbbanalytics_get_recordings' => [
        'classname' => \report_bbbanalytics\external\get_recordings::class,
        'description' => 'Returns BigBlueButton recording records with their course and category details (read only).',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
        'capabilities' => 'report/bbbanalytics:view',
    ],
    'report_bbbanalytics_get_engagement' => [
        'classname' => \report_bbbanalytics\external\get_engagement::class,
        'description' => 'Returns per-participant engagement for BigBlueButton sessions (time in session, talk time, '
            . 'chat messages, hand raises, poll votes and more), as an incremental feed (read only).',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
        'capabilities' => 'report/bbbanalytics:view, report/bbbanalytics:viewengagement',
    ],
    'report_bbbanalytics_get_views' => [
        'classname' => \report_bbbanalytics\external\get_views::class,
        'description' => 'Returns who opened which BigBlueButton recording and when, as an incremental feed (read only).',
        'type' => 'read',
        'ajax' => false,
        'loginrequired' => true,
        'capabilities' => 'report/bbbanalytics:view, report/bbbanalytics:viewengagement',
    ],
];

$services = [
    'BBB Analytics (Read-Only)' => [
        'functions' => [
            'report_bbbanalytics_get_recordings',
            'report_bbbanalytics_get_engagement',
            'report_bbbanalytics_get_views',
        ],
        'restrictedusers' => 1,
        'enabled' => 0,
        'shortname' => 'report_bbbanalytics_readonly',
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ],
];
