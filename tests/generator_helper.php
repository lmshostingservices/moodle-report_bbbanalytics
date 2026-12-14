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

namespace report_bbbanalytics;

/**
 * Shared fixture builder for report_bbbanalytics tests.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait generator_helper {
    /**
     * Insert a recording row directly (no BigBlueButton server is needed).
     *
     * @param int $courseid
     * @param int $instanceid
     * @param int $status
     * @param int $timecreated
     * @param string $recordingid
     * @return int new recording ID
     */
    protected function add_recording(int $courseid, int $instanceid, int $status, int $timecreated, string $recordingid): int {
        global $DB;
        return (int) $DB->insert_record('bigbluebuttonbn_recordings', (object) [
            'courseid' => $courseid,
            'bigbluebuttonbnid' => $instanceid,
            'groupid' => 0,
            'recordingid' => $recordingid,
            'headless' => 0,
            'imported' => 0,
            'status' => $status,
            'importeddata' => '',
            'timecreated' => $timecreated,
            'usermodified' => 0,
            'timemodified' => $timecreated,
        ]);
    }

    /**
     * Build two categories, two courses, two activities and five recordings.
     *
     * @return array fixture objects keyed by name
     */
    protected function create_fixture(): array {
        $gen = $this->getDataGenerator();
        $parent = $gen->create_category(['name' => 'Hospitality']);
        $child = $gen->create_category(['name' => 'Kitchen operations', 'parent' => $parent->id]);
        $other = $gen->create_category(['name' => 'Business']);
        $course1 = $gen->create_course([
            'category' => $child->id,
            'shortname' => 'SITXFSA005',
            'fullname' => 'Food safety & hygiene',
        ]);
        $course2 = $gen->create_course([
            'category' => $other->id,
            'shortname' => 'BSBLDR811',
            'fullname' => 'Lead strategic change',
        ]);
        $bbb1 = $gen->create_module('bigbluebuttonbn', ['course' => $course1->id, 'name' => 'Week 1 live session']);
        $bbb2 = $gen->create_module('bigbluebuttonbn', ['course' => $course2->id, 'name' => 'Leadership webinar']);

        $ids = [
            $this->add_recording($course1->id, $bbb1->id, 2, 1767225600, 'rec-a'),
            $this->add_recording($course1->id, $bbb1->id, 0, 1767312000, 'rec-b'),
            $this->add_recording($course1->id, $bbb1->id, 3, 1767398400, '=HYPERLINK("x")'),
            $this->add_recording($course2->id, $bbb2->id, 2, 1767484800, 'rec-d'),
            $this->add_recording($course2->id, $bbb2->id, 5, 1767571200, 'rec-e'),
        ];

        return compact('parent', 'child', 'other', 'course1', 'course2', 'bbb1', 'bbb2', 'ids');
    }
}
