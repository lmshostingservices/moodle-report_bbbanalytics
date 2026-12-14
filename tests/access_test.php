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

#[\PHPUnit\Framework\Attributes\CoversClass(\admin_externalpage::class)]
/**
 * Tests for access to the report page.
 *
 * @package    report_bbbanalytics
 * @copyright  2026 LMS Hosting Services
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \admin_externalpage
 */
final class access_test extends \advanced_testcase {
    /**
     * Check whether the current user can open the report's admin page.
     *
     * @return bool
     */
    protected function can_open_report(): bool {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $page = admin_get_root(true, false)->locate('reportbbbanalytics');
        $this->assertNotNull($page);
        return $page->check_access();
    }

    /**
     * Admins and managers can open the report; teachers and students cannot.
     */
    public function test_report_access(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $manager = $gen->create_user();
        $teacher = $gen->create_user();
        $student = $gen->create_user();
        $gen->role_assign('manager', $manager->id, \context_system::instance()->id);
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $gen->enrol_user($student->id, $course->id, 'student');

        $system = \context_system::instance();
        $this->setAdminUser();
        $this->assertTrue($this->can_open_report());
        $this->setUser($manager);
        $this->assertTrue($this->can_open_report());
        $this->assertTrue(has_capability('report/bbbanalytics:viewengagement', $system));
        $this->setUser($teacher);
        $this->assertFalse($this->can_open_report());
        $this->assertFalse(has_capability('report/bbbanalytics:viewengagement', $system));
        $this->setUser($student);
        $this->assertFalse($this->can_open_report());
        $this->assertFalse(has_capability('report/bbbanalytics:viewengagement', $system));
    }
}
