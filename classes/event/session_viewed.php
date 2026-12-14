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

namespace report_bbbanalytics\event;

/**
 * Event fired when a session's participant engagement is viewed or downloaded.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_viewed extends \core\event\base {
    /**
     * Initialise the event data.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'bigbluebuttonbn_recordings';
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsessionviewed', 'report_bbbanalytics');
    }

    /**
     * Non-localised description.
     *
     * @return string
     */
    public function get_description() {
        $action = empty($this->other['download']) ? 'viewed' : "downloaded ({$this->other['download']})";
        return "The user with id '{$this->userid}' {$action} participant engagement for the BigBlueButton " .
            "recording with id '{$this->objectid}'.";
    }

    /**
     * URL of the session page.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/report/bbbanalytics/recording.php', ['id' => $this->objectid]);
    }

    /**
     * Mapping for backup and restore (recordings are not restored by this report).
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'bigbluebuttonbn_recordings', 'restore' => \core\event\base::NOT_MAPPED];
    }

    /**
     * Validate custom data.
     */
    protected function validate_data() {
        parent::validate_data();
        if (empty($this->objectid)) {
            throw new \coding_exception('The objectid must be set.');
        }
    }
}
