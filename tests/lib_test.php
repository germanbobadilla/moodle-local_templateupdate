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

namespace local_templateupdate;

use local_templateupdate\form\choose_course;
use local_templateupdate\local\jobs;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/templateupdate/lib.php');

/**
 * Tests for the plugin's functions: permissions, who imports run as, the course finder and the
 * Report tab.
 *
 * @package    local_templateupdate
 * @category   test
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_templateupdate_can_compare
 * @covers     ::local_templateupdate_can_import
 * @covers     ::local_templateupdate_run_as
 * @covers     ::local_templateupdate_result_line
 * @covers     ::local_templateupdate_report
 * @covers     \local_templateupdate\form\choose_course
 */
final class lib_test extends \advanced_testcase {

    public function test_permissions_and_enabled_setting(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $context = \context_course::instance($course->id);
        $editor = $gen->create_and_enrol($course, 'editingteacher');
        $teacher = $gen->create_and_enrol($course, 'teacher');
        $student = $gen->create_and_enrol($course, 'student');

        $this->assertTrue(local_templateupdate_can_compare($context, $editor->id));
        $this->assertTrue(local_templateupdate_can_import($context, $editor->id));
        $this->assertFalse(local_templateupdate_can_compare($context, $teacher->id));
        $this->assertFalse(local_templateupdate_can_compare($context, $student->id));

        set_config('enabled', 0, 'local_templateupdate');
        $this->assertFalse(local_templateupdate_can_compare($context, $editor->id));
        $this->assertFalse(local_templateupdate_can_import($context, $editor->id));
    }

    public function test_run_as(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $source = $gen->create_course();
        $target = $gen->create_course();
        $editor = $gen->create_and_enrol($target, 'editingteacher');
        $gen->enrol_user($editor->id, $source->id, 'editingteacher');
        $this->assertNull(local_templateupdate_run_as($target->id, $source->id, $editor->id));

        // Allowed to import by the plugin, without Moodle's own backup permission in the other course.
        $limited = $gen->create_and_enrol($target, 'editingteacher');
        $roleid = $gen->create_role();
        assign_capability('local/templateupdate:compare', CAP_ALLOW, $roleid, \context_system::instance()->id);
        $gen->role_assign($roleid, $limited->id, \context_course::instance($source->id)->id);
        $this->assertSame((int) get_admin()->id, local_templateupdate_run_as($target->id, $source->id, $limited->id));
    }

    public function test_find_course(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $here = $gen->create_course();
        $mine = $gen->create_course();
        $notmine = $gen->create_course();
        $user = $gen->create_and_enrol($here, 'editingteacher');
        $gen->enrol_user($user->id, $mine->id, 'editingteacher');
        $gen->enrol_user($user->id, $notmine->id, 'student');
        $this->setUser($user);

        $this->assertSame((int) $mine->id, (int) choose_course::find($mine->id, $here->id)->id);
        $this->assertNull(choose_course::find($notmine->id, $here->id));
        $this->assertNull(choose_course::find($here->id, $here->id));
        $this->assertNull(choose_course::find(SITEID, $here->id));
        $this->assertNull(choose_course::find(0, $here->id));
        $this->assertNull(choose_course::find(999999, $here->id));
    }

    public function test_result_line_escapes(): void {
        $this->resetAfterTest();
        $line = local_templateupdate_result_line((object) ['name' => 'Q&amp;A', 'error' => '<script>alert(1)</script>']);
        $this->assertStringNotContainsString('<script>', $line);
        $this->assertStringContainsString('Q&amp;A', $line);
        $this->assertStringNotContainsString('&amp;amp;', $line);

        $line = local_templateupdate_result_line((object) ['name' => 'Page', 'modname' => 'page', 'cmid' => 5,
            'action' => 'added', 'warnings' => ['<b>careful</b>']]);
        $this->assertStringContainsString('/mod/page/view.php?id=5', $line);
        $this->assertStringContainsString('&lt;b&gt;careful', $line);

        $line = local_templateupdate_result_line((object) ['type' => 'section', 'name' => 'Unit 2', 'courseid' => 3,
            'section' => 2, 'action' => 'sectionrenamed']);
        $this->assertStringContainsString('#section-2', $line);
    }

    public function test_report(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $source = $gen->create_course(['shortname' => 'TPL']);
        $user = $gen->create_user();

        $this->assertStringContainsString(get_string('noimports', 'local_templateupdate'),
            local_templateupdate_report($course->id));

        // Current format: the list of items.
        $job = jobs::start($course->id, $source->id, $user->id, [(object) ['cmid' => 1], (object) ['cmid' => 2]], null);
        jobs::finish($job, [(object) ['name' => 'Page', 'modname' => 'page', 'cmid' => 7, 'action' => 'added']]);
        // Version 0.1.0's format: {items, map}, still running long ago.
        $old = jobs::start($course->id, $source->id, $user->id, [], null);
        $DB->update_record('local_templateupdate_jobs', (object) ['id' => $old->id,
            'items' => json_encode(['items' => [['cmid' => 1], ['cmid' => 2], ['cmid' => 3]], 'map' => []]),
            'results' => null, 'timestarted' => time() - DAYSECS]);

        $html = local_templateupdate_report($course->id);
        $this->assertStringContainsString('TPL', $html);
        $this->assertStringContainsString(fullname($user), $html);
        $this->assertStringContainsString(get_string('status_done', 'local_templateupdate'), $html);
        $this->assertStringContainsString(get_string('status_interrupted', 'local_templateupdate'), $html);
        $this->assertMatchesRegularExpression('~<td[^>]*>\s*2\s*</td>~', $html);
        $this->assertMatchesRegularExpression('~<td[^>]*>\s*3\s*</td>~', $html);
    }
}
